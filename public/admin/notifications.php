<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/mailer_lib.php';
csrf_check();
$u = require_admin();
$uid = (int)$u['user_id'];

if (isset($_GET['read_all'])) {
    q('UPDATE notification SET is_read=1 WHERE user_id=?', [$uid]);
    flash('success', 'All notifications marked as read.');
    redirect('/admin/notifications.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_smtp') {
        $email = strtolower(trim((string)($_POST['smtp_email'] ?? '')));
        $pass = preg_replace('/\s+/', '', (string)($_POST['smtp_app_password'] ?? ''));
        $name = trim((string)($_POST['smtp_from_name'] ?? 'GRACE PORTAL — UCN Extension Office'));
        $siteUrl = rtrim(trim((string)($_POST['site_url'] ?? 'http://ucngraceportal.rf.gd')), '/');
        set_setting('smtp_email', $email, $uid);
        if ($pass !== '') {
            set_setting('smtp_app_password', $pass, $uid);
        }
        set_setting('smtp_from_name', $name ?: 'GRACE PORTAL — UCN Extension Office', $uid);
        if ($siteUrl !== '' && preg_match('#^https?://#i', $siteUrl)) {
            set_setting('site_url', $siteUrl, $uid);
        }
        audit($uid, 'update_smtp', 'system_setting', null);
        flash('success', 'Gmail SMTP settings saved! Every activity notification will now automatically be sent to volunteers\' Gmail accounts.');
        redirect('/admin/notifications.php');
    } elseif ($action === 'test_email') {
        $testTo = trim((string)($_POST['test_to'] ?? ''));
        [$ok, $errMsg] = send_gmail_notification(
            $testTo,
            'Test Notification from GRACE PORTAL (UCN Extension)',
            "Hello!\n\nYour Gmail SMTP integration is working properly. Every time the Extension Coordinator or Extension Office Personnel creates an activity, assigns a role, updates a status, or issues a certificate, volunteers will receive an automatic email notification in their Gmail inbox.",
            '/volunteer/dashboard.php'
        );
        if ($ok) {
            flash('success', 'Test email successfully delivered to ' . $testTo . '! Check that Gmail inbox.');
        } else {
            flash('error', 'Gmail SMTP Error: ' . $errMsg);
        }
        redirect('/admin/notifications.php');
    } elseif ($action === 'resend_one') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        $row = q('SELECT n.*,v.email AS vol_email,u.email AS u_email FROM notification n JOIN user_account u ON u.user_id=n.user_id LEFT JOIN volunteer v ON v.user_id=u.user_id WHERE n.notification_id=?', [$nid])->fetch();
        if ($row) {
            $to = $row['vol_email'] ?: $row['u_email'];
            [$ok, $errMsg] = send_gmail_notification($to, $row['title'], (string)($row['body'] ?: $row['title']), $row['link']);
            if ($ok) {
                q('UPDATE notification SET emailed_at=NOW() WHERE notification_id=?', [$nid]);
                flash('success', 'Notification emailed to ' . $to . '!');
            } else {
                flash('error', 'Gmail Error: ' . $errMsg);
            }
        }
        redirect('/admin/notifications.php');
    } elseif ($action === 'resend_all_unsent') {
        $unsent = q('SELECT n.*,v.email AS vol_email,u.email AS u_email FROM notification n JOIN user_account u ON u.user_id=n.user_id LEFT JOIN volunteer v ON v.user_id=u.user_id WHERE u.role_id=3 AND n.emailed_at IS NULL ORDER BY n.created_at DESC LIMIT 20')->fetchAll();
        $sent = 0;
        foreach ($unsent as $row) {
            $to = $row['vol_email'] ?: $row['u_email'];
            [$ok, $_e] = send_gmail_notification($to, $row['title'], (string)($row['body'] ?: $row['title']), $row['link']);
            if ($ok) {
                q('UPDATE notification SET emailed_at=NOW() WHERE notification_id=?', [$row['notification_id']]);
                $sent++;
            }
        }
        flash('success', "Delivered $sent previously unsent notification(s) to volunteers' Gmail inboxes!");
        redirect('/admin/notifications.php');
    } elseif ($action === 'broadcast') {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $targetKey = trim((string)($_POST['target'] ?? ''));
        $alsoEmail = !empty($_POST['send_gmail']);
        if ($subject === '' || $body === '') {
            flash('error', 'Enter both a subject and message for your notification.');
            redirect('/admin/notifications.php');
        }
        $targets = [];
        $link = '/volunteer/dashboard.php';
        $annAid = null;
        $annAud = 'accepted';

        if (str_starts_with($targetKey, 'vol:')) {
            $tUid = (int)substr($targetKey, 4);
            $row = q("SELECT user_id, email FROM volunteer WHERE user_id=? AND registration_status='accepted' AND active_status='active'", [$tUid])->fetch();
            if ($row) $targets = [$row];
            $annAud = 'individual';
        } elseif (str_starts_with($targetKey, 'act:')) {
            $aid = (int)substr($targetKey, 4);
            $annAid = $aid ?: null;
            $annAud = 'activity';
            $targets = q("SELECT v.user_id,v.email FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id WHERE a.activity_id=? AND a.status IN ('pending','accepted','assigned','completed')", [$aid])->fetchAll();
            $link = '/activity.php?id=' . $aid;
        } elseif ($targetKey === 'all') {
            $targets = q("SELECT user_id,email FROM volunteer WHERE registration_status='accepted' AND active_status='active'")->fetchAll();
        }

        if (!$targets) {
            flash('error', 'Select a valid recipient (individual volunteer or activity with participants).');
            redirect('/admin/notifications.php');
        }

        if ($annAud !== 'individual') {
            q('INSERT INTO announcement (title,body,activity_id,audience,created_by) VALUES (?,?,?,?,?)',
              [$subject, $body, $annAid, $annAud, $uid]);
        }
        $sentCount = 0;
        foreach ($targets as $t) {
            notify((int)$t['user_id'], 'announcement', $subject, $body, $link, $alsoEmail);
            $sentCount++;
        }
        audit($uid, 'broadcast_notification', 'notification', null, null, ['target' => $targetKey, 'count' => $sentCount, 'emailed' => $alsoEmail]);
        flash('success', "Sent to $sentCount volunteer(s)" . ($alsoEmail ? ' (in-app + individual Gmail)!' : ' (in-app portal bell only).'));
        redirect('/admin/notifications.php');
    } elseif ($action === 'delete_notification') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        q('DELETE FROM notification WHERE notification_id=?', [$nid]);
        flash('success', 'Notification deleted.');
        redirect('/admin/notifications.php');
    }
}

$cfg = site_settings();
$smtpReady = !empty($cfg['smtp_email']) && !empty($cfg['smtp_app_password']);
$activities = q("SELECT activity_id,title FROM extension_activity ORDER BY activity_id DESC")->fetchAll();
$volList = q("SELECT user_id, first_name, last_name, email, volunteer_code FROM volunteer WHERE registration_status='accepted' AND active_status='active' ORDER BY first_name, last_name")->fetchAll();
$myNotes = q('SELECT * FROM notification WHERE user_id=? ORDER BY created_at DESC LIMIT 15', [$uid])->fetchAll();
$outbox = q('SELECT n.*,v.first_name,v.last_name,v.email AS vol_email,u.email AS u_email
             FROM notification n
             JOIN user_account u ON u.user_id=n.user_id
             LEFT JOIN volunteer v ON v.user_id=u.user_id
             WHERE u.role_id=3
             ORDER BY n.created_at DESC LIMIT 20')->fetchAll();

page_header('Notifications & Gmail Integration', 'admin');
?>
<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1.15rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-envelope-open-text"></i> Real-Time Volunteer Alerts &amp; Gmail Delivery</div>
    <h1 style="margin:.15rem 0 0">Notifications &amp; Gmail Center</h1>
    <p class="hint" style="margin:.15rem 0 0">Only important, individual alerts (selected/assigned role, activity completed, certificate ready, skill verified, or direct messages) are emailed to each volunteer's personal Gmail.</p>
  </div>
  <span class="chip <?= $smtpReady ? 'chip-accepted' : 'chip-pending' ?>">
    ● Gmail SMTP: <?= $smtpReady ? 'Connected (' . e($cfg['smtp_email']) . ')' : 'Setup Required Below' ?>
  </span>
</div>

<div class="grid g2">
  <!-- Left Card: Gmail SMTP Configuration & Test -->
  <div class="card">
    <h2><i class="fab fa-google" style="color:var(--maroon-800)"></i> 1. Gmail SMTP Configuration (Automatic Email Delivery)</h2>
    <p class="hint">To send automatic emails from your Gmail account, enter your Gmail address and a <strong>16-character Google App Password</strong> (created in your Google Account &rarr; <em>Security &rarr; 2-Step Verification &rarr; App passwords</em>).</p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_smtp">
      <label for="smtp_email">Sender Gmail Address *</label>
      <input type="email" id="smtp_email" name="smtp_email" value="<?= e($cfg['smtp_email'] ?? '') ?>" placeholder="your.extension.office@gmail.com" required>

      <label for="smtp_app_password">Google 16-Character App Password *</label>
      <input type="password" id="smtp_app_password" name="smtp_app_password" value="" placeholder="<?= !empty($cfg['smtp_app_password']) ? '•••••••••••••••• (Saved — leave blank to keep)' : 'xxxx xxxx xxxx xxxx' ?>">
      <div class="hint">Spaces are stripped automatically. Use a Google App Password, not your regular login password.</div>

      <label for="smtp_from_name">Sender Display Name</label>
      <input type="text" id="smtp_from_name" name="smtp_from_name" value="<?= e($cfg['smtp_from_name'] ?? 'GRACE PORTAL — UCN Extension Office') ?>">

      <label for="site_url">Portal Public URL (for Gmail Button Links)</label>
      <input type="url" id="site_url" name="site_url" value="<?= e($cfg['site_url'] ?? 'http://ucngraceportal.rf.gd') ?>" placeholder="http://ucngraceportal.rf.gd">
      <div class="hint">Used for the "Open GRACE PORTAL" button inside Gmail notifications so links work from any phone or computer.</div>

      <p style="margin-top:1rem">
        <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Save Gmail SMTP Settings</button>
      </p>
    </form>

    <?php if ($smtpReady): ?>
      <hr style="border:0;border-top:1px solid var(--line);margin:1.25rem 0">
      <form method="post" style="display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_email">
        <div style="flex:1;min-width:200px">
          <label for="test_to" style="margin-top:0">Send a Test Email to Verify Delivery</label>
          <input type="email" id="test_to" name="test_to" placeholder="princejheckjuan023@gmail.com" value="princejheckjuan023@gmail.com" required>
        </div>
        <button class="btn btn-gold" type="submit"><i class="fas fa-paper-plane"></i> Send Test Gmail</button>
      </form>
    <?php endif; ?>
  </div>

  <!-- Right Card: Send Individual or Activity-Specific Notification -->
  <div class="card">
    <h2><i class="fas fa-bullhorn" style="color:var(--maroon-800)"></i> 2. Send Individual or Activity Notification</h2>
    <p class="hint">Send an important update directly to a specific volunteer or only to participants of a specific activity—avoiding unnecessary emails to unrelated volunteers.</p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="broadcast">
      <label for="target">Recipient *</label>
      <select id="target" name="target" required>
        <option value="">-- Choose Recipient --</option>
        <optgroup label="Specific Individual Volunteer">
          <?php foreach ($volList as $vl): ?>
            <option value="vol:<?= (int)$vl['user_id'] ?>"><?= e(trim($vl['first_name'] . ' ' . $vl['last_name']) . ' (' . $vl['email'] . ')') ?></option>
          <?php endforeach; ?>
        </optgroup>
        <optgroup label="Participants of a Specific Activity Only">
          <?php foreach ($activities as $a): ?>
            <option value="act:<?= (int)$a['activity_id'] ?>">Participants of: <?= e($a['title']) ?></option>
          <?php endforeach; ?>
        </optgroup>
        <optgroup label="General Portal Notice">
          <option value="all">All Active Volunteers</option>
        </optgroup>
      </select>

      <label for="subject">Notification Subject / Title *</label>
      <input type="text" id="subject" name="subject" maxlength="200" placeholder="e.g. Important Schedule Reminder" required>

      <label for="body">Message Body *</label>
      <textarea id="body" name="body" rows="4" placeholder="Write the update or instructions here..." required></textarea>

      <label style="display:flex;align-items:center;gap:.45rem;margin-top:.75rem;text-transform:none;font-weight:600;cursor:pointer">
        <input type="checkbox" name="send_gmail" value="1" checked style="width:auto;accent-color:var(--maroon-800)">
        Also send directly to recipient's Gmail (important alert)
      </label>

      <p style="margin-top:1rem">
        <button class="btn" type="submit"><i class="fas fa-paper-plane"></i> Send Notification</button>
      </p>
    </form>
  </div>
</div>

<!-- Outgoing Volunteer Notifications & Gmail Delivery Log -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
    <h2 style="margin:0"><i class="fas fa-inbox" style="color:var(--gold-500)"></i> Outgoing Volunteer Notifications &amp; Gmail Delivery Log</h2>
    <span class="hint">Only important individual alerts are automatically emailed; use the row button to manually email any specific entry.</span>
  </div>
  <table>
    <thead><tr><th>Date</th><th>Volunteer &amp; Gmail</th><th>Type</th><th>Title &amp; Message</th><th>Read in Portal</th><th>Gmail Delivery</th></tr></thead>
    <tbody>
    <?php foreach ($outbox as $n): ?>
      <tr>
        <td><?= e($n['created_at']) ?></td>
        <td>
          <strong><?= e(trim(($n['first_name'] ?? '') . ' ' . ($n['last_name'] ?? '')) ?: 'Volunteer') ?></strong>
          <div class="hint"><?= e($n['vol_email'] ?: $n['u_email']) ?></div>
        </td>
        <td><span class="chip"><?= e($n['type']) ?></span></td>
        <td><strong><?= e($n['title']) ?></strong><div class="hint"><?= e($n['body']) ?></div></td>
        <td><?= $n['is_read'] ? '<span class="chip chip-accepted">Read</span>' : '<span class="chip chip-pending">Unread</span>' ?></td>
        <td>
          <?php if ($n['emailed_at']): ?>
            <span class="chip chip-accepted"><i class="fas fa-check"></i> Sent to Gmail (<?= e($n['emailed_at']) ?>)</span>
          <?php else: ?>
            <form method="post" style="margin:0;display:inline">
              <?= csrf_field() ?><input type="hidden" name="action" value="resend_one"><input type="hidden" name="notification_id" value="<?= (int)$n['notification_id'] ?>">
              <button class="btn btn-gold btn-sm" type="submit"><i class="fas fa-paper-plane"></i> Send to Gmail Now</button>
            </form>
          <?php endif; ?>
          <form method="post" data-confirm="Delete this notification?" style="margin:0;display:inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_notification"><input type="hidden" name="notification_id" value="<?= (int)$n['notification_id'] ?>">
            <button class="btn btn-outline btn-sm" type="submit" title="Delete"><i class="fas fa-trash"></i></button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$outbox): ?>
      <tr><td colspan="6" class="hint">No volunteer notifications sent yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- Admin Inbox (When Volunteers Apply or Join Activities) -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.65rem">
    <h2 style="margin:0"><i class="fas fa-bell" style="color:var(--maroon-800)"></i> Extension Office Admin Inbox</h2>
    <?php if ($myNotes): ?><a class="btn btn-outline btn-sm" href="?read_all=1">Mark all read</a><?php endif; ?>
  </div>
  <table>
    <thead><tr><th>Date</th><th>Notification</th><th>Details</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($myNotes as $n): ?>
      <tr>
        <td><?= e($n['created_at']) ?></td>
        <td><strong><?= e($n['title']) ?></strong></td>
        <td><?= e($n['body']) ?></td>
        <td><?= $n['is_read'] ? '<span class="chip">Read</span>' : '<span class="chip chip-pending">New</span>' ?></td>
        <td><?php if ($n['link']): ?><a class="btn btn-outline btn-sm" href="<?= e($n['link']) ?>">Open &rarr;</a><?php endif; ?></td>
      </tr>
    <?php endforeach; if (!$myNotes): ?>
      <tr><td colspan="5" class="hint">No admin notifications yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
