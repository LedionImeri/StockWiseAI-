<?php
declare(strict_types=1);

/** Synchronizer-token CSRF protection for forms (hidden field) and fetch() calls (X-CSRF-Token header). */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function isValid(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
    }

    /** Validate the token of the current POST request or stop with 403. */
    public static function verify(): void
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!self::isValid($token)) {
            if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
                json_response(['ok' => false, 'error' => 'Invalid or expired security token. Reload the page.'], 403);
            }
            http_response_code(403);
            flash('error', 'Your form expired or the security token was invalid. Please try again.');
            // Go back only to a page of this application (never to an external Referer)
            $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $path = (string) (parse_url($ref, PHP_URL_PATH) ?? '');
            $host = (string) (parse_url($ref, PHP_URL_HOST) ?? '');
            $base = rtrim((string) config('app.base_url'), '/') . '/';
            $sameHost = $host === '' || $host === ($_SERVER['HTTP_HOST'] ?? '') || $host === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
            redirect($sameHost && str_starts_with($path, $base) ? $path : 'dashboard.php');
        }
    }
}
