<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Api::boot('ai.use');
$uid = (int) $user['id'];
$action = (string) ($_GET['action'] ?? '');

switch ($action) {
    case 'conversations':
        json_response(['ok' => true, 'items' => Database::all(
            'SELECT c.id, c.title, c.updated_at, (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id) AS messages
             FROM ai_conversations c WHERE c.user_id = ? ORDER BY c.updated_at DESC, c.id DESC LIMIT 50',
            [$uid]
        )]);

    case 'messages':
        $cid = (int) ($_GET['id'] ?? 0);
        $conv = Database::one('SELECT id, title FROM ai_conversations WHERE id = ? AND user_id = ?', [$cid, $uid]);
        if (!$conv) {
            json_response(['ok' => false, 'error' => 'Conversation not found.'], 404);
        }
        json_response(['ok' => true, 'conversation' => $conv, 'items' => Database::all(
            'SELECT id, role, content, model, prompt_tokens, completion_tokens, duration_ms, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY id',
            [$cid]
        )]);

    case 'send':
        Api::requirePost();
        $body = Api::body();
        @set_time_limit(180);
        session_write_close(); // do not block other requests of this user while waiting for Grok
        try {
            $result = AiService::ask($user, isset($body['conversation_id']) && $body['conversation_id'] ? (int) $body['conversation_id'] : null, (string) ($body['message'] ?? ''));
            json_response(['ok' => true] + $result);
        } catch (InvalidArgumentException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (GrokException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage(), 'grok_status' => $e->status], 502);
        }

    case 'delete':
        Api::requirePost();
        $cid = (int) (Api::body()['id'] ?? 0);
        Database::run('DELETE FROM ai_conversations WHERE id = ? AND user_id = ?', [$cid, $uid]);
        json_response(['ok' => true]);

    default:
        json_response(['ok' => false, 'error' => 'Unknown action.'], 404);
}
