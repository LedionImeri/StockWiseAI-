<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
Api::boot();

// Current stock of one product per warehouse (used by the stock operation forms for live preview)
$productId = (int) ($_GET['product_id'] ?? 0);
$product = Database::one('SELECT id, sku, name, unit, min_stock, reorder_qty, cost_price, supplier_id FROM products WHERE id = ?', [$productId]);
if (!$product) {
    json_response(['ok' => false, 'error' => 'Product not found.'], 404);
}
$warehouses = Database::all(
    'SELECT w.id, w.code, w.name, COALESCE(ws.quantity, 0) AS quantity
     FROM warehouses w LEFT JOIN warehouse_stock ws ON ws.warehouse_id = w.id AND ws.product_id = ?
     WHERE w.is_active = 1 ORDER BY w.id',
    [$productId]
);
foreach ($warehouses as &$w) {
    $w['quantity'] = (int) $w['quantity'];
}
$product['min_stock'] = (int) $product['min_stock'];
json_response(['ok' => true, 'product' => $product, 'warehouses' => $warehouses, 'total' => array_sum(array_column($warehouses, 'quantity'))]);
