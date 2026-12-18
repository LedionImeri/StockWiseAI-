<?php
declare(strict_types=1);

/** Helpers for JSON endpoints in /api: session check, CSRF on writes, JSON body parsing. */
final class Api
{
    public static function boot(?string $permission = null): array
    {
        $user = $permission ? Auth::authorize($permission) : Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            Csrf::verify();
        }
        return $user;
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') {
            return $_POST;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            json_response(['ok' => false, 'error' => 'Invalid JSON body.'], 400);
        }
        return $data;
    }

    public static function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
    }
}
