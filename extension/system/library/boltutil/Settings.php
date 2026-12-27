<?php
namespace BoltUtil\OpenCart;

final class Settings
{
    public const VERSION = '0.1.0';
    public const NETWORKS = [
        'TRC20' => 'TRON (TRC20)', 'ERC20' => 'Ethereum (ERC20)',
        'BEP20' => 'BNB Smart Chain (BEP20)', 'POLYGON' => 'Polygon PoS',
        'SOLANA' => 'Solana', 'BASE' => 'Base',
    ];
    public array $values;

    public function __construct(array $values)
    {
        $this->values = $values;
    }

    public function requireReady(): void
    {
        if (!preg_match('/^bt_live_[A-Za-z0-9_-]+$/D', $this->values['apiKey'] ?? '') ||
            !preg_match('/^whsec_[A-Za-z0-9_-]+$/D', $this->values['webhookSecret'] ?? '')) {
            throw new Failure('gateway_not_configured', 503);
        }
    }

    public function routes(array $capabilities): array
    {
        $result = [];
        foreach (($capabilities['routes'] ?? []) as $route) {
            if (!is_array($route)) { continue; }
            $token = $route['token'] ?? '';
            $network = $route['network'] ?? '';
            if (!is_string($token) || !is_string($network) ||
                !in_array($token, ['USDT', 'USDC'], true) || !isset(self::NETWORKS[$network]) ||
                ($token === 'USDC' && $network === 'TRC20')) {
                continue;
            }
            $result[$token . ':' . $network] = ['token' => $token, 'network' => $network];
        }
        return $result;
    }

    public static function assetLabel(string $token, string $network): string
    {
        if ($token === 'USDC' && $network === 'BEP20') { return 'Binance-Peg USDC'; }
        if ($token === 'USDT' && $network === 'BASE') { return 'Bridged USDT'; }
        return $token;
    }

    public static function systemUrl(string $url): string
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) ||
            isset($p['user'], $p['pass']) || isset($p['user']) || isset($p['pass']) ||
            isset($p['query']) || isset($p['fragment']) ||
            (isset($p['port']) && ($p['port'] < 1 || $p['port'] > 65535)) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new Failure('https_required', 503);
        }
        return rtrim($url, '/');
    }

    public static function checkoutUrl($url, string $paymentId): string
    {
        // The hosted checkout is a payment capability: only return the expected product URL.
        if (!is_string($url) || !preg_match('/^[a-f0-9]{32}$/D', $paymentId)) {
            throw new Failure('invalid_checkout_url', 502);
        }
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' ||
            ($p['host'] ?? '') !== 'boltutil.com' || isset($p['user']) || isset($p['pass']) ||
            isset($p['port']) || isset($p['query']) || isset($p['fragment']) ||
            !preg_match('#^/(?:[a-z]{2}(?:-[A-Za-z]{2})?/)?checkout/' . preg_quote($paymentId, '#') . '/?$#D', $p['path'] ?? '')) {
            throw new Failure('invalid_checkout_url', 502);
        }
        return $url;
    }
}
