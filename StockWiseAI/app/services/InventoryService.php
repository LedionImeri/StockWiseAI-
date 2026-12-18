<?php
declare(strict_types=1);

/**
 * All stock-changing operations. Each runs in one database transaction:
 *  1. lock the warehouse_stock row (SELECT … FOR UPDATE) so concurrent operations cannot oversell,
 *  2. validate the quantity,
 *  3. update warehouse_stock,
 *  4. append to the stock_movements ledger with the running balance,
 *  5. refresh low-stock notifications.
 */
final class InventoryService
{
    public const MAX_QTY = 1000000;

    /** Stock receiving: increases inventory. Returns the new movement id. */
    public static function receive(int $productId, int $warehouseId, int $qty, ?float $unitCost, ?int $supplierId, ?string $reference, ?string $notes, int $userId): array
    {
        self::assertQty($qty);
        return Database::transaction(function () use ($productId, $warehouseId, $qty, $unitCost, $supplierId, $reference, $notes, $userId) {
            $product = self::lockProduct($productId);
            self::assertWarehouse($warehouseId);
            if ($supplierId !== null && !Database::value('SELECT id FROM suppliers WHERE id = ?', [$supplierId])) {
                throw new InventoryException('The selected supplier does not exist.');
            }
            $current = self::lockStock($warehouseId, $productId);
            $new = $current + $qty;
            self::setStock($warehouseId, $productId, $new);

            $doc = self::nextDocumentNo('GRN', 'RECEIPT');
            $id = self::addMovement($doc, 'RECEIPT', $productId, $warehouseId, $qty, $new, $unitCost ?? (float) $product['cost_price'], $supplierId, null, $reference, null, $notes, $userId);
            NotificationService::syncProduct($productId);
            return ['movement_id' => $id, 'document_no' => $doc, 'balance' => $new, 'product' => $product['name']];
        });
    }

    /** Stock issuing: decreases inventory; refuses to issue more than available. */
    public static function issue(int $productId, int $warehouseId, int $qty, string $issuedTo, ?string $reference, ?string $notes, int $userId): array
    {
        self::assertQty($qty);
        if (trim($issuedTo) === '') {
            throw new InventoryException('Please specify who the stock is issued to (department or customer).');
        }
        return Database::transaction(function () use ($productId, $warehouseId, $qty, $issuedTo, $reference, $notes, $userId) {
            $product = self::lockProduct($productId);
            $wh = self::assertWarehouse($warehouseId);
            $current = self::lockStock($warehouseId, $productId);
            if ($qty > $current) {
                throw new InventoryException(sprintf(
                    'Insufficient stock: only %d %s of "%s" available in %s, but %d requested.',
                    $current, $product['unit'], $product['name'], $wh['name'], $qty
                ));
            }
            $new = $current - $qty;
            self::setStock($warehouseId, $productId, $new);

            $doc = self::nextDocumentNo('GIN', 'ISSUE');
            $id = self::addMovement($doc, 'ISSUE', $productId, $warehouseId, -$qty, $new, (float) $product['cost_price'], null, $issuedTo, $reference, null, $notes, $userId);
            NotificationService::syncProduct($productId);
            return ['movement_id' => $id, 'document_no' => $doc, 'balance' => $new, 'product' => $product['name']];
        });
    }

    /** Transfer: decreases the source warehouse and increases the destination atomically. */
    public static function transfer(int $productId, int $fromId, int $toId, int $qty, ?string $notes, int $userId): array
    {
        self::assertQty($qty);
        if ($fromId === $toId) {
            throw new InventoryException('Source and destination warehouses must be different.');
        }
        return Database::transaction(function () use ($productId, $fromId, $toId, $qty, $notes, $userId) {
            $product = self::lockProduct($productId);
            $from = self::assertWarehouse($fromId);
            self::assertWarehouse($toId);

            // Lock rows in a fixed order (by warehouse id) to avoid deadlocks
            $ids = [$fromId, $toId];
            sort($ids);
            $levels = [];
            foreach ($ids as $w) {
                $levels[$w] = self::lockStock($w, $productId);
            }
            if ($qty > $levels[$fromId]) {
                throw new InventoryException(sprintf(
                    'Insufficient stock: only %d %s of "%s" available in %s, but %d requested for transfer.',
                    $levels[$fromId], $product['unit'], $product['name'], $from['name'], $qty
                ));
            }
            $newFrom = $levels[$fromId] - $qty;
            $newTo = $levels[$toId] + $qty;
            self::setStock($fromId, $productId, $newFrom);
            self::setStock($toId, $productId, $newTo);

            $transferNo = self::nextTransferNo();
            $transferId = Database::insert(
                'INSERT INTO stock_transfers (transfer_no, product_id, from_warehouse_id, to_warehouse_id, quantity, status, notes, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$transferNo, $productId, $fromId, $toId, $qty, 'completed', $notes, $userId]
            );
            $cost = (float) $product['cost_price'];
            self::addMovement($transferNo, 'TRANSFER_OUT', $productId, $fromId, -$qty, $newFrom, $cost, null, null, null, $transferId, $notes, $userId);
            self::addMovement($transferNo, 'TRANSFER_IN', $productId, $toId, $qty, $newTo, $cost, null, null, null, $transferId, $notes, $userId);
            NotificationService::syncProduct($productId);
            return ['transfer_id' => $transferId, 'document_no' => $transferNo, 'from_balance' => $newFrom, 'to_balance' => $newTo, 'product' => $product['name']];
        });
    }

    /** Opening stock for a newly created product (recorded as an ADJUSTMENT in the ledger). */
    public static function openingStock(int $productId, int $warehouseId, int $qty, int $userId): void
    {
        self::assertQty($qty);
        Database::transaction(function () use ($productId, $warehouseId, $qty, $userId) {
            $product = self::lockProduct($productId);
            self::assertWarehouse($warehouseId);
            $current = self::lockStock($warehouseId, $productId);
            $new = $current + $qty;
            self::setStock($warehouseId, $productId, $new);
            $doc = self::nextDocumentNo('OPN', 'ADJUSTMENT');
            self::addMovement($doc, 'ADJUSTMENT', $productId, $warehouseId, $qty, $new, (float) $product['cost_price'], null, null, 'OPENING-STOCK', null, 'Opening stock on product creation', $userId);
            NotificationService::syncProduct($productId);
        });
    }

    /** Total on-hand quantity of a product across warehouses. */
    public static function totalStock(int $productId): int
    {
        return (int) Database::value('SELECT COALESCE(SUM(quantity), 0) FROM warehouse_stock WHERE product_id = ?', [$productId]);
    }

    public static function stockIn(int $productId, int $warehouseId): int
    {
        return (int) Database::value('SELECT COALESCE(quantity, 0) FROM warehouse_stock WHERE product_id = ? AND warehouse_id = ?', [$productId, $warehouseId]);
    }

    // ------------------------------------------------------------------

    private static function assertQty(int $qty): void
    {
        if ($qty <= 0) {
            throw new InventoryException('Quantity must be greater than zero.');
        }
        if ($qty > self::MAX_QTY) {
            throw new InventoryException('Quantity is unrealistically large.');
        }
    }

    private static function lockProduct(int $id): array
    {
        $p = Database::one('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
        if (!$p) {
            throw new InventoryException('The selected product does not exist.');
        }
        if (!(int) $p['is_active']) {
            throw new InventoryException('This product is inactive. Activate it before moving stock.');
        }
        return $p;
    }

    private static function assertWarehouse(int $id): array
    {
        $w = Database::one('SELECT * FROM warehouses WHERE id = ?', [$id]);
        if (!$w) {
            throw new InventoryException('The selected warehouse does not exist.');
        }
        if (!(int) $w['is_active']) {
            throw new InventoryException("Warehouse {$w['name']} is inactive.");
        }
        return $w;
    }

    /** Lock (or create) the stock row and return its quantity. */
    private static function lockStock(int $warehouseId, int $productId): int
    {
        Database::run('INSERT IGNORE INTO warehouse_stock (warehouse_id, product_id, quantity) VALUES (?, ?, 0)', [$warehouseId, $productId]);
        return (int) Database::value('SELECT quantity FROM warehouse_stock WHERE warehouse_id = ? AND product_id = ? FOR UPDATE', [$warehouseId, $productId]);
    }

    private static function setStock(int $warehouseId, int $productId, int $qty): void
    {
        Database::run('UPDATE warehouse_stock SET quantity = ? WHERE warehouse_id = ? AND product_id = ?', [$qty, $warehouseId, $productId]);
    }

    private static function addMovement(string $doc, string $type, int $productId, int $warehouseId, int $qty, int $balance, ?float $unitCost, ?int $supplierId, ?string $issuedTo, ?string $reference, ?int $transferId, ?string $notes, int $userId): int
    {
        return Database::insert(
            'INSERT INTO stock_movements (document_no, movement_type, product_id, warehouse_id, quantity, balance_after, unit_cost, supplier_id, issued_to, reference_no, transfer_id, notes, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$doc, $type, $productId, $warehouseId, $qty, $balance, $unitCost, $supplierId, $issuedTo ?: null, $reference ?: null, $transferId, $notes ?: null, $userId ?: null]
        );
    }

    private static function nextDocumentNo(string $prefix, string $type): string
    {
        $last = (string) Database::value(
            'SELECT document_no FROM stock_movements WHERE movement_type = ? AND document_no LIKE ? ORDER BY id DESC LIMIT 1 FOR UPDATE',
            [$type, $prefix . '-%']
        );
        $n = $last !== '' ? ((int) substr($last, strlen($prefix) + 1)) + 1 : 1;
        return sprintf('%s-%06d', $prefix, $n);
    }

    private static function nextTransferNo(): string
    {
        $last = (string) Database::value('SELECT transfer_no FROM stock_transfers ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $n = $last !== '' ? ((int) substr($last, 4)) + 1 : 1;
        return sprintf('TRF-%06d', $n);
    }
}
