<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::authorize('ai.use');

$configured = GrokClient::isConfigured();
$k = StatsService::kpis();
$preset = (string) ($_GET['prompt'] ?? '');
$presetText = AiService::PROMPTS[$preset][1] ?? '';

$pageTitle = 'AI Assistant';
$pageSubtitle = 'Grok analyses your live inventory data — ask anything about stock, replenishment and operations';
$pageScripts = ['assistant.js'];
require APP_ROOT . '/app/views/layout/header.php';
?>
<div class="ai-layout" id="ai-app" data-configured="<?= $configured ? '1' : '0' ?>" data-preset="<?= e($presetText) ?>">
  <aside class="card ai-sidebar">
    <div class="card-body"><button class="btn btn-gradient btn-block" id="new-chat" type="button"><?= icon('plus', 16) ?> New conversation</button></div>
    <div class="nav-group" style="color:var(--text-3);padding:4px 18px 6px">History</div>
    <div class="conv-list" id="conv-list"><div class="muted" style="padding:10px">Loading…</div></div>
    <div class="card-body" style="border-top:1px solid var(--border)">
      <small class="muted">Context sent with each question</small>
      <div class="entity-meta" style="margin-top:6px;font-size:12.5px">
        <span><?= icon('box', 14) ?> <?= (int) $k['products'] ?> products · <?= num($k['units']) ?> units</span>
        <span><?= icon('alert', 14) ?> <?= (int) $k['low_stock'] + (int) $k['out_of_stock'] ?> low-stock alerts</span>
        <span><?= icon('history', 14) ?> Movements of the last 45 days</span>
        <span><?= icon('truck', 14) ?> <?= (int) $k['suppliers'] ?> suppliers · <?= (int) $k['warehouses'] ?> warehouses</span>
      </div>
    </div>
  </aside>

  <section class="card ai-chat">
    <div class="ai-chat-head">
      <span class="ai-orb"><?= icon('sparkles', 20) ?></span>
      <div><strong id="chat-title">StockWise AI · powered by Grok</strong><br><small class="muted">Model: <?= e((string) config('grok.model')) ?> · xAI API · answers use live database data</small></div>
      <div class="ai-context-chips">
        <?php if ($configured): ?><span class="badge badge-success badge-dot">Connected</span><?php else: ?><span class="badge badge-danger badge-dot">API key missing</span><?php endif; ?>
      </div>
    </div>
    <?php if (!$configured): ?>
      <div class="alert alert-warning ai-banner"><?= icon('alert') ?><span><strong>Grok API key not configured.</strong> Copy <code>app/config/config.local.example.php</code> to <code>app/config/config.local.php</code> and set your xAI API key (from console.x.ai), or set the <code>XAI_API_KEY</code> environment variable. The key stays on the server and is never sent to the browser.<?= Auth::can('settings.manage') ? ' You can test the connection on the <a href="' . e(url('settings.php')) . '">System Settings</a> page.' : '' ?></span></div>
    <?php endif; ?>
    <div class="ai-messages" id="messages">
      <div class="ai-welcome" id="welcome">
        <span class="ai-orb"><?= icon('sparkles', 28) ?></span>
        <h2>How can I help with your inventory today?</h2>
        <p>I read the current stock levels, movements, suppliers and alerts of the <?= e(config('app.demo_name')) ?> before every answer.</p>
        <div class="prompt-grid">
          <?php foreach (AiService::PROMPTS as $key => [$label, $text, $ic]): ?>
            <button class="prompt-card" type="button" data-prompt="<?= e($text) ?>" <?= $configured ? '' : 'disabled' ?>><strong><?= icon($ic, 16) ?> <?= e($label) ?></strong><small><?= e(mb_strimwidth($text, 0, 95, '…')) ?></small></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="ai-input">
      <form id="chat-form">
        <textarea id="chat-input" rows="1" maxlength="<?= AiService::MAX_MESSAGE_LEN ?>" placeholder="<?= $configured ? 'Ask about stock levels, reorders, suppliers, movements…' : 'Configure the Grok API key to start chatting' ?>" <?= $configured ? '' : 'disabled' ?> aria-label="Message"></textarea>
        <button class="btn btn-primary" type="submit" id="send-btn" <?= $configured ? '' : 'disabled' ?> data-no-busy><?= icon('send', 16) ?> Send</button>
      </form>
      <div class="ai-hint"><span>Enter to send · Shift+Enter for a new line</span><span>AI answers can contain mistakes — verify important figures in Reports.</span></div>
    </div>
  </section>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
