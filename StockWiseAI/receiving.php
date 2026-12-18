<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

if (is_post()) {
    Auth::authorize('stock.operate');
    Csrf::verify();
    $v = Validator::make($_POST, [
        'product_id'   => 'required|int',
        'warehouse_id' => 'required|int',
        'quantity'     => 'required|int|min_value:1|max_value:1000000',
        'unit_cost'    => 'num|min_value:0|max_value:9999999',
        'supplier_id'  => 'int',
        'reference_no' => 'max:60',
        'notes'        => 'max:255',
    ]);
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        redirect('receiving.php');
    }
    $d = $v->data();
    try {
        $r = InventoryService::receive((int) $d['product_id'], (int) $d['warehouse_id'], (int) $d['quantity'], $d['unit_cost'] !== null ? (float) $d['unit_cost'] : null,
            $d['supplier_id'] ? (int) $d['supplier_id'] : null, $d['reference_no'], $d['notes'], (int) $user['id']);
        clear_old();
        flash('success', sprintf('%s recorded: %d units of “%s” received. New balance in warehouse: %d.', $r['document_no'], $d['quantity'], $r['product'], $r['balance']));
    } catch (InventoryException $e) {
        flash('error', $e->getMessage());
        keep_old($_POST);
    }
    redirect('receiving.php');
}

$selectedProduct = (int) old('product_id', $_GET['product_id'] ?? 0);
$warehouses = Database::all('SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY id');
$suppliers = Database::all('SELECT id, name FROM suppliers WHERE is_active = 1 ORDER BY name');
$recent = Database::all(
    "SELECT m.*, p.name AS product, p.sku, p.unit, w.code AS wh, s.name AS supplier, u.full_name AS user
     FROM stock_movements m JOIN products p ON p.id = m.product_id JOIN warehouses w ON w.id = m.warehouse_id
     LEFT JOIN suppliers s ON s.id = m.supplier_id LEFT JOIN users u ON u.id = m.user_id
     WHERE m.movement_type = 'RECEIPT' ORDER BY m.created_at DESC, m.id DESC LIMIT 15"
);
$month = Database::one("SELECT COUNT(*) AS n, COALESCE(SUM(quantity), 0) AS units, COALESCE(SUM(quantity * unit_cost), 0) AS value FROM stock_movements WHERE movement_type = 'RECEIPT' AND created_at >= NOW() - INTERVAL 30 DAY");

$pageTitle = 'Stock Receiving';
$pageSubtitle = 'Record goods received from suppliers — stock increases immediately';
$pageActions = '<a class="btn btn-secondary" href="' . e(url('movements.php?type=RECEIPT')) . '">' . icon('history', 16) . ' All receipts</a>';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-main">
  <div>
  <?php if (Auth::can('stock.operate')): ?>
    <div class="card mb">
      <div class="card-head"><div><h3><?= icon('in', 18) ?> New goods received note (GRN)</h3><p>The document number is generated automatically.</p></div></div>
      <form method="post" class="card-body form-grid" data-stock-form="receive" novalidate>
        <?= Csrf::field() ?>
        <div class="field full"><label for="product_id">Product <span class="req">*</span></label><?php require APP_ROOT . '/app/views/partials/product_select.php'; ?></div>
        <div class="field"><label for="warehouse_id">Receiving warehouse <span class="req">*</span></label>
          <select id="warehouse_id" name="warehouse_id" required><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= (string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="supplier_id">Supplier</label>
          <select id="supplier_id" name="supplier_id"><option value="">— Select —</option><?php foreach ($suppliers as $s): ?><option value="<?= $s['id'] ?>" <?= (string) old('supplier_id') === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="quantity">Quantity received <span class="req">*</span></label><input type="number" min="1" id="quantity" name="quantity" required value="<?= e(old('quantity', $_GET['quantity'] ?? '')) ?>"></div>
        <div class="field"><label for="unit_cost">Unit cost</label><div class="input-group"><span class="addon"><?= e(config('app.currency')) ?></span><input type="number" step="0.01" min="0" id="unit_cost" name="unit_cost" value="<?= e(old('unit_cost')) ?>"></div></div>
        <div class="field"><label for="reference_no">PO / invoice number</label><input id="reference_no" name="reference_no" maxlength="60" placeholder="PO-2026-0116" value="<?= e(old('reference_no')) ?>"></div>
        <div class="field"><label for="notes">Notes</label><input id="notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>"></div>
        <div class="full"><div class="stock-preview" id="stock-preview"></div></div>
        <div class="full form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Record receipt</button></div>
      </form>
    </div>
  <?php endif; ?>
    <div class="card">
      <div class="card-head"><h3><?= icon('history', 18) ?> Recent receipts</h3></div>
      <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Date</th><th>GRN</th><th>Product</th><th>WH</th><th>Supplier / PO</th><th class="num">Qty</th><th class="num">Value</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $m): ?>
          <tr>
            <td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
            <td><code><?= e($m['document_no']) ?></code></td>
            <td><a href="<?= e(url('product.php?id=' . $m['product_id'])) ?>"><?= e($m['product']) ?></a></td>
            <td><?= e($m['wh']) ?></td>
            <td><?= e($m['supplier'] ?? '—') ?><br><small class="muted"><?= e($m['reference_no'] ?? '') ?></small></td>
            <td class="num qty-pos">+<?= num($m['quantity']) ?></td>
            <td class="num"><?= money((int) $m['quantity'] * (float) $m['unit_cost']) ?></td>
            <td><?= e($m['user'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>
  <div>
    <div class="card kpi mb"><div class="kpi-top"><span class="kpi-label">Receipts · last 30 days</span><span class="kpi-icon tone-success"><?= icon('in', 20) ?></span></div><div class="kpi-value"><?= (int) $month['n'] ?></div><div class="kpi-meta"><?= num($month['units']) ?> units · <?= money($month['value'], 0) ?></div></div>
    <div class="card">
      <div class="card-head"><h3><?= icon('alert', 18) ?> Waiting for replenishment</h3></div>
      <ul class="list">
        <?php foreach (StatsService::lowStock(8) as $p): ?>
          <li class="list-item"><div class="grow"><strong><?= e($p['name']) ?></strong><small><?= (int) $p['qty'] ?> on hand · min <?= (int) $p['min_stock'] ?> · <?= e($p['supplier'] ?? '') ?></small></div><a class="btn btn-xs btn-secondary" href="<?= e(url('receiving.php?product_id=' . $p['id'] . '&quantity=' . $p['suggested_qty'])) ?>">+<?= (int) $p['suggested_qty'] ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
