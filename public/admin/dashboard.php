<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/calendar_widget.php';
$u = require_admin();
$one = fn(string $sql) => (int)q($sql)->fetchColumn();

// Core non-redundant summary counts
$totalVols     = $one('SELECT COUNT(*) FROM volunteer WHERE registration_status<>"draft"');
$studentCount  = $one('SELECT COUNT(*) FROM volunteer WHERE volunteer_type="student" AND registration_status<>"draft"');
$staffCount    = $one('SELECT COUNT(*) FROM volunteer WHERE volunteer_type="non_teaching" AND registration_status<>"draft"');
$ongoingActs   = $one("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing')");
$completedActs = $one("SELECT COUNT(*) FROM extension_activity WHERE status='completed'");
$pendingApps   = $one("SELECT COUNT(*) FROM volunteer_assignment WHERE status='pending'");

// All scheduled sessions managed by Admin for the calendar
$calRows = q("SELECT x.activity_id, x.title, x.venue, x.status, x.volunteers_needed,
                     s.session_date, s.start_time, s.end_time,
                     (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled
              FROM extension_activity x
              JOIN activity_session s ON s.activity_id=x.activity_id
              ORDER BY s.session_date ASC, s.start_time ASC")->fetchAll();

$calEvents = [];
foreach ($calRows as $r) {
    $timeRange = $r['start_time'] ? fmt_time($r['start_time']) . ($r['end_time'] ? ' – ' . fmt_time($r['end_time']) : '') : 'Time TBA';
    $calEvents[] = [
        'date' => $r['session_date'],
        'date_nice' => fmt_date($r['session_date']),
        'time' => $timeRange,
        'short_time' => $r['start_time'] ? date('g:iA', strtotime($r['start_time'])) : '',
        'title' => $r['title'],
        'venue' => $r['venue'] ?: 'Venue TBA',
        'status' => $r['status'],
        'status_label' => status_label($r['status']),
        'meta' => (int)$r['filled'] . '/' . (int)$r['volunteers_needed'] . ' volunteers',
        'url' => '/admin/activity.php?id=' . (int)$r['activity_id'],
        'action_label' => 'Manage',
    ];
}

// Concise ongoing/open activities needing attention
$activeList = q("SELECT x.activity_id, x.title, x.venue, x.status, x.volunteers_needed,
    (SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
    (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) st,
    (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) et,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status='pending') pending_n
    FROM extension_activity x
    WHERE x.status IN ('open','ongoing')
    ORDER BY d ASC, x.activity_id DESC LIMIT 5")->fetchAll();

// Compact 5 latest volunteers
$recentVols = q('SELECT v.volunteer_id, v.first_name, v.middle_name, v.last_name, v.suffix, v.photo_file_id, v.volunteer_type, c.college_code
                 FROM volunteer v
                 JOIN college c ON c.college_id=v.college_id
                 WHERE v.registration_status<>"draft"
                 ORDER BY v.created_at DESC LIMIT 5')->fetchAll();

page_header('Administrative Dashboard', 'admin');
?>
<style>
  .dash-layout {
    display: grid;
    grid-template-columns: 1.55fr 1fr;
    gap: 1.15rem;
    align-items: start;
  }
  .mini-item {
    display: block;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .75rem .9rem;
    margin-bottom: .6rem;
    background: #FAFBFD;
    color: inherit;
    transition: border-color .14s;
  }
  .mini-item:hover { border-color: var(--maroon-800); }
  .mini-vol {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .65rem;
    padding: .55rem 0;
    border-bottom: 1px solid #F1F3F8;
  }
  .mini-vol:last-child { border-bottom: 0; }
  .mini-avatar {
    width: 36px; height: 36px; border-radius: 50%;
    background: var(--maroon-800); color: var(--gold-400);
    font-size: .78rem; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    overflow: hidden; flex-shrink: 0;
  }
  .mini-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .quota-bar { height: 5px; border-radius: 99px; background: #E4E7EF; overflow: hidden; margin: .4rem 0 .25rem; }
  .quota-fill { height: 100%; background: var(--maroon-800); border-radius: 99px; }
  @media (max-width: 960px) { .dash-layout { grid-template-columns: 1fr; } }
</style>

<!-- Clean Header -->
<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:1rem;margin-bottom:1.15rem">
  <div>
    <h1 style="margin:0 0 .15rem">Administrative Dashboard</h1>
    <p class="hint" style="margin:0">Key overview of registered volunteers, pending reviews, and your managed activities schedule.</p>
  </div>
  <a class="btn" href="/admin/create_activity.php"><i class="fas fa-plus-circle"></i> Create Activity</a>
</div>

<!-- 4 Essential Summary KPIs -->
<div class="grid g4" style="margin-bottom:1.25rem">
  <a href="/admin/directory.php" class="kpi-card maroon-fill" style="color:#fff">
    <div class="kpi-top"><span>Total Volunteers</span><i class="fas fa-users"></i></div>
    <div class="kpi-num"><?= $totalVols ?></div>
    <div class="kpi-foot"><span>Students: <?= $studentCount ?></span><span>Staff: <?= $staffCount ?></span></div>
  </a>
  <a href="/admin/activities.php?tab=ongoing" class="kpi-card" style="color:inherit">
    <div class="kpi-top"><span>Ongoing &amp; Open</span><i class="fas fa-bolt" style="color:var(--maroon-800)"></i></div>
    <div class="kpi-num" style="color:var(--maroon-800)"><?= $ongoingActs ?></div>
    <div class="kpi-foot"><span>Active programs</span><span>View &rarr;</span></div>
  </a>
  <a href="/admin/activities.php?tab=completed" class="kpi-card" style="color:inherit;border-top-color:#059669">
    <div class="kpi-top"><span>Completed Activities</span><i class="fas fa-circle-check" style="color:#059669"></i></div>
    <div class="kpi-num" style="color:#059669"><?= $completedActs ?></div>
    <div class="kpi-foot"><span>Finished missions</span><span>View &rarr;</span></div>
  </a>
  <a href="/admin/activities.php?tab=ongoing" class="kpi-card" style="color:inherit;border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>Pending Applicants</span><i class="fas fa-user-clock" style="color:var(--gold-800)"></i></div>
    <div class="kpi-num"><?= $pendingApps ?></div>
    <div class="kpi-foot"><span>Awaiting review</span><span>Review &rarr;</span></div>
  </a>
</div>

<!-- Main 2-Column Executive Layout -->
<div class="dash-layout">
  <!-- Left: Interactive Managed Activities Calendar -->
  <div>
    <?php render_activity_calendar('adminDashCal', $calEvents, [
        'title' => 'Managed Activities Calendar',
        'subtitle' => 'Click a highlighted date to inspect date, time, and jump straight into managing that activity.',
        'empty' => 'No extension activities scheduled in this month.',
    ]); ?>
  </div>

  <!-- Right: Concise Action Summary -->
  <div>
    <div class="card" style="margin-bottom:1rem">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
        <h2 style="margin:0;font-size:1.1rem">Ongoing &amp; Open Activities</h2>
        <a href="/admin/activities.php" style="font-size:.78rem;font-weight:700">All &rarr;</a>
      </div>
      <?php foreach ($activeList as $la):
          $pct = $la['volunteers_needed'] ? min(100, round($la['filled'] * 100 / $la['volunteers_needed'])) : 0;
          $tStr = !empty($la['st']) ? fmt_time($la['st']) . (!empty($la['et']) ? ' – ' . fmt_time($la['et']) : '') : 'Time TBA';
      ?>
        <a href="/admin/activity.php?id=<?= (int)$la['activity_id'] ?>" class="mini-item">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem">
            <strong style="font-size:.9rem;color:#111827"><?= e($la['title']) ?></strong>
            <?= activity_status_chip($la['status']) ?>
          </div>
          <div class="hint" style="font-size:.76rem;margin-top:.2rem">
            <i class="far fa-calendar"></i> <?= e(fmt_date($la['d'])) ?> &bull; <i class="far fa-clock"></i> <?= e($tStr) ?>
          </div>
          <div class="quota-bar"><div class="quota-fill" style="width:<?= $pct ?>%"></div></div>
          <div style="display:flex;justify-content:space-between;font-size:.73rem;color:var(--muted)">
            <span><?= (int)$la['filled'] ?>/<?= (int)$la['volunteers_needed'] ?> volunteers</span>
            <?php if ((int)$la['pending_n'] > 0): ?>
              <strong style="color:var(--maroon-800)"><?= (int)$la['pending_n'] ?> pending</strong>
            <?php else: ?>
              <span><?= e($la['venue'] ?: 'Venue TBA') ?></span>
            <?php endif; ?>
          </div>
        </a>
      <?php endforeach; if (!$activeList): ?>
        <p class="hint" style="margin:0">No ongoing or open activities right now.</p>
      <?php endif; ?>
    </div>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem">
        <h2 style="margin:0;font-size:1.1rem">Newest Volunteers</h2>
        <a href="/admin/directory.php" style="font-size:.78rem;font-weight:700">Directory &rarr;</a>
      </div>
      <?php foreach ($recentVols as $rv):
          $pic = vol_avatar_url($rv);
      ?>
        <div class="mini-vol">
          <div style="display:flex;align-items:center;gap:.65rem;min-width:0">
            <div class="mini-avatar">
              <?php if ($pic): ?><img src="<?= e($pic) ?>" alt=""><?php else: ?><?= e(vol_initials($rv)) ?><?php endif; ?>
            </div>
            <div style="min-width:0">
              <strong style="display:block;font-size:.86rem;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e(ucwords(strtolower(full_name($rv)))) ?></strong>
              <span class="hint" style="font-size:.74rem"><?= e($rv['college_code']) ?> &bull; <?= $rv['volunteer_type'] === 'student' ? 'Student' : 'Non-Teaching' ?></span>
            </div>
          </div>
          <a class="btn btn-soft btn-sm" href="/admin/volunteer.php?id=<?= (int)$rv['volunteer_id'] ?>">View</a>
        </div>
      <?php endforeach; if (!$recentVols): ?>
        <p class="hint" style="margin:0">No volunteers registered yet.</p>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php page_footer();
