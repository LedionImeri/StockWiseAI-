<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

$id = (int) ($_GET['id'] ?? 0);
$p = Database::one(
    'SELECT p.*, c.name AS category, c.color, s.name AS supplier, s.lead_time_days, s.email AS supplier_email, s.phone AS supplier_phone
     FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN suppliers s ON s.id = p.supplier_id WHERE p.id = ?',
    [$id]
);
if (!$p) {
    flash('error', 'Product not found.');
    redirect('products.php');
}
$stock = Database::all(
    'SELECT w.id, w.code, w.name, w.city, COALESCE(ws.quantity, 0) AS quantity, ws.bin_location, ws.updated_at
     FROM warehouses w LEFT JOIN warehouse_stock ws ON ws.warehouse_id = w.id AND ws.product_id = ? ORDER BY w.id',
    [$id]
);
$total = array_sum(array_map(static fn($r) => (int) $r['quantity'], $stock));
$movements = Database::all(
    'SELECT m.*, w.code AS warehouse_code, u.full_name AS user, s.name AS supplier
     FROM stock_movements m JOIN warehouses w ON w.id = m.warehouse_id LEFT JOIN users u ON u.id = m.user_id LEFT JOIN suppliers s ON s.id = m.supplier_id
     WHERE m.product_id = ? ORDER BY m.created_at DESC, m.id DESC LIMIT 25',
    [$id]
);
$stats = Database::one(
    "SELECT COALESCE(SUM(CASE WHEN movement_type = 'RECEIPT' THEN quantity END), 0) AS received,
            COALESCE(-SUM(CASE WHEN movement_type = 'ISSUE' THEN quantity END), 0) AS issued,
            COALESCE(-SUM(CASE WHEN movement_type = 'ISSUE' AND created_at >= NOW() - INTERVAL 30 DAY THEN quantity END), 0) AS issued_30d,
            MAX(CASE WHEN movement_type = 'RECEIPT' THEN created_at END) AS last_receipt,
            MAX(CASE WHEN movement_type = 'ISSUE' THEN created_at END) AS last_issue
     FROM stock_movements WHERE product_id = ?",
    [$id]
);
// 60-day stock level trend reconstructed from the ledger
$trend = [];
$level = $total;
$byDay = [];
foreach (Database::all("SELECT DATE(created_at) d, SUM(quantity) q FROM stock_movements WHERE product_id = ? AND created_at >= CURDATE() - INTERVAL 59 DAY GROUP BY DATE(created_at)", [$id]) as $r) {
    $byDay[$r['d']] = (int) $r['q'];
}
for ($i = 0; $i < 60; $i++) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $trend[] = ['label' => date('d M', strtotime($d)), 'v' => $level];
    $level -= $byDay[$d] ?? 0;
}
$trend = array_reverse($trend);
$daily = (int) $stats['issued_30d'] / 30;
$daysCover = $daily > 0 ? (int) floor($total / $daily) : null;
$suggested = StatsService::suggestedOrderQty($total, (int) $p['min_stock'], (int) $p['reorder_qty'], (int) $stats['issued_30d'], (int) ($p['lead_time_days'] ?? 7));

$pageTitle = $p['name'];
$activeNav = 'products';
$breadcrumb = '<a href="' . e(url('products.php')) . '">Products</a> / ' . e($p['sku']);
$pageActions = '';
if (Auth::can('stock.operate') && (int) $p['is_active']) {
    $pageActions .= '<a class="btn btn-secondary" href="' . e(url('transfers.php?product_id=' . $id)) . '">' . icon('transfer', 16) . ' Transfer</a>'
        . '<a class="btn btn-secondary" href="' . e(url('issuing.php?product_id=' . $id)) . '">' . icon('out', 16) . ' Issue</a>'
        . '<a class="btn btn-secondary" href="' . e(url('receiving.php?product_id=' . $id)) . '">' . icon('in', 16) . ' Receive</a>';
}
if (Auth::can('products.manage')) {
    $pageActions .= '<a class="btn btn-primary" href="' . e(url('product_form.php?id=' . $id)) . '">' . icon('edit', 16) . ' Edit</a>';
}
$pageScripts = ['charts.js'];
require APP_ROOT . '/app/views/layout/header.php';
$chart = ['labels' => array_column($trend, 'label'), 'series' => [['name' => 'Units on hand', 'color' => '--chart-1', 'values' => array_column($trend, 'v')]]];
?>
<script type="application/json" id="chart-trend"><?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="grid grid-main mb">
  <div class="card">
    <div class="hero-product">
      <span class="thumb" style="background:<?= e($p['color']) ?>1f;color:<?= e($p['color']) ?>"><?= e(mb_substr((string) $p['brand'], 0, 2) ?: 'P') ?></span>
      <div>
        <div class="flex wrap"><code><?= e($p['sku']) ?></code><?= stock_badge($total, (int) $p['min_stock']) ?><?= !(int) $p['is_active'] ? '<span class="badge badge-neutral">Inactive</span>' : '' ?></div>
        <p class="muted" style="margin:6px 0 0"><?= e($p['description'] ?: 'No description.') ?></p>
      </div>
    </div>
    <div class="stat-inline">
      <div><small>Total on hand</small><strong><?= num($total) ?> <small class="muted"><?= e($p['unit']) ?></small></strong></div>
      <div><small>Stock value (cost)</small><strong><?= money($total * (float) $p['cost_price']) ?></strong></div>
      <div><small>Issued · 30 days</small><strong><?= num($stats['issued_30d']) ?></strong></div>
      <div><small>Days of cover</small><strong><?= $daysCover === null ? '—' : $daysCover . ' d' ?></strong></div>
      <div><small>Suggested order</small><strong><?= $total <= (int) $p['min_stock'] ? num($suggested) : '—' ?></strong></div>
    </div>
    <div class="card-head" style="border-top:1px solid var(--border)"><div><h3><?= icon('chart', 18) ?> Stock level · last 60 days</h3><p>Reconstructed from the movement ledger</p></div></div>
    <div class="card-body"><div class="chart" data-chart="line" data-source="chart-trend" data-height="200"></div></div>
  </div>
  <div>
    <div class="card mb">
      <div class="card-head"><h3><?= icon('info', 18) ?> Details</h3></div>
      <dl class="detail-grid" style="margin:0">
        <div><dt>Category</dt><dd><span class="color-dot" style="background:<?= e($p['color']) ?>"></span><?= e($p['category']) ?></dd></div>
        <div><dt>Brand</dt><dd><?= e($p['brand'] ?: '—') ?></dd></div>
        <div><dt>Cost price</dt><dd><?= money($p['cost_price']) ?></dd></div>
        <div><dt>Sale price</dt><dd><?= money($p['sale_price']) ?></dd></div>
        <div><dt>Margin</dt><dd><?= (float) $p['sale_price'] > 0 ? num(((float) $p['sale_price'] - (float) $p['cost_price']) / (float) $p['sale_price'] * 100, 1) . '%' : '—' ?></dd></div>
        <div><dt>Unit</dt><dd><?= e($p['unit']) ?></dd></div>
        <div><dt>Minimum stock</dt><dd><?= (int) $p['min_stock'] ?></dd></div>
        <div><dt>Reorder quantity</dt><dd><?= (int) $p['reorder_qty'] ?></dd></div>
        <div><dt>Barcode</dt><dd><code><?= e($p['barcode'] ?: '—') ?></code></dd></div>
        <div><dt>Created</dt><dd><?= e(fmt_date($p['created_at'])) ?></dd></div>
      </dl>
    </div>
    <div class="card">
      <div class="card-head"><h3><?= icon('truck', 18) ?> Supplier</h3></div>
      <div class="card-body">
        <?php if ($p['supplier']): ?>
          <strong><?= e($p['supplier']) ?></strong>
          <div class="entity-meta" style="margin-top:8px"><span><?= icon('history', 14) ?> Lead time <?= (int) $p['lead_time_days'] ?> days</span><span><?= e($p['supplier_email'] ?? '') ?></span><span><?= e($p['supplier_phone'] ?? '') ?></span></div>
          <div class="muted" style="margin-top:8px">Last receipt: <?= e(fmt_date($stats['last_receipt'])) ?> · Last issue: <?= e(fmt_date($stats['last_issue'])) ?></div>
        <?php else: ?><span class="muted">No preferred supplier.</span><?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card mb">
  <div class="card-head"><h3><?= icon('warehouse', 18) ?> Stock per warehouse</h3></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Warehouse</th><th>Bin location</th><th class="num">Quantity</th><th class="num">Value</th><th>Last change</th></tr></thead>
    <tbody>
    <?php foreach ($stock as $s): ?>
      <tr><td><strong><?= e($s['code']) ?></strong> · <?= e($s['name']) ?></td><td><code><?= e($s['bin_location'] ?: '—') ?></code></td><td class="num"><strong><?= num($s['quantity']) ?></strong></td><td class="num"><?= money((int) $s['quantity'] * (float) $p['cost_price']) ?></td><td><?= e(time_ago($s['updated_at'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card">
  <div class="card-head">
    <div><h3><?= icon('history', 18) ?> Movement history</h3><p>Latest 25 ledger entries for this product</p></div>
    <a class="btn btn-sm btn-secondary" href="<?= e(url('movements.php?product=' . $id)) ?>">All movements</a>
  </div>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Date</th><th>Document</th><th>Type</th><th>Warehouse</th><th>Party / reference</th><th class="num">Qty</th><th class="num">Balance</th><th>By</th></tr></thead>
    <tbody>
    <?php if (!$movements): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:30px">No movements yet.</td></tr><?php endif; ?>
    <?php foreach ($movements as $m): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
        <td><code><?= e($m['document_no']) ?></code></td>
        <td><?= movement_badge($m['movement_type']) ?></td>
        <td><?= e($m['warehouse_code']) ?></td>
        <td><?= e($m['supplier'] ?? $m['issued_to'] ?? $m['notes'] ?? '—') ?><?= $m['reference_no'] ? '<br><small class="muted">' . e($m['reference_no']) . '</small>' : '' ?></td>
        <td class="num <?= $m['quantity'] > 0 ? 'qty-pos' : 'qty-neg' ?>"><?= $m['quantity'] > 0 ? '+' : '−' ?><?= num(abs((int) $m['quantity'])) ?></td>
        <td class="num"><?= num($m['balance_after']) ?></td>
        <td><?= e($m['user'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
