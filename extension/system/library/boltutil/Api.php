<?php
namespace BoltUtil\OpenCart;

final class Api
{
    private Settings $settings;
    private Transport $transport;

    public function __construct(Settings $settings, Transport $transport)
    {
        $this->settings = $settings;
        $this->transport = $transport;
    }

    public function request(string $method, string $target, ?array $payload = null, string $key = ''): array
    {
        $this->settings->requireReady();
        $body = $payload === null ? '' : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = (string) (int) floor(microtime(true) * 1000);
        $headers = [
            'Accept: application/json', 'Content-Type: application/json',
            'X-Bolt-Key: ' . $this->settings->values['apiKey'],
            'X-Bolt-Timestamp: ' . $timestamp,
            'X-Bolt-Signature: ' . hash_hmac('sha256', $timestamp . '.' . $body, $this->settings->values['webhookSecret']),
        ];
        if ($key !== '') { $headers[] = 'Idempotency-Key: ' . $key; }
        $response = $this->transport->send($method, $target, $headers, $body);
        try { $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new Failure('invalid_api_response', 502); }
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($decoded) ||
            ($decoded['code'] ?? null) !== 200 || !is_array($decoded['data'] ?? null)) {
            throw new Failure('api_rejected', $response['status'] === 404 ? 404 : 503);
        }
        return $decoded['data'];
    }

    public function capabilities(): array { return $this->request('GET', '/api/v1/payments/capabilities'); }
    public function create(array $payload, string $key): array { return $this->request('POST', '/api/v1/payments', $payload, $key); }

    public function get(string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) { throw new Failure('invalid_payment_id'); }
        return $this->request('GET', '/api/v1/payments/' . $id);
    }

    public function find(string $external): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{6,64}$/D', $external)) { throw new Failure('invalid_external_id'); }
        return $this->request('GET', '/api/v1/payments?externalOrderId=' . rawurlencode($external));
    }
}
