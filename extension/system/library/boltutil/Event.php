<?php
namespace BoltUtil\OpenCart;

final class Event
{
    public static function verify(string $raw, string $timestamp, string $signature, string $secret, ?int $now = null): array
    {
        $now = $now ?? (int) floor(microtime(true) * 1000);
        if (strlen($raw) > 65536) { throw new Failure('body_too_large', 413); }
        if ($secret === '' || !preg_match('/^[0-9]{13}$/D', $timestamp) ||
            !preg_match('/^[a-fA-F0-9]{64}$/D', $signature) || abs($now - (int) $timestamp) > 300000 ||
            !hash_equals(hash_hmac('sha256', $timestamp . '.' . $raw, $secret), strtolower($signature))) {
            throw new Failure('invalid_signature', 401);
        }
        // Backend BigDecimal webhook amounts are JSON numbers. Quote number lexemes
        // outside JSON strings before decoding, retaining their EXACT decimal text.
        $lossless = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/',
            static fn(array $m): string => '"' . $m[0] . '"', $raw);
        try { $event = json_decode($lossless, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new Failure('invalid_event', 400); }
        if (!is_array($event) || !is_string($event['eventId'] ?? null) ||
            !preg_match('/^evt_[a-f0-9]{32}$/D', $event['eventId']) ||
            ($event['type'] ?? null) !== 'payment.completed' || !is_array($event['data'] ?? null)) {
            throw new Failure('invalid_event', 400);
        }
        $d = $event['data'];
        if (!is_string($d['paymentId'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $d['paymentId']) ||
            !is_string($d['externalOrderId'] ?? null) || !preg_match('/^ocart_[a-f0-9]{12}_[1-9][0-9]{0,9}_[a-f0-9]{8}$/D', $d['externalOrderId']) ||
            (isset($d['environment']) && $d['environment'] !== 'LIVE')) {
            throw new Failure('invalid_event', 400);
        }
        Decimal::units($d['amount'] ?? null);
        return $event;
    }

    public static function fingerprint(array $event): string
    {
        $d = $event['data'];
        return hash('sha256', json_encode([
            $event['type'], $d['paymentId'], $d['externalOrderId'],
            $d['token'] ?? $d['currency'] ?? '', $d['network'] ?? '', Decimal::text($d['amount']),
        ], JSON_THROW_ON_ERROR));
    }
}
