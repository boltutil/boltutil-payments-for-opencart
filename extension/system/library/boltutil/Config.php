<?php
namespace BoltUtil\OpenCart;

final class Config
{
    public const PREFIX='payment_boltutil_';
    public static function choices(): array
    {
        $routes=[];
        foreach(Settings::NETWORKS as $network=>$label)foreach(['USDT','USDC'] as $token) {
            if ($network==='TRC20'&&$token==='USDC') continue;
            $routes[$token.':'.$network]=Settings::assetLabel($token,$network).' · '.$label;
        }
        return $routes;
    }
    public static function getSettings(object $config,Vault $vault): Settings
    {
        $p=self::PREFIX;
        return new Settings([
            'apiKey'=>$vault->decrypt((string)$config->get($p.'api_key'),'api_key'),
            'webhookSecret'=>$vault->decrypt((string)$config->get($p.'webhook_secret'),'webhook_secret'),
            'enabledRoutes'=>(array)$config->get($p.'routes'),
            'pending'=>(int)$config->get($p.'pending_status_id'),
            'paid'=>(int)$config->get($p.'paid_status_id'),
            'processing'=>(array)$config->get('config_processing_status'),
            'complete'=>(array)$config->get('config_complete_status')
        ]);
    }
    public static function validStatus(int $pending,int $paid,array $processing,array $complete): bool
    {
        $final=array_map('intval',array_merge($processing,$complete));
        return $pending>0&&$paid>0&&$pending!==$paid&&!in_array($pending,$final,true)&&in_array($paid,$final,true);
    }
    public static function site(string $url): string
    {
        return Settings::systemUrl($url);
    }
}
