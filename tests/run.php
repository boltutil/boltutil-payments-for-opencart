<?php
declare(strict_types=1);
require __DIR__.'/../extension/system/library/boltutil/bootstrap.php';
use BoltUtil\OpenCart\{Api,Config,Decimal,Failure,Orders,Receipt,Service,Settings,Store,Transport,Vault};
final class Repo implements Store {
 public array $data=[];private bool $locked=false;
 public function locked(int $order,callable $work):mixed{if($this->locked)throw new Failure('lock');$this->locked=true;try{return $work();}finally{$this->locked=false;}}
 public function byOrder(int $order):?array{return $this->data[$order]??null;}
 public function byExternal(string $ext):?array{foreach($this->data as $v)if($v['external_id']===$ext)return $v;return null;}
 public function reserve(array $a):void{if(!$this->locked||isset($this->data[$a['order_id']]))throw new Failure('duplicate');$this->data[$a['order_id']]=$a+['state'=>'RESERVED'];}
 public function bind(array $a,array $p):void{$this->data[$a['order_id']]=array_merge($this->data[$a['order_id']],$p);}
 public function state(array $a,string $from,string $to):void{if($this->data[$a['order_id']]['state']!==$from)throw new Failure('conflict');$this->data[$a['order_id']]['state']=$to;}
}
final class Shop implements Orders {
 public array $order=['order_id'=>12,'store_id'=>0,'customer_id'=>8,'order_status_id'=>0,'payment_method'=>['code'=>'boltutil.boltutil'],'currency_code'=>'USD','currency_value'=>'1.00000000','total'=>'10.00'];
 public array $receipts=[];public int $payments=0;public bool $fraud=false,$afterWriteCrash=false;
 public function get(int $id):array{return $id===12?$this->order:[];}
 public function setStatus(int $id,int $status,string $marker):void{
  if($status===2){$this->payments++;if($this->fraud)$status=9;}
  $this->order['order_status_id']=$status;$this->receipts[]=['id'=>$id,'status'=>$status,'marker'=>$marker];
  if($this->afterWriteCrash&&$status===2)throw new Failure('crash',503);
 }
 public function hasReceipt(int $id,int $status,string $marker):bool{return in_array(['id'=>$id,'status'=>$status,'marker'=>$marker],$this->receipts,true);}
}
final class Remote implements Transport {
 public array $p=[],$headers=[];public int $creates=0;public bool $timeout=false,$rejectCreate=false;
 public function send(string $method,string $target,array $headers,string $body):array{
  $this->headers=$headers;
  if(str_ends_with($target,'capabilities')){
   $r=[];foreach(Config::choices() as $k=>$label){[$t,$n]=explode(':',$k);$r[]=['token'=>$t,'network'=>$n];}
   return $this->response(['routes'=>$r]);
  }
  if($method==='POST'){
   if($this->rejectCreate) throw new Failure('create_rejected',503);
   $this->creates++;$j=json_decode($body,true,16,JSON_THROW_ON_ERROR);$id=str_repeat('a',32);
   $this->p=['paymentId'=>$id,'externalOrderId'=>$j['externalOrderId'],'invoiceCurrency'=>'USD','invoiceAmount'=>$j['amount'],'network'=>$j['network'],'token'=>$j['token'],'amount'=>'10.003','status'=>'PENDING','checkoutUrl'=>'https://boltutil.com/checkout/'.$id];
   if($this->timeout){$this->timeout=false;throw new Failure('timeout',503);}
  }
  return $this->p?$this->response($this->p):['status'=>404,'body'=>'{"code":404,"data":null}'];
 }
 private function response(array $d):array{return ['status'=>200,'body'=>json_encode(['code'=>200,'data'=>$d],JSON_THROW_ON_ERROR)];}
}
function fixtureVault():Vault {
 static $v=null;
 if($v===null){
  $path=tempnam(sys_get_temp_dir(),'boltutil-receipt-');chmod($path,0600);file_put_contents($path,random_bytes(32));
  register_shutdown_function(static fn()=>unlink($path));$v=new Vault($path);
 }
 return $v;
}
function fixture():array{
 $s=new Settings(['apiKey'=>'bt_live_TEST','webhookSecret'=>'whsec_TEST','enabledRoutes'=>['USDT:BEP20','USDC:POLYGON'],
 'pending'=>1,'paid'=>2,'processing'=>[2],'complete'=>[5]]);
 $repo=new Repo();$shop=new Shop();$remote=new Remote();
 return [new Service($repo,$shop,new Api($s,$remote),$s,'https://store.example:8446',fixtureVault()),$repo,$shop,$remote,$s];
}
function event(Remote $remote,array $changes=[],?int $now=null):array{
 $p=$remote->p;$d=array_replace(['paymentId'=>$p['paymentId'],'externalOrderId'=>$p['externalOrderId'],'token'=>$p['token'],'network'=>$p['network'],'amount'=>$p['amount'],'environment'=>'LIVE'],$changes);
 $raw=json_encode(['eventId'=>'evt_'.str_repeat('b',32),'type'=>'payment.completed','data'=>$d],JSON_THROW_ON_ERROR);
 $t=(string)($now??(int)floor(microtime(true)*1000));
 return [$raw,$t,hash_hmac('sha256',$t.'.'.$raw,'whsec_TEST')];
}
$tests=0;
function check(bool $ok,string $what):void{global $tests;if(!$ok)throw new RuntimeException('FAIL '.$what);$tests++;echo "PASS $what\n";}
function reject(callable $fn,string $what):void{try{$fn();}catch(Failure $e){check(true,$what);return;}throw new RuntimeException('FAIL accepted '.$what);}
[$svc,$repo,$shop,$api,$settings]=fixture();$api->rejectCreate=true;
try{$svc->create(12,8,'USDT:BEP20');throw new RuntimeException('FAIL incorrectly accepted');}
catch(Failure $e){check($e->getMessage()==='create_rejected'&&$e->httpStatus===503,'preserve creation failure when lookup still absent');}
[$svc,$repo,$shop,$api,$settings]=fixture();
check(count(Config::choices())===11&&!isset(Config::choices()['USDC:TRC20']),'11 supported routes');
check(Config::validStatus(1,2,[2],[5])&&!Config::validStatus(5,2,[2],[5]),'cannot fulfill while pending');
reject(fn()=>$svc->create(12,9,'USDT:BEP20'),'wrong customer');
reject(fn()=>$svc->create(12,8,'USDC:TRC20'),'unsupported route');
reject(fn()=>$svc->create(12,8,'USDC:BASE'),'disabled route');
$shop->order['store_id']=1;reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'cross-store order');$shop->order['store_id']=0;
$shop->order['currency_code']='EUR';reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'non-USD order');$shop->order['currency_code']='USD';
$shop->order['currency_value']='1.01';reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'non-USD conversion');$shop->order['currency_value']='1.00000000';
$shop->order['total']='10.001';reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'unsupported cents');$shop->order['total']='10.00';
$shop->order['payment_method']=['code'=>'other.other'];reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'different payment gateway');$shop->order['payment_method']=['code'=>'boltutil.boltutil'];
$api->timeout=true;$p=$svc->create(12,8,'USDC:POLYGON');
check($p['network']==='POLYGON'&&$api->creates===1&&$repo->data[12]['state']==='PENDING','customer-selectable route; recover timeout');
check($shop->order['order_status_id']===1&&$shop->payments===0,'no fulfillment before payment');
check($svc->create(12,8,'USDT:BEP20')===$p&&$api->creates===1,'route frozen on same order');
reject(fn()=>$svc->callback(...event($api)),'remote still pending');
$api->p['status']='COMPLETED';
[$raw,$t,$sig]=event($api);reject(fn()=>$svc->callback($raw,$t,str_repeat('0',64)),'forged signature');
reject(fn()=>$svc->callback(...event($api,[],(int)floor(microtime(true)*1000)-301000)),'expired signature');
reject(fn()=>$svc->callback(...event($api,['network'=>'BASE'])),'wrong network');
reject(fn()=>$svc->callback(...event($api,['amount'=>'9.00'])),'wrong event amount');
$api->p['receivedAmount']='9.99';reject(fn()=>$svc->callback(...event($api)),'incorrect received amount');unset($api->p['receivedAmount']);
$shop->order['total']='11.00';reject(fn()=>$svc->callback(...event($api)),'changed order amount');$shop->order['total']='10.00';
check($svc->callback(...event($api))==='applied'&&$shop->payments===1&&$shop->order['order_status_id']===2,'verified payment fulfills once with configured status');
check($svc->callback(...event($api))==='duplicate'&&$shop->payments===1,'duplicate payment does not fulfill again');
$settings->values['apiKey']='bt_live_OTHER';reject(fn()=>$svc->callback(...event($api)),'changed merchant key');
[$svc,$repo,$shop,$api,$settings]=fixture();$svc->create(12,8,'USDT:BEP20');$api->p['status']='EXPIRED';
reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'expired intent held for reconciliation');
check($api->creates===1,'expired attempt not replaced');
[$svc,$repo,$shop,$api,$settings]=fixture();$svc->create(12,8,'USDT:BEP20');$api->p['status']='COMPLETED';$shop->fraud=true;
reject(fn()=>$svc->callback(...event($api)),'native fraud decision respected');
reject(fn()=>$svc->callback(...event($api)),'uncertain apply never reposted');check($shop->payments===1,'no duplicate fraud attempt');
[$svc,$repo,$shop,$api,$settings]=fixture();$svc->create(12,8,'USDT:BEP20');$api->p['status']='COMPLETED';$shop->afterWriteCrash=true;
reject(fn()=>$svc->callback(...event($api)),'simulated crash after native receipt');
check($svc->callback(...event($api))==='duplicate'&&$shop->payments===1&&$repo->data[12]['state']==='APPLIED','crash recovery verifies receipt without repost');
[$svc,$repo,$shop,$api,$settings]=fixture();$svc->create(12,8,'USDT:BEP20');$api->p['checkoutUrl']='https://evil.example/checkout/'.str_repeat('a',32);
reject(fn()=>$svc->create(12,8,'USDT:BEP20'),'untrusted checkout origin');
// Verified success UI: only a durable matching completed payment is displayed.
[$svc,$repo,$shop,$api,$settings]=fixture();$svc->create(12,8,'USDC:POLYGON');
check(Receipt::verified($shop,$repo->byOrder(12),12,8)===null,'pending payment never produces a confirmed receipt');
$a=$repo->byOrder(12);$request=json_decode($a['request_json'],true,16,JSON_THROW_ON_ERROR);
parse_str((string)parse_url($request['successUrl'],PHP_URL_QUERY),$q);
$vault=fixtureVault();
check(strlen($request['successUrl'])<=255&&$q['route']==='extension/boltutil/payment/boltutil.received'&&$q['o']==='12'&&$vault->verifyReturn($a,12,$q['e'],$q['k']),'create issues bound return proof, URL under API limit');
check(!$vault->verifyReturn($a,12,$q['e'],str_repeat('0',64)),'forged return proof denied');
check(!$vault->verifyReturn($a,13,$q['e'],$q['k']),'different order denied');
check(!$vault->verifyReturn(array_replace($a,['customer_id'=>9]),12,$q['e'],$q['k']),'different customer binding denied');
check(!$vault->verifyReturn(array_replace($a,['external_id'=>'another_intent']),12,$q['e'],$q['k']),'different payment intent denied');
check(!$vault->verifyReturn($a,12,$q['e'],$q['k'],(int)$q['e']+1),'expired return proof denied');
check(!$vault->verifyReturn($a,12,(string)((int)$q['e']+1),$q['k']),'changed expiration denied');
check(!$vault->verifyReturn(null,12,$q['e'],$q['k']),'missing intent denied');
check(!$vault->verifyReturn(array_replace($a,['store_id'=>1]),12,$q['e'],$q['k']),'cross-store proof denied');
check(Receipt::verified($shop,$a,12,8)===null,'valid return proof cannot confirm pending payment');
$api->p['status']='COMPLETED';$svc->callback(...event($api));
$receipt=Receipt::verified($shop,$repo->byOrder(12),12,8);
check($receipt!==null&&$receipt['order_id']===12&&$receipt['amount']==='10.003'&&$receipt['token']==='USDC'&&$receipt['network']==='Polygon PoS','confirmed receipt uses exact durable values');
check(Receipt::verified($shop,$repo->byOrder(12),12,9)===null,'confirmed receipt rejects another customer');
$shop->order['order_status_id']=1;check(Receipt::verified($shop,$repo->byOrder(12),12,8)===null,'confirmed receipt rejects mismatched native status');
$shop->order['order_status_id']=2;$shop->receipts=[];check(Receipt::verified($shop,$repo->byOrder(12),12,8)===null,'confirmed receipt requires native verified history marker');
$dir=sys_get_temp_dir().'/boltutil-vault-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
 $vault=new Vault($dir.'/key');$vault->install();$enc=$vault->encrypt('bt_live_TEST','api_key');
 check(!str_contains($enc,'bt_live_TEST')&&$vault->decrypt($enc,'api_key')==='bt_live_TEST','encrypted credential roundtrip');
 reject(fn()=>$vault->decrypt($enc,'webhook_secret'),'ciphertext bound to field');
 reject(fn()=>$vault->decrypt(substr($enc,0,-5).'AAAAA','api_key'),'tampered encrypted value');
 chmod($dir.'/key',0644);reject(fn()=>$vault->decrypt($enc,'api_key'),'unsafe key file permissions');
}finally{unlink($dir.'/key');rmdir($dir);}
echo "\n$tests offline checks passed\n";
