<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Api::boot();
$uid = (int) $user['id'];
$action = (string) ($_GET['action'] ?? 'list');

switch ($action) {
    case 'count':
        json_response(['ok' => true, 'unread' => NotificationService::unreadCount($uid)]);
    case 'read':
        Api::requirePost();
        $id = (int) (Api::body()['id'] ?? 0);
        Database::run('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $uid]);
        json_response(['ok' => true, 'unread' => NotificationService::unreadCount($uid)]);
    case 'read-all':
        Api::requirePost();
        Database::run('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
        json_response(['ok' => true, 'unread' => 0]);
    default:
        $items = NotificationService::latest($uid, 15);
        foreach ($items as &$n) {
            $n['is_read'] = (bool) $n['is_read'];
        }
        json_response(['ok' => true, 'unread' => NotificationService::unreadCount($uid), 'items' => $items]);
}
