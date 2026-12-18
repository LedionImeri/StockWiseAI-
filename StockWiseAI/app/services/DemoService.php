<?php
declare(strict_types=1);

/**
 * Restores the "StockWise Demo Warehouse" to its original state by re-running database/demo_data.sql.
 * The whole reset runs in one transaction: if any statement fails nothing is changed.
 */
final class DemoService
{
    public const SEED_FILE = APP_ROOT . '/database/demo_data.sql';

    /** @return array<string,int> row counts after the reset */
    public static function reset(): array
    {
        $statements = self::statements();
        $pdo = Database::pdo();
        Database::transaction(function (PDO $pdo) use ($statements) {
            foreach ($statements as $sql) {
                $pdo->exec($sql);
            }
        });
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        // Restart id counters after the highest demo id (ALTER commits implicitly, so it runs after the transaction)
        foreach (['categories', 'suppliers', 'warehouses', 'products', 'stock_transfers', 'stock_movements', 'warehouse_stock', 'notifications'] as $t) {
            $pdo->exec("ALTER TABLE `$t` AUTO_INCREMENT = 1");
        }
        app_log('info', 'Demo data reset', ['user' => Auth::id()]);
        return self::counts();
    }

    /** Split the seed file into individual SQL statements (statements end with ';' at end of line). */
    public static function statements(): array
    {
        $sql = file_get_contents(self::SEED_FILE);
        if ($sql === false) {
            throw new RuntimeException('Demo seed file not found: database/demo_data.sql');
        }
        $lines = array_filter(preg_split('/\R/', $sql) ?: [], static fn($l) => !str_starts_with(ltrim($l), '--'));
        $parts = preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn($s) => $s !== ''));
    }

    public static function counts(): array
    {
        $out = [];
        foreach (['products', 'categories', 'suppliers', 'warehouses', 'warehouse_stock', 'stock_movements', 'stock_transfers', 'notifications', 'users'] as $t) {
            $out[$t] = (int) Database::value("SELECT COUNT(*) FROM `$t`");
        }
        $out['receipts'] = (int) Database::value("SELECT COUNT(*) FROM stock_movements WHERE movement_type = 'RECEIPT'");
        $out['issues'] = (int) Database::value("SELECT COUNT(*) FROM stock_movements WHERE movement_type = 'ISSUE'");
        return $out;
    }
}
