<?php

declare(strict_types=1);

namespace Mizanpage;

use Mizanpage\Exception\WebhookVerificationException;

/**
 * Checks a webhook Mizanpage sent (Standard Webhooks): the signature with
 * the endpoint's secret (`whsec_…`) and the timestamp.
 *
 *     $event = Webhook::verify(file_get_contents('php://input'), getallheaders(), $secret);
 */
final class Webhook
{
    /**
     * The event, once its signature is checked.
     *
     * @param string                                $payload the raw body, as received
     * @param array<string, string|list<string>>    $headers
     *
     * @return array<string, mixed>
     *
     * @throws WebhookVerificationException
     */
    public static function verify(string $payload, array $headers, string $secret, int $toleranceSeconds = 300): array
    {
        $normalised = [];

        foreach ($headers as $name => $value) {
            $normalised[strtolower((string) $name)] = \is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
        }

        $id = $normalised['webhook-id'] ?? '';
        $timestamp = $normalised['webhook-timestamp'] ?? '';
        $signatures = $normalised['webhook-signature'] ?? '';

        if ($id === '' || $timestamp === '' || $signatures === '') {
            throw new WebhookVerificationException('Missing webhook-id, webhook-timestamp or webhook-signature header.');
        }

        if (preg_match('/^\d+$/', $timestamp) !== 1 || abs(time() - (int) $timestamp) > $toleranceSeconds) {
            throw new WebhookVerificationException('Timestamp missing or too old.');
        }

        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);

        if ($key === false) {
            throw new WebhookVerificationException('The secret is not valid.');
        }

        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true));

        foreach (explode(' ', $signatures) as $candidate) {
            [$version, $signature] = array_pad(explode(',', $candidate, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $signature)) {
                $event = json_decode($payload, true);

                if (! \is_array($event)) {
                    throw new WebhookVerificationException('The body is not JSON.');
                }

                /** @var array<string, mixed> $event */
                return $event;
            }
        }

        throw new WebhookVerificationException('Invalid signature.');
    }
}
