<?php
// Called when the customer comes back from payment (Flow callback, or a 3DS / redirect return).
// We never trust the browser's "success": we ask Checkout.com for the real status.
require __DIR__ . '/../src/bootstrap.php';

$orderId   = $_GET['order'] ?? '';
$paymentId = $_GET['cko-payment-id'] ?? '';

if ($orders->find($orderId) && preg_match('/^pay_\w+$/', $paymentId)) {
    $connector->refresh($orderId, $paymentId);
}
// Declined: send the customer back to checkout for the SAME order, so a retry never creates a second order.
if (str_starts_with($orders->find($orderId)['status'] ?? '', 'Declined')) {
    header("Location: /checkout.php?order=$orderId&declined=1");
    exit;
}
header("Location: /orders.php?order=$orderId");
