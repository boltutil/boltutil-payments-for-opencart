<?php
namespace BoltUtil\OpenCart;

final class CurlTransport implements Transport
{
    public const ORIGIN = 'https://api.boltutil.com';
    public const MAX_RESPONSE = 262144;

    public function send(string $method, string $target, array $headers, string $body): array
    {
        if (!function_exists('curl_init')) { throw new Failure('curl_required', 503); }
        if (!preg_match('#^/api/v1/payments(?:/[a-zA-Z0-9]+|\?externalOrderId=[a-zA-Z0-9_-]+)?$#D', $target) ||
            !in_array($method, ['GET', 'POST'], true)) {
            throw new Failure('invalid_api_target', 500);
        }
        $ch = curl_init(self::ORIGIN . $target);
        $response = '';
        $tooLarge = false;
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response, &$tooLarge): int {
                if (strlen($response) + strlen($chunk) > self::MAX_RESPONSE) {
                    $tooLarge = true;
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($ok === false || $tooLarge) { throw new Failure('api_unavailable', 503); }
        return ['status' => $status, 'body' => $response];
    }
}
