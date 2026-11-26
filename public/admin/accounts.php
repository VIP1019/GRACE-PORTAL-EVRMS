<?php
require __DIR__ . '/../../includes/bootstrap.php';
csrf_check();
$u = require_role([ROLE_COORDINATOR]);
$myUid = (int)$u['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'create');

    if ($action === 'create') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $name = trim((string)($_POST['full_name'] ?? ''));
        $role = (int)($_POST['role_id'] ?? 2);
        $pw = (string)($_POST['password'] ?? '');
        if ($email === '' || $name === '' || strlen($pw) < 6 || !in_array($role, [ROLE_COORDINATOR, ROLE_PERSONNEL], true)) {
            flash('error', 'Fill in all fields (password must be at least 6 characters).');
        } elseif (q('SELECT 1 FROM user_account WHERE email=?', [$email])->fetch()) {
            flash('error', 'That email or username already exists.');
        } else {
            q('INSERT INTO user_account (email,password_hash,role_id,full_name,account_status) VALUES (?,?,?,?,"active")',
              [$email, password_hash($pw, PASSWORD_DEFAULT), $role, $name]);
            audit($myUid, 'create_admin', 'user_account', (int)db()->lastInsertId(), null, ['email' => $email, 'role' => $role]);
            flash('success', 'Administrative account created for ' . $name . ' (' . $email . ').');
        }
    } elseif ($action === 'update') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $target = q('SELECT * FROM user_account WHERE user_id=? AND role_id IN (1,2)', [$targetId])->fetch();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $name = trim((string)($_POST['full_name'] ?? ''));
        $role = (int)($_POST['role_id'] ?? 2);
        $status = in_array($_POST['account_status'] ?? '', ['active', 'disabled'], true) ? $_POST['account_status'] : 'active';
        $pw = (string)($_POST['password'] ?? '');

        if (!$target) {
            flash('error', 'Account not found.');
        } elseif ($email === '' || $name === '' || !in_array($role, [ROLE_COORDINATOR, ROLE_PERSONNEL], true)) {
            flash('error', 'Full name, email/username, and valid role are required.');
        } elseif (q('SELECT 1 FROM user_account WHERE email=? AND user_id<>?', [$email, $targetId])->fetch()) {
            flash('error', 'Another account is already using that email or username.');
        } elseif ($targetId === $myUid && ($status !== 'active' || $role !== ROLE_COORDINATOR)) {
            flash('error', 'You cannot disable or demote your own logged-in Coordinator account.');
        } elseif ($pw !== '' && strlen($pw) < 6) {
            flash('error', 'New password must be at least 6 characters.');
        } else {
            q('UPDATE user_account SET full_name=?,email=?,role_id=?,account_status=?,failed_logins=0 WHERE user_id=?',
              [$name, $email, $role, $status, $targetId]);
            if ($pw !== '') {
                q('UPDATE user_account SET password_hash=? WHERE user_id=?', [password_hash($pw, PASSWORD_DEFAULT), $targetId]);
            }
            audit($myUid, 'update_admin', 'user_account', $targetId, null, ['email' => $email, 'role' => $role, 'status' => $status]);
            flash('success', 'Administrative account for ' . $name . ' updated.');
        }
    } elseif ($action === 'delete') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $target = q('SELECT * FROM user_account WHERE user_id=? AND role_id IN (1,2)', [$targetId])->fetch();
        if (!$target) {
            flash('error', 'Account not found.');
        } elseif ($targetId === $myUid) {
            flash('error', 'You cannot delete your own logged-in account.');
        } else {
            try {
                // Reassign any FK references created by this admin to the current coordinator before deleting
                q('UPDATE extension_activity SET created_by=? WHERE created_by=?', [$myUid, $targetId]);
                q('UPDATE extension_activity SET team_lead_user_id=NULL WHERE team_lead_user_id=?', [$targetId]);
                q('UPDATE volunteer_assignment SET assigned_by=? WHERE assigned_by=?', [$myUid, $targetId]);
                q('UPDATE attendance SET recorded_by=? WHERE recorded_by=?', [$myUid, $targetId]);
                q('UPDATE activity_progress SET recorded_by=? WHERE recorded_by=?', [$myUid, $targetId]);
                q('UPDATE volunteer_status_history SET changed_by=? WHERE changed_by=?', [$myUid, $targetId]);
                q('UPDATE volunteer_skill SET verified_by=NULL WHERE verified_by=?', [$targetId]);
                q('UPDATE volunteer_training SET verified_by=NULL WHERE verified_by=?', [$targetId]);
                q('UPDATE file_asset SET uploaded_by=? WHERE uploaded_by=?', [$myUid, $targetId]);
                q('UPDATE certificate SET uploaded_by=? WHERE uploaded_by=?', [$myUid, $targetId]);
                q('UPDATE announcement SET created_by=? WHERE created_by=?', [$myUid, $targetId]);
                q('DELETE FROM notification WHERE user_id=?', [$targetId]);
                q('DELETE FROM report_log WHERE user_id=?', [$targetId]);
                q('UPDATE audit_log SET user_id=NULL WHERE user_id=?', [$targetId]);
                q('DELETE FROM user_account WHERE user_id=?', [$targetId]);
                audit($myUid, 'delete_admin', 'user_account', $targetId, ['email' => $target['email']], null);
                flash('success', 'Administrative account deleted.');
            } catch (Throwable $ex) {
                flash('error', 'Could not delete account: ' . $ex->getMessage());
            }
        }
    }
    redirect('/admin/accounts.php');
}

$q = trim((string)($_GET['q'] ?? ''));
$roleFilter = (int)($_GET['role'] ?? 0);
$where = ['u.role_id IN (1,2)'];
$params = [];
if ($q !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if (in_array($roleFilter, [1, 2], true)) {
    $where[] = 'u.role_id=?';
    $params[] = $roleFilter;
}

$admins = q('SELECT u.user_id,u.email,u.full_name,u.role_id,u.account_status,u.last_login_at,u.created_at,r.role_name
             FROM user_account u JOIN role r ON r.role_id=u.role_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY u.role_id ASC, u.user_id ASC', $params)->fetchAll();

$totalAdmins = count($admins);
$coordCount = (int)q('SELECT COUNT(*) FROM user_account WHERE role_id=1')->fetchColumn();
$persCount = (int)q('SELECT COUNT(*) FROM user_account WHERE role_id=2')->fetchColumn();
$activeCount = (int)q('SELECT COUNT(*) FROM user_account WHERE role_id IN (1,2) AND account_status="active"')->fetchColumn();

page_header('Administrative Accounts Governance', 'admin');
?>
<style>
  .admin-banner {
    background: linear-gradient(135deg, #FFFFFF 0%, #FDF8EE 100%);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 1.5rem 1.75rem;
    margin-bottom: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    flex-wrap: wrap;
    box-shadow: 0 4px 16px rgba(45, 3, 11, 0.04);
  }
  .admin-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
    gap: 1.15rem;
    margin-bottom: 1.5rem;
  }
  .admin-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 2px 10px rgba(16, 24, 40, 0.04);
    transition: transform .16s ease, box-shadow .16s ease;
  }
  .admin-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(45, 3, 11, 0.09);
  }
  .ac-top {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    padding: .75rem 1.15rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .ac-top.personnel {
    background: linear-gradient(135deg, #1E293B 0%, #334155 100%);
  }
  .ac-body {
    padding: 1.15rem 1.25rem;
    flex: 1;
  }
  .ac-avatar {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: var(--gold-100);
    color: var(--maroon-800);
    font-family: var(--serif);
    font-weight: 800;
    font-size: 1.15rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border: 2px solid #F2D68B;
  }
  .ac-foot {
    padding: .75rem 1.25rem;
    background: #FAFBFD;
    border-top: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .5rem;
  }

  /* Modal */
  .ev-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(17, 24, 39, 0.62);
    backdrop-filter: blur(4px);
    z-index: 500;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 1.25rem;
    overflow-y: auto;
  }
  .ev-modal-backdrop.open { display: flex; }
  .ev-modal {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 540px;
    display: flex;
    flex-direction: column;
    box-shadow: 0 24px 60px rgba(0,0,0,0.28);
    border: 1px solid var(--line);
    overflow: hidden;
  }
  .ev-modal-head {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    color: #fff;
    padding: 1.1rem 1.4rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .ev-modal-head h2 { color: #fff; margin: 0; font-size: 1.2rem; }
  .ev-modal-close {
    width: 34px; height: 34px;
    border-radius: 8px;
    background: rgba(255,255,255,0.14);
    border: 0;
    color: #fff;
    cursor: pointer;
  }
  .ev-modal-body { padding: 1.35rem 1.4rem; }
  .ev-modal-foot {
    padding: .9rem 1.4rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
    display: flex;
    justify-content: flex-end;
    gap: .5rem;
  }
</style>

<!-- Institutional Governance Banner -->
<div class="admin-banner">
  <div>
    <div style="display:flex;gap:.45rem;margin-bottom:.45rem;flex-wrap:wrap">
      <span class="chip" style="background:#FEE2E2;color:#991B1B">● Security &amp; Access Governance</span>
      <span class="chip" style="background:#EEF2FF;color:#3730A3"><i class="fas fa-shield-halved"></i> Role-Based Access Control (RBAC)</span>
    </div>
    <h1 style="margin:0 0 .25rem;font-size:1.9rem">Administrative Accounts &amp; Access Control</h1>
    <p class="hint" style="margin:0;max-width:640px">Create, edit, reset passwords, activate/disable, or remove Extension Coordinator and Extension Office Personnel accounts.</p>
  </div>
  <button type="button" class="btn" onclick="openCreateAdminModal()">
    <i class="fas fa-user-plus"></i> + Create Administrative Account
  </button>
</div>

<!-- 4 KPI Cards -->
<div class="grid g4" style="margin-bottom:1.25rem">
  <div class="kpi-card maroon-fill">
    <div class="kpi-top"><span>Total Admin Staff</span><i class="fas fa-users-gear"></i></div>
    <div class="kpi-num"><?= $coordCount + $persCount ?> <small>Accounts</small></div>
    <div class="kpi-foot"><span>Authorized Office Users</span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>Extension Coordinators</span><i class="fas fa-user-tie" style="color:var(--maroon-800)"></i></div>
    <div class="kpi-num"><?= $coordCount ?> <small>Super Admin</small></div>
    <div class="kpi-foot"><span>Full governance authority</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>Office Personnel</span><i class="fas fa-id-card-clip" style="color:var(--gold-500)"></i></div>
    <div class="kpi-num"><?= $persCount ?> <small>Staff Admin</small></div>
    <div class="kpi-foot"><span>Operations &amp; records</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:#059669">
    <div class="kpi-top"><span>Active Credentials</span><i class="fas fa-circle-check" style="color:#059669"></i></div>
    <div class="kpi-num"><?= $activeCount ?> <small style="color:#059669">Enabled</small></div>
    <div class="kpi-foot"><span>256-Bit password hashed</span></div>
  </div>
</div>

<!-- Search & Filter Bar -->
<form method="get" class="card" style="display:flex;gap:.65rem;align-items:center;flex-wrap:wrap;padding:.95rem 1.25rem">
  <div style="position:relative;flex:1;min-width:220px">
    <i class="fas fa-magnifying-glass" style="position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:var(--maroon-800)"></i>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search administrative accounts by full name, email, or username..." style="padding-left:2.5rem">
  </div>
  <select name="role" style="width:auto;min-width:210px" onchange="this.form.submit()">
    <option value="0">All Administrative Roles</option>
    <option value="1"<?= $roleFilter === 1 ? ' selected' : '' ?>>Extension Coordinator</option>
    <option value="2"<?= $roleFilter === 2 ? ' selected' : '' ?>>Extension Office Personnel</option>
  </select>
  <button class="btn btn-sm" type="submit">Filter</button>
  <?php if ($q !== '' || $roleFilter !== 0): ?>
    <a class="btn btn-outline btn-sm" href="/admin/accounts.php">Reset</a>
  <?php endif; ?>
</form>

<!-- Formal Card Grid of Administrative Accounts -->
<div class="admin-cards-grid">
<?php foreach ($admins as $a):
    $aid = (int)$a['user_id'];
    $isCoord = (int)$a['role_id'] === ROLE_COORDINATOR;
    $parts = preg_split('/\s+/', trim((string)($a['full_name'] ?: $a['email'])));
    $ini = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? '', 0, 1));
?>
  <div class="admin-card">
    <div class="ac-top <?= $isCoord ? '' : 'personnel' ?>">
      <span class="chip" style="background:rgba(255,255,255,0.16);color:#fff;border:1px solid rgba(255,255,255,0.28)">
        <i class="fas <?= $isCoord ? 'fa-user-tie' : 'fa-user-gear' ?>"></i> <?= e($a['role_name']) ?>
      </span>
      <?= status_chip($a['account_status']) ?>
    </div>
    <div class="ac-body">
      <div style="display:flex;align-items:center;gap:.85rem;margin-bottom:.85rem">
        <div class="ac-avatar"><?= e($ini) ?></div>
        <div>
          <strong style="font-family:var(--serif);font-size:1.2rem;color:#111827;display:block;line-height:1.2">
            <?= e($a['full_name'] ?: 'Administrator') ?>
            <?php if ($aid === $myUid): ?><span class="chip chip-accepted" style="font-size:.6rem;vertical-align:middle">You</span><?php endif; ?>
          </strong>
          <span class="hint"><i class="fas fa-envelope"></i> <?= e($a['email']) ?></span>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;background:#F9FAFB;border:1px solid var(--line);border-radius:10px;padding:.65rem .85rem;font-size:.76rem">
        <div>
          <span style="color:var(--muted);font-size:.66rem;font-weight:800;text-transform:uppercase;display:block">Account ID</span>
          <strong>#ADM-<?= sprintf('%03d', $aid) ?></strong>
        </div>
        <div>
          <span style="color:var(--muted);font-size:.66rem;font-weight:800;text-transform:uppercase;display:block">Last Sign-In</span>
          <strong><?= e($a['last_login_at'] ?: 'Never') ?></strong>
        </div>
      </div>
    </div>
    <div class="ac-foot">
      <button type="button" class="btn btn-outline btn-sm"
        onclick='openEditAdminModal(<?= json_encode([
            "user_id" => $aid,
            "full_name" => $a["full_name"],
            "email" => $a["email"],
            "role_id" => (int)$a["role_id"],
            "account_status" => $a["account_status"],
        ]) ?>)'>
        <i class="fas fa-pen-to-square"></i> Edit / Reset Password
      </button>

      <?php if ($aid !== $myUid): ?>
        <form method="post" data-confirm="Permanently delete this administrative account?" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="user_id" value="<?= $aid ?>">
          <button type="submit" class="btn btn-bad btn-sm"><i class="fas fa-trash"></i> Delete</button>
        </form>
      <?php else: ?>
        <span class="hint" style="font-size:.72rem">Active Session</span>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- Create / Edit Administrative Account Modal -->
<div class="ev-modal-backdrop" id="adminAccountModal">
  <div class="ev-modal" role="dialog" aria-modal="true">
    <div class="ev-modal-head">
      <div>
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">Administrative Credential Manager</div>
        <h2 id="adminModalTitle"><i class="fas fa-user-plus"></i> Create Administrative Account</h2>
      </div>
      <button type="button" class="ev-modal-close" onclick="closeAdminModal()"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="adm_action" value="create">
      <input type="hidden" name="user_id" id="adm_user_id" value="0">
      <div class="ev-modal-body">
        <label for="adm_full_name" style="margin-top:0">Full Name *</label>
        <input type="text" id="adm_full_name" name="full_name" placeholder="e.g. Mary Grace Bolos" required>

        <label for="adm_email">Email Address or Username *</label>
        <input type="text" id="adm_email" name="email" placeholder="e.g. mgbolos@ucn.edu.ph or admin" required>

        <div class="grid g2">
          <div>
            <label for="adm_role_id">Administrative Role *</label>
            <select id="adm_role_id" name="role_id">
              <option value="2">Extension Office Personnel</option>
              <option value="1">Extension Coordinator</option>
            </select>
          </div>
          <div id="adm_status_wrap">
            <label for="adm_status">Account Standing</label>
            <select id="adm_status" name="account_status">
              <option value="active">Active (Can Sign In)</option>
              <option value="disabled">Disabled (Suspended)</option>
            </select>
          </div>
        </div>

        <label for="adm_password" id="adm_pw_label">Password (minimum 6 characters) *</label>
        <input type="password" id="adm_password" name="password" placeholder="Enter password...">
        <div class="hint" id="adm_pw_hint">Leave blank when editing to keep the current password unchanged.</div>
      </div>
      <div class="ev-modal-foot">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeAdminModal()">Cancel</button>
        <button type="submit" class="btn btn-sm" id="adm_submit_btn"><i class="fas fa-floppy-disk"></i> Save Account</button>
      </div>
    </form>
  </div>
</div>

<script src="/assets/js/app.js"></script>
<script>
function openCreateAdminModal() {
  document.getElementById('adminModalTitle').innerHTML = '<i class="fas fa-user-plus"></i> Create Administrative Account';
  document.getElementById('adm_action').value = 'create';
  document.getElementById('adm_user_id').value = '0';
  document.getElementById('adm_full_name').value = '';
  document.getElementById('adm_email').value = '';
  document.getElementById('adm_role_id').value = '2';
  document.getElementById('adm_status').value = 'active';
  document.getElementById('adm_status_wrap').style.display = 'none';
  document.getElementById('adm_password').value = '';
  document.getElementById('adm_password').required = true;
  document.getElementById('adm_pw_label').textContent = 'Password (minimum 6 characters) *';
  document.getElementById('adm_pw_hint').style.display = 'none';
  document.getElementById('adminAccountModal').classList.add('open');
}
function openEditAdminModal(data) {
  document.getElementById('adminModalTitle').innerHTML = '<i class="fas fa-user-pen"></i> Edit Administrative Account';
  document.getElementById('adm_action').value = 'update';
  document.getElementById('adm_user_id').value = data.user_id;
  document.getElementById('adm_full_name').value = data.full_name || '';
  document.getElementById('adm_email').value = data.email || '';
  document.getElementById('adm_role_id').value = data.role_id;
  document.getElementById('adm_status').value = data.account_status === 'disabled' ? 'disabled' : 'active';
  document.getElementById('adm_status_wrap').style.display = 'block';
  document.getElementById('adm_password').value = '';
  document.getElementById('adm_password').required = false;
  document.getElementById('adm_pw_label').textContent = 'Reset Password (optional)';
  document.getElementById('adm_pw_hint').style.display = 'block';
  document.getElementById('adminAccountModal').classList.add('open');
}
function closeAdminModal() {
  document.getElementById('adminAccountModal').classList.remove('open');
}
document.getElementById('adminAccountModal').addEventListener('click', function (e) {
  if (e.target === this) closeAdminModal();
});
</script>
<?php page_footer();
