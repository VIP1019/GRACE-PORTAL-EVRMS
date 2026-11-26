<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/mailer_lib.php';
csrf_check();
$u = require_volunteer();
$uid = (int)$u['user_id'];

$v = q('SELECT * FROM volunteer WHERE user_id=?', [$uid])->fetch();
if (!$v) exit('No volunteer record is linked to this account.');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'mark_all_read') {
        q('UPDATE notification SET is_read=1 WHERE user_id=?', [$uid]);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'mark_read') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        q('UPDATE notification SET is_read=1 WHERE notification_id=? AND user_id=?', [$nid, $uid]);
    } elseif ($action === 'delete_notification') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        q('DELETE FROM notification WHERE notification_id=? AND user_id=?', [$nid, $uid]);
        flash('success', 'Notification removed.');
    } elseif ($action === 'resend_gmail') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        $n = q('SELECT * FROM notification WHERE notification_id=? AND user_id=?', [$nid, $uid])->fetch();
        if ($n) {
            [$ok, $err] = send_gmail_notification($v['email'], $n['title'], (string)($n['body'] ?: $n['title']), $n['link']);
            if ($ok) {
                q('UPDATE notification SET emailed_at=NOW(), is_read=1 WHERE notification_id=?', [$nid]);
                flash('success', 'Notification sent to your Gmail (' . $v['email'] . ')!');
            } else {
                flash('error', 'Could not email: ' . $err);
            }
        }
    }
    redirect('/volunteer/notifications.php');
}

$filter = $_GET['filter'] ?? 'all';
$where = 'user_id=?';
if ($filter === 'unread') $where .= ' AND is_read=0';
elseif ($filter === 'certificate') $where .= ' AND type IN ("certificate","progress")';
elseif ($filter === 'activity') $where .= ' AND type IN ("activity","assignment","announcement")';

$notes = q("SELECT * FROM notification WHERE $where ORDER BY created_at DESC LIMIT 60", [$uid])->fetchAll();
$announcements = q("SELECT a.*,x.title AS act_title FROM announcement a LEFT JOIN extension_activity x ON x.activity_id=a.activity_id ORDER BY a.created_at DESC LIMIT 10")->fetchAll();

$totalCount = (int)q('SELECT COUNT(*) FROM notification WHERE user_id=?', [$uid])->fetchColumn();
$unreadCount = (int)q('SELECT COUNT(*) FROM notification WHERE user_id=? AND is_read=0', [$uid])->fetchColumn();
$emailedCount = (int)q('SELECT COUNT(*) FROM notification WHERE user_id=? AND emailed_at IS NOT NULL', [$uid])->fetchColumn();

function notif_icon(string $type): array {
    return match ($type) {
        'certificate', 'progress' => ['fa-award', '#FEF3C7', '#92400E'],
        'assignment'              => ['fa-user-check', '#D1FAE5', '#065F46'],
        'activity'                => ['fa-calendar-plus', '#FDF2F4', '#5D0B1B'],
        'announcement'            => ['fa-bullhorn', '#EEF2FF', '#3730A3'],
        default                   => ['fa-bell', '#F3F4F6', '#374151'],
    };
}

page_header('Announcements & Notifications', 'volunteer');
?>
<style>
  .notif-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 1.05rem 1.25rem;
    margin-bottom: .75rem;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    transition: transform .15s, box-shadow .15s;
  }
  .notif-card.unread {
    border-left: 4px solid var(--maroon-800);
    background: #FFFCFD;
    box-shadow: 0 3px 12px rgba(93, 11, 27, 0.05);
  }
  .notif-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
  }
  .ann-card {
    border: 1px solid var(--line);
    border-left: 4px solid var(--gold-500);
    border-radius: 11px;
    padding: 1rem 1.15rem;
    margin-bottom: .75rem;
    background: #FAFBFD;
  }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1.15rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-bullhorn"></i> Official Extension Office Communications</div>
    <h1 style="margin:.15rem 0 0">Announcements &amp; Notifications</h1>
    <p class="hint" style="margin:.15rem 0 0">All your activity updates, role assignments, certificates, and official broadcasts—synced with your Gmail (<strong><?= e($v['email']) ?></strong>).</p>
  </div>
  <?php if ($unreadCount > 0): ?>
    <form method="post" style="margin:0">
      <?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read">
      <button class="btn btn-sm" type="submit"><i class="fas fa-check-double"></i> Mark All <?= $unreadCount ?> Unread as Read</button>
    </form>
  <?php endif; ?>
</div>

<!-- 3 Summary KPI Cards -->
<div class="grid g3" style="margin-bottom:1.25rem">
  <div class="kpi-card maroon-fill">
    <div class="kpi-top"><span>Unread Alerts</span><i class="fas fa-bell"></i></div>
    <div class="kpi-num"><?= $unreadCount ?> <small>New</small></div>
    <div class="kpi-foot"><span>Total notifications: <?= $totalCount ?></span></div>
  </div>
  <div class="kpi-card" style="border-top-color:#059669">
    <div class="kpi-top"><span>Delivered to Gmail</span><i class="fas fa-envelope-circle-check" style="color:#059669"></i></div>
    <div class="kpi-num"><?= $emailedCount ?> <small style="color:#059669">Emails</small></div>
    <div class="kpi-foot"><span>Inbox: <?= e($v['email']) ?></span></div>
  </div>
  <div class="kpi-card" style="border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>Office Broadcasts</span><i class="fas fa-bullhorn" style="color:var(--gold-500)"></i></div>
    <div class="kpi-num"><?= count($announcements) ?> <small>Posted</small></div>
    <div class="kpi-foot"><span>Extension Office Bulletin</span></div>
  </div>
</div>

<!-- Filter Tabs -->
<div style="display:flex;gap:.45rem;flex-wrap:wrap;margin-bottom:1rem">
  <a class="btn btn-sm <?= $filter === 'all' ? '' : 'btn-outline' ?>" href="?filter=all">All Notifications (<?= $totalCount ?>)</a>
  <a class="btn btn-sm <?= $filter === 'unread' ? '' : 'btn-outline' ?>" href="?filter=unread">Unread (<?= $unreadCount ?>)</a>
  <a class="btn btn-sm <?= $filter === 'activity' ? '' : 'btn-outline' ?>" href="?filter=activity">Activities &amp; Roles</a>
  <a class="btn btn-sm <?= $filter === 'certificate' ? '' : 'btn-outline' ?>" href="?filter=certificate">Completion &amp; Certificates</a>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr;gap:1.25rem;align-items:start">
  <!-- Left Column: Personal Notifications Feed -->
  <div>
    <?php foreach ($notes as $n):
        [$ic, $bg, $fg] = notif_icon((string)$n['type']);
    ?>
      <div class="notif-card <?= !$n['is_read'] ? 'unread' : '' ?>">
        <div style="display:flex;gap:.9rem;align-items:flex-start;flex:1">
          <div class="notif-icon" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="fas <?= $ic ?>"></i></div>
          <div style="flex:1">
            <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
              <strong style="font-size:.96rem;color:#111827"><?= e($n['title']) ?></strong>
              <?php if (!$n['is_read']): ?><span class="chip chip-pending" style="font-size:.62rem">New</span><?php endif; ?>
              <?php if (!empty($n['emailed_at'])): ?>
                <span class="chip chip-accepted" style="font-size:.62rem" title="Delivered to <?= e($v['email']) ?> at <?= e($n['emailed_at']) ?>">
                  <i class="fas fa-envelope-circle-check"></i> Sent to Gmail
                </span>
              <?php endif; ?>
            </div>
            <p class="hint" style="margin:.25rem 0 .45rem;color:#374151;font-size:.86rem"><?= nl2br(e($n['body'])) ?></p>
            <div style="font-size:.73rem;color:var(--muted)"><i class="far fa-clock"></i> <?= e($n['created_at']) ?></div>
          </div>
        </div>

        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:.35rem">
          <?php if (!empty($n['link'])): ?>
            <a class="btn btn-outline btn-sm" href="<?= e($n['link']) ?>">View &rarr;</a>
          <?php endif; ?>
          <form method="post" style="margin:0;display:flex;gap:.3rem">
            <?= csrf_field() ?>
            <input type="hidden" name="notification_id" value="<?= (int)$n['notification_id'] ?>">
            <?php if (empty($n['emailed_at'])): ?>
              <button class="btn btn-gold btn-sm" name="action" value="resend_gmail" title="Send a copy to your Gmail inbox"><i class="fas fa-paper-plane"></i> Email to My Gmail</button>
            <?php endif; ?>
            <?php if (!$n['is_read']): ?>
              <button class="btn btn-outline btn-sm" name="action" value="mark_read" title="Mark read"><i class="fas fa-check"></i></button>
            <?php endif; ?>
            <button class="btn btn-outline btn-sm" name="action" value="delete_notification" title="Delete notification"><i class="fas fa-trash"></i></button>
          </form>
        </div>
      </div>
    <?php endforeach; if (!$notes): ?>
      <div class="card"><p class="hint" style="margin:0">No notifications in this view.</p></div>
    <?php endif; ?>
  </div>

  <!-- Right Column: Official Extension Office Announcements Bulletin -->
  <div class="card">
    <h2 style="margin-top:0"><i class="fas fa-bullhorn" style="color:var(--gold-500)"></i> Official Office Bulletin</h2>
    <p class="hint">Broadcast announcements posted by the Extension Coordinator and Extension Office Personnel.</p>
    <?php foreach ($announcements as $a): ?>
      <div class="ann-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;flex-wrap:wrap;margin-bottom:.25rem">
          <span class="chip" style="background:var(--gold-100);color:var(--gold-800);font-size:.64rem">
            <?= $a['act_title'] ? e($a['act_title']) : 'All Volunteers' ?>
          </span>
          <span class="hint" style="font-size:.7rem"><?= e($a['created_at']) ?></span>
        </div>
        <strong style="display:block;font-size:.94rem;color:#111827;margin-bottom:.25rem"><?= e($a['title']) ?></strong>
        <div class="hint" style="color:#374151"><?= nl2br(e($a['body'])) ?></div>
      </div>
    <?php endforeach; if (!$announcements): ?>
      <p class="hint">No general bulletin announcements posted yet.</p>
    <?php endif; ?>
  </div>
</div>
<?php page_footer();
