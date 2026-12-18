<?php
declare(strict_types=1);

/** Builds the filtered stock-movement query shared by movements.php and the CSV export. */
final class MovementQuery
{
    public static function filters(array $src): array
    {
        $type = (string) ($src['type'] ?? '');
        $from = (string) ($src['from'] ?? '');
        $to = (string) ($src['to'] ?? '');
        $validDate = static fn(string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        return [
            'q'         => trim((string) ($src['q'] ?? '')),
            'type'      => in_array($type, ['RECEIPT', 'ISSUE', 'TRANSFER_IN', 'TRANSFER_OUT', 'ADJUSTMENT', 'TRANSFER'], true) ? $type : '',
            'warehouse' => (int) ($src['warehouse'] ?? 0),
            'product'   => (int) ($src['product'] ?? 0),
            'user'      => (int) ($src['user'] ?? 0),
            'from'      => $validDate($from) ? $from : '',
            'to'        => $validDate($to) ? $to : '',
        ];
    }

    /** @return array{0:string,1:array} FROM/WHERE clause and its parameters */
    public static function build(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($f['q'] !== '') {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2 OR m.document_no LIKE :q3 OR m.reference_no LIKE :q4 OR m.issued_to LIKE :q5)';
            foreach (range(1, 5) as $i) {
                $params["q$i"] = like($f['q']);
            }
        }
        if ($f['type'] === 'TRANSFER') {
            $where[] = "m.movement_type IN ('TRANSFER_IN','TRANSFER_OUT')";
        } elseif ($f['type'] !== '') {
            $where[] = 'm.movement_type = :type';
            $params['type'] = $f['type'];
        }
        if ($f['warehouse']) {
            $where[] = 'm.warehouse_id = :wh';
            $params['wh'] = $f['warehouse'];
        }
        if ($f['product']) {
            $where[] = 'm.product_id = :pid';
            $params['pid'] = $f['product'];
        }
        if ($f['user']) {
            $where[] = 'm.user_id = :uid';
            $params['uid'] = $f['user'];
        }
        if ($f['from'] !== '') {
            $where[] = 'm.created_at >= :dfrom';
            $params['dfrom'] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $where[] = 'm.created_at <= :dto';
            $params['dto'] = $f['to'] . ' 23:59:59';
        }
        $sql = 'FROM stock_movements m
                JOIN products p ON p.id = m.product_id
                JOIN warehouses w ON w.id = m.warehouse_id
                LEFT JOIN suppliers s ON s.id = m.supplier_id
                LEFT JOIN users u ON u.id = m.user_id
                WHERE ' . implode(' AND ', $where);
        return [$sql, $params];
    }

    public const SELECT = 'SELECT m.*, p.name AS product, p.sku, p.unit, w.code AS warehouse_code, w.name AS warehouse, s.name AS supplier, u.full_name AS user ';
}
