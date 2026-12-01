<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/calendar_widget.php';
$u = require_volunteer();
$v = q('SELECT v.*,c.college_code,c.college_name,p.program_name FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id WHERE v.user_id=?', [$u['user_id']])->fetch();
if (!$v) { exit('No volunteer record is linked to this account.'); }
$vid = (int)$v['volunteer_id'];

if (isset($_GET['read'])) { q('UPDATE notification SET is_read=1 WHERE user_id=?', [$u['user_id']]); redirect('/volunteer/dashboard.php'); }

// Joined / assigned / completed activities with Date & Time
$assigns = q("SELECT a.*, x.title, x.venue, x.status AS act_status, x.cert_file_id,
                     (SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
                     (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) st,
                     (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date ASC, session_id ASC LIMIT 1) et
              FROM volunteer_assignment a
              JOIN extension_activity x ON x.activity_id=a.activity_id
              WHERE a.volunteer_id=? AND a.status<>'cancelled'
              ORDER BY d DESC, a.assigned_at DESC", [$vid])->fetchAll();

// Calendar sessions for activities this volunteer is joining / completed
$calRows = q("SELECT x.activity_id, x.title, x.venue, x.cert_file_id, a.status, a.assigned_role,
                     s.session_date, s.start_time, s.end_time
              FROM volunteer_assignment a
              JOIN extension_activity x ON x.activity_id=a.activity_id
              JOIN activity_session s ON s.activity_id=x.activity_id
              WHERE a.volunteer_id=? AND a.status IN ('pending','accepted','assigned','completed')
              ORDER BY s.session_date ASC, s.start_time ASC", [$vid])->fetchAll();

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
        'meta' => 'Role: ' . ($r['assigned_role'] ?: 'Volunteer'),
        'url' => '/activity.php?id=' . (int)$r['activity_id'],
        'action_label' => 'Details',
        'cert_url' => ($r['status'] === 'completed' && !empty($r['cert_file_id'])) ? '/certificate.php?activity_id=' . (int)$r['activity_id'] : null,
    ];
}

// Clean summary KPIs
$activeJoined = count(array_filter($assigns, fn($a) => in_array($a['status'], ['pending', 'accepted', 'assigned'], true)));
$completedCnt = count(array_filter($assigns, fn($a) => $a['status'] === 'completed'));
$certsReady   = count(array_filter($assigns, fn($a) => $a['status'] === 'completed' && !empty($a['cert_file_id'])));
$attendedCnt  = (int)q("SELECT COUNT(*) FROM attendance att JOIN volunteer_assignment va ON va.assignment_id=att.assignment_id WHERE va.volunteer_id=? AND att.status IN ('present','late')", [$vid])->fetchColumn();
$trainingCnt  = (int)q("SELECT COUNT(*) FROM volunteer_training WHERE volunteer_id=? AND verification_status<>'rejected'", [$vid])->fetchColumn();
$vSkillCnt    = (int)q("SELECT COUNT(*) FROM volunteer_skill WHERE volunteer_id=? AND verification_status IN ('supported','verified')", [$vid])->fetchColumn();
$allSkillCnt  = (int)q("SELECT COUNT(*) FROM volunteer_skill WHERE volunteer_id=?", [$vid])->fetchColumn();
$joinedValid  = count(array_filter($assigns, fn($a) => in_array($a['status'], ['accepted', 'assigned', 'completed'], true)));
$servicePts   = ($completedCnt * 30) + ($attendedCnt * 15) + ($joinedValid * 10) + ($trainingCnt * 10) + ($vSkillCnt * 5) + ($allSkillCnt * 2);

page_header('Volunteer Dashboard', 'volunteer');
?>
<style>
  .vol-head-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.15rem 1.4rem;
    margin-bottom: 1.2rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
  }
  .vol-head-avatar {
    width: 58px; height: 58px; border-radius: 50%;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-family: var(--serif); font-size: 1.35rem; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    overflow: hidden; border: 2px solid #E5A93C; flex-shrink: 0;
  }
  .vol-dash-layout {
    display: grid;
    grid-template-columns: 1.55fr 1fr;
    gap: 1.15rem;
    align-items: start;
  }
  .my-act-row {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .8rem .95rem;
    margin-bottom: .65rem;
    background: #FAFBFD;
  }
  @media (max-width: 940px) { .vol-dash-layout { grid-template-columns: 1fr; } }
</style>

<!-- Compact Volunteer Welcome Bar -->
<div class="vol-head-card">
  <div style="display:flex;align-items:center;gap:.95rem;flex-wrap:wrap">
    <a href="/volunteer/profile.php" title="Edit Profile"><?= vol_avatar_html($v, 'vol-head-avatar') ?></a>
    <div>
      <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
        <h1 style="margin:0;font-size:1.5rem"><?= e(ucwords(strtolower(full_name($v)))) ?></h1>
        <span class="chip chip-accepted">Active</span>
      </div>
      <div class="hint" style="margin-top:.15rem;font-size:.82rem">
        <?= e($v['volunteer_code']) ?> &bull; <?= e($v['college_code']) ?> &bull;
        <?= $v['volunteer_type'] === 'student' ? e($v['program_name'] ?: 'Student Volunteer') : e($v['designation'] ?: 'Non-Teaching Personnel') ?>
      </div>
    </div>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-sm" href="/volunteer/activities.php"><i class="fas fa-calendar-check"></i> Browse Activities</a>
    <a class="btn btn-outline btn-sm" href="/volunteer/profile.php"><i class="fas fa-id-card"></i> About Me</a>
  </div>
</div>

<!-- 4 Clean Personal Summary KPIs -->
<div class="grid g4" style="margin-bottom:1.25rem">
  <a href="/volunteer/activities.php?tab=joined" class="kpi-card maroon-fill" style="color:#fff">
    <div class="kpi-top"><span>Ongoing Joined</span><i class="far fa-calendar-check"></i></div>
    <div class="kpi-num"><?= $activeJoined ?></div>
    <div class="kpi-foot"><span>Active schedules</span><span>View &rarr;</span></div>
  </a>
  <a href="/volunteer/activities.php?tab=completed" class="kpi-card" style="color:inherit;border-top-color:#059669">
    <div class="kpi-top"><span>Completed Activities</span><i class="fas fa-circle-check" style="color:#059669"></i></div>
    <div class="kpi-num" style="color:#059669"><?= $completedCnt ?></div>
    <div class="kpi-foot"><span>Finished outreach</span><span>History &rarr;</span></div>
  </a>
  <div class="kpi-card" style="border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>Certificates Ready</span><i class="fas fa-certificate" style="color:var(--gold-800)"></i></div>
    <div class="kpi-num"><?= $certsReady ?></div>
    <div class="kpi-foot"><span>Downloadable below</span></div>
  </div>
  <a href="/rankings.php" class="kpi-card" style="color:inherit">
    <div class="kpi-top"><span>Service Points</span><i class="fas fa-trophy" style="color:var(--maroon-800)"></i></div>
    <div class="kpi-num" style="color:var(--maroon-800)"><?= $servicePts ?> <small>pts</small></div>
    <div class="kpi-foot"><span>Top Volunteers</span><span>Rankings &rarr;</span></div>
  </a>
</div>

<!-- Main 2-Column Focused Layout -->
<div class="vol-dash-layout">
  <!-- Left: Volunteer Schedule Calendar -->
  <div>
    <?php render_activity_calendar('volDashCal', $calEvents, [
        'title' => 'My Volunteer Schedule Calendar',
        'subtitle' => 'Shows every extension activity you are joining or have completed, including date and time.',
        'empty' => 'You have no joined activities scheduled in this month.',
    ]); ?>
  </div>

  <!-- Right: Concise My Activities & Certificates Summary -->
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
      <h2 style="margin:0;font-size:1.12rem">My Activities &amp; Certificates</h2>
      <a href="/volunteer/activities.php?tab=joined" style="font-size:.78rem;font-weight:700">See All &rarr;</a>
    </div>

    <?php if (!$assigns): ?>
      <p class="hint" style="margin:0 0 .9rem">You haven't joined any extension activities yet. Browse open opportunities to get started.</p>
      <a class="btn btn-sm" href="/volunteer/activities.php?tab=ongoing">Browse Ongoing Activities &rarr;</a>
    <?php else: foreach (array_slice($assigns, 0, 6) as $a):
        $tStr = !empty($a['st']) ? fmt_time($a['st']) . (!empty($a['et']) ? ' – ' . fmt_time($a['et']) : '') : 'Time TBA';
    ?>
      <div class="my-act-row">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.45rem;flex-wrap:wrap">
          <a href="/activity.php?id=<?= (int)$a['activity_id'] ?>" style="font-weight:700;color:#111827;font-size:.94rem"><?= e($a['title']) ?></a>
          <?= status_chip($a['status']) ?>
        </div>
        <div class="hint" style="font-size:.76rem;margin:.25rem 0 .55rem">
          <i class="far fa-calendar"></i> <?= e(fmt_date($a['d'])) ?> &bull;
          <i class="far fa-clock"></i> <?= e($tStr) ?><br>
          <i class="fas fa-location-dot"></i> <?= e($a['venue'] ?: 'Venue TBA') ?> &bull; Role: <strong><?= e($a['assigned_role']) ?></strong>
        </div>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
          <?php if ($a['status'] === 'completed' && !empty($a['cert_file_id'])): ?>
            <a class="btn btn-gold btn-sm" href="/certificate.php?activity_id=<?= (int)$a['activity_id'] ?>" target="_blank"><i class="fas fa-download"></i> Certificate</a>
          <?php endif; ?>
          <a class="btn btn-outline btn-sm" href="/activity.php?id=<?= (int)$a['activity_id'] ?>">Details &rarr;</a>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>
<?php page_footer();
