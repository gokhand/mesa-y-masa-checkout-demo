<?php
// Checkout: the server creates a payment session (secret key stays here); the browser shows
// Checkout.com's embedded payment form (Flow) using only the PUBLIC key. The customer stays on our site.
require __DIR__ . '/../src/bootstrap.php';

$order   = $orders->find($_GET['order'] ?? '') ?? exit('Order not found');
$session = $connector->startCheckout($order, env('APP_BASE_URL'));
$locale  = $merchant['markets'][$order['country']]['locale'];

page_start('Checkout');
?>
<div class="card">
  <h2>Order <?= h($order['id']) ?> · <?= money($order['amount']) ?></h2>
  <?php if (isset($_GET['declined'])): ?>
    <p style="color:#B4452F"><b>Your card was declined. Please try another card.</b></p>
  <?php endif; ?>
  <p class="muted">The card is approved now; the money is taken when the order ships.</p>
  <div id="flow"></div>
  <p id="message"></p>
</div>

<script src="https://checkout-web-components.checkout.com/index.js"></script>
<script>
(async () => {
  const checkout = await CheckoutWebComponents({
    publicKey: <?= json_encode(env('CKO_PUBLIC_KEY')) ?>,
    baseURLPrefix: <?= json_encode(env('CKO_PREFIX')) ?>,
    environment: 'sandbox',
    locale: <?= json_encode($locale) ?>,                 // set per market in the merchant settings
    paymentSession: <?= json_encode($session['body']) ?>,
    appearance: { colorAction: <?= json_encode($merchant['brand_colour']) ?> },   // merchant branding

    // The browser only passes on the payment ID. The server checks the real status with Checkout.com.
    onPaymentCompleted: async (_component, payment) => {
      await fetch('/confirm.php?order=<?= $order['id'] ?>&cko-payment-id=' + payment.id, { method: 'POST' });
      window.location = '/orders.php?order=<?= $order['id'] ?>';
    },
    onError: () => {
      // Payment failed in the form: the customer can try another card on the same order.
      document.getElementById('message').textContent = 'Payment not completed – please try another card.';
    },
  });
  checkout.create('flow').mount('#flow');
})();
</script>
</main></body></html>
