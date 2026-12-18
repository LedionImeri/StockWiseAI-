<?php
declare(strict_types=1);

/**
 * Keeps low-stock alerts in step with the inventory.
 * Called after every stock operation and product edit, so alerts update automatically.
 */
final class NotificationService
{
    /** Re-evaluate one product and create / clear its alert notifications. */
    public static function syncProduct(int $productId): void
    {
        $p = Database::one(
            'SELECT p.id, p.sku, p.name, p.min_stock, p.reorder_qty, p.unit, p.is_active, COALESCE(SUM(ws.quantity), 0) AS qty
             FROM products p LEFT JOIN warehouse_stock ws ON ws.product_id = p.id
             WHERE p.id = ? GROUP BY p.id',
            [$productId]
        );
        if (!$p) {
            return;
        }
        $qty = (int) $p['qty'];
        $min = (int) $p['min_stock'];
        $type = $qty <= 0 ? 'out_of_stock' : ($qty <= $min ? 'low_stock' : null);

        $openTypes = Database::all(
            "SELECT DISTINCT type FROM notifications WHERE product_id = ? AND is_read = 0 AND type IN ('low_stock','out_of_stock')",
            [$productId]
        );
        $open = array_column($openTypes, 'type');

        if ($type === null || !(int) $p['is_active']) {
            if ($open) {
                // Back above the threshold: resolve open alerts and tell the team.
                Database::run("UPDATE notifications SET is_read = 1 WHERE product_id = ? AND type IN ('low_stock','out_of_stock') AND is_read = 0", [$productId]);
                if ((int) $p['is_active']) {
                    self::broadcast('restocked', 'Restocked: ' . $p['name'], sprintf('%s is back to %d %s (minimum %d).', $p['sku'], $qty, $p['unit'], $min), $productId);
                }
            }
            return;
        }
        if (in_array($type, $open, true)) {
            return; // already alerted, avoid duplicates
        }
        if ($open) {
            Database::run("UPDATE notifications SET is_read = 1 WHERE product_id = ? AND type IN ('low_stock','out_of_stock') AND is_read = 0", [$productId]);
        }
        $title = ($type === 'out_of_stock' ? 'Out of stock: ' : 'Low stock: ') . $p['name'];
        $msg = sprintf('%s has %d %s left (minimum %d). Suggested reorder: %d %s.', $p['sku'], $qty, $p['unit'], $min, (int) $p['reorder_qty'], $p['unit']);
        self::broadcast($type, $title, $msg, $productId);
    }

    /** Send a notification to every active admin and manager. */
    public static function broadcast(string $type, string $title, string $message, ?int $productId = null): void
    {
        Database::run(
            "INSERT INTO notifications (user_id, type, title, message, product_id)
             SELECT id, ?, ?, ?, ? FROM users WHERE is_active = 1 AND role IN ('admin','manager')",
            [$type, mb_substr($title, 0, 150), mb_substr($message, 0, 500), $productId]
        );
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    public static function latest(int $userId, int $limit = 10): array
    {
        return Database::all(
            'SELECT id, type, title, message, product_id, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC LIMIT ?',
            [$userId, $limit]
        );
    }
}
