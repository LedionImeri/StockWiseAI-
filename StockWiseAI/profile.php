<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::requireLogin();
$uid = (int) $user['id'];
$errors = [];

if (is_post()) {
    Csrf::verify();
    $action = (string) input('action');
    if ($action === 'profile') {
        $v = Validator::make($_POST, ['full_name' => 'required|max:100', 'email' => 'required|email|max:150', 'phone' => 'max:30', 'job_title' => 'max:100', 'theme' => 'required|in:light,dark,system']);
        $d = $v->data();
        if (!$v->fails() && Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$d['email'], $uid])) {
            $v->addError('email', 'This email address is already used by another account.');
        }
        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            Database::run('UPDATE users SET full_name = ?, email = ?, phone = ?, job_title = ?, theme = ? WHERE id = ?', [$d['full_name'], $d['email'], $d['phone'], $d['job_title'], $d['theme'], $uid]);
            flash('success', 'Your profile was updated.');
            redirect('profile.php');
        }
    } elseif ($action === 'password') {
        $hash = (string) Database::value('SELECT password_hash FROM users WHERE id = ?', [$uid]);
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $hash)) {
            $errors['current_password'] = 'Your current password is incorrect.';
        } elseif (!preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,200}$/', $new)) {
            $errors['new_password'] = 'New password must be at least 8 characters and contain letters and numbers.';
        } elseif ($new !== $confirm) {
            $errors['confirm_password'] = 'The passwords do not match.';
        } elseif (password_verify($new, $hash)) {
            $errors['new_password'] = 'The new password must be different from the current one.';
        } else {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            Session::regenerate();
            flash('success', 'Your password was changed.');
            redirect('profile.php');
        }
    }
}
Auth::refresh();
$user = Auth::user();
$activity = Database::one(
    "SELECT COUNT(*) AS total,
            SUM(movement_type = 'RECEIPT') AS receipts, SUM(movement_type = 'ISSUE') AS issues, SUM(movement_type = 'TRANSFER_OUT') AS transfers
     FROM stock_movements WHERE user_id = ?",
    [$uid]
);
$recent = Database::all(
    'SELECT m.document_no, m.movement_type, m.quantity, m.created_at, p.name AS product, m.product_id
     FROM stock_movements m JOIN products p ON p.id = m.product_id WHERE m.user_id = ? ORDER BY m.created_at DESC, m.id DESC LIMIT 8',
    [$uid]
);
$aiCount = (int) Database::value('SELECT COUNT(*) FROM ai_conversations WHERE user_id = ?', [$uid]);

$pageTitle = 'Profile & Settings';
$pageSubtitle = 'Your account, preferences and security';
require APP_ROOT . '/app/views/layout/header.php';
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="error-text">' . e($errors[$f]) . '</div>' : '';
$val = static fn(string $f) => e($_POST[$f] ?? $user[$f] ?? '');
?>
<div class="grid grid-main">
  <div>
    <div class="card mb">
      <div class="card-head"><h3><?= icon('user', 18) ?> Personal information</h3></div>
      <form method="post" class="card-body form-grid" novalidate>
        <?= Csrf::field() ?><input type="hidden" name="action" value="profile">
        <div class="field"><label for="full_name">Full name</label><input id="full_name" name="full_name" maxlength="100" value="<?= $val('full_name') ?>"><?= $err('full_name') ?></div>
        <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" maxlength="150" value="<?= $val('email') ?>"><?= $err('email') ?></div>
        <div class="field"><label for="phone">Phone</label><input type="tel" id="phone" name="phone" maxlength="30" value="<?= $val('phone') ?>"><?= $err('phone') ?></div>
        <div class="field"><label for="job_title">Job title</label><input id="job_title" name="job_title" maxlength="100" value="<?= $val('job_title') ?>"><?= $err('job_title') ?></div>
        <div class="field full"><label>Appearance</label>
          <div class="chips">
            <?php foreach (['light' => 'Light', 'dark' => 'Dark', 'system' => 'Match system'] as $k => $l): ?>
              <label class="chip<?= ($user['theme'] ?? 'system') === $k ? ' active' : '' ?>" style="cursor:pointer"><input type="radio" name="theme" value="<?= $k ?>" <?= ($user['theme'] ?? 'system') === $k ? 'checked' : '' ?> style="margin:0"> <?= $l ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="full form-actions"><button class="btn btn-primary" type="submit">Save profile</button></div>
      </form>
    </div>
    <div class="card">
      <div class="card-head"><h3><?= icon('shield', 18) ?> Change password</h3></div>
      <form method="post" class="card-body form-grid" novalidate autocomplete="off">
        <?= Csrf::field() ?><input type="hidden" name="action" value="password">
        <div class="field full"><label for="current_password">Current password</label><input type="password" id="current_password" name="current_password" autocomplete="current-password"><?= $err('current_password') ?></div>
        <div class="field"><label for="new_password">New password</label><input type="password" id="new_password" name="new_password" autocomplete="new-password"><?= $err('new_password') ?><div class="hint">At least 8 characters, letters and numbers. Stored with bcrypt (password_hash).</div></div>
        <div class="field"><label for="confirm_password">Confirm new password</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"><?= $err('confirm_password') ?></div>
        <div class="full form-actions"><button class="btn btn-primary" type="submit">Update password</button></div>
      </form>
    </div>
  </div>
  <div>
    <div class="card mb">
      <div class="card-body" style="text-align:center">
        <span class="avatar avatar-lg" style="margin:0 auto 12px"><?= e(initials($user['full_name'])) ?></span>
        <h3><?= e($user['full_name']) ?></h3>
        <p class="muted" style="margin:4px 0 10px"><?= e($user['email']) ?></p>
        <span class="badge badge-primary"><?= e(Auth::roleLabel($user['role'])) ?></span>
      </div>
      <dl class="kv card-body" style="border-top:1px solid var(--border)">
        <dt>Member since</dt><dd><?= e(fmt_date($user['created_at'])) ?></dd>
        <dt>Last login</dt><dd><?= e(fmt_datetime($user['last_login_at'])) ?></dd>
        <dt>Stock movements</dt><dd><?= (int) $activity['total'] ?> (<?= (int) $activity['receipts'] ?> in · <?= (int) $activity['issues'] ?> out · <?= (int) $activity['transfers'] ?> transfers)</dd>
        <dt>AI conversations</dt><dd><?= $aiCount ?></dd>
      </dl>
    </div>
    <div class="card">
      <div class="card-head"><h3><?= icon('history', 18) ?> Your recent activity</h3></div>
      <ul class="list">
        <?php if (!$recent): ?><li class="list-item muted">No stock operations yet.</li><?php endif; ?>
        <?php foreach ($recent as $m): ?>
          <li class="list-item"><div class="grow"><strong><?= e($m['product']) ?></strong><small><code><?= e($m['document_no']) ?></code> · <?= e(time_ago($m['created_at'])) ?></small></div><?= movement_badge($m['movement_type']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/app/views/layout/footer.php'; ?>
