<?php
// Demo shop (in real life this is PartnerCo's storefront): place an order, then go to checkout.
require __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = [];
    foreach ($merchant['products'] as $p) {
        $qty = (int) ($_POST['qty'][$p['sku']] ?? 0);
        if ($qty > 0) $items[] = $p + ['qty' => $qty];
    }
    if ($items) {
        $order = $orders->create($_POST['country'], $_POST['customer'] ?: 'Test Customer', $items);
        header("Location: /checkout.php?order={$order['id']}");
        exit;
    }
}

page_start('Mesa y Masa – Shop');
?>
<div class="card">
  <h2>Shop</h2>
  <form method="post">
    <table>
      <tr><th>Product</th><th>Price</th><th>Qty</th></tr>
      <?php foreach ($merchant['products'] as $p): ?>
        <tr><td><?= h($p['name']) ?></td><td><?= money($p['price']) ?></td>
            <td><input type="number" name="qty[<?= $p['sku'] ?>]" value="<?= ['OVEN-16' => 1, 'FLOUR-00' => 2][$p['sku']] ?? 0 ?>" min="0" style="width:60px"></td></tr>
      <?php endforeach; ?>
    </table>
    <p>Ship to
      <select name="country">
        <?php foreach ($merchant['markets'] as $code => $m): ?><option value="<?= $code ?>"><?= h($m['name']) ?></option><?php endforeach; ?>
      </select>
      <input name="customer" value="Lucía García">
      <button>Go to checkout</button></p>
  </form>
</div>
<p class="muted">Test cards: 4242 4242 4242 4242 approves · 4544 2491 6767 3670 declines · any future date and CVV · 3DS password Checkout1!</p>
</main></body></html>
