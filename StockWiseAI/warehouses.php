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
        $w = Database::one('SELECT * FROM warehouses WHERE id = ?', [$id]);
        $units = (int) Database::value('SELECT COALESCE(SUM(quantity), 0) FROM warehouse_stock WHERE warehouse_id = ?', [$id]);
        $history = (int) Database::value('SELECT COUNT(*) FROM stock_movements WHERE warehouse_id = ?', [$id]);
        if (!$w) {
            flash('error', 'Warehouse not found.');
        } elseif ($units > 0) {
            flash('error', "“{$w['name']}” still holds $units units. Transfer or issue the stock first.");
        } elseif ($history > 0) {
            Database::run('UPDATE warehouses SET is_active = 0 WHERE id = ?', [$id]);
            flash('warning', "“{$w['name']}” has movement history, so it was deactivated instead of deleted.");
        } else {
            Database::transaction(function () use ($id) {
                Database::run('DELETE FROM warehouse_stock WHERE warehouse_id = ?', [$id]);
                Database::run('DELETE FROM warehouses WHERE id = ?', [$id]);
            });
            flash('success', "Warehouse “{$w['name']}” was deleted.");
        }
        redirect('warehouses.php');
    }
    $v = Validator::make($_POST, [
        'code' => 'required|sku|max:20', 'name' => 'required|max:120', 'address' => 'max:200', 'city' => 'max:80',
        'manager_name' => 'max:100', 'phone' => 'max:30', 'capacity_units' => 'required|int|min_value:0|max_value:100000000',
    ]);
    $d = $v->data();
    $d['code'] = strtoupper((string) $d['code']);
    if (!$v->fails() && Database::value('SELECT id FROM warehouses WHERE code = ? AND id <> ?', [$d['code'], $id])) {
        $v->addError('code', 'This warehouse code is already in use.');
    }
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        $reopen = true;
    } else {
        $vals = [$d['code'], $d['name'], $d['address'], $d['city'], $d['manager_name'], $d['phone'], $d['capacity_units'], isset($_POST['is_active']) ? 1 : 0];
        if ($id) {
            Database::run('UPDATE warehouses SET code=?, name=?, address=?, city=?, manager_name=?, phone=?, capacity_units=?, is_active=? WHERE id=?', [...$vals, $id]);
            flash('success', "Warehouse “{$d['name']}” was updated.");
        } else {
            Database::insert('INSERT INTO warehouses (code, name, address, city, manager_name, phone, capacity_units, is_active) VALUES (?,?,?,?,?,?,?,?)', $vals);
            flash('success', "Warehouse “{$d['name']}” was created.");
        }
        clear_old();
        redirect('warehouses.php');
    }
}

$rows = StatsService::stockByWarehouse();
$extra = [];
foreach (Database::all(
    "SELECT warehouse_id,
            SUM(CASE WHEN movement_type IN ('RECEIPT','TRANSFER_IN') THEN quantity ELSE 0 END) AS inbound,
            SUM(CASE WHEN movement_type IN ('ISSUE','TRANSFER_OUT') THEN -quantity ELSE 0 END) AS outbound,
            MAX(created_at) AS last_movement
     FROM stock_movements WHERE created_at >= NOW() - INTERVAL 30 DAY GROUP BY warehouse_id"
) as $r) {
    $extra[$r['warehouse_id']] = $r;
}
$details = [];
foreach (Database::all('SELECT * FROM warehouses') as $w) {
    $details[$w['id']] = $w;
}
$topByWh = [];
foreach (Database::all(
    'SELECT ws.warehouse_id, p.id, p.name, p.sku, ws.quantity, ws.quantity * p.cost_price AS value
     FROM warehouse_stock ws JOIN products p ON p.id = ws.product_id WHERE ws.quantity > 0 ORDER BY value DESC'
) as $r) {
    if (count($topByWh[$r['warehouse_id']] ?? []) < 5) {
        $topByWh[$r['warehouse_id']][] = $r;
    }
}

$pageTitle = 'Warehouses';
$pageSubtitle = 'Storage locations of the StockWise Demo Warehouse network';
$pageActions = Auth::can('master.manage') ? '<button class="btn btn-primary" data-action="open-modal" data-target="wh-modal" data-create-title="New warehouse">' . icon('plus', 16) . ' New warehouse</button>' : '';
require APP_ROOT . '/app/views/layout/header.php';
?>
<?php if ($reopen): ?><span data-reopen-modal="wh-modal" hidden></span><?php endif; ?>
<div class="grid grid-2">
<?php foreach ($rows as $w):
    $d = $details[$w['id']];
    $x = $extra[$w['id']] ?? ['inbound' => 0, 'outbound' => 0, 'last_movement' => null];
    $pct = $w['capacity_units'] > 0 ? min(100, round($w['units'] / $w['capacity_units'] * 100)) : 0;
    $record = array_intersect_key($d, array_flip(['id', 'code', 'name', 'address', 'city', 'manager_name', 'phone', 'capacity_units', 'is_active'])); ?>
  <div class="card">
    <div class="entity-card">
      <div class="entity-top">
        <span class="thumb tone-info"><?= icon('warehouse', 20) ?></span>
        <div style="min-width:0"><div class="flex"><code><?= e($w['code']) ?></code><?= (int) $w['is_active'] ? '<span class="badge badge-success badge-dot">Active</span>' : '<span class="badge badge-neutral">Inactive</span>' ?></div><h3 style="margin-top:4px"><?= e($w['name']) ?></h3></div>
        <div class="entity-actions">
          <?php if (Auth::can('master.manage')): ?>
            <button class="btn btn-xs btn-ghost btn-icon" title="Edit" data-action="open-modal" data-target="wh-modal" data-edit-title="Edit warehouse" data-record="<?= e(json_encode($record)) ?>"><?= icon('edit', 15) ?></button>
            <form method="post" data-confirm="Delete warehouse “<?= e($w['name']) ?>”? It must be empty; warehouses with history are deactivated instead." data-confirm-label="Delete"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $w['id'] ?>"><button class="btn btn-xs btn-ghost btn-icon" title="Delete" data-no-busy><?= icon('trash', 15) ?></button></form>
          <?php endif; ?>
        </div>
      </div>
      <div class="entity-meta">
        <span><?= icon('warehouse', 14) ?> <?= e($d['address'] ?: '—') ?>, <?= e($d['city'] ?: '') ?></span>
        <span><?= icon('user', 14) ?> Manager: <?= e($d['manager_name'] ?: '—') ?> · <?= e($d['phone'] ?: '') ?></span>
      </div>
      <div>
        <div class="flex between"><small class="muted">Capacity used</small><small><strong><?= num($w['units']) ?></strong> / <?= num($w['capacity_units']) ?> units (<?= $pct ?>%)</small></div>
        <div class="progress" style="margin-top:6px"><span style="width:<?= $pct ?>%"></span></div>
      </div>
      <div class="entity-stats">
        <div><small>Stock value</small><strong><?= money($w['value'], 0) ?></strong></div>
        <div><small>SKUs in stock</small><strong><?= (int) $w['sku_count'] ?></strong></div>
        <div><small>30-day in / out</small><strong><span class="text-success">+<?= num($x['inbound']) ?></span> / <span class="text-danger">−<?= num($x['outbound']) ?></span></strong></div>
      </div>
    </div>
    <div class="card-head" style="border-top:1px solid var(--border)"><h3>Top products by value</h3><a class="btn btn-xs btn-secondary" href="<?= e(url('products.php?warehouse=' . $w['id'])) ?>">All stock</a></div>
    <ul class="list">
      <?php foreach ($topByWh[$w['id']] ?? [] as $t): ?>
        <li class="list-item"><div class="grow"><a href="<?= e(url('product.php?id=' . $t['id'])) ?>"><strong><?= e($t['name']) ?></strong></a><small><?= e($t['sku']) ?> · <?= num($t['quantity']) ?> units</small></div><strong><?= money($t['value'], 0) ?></strong></li>
      <?php endforeach; ?>
      <?php if (empty($topByWh[$w['id']])): ?><li class="list-item muted">No stock in this warehouse.</li><?php endif; ?>
    </ul>
  </div>
<?php endforeach; ?>
</div>

<div class="modal" id="wh-modal" hidden>
  <div class="modal-dialog" role="dialog" aria-modal="true">
    <form method="post" novalidate>
      <div class="modal-head"><h3 data-modal-title>New warehouse</h3><button type="button" class="icon-btn" data-action="close-modal" aria-label="Close"><?= icon('x') ?></button></div>
      <div class="modal-body form-grid">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= e(old('id')) ?>">
        <div class="field"><label for="w-code">Code <span class="req">*</span></label><input id="w-code" name="code" maxlength="20" placeholder="WH-XXX" required value="<?= e(old('code')) ?>"></div>
        <div class="field"><label for="w-cap">Capacity (units) <span class="req">*</span></label><input type="number" min="0" id="w-cap" name="capacity_units" value="<?= e(old('capacity_units', '1000')) ?>" data-default="1000"></div>
        <div class="field full"><label for="w-name">Name <span class="req">*</span></label><input id="w-name" name="name" maxlength="120" required value="<?= e(old('name')) ?>"></div>
        <div class="field full"><label for="w-addr">Address</label><input id="w-addr" name="address" maxlength="200" value="<?= e(old('address')) ?>"></div>
        <div class="field"><label for="w-city">City</label><input id="w-city" name="city" maxlength="80" value="<?= e(old('city')) ?>"></div>
        <div class="field"><label for="w-phone">Phone</label><input type="tel" id="w-phone" name="phone" maxlength="30" value="<?= e(old('phone')) ?>"></div>
        <div class="field"><label for="w-mgr">Manager</label><input id="w-mgr" name="manager_name" maxlength="100" value="<?= e(old('manager_name')) ?>"></div>
        <div class="field" style="align-self:end"><label class="checkbox"><input type="checkbox" name="is_active" value="1" checked> Active</label></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-action="close-modal">Cancel</button><button class="btn btn-primary" type="submit">Save warehouse</button></div>
    </form>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
