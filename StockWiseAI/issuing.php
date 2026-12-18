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
        'issued_to'    => 'required|max:120',
        'reference_no' => 'max:60',
        'notes'        => 'max:255',
    ]);
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        redirect('issuing.php');
    }
    $d = $v->data();
    try {
        $r = InventoryService::issue((int) $d['product_id'], (int) $d['warehouse_id'], (int) $d['quantity'], (string) $d['issued_to'], $d['reference_no'], $d['notes'], (int) $user['id']);
        clear_old();
        flash('success', sprintf('%s recorded: %d units of “%s” issued to %s. Remaining in warehouse: %d.', $r['document_no'], $d['quantity'], $r['product'], $d['issued_to'], $r['balance']));
    } catch (InventoryException $e) {
        flash('error', $e->getMessage());
        keep_old($_POST);
    }
    redirect('issuing.php');
}

$selectedProduct = (int) old('product_id', $_GET['product_id'] ?? 0);
$warehouses = Database::all('SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY id');
$recent = Database::all(
    "SELECT m.*, p.name AS product, p.unit, w.code AS wh, u.full_name AS user
     FROM stock_movements m JOIN products p ON p.id = m.product_id JOIN warehouses w ON w.id = m.warehouse_id LEFT JOIN users u ON u.id = m.user_id
     WHERE m.movement_type = 'ISSUE' ORDER BY m.created_at DESC, m.id DESC LIMIT 15"
);
$month = Database::one("SELECT COUNT(*) AS n, COALESCE(-SUM(quantity), 0) AS units, COALESCE(-SUM(quantity * unit_cost), 0) AS value FROM stock_movements WHERE movement_type = 'ISSUE' AND created_at >= NOW() - INTERVAL 30 DAY");
$recipients = Database::all("SELECT issued_to, COUNT(*) n FROM stock_movements WHERE movement_type = 'ISSUE' AND issued_to IS NOT NULL GROUP BY issued_to ORDER BY n DESC LIMIT 20");

$pageTitle = 'Stock Issuing';
$pageSubtitle = 'Issue goods to departments or customers — issuing more than is available is blocked';
$pageActions = '<a class="btn btn-secondary" href="' . e(url('movements.php?type=ISSUE')) . '">' . icon('history', 16) . ' All issues</a>';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-main">
  <div>
  <?php if (Auth::can('stock.operate')): ?>
    <div class="card mb">
      <div class="card-head"><div><h3><?= icon('out', 18) ?> New goods issue note (GIN)</h3><p>Available quantity is checked again on the server inside a locked transaction.</p></div></div>
      <form method="post" class="card-body form-grid" data-stock-form="issue" novalidate>
        <?= Csrf::field() ?>
        <div class="field full"><label for="product_id">Product <span class="req">*</span></label><?php require APP_ROOT . '/app/views/partials/product_select.php'; ?></div>
        <div class="field"><label for="warehouse_id">From warehouse <span class="req">*</span></label>
          <select id="warehouse_id" name="warehouse_id" required><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= (string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="quantity">Quantity <span class="req">*</span></label><input type="number" min="1" id="quantity" name="quantity" required value="<?= e(old('quantity')) ?>"></div>
        <div class="field"><label for="issued_to">Issued to (department / customer) <span class="req">*</span></label><input id="issued_to" name="issued_to" maxlength="120" list="recipients" required value="<?= e(old('issued_to')) ?>" placeholder="e.g. IT Department">
          <datalist id="recipients"><?php foreach ($recipients as $r): ?><option value="<?= e($r['issued_to']) ?>"><?php endforeach; ?></datalist></div>
        <div class="field"><label for="reference_no">Requisition / order no.</label><input id="reference_no" name="reference_no" maxlength="60" placeholder="REQ-2026-0211" value="<?= e(old('reference_no')) ?>"></div>
        <div class="field full"><label for="notes">Notes</label><input id="notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>"></div>
        <div class="full"><div class="stock-preview" id="stock-preview"></div></div>
        <div class="full form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Issue stock</button></div>
      </form>
    </div>
  <?php endif; ?>
    <div class="card">
      <div class="card-head"><h3><?= icon('history', 18) ?> Recent issues</h3></div>
      <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Date</th><th>GIN</th><th>Product</th><th>WH</th><th>Issued to</th><th class="num">Qty</th><th class="num">Balance</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $m): ?>
          <tr>
            <td class="nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
            <td><code><?= e($m['document_no']) ?></code></td>
            <td><a href="<?= e(url('product.php?id=' . $m['product_id'])) ?>"><?= e($m['product']) ?></a></td>
            <td><?= e($m['wh']) ?></td>
            <td><?= e($m['issued_to'] ?? '—') ?><br><small class="muted"><?= e($m['reference_no'] ?? '') ?></small></td>
            <td class="num qty-neg">−<?= num(abs((int) $m['quantity'])) ?></td>
            <td class="num"><?= num($m['balance_after']) ?></td>
            <td><?= e($m['user'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>
  <div>
    <div class="card kpi mb"><div class="kpi-top"><span class="kpi-label">Issues · last 30 days</span><span class="kpi-icon tone-primary"><?= icon('out', 20) ?></span></div><div class="kpi-value"><?= (int) $month['n'] ?></div><div class="kpi-meta"><?= num($month['units']) ?> units · <?= money($month['value'], 0) ?> at cost</div></div>
    <div class="card">
      <div class="card-head"><h3><?= icon('users', 18) ?> Top recipients</h3></div>
      <ul class="list">
        <?php foreach (array_slice($recipients, 0, 8) as $r): ?>
          <li class="list-item"><div class="grow"><strong><?= e($r['issued_to']) ?></strong></div><span class="badge badge-neutral"><?= (int) $r['n'] ?> <?= (int) $r['n'] === 1 ? 'issue' : 'issues' ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
