<?php
namespace Opencart\Admin\Controller\Extension\Boltutil\Payment;
use BoltUtil\OpenCart\{Api,Config,CurlTransport,NativeStore,Settings,Vault};

require_once DIR_EXTENSION . 'boltutil/system/library/boltutil/bootstrap.php';

class Boltutil extends \Opencart\System\Engine\Controller
{
    private const ROUTE='extension/boltutil/payment/boltutil';
    private function vault():Vault {return new Vault(DIR_STORAGE.'boltutil-master.key');}
    private function store():NativeStore {return new NativeStore($this->db,DB_PREFIX,DB_DATABASE);}
    public function install():void
    {
        if (!$this->user->hasPermission('modify','marketplace/extension')) return;
        $this->store()->install();
        $this->vault()->install();
        // Native extension event: load cosmetic styling only for the checkout payment-method view.
        $this->load->model('setting/event');
        if (!$this->model_setting_event->getEventByCode('boltutil_payment_modal_style')) {
            $this->model_setting_event->addEvent([
                'code'=>'boltutil_payment_modal_style','description'=>'BoltUtil payment method presentation',
                'trigger'=>'catalog/view/checkout/payment_method/after',
                'action'=>self::ROUTE.'.modalStyle','status'=>1,'sort_order'=>0
            ]);
        }
        if (!$this->model_setting_event->getEventByCode('boltutil_verified_success_view')) {
            $this->model_setting_event->addEvent([
                'code'=>'boltutil_verified_success_view','description'=>'BoltUtil verified payment receipt presentation',
                'trigger'=>'catalog/view/common/success/after',
                'action'=>self::ROUTE.'.successView','status'=>1,'sort_order'=>0
            ]);
        }
    }
    // Keep intents and key through uninstall/reinstall so late settlement can be reviewed.
    public function uninstall():void
    {
        if (!$this->user->hasPermission('modify','marketplace/extension')) return;
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode('boltutil_payment_modal_style');
        $this->model_setting_event->deleteEventByCode('boltutil_verified_success_view');
    }

    public function index():void
    {
        $this->load->language(self::ROUTE);
        $this->document->setTitle($this->language->get('heading_title'));
        $token='user_token='.$this->session->data['user_token'];
        $data=[
            'breadcrumbs'=>[
                ['text'=>'Home','href'=>$this->url->link('common/dashboard',$token)],
                ['text'=>'Extensions','href'=>$this->url->link('marketplace/extension',$token.'&type=payment')],
                ['text'=>'BoltUtil Payments','href'=>$this->url->link(self::ROUTE,$token)]],
            'save'=>$this->url->link(self::ROUTE.'.save',$token),
            'back'=>$this->url->link('marketplace/extension',$token.'&type=payment'),
            'routes'=>Config::choices(),'selected'=>(array)$this->config->get('payment_boltutil_routes'),
            'configured'=>!empty($this->config->get('payment_boltutil_api_key'))&&!empty($this->config->get('payment_boltutil_webhook_secret')),
            'enabled'=>(int)$this->config->get('payment_boltutil_status'),
            'pending'=>(int)$this->config->get('payment_boltutil_pending_status_id'),
            'paid'=>(int)$this->config->get('payment_boltutil_paid_status_id'),
            'sort_order'=>(int)$this->config->get('payment_boltutil_sort_order'),
            'base_currency'=>(string)$this->config->get('config_currency'),
            'callback'=>rtrim(HTTP_CATALOG,'/').'/index.php?route=extension/boltutil/payment/boltutil.webhook',
            'recent'=>[], 'assets'=>rtrim(HTTP_CATALOG,'/').'/extension/boltutil/catalog/view/stylesheet/boltutil/'
        ];
        $this->load->model('localisation/order_status');
        $data['statuses']=$this->model_localisation_order_status->getOrderStatuses();
        $processing=array_map('intval',array_merge((array)$this->config->get('config_processing_status'),(array)$this->config->get('config_complete_status')));
        $data['pending_choices']=array_values(array_filter($data['statuses'],fn($s)=>!in_array((int)$s['order_status_id'],$processing,true)));
        $data['paid_choices']=array_values(array_filter($data['statuses'],fn($s)=>in_array((int)$s['order_status_id'],$processing,true)));
        try {$data['recent']=$this->store()->recent();}catch(\Throwable $e){}
        // Native URL builder can emit HTML entities; normalize before Twig escapes once.
        foreach ($data['breadcrumbs'] as &$breadcrumb) $breadcrumb['href']=html_entity_decode($breadcrumb['href'],ENT_QUOTES,'UTF-8');
        unset($breadcrumb);
        foreach (['save','back'] as $link) $data[$link]=html_entity_decode($data[$link],ENT_QUOTES,'UTF-8');
        $data['header']=$this->load->controller('common/header');
        $data['column_left']=$this->load->controller('common/column_left');
        $data['footer']=$this->load->controller('common/footer');
        $this->response->setOutput($this->load->view(self::ROUTE,$data));
    }
    public function save():void
    {
        $json=[];
        try {
            if (($this->request->server['REQUEST_METHOD']??'')!=='POST'||
                !$this->user->hasPermission('modify',self::ROUTE)||
                !hash_equals((string)$this->session->data['user_token'],(string)($this->request->get['user_token']??''))) {
                throw new \RuntimeException('permission');
            }
            $p=$this->request->post;$prefix=Config::PREFIX;
            $enabled=($p[$prefix.'status']??'0')==='1';
            $pending=(int)($p[$prefix.'pending_status_id']??0);$paid=(int)($p[$prefix.'paid_status_id']??0);
            $routes=array_values(array_unique(array_filter((array)($p[$prefix.'routes']??[]),'is_string')));
            if (array_diff($routes,array_keys(Config::choices()))) throw new \RuntimeException('route');
            $vault=$this->vault();
            $api=trim((string)($p[$prefix.'api_key']??''));$secret=trim((string)($p[$prefix.'webhook_secret']??''));
            $oldApi=(string)$this->config->get($prefix.'api_key');$oldSecret=(string)$this->config->get($prefix.'webhook_secret');
            if ($enabled && $api===''&&$oldApi!=='') $api=$vault->decrypt($oldApi,'api_key');
            if ($enabled && $secret===''&&$oldSecret!=='') $secret=$vault->decrypt($oldSecret,'webhook_secret');
            // Turning off the checkout remains possible without calling the remote API.
            if ($enabled) {
                if ($this->config->get('config_currency')!=='USD'||!$routes||
                    !Config::validStatus($pending,$paid,(array)$this->config->get('config_processing_status'),(array)$this->config->get('config_complete_status'))) throw new \RuntimeException('settings');
                Config::site(HTTP_CATALOG);
                $settings=new Settings(['apiKey'=>$api,'webhookSecret'=>$secret]);
                $settings->requireReady();
                $caps=$settings->routes((new Api($settings,new CurlTransport()))->capabilities());
                if (array_diff($routes,array_keys($caps))) throw new \RuntimeException('unavailable_route');
            }
            $values=[$prefix.'status'=>(int)$enabled,$prefix.'routes'=>$routes,$prefix.'pending_status_id'=>$pending,
                $prefix.'paid_status_id'=>$paid,$prefix.'sort_order'=>max(0,min(999,(int)($p[$prefix.'sort_order']??0))),
                $prefix.'api_key'=>$api===''?$oldApi:$vault->encrypt($api,'api_key'),
                $prefix.'webhook_secret'=>$secret===''?$oldSecret:$vault->encrypt($secret,'webhook_secret')];
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('payment_boltutil',$values,0);
            $json['success']='BoltUtil settings saved.';
        } catch(\Throwable $e) {
            $json['error']['warning']='Could not save. Check permission, USD store currency, HTTPS, credentials, available routes and valid distinct order statuses.';
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json,JSON_THROW_ON_ERROR));
    }
}
