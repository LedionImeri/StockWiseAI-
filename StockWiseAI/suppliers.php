<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();
$reopen = false;

if (is_post()) {
    Auth::authorize('master.manage');
    Csrf::verify();
    $action = (string) input('action');
    $id = int_input('id');
    if ($action === 'delete') {
        $s = Database::one('SELECT * FROM suppliers WHERE id = ?', [$id]);
        $used = (int) Database::value('SELECT COUNT(*) FROM stock_movements WHERE supplier_id = ?', [$id]);
        if (!$s) {
            flash('error', 'Supplier not found.');
        } elseif ($used > 0) {
            Database::run('UPDATE suppliers SET is_active = 0 WHERE id = ?', [$id]);
            flash('warning', "“{$s['name']}” has $used receipt(s) in the ledger, so it was deactivated instead of deleted.");
        } else {
            Database::run('DELETE FROM suppliers WHERE id = ?', [$id]); // products.supplier_id → NULL (FK)
            flash('success', "Supplier “{$s['name']}” was deleted.");
        }
        redirect('suppliers.php');
    }
    $v = Validator::make($_POST, [
        'name' => 'required|max:120', 'contact_person' => 'max:100', 'email' => 'email|max:150', 'phone' => 'max:30',
        'address' => 'max:200', 'city' => 'max:80', 'country' => 'max:80', 'payment_terms' => 'max:50',
        'lead_time_days' => 'required|int|min_value:0|max_value:365', 'notes' => 'max:2000',
    ]);
    if (!$v->fails() && Database::value('SELECT id FROM suppliers WHERE name = ? AND id <> ?', [$v->data()['name'], $id])) {
        $v->addError('name', 'A supplier with this name already exists.');
    }
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        $reopen = true;
    } else {
        $d = $v->data();
        $vals = [$d['name'], $d['contact_person'], $d['email'], $d['phone'], $d['address'], $d['city'], $d['country'], $d['payment_terms'], $d['lead_time_days'], $d['notes'], isset($_POST['is_active']) ? 1 : 0];
        if ($id) {
            Database::run('UPDATE suppliers SET name=?, contact_person=?, email=?, phone=?, address=?, city=?, country=?, payment_terms=?, lead_time_days=?, notes=?, is_active=? WHERE id=?', [...$vals, $id]);
            flash('success', "Supplier “{$d['name']}” was updated.");
        } else {
            Database::insert('INSERT INTO suppliers (name, contact_person, email, phone, address, city, country, payment_terms, lead_time_days, notes, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $vals);
            flash('success', "Supplier “{$d['name']}” was created.");
        }
        clear_old();
        redirect('suppliers.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$params = [];
$where = '';
if ($q !== '') {
    $where = 'WHERE s.name LIKE ? OR s.contact_person LIKE ? OR s.city LIKE ? OR s.country LIKE ?';
    $params = [like($q), like($q), like($q), like($q)];
}
$rows = Database::all(
    "SELECT s.*,
            (SELECT COUNT(*) FROM products p WHERE p.supplier_id = s.id) AS products,
            (SELECT COUNT(*) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS receipts,
            (SELECT COALESCE(SUM(m.quantity * m.unit_cost), 0) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS purchased,
            (SELECT MAX(m.created_at) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS last_receipt,
            (SELECT COUNT(*) FROM products p LEFT JOIN " . StatsService::PRODUCT_TOTALS . " t ON t.product_id = p.id WHERE p.supplier_id = s.id AND p.is_active = 1 AND COALESCE(t.qty,0) <= p.min_stock) AS low
     FROM suppliers s $where ORDER BY s.is_active DESC, s.name",
    $params
);

$pageTitle = 'Suppliers';
$pageSubtitle = 'Vendors, lead times and purchasing history';
$pageActions = Auth::can('master.manage') ? '<button class="btn btn-primary" data-action="open-modal" data-target="sup-modal" data-create-title="New supplier">' . icon('plus', 16) . ' New supplier</button>' : '';
require APP_ROOT . '/app/views/layout/header.php';
?>
<?php if ($reopen): ?><span data-reopen-modal="sup-modal" hidden></span><?php endif; ?>
<div class="card mb">
  <form class="toolbar" method="get" style="border:0">
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search suppliers, contacts, cities…" aria-label="Search suppliers"></div>
    <button class="btn btn-secondary btn-sm">Search</button>
    <?php if ($q): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('suppliers.php')) ?>">Reset</a><?php endif; ?>
    <span class="spacer"></span><span class="muted"><?= count($rows) ?> suppliers</span>
  </form>
</div>
<?php if (!$rows): ?>
  <div class="card empty-state"><div class="empty-icon"><?= icon('truck', 28) ?></div><h3>No suppliers found</h3></div>
<?php endif; ?>
<div class="grid grid-3">
<?php foreach ($rows as $s):
    $record = array_intersect_key($s, array_flip(['id', 'name', 'contact_person', 'email', 'phone', 'address', 'city', 'country', 'payment_terms', 'lead_time_days', 'notes', 'is_active'])); ?>
  <div class="card entity-card">
    <div class="entity-top">
      <span class="thumb tone-primary"><?= e(initials($s['name'])) ?></span>
      <div style="min-width:0"><h3><?= e($s['name']) ?></h3><small class="muted"><?= e(trim(($s['city'] ?? '') . ', ' . ($s['country'] ?? ''), ', ')) ?></small></div>
      <div class="entity-actions">
        <?php if (!(int) $s['is_active']): ?><span class="badge badge-neutral">Inactive</span><?php endif; ?>
        <?php if (Auth::can('master.manage')): ?>
          <button class="btn btn-xs btn-ghost btn-icon" title="Edit" data-action="open-modal" data-target="sup-modal" data-edit-title="Edit supplier" data-record="<?= e(json_encode($record)) ?>"><?= icon('edit', 15) ?></button>
          <form method="post" data-confirm="Delete supplier “<?= e($s['name']) ?>”? Suppliers with receipts are deactivated instead." data-confirm-label="Delete"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="btn btn-xs btn-ghost btn-icon" title="Delete" data-no-busy><?= icon('trash', 15) ?></button></form>
        <?php endif; ?>
      </div>
    </div>
    <div class="entity-meta">
      <span><?= icon('user', 14) ?> <?= e($s['contact_person'] ?: '—') ?></span>
      <span><?= icon('chat', 14) ?> <?= e($s['email'] ?: '—') ?></span>
      <span><?= icon('info', 14) ?> <?= e($s['phone'] ?: '—') ?> · <?= e($s['payment_terms'] ?: '—') ?></span>
      <span><?= icon('history', 14) ?> Lead time <strong><?= (int) $s['lead_time_days'] ?> days</strong><?= (int) $s['low'] ? ' · <span class="badge badge-warning">' . (int) $s['low'] . ' to reorder</span>' : '' ?></span>
    </div>
    <div class="entity-stats">
      <div><small>Products</small><strong><a href="<?= e(url('products.php?supplier=' . $s['id'])) ?>"><?= (int) $s['products'] ?></a></strong></div>
      <div><small>Receipts</small><strong><?= (int) $s['receipts'] ?></strong></div>
      <div><small>Purchased</small><strong><?= money($s['purchased'], 0) ?></strong></div>
    </div>
    <small class="muted">Last delivery: <?= e(fmt_date($s['last_receipt'])) ?></small>
  </div>
<?php endforeach; ?>
</div>

<div class="modal" id="sup-modal" hidden>
  <div class="modal-dialog" role="dialog" aria-modal="true">
    <form method="post" novalidate>
      <div class="modal-head"><h3 data-modal-title>New supplier</h3><button type="button" class="icon-btn" data-action="close-modal" aria-label="Close"><?= icon('x') ?></button></div>
      <div class="modal-body form-grid">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= e(old('id')) ?>">
        <div class="field full"><label for="s-name">Company name <span class="req">*</span></label><input id="s-name" name="name" maxlength="120" required value="<?= e(old('name')) ?>"></div>
        <div class="field"><label for="s-contact">Contact person</label><input id="s-contact" name="contact_person" maxlength="100" value="<?= e(old('contact_person')) ?>"></div>
        <div class="field"><label for="s-email">Email</label><input type="email" id="s-email" name="email" maxlength="150" value="<?= e(old('email')) ?>"></div>
        <div class="field"><label for="s-phone">Phone</label><input type="tel" id="s-phone" name="phone" maxlength="30" value="<?= e(old('phone')) ?>"></div>
        <div class="field"><label for="s-terms">Payment terms</label><input id="s-terms" name="payment_terms" maxlength="50" placeholder="Net 30" value="<?= e(old('payment_terms')) ?>"></div>
        <div class="field full"><label for="s-addr">Address</label><input id="s-addr" name="address" maxlength="200" value="<?= e(old('address')) ?>"></div>
        <div class="field"><label for="s-city">City</label><input id="s-city" name="city" maxlength="80" value="<?= e(old('city')) ?>"></div>
        <div class="field"><label for="s-country">Country</label><input id="s-country" name="country" maxlength="80" value="<?= e(old('country')) ?>"></div>
        <div class="field"><label for="s-lead">Lead time (days) <span class="req">*</span></label><input type="number" min="0" max="365" id="s-lead" name="lead_time_days" value="<?= e(old('lead_time_days', '7')) ?>" data-default="7"></div>
        <div class="field" style="align-self:end"><label class="checkbox"><input type="checkbox" name="is_active" value="1" checked> Active supplier</label></div>
        <div class="field full"><label for="s-notes">Notes</label><textarea id="s-notes" name="notes" maxlength="2000"><?= e(old('notes')) ?></textarea></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-action="close-modal">Cancel</button><button class="btn btn-primary" type="submit">Save supplier</button></div>
    </form>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
