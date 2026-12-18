<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$user = Auth::authorize('users.manage');
$reopen = false;

if (is_post()) {
    Csrf::verify();
    $action = (string) input('action');
    $id = int_input('id');
    $target = $id ? Database::one('SELECT * FROM users WHERE id = ?', [$id]) : null;

    if ($action === 'toggle' && $target) {
        if ($id === (int) $user['id']) {
            flash('error', 'You cannot deactivate your own account.');
        } else {
            $new = (int) $target['is_active'] ? 0 : 1;
            if (!$new && $target['role'] === 'admin' && (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1") <= 1) {
                flash('error', 'At least one active administrator is required.');
            } else {
                Database::run('UPDATE users SET is_active = ? WHERE id = ?', [$new, $id]);
                flash('success', "{$target['full_name']} was " . ($new ? 'activated' : 'deactivated') . '.');
            }
        }
        redirect('users.php');
    }
    if ($action === 'delete' && $target) {
        if ($id === (int) $user['id']) {
            flash('error', 'You cannot delete your own account.');
        } elseif ($target['role'] === 'admin' && (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'") <= 1) {
            flash('error', 'The last administrator cannot be deleted.');
        } else {
            Database::run('DELETE FROM users WHERE id = ?', [$id]); // movements keep user_id = NULL (FK SET NULL)
            flash('success', "User {$target['full_name']} was deleted. Their stock movements remain in the ledger.");
        }
        redirect('users.php');
    }

    // create / update
    $rules = ['full_name' => 'required|max:100', 'email' => 'required|email|max:150', 'role' => 'required|in:admin,manager,staff', 'phone' => 'max:30', 'job_title' => 'max:100'];
    $rules['password'] = $id ? 'min:8|max:200' : 'required|min:8|max:200';
    $v = Validator::make($_POST, $rules);
    $d = $v->data();
    if (!$v->fails()) {
        if (Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$d['email'], $id])) {
            $v->addError('email', 'This email address is already registered.');
        }
        if ($d['password'] && !preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', (string) $d['password'])) {
            $v->addError('password', 'Password must be at least 8 characters and contain letters and numbers.');
        }
        if ($id === (int) $user['id'] && $d['role'] !== 'admin') {
            $v->addError('role', 'You cannot remove your own administrator role.');
        }
    }
    if ($v->fails()) {
        flash('error', $v->firstError());
        keep_old(array_diff_key($_POST, ['password' => 1]));
        $reopen = true;
    } else {
        if ($id && $target) {
            Database::run('UPDATE users SET full_name = ?, email = ?, role = ?, phone = ?, job_title = ? WHERE id = ?', [$d['full_name'], $d['email'], $d['role'], $d['phone'], $d['job_title'], $id]);
            if ($d['password']) {
                Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string) $d['password'], PASSWORD_DEFAULT), $id]);
            }
            flash('success', "User {$d['full_name']} was updated.");
        } else {
            Database::insert('INSERT INTO users (full_name, email, password_hash, role, phone, job_title) VALUES (?, ?, ?, ?, ?, ?)',
                [$d['full_name'], $d['email'], password_hash((string) $d['password'], PASSWORD_DEFAULT), $d['role'], $d['phone'], $d['job_title']]);
            flash('success', "User {$d['full_name']} was created.");
        }
        clear_old();
        redirect('users.php');
    }
}

$rows = Database::all(
    'SELECT u.*, (SELECT COUNT(*) FROM stock_movements m WHERE m.user_id = u.id) AS movements FROM users u ORDER BY FIELD(u.role, \'admin\', \'manager\', \'staff\'), u.full_name'
);

$pageTitle = 'Users & Roles';
$pageSubtitle = 'Manage who can access the system and what they are allowed to do';
$pageActions = '<button class="btn btn-primary" data-action="open-modal" data-target="user-modal" data-create-title="New user">' . icon('plus', 16) . ' New user</button>';
require APP_ROOT . '/app/views/layout/header.php';
?>
<?php if ($reopen): ?><span data-reopen-modal="user-modal" hidden></span><?php endif; ?>
<div class="grid grid-3 mb">
  <?php foreach ([['admin', 'Administrator', 'Full access: users, settings, demo reset, all inventory functions.', 'shield'], ['manager', 'Inventory Manager', 'Products, categories, suppliers, warehouses, stock operations, reports, AI.', 'chart'], ['staff', 'Warehouse Staff', 'Receive, issue and transfer stock; view inventory; use the AI assistant.', 'box']] as [$r, $label, $desc, $ic]): ?>
    <div class="card kpi"><div class="kpi-top"><span class="kpi-label"><?= e($label) ?></span><span class="kpi-icon tone-primary"><?= icon($ic, 20) ?></span></div><div class="kpi-value"><?= count(array_filter($rows, static fn($u) => $u['role'] === $r)) ?></div><div class="kpi-meta"><?= e($desc) ?></div></div>
  <?php endforeach; ?>
</div>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>User</th><th>Role</th><th>Job title</th><th class="num">Movements</th><th>Last login</th><th>Status</th><th class="actions">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u):
        $record = ['id' => $u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role'], 'phone' => $u['phone'], 'job_title' => $u['job_title']]; ?>
      <tr>
        <td><div class="cell-main"><span class="avatar"><?= e(initials($u['full_name'])) ?></span><div><strong><?= e($u['full_name']) ?><?= (int) $u['id'] === (int) $user['id'] ? ' <span class="badge badge-neutral">You</span>' : '' ?></strong><small><?= e($u['email']) ?></small></div></div></td>
        <td><span class="badge badge-<?= ['admin' => 'primary', 'manager' => 'info', 'staff' => 'neutral'][$u['role']] ?>"><?= e(Auth::roleLabel($u['role'])) ?></span></td>
        <td><?= e($u['job_title'] ?: '—') ?></td>
        <td class="num"><?= (int) $u['movements'] ?></td>
        <td><?= e($u['last_login_at'] ? time_ago($u['last_login_at']) : 'Never') ?></td>
        <td><?= (int) $u['is_active'] ? '<span class="badge badge-success badge-dot">Active</span>' : '<span class="badge badge-neutral badge-dot">Disabled</span>' ?></td>
        <td class="actions">
          <button class="btn btn-xs btn-ghost btn-icon" title="Edit" data-action="open-modal" data-target="user-modal" data-edit-title="Edit user" data-record="<?= e(json_encode($record)) ?>"><?= icon('edit', 15) ?></button>
          <?php if ((int) $u['id'] !== (int) $user['id']): ?>
            <form method="post" style="display:inline"><?= Csrf::field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-xs btn-secondary" data-no-busy><?= (int) $u['is_active'] ? 'Disable' : 'Enable' ?></button></form>
            <form method="post" style="display:inline" data-confirm="Delete user <?= e($u['full_name']) ?>? Their movements stay in the ledger without a user reference." data-confirm-label="Delete user"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-xs btn-ghost btn-icon" title="Delete" data-no-busy><?= icon('trash', 15) ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="modal" id="user-modal" hidden>
  <div class="modal-dialog" role="dialog" aria-modal="true">
    <form method="post" novalidate autocomplete="off">
      <div class="modal-head"><h3 data-modal-title>New user</h3><button type="button" class="icon-btn" data-action="close-modal" aria-label="Close"><?= icon('x') ?></button></div>
      <div class="modal-body form-grid">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= e(old('id')) ?>">
        <div class="field"><label for="u-name">Full name <span class="req">*</span></label><input id="u-name" name="full_name" maxlength="100" required value="<?= e(old('full_name')) ?>"></div>
        <div class="field"><label for="u-email">Email <span class="req">*</span></label><input type="email" id="u-email" name="email" maxlength="150" required value="<?= e(old('email')) ?>"></div>
        <div class="field"><label for="u-role">Role <span class="req">*</span></label><select id="u-role" name="role" data-default="staff"><?php foreach (['staff', 'manager', 'admin'] as $r): ?><option value="<?= $r ?>" <?= old('role', 'staff') === $r ? 'selected' : '' ?>><?= e(Auth::roleLabel($r)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="u-job">Job title</label><input id="u-job" name="job_title" maxlength="100" value="<?= e(old('job_title')) ?>"></div>
        <div class="field"><label for="u-phone">Phone</label><input type="tel" id="u-phone" name="phone" maxlength="30" value="<?= e(old('phone')) ?>"></div>
        <div class="field"><label for="u-pass">Password</label><input type="password" id="u-pass" name="password" maxlength="200" autocomplete="new-password"><div class="hint">Min. 8 characters with letters and numbers. Leave empty when editing to keep the current password.</div></div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-action="close-modal">Cancel</button><button class="btn btn-primary" type="submit">Save user</button></div>
    </form>
  </div>
</div>
<?php clear_old(); require APP_ROOT . '/app/views/layout/footer.php'; ?>
