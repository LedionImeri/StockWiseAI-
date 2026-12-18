<?php
declare(strict_types=1);

/**
 * Grok AI inventory assistant.
 * Every question is sent together with a fresh snapshot of the real database (KPIs, full stock table,
 * low-stock list with consumption, recent movements, suppliers, warehouses), so answers are grounded in live data.
 */
final class AiService
{
    public const MAX_HISTORY = 12;       // previous messages sent for context
    public const MAX_MESSAGE_LEN = 4000;

    /** Ready-made analysis prompts shown in the UI. */
    public const PROMPTS = [
        'inventory'     => ['Analyze current inventory', 'Give me an overall analysis of the current inventory: value, distribution by category and warehouse, risks and opportunities.', 'layers'],
        'replenishment' => ['What needs replenishment?', 'Which products are low or out of stock and need replenishment? Prioritise them by urgency and explain why.', 'alert'],
        'purchasing'    => ['Recommend purchase quantities', 'Recommend purchase quantities for every product that needs restocking. Group them into purchase orders by supplier with estimated costs, and show your calculation.', 'truck'],
        'movements'     => ['Analyze stock movements', 'Analyze the stock movement history of the last 30 days: what is moving fastest, who consumes most, and any unusual patterns.', 'history'],
        'summary'       => ['Generate inventory summary', 'Generate a concise executive inventory summary report I can present to management.', 'chart'],
        'slow'          => ['Find slow-moving stock', 'Which products are slow-moving or overstocked, how much capital is tied up, and what should we do about them?', 'info'],
    ];

    /** Build the live inventory context from the database. */
    public static function buildContext(): string
    {
        $k = StatsService::kpis();
        $cur = (string) config('app.currency', '€');
        $lines = [];
        $lines[] = '# LIVE INVENTORY DATA — ' . config('app.demo_name') . ' (snapshot ' . date('Y-m-d H:i') . ', timezone ' . date_default_timezone_get() . ', currency ' . $cur . ')';
        $lines[] = '';
        $lines[] = '## Key figures';
        $lines[] = sprintf('- Active products: %d | Units on hand: %d | Stock value at cost: %s%s | Retail value: %s%s',
            $k['products'], $k['units'], $cur, number_format((float) $k['cost_value'], 2), $cur, number_format((float) $k['retail_value'], 2));
        $lines[] = sprintf('- Low stock: %d products | Out of stock: %d products | Categories: %d | Active suppliers: %d | Active warehouses: %d',
            $k['low_stock'], $k['out_of_stock'], $k['categories'], $k['suppliers'], $k['warehouses']);
        $lines[] = sprintf('- Last 30 days: %d receipts (%d units, %s%s), %d issues (%d units, %s%s at cost), %d transfers',
            $k['receipts'], $k['received_units'], $cur, number_format((float) $k['received_value'], 2), $k['issues'], $k['issued_units'], $cur, number_format((float) $k['issued_value'], 2), $k['transfers']);

        $lines[] = '';
        $lines[] = '## Warehouses';
        foreach (StatsService::stockByWarehouse() as $w) {
            $lines[] = sprintf('- %s "%s" (%s): %d units, %d SKUs in stock, value %s%s, capacity %d units%s',
                $w['code'], $w['name'], $w['city'], $w['units'], $w['sku_count'], $cur, number_format((float) $w['value'], 2), $w['capacity_units'], (int) $w['is_active'] ? '' : ' [INACTIVE]');
        }

        $lines[] = '';
        $lines[] = '## Suppliers';
        foreach (StatsService::supplierSummary() as $s) {
            $lines[] = sprintf('- %s (%s, %s): lead time %d days, %d products, %d receipts, purchased %s%s, last delivery %s%s',
                $s['name'], $s['city'], $s['country'], $s['lead_time_days'], $s['products'], $s['receipts'], $cur, number_format((float) $s['purchased_value'], 2),
                $s['last_receipt'] ? substr($s['last_receipt'], 0, 10) : 'never', (int) $s['is_active'] ? '' : ' [INACTIVE]');
        }

        $warehouses = Database::all('SELECT id, code FROM warehouses ORDER BY id');
        $codes = array_column($warehouses, 'code', 'id');
        $perWh = [];
        foreach (Database::all('SELECT product_id, warehouse_id, quantity FROM warehouse_stock') as $r) {
            $perWh[$r['product_id']][$r['warehouse_id']] = (int) $r['quantity'];
        }
        $usage = [];
        foreach (Database::all(
            "SELECT product_id,
                    -SUM(CASE WHEN created_at >= NOW() - INTERVAL 30 DAY THEN quantity ELSE 0 END) AS i30,
                    -SUM(quantity) AS i90,
                    MAX(created_at) AS last_issue
             FROM stock_movements WHERE movement_type = 'ISSUE' AND created_at >= NOW() - INTERVAL 90 DAY GROUP BY product_id"
        ) as $r) {
            $usage[$r['product_id']] = $r;
        }
        $lines[] = '';
        $lines[] = '## Full product stock table';
        $lines[] = '| SKU | Product | Category | Supplier | Unit | Cost | Price | Min | Reorder qty | ' . implode(' | ', $codes) . ' | Total | Status | Issued 30d | Issued 90d | Last issue |';
        $lines[] = '|' . str_repeat('---|', 15 + count($codes));
        $products = Database::all(
            'SELECT p.id, p.sku, p.name, p.unit, p.cost_price, p.sale_price, p.min_stock, p.reorder_qty, p.is_active, c.name AS category, s.name AS supplier
             FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN suppliers s ON s.id = p.supplier_id ORDER BY c.name, p.name'
        );
        foreach ($products as $p) {
            $total = array_sum($perWh[$p['id']] ?? []);
            [, $status] = stock_status($total, (int) $p['min_stock']);
            if (!(int) $p['is_active']) {
                $status = 'INACTIVE';
            }
            $whCols = array_map(static fn($wid) => (string) ($perWh[$p['id']][$wid] ?? 0), array_keys($codes));
            $u = $usage[$p['id']] ?? null;
            $lines[] = '| ' . implode(' | ', [
                $p['sku'], $p['name'], $p['category'], $p['supplier'] ?? '-', $p['unit'], number_format((float) $p['cost_price'], 2), number_format((float) $p['sale_price'], 2),
                $p['min_stock'], $p['reorder_qty'], ...$whCols, $total, $status, (int) ($u['i30'] ?? 0), (int) ($u['i90'] ?? 0), $u ? substr((string) $u['last_issue'], 0, 10) : '-',
            ]) . ' |';
        }

        $low = StatsService::lowStock();
        $lines[] = '';
        $lines[] = '## Products at or below minimum (system suggestion = max(reorder qty, min + daily demand × (lead time + 30) − on hand))';
        if (!$low) {
            $lines[] = '- none';
        }
        foreach ($low as $p) {
            $lines[] = sprintf('- %s %s: on hand %d, min %d, issued last 30d %d, supplier %s (lead %d d), system suggestion %d %s (≈%s%s)',
                $p['sku'], $p['name'], $p['qty'], $p['min_stock'], $p['issued_30d'], $p['supplier'] ?? '-', (int) ($p['lead_time_days'] ?? 0),
                $p['suggested_qty'], $p['unit'], $cur, number_format($p['suggested_qty'] * (float) $p['cost_price'], 2));
        }

        $lines[] = '';
        $lines[] = '## Stock movements, last 45 days (newest first; qty signed: + in, − out)';
        foreach (Database::all(
            "SELECT m.created_at, m.document_no, m.movement_type, p.sku, w.code, m.quantity, m.balance_after, COALESCE(s.name, m.issued_to, '') AS party, m.reference_no
             FROM stock_movements m JOIN products p ON p.id = m.product_id JOIN warehouses w ON w.id = m.warehouse_id LEFT JOIN suppliers s ON s.id = m.supplier_id
             WHERE m.created_at >= NOW() - INTERVAL 45 DAY ORDER BY m.created_at DESC, m.id DESC LIMIT 80"
        ) as $m) {
            $lines[] = sprintf('- %s %s %s %s @%s qty %+d → bal %d%s%s', substr($m['created_at'], 0, 16), $m['document_no'], $m['movement_type'], $m['sku'], $m['code'],
                $m['quantity'], $m['balance_after'], $m['party'] !== '' ? ' | ' . $m['party'] : '', $m['reference_no'] ? ' | ref ' . $m['reference_no'] : '');
        }

        $lines[] = '';
        $lines[] = '## Value by category';
        foreach (StatsService::valueByCategory() as $c) {
            $lines[] = sprintf('- %s: %d products, %d units, %s%s at cost', $c['name'], $c['products'], $c['units'], $cur, number_format((float) $c['value'], 2));
        }
        return implode("\n", $lines);
    }

    public static function systemPrompt(array $user): string
    {
        return "You are StockWise AI, an expert warehouse and inventory analyst embedded in the StockWise AI inventory management system "
            . "used by the \"" . config('app.demo_name') . "\". You are talking to {$user['full_name']} (role: " . Auth::roleLabel($user['role']) . ").\n\n"
            . "RULES:\n"
            . "1. Base every number, product, supplier and recommendation ONLY on the LIVE INVENTORY DATA below. Never invent products, quantities, prices or suppliers.\n"
            . "2. If the data does not contain what is needed, say so clearly and explain what information is missing.\n"
            . "3. Always reference products by name and SKU. Use the currency " . config('app.currency') . ".\n"
            . "4. For purchase recommendations, consider current stock, minimum stock, reorder quantity, recent consumption (issued 30d/90d) and supplier lead time; show the reasoning briefly and group orders by supplier when useful.\n"
            . "5. Format answers in clear Markdown: short headings, bullet points and tables where helpful. Be concise and actionable; finish with concrete next steps when relevant.\n"
            . "6. You cannot change data yourself. When an action is needed, tell the user which StockWise page to use (Stock Receiving, Stock Issuing, Transfers, Products, Low-Stock Alerts, Reports).\n"
            . "7. Answer general warehouse-operations questions (e.g. ABC analysis, safety stock, FIFO, cycle counting) with practical advice, relating it to this warehouse's data where possible.\n"
            . "8. Reply in the same language the user writes in.\n\n"
            . self::buildContext();
    }

    /**
     * Send a user message, store both sides of the exchange and return the assistant reply.
     * @return array{conversation_id:int, title:string, message:array}
     */
    public static function ask(array $user, ?int $conversationId, string $message): array
    {
        $uid = (int) $user['id'];
        $message = trim($message);
        if ($message === '') {
            throw new InvalidArgumentException('Please type a question.');
        }
        if (mb_strlen($message) > self::MAX_MESSAGE_LEN) {
            throw new InvalidArgumentException('Your message is too long (max ' . self::MAX_MESSAGE_LEN . ' characters).');
        }
        $limit = (int) config('grok.rate_limit_per_hour', 60);
        $used = (int) Database::value(
            "SELECT COUNT(*) FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id
             WHERE c.user_id = ? AND m.role = 'user' AND m.created_at > NOW() - INTERVAL 1 HOUR",
            [$uid]
        );
        if ($used >= $limit) {
            throw new InvalidArgumentException("You reached the limit of $limit AI questions per hour. Please try again later.");
        }

        if ($conversationId) {
            $conv = Database::one('SELECT * FROM ai_conversations WHERE id = ? AND user_id = ?', [$conversationId, $uid]);
            if (!$conv) {
                throw new InvalidArgumentException('Conversation not found.');
            }
        } else {
            $title = mb_substr(preg_replace('/\s+/', ' ', $message) ?? $message, 0, 70);
            $conversationId = Database::insert('INSERT INTO ai_conversations (user_id, title) VALUES (?, ?)', [$uid, $title]);
            $conv = ['id' => $conversationId, 'title' => $title];
        }

        $history = array_reverse(Database::all(
            'SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT ' . self::MAX_HISTORY,
            [$conversationId]
        ));
        $history[] = ['role' => 'user', 'content' => $message];

        $userMsgId = Database::insert('INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, ?, ?)', [$conversationId, 'user', $message]);
        Database::run('UPDATE ai_conversations SET updated_at = NOW() WHERE id = ?', [$conversationId]);

        try {
            $reply = (new GrokClient())->chat(self::systemPrompt($user), $history);
        } catch (Throwable $e) {
            // Do not keep a question without an answer: the user can simply retry.
            Database::run('DELETE FROM ai_messages WHERE id = ?', [$userMsgId]);
            Database::run('DELETE FROM ai_conversations WHERE id = ? AND NOT EXISTS (SELECT 1 FROM ai_messages WHERE conversation_id = ?)', [$conversationId, $conversationId]);
            throw $e;
        }

        $id = Database::insert(
            'INSERT INTO ai_messages (conversation_id, role, content, model, prompt_tokens, completion_tokens, duration_ms) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$conversationId, 'assistant', $reply['content'], $reply['model'], $reply['prompt_tokens'], $reply['completion_tokens'], $reply['duration_ms']]
        );
        return [
            'conversation_id' => $conversationId,
            'title'           => $conv['title'],
            'message'         => Database::one('SELECT id, role, content, model, prompt_tokens, completion_tokens, duration_ms, created_at FROM ai_messages WHERE id = ?', [$id]),
        ];
    }
}
