<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

// Logout only via POST + CSRF token (prevents forced logout through links/images)
if (is_post()) {
    Csrf::verify();
    Auth::logout();
    Session::start();
    flash('success', 'You have been signed out.');
}
redirect('login.php');
