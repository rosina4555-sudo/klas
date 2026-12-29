<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Thin Paystack client. Uses the secret key from the environment.
 * Without a key the portal runs in test mode: no money moves and the
 * server marks an order paid only through a signed-in test confirmation.
 */
final class PaystackService
{
    private const BASE = 'https://api.paystack.co';

    public function enabled(): bool
    {
        return (string) config('paystack_secret') !== '';
    }

    /** @param array<int, string> $channels Paystack channels: card and/or mobile_money. @return array<string, mixed> */
    public function initialize(string $email, int $amountPesewas, string $currency, string $reference, string $callbackUrl, array $channels = ['card', 'mobile_money']): array
    {
        $response = $this->request('POST', '/transaction/initialize', [
            'email' => $email,
            'amount' => $amountPesewas,
            'currency' => $currency,
            'reference' => $reference,
            'callback_url' => $callbackUrl,
            'channels' => $channels,
            'metadata' => ['order_reference' => $reference],
        ]);

        if (empty($response['status']) || empty($response['data']['authorization_url'])) {
            throw new RuntimeException($response['message'] ?? 'Paystack did not start the payment.');
        }
        return $response['data'];
    }

    /** @return array<string, mixed>|null Verified transaction data, or null when the reference is unknown. */
    public function verify(string $reference): ?array
    {
        $response = $this->request('GET', '/transaction/verify/' . rawurlencode($reference));
        if (empty($response['status']) || !isset($response['data'])) {
            return null;
        }
        return $response['data'];
    }

    public function validSignature(string $rawBody, string $signature): bool
    {
        $secret = (string) config('paystack_secret');
        if ($secret === '' || $signature === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature);
    }

    /** @param array<string, mixed>|null $payload */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . config('paystack_secret'),
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? []));
        }
        $body = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Could not reach Paystack: ' . $error);
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : [];
    }
}
