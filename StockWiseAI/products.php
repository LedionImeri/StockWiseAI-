<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

// ----- Delete / deactivate (POST) -----
if (is_post()) {
    Auth::authorize('products.manage');
    Csrf::verify();
    $id = int_input('id');
    $action = (string) input('action');
    $product = Database::one('SELECT * FROM products WHERE id = ?', [$id]);
    if (!$product) {
        flash('error', 'Product not found.');
        redirect('products.php');
    }
    if ($action === 'delete') {
        $hasHistory = (int) Database::value('SELECT COUNT(*) FROM stock_movements WHERE product_id = ?', [$id]) > 0;
        if ($hasHistory) {
            // Keep the audit trail: products with movements are deactivated instead of deleted
            Database::run('UPDATE products SET is_active = 0 WHERE id = ?', [$id]);
            NotificationService::syncProduct($id);
            flash('warning', "“{$product['name']}” has stock history, so it was deactivated instead of deleted (the movement ledger is preserved).");
        } else {
            Database::transaction(function () use ($id) {
                Database::run('DELETE FROM warehouse_stock WHERE product_id = ?', [$id]);
                Database::run('DELETE FROM products WHERE id = ?', [$id]);
            });
            flash('success', "Product “{$product['name']}” was deleted.");
        }
    } elseif ($action === 'activate') {
        Database::run('UPDATE products SET is_active = 1 WHERE id = ?', [$id]);
        NotificationService::syncProduct($id);
        flash('success', "Product “{$product['name']}” is active again.");
    }
    redirect('products.php' . (isset($_POST['return']) ? '?' . preg_replace('/[^\w=&%\-.+]/', '', (string) $_POST['return']) : ''));
}

// ----- Filters -----
$q = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['category'] ?? 0);
$supplierId = (int) ($_GET['supplier'] ?? 0);
$warehouseId = (int) ($_GET['warehouse'] ?? 0);
$status = (string) ($_GET['status'] ?? '');
$sort = (string) ($_GET['sort'] ?? 'name');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) config('app.per_page', 15);

$qtyExpr = $warehouseId
    ? 'COALESCE((SELECT quantity FROM warehouse_stock WHERE product_id = p.id AND warehouse_id = :wh), 0)'
    : 'COALESCE((SELECT SUM(quantity) FROM warehouse_stock WHERE product_id = p.id), 0)';
$where = ['1 = 1'];
$params = [];
if ($warehouseId) {
    $params['wh'] = $warehouseId;
}
if ($q !== '') {
    $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2 OR p.brand LIKE :q3 OR p.barcode LIKE :q4)';
    $params += ['q1' => like($q), 'q2' => like($q), 'q3' => like($q), 'q4' => like($q)];
}
if ($categoryId) {
    $where[] = 'p.category_id = :cat';
    $params['cat'] = $categoryId;
}
if ($supplierId) {
    $where[] = 'p.supplier_id = :sup';
    $params['sup'] = $supplierId;
}
$statusFilter = match ($status) {
    'low'      => "HAVING qty > 0 AND qty <= p.min_stock",
    'out'      => "HAVING qty <= 0",
    'ok'       => "HAVING qty > p.min_stock",
    default    => '',
};
if ($status === 'inactive') {
    $where[] = 'p.is_active = 0';
} elseif ($status !== 'all') {
    $where[] = 'p.is_active = 1';
}
$orderBy = match ($sort) {
    'sku'        => 'p.sku ASC',
    'qty_asc'    => 'qty ASC, p.name',
    'qty_desc'   => 'qty DESC, p.name',
    'value_desc' => 'stock_value DESC',
    'price_desc' => 'p.sale_price DESC',
    'newest'     => 'p.created_at DESC, p.id DESC',
    default      => 'p.name ASC',
};

$base = "SELECT p.*, c.name AS category, c.color, s.name AS supplier, $qtyExpr AS qty, ($qtyExpr) * p.cost_price AS stock_value
         FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN suppliers s ON s.id = p.supplier_id
         WHERE " . implode(' AND ', $where) . " $statusFilter";
// :wh is used twice in $qtyExpr → native prepared statements need unique names
$base = $warehouseId ? preg_replace('/:wh\b/', ':wh2', $base, 1) : $base;
if ($warehouseId) {
    $params['wh2'] = $warehouseId;
}
$countParams = $params;
$total = (int) Database::value("SELECT COUNT(*) FROM ($base) x", $countParams);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$rows = Database::all("$base ORDER BY $orderBy LIMIT " . (($page - 1) * $perPage) . ", $perPage", $params);
$sum = Database::one("SELECT COALESCE(SUM(qty), 0) AS units, COALESCE(SUM(stock_value), 0) AS value FROM ($base) x", $countParams);

$categories = Database::all('SELECT id, name FROM categories ORDER BY name');
$suppliers = Database::all('SELECT id, name FROM suppliers ORDER BY name');
$warehouses = Database::all('SELECT id, code, name FROM warehouses ORDER BY id');

$pageTitle = 'Products';
$pageSubtitle = 'Catalogue and stock levels of every product in the demo warehouse';
$pageActions = '<a class="btn btn-secondary" href="' . e(url('export.php?type=products&' . http_build_query($_GET))) . '">' . icon('download', 16) . ' Export CSV</a>';
if (Auth::can('products.manage')) {
    $pageActions .= '<a class="btn btn-primary" href="' . e(url('product_form.php')) . '">' . icon('plus', 16) . ' New product</a>';
}
require APP_ROOT . '/app/views/layout/header.php';
$returnQs = http_build_query($_GET);
?>
<div class="card">
  <form class="toolbar" method="get">
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, SKU, brand or barcode…" aria-label="Search"></div>
    <select name="category" data-autosubmit aria-label="Category"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= $categoryId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <select name="supplier" data-autosubmit aria-label="Supplier"><option value="">All suppliers</option><?php foreach ($suppliers as $s): ?><option value="<?= $s['id'] ?>" <?= $supplierId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <select name="warehouse" data-autosubmit aria-label="Warehouse"><option value="">All warehouses</option><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['code']) ?> – <?= e($w['name']) ?></option><?php endforeach; ?></select>
    <select name="sort" data-autosubmit aria-label="Sort">
      <?php foreach (['name' => 'Sort: Name A–Z', 'sku' => 'Sort: SKU', 'qty_asc' => 'Sort: Stock (low first)', 'qty_desc' => 'Sort: Stock (high first)', 'value_desc' => 'Sort: Stock value', 'price_desc' => 'Sort: Sale price', 'newest' => 'Sort: Newest'] as $k => $label): ?>
        <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <button class="btn btn-secondary btn-sm" type="submit"><?= icon('filter', 14) ?> Apply</button>
    <?php if ($q || $categoryId || $supplierId || $warehouseId || $status || $sort !== 'name'): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('products.php')) ?>">Reset</a><?php endif; ?>
  </form>
  <div class="toolbar">
    <div class="chips">
      <?php foreach (['' => 'Active', 'ok' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock', 'inactive' => 'Inactive', 'all' => 'All'] as $k => $label): ?>
        <a class="chip<?= $status === $k ? ' active' : '' ?>" href="<?= e(qs(['status' => $k, 'page' => null])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <span class="spacer"></span>
    <span class="muted"><?= num($total) ?> products · <?= num($sum['units'] ?? 0) ?> units · <?= money($sum['value'] ?? 0, 0) ?> at cost</span>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><div class="empty-icon"><?= icon('box', 28) ?></div><h3>No products found</h3><p>Try a different search or filter.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Product</th><th>Category</th><th>Supplier</th><th class="num">Cost</th><th class="num">Price</th><th class="num"><?= $warehouseId ? 'In warehouse' : 'On hand' ?></th><th>Status</th><th class="actions">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p):
        $qty = (int) $p['qty']; $min = (int) $p['min_stock'];
        [$st, , $tone] = stock_status($qty, $min);
        $pct = $min > 0 ? min(100, round($qty / ($min * 2) * 100)) : 100; ?>
      <tr>
        <td><div class="cell-main">
          <span class="thumb" style="background:<?= e($p['color']) ?>1f;color:<?= e($p['color']) ?>"><?= e(mb_substr((string) $p['brand'], 0, 2) ?: 'P') ?></span>
          <div><a href="<?= e(url('product.php?id=' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><small><code><?= e($p['sku']) ?></code> · <?= e($p['brand'] ?? '') ?><?= !(int) $p['is_active'] ? ' · <span class="badge badge-neutral">Inactive</span>' : '' ?></small></div>
        </div></td>
        <td><span class="color-dot" style="background:<?= e($p['color']) ?>"></span><?= e($p['category']) ?></td>
        <td><?= e($p['supplier'] ?? '—') ?></td>
        <td class="num"><?= money($p['cost_price']) ?></td>
        <td class="num"><?= money($p['sale_price']) ?></td>
        <td class="num"><strong><?= num($qty) ?></strong> <small class="muted"><?= e($p['unit']) ?></small><span class="stock-bar"><span style="width:<?= $pct ?>%;background:var(--<?= $tone ?>)"></span></span><br><small class="muted">min <?= $min ?></small></td>
        <td><?= stock_badge($qty, $min) ?></td>
        <td class="actions">
          <a class="btn btn-xs btn-ghost btn-icon" href="<?= e(url('product.php?id=' . $p['id'])) ?>" title="View details"><?= icon('eye', 15) ?></a>
          <?php if (Auth::can('products.manage')): ?>
            <a class="btn btn-xs btn-ghost btn-icon" href="<?= e(url('product_form.php?id=' . $p['id'])) ?>" title="Edit"><?= icon('edit', 15) ?></a>
            <?php if ((int) $p['is_active']): ?>
            <form method="post" style="display:inline" data-confirm="Delete “<?= e($p['name']) ?>”? Products with stock history are deactivated instead, so the ledger stays intact." data-confirm-label="Delete">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
              <button class="btn btn-xs btn-ghost btn-icon" type="submit" title="Delete" data-no-busy><?= icon('trash', 15) ?></button>
            </form>
            <?php else: ?>
            <form method="post" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="action" value="activate"><button class="btn btn-xs btn-secondary" type="submit" data-no-busy>Activate</button></form>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <?php require APP_ROOT . '/app/views/partials/pagination.php'; ?>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
