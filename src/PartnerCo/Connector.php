<?php
declare(strict_types=1);

namespace PartnerCo;

use OrderStore;

/**
 * PartnerCo (REUSABLE): the Checkout.com connector every PartnerCo merchant would use.
 * Merchant-specific choices come from the merchant's settings file, not from this code.
 *
 * Key rule: never trust a single signal. The browser and the webhook only tell us
 * "something happened"; we always read the real status from Checkout.com.
 */
final class Connector
{
    // Checkout.com payment status => our order status
    private const STATUS = [
        'Authorized'         => 'Paid – awaiting dispatch',
        'Partially Captured' => 'Partly shipped',
        'Captured'           => 'Shipped – charged',
        'Partially Refunded' => 'Partly refunded',
        'Refunded'           => 'Refunded',
        'Declined'           => 'Declined – customer can retry',
    ];

    public function __construct(
        private CheckoutClient $client,
        private OrderStore $orders,
        private array $merchant,
        private string $processingChannelId,
        private string $webhookSecret,
    ) {
    }

    // 1. Checkout: create a Flow payment session using this merchant's settings.
    public function startCheckout(array $order, string $baseUrl): array
    {
        $market = $this->merchant['markets'][$order['country']];

        return $this->client->createPaymentSession([
            'amount'                => $order['amount'],
            'currency'              => 'EUR',
            'reference'             => $order['id'],
            'processing_channel_id' => $this->processingChannelId,
            'billing'               => ['address' => ['country' => $order['country']]],
            'customer'              => ['name' => $order['customer'], 'email' => 'customer@example.com'],
            'capture'               => $this->merchant['capture'] === 'on_order',   // false = take the money later
            '3ds'                   => ['enabled' => $market['three_ds']],
            'metadata'              => ['order_id' => $order['id']],
            'success_url'           => "$baseUrl/confirm.php?order={$order['id']}",
            'failure_url'           => "$baseUrl/confirm.php?order={$order['id']}",
        ]);
    }

    // 2. Read the truth from Checkout.com and update the order. Used after the browser
    //    returns AND after every webhook, so the order is always right, even if events arrive twice or out of order.
    public function refresh(string $orderId, string $paymentId): void
    {
        $payment = $this->client->getPayment($paymentId)['body'];
        if (($payment['reference'] ?? '') !== $orderId) {
            return; // this payment doesn't belong to this order
        }
        $order = $this->orders->find($orderId);
        if (($payment['status'] ?? '') === 'Declined' && $order['payment_id'] && $order['payment_id'] !== $paymentId) {
            return; // an old declined attempt must not overwrite a newer approved one
        }

        $balances = $payment['balances'] ?? [];
        $this->orders->update($orderId, [
            'payment_id' => $paymentId,
            'status'     => self::STATUS[$payment['status']] ?? $payment['status'],
            'captured'   => $balances['total_captured'] ?? 0,
            'refunded'   => $balances['total_refunded'] ?? 0,
        ]);
    }

    // 3. Webhook: check it really came from Checkout.com, ignore duplicates, then refresh the order.
    public function handleWebhook(string $rawBody, string $signature): int
    {
        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);
        if ($this->webhookSecret === '' || !hash_equals($expected, strtolower($signature))) {
            return 401; // not signed by Checkout.com
        }

        $event     = json_decode($rawBody, true);
        $data      = $event['data'] ?? [];
        $paymentId = $data['id'] ?? '';
        // Find the order by payment ID first: capture/refund events carry their own reference, not the order's.
        $orderId   = $this->orders->findIdByPayment($paymentId) ?? $data['metadata']['order_id'] ?? $data['reference'] ?? null;

        if (!$orderId || !$this->orders->find($orderId)) {
            return 200; // unknown order: acknowledge anyway, otherwise Checkout.com retries for hours
        }
        $isNew = $this->orders->recordEvent($orderId, $event['type'], $event['id'], $data['response_code'] ?? null, $data['response_summary'] ?? null);
        if ($isNew) {
            $this->refresh($orderId, $paymentId);
        }
        return 200; // duplicates are acknowledged but not processed twice
    }

    // 4. Order system says "shipped": take the money. Partial shipment => NonFinal capture.
    public function capture(string $orderId, ?int $amount = null): void
    {
        $order     = $this->orders->find($orderId);
        $available = $this->client->getPayment($order['payment_id'])['body']['balances']['available_to_capture'] ?? 0;
        $amount    = min($amount ?? $available, $available);   // ask Checkout.com what's left; don't trust our totals
        if ($amount <= 0) return;

        $shipmentNo = $this->orders->countEvents($orderId, 'capture_requested') + 1;
        $res = $this->client->capture($order['payment_id'], $amount, $amount === $available, "cap-$orderId-$shipmentNo");
        $this->orders->recordEvent($orderId, 'capture_requested', null, (string) $res['status'], money($amount));
    }

    // 5. Customer service refund.
    public function refund(string $orderId, int $amount): void
    {
        $order    = $this->orders->find($orderId);
        $refundNo = $this->orders->countEvents($orderId, 'refund_requested') + 1;
        $res = $this->client->refund($order['payment_id'], $amount, "ref-$orderId-$refundNo");
        $this->orders->recordEvent($orderId, 'refund_requested', null, (string) $res['status'], money($amount));
    }
}
