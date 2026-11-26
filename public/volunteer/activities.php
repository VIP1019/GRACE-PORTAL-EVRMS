<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
csrf_check();
$u = require_volunteer();
$uid = (int)$u['user_id'];
$v = q('SELECT * FROM volunteer WHERE user_id=?', [$uid])->fetch();
if (!$v) exit('No volunteer record is linked to this account.');
$vid = (int)$v['volunteer_id'];
$canJoin = $v['registration_status'] === 'accepted' && $v['active_status'] === 'active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aid = (int)($_POST['activity_id'] ?? 0);
    $act = q('SELECT * FROM extension_activity WHERE activity_id=?', [$aid])->fetch();
    $mine = q('SELECT * FROM volunteer_assignment WHERE volunteer_id=? AND activity_id=?', [$vid, $aid])->fetch();
    $action = (string)($_POST['action'] ?? '');
    if (!$act) { flash('error', 'Activity not found.'); }
    elseif ($action === 'apply') {
        if (!$canJoin) flash('error', 'Your volunteer account must be active to join activities.');
        elseif ($act['status'] !== 'open' || !$act['allow_applications']) flash('error', 'This activity is not open for applications.');
        elseif ($mine && !in_array($mine['status'], ['cancelled', 'declined'], true)) flash('error', 'You already joined or applied to this activity.');
        elseif ($mine && $mine['status'] === 'declined') flash('error', 'Your earlier application was not selected. Contact the Extension Office.');
        else {
            if ($mine) q("UPDATE volunteer_assignment SET status='pending',source='applied' WHERE assignment_id=?", [$mine['assignment_id']]);
            else q("INSERT INTO volunteer_assignment (volunteer_id,activity_id,assigned_role,source,status) VALUES (?,?,'Volunteer','applied','pending')", [$vid, $aid]);
            foreach (q('SELECT user_id FROM user_account WHERE role_id IN (1,2) AND account_status="active"')->fetchAll(PDO::FETCH_COLUMN) as $au)
                notify((int)$au, 'application', 'New applicant: ' . $act['title'], full_name($v) . ' applied to join.', '/admin/activity.php?id=' . $aid);
            audit($uid, 'apply_activity', 'extension_activity', $aid);
            flash('success', 'Application submitted! The Extension Office will review it and notify you.');
        }
    } elseif ($action === 'withdraw') {
        if ($mine && in_array($mine['status'], ['pending', 'accepted', 'assigned'], true)) {
            q("UPDATE volunteer_assignment SET status='cancelled' WHERE assignment_id=?", [$mine['assignment_id']]);
            audit($uid, 'withdraw_activity', 'extension_activity', $aid);
            flash('success', 'You withdrew from this activity.');
        }
    }
    redirect('/volunteer/activities.php');
}

$acts = q("SELECT x.*,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
    (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date LIMIT 1) st,
    (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date LIMIT 1) et,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled,
    (SELECT GROUP_CONCAT(sk.skill_name SEPARATOR ', ') FROM activity_requirement r JOIN skill sk ON sk.skill_id=r.skill_id WHERE r.activity_id=x.activity_id) req
    FROM extension_activity x WHERE x.status IN ('open','ongoing','completed','postponed','cancelled') AND (x.status IN ('open','ongoing','postponed') OR EXISTS (SELECT 1 FROM volunteer_assignment m WHERE m.activity_id=x.activity_id AND m.volunteer_id=$vid))
    ORDER BY d ASC, x.activity_id DESC", [])->fetchAll();
$myMap = q('SELECT activity_id,status,assigned_role FROM volunteer_assignment WHERE volunteer_id=?', [$vid])->fetchAll(PDO::FETCH_UNIQUE);

page_header('Available Extension Activities', 'volunteer');
?>
<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-compass"></i> Extension Opportunities</div>
    <h1 style="margin:.15rem 0 .25rem">Available Extension Activities</h1>
    <p class="hint" style="margin:0">Browse open activities posted by the Extension Office, view full details and participants, and join activities matching your skills.</p>
  </div>
  <span class="chip chip-accepted">● <?= count($acts) ?> Activity(s) Available</span>
</div>

<div class="grid g3">
<?php foreach ($acts as $a):
    $aid = (int)$a['activity_id'];
    $my = $myMap[$aid] ?? null;
    $ms = $my['status'] ?? null;
    $full = (int)$a['filled'] >= (int)$a['volunteers_needed'];
    [$badgeLabel, $badgeStyle] = activity_badge($a['status']);
    $pct = $a['volunteers_needed'] ? min(100, round($a['filled'] * 100 / $a['volunteers_needed'])) : 0;
    $skillsList = $a['req'] ? explode(', ', $a['req']) : [];
?>
  <div class="mission-card">
    <a href="/activity.php?id=<?= $aid ?>" class="mission-img" style="background-image:url('<?= e(activity_cover_url($a)) ?>');display:flex;justify-content:space-between;align-items:flex-start">
      <span class="chip" style="<?= e($badgeStyle) ?>;text-transform:uppercase"><?= e($badgeLabel) ?></span>
      <?php if ($ms && $ms !== 'cancelled'): ?>
        <?= status_chip($ms) ?>
      <?php endif; ?>
    </a>
    <div class="mission-body">
      <div class="mission-meta">
        <i class="fas fa-location-dot" style="color:var(--maroon-800)"></i> <?= e($a['venue'] ?: 'Venue TBA') ?> &bull;
        <i class="far fa-calendar"></i> <?= e(fmt_date($a['d'])) ?>
      </div>
      <a href="/activity.php?id=<?= $aid ?>" style="color:inherit"><div class="mission-title" style="font-size:1.2rem"><?= e($a['title']) ?></div></a>
      <p class="hint" style="margin-bottom:.75rem"><?= e(mb_strimwidth(trim((string)$a['description']), 0, 140, '...')) ?></p>

      <div style="font-size:.76rem;color:#344054;margin-bottom:.65rem;display:flex;flex-direction:column;gap:.25rem">
        <div><i class="fas fa-clock" style="width:16px;color:var(--muted)"></i> <strong>Time:</strong> <?= $a['st'] ? e(fmt_time($a['st']) . ($a['et'] ? ' – ' . fmt_time($a['et']) : '')) : 'TBA' ?></div>
        <div><i class="fas fa-user-tie" style="width:16px;color:var(--muted)"></i> <strong>Team Lead:</strong> <?= e($a['team_lead_name']) ?></div>
      </div>

      <?php if ($skillsList): ?>
        <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-bottom:.75rem">
          <?php foreach (array_slice($skillsList, 0, 4) as $skName): ?>
            <span class="chip" style="font-size:.65rem;background:#F4F6FB;color:#344054"><?= e($skName) ?></span>
          <?php endforeach; if (count($skillsList) > 4): ?>
            <span class="chip" style="font-size:.65rem">+<?= count($skillsList) - 4 ?> more</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div style="margin-top:auto">
        <div style="display:flex;justify-content:space-between;font-size:.73rem;font-weight:700;color:var(--muted)">
          <span>Volunteer Quota</span>
          <span><?= (int)$a['filled'] ?> / <?= (int)$a['volunteers_needed'] ?> Filled</span>
        </div>
        <div style="height:6px;border-radius:99px;background:#E4E7EF;overflow:hidden;margin:.3rem 0 .2rem">
          <div style="height:100%;width:<?= $pct ?>%;background:var(--maroon-800);border-radius:99px"></div>
        </div>
      </div>
    </div>

    <div style="padding:.8rem 1.2rem;border-top:1px solid var(--line);background:#FAFBFD;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-outline btn-sm" href="/activity.php?id=<?= $aid ?>"><i class="fas fa-eye"></i> Full Details &amp; Roster</a>
      <?php if ($ms && $ms !== 'cancelled'): ?>
        <?php if (in_array($ms, ['pending', 'accepted', 'assigned'], true)): ?>
          <form method="post" data-confirm="Withdraw from this activity?" style="margin:0">
            <?= csrf_field() ?><input type="hidden" name="activity_id" value="<?= $aid ?>">
            <button class="btn btn-outline btn-sm" name="action" value="withdraw">Withdraw</button>
          </form>
        <?php endif; ?>
      <?php elseif ($a['status'] === 'open' && $a['allow_applications'] && $canJoin): ?>
        <form method="post" style="margin:0">
          <?= csrf_field() ?><input type="hidden" name="activity_id" value="<?= $aid ?>">
          <button class="btn btn-sm" name="action" value="apply"><i class="fas fa-hand"></i> Join Activity</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; if (!$acts): ?>
  <div class="card" style="grid-column:1/-1"><p class="hint" style="margin:0">No activities are open right now. You will be notified when the Extension Office posts a new one.</p></div>
<?php endif; ?>
</div>
<script src="/assets/js/app.js"></script>
<?php page_footer();
