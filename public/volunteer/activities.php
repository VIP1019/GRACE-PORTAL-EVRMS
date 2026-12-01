<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
require __DIR__ . '/../../includes/calendar_widget.php';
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

$q = trim((string)($_GET['q'] ?? ''));
$tab = trim((string)($_GET['tab'] ?? 'all'));
if (!in_array($tab, ['all', 'ongoing', 'completed', 'joined'], true)) $tab = 'all';
$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));
$view = ($_GET['view'] ?? 'cards') === 'calendar' ? 'calendar' : 'cards';

$myMap = q('SELECT activity_id,status,assigned_role FROM volunteer_assignment WHERE volunteer_id=?', [$vid])->fetchAll(PDO::FETCH_UNIQUE);

// Tab counts
$counts = [
    'all' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing','completed','postponed')")->fetchColumn(),
    'ongoing' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing')")->fetchColumn(),
    'completed' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status='completed'")->fetchColumn(),
    'joined' => (int)q("SELECT COUNT(*) FROM volunteer_assignment WHERE volunteer_id=? AND status IN ('pending','accepted','assigned','completed')", [$vid])->fetchColumn(),
];

$where = ["x.status IN ('open','ongoing','completed','postponed')"];
$p = [];
if ($q !== '') {
    $where[] = '(x.title LIKE ? OR x.venue LIKE ? OR x.team_lead_name LIKE ?)';
    $l = '%' . $q . '%';
    array_push($p, $l, $l, $l);
}
if ($tab === 'ongoing') {
    $where[] = "x.status IN ('open','ongoing')";
} elseif ($tab === 'completed') {
    $where[] = "x.status='completed'";
} elseif ($tab === 'joined') {
    $where[] = "EXISTS (SELECT 1 FROM volunteer_assignment m WHERE m.activity_id=x.activity_id AND m.volunteer_id=? AND m.status IN ('pending','accepted','assigned','completed'))";
    $p[] = $vid;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session sf WHERE sf.activity_id=x.activity_id AND sf.session_date >= ?)';
    $p[] = $dateFrom;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'EXISTS (SELECT 1 FROM activity_session st WHERE st.activity_id=x.activity_id AND st.session_date <= ?)';
    $p[] = $dateTo;
}

$acts = q("SELECT x.*,
    (SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
    (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) st,
    (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) et,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled,
    (SELECT GROUP_CONCAT(sk.skill_name SEPARATOR ', ') FROM activity_requirement r JOIN skill sk ON sk.skill_id=r.skill_id WHERE r.activity_id=x.activity_id) req
    FROM extension_activity x WHERE " . implode(' AND ', $where) . "
    ORDER BY d DESC, x.activity_id DESC", $p)->fetchAll();

// Calendar events for volunteer (shows filtered activities or joined activities clearly)
$calEvents = [];
if ($acts) {
    $actIds = array_map(fn($a) => (int)$a['activity_id'], $acts);
    $in = implode(',', array_fill(0, count($actIds), '?'));
    $actMap = [];
    foreach ($acts as $a) $actMap[(int)$a['activity_id']] = $a;
    $sessions = q("SELECT activity_id, session_date, start_time, end_time FROM activity_session WHERE activity_id IN ($in) ORDER BY session_date ASC, start_time ASC", $actIds)->fetchAll();
    foreach ($sessions as $s) {
        $aid = (int)$s['activity_id'];
        $a = $actMap[$aid] ?? null;
        if (!$a) continue;
        $my = $myMap[$aid] ?? null;
        $ms = ($my && $my['status'] !== 'cancelled') ? $my['status'] : null;
        $timeRange = $s['start_time'] ? fmt_time($s['start_time']) . ($s['end_time'] ? ' – ' . fmt_time($s['end_time']) : '') : 'Time TBA';
        $calEvents[] = [
            'date' => $s['session_date'],
            'date_nice' => fmt_date($s['session_date']),
            'time' => $timeRange,
            'short_time' => $s['start_time'] ? date('g:iA', strtotime($s['start_time'])) : '',
            'title' => $a['title'],
            'venue' => $a['venue'] ?: 'Venue TBA',
            'status' => $ms ?: $a['status'],
            'status_label' => $ms ? ('Joined: ' . status_label($ms)) : status_label($a['status']),
            'meta' => $ms ? ('Role: ' . ($my['assigned_role'] ?: 'Volunteer')) : ((int)$a['filled'] . '/' . (int)$a['volunteers_needed'] . ' slots'),
            'url' => '/activity.php?id=' . $aid,
            'action_label' => 'View Details',
            'cert_url' => ($ms === 'completed' && !empty($a['cert_file_id'])) ? '/certificate.php?activity_id=' . $aid : null,
        ];
    }
}

$mkUrl = function (array $overrides) use ($q, $tab, $dateFrom, $dateTo, $view): string {
    $params = array_filter([
        'tab' => $overrides['tab'] ?? $tab,
        'view' => $overrides['view'] ?? $view,
        'q' => $overrides['q'] ?? $q,
        'from' => $overrides['from'] ?? $dateFrom,
        'to' => $overrides['to'] ?? $dateTo,
    ], fn($v) => $v !== '' && $v !== 'all' && $v !== 'cards');
    return '/volunteer/activities.php' . ($params ? '?' . http_build_query($params) : '');
};

page_header('Available Activities', 'volunteer');
?>
<style>
  .act-tab-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: .9rem;
  }
  .act-pills { display: flex; gap: .4rem; flex-wrap: wrap; }
  .act-pill {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .46rem .9rem;
    border-radius: 999px;
    font-size: .8rem;
    font-weight: 700;
    background: #fff;
    color: #344054;
    border: 1px solid var(--line);
    transition: all .14s;
  }
  .act-pill:hover { border-color: var(--maroon-800); color: var(--maroon-800); }
  .act-pill.active { background: var(--maroon-800); color: #fff; border-color: var(--maroon-800); }
  .act-pill .cnt { font-size: .7rem; padding: .05rem .42rem; border-radius: 99px; background: rgba(0,0,0,0.07); }
  .act-pill.active .cnt { background: rgba(255,255,255,0.22); color: #fff; }
  .view-switch { display: inline-flex; background: #EAEDF4; padding: 3px; border-radius: 9px; gap: 2px; }
  .view-switch a { padding: .4rem .8rem; border-radius: 7px; font-size: .78rem; font-weight: 700; color: #475467; }
  .view-switch a.active { background: #fff; color: var(--maroon-800); box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1.1rem">
  <div>
    <h1 style="margin:0 0 .2rem">Extension Activities</h1>
    <p class="hint" style="margin:0">Browse ongoing and completed activities, filter by date, or check your schedule on the calendar.</p>
  </div>
</div>

<!-- Quick Filter Tabs + View Toggle -->
<div class="act-tab-bar">
  <div class="act-pills">
    <a class="act-pill <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'all'])) ?>">All <span class="cnt"><?= $counts['all'] ?></span></a>
    <a class="act-pill <?= $tab === 'ongoing' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'ongoing'])) ?>"><i class="fas fa-bolt"></i> Ongoing &amp; Open <span class="cnt"><?= $counts['ongoing'] ?></span></a>
    <a class="act-pill <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'completed'])) ?>"><i class="fas fa-circle-check"></i> Completed <span class="cnt"><?= $counts['completed'] ?></span></a>
    <a class="act-pill <?= $tab === 'joined' ? 'active' : '' ?>" href="<?= e($mkUrl(['tab' => 'joined'])) ?>"><i class="fas fa-user-check"></i> My Joined <span class="cnt"><?= $counts['joined'] ?></span></a>
  </div>
  <div class="view-switch">
    <a class="<?= $view === 'cards' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'cards'])) ?>"><i class="fas fa-grip"></i> Cards</a>
    <a class="<?= $view === 'calendar' ? 'active' : '' ?>" href="<?= e($mkUrl(['view' => 'calendar'])) ?>"><i class="far fa-calendar-days"></i> Calendar</a>
  </div>
</div>

<!-- Search & Date Filter Bar -->
<form method="get" class="card" style="display:flex;gap:.6rem;align-items:end;flex-wrap:wrap;padding:.95rem 1.15rem;margin-bottom:1.25rem">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div style="flex:1;min-width:200px">
    <label for="vact_q" style="margin-top:0">Search</label>
    <input type="search" id="vact_q" name="q" value="<?= e($q) ?>" placeholder="Search by title, venue, or team lead...">
  </div>
  <div>
    <label for="vact_from" style="margin-top:0">From Date</label>
    <input type="date" id="vact_from" name="from" value="<?= e($dateFrom) ?>">
  </div>
  <div>
    <label for="vact_to" style="margin-top:0">To Date</label>
    <input type="date" id="vact_to" name="to" value="<?= e($dateTo) ?>">
  </div>
  <button class="btn btn-sm" type="submit"><i class="fas fa-filter"></i> Filter</button>
  <?php if ($q !== '' || $tab !== 'all' || $dateFrom !== '' || $dateTo !== ''): ?>
    <a class="btn btn-outline btn-sm" href="/volunteer/activities.php<?= $view === 'calendar' ? '?view=calendar' : '' ?>">Reset</a>
  <?php endif; ?>
</form>

<?php if ($view === 'calendar'): ?>
  <?php render_activity_calendar('volActCalendar', $calEvents, [
      'title' => $tab === 'joined' ? 'My Joined Activities Calendar' : 'Extension Activities Calendar',
      'subtitle' => 'Click any highlighted date to see the schedule, time, and your status.',
      'empty' => 'No matching activities scheduled for this month.',
  ]); ?>
<?php else: ?>
<div class="grid g3">
<?php foreach ($acts as $a):
    $aid = (int)$a['activity_id'];
    $my = $myMap[$aid] ?? null;
    $ms = $my['status'] ?? null;
    [$badgeLabel, $badgeStyle] = activity_badge($a['status']);
    $pct = $a['volunteers_needed'] ? min(100, round($a['filled'] * 100 / $a['volunteers_needed'])) : 0;
    $skillsList = $a['req'] ? explode(', ', $a['req']) : [];
    $timeStr = !empty($a['st']) ? fmt_time($a['st']) . (!empty($a['et']) ? ' – ' . fmt_time($a['et']) : '') : 'Time TBA';
?>
  <div class="mission-card">
    <a href="/activity.php?id=<?= $aid ?>" class="mission-img" style="background-image:url('<?= e(activity_cover_url($a)) ?>');display:flex;justify-content:space-between;align-items:flex-start">
      <span class="chip" style="<?= e($badgeStyle) ?>;text-transform:uppercase"><?= e($badgeLabel) ?></span>
      <?php if ($ms && $ms !== 'cancelled'): ?>
        <?= status_chip($ms) ?>
      <?php endif; ?>
    </a>
    <div class="mission-body">
      <div class="mission-meta" style="display:flex;flex-wrap:wrap;gap:.3rem .7rem">
        <span><i class="far fa-calendar"></i> <?= e(fmt_date($a['d'])) ?></span>
        <span><i class="far fa-clock"></i> <?= e($timeStr) ?></span>
        <span><i class="fas fa-location-dot" style="color:var(--maroon-800)"></i> <?= e($a['venue'] ?: 'Venue TBA') ?></span>
      </div>
      <a href="/activity.php?id=<?= $aid ?>" style="color:inherit"><div class="mission-title" style="font-size:1.18rem"><?= e($a['title']) ?></div></a>
      <p class="hint" style="margin-bottom:.7rem"><?= e(mb_strimwidth(trim((string)$a['description']), 0, 125, '...')) ?></p>

      <div style="font-size:.76rem;color:#344054;margin-bottom:.6rem">
        <i class="fas fa-user-tie" style="color:var(--muted)"></i> <strong>Lead:</strong> <?= e($a['team_lead_name']) ?>
      </div>

      <?php if ($skillsList): ?>
        <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-bottom:.7rem">
          <?php foreach (array_slice($skillsList, 0, 3) as $skName): ?>
            <span class="chip" style="font-size:.65rem;background:#F4F6FB;color:#344054"><?= e($skName) ?></span>
          <?php endforeach; if (count($skillsList) > 3): ?>
            <span class="chip" style="font-size:.65rem">+<?= count($skillsList) - 3 ?></span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div style="margin-top:auto">
        <div style="display:flex;justify-content:space-between;font-size:.73rem;font-weight:700;color:var(--muted)">
          <span>Volunteers</span>
          <span><?= (int)$a['filled'] ?> / <?= (int)$a['volunteers_needed'] ?> Filled</span>
        </div>
        <div style="height:6px;border-radius:99px;background:#E4E7EF;overflow:hidden;margin:.3rem 0 .2rem">
          <div style="height:100%;width:<?= $pct ?>%;background:var(--maroon-800);border-radius:99px"></div>
        </div>
      </div>
    </div>

    <div style="padding:.75rem 1.15rem;border-top:1px solid var(--line);background:#FAFBFD;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-outline btn-sm" href="/activity.php?id=<?= $aid ?>"><i class="fas fa-eye"></i> Details</a>
      <?php if ($ms === 'completed' && !empty($a['cert_file_id'])): ?>
        <a class="btn btn-gold btn-sm" href="/certificate.php?activity_id=<?= $aid ?>" target="_blank"><i class="fas fa-download"></i> Certificate</a>
      <?php elseif ($ms && $ms !== 'cancelled'): ?>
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
  <div class="card" style="grid-column:1/-1;text-align:center;padding:2rem">
    <p class="hint" style="margin:0">No activities match your selected filter.</p>
  </div>
<?php endif; ?>
</div>
<?php endif; ?>
<script src="/assets/js/app.js"></script>
<?php page_footer();
