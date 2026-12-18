<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::authorize('products.manage');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$product = $id ? Database::one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$product) {
    flash('error', 'Product not found.');
    redirect('products.php');
}
$errors = [];
$data = $product ?? ['sku' => '', 'name' => '', 'category_id' => '', 'supplier_id' => '', 'brand' => '', 'description' => '', 'unit' => 'pcs', 'barcode' => '',
    'cost_price' => '', 'sale_price' => '', 'min_stock' => 5, 'reorder_qty' => 10, 'is_active' => 1];

if (is_post()) {
    Csrf::verify();
    $v = Validator::make($_POST, [
        'sku'         => 'required|sku',
        'name'        => 'required|max:150',
        'category_id' => 'required|int',
        'supplier_id' => 'int',
        'brand'       => 'max:60',
        'description' => 'max:2000',
        'unit'        => 'required|in:pcs,box,pack,ream,set,kg,m,roll',
        'barcode'     => 'max:40',
        'cost_price'  => 'required|num|min_value:0|max_value:9999999',
        'sale_price'  => 'required|num|min_value:0|max_value:9999999',
        'min_stock'   => 'required|int|min_value:0|max_value:1000000',
        'reorder_qty' => 'required|int|min_value:0|max_value:1000000',
        'opening_qty' => 'int|min_value:0|max_value:1000000',
        'opening_warehouse' => 'int',
    ]);
    $d = $v->data();
    $d['sku'] = strtoupper((string) $d['sku']);
    if (!$v->fails()) {
        if (Database::value('SELECT id FROM products WHERE sku = ? AND id <> ?', [$d['sku'], $id])) {
            $v->addError('sku', 'This SKU is already used by another product.');
        }
        if (!Database::value('SELECT id FROM categories WHERE id = ?', [$d['category_id']])) {
            $v->addError('category_id', 'Please choose a valid category.');
        }
        if ($d['supplier_id'] && !Database::value('SELECT id FROM suppliers WHERE id = ?', [$d['supplier_id']])) {
            $v->addError('supplier_id', 'Please choose a valid supplier.');
        }
        if ($d['sale_price'] < $d['cost_price']) {
            $v->addError('sale_price', 'Sale price should not be lower than the cost price.');
        }
        if (!$id && ($d['opening_qty'] ?? 0) > 0 && !$d['opening_warehouse']) {
            $v->addError('opening_warehouse', 'Choose the warehouse for the opening stock.');
        }
    }
    if ($v->fails()) {
        $errors = $v->errors();
        $data = array_merge($data, $_POST);
    } else {
        $fields = [$d['sku'], $d['name'], $d['category_id'], $d['supplier_id'] ?: null, $d['brand'], $d['description'], $d['unit'], $d['barcode'],
            $d['cost_price'], $d['sale_price'], $d['min_stock'], $d['reorder_qty'], isset($_POST['is_active']) ? 1 : 0];
        if ($id) {
            Database::run('UPDATE products SET sku = ?, name = ?, category_id = ?, supplier_id = ?, brand = ?, description = ?, unit = ?, barcode = ?,
                           cost_price = ?, sale_price = ?, min_stock = ?, reorder_qty = ?, is_active = ? WHERE id = ?', [...$fields, $id]);
            NotificationService::syncProduct($id); // threshold may have changed
            flash('success', "Product “{$d['name']}” was updated.");
        } else {
            $id = Database::insert('INSERT INTO products (sku, name, category_id, supplier_id, brand, description, unit, barcode, cost_price, sale_price, min_stock, reorder_qty, is_active)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $fields);
            if (($d['opening_qty'] ?? 0) > 0) {
                try {
                    InventoryService::openingStock($id, (int) $d['opening_warehouse'], (int) $d['opening_qty'], (int) $user['id']);
                } catch (InventoryException $e) {
                    flash('warning', 'Product saved, but opening stock was not recorded: ' . $e->getMessage());
                }
            } else {
                NotificationService::syncProduct($id);
            }
            flash('success', "Product “{$d['name']}” was created.");
        }
        redirect('product.php?id=' . $id);
    }
}

$categories = Database::all('SELECT id, name FROM categories ORDER BY name');
$suppliers = Database::all('SELECT id, name FROM suppliers WHERE is_active = 1 OR id = ? ORDER BY name', [(int) ($data['supplier_id'] ?? 0)]);
$warehouses = Database::all('SELECT id, code, name FROM warehouses WHERE is_active = 1 ORDER BY id');

$pageTitle = $product ? 'Edit product' : 'New product';
$pageSubtitle = $product ? $product['sku'] . ' · ' . $product['name'] : 'Add a product to the catalogue';
$activeNav = 'products';
$breadcrumb = '<a href="' . e(url('products.php')) . '">Products</a> / ' . e($pageTitle);
require APP_ROOT . '/app/views/layout/header.php';

$err = static fn(string $f) => isset($errors[$f]) ? '<div class="error-text">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f) => isset($errors[$f]) ? ' class="invalid"' : '';
?>
<?php if ($errors): ?><div class="alert alert-error"><?= icon('alert') ?><span>Please correct the highlighted fields.</span></div><?php endif; ?>
<form method="post" novalidate>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">
  <div class="grid grid-main">
    <div class="card">
      <div class="card-head"><h3><?= icon('box', 18) ?> Product information</h3></div>
      <div class="card-body form-grid">
        <div class="field"><label for="sku">SKU <span class="req">*</span></label><input id="sku" name="sku" value="<?= e($data['sku']) ?>" maxlength="40" required<?= $cls('sku') ?> placeholder="e.g. LAP-DEL-5440"><?= $err('sku') ?><div class="hint">Unique stock-keeping unit code.</div></div>
        <div class="field"><label for="barcode">Barcode / EAN</label><input id="barcode" name="barcode" value="<?= e($data['barcode']) ?>" maxlength="40"<?= $cls('barcode') ?>><?= $err('barcode') ?></div>
        <div class="field full"><label for="name">Product name <span class="req">*</span></label><input id="name" name="name" value="<?= e($data['name']) ?>" maxlength="150" required<?= $cls('name') ?>><?= $err('name') ?></div>
        <div class="field"><label for="category_id">Category <span class="req">*</span></label>
          <select id="category_id" name="category_id" required<?= $cls('category_id') ?>><option value="">Choose…</option><?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= (string) $data['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select><?= $err('category_id') ?></div>
        <div class="field"><label for="supplier_id">Preferred supplier</label>
          <select id="supplier_id" name="supplier_id"<?= $cls('supplier_id') ?>><option value="">— None —</option><?php foreach ($suppliers as $s): ?><option value="<?= $s['id'] ?>" <?= (string) $data['supplier_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?= $err('supplier_id') ?></div>
        <div class="field"><label for="brand">Brand</label><input id="brand" name="brand" value="<?= e($data['brand']) ?>" maxlength="60"<?= $cls('brand') ?>><?= $err('brand') ?></div>
        <div class="field"><label for="unit">Unit of measure <span class="req">*</span></label>
          <select id="unit" name="unit"><?php foreach (['pcs' => 'Pieces (pcs)', 'box' => 'Box', 'pack' => 'Pack', 'ream' => 'Ream', 'set' => 'Set', 'roll' => 'Roll', 'm' => 'Metre (m)', 'kg' => 'Kilogram (kg)'] as $k => $l): ?><option value="<?= $k ?>" <?= $data['unit'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="field full"><label for="description">Description</label><textarea id="description" name="description" maxlength="2000"><?= e($data['description']) ?></textarea></div>
      </div>
    </div>
    <div>
      <div class="card mb">
        <div class="card-head"><h3><?= icon('money', 18) ?> Pricing</h3></div>
        <div class="card-body form-grid">
          <div class="field"><label for="cost_price">Cost price <span class="req">*</span></label><div class="input-group"><span class="addon"><?= e(config('app.currency')) ?></span><input type="number" step="0.01" min="0" id="cost_price" name="cost_price" value="<?= e($data['cost_price']) ?>"<?= $cls('cost_price') ?>></div><?= $err('cost_price') ?></div>
          <div class="field"><label for="sale_price">Sale price <span class="req">*</span></label><div class="input-group"><span class="addon"><?= e(config('app.currency')) ?></span><input type="number" step="0.01" min="0" id="sale_price" name="sale_price" value="<?= e($data['sale_price']) ?>"<?= $cls('sale_price') ?>></div><?= $err('sale_price') ?></div>
        </div>
      </div>
      <div class="card mb">
        <div class="card-head"><h3><?= icon('alert', 18) ?> Stock control</h3></div>
        <div class="card-body form-grid">
          <div class="field"><label for="min_stock">Minimum stock <span class="req">*</span></label><input type="number" min="0" id="min_stock" name="min_stock" value="<?= e($data['min_stock']) ?>"<?= $cls('min_stock') ?>><?= $err('min_stock') ?><div class="hint">Low-stock alert at or below this level.</div></div>
          <div class="field"><label for="reorder_qty">Reorder quantity <span class="req">*</span></label><input type="number" min="0" id="reorder_qty" name="reorder_qty" value="<?= e($data['reorder_qty']) ?>"<?= $cls('reorder_qty') ?>><?= $err('reorder_qty') ?><div class="hint">Standard purchase quantity.</div></div>
          <?php if (!$product): ?>
          <div class="field"><label for="opening_qty">Opening stock</label><input type="number" min="0" id="opening_qty" name="opening_qty" value="<?= e($data['opening_qty'] ?? '') ?>" placeholder="0"<?= $cls('opening_qty') ?>><?= $err('opening_qty') ?></div>
          <div class="field"><label for="opening_warehouse">Into warehouse</label><select id="opening_warehouse" name="opening_warehouse"<?= $cls('opening_warehouse') ?>><option value="">—</option><?php foreach ($warehouses as $w): ?><option value="<?= $w['id'] ?>" <?= (string) ($data['opening_warehouse'] ?? '') === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['code']) ?></option><?php endforeach; ?></select><?= $err('opening_warehouse') ?></div>
          <?php endif; ?>
          <div class="field full"><label class="checkbox"><input type="checkbox" name="is_active" value="1" <?= (int) ($data['is_active'] ?? 1) ? 'checked' : '' ?>> Product is active</label></div>
        </div>
      </div>
      <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url($product ? 'product.php?id=' . $id : 'products.php')) ?>">Cancel</a>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> <?= $product ? 'Save changes' : 'Create product' ?></button>
      </div>
    </div>
  </div>
</form>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
