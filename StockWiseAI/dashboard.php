<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

$k = StatsService::kpis();
$daily = StatsService::dailyMovements(30);
$byCat = StatsService::valueByCategory();
$byWh = StatsService::stockByWarehouse();
$low = StatsService::lowStock(6);
$top = StatsService::topIssued(30, 5);
$recent = StatsService::recentMovements(8);
$alerts = (int) $k['low_stock'] + (int) $k['out_of_stock'];

$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$pageTitle = $greet . ', ' . explode(' ', $user['full_name'])[0];
$pageSubtitle = 'Live overview of ' . config('app.demo_name') . ' · ' . date('l, d F Y');
$activeNav = 'dashboard';
$pageActions = '';
if (Auth::can('stock.operate')) {
    $pageActions .= '<a class="btn btn-secondary" href="' . e(url('issuing.php')) . '">' . icon('out', 16) . ' Issue stock</a>'
        . '<a class="btn btn-primary" href="' . e(url('receiving.php')) . '">' . icon('in', 16) . ' Receive stock</a>';
}
$pageScripts = ['charts.js'];
require APP_ROOT . '/app/views/layout/header.php';

$lineData = ['title' => 'Stock movements', 'labels' => array_column($daily, 'label'), 'series' => [
    ['name' => 'Received', 'color' => '--chart-1', 'values' => array_column($daily, 'received')],
    ['name' => 'Issued', 'color' => '--chart-2', 'values' => array_column($daily, 'issued')],
]];
$donutData = ['money' => true, 'centerLabel' => 'Stock value', 'items' => array_map(static fn($c) => ['label' => $c['name'], 'value' => round((float) $c['value'], 2), 'color' => $c['color']], $byCat)];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
?>
<script type="application/json" id="chart-daily"><?= json_encode($lineData, $jsonFlags) ?></script>
<script type="application/json" id="chart-category"><?= json_encode($donutData, $jsonFlags) ?></script>

<div class="grid grid-4 mb">
  <div class="card kpi">
    <div class="kpi-top"><span class="kpi-label">Inventory value (cost)</span><span class="kpi-icon tone-primary"><?= icon('money', 20) ?></span></div>
    <div class="kpi-value"><?= money($k['cost_value'], 0) ?></div>
    <div class="kpi-meta">Retail value <?= money($k['retail_value'], 0) ?></div>
  </div>
  <div class="card kpi">
    <div class="kpi-top"><span class="kpi-label">Units on hand</span><span class="kpi-icon tone-info"><?= icon('box', 20) ?></span></div>
    <div class="kpi-value"><?= num($k['units']) ?></div>
    <div class="kpi-meta"><?= (int) $k['products'] ?> active products · <?= (int) $k['warehouses'] ?> warehouses</div>
  </div>
  <div class="card kpi">
    <div class="kpi-top"><span class="kpi-label">Low-stock alerts</span><span class="kpi-icon <?= $alerts ? 'tone-danger' : 'tone-success' ?>"><?= icon('alert', 20) ?></span></div>
    <div class="kpi-value"><?= $alerts ?></div>
    <div class="kpi-meta"><span class="text-warning"><?= (int) $k['low_stock'] ?> low</span> · <span class="text-danger"><?= (int) $k['out_of_stock'] ?> out of stock</span></div>
  </div>
  <div class="card kpi">
    <div class="kpi-top"><span class="kpi-label">Movements · last 30 days</span><span class="kpi-icon tone-success"><?= icon('transfer', 20) ?></span></div>
    <div class="kpi-value"><?= (int) $k['receipts'] + (int) $k['issues'] + (int) $k['transfers'] ?></div>
    <div class="kpi-meta"><span class="trend-up">+<?= num($k['received_units']) ?> in</span> · <span class="trend-down">−<?= num($k['issued_units']) ?> out</span> · <?= (int) $k['transfers'] ?> transfers</div>
  </div>
</div>

<div class="grid grid-main mb">
  <div class="card">
    <div class="card-head">
      <div><h3><?= icon('chart', 18) ?> Stock movements</h3><p>Units received vs issued per day, last 30 days</p></div>
      <div class="chart-legend"><span><i style="background:var(--chart-1)"></i>Received</span><span><i style="background:var(--chart-2)"></i>Issued</span></div>
    </div>
    <div class="card-body"><div class="chart" data-chart="line" data-source="chart-daily" data-height="270"></div></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3><?= icon('layers', 18) ?> Value by category</h3><p>Stock valued at cost price</p></div></div>
    <div class="card-body">
      <div class="donut-wrap">
        <div class="chart" data-chart="donut" data-source="chart-category"></div>
        <div class="legend-list">
          <?php foreach ($byCat as $c): ?>
            <div class="legend-row"><i class="color-dot" style="background:<?= e($c['color']) ?>"></i><span><?= e($c['name']) ?></span><span class="v"><?= money($c['value'], 0) ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="grid grid-main mb">
  <div class="card">
    <div class="card-head">
      <div><h3><?= icon('alert', 18) ?> Products needing replenishment</h3><p>At or below their minimum stock level</p></div>
      <a class="btn btn-sm btn-secondary" href="<?= e(url('alerts.php')) ?>">View all alerts</a>
    </div>
    <?php if (!$low): ?>
      <div class="empty-state"><div class="empty-icon"><?= icon('check', 28) ?></div><h3>All stock levels are healthy</h3><p>No product is at or below its minimum level.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Product</th><th class="num">On hand</th><th class="num">Minimum</th><th>Status</th><th class="num">Suggested order</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($low as $p): ?>
        <tr>
          <td><a href="<?= e(url('product.php?id=' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><br><small class="muted"><?= e($p['sku']) ?> · <?= e($p['supplier'] ?? 'No supplier') ?></small></td>
          <td class="num"><strong><?= (int) $p['qty'] ?></strong></td>
          <td class="num"><?= (int) $p['min_stock'] ?></td>
          <td><?= stock_badge((int) $p['qty'], (int) $p['min_stock']) ?></td>
          <td class="num"><?= (int) $p['suggested_qty'] ?> <?= e($p['unit']) ?></td>
          <td class="actions"><?php if (Auth::can('stock.operate')): ?><a class="btn btn-xs btn-secondary" href="<?= e(url('receiving.php?product_id=' . $p['id'] . '&quantity=' . $p['suggested_qty'])) ?>">Receive</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3><?= icon('warehouse', 18) ?> Warehouses</h3><p>Units and value per location</p></div></div>
    <ul class="list">
      <?php foreach ($byWh as $w):
          $pct = $w['capacity_units'] > 0 ? min(100, round($w['units'] / $w['capacity_units'] * 100)) : 0; ?>
        <li class="list-item" style="display:block">
          <div class="flex between"><strong><?= e($w['code']) ?> · <?= e($w['city']) ?></strong><span class="muted"><?= num($w['units']) ?> / <?= num($w['capacity_units']) ?> units</span></div>
          <div class="progress" style="margin:8px 0 6px"><span style="width:<?= $pct ?>%"></span></div>
          <small><?= (int) $w['sku_count'] ?> SKUs in stock · value <?= money($w['value'], 0) ?> · <?= $pct ?>% capacity used</small>
        </li>
      <?php endforeach; ?>
    </ul>
    <div class="card-head" style="border-top:1px solid var(--border)"><div><h3><?= icon('out', 18) ?> Top issued · 30 days</h3></div></div>
    <ul class="list">
      <?php if (!$top): ?><li class="list-item muted">No issues in the last 30 days.</li><?php endif; ?>
      <?php foreach ($top as $i => $t): ?>
        <li class="list-item"><span class="badge badge-neutral">#<?= $i + 1 ?></span><div class="grow"><strong><?= e($t['name']) ?></strong><small><?= e($t['sku']) ?></small></div><strong><?= num($t['issued']) ?> <small><?= e($t['unit']) ?></small></strong></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div><h3><?= icon('history', 18) ?> Recent stock movements</h3><p>Latest entries in the inventory ledger</p></div>
    <a class="btn btn-sm btn-secondary" href="<?= e(url('movements.php')) ?>">Full history</a>
  </div>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Date</th><th>Document</th><th>Type</th><th>Product</th><th>Warehouse</th><th class="num">Qty</th><th class="num">Balance</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $m): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
        <td><code><?= e($m['document_no']) ?></code></td>
        <td><?= movement_badge($m['movement_type']) ?></td>
        <td><a href="<?= e(url('product.php?id=' . $m['product_id'])) ?>"><?= e($m['product']) ?></a></td>
        <td><?= e($m['warehouse_code']) ?></td>
        <td class="num <?= $m['quantity'] > 0 ? 'qty-pos' : 'qty-neg' ?>"><?= $m['quantity'] > 0 ? '+' : '−' ?><?= num(abs((int) $m['quantity'])) ?></td>
        <td class="num"><?= num($m['balance_after']) ?></td>
        <td><?= e($m['user'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
