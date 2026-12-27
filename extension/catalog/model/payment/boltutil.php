<?php
namespace Opencart\Catalog\Model\Extension\Boltutil\Payment;
class Boltutil extends \Opencart\System\Engine\Model
{
    public function getMethods(array $address=[]):array
    {
        if (!$this->config->get('payment_boltutil_status')||$this->config->get('config_currency')!=='USD'||
            ($this->session->data['currency']??'')!=='USD'||(int)$this->config->get('config_store_id')!==0||
            $this->cart->hasSubscription()||!$this->config->get('payment_boltutil_routes')) return [];
        $this->load->language('extension/boltutil/payment/boltutil');
        return ['code'=>'boltutil','name'=>$this->language->get('heading_title'),
            'option'=>['boltutil'=>['code'=>'boltutil.boltutil','name'=>$this->language->get('heading_title')]],
            'sort_order'=>(int)$this->config->get('payment_boltutil_sort_order')];
    }
}
