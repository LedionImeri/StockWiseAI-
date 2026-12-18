<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

if (is_post()) {
    Auth::authorize('stock.operate');
    Csrf::verify();
    $v = Validator::make($_POST, [
        'product_id'        => 'required|int',
        'from_warehouse_id' => 'required|int',
        'to_warehouse_id'   => 'required|int',
        'quantity'          => 'required|int|min_value:1|max_value:1000000',
        'notes'             => 'max:255',
    ]);
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        redirect('transfers.php');
    }
    $d = $v->data();
    try {
        $r = InventoryService::transfer((int) $d['product_id'], (int) $d['from_warehouse_id'], (int) $d['to_warehouse_id'], (int) $d['quantity'], $d['notes'], (int) $user['id']);
        clear_old();
        flash('success', sprintf('%s completed: %d units of “%s” moved. Source now %d, destination now %d.', $r['document_no'], $d['quantity'], $r['product'], $r['from_balance'], $r['to_balance']));
    } catch (InventoryException $e) {
        flash('error', $e->getMessage());
        keep_old($_POST);
    }
    redirect('transfers.php');
}

$selectedProduct = (int) old('product_id', $_GET['product_id'] ?? 0);
$warehouses = Database::all('SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY id');
$rows = Database::all(
    'SELECT t.*, p.name AS product, p.sku, p.unit, wf.code AS from_code, wt.code AS to_code, u.full_name AS user
     FROM stock_transfers t JOIN products p ON p.id = t.product_id JOIN warehouses wf ON wf.id = t.from_warehouse_id
     JOIN warehouses wt ON wt.id = t.to_warehouse_id LEFT JOIN users u ON u.id = t.user_id
     ORDER BY t.created_at DESC, t.id DESC LIMIT 25'
);
$defaultTo = $warehouses[1]['id'] ?? '';

$pageTitle = 'Warehouse Transfers';
$pageSubtitle = 'Move stock between locations — both sides are updated in one transaction';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-main">
  <div>
  <?php if (Auth::can('stock.operate')): ?>
    <div class="card mb">
      <div class="card-head"><div><h3><?= icon('transfer', 18) ?> New transfer</h3><p>Creates a TRANSFER_OUT and a TRANSFER_IN ledger entry with the same document number.</p></div></div>
      <form method="post" class="card-body form-grid" data-stock-form="transfer" novalidate>
        <?= Csrf::field() ?>
        <div class="field full"><label for="product_id">Product <span class="req">*</span></label><?php require APP_ROOT . '/app/views/partials/product_select.php'; ?></div>
        <div class="field"><label for="from_warehouse_id">From warehouse <span class="req">*</span></label>
          <select id="from_warehouse_id" name="from_warehouse_id" required><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= (string) old('from_warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="to_warehouse_id">To warehouse <span class="req">*</span></label>
          <select id="to_warehouse_id" name="to_warehouse_id" required><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= (string) old('to_warehouse_id', (string) $defaultTo) === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="quantity">Quantity <span class="req">*</span></label><input type="number" min="1" id="quantity" name="quantity" required value="<?= e(old('quantity')) ?>"></div>
        <div class="field"><label for="notes">Reason / notes</label><input id="notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>"></div>
        <div class="full"><div class="stock-preview" id="stock-preview"></div></div>
        <div class="full form-actions"><button class="btn btn-primary" type="submit"><?= icon('transfer', 16) ?> Transfer stock</button></div>
      </form>
    </div>
  <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3><?= icon('warehouse', 18) ?> Stock by location</h3></div>
    <ul class="list">
      <?php foreach (StatsService::stockByWarehouse() as $w): ?>
        <li class="list-item"><span class="thumb tone-info"><?= icon('warehouse', 18) ?></span><div class="grow"><strong><?= e($w['code']) ?> · <?= e($w['city']) ?></strong><small><?= (int) $w['sku_count'] ?> SKUs · <?= money($w['value'], 0) ?></small></div><strong><?= num($w['units']) ?></strong></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<div class="card mt">
  <div class="card-head"><h3><?= icon('history', 18) ?> Transfer history</h3></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date</th><th>Transfer no.</th><th>Product</th><th>Route</th><th class="num">Qty</th><th>Notes</th><th>Status</th><th>By</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:30px">No transfers yet.</td></tr><?php endif; ?>
    <?php foreach ($rows as $t): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($t['created_at'])) ?></td>
        <td><code><?= e($t['transfer_no']) ?></code></td>
        <td><a href="<?= e(url('product.php?id=' . $t['product_id'])) ?>"><?= e($t['product']) ?></a><br><small class="muted"><?= e($t['sku']) ?></small></td>
        <td class="nowrap"><span class="badge badge-warning"><?= e($t['from_code']) ?></span> → <span class="badge badge-info"><?= e($t['to_code']) ?></span></td>
        <td class="num"><strong><?= num($t['quantity']) ?></strong> <small class="muted"><?= e($t['unit']) ?></small></td>
        <td><?= e($t['notes'] ?? '—') ?></td>
        <td><span class="badge badge-success badge-dot"><?= e(ucfirst($t['status'])) ?></span></td>
        <td><?= e($t['user'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
