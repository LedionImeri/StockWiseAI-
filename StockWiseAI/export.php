<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();

/** Neutralise spreadsheet formula injection (CSV injection). */
function csv_cell(mixed $v): string|int|float
{
    if (is_int($v) || is_float($v)) {
        return $v;
    }
    $s = (string) ($v ?? '');
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}

function send_csv(string $filename, array $header, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows € and accents correctly
    fputcsv($out, $header, ',', '"', '\\');
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_cell', array_values($r)), ',', '"', '\\');
    }
    fclose($out);
    exit;
}

$type = (string) ($_GET['type'] ?? '');
$stamp = date('Y-m-d');

switch ($type) {
    case 'products':
        $rows = Database::all(
            'SELECT p.sku, p.name, c.name AS category, s.name AS supplier, p.brand, p.unit, p.cost_price, p.sale_price, p.min_stock, p.reorder_qty,
                    COALESCE(t.qty, 0) AS qty, COALESCE(t.qty, 0) * p.cost_price AS value, IF(p.is_active, \'active\', \'inactive\') AS status
             FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN suppliers s ON s.id = p.supplier_id
             LEFT JOIN ' . StatsService::PRODUCT_TOTALS . ' t ON t.product_id = p.id ORDER BY p.name'
        );
        send_csv("stockwise-products-$stamp.csv", ['SKU', 'Name', 'Category', 'Supplier', 'Brand', 'Unit', 'Cost price', 'Sale price', 'Min stock', 'Reorder qty', 'On hand', 'Stock value', 'Status'], $rows);

    case 'movements':
        $f = MovementQuery::filters($_GET);
        [$from, $params] = MovementQuery::build($f);
        $rows = Database::all(
            'SELECT m.created_at, m.document_no, m.movement_type, p.sku, p.name, w.code, COALESCE(s.name, m.issued_to, \'\') AS party, m.reference_no, m.quantity, m.balance_after, m.unit_cost, ABS(m.quantity) * COALESCE(m.unit_cost, 0) AS value, u.full_name, m.notes '
            . $from . ' ORDER BY m.created_at DESC, m.id DESC',
            $params
        );
        send_csv("stockwise-movements-$stamp.csv", ['Date', 'Document', 'Type', 'SKU', 'Product', 'Warehouse', 'Supplier / recipient', 'Reference', 'Quantity', 'Balance after', 'Unit cost', 'Value', 'User', 'Notes'], $rows);

    case 'lowstock':
        $rows = array_map(static fn($p) => [$p['sku'], $p['name'], $p['category'], $p['supplier'], $p['supplier_email'], (int) $p['qty'], (int) $p['min_stock'], (int) $p['issued_30d'], (int) $p['lead_time_days'], (int) $p['suggested_qty'], round($p['suggested_qty'] * (float) $p['cost_price'], 2)], StatsService::lowStock());
        send_csv("stockwise-reorder-list-$stamp.csv", ['SKU', 'Product', 'Category', 'Supplier', 'Supplier email', 'On hand', 'Minimum', 'Issued 30 days', 'Lead time (days)', 'Suggested order qty', 'Estimated cost'], $rows);

    case 'valuation':
        Auth::authorize('reports.view');
        $rows = Database::all(
            'SELECT w.code, p.sku, p.name, c.name AS category, ws.quantity, p.cost_price, ws.quantity * p.cost_price AS cost_value, p.sale_price, ws.quantity * p.sale_price AS retail_value
             FROM warehouse_stock ws JOIN products p ON p.id = ws.product_id JOIN warehouses w ON w.id = ws.warehouse_id JOIN categories c ON c.id = p.category_id
             WHERE ws.quantity > 0 ORDER BY w.code, c.name, p.name'
        );
        send_csv("stockwise-valuation-$stamp.csv", ['Warehouse', 'SKU', 'Product', 'Category', 'Quantity', 'Unit cost', 'Cost value', 'Unit price', 'Retail value'], $rows);

    default:
        flash('error', 'Unknown export type.');
        redirect('dashboard.php');
}
