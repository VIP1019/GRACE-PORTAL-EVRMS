<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/activity_lib.php';
require __DIR__ . '/../includes/activity_cards.php';
$u = current_user();
$isAdmin = $u && in_array((int)$u['role_id'], [ROLE_COORDINATOR, ROLE_PERSONNEL], true);
$isVol = $u && (int)$u['role_id'] === ROLE_VOLUNTEER;
$aid = (int)($_GET['id'] ?? 0);
$a = q(activity_card_sql('x.activity_id=?'), [$aid])->fetch();
if (!$a || ($a['status'] === 'draft' && !$isAdmin)) { http_response_code(404); page_header('Activity not found'); echo '<div class="card"><h1>Activity not found</h1><p><a href="/index.php">Back to home</a></p></div>'; page_footer(); exit; }

$sessions = q('SELECT * FROM activity_session WHERE activity_id=? ORDER BY session_date,start_time', [$aid])->fetchAll();
$reqs = q('SELECT s.skill_name,r.min_proficiency FROM activity_requirement r JOIN skill s ON s.skill_id=r.skill_id WHERE r.activity_id=? ORDER BY s.skill_name', [$aid])->fetchAll();
$counts = q("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status IN ('accepted','assigned','completed')) accepted, SUM(status='completed') completed
             FROM volunteer_assignment WHERE activity_id=? AND status NOT IN ('cancelled')", [$aid])->fetch();
$participants = [];
if ($u) {
    $participants = q("SELECT a.assigned_role,a.status,v.volunteer_id,v.volunteer_code,v.first_name,v.middle_name,v.last_name,v.suffix,v.volunteer_type,v.year_level,v.designation,c.college_code,p.program_name,
        (SELECT COUNT(*) FROM attendance t WHERE t.assignment_id=a.assignment_id AND t.status IN ('present','late')) attended
        FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id
        WHERE a.activity_id=? AND a.status IN ('accepted','assigned','completed') ORDER BY c.college_code, v.last_name", [$aid])->fetchAll();
}
$byCollege = [];
foreach ($participants as $pr) $byCollege[$pr['college_code']] = ($byCollege[$pr['college_code']] ?? 0) + 1;
$my = null;
if ($isVol) {
    $vid = (int)q('SELECT volunteer_id FROM volunteer WHERE user_id=?', [$u['user_id']])->fetchColumn();
    $my = q('SELECT status,assigned_role FROM volunteer_assignment WHERE activity_id=? AND volunteer_id=?', [$aid, $vid])->fetch() ?: null;
}
[$label, $badgeStyle] = activity_badge($a['status']);
$pct = $a['volunteers_needed'] ? min(100, round($a['filled'] * 100 / $a['volunteers_needed'])) : 0;

page_header($a['title']);
?>
<style>
  .act-hero { height: 270px; border-radius: 14px; background-size: cover; background-position: center; position: relative; margin-bottom: 1.2rem; overflow: hidden }
  .act-hero::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(45,3,11,.15), rgba(45,3,11,.82)) }
  .act-hero-text { position: absolute; z-index: 1; left: 1.5rem; right: 1.5rem; bottom: 1.2rem; color: #fff }
  .act-hero-text h1 { color: #fff; margin: .4rem 0 .2rem; font-size: 2rem }
  .act-layout { display: grid; grid-template-columns: 1.6fr 1fr; gap: 1.15rem; align-items: start }
  @media (max-width: 880px) { .act-layout { grid-template-columns: 1fr } .act-hero { height: 200px } }
</style>
<p><a href="/index.php">&larr; Home</a><?php if ($isVol): ?> | <a href="/volunteer/activities.php">Available activities</a><?php endif; ?><?php if ($isAdmin): ?> | <a href="/admin/activities.php">All activities</a><?php endif; ?></p>

<div class="act-hero" style="background-image:url('<?= e(activity_cover_url($a)) ?>')">
  <div class="act-hero-text">
    <span class="chip" style="<?= e($badgeStyle) ?>;text-transform:uppercase"><?= e($label) ?></span>
    <h1><?= e($a['title']) ?></h1>
    <div style="font-size:.88rem;opacity:.92"><i class="fas fa-location-dot"></i> <?= e($a['venue']) ?> &nbsp;&bull;&nbsp; <i class="far fa-calendar"></i> <?= e(fmt_date($a['d'])) ?> &nbsp;&bull;&nbsp; <?= e($a['activity_code']) ?></div>
  </div>
</div>

<div class="act-layout">
  <div>
    <div class="card">
      <h2><i class="fas fa-circle-info" style="color:var(--maroon-800)"></i> About this activity</h2>
      <p><?= nl2br(e($a['description'])) ?></p>
      <?php if (!empty($a['instructions'])): ?><h3 style="font-size:1.05rem">Instructions</h3><p><?= nl2br(e($a['instructions'])) ?></p><?php endif; ?>
      <dl class="kv">
        <dt>Team lead</dt><dd><?= e($a['team_lead_name']) ?></dd>
        <dt>Location</dt><dd><?= e($a['venue']) ?></dd>
        <dt>Schedule</dt><dd><?php foreach ($sessions as $s): ?><div><?= e(fmt_date($s['session_date'])) ?><?= $s['start_time'] ? ', ' . e(fmt_time($s['start_time']) . ($s['end_time'] ? ' - ' . fmt_time($s['end_time']) : '')) : '' ?></div><?php endforeach; ?></dd>
        <dt>Skills needed</dt><dd><?php foreach ($reqs as $r): ?><span class="chip chip-accepted" style="margin:0 .25rem .25rem 0"><?= e($r['skill_name']) ?></span><?php endforeach; if (!$reqs) echo 'Open to all volunteers'; ?></dd>
        <dt>Volunteer slots</dt><dd><strong><?= (int)$a['filled'] ?> of <?= (int)$a['volunteers_needed'] ?> filled</strong>
          <div class="quota-bar" style="height:7px;border-radius:99px;background:#E4E7EF;margin-top:.35rem;max-width:280px"><div style="height:100%;width:<?= $pct ?>%;background:var(--maroon-800);border-radius:99px"></div></div></dd>
        <dt>Joining</dt><dd><?= $a['allow_applications'] ? 'Volunteers can apply to join' : 'Volunteers are assigned by the Extension Office' ?></dd>
      </dl>
    </div>

    <div class="card table-wrap">
      <h2><i class="fas fa-people-group" style="color:var(--maroon-800)"></i> Participants (<?= count($participants) ?>)</h2>
      <?php if (!$u): ?>
        <p class="hint"><i class="fas fa-lock"></i> <?= (int)$counts['accepted'] ?> volunteer(s) confirmed. <a href="/login.php">Log in</a> to see the participant list.</p>
      <?php else: ?>
        <?php if ($byCollege): ?><p>
          <?php foreach ($byCollege as $col => $n): ?><span class="chip chip-accepted"><?= e($col) ?>: <?= $n ?></span> <?php endforeach; ?></p><?php endif; ?>
        <table><thead><tr><th>Participant</th><th>Role</th><th>College</th><th>Type / Year</th><th>Status</th><?php if ($isAdmin): ?><th>Attended</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($participants as $pr): ?><tr>
          <td><?php if ($isAdmin): ?><a href="/admin/volunteer.php?id=<?= (int)$pr['volunteer_id'] ?>"><strong><?= e(full_name($pr)) ?></strong></a><?php else: ?><strong><?= e(full_name($pr)) ?></strong><?php endif; ?></td>
          <td><?= e($pr['assigned_role']) ?></td><td><?= e($pr['college_code']) ?></td>
          <td><?= $pr['volunteer_type'] === 'student' ? e(($pr['program_name'] ?: 'Student') . ', Year ' . (int)$pr['year_level']) : e($pr['designation'] ?: 'Non-Teaching') ?></td>
          <td><?= status_chip($pr['status']) ?></td><?php if ($isAdmin): ?><td><?= (int)$pr['attended'] ?></td><?php endif; ?></tr>
        <?php endforeach; if (!$participants) echo '<tr><td colspan="6" class="hint">No confirmed participants yet.</td></tr>'; ?></tbody></table>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <h2>At a glance</h2>
      <div class="grid" style="grid-template-columns:1fr 1fr;gap:.6rem">
        <div class="kpi-card" style="padding:.8rem"><div class="kpi-top">Confirmed</div><div class="kpi-num" style="font-size:1.7rem"><?= (int)$counts['accepted'] ?></div></div>
        <div class="kpi-card" style="padding:.8rem"><div class="kpi-top">Applicants</div><div class="kpi-num" style="font-size:1.7rem"><?= (int)$counts['total'] ?></div></div>
        <div class="kpi-card" style="padding:.8rem"><div class="kpi-top">Completed</div><div class="kpi-num" style="font-size:1.7rem"><?= (int)$counts['completed'] ?></div></div>
        <div class="kpi-card" style="padding:.8rem"><div class="kpi-top">Colleges</div><div class="kpi-num" style="font-size:1.7rem"><?= count($byCollege) ?></div></div>
      </div>
    </div>
    <div class="card">
      <?php if ($isVol): ?>
        <h2>Your participation</h2>
        <?php if ($my && $my['status'] !== 'cancelled'): ?>
          <p><?= status_chip($my['status']) ?> <?php if (in_array($my['status'], ['accepted', 'assigned', 'completed'])) echo '<span class="hint">Role: ' . e($my['assigned_role']) . '</span>'; ?></p>
          <?php if ($my['status'] === 'pending'): ?><p class="hint">Your application is under review.</p><?php endif; ?>
          <?php if ($my['status'] === 'completed' && !empty($a['cert_file_id'])): ?>
            <a class="btn btn-gold" style="width:100%;margin-top:.5rem" href="/certificate.php?activity_id=<?= (int)$a['activity_id'] ?>" target="_blank">
              <i class="fas fa-download"></i> Download My Certificate
            </a>
          <?php elseif ($my['status'] !== 'completed' && !empty($a['cert_file_id'])): ?>
            <p class="hint"><i class="fas fa-lock"></i> Certificate download unlocks once the admin marks your participation <strong>Completed</strong>.</p>
          <?php endif; ?>
        <?php elseif ($a['status'] === 'open' && $a['allow_applications']): ?>
          <form method="post" action="/volunteer/activities.php"><?= csrf_field() ?><input type="hidden" name="activity_id" value="<?= (int)$a['activity_id'] ?>">
            <button class="btn" name="action" value="apply" style="width:100%"><i class="fas fa-hand"></i> Join this activity</button></form>
        <?php else: ?><p class="hint">Applications are closed for this activity.</p><?php endif; ?>
      <?php elseif ($isAdmin): ?>
        <h2>Office tools</h2>
        <p class="hint"><?= (int)$counts['pending'] ?> applicant(s) waiting for review.</p>
        <a class="btn" style="width:100%;margin-bottom:.5rem" href="/admin/activity.php?id=<?= (int)$a['activity_id'] ?>"><i class="fas fa-sliders"></i> Manage applicants &amp; attendance</a>
        <a class="btn btn-outline" style="width:100%" href="/admin/reports.php?report=suitability&activity=<?= (int)$a['activity_id'] ?>&pool=applicants"><i class="fas fa-ranking-star"></i> Suitability report</a>
      <?php else: ?>
        <h2>Want to take part?</h2>
        <p class="hint">Register as a volunteer to join extension activities.</p>
        <a class="btn" style="width:100%" href="/register.php">Register as volunteer</a>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php page_footer();
