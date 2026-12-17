<?php
// The merchant's order system view = the PAYMENT-DATA OUTCOME:
// each order's status comes from Checkout.com (via webhooks), plus a basic performance view.
require __DIR__ . '/../src/bootstrap.php';

// Order-system actions: warehouse ships (take the money) or customer service refunds.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($order = $orders->find($_POST['order'] ?? ''))) {
    $items = json_decode($order['items'], true);
    match ($_POST['action']) {
        'ship_all'    => $connector->capture($order['id']),                                         // everything left
        'ship_first'  => $connector->capture($order['id'], $items[0]['price'] * $items[0]['qty']),  // split shipment
        'refund_item' => $connector->refund($order['id'], min($items[0]['price'], $order['captured'] - $order['refunded'])), // one item returned
        'refund_all'  => $connector->refund($order['id'], $order['captured'] - $order['refunded']),
    };
    header("Location: /orders.php?order={$order['id']}");
    exit;
}

$stats    = $orders->stats();
$attempts = $stats['approved'] + $stats['declined'];
$selected = isset($_GET['order']) ? $orders->find($_GET['order']) : null;

page_start('Mesa y Masa – Orders');
?>
<meta http-equiv="refresh" content="8">
<div class="card">
  <h3>Payment performance</h3>
  <p>Approval rate: <b><?= $attempts ? round(100 * $stats['approved'] / $attempts) . '%' : '–' ?></b>
     (<?= $stats['approved'] ?> approved, <?= $stats['declined'] ?> declined)</p>
  <?php foreach ($stats['reasons'] as $r): ?>
    <p class="muted">Decline reason: <?= h($r['reason']) ?> × <?= $r['n'] ?></p>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3>Orders</h3>
  <table>
    <tr><th>Order</th><th>Market</th><th>Total</th><th>Status</th><th>Charged</th><th>Refunded</th><th>Actions</th></tr>
    <?php foreach ($orders->all() as $o): ?>
      <tr>
        <td><a href="?order=<?= $o['id'] ?>"><?= $o['id'] ?></a></td>
        <td><?= $o['country'] ?></td>
        <td><?= money($o['amount']) ?></td>
        <td class="status"><?= h($o['status']) ?></td>
        <td><?= money($o['captured']) ?></td>
        <td><?= money($o['refunded']) ?></td>
        <td>
          <form method="post">
            <input type="hidden" name="order" value="<?= $o['id'] ?>">
            <?php if (in_array($o['status'], ['Paid – awaiting dispatch', 'Partly shipped'])): ?>
              <button name="action" value="ship_all">Ship all</button>
              <?php if ($o['captured'] == 0 && count(json_decode($o['items'])) > 1): ?>
                <button name="action" value="ship_first">Ship first item</button>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($o['captured'] > $o['refunded']): ?>
              <?php if ($o['refunded'] == 0 && count(json_decode($o['items'])) > 1): ?>
                <button name="action" value="refund_item">Refund one item</button>
              <?php endif; ?>
              <button name="action" value="refund_all">Refund all</button>
            <?php endif; ?>
            <?php if (str_starts_with($o['status'], 'Declined') || $o['status'] === 'Awaiting payment'): ?>
              <a class="btn" href="/checkout.php?order=<?= $o['id'] ?>">Retry payment</a>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<?php if ($selected): ?>
<div class="card">
  <h3>Order <?= $selected['id'] ?> – what happened</h3>
  <table>
    <tr><th>Time (UTC)</th><th>Event</th><th>Detail</th></tr>
    <?php foreach ($orders->events($selected['id']) as $e): ?>
      <tr><td><?= $e['created_at'] ?></td><td><?= h($e['type']) ?></td><td><?= h(trim($e['code'] . ' ' . $e['detail'])) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>
</main></body></html>
