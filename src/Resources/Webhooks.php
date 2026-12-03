<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\SignatureError;

final class Webhooks
{
    /**
     * Verify a callback and return the parsed event.
     *
     * Pass the raw request body (for example `file_get_contents('php://input')`)
     * exactly as received, and the `Superslice-Signature` header value.
     *
     * @param array{toleranceSeconds?: int, now?: int} $options `now` is for tests
     * @return array<string, mixed> The event: event, event_id, data
     * @throws SignatureError
     */
    public function verify(string $secret, ?string $signatureHeader, string $rawBody, array $options = []): array
    {
        $tolerance = $options['toleranceSeconds'] ?? 300;
        $now = $options['now'] ?? time();

        $t = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader ?? '') as $part) {
            $kv = explode('=', trim($part), 2);
            $value = $kv[1] ?? '';
            if ($kv[0] === 't' && ctype_digit($value)) {
                $t = (int) $value;
            } elseif ($kv[0] === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }
        if ($t === null || !$signatures) {
            throw new SignatureError('Malformed Superslice-Signature header', 0, 'invalid_signature');
        }
        if (abs($now - $t) > $tolerance) {
            throw new SignatureError('Signature timestamp is outside the tolerance', 0, 'invalid_signature');
        }
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
        $match = false;
        foreach ($signatures as $s) {
            $match = hash_equals($expected, $s) || $match;
        }
        if (!$match) {
            throw new SignatureError('No signature matches the payload', 0, 'invalid_signature');
        }
        try {
            $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SignatureError('Payload is not valid JSON', 0, 'invalid_payload', null, null, null, null, $e);
        }
        return is_array($event) ? $event : throw new SignatureError('Payload is not a JSON object', 0, 'invalid_payload');
    }
}
