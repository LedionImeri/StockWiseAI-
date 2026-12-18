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
        $cat = Database::one('SELECT * FROM categories WHERE id = ?', [$id]);
        $count = (int) Database::value('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]);
        if (!$cat) {
            flash('error', 'Category not found.');
        } elseif ($count > 0) {
            flash('error', "“{$cat['name']}” still contains $count product(s). Move them to another category first.");
        } else {
            Database::run('DELETE FROM categories WHERE id = ?', [$id]);
            flash('success', "Category “{$cat['name']}” was deleted.");
        }
        redirect('categories.php');
    }
    $v = Validator::make($_POST, ['name' => 'required|max:80', 'description' => 'max:255', 'color' => 'required|color']);
    if (!$v->fails() && Database::value('SELECT id FROM categories WHERE name = ? AND id <> ?', [$v->data()['name'], $id])) {
        $v->addError('name', 'A category with this name already exists.');
    }
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old($_POST);
        $reopen = true;
    } else {
        $d = $v->data();
        if ($id) {
            Database::run('UPDATE categories SET name = ?, description = ?, color = ? WHERE id = ?', [$d['name'], $d['description'], strtoupper($d['color']), $id]);
            flash('success', "Category “{$d['name']}” was updated.");
        } else {
            Database::insert('INSERT INTO categories (name, description, color) VALUES (?, ?, ?)', [$d['name'], $d['description'], strtoupper($d['color'])]);
            flash('success', "Category “{$d['name']}” was created.");
        }
        clear_old();
        redirect('categories.php');
    }
}

$rows = Database::all(
    'SELECT c.*, COUNT(p.id) AS products, COALESCE(SUM(t.qty), 0) AS units, COALESCE(SUM(t.qty * p.cost_price), 0) AS value,
            SUM(CASE WHEN p.is_active = 1 AND COALESCE(t.qty, 0) <= p.min_stock THEN 1 ELSE 0 END) AS low
     FROM categories c LEFT JOIN products p ON p.category_id = c.id LEFT JOIN ' . StatsService::PRODUCT_TOTALS . ' t ON t.product_id = p.id
     GROUP BY c.id ORDER BY c.name'
);
$totalValue = array_sum(array_map(static fn($r) => (float) $r['value'], $rows)) ?: 1;

$pageTitle = 'Categories';
$pageSubtitle = 'Group products for reporting and analysis';
$pageActions = Auth::can('master.manage') ? '<button class="btn btn-primary" data-action="open-modal" data-target="cat-modal" data-create-title="New category">' . icon('plus', 16) . ' New category</button>' : '';
require APP_ROOT . '/app/views/layout/header.php';
?>
<?php if ($reopen): ?><span data-reopen-modal="cat-modal" hidden></span><?php endif; ?>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Category</th><th class="num">Products</th><th class="num">Units</th><th class="num">Stock value</th><th>Share of value</th><th>Alerts</th><th class="actions">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): $share = round((float) $c['value'] / $totalValue * 100, 1); ?>
      <tr>
        <td><div class="cell-main"><span class="thumb" style="background:<?= e($c['color']) ?>1f;color:<?= e($c['color']) ?>"><?= icon('tag', 18) ?></span><div><a href="<?= e(url('products.php?category=' . $c['id'])) ?>"><strong><?= e($c['name']) ?></strong></a><small><?= e($c['description'] ?: '—') ?></small></div></div></td>
        <td class="num"><?= (int) $c['products'] ?></td>
        <td class="num"><?= num($c['units']) ?></td>
        <td class="num"><strong><?= money($c['value'], 0) ?></strong></td>
        <td style="min-width:160px"><div class="flex"><div class="progress" style="flex:1"><span style="width:<?= $share ?>%;background:<?= e($c['color']) ?>"></span></div><small class="muted"><?= $share ?>%</small></div></td>
        <td><?= (int) $c['low'] > 0 ? '<span class="badge badge-warning">' . (int) $c['low'] . ' low</span>' : '<span class="badge badge-success">OK</span>' ?></td>
        <td class="actions">
          <?php if (Auth::can('master.manage')): ?>
            <button class="btn btn-xs btn-ghost btn-icon" title="Edit" data-action="open-modal" data-target="cat-modal" data-edit-title="Edit category" data-record="<?= e(json_encode(['id' => $c['id'], 'name' => $c['name'], 'description' => $c['description'], 'color' => $c['color']])) ?>"><?= icon('edit', 15) ?></button>
            <form method="post" style="display:inline" data-confirm="Delete the category “<?= e($c['name']) ?>”?" data-confirm-label="Delete"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-xs btn-ghost btn-icon" title="Delete" data-no-busy><?= icon('trash', 15) ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="modal" id="cat-modal" hidden>
  <div class="modal-dialog modal-sm" role="dialog" aria-modal="true">
    <form method="post" novalidate>
      <div class="modal-head"><h3 data-modal-title>New category</h3><button type="button" class="icon-btn" data-action="close-modal" aria-label="Close"><?= icon('x') ?></button></div>
      <div class="modal-body form-grid">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= e(old('id')) ?>">
        <div class="field full"><label for="c-name">Name <span class="req">*</span></label><input id="c-name" name="name" maxlength="80" required value="<?= e(old('name')) ?>"></div>
        <div class="field full"><label for="c-desc">Description</label><input id="c-desc" name="description" maxlength="255" value="<?= e(old('description')) ?>"></div>
        <div class="field full"><label for="c-color">Colour</label><input type="color" id="c-color" name="color" value="<?= e(old('color', '#047857')) ?>" data-default="#047857"></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-action="close-modal">Cancel</button><button class="btn btn-primary" type="submit">Save category</button></div>
    </form>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
