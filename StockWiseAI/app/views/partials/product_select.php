<?php
/** Product <select> grouped by category. Expects $selectedProduct (int). Shows current total stock in each option. */
$opts = Database::all(
    'SELECT p.id, p.sku, p.name, p.unit, c.name AS category, COALESCE(t.qty, 0) AS qty
     FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN ' . StatsService::PRODUCT_TOTALS . ' t ON t.product_id = p.id
     WHERE p.is_active = 1 ORDER BY c.name, p.name'
);
$groups = [];
foreach ($opts as $o) {
    $groups[$o['category']][] = $o;
}
?>
<select id="product_id" name="product_id" required>
  <option value="">Select a product…</option>
  <?php foreach ($groups as $cat => $items): ?>
    <optgroup label="<?= e($cat) ?>">
      <?php foreach ($items as $o): ?>
        <option value="<?= $o['id'] ?>" <?= (int) $selectedProduct === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['sku'] . ' — ' . $o['name'] . ' (' . $o['qty'] . ' ' . $o['unit'] . ')') ?></option>
      <?php endforeach; ?>
    </optgroup>
  <?php endforeach; ?>
</select>
