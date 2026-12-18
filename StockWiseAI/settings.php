<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::authorize('settings.manage');
$test = null;

if (is_post()) {
    Csrf::verify();
    $action = (string) input('action');
    if ($action === 'reset-demo') {
        if (strtoupper(trim((string) input('confirm_text'))) !== 'RESET') {
            flash('error', 'Demo reset cancelled: type RESET in the confirmation box to proceed.');
            redirect('settings.php');
        }
        $counts = DemoService::reset();
        flash('success', sprintf('Demo data restored: %d products, %d categories, %d suppliers, %d warehouses, %d receipts, %d issues, %d transfers, %d ledger entries.',
            $counts['products'], $counts['categories'], $counts['suppliers'], $counts['warehouses'], $counts['receipts'], $counts['issues'], $counts['stock_transfers'], $counts['stock_movements']));
        redirect('settings.php');
    }
    if ($action === 'test-ai') {
        $client = new GrokClient();
        $test = ['ok' => false];
        try {
            if (!GrokClient::isConfigured()) {
                throw new GrokException('No API key configured.', 0);
            }
            $models = $client->listModels();
            $reply = $client->chat('You are a connectivity check. Answer with one short sentence.', [['role' => 'user', 'content' => 'Reply exactly: StockWise AI connection OK']], ['max_output_tokens' => 50, 'temperature' => 0]);
            $test = ['ok' => true, 'models' => $models, 'reply' => $reply];
        } catch (GrokException $e) {
            $test = ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}

$counts = DemoService::counts();
$dbVersion = (string) Database::value('SELECT VERSION()');
$dbSize = (float) Database::value('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()');
$aiStats = Database::one("SELECT COUNT(*) AS msgs, COALESCE(SUM(prompt_tokens), 0) AS pt, COALESCE(SUM(completion_tokens), 0) AS ct, MAX(created_at) AS last FROM ai_messages WHERE role = 'assistant'");

$pageTitle = 'System Settings';
$pageSubtitle = 'AI integration, demo environment and system information';
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="grid grid-2 mb">
  <div class="card">
    <div class="card-head"><div><h3><?= icon('sparkles', 18) ?> Grok AI integration (xAI)</h3><p>Server-side PHP cURL · the key is never exposed to the browser</p></div>
      <?= GrokClient::isConfigured() ? '<span class="badge badge-success badge-dot">Configured</span>' : '<span class="badge badge-danger badge-dot">Not configured</span>' ?></div>
    <div class="card-body">
      <dl class="kv">
        <dt>API endpoint</dt><dd><code><?= e(config('grok.base_url')) ?>/responses</code></dd>
        <dt>Model</dt><dd><code><?= e(config('grok.model')) ?></code> <small class="muted">fallbacks: <?= e(implode(', ', (array) config('grok.fallback_models'))) ?></small></dd>
        <dt>API key</dt><dd><?= GrokClient::isConfigured() ? '<code>' . e(GrokClient::maskedKey()) . '</code>' : '<span class="text-danger">missing</span>' ?></dd>
        <dt>Key source</dt><dd><?= getenv('XAI_API_KEY') ? 'Environment variable XAI_API_KEY' : (is_file(APP_ROOT . '/app/config/config.local.php') ? 'app/config/config.local.php' : '—') ?></dd>
        <dt>Rate limit</dt><dd><?= (int) config('grok.rate_limit_per_hour') ?> questions / user / hour</dd>
        <dt>Usage so far</dt><dd><?= (int) $aiStats['msgs'] ?> answers · <?= num($aiStats['pt']) ?> input / <?= num($aiStats['ct']) ?> output tokens</dd>
      </dl>
      <?php if (!GrokClient::isConfigured()): ?>
        <div class="alert alert-info" style="margin:16px 0 0"><?= icon('info') ?><span>Create <code>app/config/config.local.php</code> from <code>config.local.example.php</code> and set <code>'api_key' =&gt; 'xai-…'</code>, then reload this page.</span></div>
      <?php endif; ?>
      <?php if ($test): ?>
        <?php if ($test['ok']): ?>
          <div class="alert alert-success" style="margin:16px 0 0"><?= icon('check') ?><span><strong>Connection successful.</strong> Model <code><?= e($test['reply']['model']) ?></code> replied in <?= num($test['reply']['duration_ms'] / 1000, 1) ?> s: “<?= e(mb_strimwidth($test['reply']['content'], 0, 120, '…')) ?>”. Models available to this key: <?= e(implode(', ', array_slice($test['models'], 0, 12))) ?></span></div>
        <?php else: ?>
          <div class="alert alert-error" style="margin:16px 0 0"><?= icon('alert') ?><span><strong>Connection failed.</strong> <?= e($test['error']) ?></span></div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <div class="card-foot"><span class="muted">Sends a tiny real request to the Grok API.</span>
      <form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="test-ai"><button class="btn btn-secondary btn-sm" type="submit"><?= icon('refresh', 14) ?> Test connection</button></form></div>
  </div>

  <div class="card">
    <div class="card-head"><div><h3><?= icon('info', 18) ?> System information</h3></div></div>
    <div class="card-body">
      <dl class="kv">
        <dt>Application</dt><dd><?= e(config('app.name')) ?> · <?= e(config('app.env')) ?></dd>
        <dt>PHP</dt><dd><?= e(PHP_VERSION) ?> (cURL <?= e(curl_version()['version'] ?? '?') ?>)</dd>
        <dt>Database</dt><dd><?= e(config('db.name')) ?> · MySQL/MariaDB <?= e($dbVersion) ?> · <?= num($dbSize / 1024, 0) ?> KB</dd>
        <dt>Timezone</dt><dd><?= e(date_default_timezone_get()) ?> (<?= e(date('Y-m-d H:i')) ?>)</dd>
        <dt>Records</dt><dd><?= $counts['products'] ?> products · <?= $counts['stock_movements'] ?> movements · <?= $counts['stock_transfers'] ?> transfers · <?= $counts['users'] ?> users</dd>
        <dt>Session timeout</dt><dd><?= (int) config('app.session_lifetime') / 60 ?> minutes of inactivity</dd>
        <dt>Login protection</dt><dd><?= (int) config('security.login_max_attempts') ?> attempts / <?= (int) config('security.login_window_minutes') ?> min</dd>
      </dl>
    </div>
  </div>
</div>

<div class="card danger-zone">
  <div class="card-head"><div><h3><?= icon('refresh', 18) ?> Reset the StockWise Demo Warehouse</h3><p>Restores the original demonstration data from <code>database/demo_data.sql</code></p></div></div>
  <div class="card-body">
    <p style="margin-top:0">This deletes all current products, categories, suppliers, warehouses, stock levels, movements, transfers and notifications, and re-creates the original demo:
      <strong>30 products, 6 categories, 8 suppliers, 2 warehouses, 15 receipts, 12 issues, 4 transfers</strong> and the low-stock situation used in the presentation.
      Demo accounts are restored to their original passwords; other user accounts and AI conversations are kept. The reset runs in a single transaction.</p>
    <form method="post" class="flex wrap" data-confirm="Reset all inventory data to the original demo? Every change made since the last reset will be lost." data-confirm-label="Reset demo data">
      <?= Csrf::field() ?><input type="hidden" name="action" value="reset-demo">
      <input type="text" name="confirm_text" placeholder="Type RESET to confirm" style="max-width:240px" autocomplete="off" required aria-label="Type RESET to confirm">
      <button class="btn btn-danger" type="submit" data-no-busy><?= icon('refresh', 16) ?> Reset demo data</button>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
