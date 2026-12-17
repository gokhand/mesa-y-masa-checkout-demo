<?php
// Offline check of the webhook rules: php tools/selftest.php
require __DIR__ . '/../src/PartnerCo/CheckoutClient.php';
require __DIR__ . '/../src/PartnerCo/Connector.php';
require __DIR__ . '/../src/OrderStore.php';
function money(int $c): string { return (string) $c; }

$orders    = new OrderStore(':memory:');
$merchant  = require __DIR__ . '/../config/merchants/mesa-y-masa.php';
$connector = new PartnerCo\Connector(new PartnerCo\CheckoutClient('sk_test', 'offline'), $orders, $merchant, 'pc_test', 'secret');
$order     = $orders->create('ES', 'Test', [['sku' => 'OVEN-16', 'name' => 'Oven', 'price' => 34900, 'qty' => 1]]);

$event = json_encode(['id' => 'evt_1', 'type' => 'payment_approved', 'data' => ['id' => 'pay_1', 'metadata' => ['order_id' => $order['id']]]]);
$sign  = fn($body) => hash_hmac('sha256', $body, 'secret');

$checks = [
    'Wrong signature is rejected'              => $connector->handleWebhook($event, 'bad') === 401,
    'Correctly signed event is accepted'       => $connector->handleWebhook($event, $sign($event)) === 200,
    'Same event twice is stored only once'     => $connector->handleWebhook($event, $sign($event)) === 200 && count($orders->events($order['id'])) === 1,
    'Unknown order is still acknowledged (200)' => $connector->handleWebhook($u = json_encode(['id' => 'evt_2', 'type' => 'payment_approved', 'data' => ['id' => 'pay_x']]), $sign($u)) === 200,
];
foreach ($checks as $name => $ok) echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
