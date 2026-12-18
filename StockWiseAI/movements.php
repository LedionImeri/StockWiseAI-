<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

$f = MovementQuery::filters($_GET);
[$from, $params] = MovementQuery::build($f);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$summary = Database::one(
    "SELECT COUNT(*) AS line_count,
            COALESCE(SUM(CASE WHEN m.quantity > 0 THEN m.quantity END), 0) AS units_in,
            COALESCE(-SUM(CASE WHEN m.quantity < 0 THEN m.quantity END), 0) AS units_out
     $from",
    $params
);
$total = (int) $summary['line_count'];
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$rows = Database::all(MovementQuery::SELECT . $from . ' ORDER BY m.created_at DESC, m.id DESC LIMIT ' . (($page - 1) * $perPage) . ", $perPage", $params);

$warehouses = Database::all('SELECT id, code FROM warehouses ORDER BY id');
$users = Database::all('SELECT id, full_name FROM users ORDER BY full_name');
$products = Database::all('SELECT id, sku, name FROM products ORDER BY name');
$hasFilter = array_filter($f) !== [];

$pageTitle = 'Movement History';
$pageSubtitle = 'Complete, immutable ledger of every stock change';
$pageActions = '<a class="btn btn-secondary" href="' . e(url('export.php?type=movements&' . http_build_query($_GET))) . '">' . icon('download', 16) . ' Export CSV</a>';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-3 mb">
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Ledger entries<?= $hasFilter ? ' (filtered)' : '' ?></span><span class="kpi-icon tone-primary"><?= icon('history', 20) ?></span></div><div class="kpi-value"><?= num($total) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Units in</span><span class="kpi-icon tone-success"><?= icon('in', 20) ?></span></div><div class="kpi-value text-success">+<?= num($summary['units_in']) ?></div></div>
  <div class="card kpi"><div class="kpi-top"><span class="kpi-label">Units out</span><span class="kpi-icon tone-danger"><?= icon('out', 20) ?></span></div><div class="kpi-value text-danger">−<?= num($summary['units_out']) ?></div></div>
</div>
<div class="card">
  <form class="toolbar" method="get">
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Product, SKU, document, reference, recipient…" aria-label="Search movements"></div>
    <select name="type" aria-label="Type"><option value="">All types</option>
      <?php foreach (['RECEIPT' => 'Receipts', 'ISSUE' => 'Issues', 'TRANSFER' => 'Transfers (in + out)', 'TRANSFER_IN' => 'Transfer in', 'TRANSFER_OUT' => 'Transfer out', 'ADJUSTMENT' => 'Adjustments'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <select name="warehouse" aria-label="Warehouse"><option value="">All warehouses</option><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= $f['warehouse'] === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['code']) ?></option><?php endforeach; ?></select>
    <select name="product" aria-label="Product" style="max-width:220px"><option value="">All products</option><?php foreach ($products as $p): ?><option value="<?= $p['id'] ?>" <?= $f['product'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['sku']) ?></option><?php endforeach; ?></select>
    <select name="user" aria-label="User"><option value="">All users</option><?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $f['user'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select>
    <input type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From date" title="From">
    <input type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To date" title="To">
    <button class="btn btn-secondary btn-sm" type="submit"><?= icon('filter', 14) ?> Filter</button>
    <?php if ($hasFilter): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('movements.php')) ?>">Reset</a><?php endif; ?>
  </form>
  <?php if (!$rows): ?>
    <div class="empty-state"><div class="empty-icon"><?= icon('history', 28) ?></div><h3>No movements match these filters</h3></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Date &amp; time</th><th>Document</th><th>Type</th><th>Product</th><th>Warehouse</th><th>Supplier / recipient</th><th>Reference</th><th class="num">Qty</th><th class="num">Balance</th><th class="num">Value</th><th>User</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $m): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
        <td><code><?= e($m['document_no']) ?></code></td>
        <td><?= movement_badge($m['movement_type']) ?></td>
        <td><a href="<?= e(url('product.php?id=' . $m['product_id'])) ?>"><?= e($m['product']) ?></a><br><small class="muted"><?= e($m['sku']) ?></small></td>
        <td><?= e($m['warehouse_code']) ?></td>
        <td><?= e($m['supplier'] ?? $m['issued_to'] ?? ($m['notes'] ?? '—')) ?></td>
        <td><?= e($m['reference_no'] ?? '—') ?></td>
        <td class="num <?= $m['quantity'] > 0 ? 'qty-pos' : 'qty-neg' ?>"><?= $m['quantity'] > 0 ? '+' : '−' ?><?= num(abs((int) $m['quantity'])) ?></td>
        <td class="num"><?= num($m['balance_after']) ?></td>
        <td class="num"><?= money(abs((int) $m['quantity']) * (float) $m['unit_cost']) ?></td>
        <td><?= e($m['user'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <?php require APP_ROOT . '/app/views/partials/pagination.php'; ?>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
