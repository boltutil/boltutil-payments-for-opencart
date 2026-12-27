<?php
namespace BoltUtil\OpenCart;

/** Presentation data only. Never creates a payment, changes a status or fulfills an order. */
final class Receipt
{
    public static function verified(Orders $orders,?array $attempt,int $id,int $customer):?array
    {
        if(!$attempt||$id<=0||(int)($attempt['order_id']??0)!==$id||
            (int)($attempt['customer_id']??-1)!==$customer||(int)($attempt['store_id']??-1)!==0||
            ($attempt['state']??'')!=='APPLIED'||($attempt['remote_status']??'')!=='COMPLETED'||
            !preg_match('/^[a-f0-9]{32}$/D',(string)($attempt['payment_id']??'')))return null;
        $order=$orders->get($id);$method=$order['payment_method']??[];
        if(is_string($method))$method=json_decode($method,true);
        $paid=(int)($attempt['paid_id']??0);
        if(!$order||(int)($order['order_id']??0)!==$id||(int)($order['customer_id']??-1)!==$customer||
            (int)($order['store_id']??-1)!==0||!is_array($method)||($method['code']??'')!=='boltutil.boltutil'||
            $paid<=0||(int)($order['order_status_id']??0)!==$paid||
            !Decimal::equal(Service::amount($order),$attempt['invoice_amount']??null)||
            !$orders->hasReceipt($id,$paid,'BoltUtil verified payment: '.$attempt['payment_id']))return null;
        $token=(string)($attempt['token']??'');$network=(string)($attempt['network']??'');
        if(!isset(Config::choices()[$token.':'.$network])||Decimal::units($attempt['payable_amount']??null)<1)return null;
        [$whole,$frac]=explode('.',Decimal::text($attempt['payable_amount']));
        return ['order_id'=>$id,'amount'=>$whole.'.'.str_pad(rtrim($frac,'0'),2,'0'),
            'token'=>$token,'network'=>Settings::NETWORKS[$network]];
    }
}
