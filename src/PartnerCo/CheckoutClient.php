<?php
declare(strict_types=1);

namespace PartnerCo;

// PartnerCo (REUSABLE): small HTTP client for the Checkout.com API. Same code for every merchant.
final class CheckoutClient
{
    private string $baseUrl;

    public function __construct(private string $secretKey, string $prefix)
    {
        $this->baseUrl = "https://$prefix.api.sandbox.checkout.com";
    }

    public function createPaymentSession(array $body): array
    {
        return $this->request('POST', '/payment-sessions', $body);
    }

    // The source of truth for a payment: status and balances (approved / captured / refunded).
    public function getPayment(string $paymentId): array
    {
        return $this->request('GET', "/payments/$paymentId");
    }

    // capture_type "NonFinal" means more captures may follow (split shipment).
    public function capture(string $paymentId, int $amount, bool $final, string $idempotencyKey): array
    {
        $body = ['amount' => $amount, 'capture_type' => $final ? 'Final' : 'NonFinal'];
        return $this->request('POST', "/payments/$paymentId/captures", $body, $idempotencyKey);
    }

    public function refund(string $paymentId, int $amount, string $idempotencyKey): array
    {
        return $this->request('POST', "/payments/$paymentId/refunds", ['amount' => $amount], $idempotencyKey);
    }

    private function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $headers = ["Authorization: Bearer {$this->secretKey}", 'Content-Type: application/json'];
        if ($idempotencyKey) {
            // Same key = Checkout.com runs the request only once, so a retry can never charge twice.
            $headers[] = "Cko-Idempotency-Key: $idempotencyKey";
        }

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => json_decode((string) $response, true) ?? []];
    }
}
