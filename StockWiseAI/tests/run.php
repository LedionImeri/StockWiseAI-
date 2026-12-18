<?php
/**
 * StockWise AI – automated test suite (unit + integration).
 * Runs against a separate database "stockwise_ai_test" that is rebuilt from schema.sql + demo_data.sql.
 *
 *   C:\xampp\php\php.exe tests\run.php
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$GLOBALS['__config']['db']['name'] = 'stockwise_ai_test';
$GLOBALS['__config']['grok']['api_key'] = '';       // tests never call the real API
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'tests';
$_SESSION = [];

// ---------- tiny test framework ----------
$results = ['pass' => 0, 'fail' => 0];
function test(string $name, callable $fn): void
{
    global $results;
    try {
        $fn();
        $results['pass']++;
        echo "  \033[32m✔\033[0m $name\n";
    } catch (Throwable $e) {
        $results['fail']++;
        echo "  \033[31m✘ $name\033[0m\n      " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
function check(bool $cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
function same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
function throws(callable $fn, string $class, string $contains = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, 'expected ' . $class . ', got ' . get_class($e) . ': ' . $e->getMessage());
        check($contains === '' || str_contains($e->getMessage(), $contains), "message should contain '$contains', got: " . $e->getMessage());
        return;
    }
    throw new RuntimeException("expected $class to be thrown");
}
function split_sql(string $file): array
{
    $lines = array_filter(preg_split('/\R/', (string) file_get_contents($file)) ?: [], static fn($l) => !str_starts_with(ltrim($l), '--'));
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: []), static fn($s) => $s !== ''));
}
function qty(int $productId, int $warehouseId): int
{
    return InventoryService::stockIn($productId, $warehouseId);
}
function ledgerConsistent(): bool
{
    return (int) Database::value(
        'SELECT COUNT(*) FROM (SELECT ws.warehouse_id, ws.product_id, ws.quantity, COALESCE(SUM(m.quantity), 0) AS ledger
           FROM warehouse_stock ws LEFT JOIN stock_movements m ON m.product_id = ws.product_id AND m.warehouse_id = ws.warehouse_id
           GROUP BY ws.warehouse_id, ws.product_id, ws.quantity HAVING ws.quantity <> ledger) x'
    ) === 0;
}

// ---------- build the test database ----------
echo "Preparing test database stockwise_ai_test …\n";
$root = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('db.host'), (int) config('db.port')), (string) config('db.user'), (string) config('db.password'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS stockwise_ai_test');
$root->exec('CREATE DATABASE stockwise_ai_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
Database::setPdo(null);
foreach (array_merge(split_sql(APP_ROOT . '/database/schema.sql'), split_sql(APP_ROOT . '/database/demo_data.sql')) as $sql) {
    Database::pdo()->exec($sql);
}
$admin = (int) Database::value("SELECT id FROM users WHERE email = 'admin@stockwise.local'");
$staffUser = Database::one("SELECT * FROM users WHERE email = 'staff@stockwise.local'");

echo "\nDemo data\n";
test('demo dataset has the required sizes', function () {
    $c = DemoService::counts();
    same(30, $c['products'], 'products');
    same(6, $c['categories'], 'categories');
    same(8, $c['suppliers'], 'suppliers');
    same(2, $c['warehouses'], 'warehouses');
    same(15, $c['receipts'], 'receipts');
    same(12, $c['issues'], 'issues');
    same(4, $c['stock_transfers'], 'transfers');
});
test('warehouse stock equals the sum of the movement ledger', fn() => check(ledgerConsistent(), 'stock and ledger differ'));
test('no running balance is negative', fn() => same(0, (int) Database::value('SELECT COUNT(*) FROM stock_movements WHERE balance_after < 0')));
test('several products are low or out of stock', function () {
    $low = StatsService::lowStock();
    check(count($low) >= 5, 'expected at least 5 low-stock products, got ' . count($low));
    check(count(array_filter($low, fn($p) => (int) $p['qty'] === 0)) >= 1, 'expected an out-of-stock product');
});
test('KPIs are computed from records', function () {
    $k = StatsService::kpis();
    same((int) Database::value('SELECT SUM(quantity) FROM warehouse_stock'), (int) $k['units']);
    check((float) $k['cost_value'] > 50000, 'inventory value should be realistic');
});

echo "\nStock operations\n";
test('receiving increases stock and writes a ledger entry', function () use ($admin) {
    $before = qty(4, 1);
    $r = InventoryService::receive(4, 1, 6, 975.0, 6, 'PO-TEST-1', 'test', $admin);
    same($before + 6, qty(4, 1));
    same($before + 6, $r['balance']);
    $m = Database::one('SELECT * FROM stock_movements WHERE id = ?', [$r['movement_id']]);
    same('RECEIPT', $m['movement_type']);
    same(6, (int) $m['quantity']);
    check(str_starts_with($m['document_no'], 'GRN-'), 'document number prefix');
    same('GRN-000016', $m['document_no'], 'next GRN number after 15 demo receipts');
});
test('issuing decreases stock', function () use ($admin) {
    $before = qty(1, 1);
    $r = InventoryService::issue(1, 1, 3, 'QA Department', 'REQ-T', null, $admin);
    same($before - 3, qty(1, 1));
    same(-3, (int) Database::value('SELECT quantity FROM stock_movements WHERE id = ?', [$r['movement_id']]));
});
test('issuing more than available is rejected and changes nothing', function () use ($admin) {
    $before = qty(18, 1);   // Dell dock: out of stock in demo
    $count = (int) Database::value('SELECT COUNT(*) FROM stock_movements');
    throws(fn() => InventoryService::issue(18, 1, 1, 'Finance', null, null, $admin), InventoryException::class, 'Insufficient stock');
    throws(fn() => InventoryService::issue(1, 1, 100000, 'Finance', null, null, $admin), InventoryException::class, 'Insufficient stock');
    same($before, qty(18, 1));
    same($count, (int) Database::value('SELECT COUNT(*) FROM stock_movements'), 'no ledger row on failure');
});
test('zero / negative quantities are rejected', function () use ($admin) {
    throws(fn() => InventoryService::receive(1, 1, 0, null, null, null, null, $admin), InventoryException::class);
    throws(fn() => InventoryService::issue(1, 1, -5, 'X', null, null, $admin), InventoryException::class);
});
test('issue requires a recipient', fn() => throws(fn() => InventoryService::issue(1, 1, 1, '  ', null, null, 1), InventoryException::class, 'issued to'));
test('transfer moves stock from source to destination atomically', function () use ($admin) {
    $from = qty(12, 1);
    $to = qty(12, 2);
    $r = InventoryService::transfer(12, 1, 2, 10, 'test', $admin);
    same($from - 10, qty(12, 1));
    same($to + 10, qty(12, 2));
    same(2, (int) Database::value('SELECT COUNT(*) FROM stock_movements WHERE transfer_id = ?', [$r['transfer_id']]));
    same(0, (int) Database::value('SELECT SUM(quantity) FROM stock_movements WHERE transfer_id = ?', [$r['transfer_id']]), 'transfer is net zero');
});
test('transfer rejects same warehouse and insufficient stock', function () use ($admin) {
    throws(fn() => InventoryService::transfer(12, 1, 1, 1, null, $admin), InventoryException::class, 'different');
    throws(fn() => InventoryService::transfer(18, 2, 1, 1, null, $admin), InventoryException::class, 'Insufficient');
});
test('operations on unknown product / warehouse fail cleanly', function () use ($admin) {
    throws(fn() => InventoryService::receive(99999, 1, 1, null, null, null, null, $admin), InventoryException::class, 'product');
    throws(fn() => InventoryService::receive(1, 99, 1, null, null, null, null, $admin), InventoryException::class, 'warehouse');
});
test('ledger stays consistent after all operations', fn() => check(ledgerConsistent()));

echo "\nLow-stock alerts\n";
test('issuing below the minimum raises a low-stock notification', function () use ($admin) {
    // Product 7 (Dell P2423, min 12): bring it to the threshold
    $total = InventoryService::totalStock(7);
    Database::run("UPDATE notifications SET is_read = 1 WHERE product_id = 7");
    InventoryService::issue(7, 1, min(qty(7, 1), $total - 12), 'Test', null, null, $admin);
    check(InventoryService::totalStock(7) <= 12, 'should be at or below minimum');
    check((int) Database::value("SELECT COUNT(*) FROM notifications WHERE product_id = 7 AND is_read = 0 AND type IN ('low_stock','out_of_stock')") >= 1, 'alert expected');
});
test('alerts are not duplicated', function () use ($admin) {
    $n = (int) Database::value("SELECT COUNT(*) FROM notifications WHERE product_id = 7 AND is_read = 0");
    InventoryService::issue(7, 2, 1, 'Test', null, null, $admin);
    same($n, (int) Database::value("SELECT COUNT(*) FROM notifications WHERE product_id = 7 AND is_read = 0"));
});
test('receiving above the minimum resolves the alert', function () use ($admin) {
    InventoryService::receive(7, 1, 40, null, 1, null, null, $admin);
    same(0, (int) Database::value("SELECT COUNT(*) FROM notifications WHERE product_id = 7 AND is_read = 0 AND type IN ('low_stock','out_of_stock')"));
    check((int) Database::value("SELECT COUNT(*) FROM notifications WHERE product_id = 7 AND type = 'restocked'") >= 1, 'restocked notice expected');
});
test('suggested order quantity formula', function () {
    same(10, StatsService::suggestedOrderQty(2, 4, 10, 0, 7), 'falls back to reorder qty');
    // 30 issued in 30 days → 1/day; lead 10 → target = 5 + 40 = 45; on hand 5 → 40
    same(40, StatsService::suggestedOrderQty(5, 5, 10, 30, 10));
});

echo "\nSecurity\n";
test('passwords are bcrypt hashes verified with password_verify', function () {
    $hash = (string) Database::value("SELECT password_hash FROM users WHERE email = 'admin@stockwise.local'");
    check(str_starts_with($hash, '$2y$'), 'bcrypt hash expected');
    check(password_verify('Admin@123', $hash) && !password_verify('admin@123', $hash));
});
test('login succeeds with correct and fails with wrong credentials', function () {
    same(false, Auth::attempt('admin@stockwise.local', 'wrong-password')['ok']);
    same(true, Auth::attempt('ADMIN@stockwise.local', 'Admin@123')['ok'], 'email is case-insensitive');
});
test('login is locked after too many failed attempts', function () {
    for ($i = 0; $i < 5; $i++) {
        Auth::attempt('manager@stockwise.local', 'nope');
    }
    $r = Auth::attempt('manager@stockwise.local', 'Manager@123');
    same(false, $r['ok']);
    check(str_contains($r['error'], 'Too many'), 'lockout message');
    Database::run('DELETE FROM login_attempts');
});
test('role permissions are enforced', function () use ($staffUser) {
    $manager = ['role' => 'manager'];
    $adminU = ['role' => 'admin'];
    check(Auth::can('stock.operate', $staffUser) && !Auth::can('products.manage', $staffUser) && !Auth::can('reports.view', $staffUser), 'staff');
    check(Auth::can('products.manage', $manager) && Auth::can('reports.view', $manager) && !Auth::can('users.manage', $manager), 'manager');
    check(Auth::can('users.manage', $adminU) && Auth::can('settings.manage', $adminU), 'admin');
});
test('CSRF tokens are validated with hash_equals', function () {
    $t = Csrf::token();
    check(strlen($t) === 64 && Csrf::isValid($t), 'valid token');
    check(!Csrf::isValid('x') && !Csrf::isValid(null) && !Csrf::isValid(''), 'invalid tokens');
});
test('output escaping neutralises HTML/JS', fn() => same('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', e("<script>alert('x')</script>")));
test('SQL metacharacters in search are treated as text', function () {
    $rows = Database::all('SELECT id FROM products WHERE name LIKE ?', [like("' OR 1=1 -- %")]);
    same(0, count($rows));
    same(1, (int) Database::value('SELECT COUNT(*) FROM products WHERE sku = ?', ['LAP-DEL-5440']));
});
test('validator rejects invalid input', function () {
    $v = Validator::make(['sku' => 'bad sku!', 'email' => 'nope', 'qty' => '-3', 'color' => 'red'], ['sku' => 'required|sku', 'email' => 'email', 'qty' => 'int|min_value:0', 'color' => 'color', 'name' => 'required']);
    check($v->fails());
    same(['sku', 'email', 'qty', 'color', 'name'], array_keys($v->errors()));
    $ok = Validator::make(['sku' => 'ABC-1', 'qty' => '5'], ['sku' => 'required|sku', 'qty' => 'required|int|min_value:1']);
    check(!$ok->fails() && $ok->data()['qty'] === 5);
});

echo "\nGrok AI\n";
test('AI context contains real database data', function () {
    $ctx = AiService::buildContext();
    foreach (['LAP-DEL-5440', 'DOC-DEL-WD19S', 'TechSource Distribution', 'WH-TIR', 'Products at or below minimum'] as $needle) {
        check(str_contains($ctx, $needle), "context should mention $needle");
    }
});
test('missing API key gives a clear error instead of a fake answer', function () {
    throws(fn() => (new GrokClient(''))->chat('sys', [['role' => 'user', 'content' => 'hi']]), GrokException::class, 'not configured');
});
test('AI message validation and conversation ownership', function () use ($staffUser) {
    throws(fn() => AiService::ask($staffUser, null, '   '), InvalidArgumentException::class);
    $other = Database::insert('INSERT INTO ai_conversations (user_id, title) VALUES (?, ?)', [(int) Database::value("SELECT id FROM users WHERE email='admin@stockwise.local'"), 'admin chat']);
    throws(fn() => AiService::ask($staffUser, $other, 'hello'), InvalidArgumentException::class, 'not found');
});
test('a failed AI call leaves no orphan question', function () use ($staffUser) {
    $before = (int) Database::value('SELECT COUNT(*) FROM ai_messages');
    throws(fn() => AiService::ask($staffUser, null, 'Which products need replenishment?'), GrokException::class);
    same($before, (int) Database::value('SELECT COUNT(*) FROM ai_messages'));
});

echo "\nDemo reset\n";
test('demo reset restores the original data', function () {
    Database::run("UPDATE products SET name = 'CHANGED' WHERE id = 1");
    $c = DemoService::reset();
    same(30, $c['products']);
    same(15, $c['receipts']);
    same(12, $c['issues']);
    same('Dell Latitude 5440 14" (i5-1345U, 16GB, 512GB SSD)', Database::value('SELECT name FROM products WHERE id = 1'));
    check(ledgerConsistent(), 'ledger consistent after reset');
    same(7, count(StatsService::lowStock()), 'original 7 alerts');
});

echo "\n" . str_repeat('─', 50) . "\n";
printf("%d passed, %d failed\n", $results['pass'], $results['fail']);
$root->exec('DROP DATABASE IF EXISTS stockwise_ai_test');
exit($results['fail'] > 0 ? 1 : 0);
