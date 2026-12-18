<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

if (is_post()) {
    Csrf::verify();
    Database::run('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$user['id']]);
    flash('success', 'All notifications marked as read.');
    redirect('alerts.php');
}

$low = StatsService::lowStock();
$out = array_filter($low, static fn($p) => (int) $p['qty'] <= 0);
$value = array_sum(array_map(static fn($p) => $p['suggested_qty'] * (float) $p['cost_price'], $low));
// Products approaching the threshold (within 50% above minimum)
$watch = Database::all(
    'SELECT p.id, p.sku, p.name, p.unit, p.min_stock, COALESCE(t.qty, 0) AS qty
     FROM products p LEFT JOIN ' . StatsService::PRODUCT_TOTALS . ' t ON t.product_id = p.id
     WHERE p.is_active = 1 AND COALESCE(t.qty, 0) > p.min_stock AND COALESCE(t.qty, 0) <= CEIL(p.min_stock * 1.5)
     ORDER BY COALESCE(t.qty, 0) / GREATEST(p.min_stock, 1)'
);
$notifications = Database::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 30', [$user['id']]);

// Group the purchase suggestions by supplier (draft purchase orders)
$bySupplier = [];
foreach ($low as $p) {
    $bySupplier[$p['supplier'] ?? 'No supplier'][] = $p;
}

$pageTitle = 'Low-Stock Alerts';
$pageSubtitle = 'Updated automatically after every stock operation';
$pageActions = '<a class="btn btn-secondary" href="' . e(url('export.php?type=lowstock')) . '">' . icon('download', 16) . ' Export reorder list</a>';
if (Auth::can('ai.use')) {
    $pageActions .= '<a class="btn btn-gradient" href="' . e(url('assistant.php?prompt=replenishment')) . '">' . icon('sparkles', 16) . ' Ask Grok for a plan</a>';
}
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-4 mb">
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Products at/below minimum</span><span class="kpi-icon tone-warning"><?= icon('alert', 20) ?></span></div><div class="kpi-value"><?= count($low) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Out of stock</span><span class="kpi-icon tone-danger"><?= icon('x', 20) ?></span></div><div class="kpi-value"><?= count($out) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Approaching minimum</span><span class="kpi-icon tone-info"><?= icon('eye', 20) ?></span></div><div class="kpi-value"><?= count($watch) ?></div><div class="kpi-meta">within 50% above threshold</div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Estimated reorder cost</span><span class="kpi-icon tone-primary"><?= icon('money', 20) ?></span></div><div class="kpi-value"><?= money($value, 0) ?></div><div class="kpi-meta">at current cost prices</div></div>
</div>

<div class="card mb">
  <div class="card-head"><div><h3><?= icon('alert', 18) ?> Replenishment list</h3><p>Suggested quantity = demand over (supplier lead time + 30 days) + minimum stock − on hand, never below the reorder quantity</p></div></div>
  <?php if (!$low): ?>
    <div class="empty-state"><div class="empty-icon"><?= icon('check', 28) ?></div><h3>No low-stock products</h3><p>Every active product is above its minimum level.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Product</th><th>Category</th><th>Supplier</th><th class="num">On hand</th><th class="num">Minimum</th><th class="num">Issued 30d</th><th class="num">Lead time</th><th class="num">Suggested</th><th class="num">Est. cost</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($low as $p): ?>
      <tr>
        <td><a href="<?= e(url('product.php?id=' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><br><small class="muted"><code><?= e($p['sku']) ?></code></small></td>
        <td><span class="color-dot" style="background:<?= e($p['color']) ?>"></span><?= e($p['category']) ?></td>
        <td><?= e($p['supplier'] ?? '—') ?></td>
        <td class="num"><strong class="<?= (int) $p['qty'] <= 0 ? 'text-danger' : 'text-warning' ?>"><?= (int) $p['qty'] ?></strong></td>
        <td class="num"><?= (int) $p['min_stock'] ?></td>
        <td class="num"><?= (int) $p['issued_30d'] ?></td>
        <td class="num"><?= (int) ($p['lead_time_days'] ?? 0) ?> d</td>
        <td class="num"><strong><?= (int) $p['suggested_qty'] ?></strong> <small class="muted"><?= e($p['unit']) ?></small></td>
        <td class="num"><?= money($p['suggested_qty'] * (float) $p['cost_price'], 0) ?></td>
        <td><?= stock_badge((int) $p['qty'], (int) $p['min_stock']) ?></td>
        <td class="actions"><?php if (Auth::can('stock.operate')): ?><a class="btn btn-xs btn-primary" href="<?= e(url('receiving.php?product_id=' . $p['id'] . '&quantity=' . $p['suggested_qty'])) ?>">Receive</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><div><h3><?= icon('truck', 18) ?> Draft purchase orders by supplier</h3><p>Ready to send to each vendor</p></div></div>
    <ul class="list">
      <?php foreach ($bySupplier as $sup => $items):
          $cost = array_sum(array_map(static fn($p) => $p['suggested_qty'] * (float) $p['cost_price'], $items)); ?>
        <li class="list-item" style="display:block">
          <div class="flex between"><strong><?= e($sup) ?></strong><strong><?= money($cost, 0) ?></strong></div>
          <small><?= implode(' · ', array_map(static fn($p) => e($p['sku']) . ' × ' . (int) $p['suggested_qty'], $items)) ?></small>
        </li>
      <?php endforeach; ?>
      <?php if (!$bySupplier): ?><li class="list-item muted">Nothing to order.</li><?php endif; ?>
    </ul>
    <div class="card-head" style="border-top:1px solid var(--border)"><h3><?= icon('eye', 18) ?> Watch list</h3></div>
    <ul class="list">
      <?php foreach ($watch as $w): ?>
        <li class="list-item"><div class="grow"><a href="<?= e(url('product.php?id=' . $w['id'])) ?>"><strong><?= e($w['name']) ?></strong></a><small><?= e($w['sku']) ?></small></div><span class="badge badge-info"><?= (int) $w['qty'] ?> / min <?= (int) $w['min_stock'] ?></span></li>
      <?php endforeach; ?>
      <?php if (!$watch): ?><li class="list-item muted">No products close to their minimum.</li><?php endif; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-head">
      <div><h3><?= icon('bell', 18) ?> Your notifications</h3><p>Alert history generated by the system</p></div>
      <form method="post"><?= Csrf::field() ?><button class="btn btn-xs btn-secondary" type="submit" data-no-busy>Mark all read</button></form>
    </div>
    <ul class="list">
      <?php if (!$notifications): ?><li class="list-item muted">No notifications (low-stock alerts are sent to administrators and managers).</li><?php endif; ?>
      <?php foreach ($notifications as $n):
          $tone = ['low_stock' => 'warning', 'out_of_stock' => 'danger', 'restocked' => 'success', 'system' => 'primary'][$n['type']] ?? 'primary'; ?>
        <li class="list-item" style="<?= $n['is_read'] ? '' : 'background:var(--primary-soft)' ?>">
          <span class="mv-ic tone-<?= $tone ?>"><?= icon($n['type'] === 'restocked' ? 'check' : ($n['type'] === 'system' ? 'info' : 'alert'), 16) ?></span>
          <div class="grow"><strong><?= e($n['title']) ?></strong><small><?= e($n['message']) ?></small></div>
          <small class="nowrap"><?= e(time_ago($n['created_at'])) ?></small>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
