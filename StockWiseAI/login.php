<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if (Auth::check()) {
    redirect('dashboard.php');
}

$error = null;
$email = '';
if (is_post()) {
    Csrf::verify();
    $email = (string) input('email', '');
    $password = (string) ($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $result = Auth::attempt($email, $password);
        if ($result['ok']) {
            $to = $_SESSION['_intended'] ?? null;
            unset($_SESSION['_intended']);
            // Only redirect to local paths inside the app
            $baseUrl = rtrim((string) config('app.base_url'), '/') . '/';
            redirect(is_string($to) && str_starts_with($to, $baseUrl) && !str_contains($to, '/api/') ? $to : 'dashboard.php');
        }
        $error = $result['error'];
    }
}
$flashes = take_flashes();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · <?= e(config('app.name')) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="auth-page">
  <section class="auth-visual">
    <a class="brand" href="#" style="padding:0">
      <span class="brand-logo"><?= icon('layers', 20) ?></span>
      <span class="brand-text"><strong>StockWise</strong><em>AI</em></span>
    </a>
    <div>
      <h1>Intelligent warehouse &amp; <em>inventory management.</em></h1>
      <p>Track every unit across warehouses, receive and issue stock with full traceability, and let Grok AI tell you what to reorder — before you run out.</p>
      <div class="auth-feature"><span class="ic"><?= icon('warehouse', 18) ?></span><div><strong>Multi-warehouse stock</strong><br><small>Real-time quantities, transfers and a complete movement ledger.</small></div></div>
      <div class="auth-feature"><span class="ic"><?= icon('alert', 18) ?></span><div><strong>Automatic low-stock alerts</strong><br><small>Thresholds per product with suggested purchase quantities.</small></div></div>
      <div class="auth-feature"><span class="ic"><?= icon('sparkles', 18) ?></span><div><strong>Grok AI inventory analyst</strong><br><small>Ask questions about your real inventory data in plain language.</small></div></div>
      <div class="auth-mock">
        <div class="auth-mock-row"><span>StockWise Demo Warehouse</span><strong>2 locations</strong></div>
        <div class="auth-mock-row"><span>Products tracked</span><strong><?= (int) Database::value('SELECT COUNT(*) FROM products') ?></strong></div>
        <div class="auth-mock-row"><span>Movements recorded</span><strong><?= (int) Database::value('SELECT COUNT(*) FROM stock_movements') ?></strong></div>
      </div>
    </div>
    <small class="auth-foot">University project · PHP 8 · MySQL · Grok API (xAI)</small>
  </section>

  <section class="auth-form-wrap">
    <div class="auth-card">
      <h2>Welcome back</h2>
      <p>Sign in to the <?= e(config('app.demo_name')) ?>.</p>
      <?php foreach ($flashes as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><span><?= e($f['message']) ?></span></div><?php endforeach; ?>
      <?php if ($error): ?><div class="alert alert-error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post" autocomplete="on" novalidate>
        <?= Csrf::field() ?>
        <div class="field">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username" maxlength="150">
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autocomplete="current-password" maxlength="200">
        </div>
        <button class="btn btn-primary btn-block" type="submit" style="height:44px">Sign in</button>
      </form>
      <div class="demo-box">
        <strong>Demo accounts</strong> <small class="muted">— click to fill in</small>
        <div class="demo-accounts">
          <button type="button" class="demo-account" data-email="admin@stockwise.local" data-pass="Admin@123"><span><b>Administrator</b><br><small>admin@stockwise.local</small></span><span class="badge badge-primary">Admin@123</span></button>
          <button type="button" class="demo-account" data-email="manager@stockwise.local" data-pass="Manager@123"><span><b>Inventory Manager</b><br><small>manager@stockwise.local</small></span><span class="badge badge-info">Manager@123</span></button>
          <button type="button" class="demo-account" data-email="staff@stockwise.local" data-pass="Staff@123"><span><b>Warehouse Staff</b><br><small>staff@stockwise.local</small></span><span class="badge badge-neutral">Staff@123</span></button>
        </div>
      </div>
    </div>
  </section>
</div>
<script src="<?= e(asset('js/login.js')) ?>"></script>
</body>
</html>
