<?php
namespace BoltUtil\OpenCart;

/** Payment intent and accounting boundary: OpenCart owns fulfillment. */
final class Service
{
    public function __construct(private Store $store, private Orders $orders, private Api $api,
        private Settings $settings, private string $site, private Vault $vault) { $this->site=Config::site($site); }

    public static function amount(array $order): string
    {
        // OpenCart stores total in the shop base currency; restrict first release
        // to a USD base and USD checkout with the exact conversion factor = 1.
        if (($order['currency_code']??'')!=='USD'||!preg_match('/^1(?:\.0+)?$/D',(string)($order['currency_value']??''))) {
            throw new Failure('usd_only');
        }
        $amount=$order['total']??null;
        if (is_float($amount)) $amount=json_encode($amount,JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);
        $units=Decimal::units($amount);
        if ($units<1000000||$units%10000!==0) throw new Failure('minimum_or_precision');
        return Decimal::fromUnits($units);
    }

    private function method(array $order):bool
    {
        $method=$order['payment_method']??[];
        if (is_string($method)) $method=json_decode($method,true);
        return is_array($method)&&is_string($method['code']??null)&&$method['code']==='boltutil.boltutil';
    }
    private function owner(array $order,int $id,int $customer): void
    {
        if (!$order||(int)($order['order_id']??0)!==$id||(int)($order['store_id']??-1)!==0||
            (int)($order['customer_id']??-1)!==$customer||!$this->method($order)) {
            throw new Failure('order_not_payable',409);
        }
    }
    private function identity(array $a):void
    {
        if ((int)$a['store_id']!==0||!hash_equals($a['key_hash'],hash('sha256',$this->settings->values['apiKey']))) {
            throw new Failure('merchant_changed',409);
        }
    }
    private function orderMatches(array $a,array $order):void
    {
        $this->owner($order,(int)$a['order_id'],(int)$a['customer_id']);
        if (!Decimal::equal(self::amount($order),$a['invoice_amount'])) throw new Failure('order_changed',409);
    }
    private function marker(array $a,string $type):string
    {
        return 'BoltUtil '.$type.': '.$a['payment_id'];
    }
    private function getRemote(array $a):array
    {
        if (!empty($a['payment_id'])) return $this->api->get($a['payment_id']);
        try { return $this->api->find($a['external_id']); }
        catch(Failure $e) {
            if ($e->httpStatus!==404) throw $e;
        }
        $this->orderMatches($a,$this->orders->get((int)$a['order_id']));
        try {return $this->api->create(json_decode($a['request_json'],true,16,JSON_THROW_ON_ERROR),$a['external_id']);}
        catch(Failure $e){
            // A failed creation may have succeeded remotely; query the original ID.
            // If it is still absent, preserve the original controlled creation error.
            try {return $this->api->find($a['external_id']);}
            catch(Failure $lookup){if($lookup->httpStatus===404) throw $e;throw $lookup;}
        }
    }
    private function bind(array $a,array $p):array
    {
        if (!is_string($p['paymentId']??null)||!preg_match('/^[a-f0-9]{32}$/D',$p['paymentId'])||
            (!empty($a['payment_id'])&&$a['payment_id']!==$p['paymentId'])||
            ($p['externalOrderId']??'')!==$a['external_id']||($p['invoiceCurrency']??'')!=='USD'||
            !Decimal::equal($p['invoiceAmount']??null,$a['invoice_amount'])||
            ($p['token']??'')!==$a['token']||($p['network']??'')!==$a['network']||
            Decimal::units($p['amount']??null)<1||
            (!empty($a['payable_amount'])&&!Decimal::equal($p['amount'],$a['payable_amount']))||
            (isset($p['environment'])&&$p['environment']!=='LIVE')||
            !in_array($p['status']??'', ['PENDING','CONFIRMING','COMPLETED','EXPIRED','FAILED','CANCELLED','UNDERPAID','OVERPAID'],true)) {
            throw new Failure('payment_mismatch',422);
        }
        $this->store->bind($a,['payment_id'=>$p['paymentId'],'payable_amount'=>Decimal::text($p['amount']),'remote_status'=>$p['status']]);
        return $this->store->byOrder((int)$a['order_id'])??throw new Failure('intent_not_found',503);
    }

    public function create(int $id,int $customer,string $route):array
    {
        $this->settings->requireReady();
        if (!isset(Config::choices()[$route])) throw new Failure('invalid_route');
        return $this->store->locked($id,function()use($id,$customer,$route):array{
            $order=$this->orders->get($id);
            $this->owner($order,$id,$customer);
            $amount=self::amount($order);
            $a=$this->store->byOrder($id);
            if (!$a) {
                if ((int)$order['order_status_id']!==0) throw new Failure('order_already_processed',409);
                $enabled=$this->settings->values['enabledRoutes']??[];
                if (!in_array($route,$enabled,true)||!isset($this->settings->routes($this->api->capabilities())[$route])) throw new Failure('route_unavailable');
                [$token,$network]=explode(':',$route);
                $pending=(int)$this->settings->values['pending'];$paid=(int)$this->settings->values['paid'];
                if (!Config::validStatus($pending,$paid,$this->settings->values['processing']??[],$this->settings->values['complete']??[])) throw new Failure('invalid_order_status');
                $external='ocart_'.substr(hash('sha256',$this->site),0,12).'_'.$id.'_'.bin2hex(random_bytes(4));
                // The hosted checkout is cross-site. OpenCart may deliberately omit Strict
                // cookies on return, so use a short-lived, order-specific read-only proof.
                $until=time()+86400;
                $proof=$this->vault->returnProof($id,$customer,$external,$until);
                $return=$this->site.'/index.php?route=extension/boltutil/payment/boltutil.received&o='.$id.'&e='.$until.'&k='.$proof;
                if (strlen($return)>255) throw new Failure('return_url_too_long');
                $payload=['amount'=>$amount,'currency'=>'USD','token'=>$token,'network'=>$network,
                    'externalOrderId'=>$external,'successUrl'=>$return,'source'=>'opencart','merchantReference'=>'OpenCart order '.$id];
                $this->store->reserve(['order_id'=>$id,'store_id'=>0,'customer_id'=>$customer,
                    'external_id'=>$external,'key_hash'=>hash('sha256',$this->settings->values['apiKey']),
                    'invoice_amount'=>$amount,'token'=>$token,'network'=>$network,'pending_id'=>$pending,'paid_id'=>$paid,
                    'request_json'=>json_encode($payload,JSON_THROW_ON_ERROR)]);
                $a=$this->store->byOrder($id);
            }
            if (!$a) throw new Failure('reservation_unavailable',503);
            $this->identity($a);$this->orderMatches($a,$order);
            if (!in_array($a['state'],['RESERVED','PENDING'],true)||!in_array((int)$order['order_status_id'],[0,(int)$a['pending_id']],true)) {
                throw new Failure('previous_payment_requires_review',409);
            }
            // The customer may change the requested route only before reservation.
            $p=$this->getRemote($a);$a=$this->bind($a,$p);
            if (!in_array($p['status'],['PENDING','CONFIRMING'],true)) throw new Failure('previous_payment_requires_review',409);
            $url=Settings::checkoutUrl($p['checkoutUrl']??null,$a['payment_id']);
            if ((int)$order['order_status_id']===0) {
                $this->orders->setStatus($id,(int)$a['pending_id'],$this->marker($a,'pending'));
            }
            if ((int)($this->orders->get($id)['order_status_id']??0)!==(int)$a['pending_id']) throw new Failure('pending_status_unconfirmed',503);
            if ($a['state']==='RESERVED') $this->store->state($a,'RESERVED','PENDING');
            return ['url'=>$url,'network'=>$a['network'],'token'=>$a['token']];
        });
    }

    public function callback(string $raw,string $ts,string $sig):string
    {
        $this->settings->requireReady();
        $data=Event::verify($raw,$ts,$sig,$this->settings->values['webhookSecret'])['data'];
        $a=$this->store->byExternal($data['externalOrderId']);
        if (!$a) throw new Failure('unknown_payment',404);
        return $this->store->locked((int)$a['order_id'],function()use($a,$data):string{
            $a=$this->store->byOrder((int)$a['order_id']);
            if (!$a) throw new Failure('unknown_payment',404);
            $this->identity($a);
            if (($data['token']??$data['currency']??'')!==$a['token']||($data['network']??'')!==$a['network']||
                (!empty($a['payment_id'])&&$data['paymentId']!==$a['payment_id'])) throw new Failure('event_mismatch',422);
            $p=$this->api->get($data['paymentId']);
            if (($p['status']??'')!=='COMPLETED'||!Decimal::equal($p['amount']??null,$data['amount'])||
                (isset($p['receivedAmount'])&&!Decimal::equal($p['amount']??null,$p['receivedAmount']))) {
                throw new Failure('payment_not_exact_and_final',409);
            }
            $a=$this->bind($a,$p);$id=(int)$a['order_id'];$marker=$this->marker($a,'verified payment');
            if ($a['state']==='APPLIED') return 'duplicate';
            if ($a['state']==='APPLYING') {
                if (!$this->orders->hasReceipt($id,(int)$a['paid_id'],$marker)) throw new Failure('native_application_unconfirmed',503);
                $this->store->state($a,'APPLYING','APPLIED');
                return 'duplicate';
            }
            $order=$this->orders->get($id);$this->orderMatches($a,$order);
            if ($a['state']!=='PENDING'||(int)$order['order_status_id']!==(int)$a['pending_id']||
                !Config::validStatus((int)$a['pending_id'],(int)$a['paid_id'],$this->settings->values['processing']??[],$this->settings->values['complete']??[])) {
                throw new Failure('manual_reconciliation_required',409);
            }
            // Durable handoff before native side effects such as inventory/fulfillment.
            $this->store->state($a,'PENDING','APPLYING');
            $this->orders->setStatus($id,(int)$a['paid_id'],$marker);
            if (!$this->orders->hasReceipt($id,(int)$a['paid_id'],$marker)||
                (int)($this->orders->get($id)['order_status_id']??0)!==(int)$a['paid_id']) {
                throw new Failure('native_application_unconfirmed',503);
            }
            $this->store->state($a,'APPLYING','APPLIED');
            return 'applied';
        });
    }
}
