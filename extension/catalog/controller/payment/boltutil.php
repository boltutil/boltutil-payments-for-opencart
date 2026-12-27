<?php
namespace Opencart\Catalog\Controller\Extension\Boltutil\Payment;
use BoltUtil\OpenCart\{Api,Config,CurlTransport,Decimal,Failure,NativeOrders,NativeStore,Receipt,Service,Settings,Vault};

require_once DIR_EXTENSION.'boltutil/system/library/boltutil/bootstrap.php';

class Boltutil extends \Opencart\System\Engine\Controller
{
    private const ROUTE='extension/boltutil/payment/boltutil';
    private function store():NativeStore{return new NativeStore($this->db,DB_PREFIX,DB_DATABASE);}
    private function service():Service
    {
        if ((int)$this->config->get('config_store_id')!==0 || $this->config->get('config_currency')!=='USD') throw new Failure('store_unsupported',409);
        $this->load->model('checkout/order');
        $vault=new Vault(DIR_STORAGE.'boltutil-master.key');
        $settings=Config::getSettings($this->config,$vault);
        return new Service($this->store(),new NativeOrders($this->model_checkout_order,$this->db,DB_PREFIX),
            new Api($settings,new CurlTransport()),$settings,HTTP_SERVER,$vault);
    }
    private function checkoutLink(string $route):string
    {
        return html_entity_decode($this->url->link($route,'language='.$this->config->get('config_language')),ENT_QUOTES,'UTF-8');
    }
    private function sessionOrder():array
    {
        if (!$this->config->get('payment_boltutil_status')||(int)$this->config->get('config_store_id')!==0||
            $this->config->get('config_currency')!=='USD'||($this->session->data['currency']??'')!=='USD'||
            ($this->session->data['payment_method']['code']??'')!=='boltutil.boltutil'||
            empty($this->session->data['order_id'])||$this->cart->hasSubscription()) throw new Failure('invalid_session',403);
        $this->load->model('checkout/order');
        $id=(int)$this->session->data['order_id'];$order=$this->model_checkout_order->getOrder($id);
        $method=$order['payment_method']??[];
        if(is_string($method)) $method=json_decode($method,true);
        if(!$order||(int)$order['order_id']!==$id||(int)$order['store_id']!==0||
            (int)$order['customer_id']!==(int)$this->customer->getId()||
            !is_array($method)||($method['code']??'')!=='boltutil.boltutil') throw new Failure('order_not_payable',409);
        Service::amount($order);
        return $order;
    }
    public function index():string
    {
        // Native checkout now links to a standalone selection page. Opening it is read-only.
        // Keep legacy AJAX confirmation for an already-open checkout tab.
        $this->session->data['boltutil_csrf']=bin2hex(random_bytes(32));
        return $this->load->view(self::ROUTE,[
            'selection'=>$this->checkoutLink(self::ROUTE.'.selection'),
            'assets'=>rtrim(HTTP_SERVER,'/').'/extension/boltutil/catalog/view/stylesheet/boltutil/'
        ]);
    }
    // Native view event. CSS targets only our payment radio and the selected
    // BoltUtil modal; the underlying native form, labels and other gateways are untouched.
    public function modalStyle(string &$route,array &$data,string &$output):void
    {
        if($route!=='checkout/payment_method'||!$this->config->get('payment_boltutil_status'))return;
        $url=rtrim(HTTP_SERVER,'/').'/extension/boltutil/catalog/view/stylesheet/boltutil/payment-modal.css?v=2';
        $output.='<link rel="stylesheet" href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">';
    }
    private function createFromForm():array
    {
        $post=$this->request->post;$csrf=(string)($this->session->data['boltutil_csrf']??'');
        if(($this->request->server['REQUEST_METHOD']??'')!=='POST'||$csrf===''||
            !hash_equals($csrf,(string)($post['csrf']??''))) throw new Failure('invalid_session',403);
        $o=$this->sessionOrder();
        return $this->service()->create((int)$o['order_id'],(int)$this->customer->getId(),(string)($post['route_code']??''));
    }
    private function logCheckout(\Throwable $e):void
    {
        // Controlled error categories only, never API bodies, secrets or personal information.
        $reason=$e instanceof Failure && preg_match('/^[a-z_]{1,64}$/D',$e->getMessage()) ? $e->getMessage() : 'runtime_'.(new \ReflectionClass($e))->getShortName();
        error_log('BoltUtil checkout failed: '.$reason.($e instanceof Failure?' HTTP '.$e->httpStatus:''));
    }
    public function confirm():void
    {
        // Compatibility with an old already-rendered checkout page.
        try {$result=$this->createFromForm();$json=['redirect'=>$result['url']];}
        catch(\Throwable $e){$this->logCheckout($e);$json=['error'=>'Unable to open payment. If you already transferred funds, do not pay again; check your order or contact the merchant.'];}
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json,JSON_THROW_ON_ERROR));
    }
    private function selectionRoute(string $key):array
    {
        [$token,$network]=explode(':',$key);
        $icons=['TRC20'=>'tron.png','ERC20'=>'ethereum.png','BEP20'=>'bnb-chain.svg','POLYGON'=>'polygon.svg','SOLANA'=>'solana.png','BASE'=>'base.svg'];
        return ['key'=>$key,'token'=>$token,'network'=>$network,'asset'=>Settings::assetLabel($token,$network),
            'network_label'=>Settings::NETWORKS[$network],'chain_icon'=>$icons[$network],'token_icon'=>strtolower($token).'.svg'];
    }
    public function selection():void
    {
        // Deliberately standalone, matching WHMCS and the hosted checkout. No GET may create or settle a payment.
        $base=rtrim(HTTP_SERVER,'/');
        $data=['assets'=>$base.'/extension/boltutil/catalog/view/stylesheet/boltutil/',
            'action'=>$this->checkoutLink(self::ROUTE.'.selection'),'back'=>$this->checkoutLink('checkout/checkout'),
            'status_link'=>$this->checkoutLink(self::ROUTE.'.received'),'amount'=>'','order_id'=>0,'groups'=>[],'fixed'=>null,
            'review'=>false,'applied'=>false,'error'=>'','csrf'=>''];
        $method=$this->request->server['REQUEST_METHOD']??'GET';
        try {
            if(!in_array($method,['GET','POST'],true)) throw new Failure('method_not_allowed',405);
            $order=$this->sessionOrder();$id=(int)$order['order_id'];$data['order_id']=$id;
            $data['amount']=substr(Service::amount($order),0,-4);
            if($method==='POST'){
                try {$result=$this->createFromForm();$this->response->redirect($result['url'],303);return;}
                catch(\Throwable $e){$this->logCheckout($e);$data['error']='Unable to open payment. If you already transferred funds, do not pay again; contact the merchant.';}
            }
            $attempt=$this->store()->byOrder($id);
            if($attempt){
                if((int)$attempt['customer_id']!==(int)$order['customer_id']||(int)$attempt['store_id']!==0) throw new Failure('order_not_payable',409);
                if($attempt['state']==='APPLIED') $data['applied']=true;
                elseif(!in_array($attempt['state'],['RESERVED','PENDING'],true)) $data['review']=true;
                else {
                    $key=$attempt['token'].':'.$attempt['network'];
                    if(!isset(Config::choices()[$key])) throw new Failure('invalid_route');
                    $data['fixed']=$this->selectionRoute($key);
                }
            }elseif((int)$order['order_status_id']!==0){$data['review']=true;}
            else {
                // Only show enabled routes. A signed capabilities GET checks the merchant has the actual wallet.
                $settings=Config::getSettings($this->config,new Vault(DIR_STORAGE.'boltutil-master.key'));
                $available=$settings->routes((new Api($settings,new CurlTransport()))->capabilities());
                $keys=array_intersect_key(Config::choices(),array_flip($settings->values['enabledRoutes']),$available);
                foreach(['USDT','USDC'] as $token) foreach(array_keys($keys) as $key)
                    if(str_starts_with($key,$token.':')) $data['groups'][$token][]=$this->selectionRoute($key);
            }
            $data['csrf']=bin2hex(random_bytes(32));$this->session->data['boltutil_csrf']=$data['csrf'];
        } catch(\Throwable $e) {
            $this->logCheckout($e);$data['groups']=[];$data['fixed']=null;$data['error']='Payment is temporarily unavailable. Return to checkout and try again or contact the merchant.';
        }
        $this->response->addHeader('Content-Type: text/html; charset=utf-8');
        $this->response->addHeader('Cache-Control: no-store, private');
        $this->response->addHeader('Referrer-Policy: no-referrer');
        $this->response->addHeader('X-Content-Type-Options: nosniff');
        $this->response->addHeader("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; script-src 'self'; form-action 'self' https://boltutil.com; base-uri 'none'; frame-ancestors 'none'");
        $this->response->setOutput($this->load->view(self::ROUTE.'_selection',$data));
    }
    public function webhook():void
    {
        try {
            if (($this->request->server['REQUEST_METHOD']??'')!=='POST') throw new Failure('method_not_allowed',405);
            $raw=file_get_contents('php://input',false,null,0,65537);
            if (!is_string($raw)) throw new Failure('invalid_body',400);
            // Read exact, unmodified bytes, not OpenCart's cleaned post parameters.
            $result=$this->service()->callback($raw,(string)($_SERVER['HTTP_X_BOLT_WEBHOOK_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_BOLT_WEBHOOK_SIGNATURE']??''));
            $status=200;$body=['status'=>$result];
        }catch(\Throwable $e){
            $status=$e instanceof Failure?$e->httpStatus:503;$body=['status'=>'not_applied'];
        }
        $reason=[200=>'OK',400=>'Bad Request',401=>'Unauthorized',404=>'Not Found',405=>'Method Not Allowed',409=>'Conflict',413=>'Payload Too Large',422=>'Unprocessable Entity',502=>'Bad Gateway',503=>'Service Unavailable'];
        $this->response->addHeader('HTTP/1.1 '.$status.' '.($reason[$status]??'Error'));
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($body,JSON_THROW_ON_ERROR));
    }
    private function verifiedReceipt(int $id,?int $customer=null):?array
    {
        $this->load->model('checkout/order');
        $orders=new NativeOrders($this->model_checkout_order,$this->db,DB_PREFIX);
        return Receipt::verified($orders,$this->store()->byOrder($id),$id,$customer??(int)$this->customer->getId());
    }
    // The native checkout success controller still clears its cart/session.
    // Only a one-use server-side marker from a verified return can replace the
    // native view; re-read the durable receipt after native checkout cleanup.
    public function successView(string &$route,array &$data,string &$output):void
    {
        if($route!=='common/success'||($this->request->get['route']??'')!=='checkout/success')return;
        $marker=$this->session->data['boltutil_verified_success']??null;
        unset($this->session->data['boltutil_verified_success']);
        if(!is_array($marker)||($marker['expires']??0)<time()||
            (int)($marker['customer']??-1)!==(int)$this->customer->getId())return;
        try {
            $receipt=$this->verifiedReceipt((int)($marker['order']??0));
            if(!$receipt)return;
            $language='language='.$this->config->get('config_language');
            $orders=$this->customer->isLogged()?$this->url->link('account/order',$language.'&customer_token='.($this->session->data['customer_token']??'')):'';
            $output=$this->load->view(self::ROUTE.'_success',[
                'header'=>$data['header']??'','footer'=>$data['footer']??'','receipt'=>$receipt,
                'assets'=>rtrim(HTTP_SERVER,'/').'/extension/boltutil/catalog/view/stylesheet/boltutil/',
                'home'=>$this->checkoutLink('common/home'),'contact'=>$this->checkoutLink('information/contact'),
                'orders'=>html_entity_decode($orders,ENT_QUOTES,'UTF-8')
            ]);
        }catch(\Throwable $e){$this->logCheckout($e);/* Preserve native success view. */}
    }
    public function received():void
    {
        // No browser return or query parameter may update payment/fulfillment.
        // Strict SameSite is left unchanged. The signed claim only permits the
        // minimal receipt, even when OpenCart creates a new guest session.
        $this->response->addHeader('Cache-Control: private, no-store');
        $this->response->addHeader('Referrer-Policy: no-referrer');
        unset($this->session->data['boltutil_verified_success']);
        $current=(int)($this->session->data['order_id']??0);
        $customer=(int)$this->customer->getId();
        $refresh=$this->checkoutLink(self::ROUTE.'.received');
        $receipt=null;$unavailable=false;
        try {
            if((int)$this->config->get('config_store_id')!==0)throw new Failure('store_unsupported',409);
            $get=$this->request->get;
            if(isset($get['o'])||isset($get['e'])||isset($get['k'])){
                $rawId=$get['o']??'';$until=$get['e']??'';$proof=$get['k']??'';
                if(!is_string($rawId)||!preg_match('/^[1-9][0-9]{0,9}$/D',$rawId)||
                   !is_string($until)||!is_string($proof))throw new Failure('invalid_return_proof',400);
                $id=(int)$rawId;$attempt=$this->store()->byOrder($id);
                $vault=new Vault(DIR_STORAGE.'boltutil-master.key');
                if(!$vault->verifyReturn($attempt,$id,$until,$proof))throw new Failure('invalid_return_proof',400);
                $owner=(int)$attempt['customer_id'];
                // A signed return link is not a login and never grants account access.
                if($customer>0&&$customer!==$owner)throw new Failure('order_not_payable',403);
                $refresh.='&o='.$rawId.'&e='.$until.'&k='.$proof;
                $receipt=$this->verifiedReceipt($id,$owner);
                // Clean the cart only if this browser still owns exactly this native
                // checkout session; never touch another/new cart after session loss.
                if($receipt&&$current===$id&&$customer===$owner){
                    $this->cart->clear();
                    foreach(['order_id','payment_method','payment_methods','shipping_method','shipping_methods','comment','agree','coupon','reward'] as $key)
                        unset($this->session->data[$key]);
                }
            }elseif($current>0){
                // Compatibility with existing pre-proof orders in the original session.
                $receipt=$this->verifiedReceipt($current,$customer);
                if($receipt){
                    $this->session->data['boltutil_verified_success']=['order'=>$current,'customer'=>$customer,'expires'=>time()+120];
                    $this->response->redirect($this->checkoutLink('checkout/success'));return;
                }
            }else{$unavailable=true;}
        }catch(\Throwable $e){$this->logCheckout($e);$unavailable=true;$receipt=null;}
        $data=[
            'header'=>$this->load->controller('common/header'),'footer'=>$this->load->controller('common/footer'),
            'assets'=>rtrim(HTTP_SERVER,'/').'/extension/boltutil/catalog/view/stylesheet/boltutil/',
            'refresh'=>$refresh,'unavailable'=>$unavailable,
            'orders'=>$this->customer->isLogged()?html_entity_decode($this->url->link('account/order','language='.$this->config->get('config_language').'&customer_token='.($this->session->data['customer_token']??'')),ENT_QUOTES,'UTF-8'):'',
            'home'=>$this->checkoutLink('common/home'),'contact'=>$this->checkoutLink('information/contact'),
            'receipt'=>$receipt
        ];
        $this->document->setTitle($receipt?'Payment confirmed — BoltUtil':'Payment status — BoltUtil');
        $this->response->setOutput($this->load->view(self::ROUTE.($receipt?'_success':'_received'),$data));
    }
}
