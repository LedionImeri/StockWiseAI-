<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::authorize('reports.view');

$valid = static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$to = $valid($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
$from = $valid($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-d', strtotime('-89 days'));
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

$k = StatsService::kpis();
$byCat = StatsService::valueByCategory();
$byWh = StatsService::stockByWarehouse();
$summary = StatsService::movementSummary($from, $to);
$weekly = StatsService::weeklyMovements(12);
$slow = StatsService::slowMoving(60, 8);
$suppliers = StatsService::supplierSummary();
$topRange = Database::all(
    "SELECT p.id, p.sku, p.name, p.unit, -SUM(m.quantity) AS issued, -SUM(m.quantity * m.unit_cost) AS value, COUNT(*) AS line_count
     FROM stock_movements m JOIN products p ON p.id = m.product_id
     WHERE m.movement_type = 'ISSUE' AND m.created_at >= ? AND m.created_at < (? + INTERVAL 1 DAY)
     GROUP BY p.id ORDER BY issued DESC LIMIT 10",
    [$from, $to]
);
$recipients = Database::all(
    "SELECT m.issued_to, COUNT(*) AS line_count, -SUM(m.quantity) AS units, -SUM(m.quantity * m.unit_cost) AS value
     FROM stock_movements m WHERE m.movement_type = 'ISSUE' AND m.created_at >= ? AND m.created_at < (? + INTERVAL 1 DAY)
     GROUP BY m.issued_to ORDER BY value DESC LIMIT 8",
    [$from, $to]
);
// Inventory turnover (cost of goods issued in range / average inventory value approximated by current value)
$issuedValue = 0.0;
$receivedValue = 0.0;
foreach ($summary as $s) {
    if ($s['movement_type'] === 'ISSUE') $issuedValue = (float) $s['value'];
    if ($s['movement_type'] === 'RECEIPT') $receivedValue = (float) $s['value'];
}
$days = max(1, (int) round((strtotime($to) - strtotime($from)) / 86400) + 1);
$turnover = (float) $k['cost_value'] > 0 ? $issuedValue / (float) $k['cost_value'] * (365 / $days) : 0;

$pageTitle = 'Reports & Analytics';
$pageSubtitle = 'Inventory valuation, movement analysis and supplier performance — ' . fmt_date($from) . ' to ' . fmt_date($to);
$pageActions = '<button class="btn btn-secondary" type="button" id="print-btn">' . icon('print', 16) . ' Print</button>'
    . '<a class="btn btn-secondary" href="' . e(url('export.php?type=valuation')) . '">' . icon('download', 16) . ' Valuation CSV</a>'
    . '<a class="btn btn-secondary" href="' . e(url('export.php?type=movements&from=' . $from . '&to=' . $to)) . '">' . icon('download', 16) . ' Movements CSV</a>';
$pageScripts = ['charts.js', 'reports.js'];
require APP_ROOT . '/app/views/layout/header.php';
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
$weeklyChart = ['labels' => array_column($weekly, 'label'), 'series' => [
    ['name' => 'Received', 'color' => '--chart-1', 'values' => array_column($weekly, 'received')],
    ['name' => 'Issued', 'color' => '--chart-2', 'values' => array_column($weekly, 'issued')],
]];
$catChart = ['labels' => array_map(static fn($c) => explode(' ', $c['name'])[0], $byCat), 'series' => [
    ['name' => 'Cost value', 'color' => '--chart-1', 'values' => array_map(static fn($c) => round((float) $c['value']), $byCat)],
    ['name' => 'Retail value', 'color' => '--chart-2', 'values' => array_map(static fn($c) => round((float) $c['retail']), $byCat)],
]];
?>
<script type="application/json" id="chart-weekly"><?= json_encode($weeklyChart, $flags) ?></script>
<script type="application/json" id="chart-cat"><?= json_encode($catChart, $flags) ?></script>

<div class="card mb no-print">
  <form class="toolbar" method="get" style="border:0">
    <strong>Period</strong>
    <input type="date" name="from" value="<?= e($from) ?>" aria-label="From">
    <span class="muted">to</span>
    <input type="date" name="to" value="<?= e($to) ?>" aria-label="To">
    <button class="btn btn-primary btn-sm" type="submit">Apply</button>
    <span class="spacer"></span>
    <div class="chips">
      <?php foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '12 months'] as $d => $l): ?>
        <a class="chip<?= $days === $d && $to === date('Y-m-d') ? ' active' : '' ?>" href="<?= e(url('reports.php?from=' . date('Y-m-d', strtotime('-' . ($d - 1) . ' days')) . '&to=' . date('Y-m-d'))) ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </form>
</div>

<div class="grid grid-4 mb">
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Inventory value (cost)</span><span class="kpi-icon tone-primary"><?= icon('money', 20) ?></span></div><div class="kpi-value"><?= money($k['cost_value'], 0) ?></div><div class="kpi-meta">Potential margin <?= money((float) $k['retail_value'] - (float) $k['cost_value'], 0) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Purchased in period</span><span class="kpi-icon tone-success"><?= icon('in', 20) ?></span></div><div class="kpi-value"><?= money($receivedValue, 0) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Issued in period (cost)</span><span class="kpi-icon tone-info"><?= icon('out', 20) ?></span></div><div class="kpi-value"><?= money($issuedValue, 0) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Annualised turnover</span><span class="kpi-icon tone-warning"><?= icon('refresh', 20) ?></span></div><div class="kpi-value"><?= num($turnover, 2) ?>×</div><div class="kpi-meta">issued cost ÷ current stock value</div></div>
</div>

<div class="grid grid-2 mb">
  <div class="card">
    <div class="card-head"><div><h3><?= icon('chart', 18) ?> Weekly movement trend</h3><p>Units received vs issued, last 12 weeks</p></div><div class="chart-legend"><span><i style="background:var(--chart-1)"></i>Received</span><span><i style="background:var(--chart-2)"></i>Issued</span></div></div>
    <div class="card-body"><div class="chart" data-chart="bar" data-source="chart-weekly" data-height="250"></div></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3><?= icon('layers', 18) ?> Valuation by category</h3><p>Cost vs retail value of current stock</p></div><div class="chart-legend"><span><i style="background:var(--chart-1)"></i>Cost</span><span><i style="background:var(--chart-2)"></i>Retail</span></div></div>
    <div class="card-body"><div class="chart" data-chart="bar" data-format="money" data-source="chart-cat" data-height="250"></div></div>
  </div>
</div>

<div class="card mb">
  <div class="card-head"><h3><?= icon('money', 18) ?> Inventory valuation report</h3></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Category</th><th class="num">Products</th><th class="num">Units</th><th class="num">Cost value</th><th class="num">Retail value</th><th class="num">Margin</th><th class="num">Share</th></tr></thead>
    <tbody>
    <?php $tv = max(1, (float) $k['cost_value']); foreach ($byCat as $c): ?>
      <tr><td><span class="color-dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['name']) ?></td><td class="num"><?= (int) $c['products'] ?></td><td class="num"><?= num($c['units']) ?></td><td class="num"><?= money($c['value']) ?></td><td class="num"><?= money($c['retail']) ?></td><td class="num"><?= (float) $c['retail'] > 0 ? num(((float) $c['retail'] - (float) $c['value']) / (float) $c['retail'] * 100, 1) . '%' : '—' ?></td><td class="num"><?= num((float) $c['value'] / $tv * 100, 1) ?>%</td></tr>
    <?php endforeach; ?>
    <tr style="font-weight:700"><td>Total</td><td class="num"><?= (int) $k['products'] ?></td><td class="num"><?= num($k['units']) ?></td><td class="num"><?= money($k['cost_value']) ?></td><td class="num"><?= money($k['retail_value']) ?></td><td class="num"><?= (float) $k['retail_value'] > 0 ? num(((float) $k['retail_value'] - (float) $k['cost_value']) / (float) $k['retail_value'] * 100, 1) . '%' : '—' ?></td><td class="num">100%</td></tr>
    </tbody>
  </table></div>
</div>

<div class="grid grid-2 mb">
  <div class="card">
    <div class="card-head"><h3><?= icon('history', 18) ?> Movement summary (period)</h3></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Type</th><th class="num">Lines</th><th class="num">Units</th><th class="num">Value</th></tr></thead>
      <tbody>
      <?php if (!$summary): ?><tr><td colspan="4" class="muted">No movements in this period.</td></tr><?php endif; ?>
      <?php foreach ($summary as $s): ?><tr><td><?= movement_badge($s['movement_type']) ?></td><td class="num"><?= (int) $s['line_count'] ?></td><td class="num"><?= num($s['units']) ?></td><td class="num"><?= money($s['value']) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="card-head" style="border-top:1px solid var(--border)"><h3><?= icon('warehouse', 18) ?> Stock by warehouse</h3></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Warehouse</th><th class="num">SKUs</th><th class="num">Units</th><th class="num">Value</th><th class="num">Capacity</th></tr></thead>
      <tbody><?php foreach ($byWh as $w): ?><tr><td><?= e($w['code']) ?> · <?= e($w['city']) ?></td><td class="num"><?= (int) $w['sku_count'] ?></td><td class="num"><?= num($w['units']) ?></td><td class="num"><?= money($w['value'], 0) ?></td><td class="num"><?= $w['capacity_units'] > 0 ? num($w['units'] / $w['capacity_units'] * 100, 1) . '%' : '—' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-head"><h3><?= icon('out', 18) ?> Top issued products (period)</h3></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>#</th><th>Product</th><th class="num">Lines</th><th class="num">Units</th><th class="num">Cost value</th></tr></thead>
      <tbody>
      <?php if (!$topRange): ?><tr><td colspan="5" class="muted">No issues in this period.</td></tr><?php endif; ?>
      <?php foreach ($topRange as $i => $t): ?><tr><td><?= $i + 1 ?></td><td><a href="<?= e(url('product.php?id=' . $t['id'])) ?>"><?= e($t['name']) ?></a></td><td class="num"><?= (int) $t['line_count'] ?></td><td class="num"><?= num($t['issued']) ?></td><td class="num"><?= money($t['value'], 0) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="card-head" style="border-top:1px solid var(--border)"><h3><?= icon('users', 18) ?> Consumption by recipient (period)</h3></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Recipient</th><th class="num">Issues</th><th class="num">Units</th><th class="num">Value</th></tr></thead>
      <tbody><?php foreach ($recipients as $r): ?><tr><td><?= e($r['issued_to'] ?? '—') ?></td><td class="num"><?= (int) $r['line_count'] ?></td><td class="num"><?= num($r['units']) ?></td><td class="num"><?= money($r['value'], 0) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><div><h3><?= icon('info', 18) ?> Slow-moving stock</h3><p>No issues in the last 60 days, ranked by tied-up capital</p></div></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Product</th><th class="num">On hand</th><th class="num">Value</th><th>Last issue</th></tr></thead>
      <tbody>
      <?php if (!$slow): ?><tr><td colspan="4" class="muted">No slow movers.</td></tr><?php endif; ?>
      <?php foreach ($slow as $s): ?><tr><td><a href="<?= e(url('product.php?id=' . $s['id'])) ?>"><?= e($s['name']) ?></a></td><td class="num"><?= num($s['qty']) ?></td><td class="num"><?= money($s['value'], 0) ?></td><td><?= e($s['last_issue'] ? fmt_date($s['last_issue']) : 'Never') ?></td></tr><?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-head"><h3><?= icon('truck', 18) ?> Supplier performance</h3></div>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Supplier</th><th class="num">Products</th><th class="num">Receipts</th><th class="num">Purchased</th><th class="num">Lead</th><th>Last delivery</th></tr></thead>
      <tbody><?php foreach ($suppliers as $s): ?><tr><td><?= e($s['name']) ?></td><td class="num"><?= (int) $s['products'] ?></td><td class="num"><?= (int) $s['receipts'] ?></td><td class="num"><?= money($s['purchased_value'], 0) ?></td><td class="num"><?= (int) $s['lead_time_days'] ?> d</td><td><?= e(fmt_date($s['last_receipt'])) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
