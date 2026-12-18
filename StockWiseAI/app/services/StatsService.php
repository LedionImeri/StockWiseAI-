<?php
declare(strict_types=1);

/** Statistics for the dashboard, reports and AI context – always computed from database records. */
final class StatsService
{
    /** Sub-query: total stock per product. */
    public const PRODUCT_TOTALS = '(SELECT product_id, SUM(quantity) AS qty FROM warehouse_stock GROUP BY product_id)';

    public static function kpis(): array
    {
        $row = Database::one(
            'SELECT COUNT(*) AS products,
                    COALESCE(SUM(t.qty), 0) AS units,
                    COALESCE(SUM(t.qty * p.cost_price), 0) AS cost_value,
                    COALESCE(SUM(t.qty * p.sale_price), 0) AS retail_value,
                    SUM(CASE WHEN COALESCE(t.qty, 0) = 0 THEN 1 ELSE 0 END) AS out_of_stock,
                    SUM(CASE WHEN COALESCE(t.qty, 0) > 0 AND COALESCE(t.qty, 0) <= p.min_stock THEN 1 ELSE 0 END) AS low_stock
             FROM products p LEFT JOIN ' . self::PRODUCT_TOTALS . ' t ON t.product_id = p.id
             WHERE p.is_active = 1'
        ) ?? [];
        $mov = Database::one(
            "SELECT
                COALESCE(SUM(CASE WHEN movement_type = 'RECEIPT' THEN quantity END), 0) AS received_units,
                COALESCE(SUM(CASE WHEN movement_type = 'ISSUE' THEN -quantity END), 0) AS issued_units,
                COUNT(DISTINCT CASE WHEN movement_type = 'RECEIPT' THEN id END) AS receipts,
                COUNT(DISTINCT CASE WHEN movement_type = 'ISSUE' THEN id END) AS issues,
                COUNT(DISTINCT CASE WHEN movement_type IN ('TRANSFER_IN','TRANSFER_OUT') THEN transfer_id END) AS transfers,
                COALESCE(SUM(CASE WHEN movement_type = 'RECEIPT' THEN quantity * unit_cost END), 0) AS received_value,
                COALESCE(SUM(CASE WHEN movement_type = 'ISSUE' THEN -quantity * unit_cost END), 0) AS issued_value
             FROM stock_movements WHERE created_at >= (NOW() - INTERVAL 30 DAY)"
        ) ?? [];
        return array_merge($row, $mov, [
            'categories' => (int) Database::value('SELECT COUNT(*) FROM categories'),
            'suppliers'  => (int) Database::value('SELECT COUNT(*) FROM suppliers WHERE is_active = 1'),
            'warehouses' => (int) Database::value('SELECT COUNT(*) FROM warehouses WHERE is_active = 1'),
        ]);
    }

    /** Products at or below their minimum stock level, most critical first. */
    public static function lowStock(?int $limit = null): array
    {
        $sql = 'SELECT p.id, p.sku, p.name, p.unit, p.min_stock, p.reorder_qty, p.cost_price,
                       COALESCE(t.qty, 0) AS qty, c.name AS category, c.color,
                       s.id AS supplier_id, s.name AS supplier, s.lead_time_days, s.email AS supplier_email,
                       (SELECT COALESCE(-SUM(m.quantity), 0) FROM stock_movements m
                         WHERE m.product_id = p.id AND m.movement_type = \'ISSUE\' AND m.created_at >= NOW() - INTERVAL 30 DAY) AS issued_30d
                FROM products p
                JOIN categories c ON c.id = p.category_id
                LEFT JOIN suppliers s ON s.id = p.supplier_id
                LEFT JOIN ' . self::PRODUCT_TOTALS . ' t ON t.product_id = p.id
                WHERE p.is_active = 1 AND COALESCE(t.qty, 0) <= p.min_stock
                ORDER BY (COALESCE(t.qty, 0) / GREATEST(p.min_stock, 1)) ASC, p.name';
        if ($limit) {
            $sql .= ' LIMIT ' . (int) $limit;
        }
        $rows = Database::all($sql);
        foreach ($rows as &$r) {
            $r['suggested_qty'] = self::suggestedOrderQty((int) $r['qty'], (int) $r['min_stock'], (int) $r['reorder_qty'], (int) $r['issued_30d'], (int) ($r['lead_time_days'] ?? 7));
        }
        return $rows;
    }

    /**
     * Suggested purchase quantity: cover lead time + 30 days of demand, back up to the minimum level,
     * never below the product's standard reorder quantity.
     */
    public static function suggestedOrderQty(int $qty, int $min, int $reorderQty, int $issued30d, int $leadDays): int
    {
        $daily = $issued30d / 30;
        $target = (int) ceil($min + $daily * ($leadDays + 30));
        return max($reorderQty, $target - $qty, $min - $qty);
    }

    /** Daily received vs issued units for the last N days (for charts). */
    public static function dailyMovements(int $days = 30): array
    {
        $rows = Database::all(
            "SELECT DATE(created_at) AS d,
                    SUM(CASE WHEN movement_type = 'RECEIPT' THEN quantity ELSE 0 END) AS received,
                    SUM(CASE WHEN movement_type = 'ISSUE' THEN -quantity ELSE 0 END) AS issued
             FROM stock_movements
             WHERE created_at >= (CURDATE() - INTERVAL ? DAY)
             GROUP BY DATE(created_at)",
            [$days - 1]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[$r['d']] = $r;
        }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i day"));
            $out[] = ['date' => $d, 'label' => date('d M', strtotime($d)), 'received' => (int) ($map[$d]['received'] ?? 0), 'issued' => (int) ($map[$d]['issued'] ?? 0)];
        }
        return $out;
    }

    /** Weekly received vs issued for the last N weeks. */
    public static function weeklyMovements(int $weeks = 12): array
    {
        $rows = Database::all(
            "SELECT YEARWEEK(created_at, 3) AS yw, MIN(DATE(created_at)) AS d,
                    SUM(CASE WHEN movement_type = 'RECEIPT' THEN quantity ELSE 0 END) AS received,
                    SUM(CASE WHEN movement_type = 'ISSUE' THEN -quantity ELSE 0 END) AS issued
             FROM stock_movements WHERE created_at >= (CURDATE() - INTERVAL ? WEEK)
             GROUP BY YEARWEEK(created_at, 3) ORDER BY yw",
            [$weeks]
        );
        return array_map(static fn($r) => ['label' => date('d M', strtotime($r['d'])), 'received' => (int) $r['received'], 'issued' => (int) $r['issued']], $rows);
    }

    public static function valueByCategory(): array
    {
        return Database::all(
            'SELECT c.id, c.name, c.color, COUNT(p.id) AS products, COALESCE(SUM(t.qty), 0) AS units,
                    COALESCE(SUM(t.qty * p.cost_price), 0) AS value, COALESCE(SUM(t.qty * p.sale_price), 0) AS retail
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
             LEFT JOIN ' . self::PRODUCT_TOTALS . ' t ON t.product_id = p.id
             GROUP BY c.id, c.name, c.color ORDER BY value DESC'
        );
    }

    public static function stockByWarehouse(): array
    {
        return Database::all(
            'SELECT w.id, w.code, w.name, w.city, w.capacity_units, w.is_active,
                    COALESCE(SUM(ws.quantity), 0) AS units,
                    COUNT(CASE WHEN ws.quantity > 0 THEN 1 END) AS sku_count,
                    COALESCE(SUM(ws.quantity * p.cost_price), 0) AS value
             FROM warehouses w
             LEFT JOIN warehouse_stock ws ON ws.warehouse_id = w.id
             LEFT JOIN products p ON p.id = ws.product_id
             GROUP BY w.id ORDER BY w.id'
        );
    }

    /** Most issued products in the last N days. */
    public static function topIssued(int $days = 30, int $limit = 5): array
    {
        return Database::all(
            "SELECT p.id, p.sku, p.name, p.unit, -SUM(m.quantity) AS issued, -SUM(m.quantity * m.unit_cost) AS value
             FROM stock_movements m JOIN products p ON p.id = m.product_id
             WHERE m.movement_type = 'ISSUE' AND m.created_at >= (NOW() - INTERVAL ? DAY)
             GROUP BY p.id ORDER BY issued DESC LIMIT ?",
            [$days, $limit]
        );
    }

    /** Products without any issue in the last N days that still hold stock (slow movers). */
    public static function slowMoving(int $days = 60, int $limit = 10): array
    {
        return Database::all(
            "SELECT p.id, p.sku, p.name, p.unit, COALESCE(t.qty, 0) AS qty, COALESCE(t.qty, 0) * p.cost_price AS value,
                    (SELECT MAX(m.created_at) FROM stock_movements m WHERE m.product_id = p.id AND m.movement_type = 'ISSUE') AS last_issue
             FROM products p LEFT JOIN " . self::PRODUCT_TOTALS . " t ON t.product_id = p.id
             WHERE p.is_active = 1 AND COALESCE(t.qty, 0) > 0
               AND NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.product_id = p.id AND m.movement_type = 'ISSUE' AND m.created_at >= NOW() - INTERVAL ? DAY)
             ORDER BY value DESC LIMIT ?",
            [$days, $limit]
        );
    }

    public static function recentMovements(int $limit = 8): array
    {
        return Database::all(
            'SELECT m.*, p.name AS product, p.sku, p.unit, w.code AS warehouse_code, w.name AS warehouse, u.full_name AS user
             FROM stock_movements m
             JOIN products p ON p.id = m.product_id
             JOIN warehouses w ON w.id = m.warehouse_id
             LEFT JOIN users u ON u.id = m.user_id
             ORDER BY m.created_at DESC, m.id DESC LIMIT ?',
            [$limit]
        );
    }

    public static function supplierSummary(): array
    {
        return Database::all(
            "SELECT s.id, s.name, s.city, s.country, s.lead_time_days, s.is_active,
                    (SELECT COUNT(*) FROM products p WHERE p.supplier_id = s.id) AS products,
                    (SELECT COUNT(*) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS receipts,
                    (SELECT COALESCE(SUM(m.quantity * m.unit_cost), 0) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS purchased_value,
                    (SELECT MAX(m.created_at) FROM stock_movements m WHERE m.supplier_id = s.id AND m.movement_type = 'RECEIPT') AS last_receipt
             FROM suppliers s ORDER BY purchased_value DESC, s.name"
        );
    }

    /** Movement totals per type for a date range (reports). */
    public static function movementSummary(string $from, string $to): array
    {
        return Database::all(
            'SELECT movement_type, COUNT(*) AS line_count, SUM(ABS(quantity)) AS units, SUM(ABS(quantity) * COALESCE(unit_cost, 0)) AS value
             FROM stock_movements WHERE created_at >= ? AND created_at < (? + INTERVAL 1 DAY)
             GROUP BY movement_type ORDER BY FIELD(movement_type, \'RECEIPT\',\'ISSUE\',\'TRANSFER_OUT\',\'TRANSFER_IN\',\'ADJUSTMENT\')',
            [$from, $to]
        );
    }
}
