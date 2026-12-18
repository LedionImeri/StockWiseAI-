<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Api::boot();
Api::requirePost();

if (($_GET['action'] ?? '') === 'theme') {
    $theme = (string) (Api::body()['theme'] ?? '');
    if (!in_array($theme, ['light', 'dark', 'system'], true)) {
        json_response(['ok' => false, 'error' => 'Invalid theme.'], 422);
    }
    Database::run('UPDATE users SET theme = ? WHERE id = ?', [$theme, $user['id']]);
    json_response(['ok' => true, 'theme' => $theme]);
}
json_response(['ok' => false, 'error' => 'Unknown action.'], 404);
