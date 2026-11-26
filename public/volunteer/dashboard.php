<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
$u = require_volunteer();
$v = q('SELECT v.*,c.college_code,c.college_name,p.program_name FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id WHERE v.user_id=?', [$u['user_id']])->fetch();
if (!$v) { exit('No volunteer record is linked to this account.'); }
$vid = (int)$v['volunteer_id'];

if (isset($_GET['read'])) { q('UPDATE notification SET is_read=1 WHERE user_id=?', [$u['user_id']]); redirect('/volunteer/dashboard.php'); }

$notes = q('SELECT * FROM notification WHERE user_id=? ORDER BY created_at DESC LIMIT 6', [$u['user_id']])->fetchAll();
$mySkills = q('SELECT s.skill_name,vs.proficiency,vs.verification_status FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_id=? ORDER BY s.skill_name', [$vid])->fetchAll();
$trainings = q('SELECT vt.*,t.title,t.provider FROM volunteer_training vt JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_id=? ORDER BY vt.training_year DESC', [$vid])->fetchAll();
$assigns = q('SELECT a.*,x.title,x.venue,x.description,x.team_lead_name,x.cover_file_id,x.cert_file_id,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d FROM volunteer_assignment a JOIN extension_activity x ON x.activity_id=a.activity_id WHERE a.volunteer_id=? AND a.status<>"cancelled" ORDER BY a.assigned_at DESC', [$vid])->fetchAll();
$certs = q('SELECT a.assignment_id,a.assigned_role,a.assigned_at,x.activity_id,x.activity_code,x.title,x.team_lead_name,x.cert_file_id,(SELECT MAX(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) issued_date
            FROM volunteer_assignment a JOIN extension_activity x ON x.activity_id=a.activity_id
            WHERE a.volunteer_id=? AND a.status="completed" AND x.cert_file_id IS NOT NULL ORDER BY issued_date DESC', [$vid])->fetchAll();

// Posted extension activities so the volunteer immediately sees what the extensionist posted
$postedActs = q("SELECT x.*,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
    (SELECT start_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date LIMIT 1) st,
    (SELECT end_time FROM activity_session s WHERE s.activity_id=x.activity_id ORDER BY session_date LIMIT 1) et,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled,
    (SELECT GROUP_CONCAT(sk.skill_name SEPARATOR ', ') FROM activity_requirement r JOIN skill sk ON sk.skill_id=r.skill_id WHERE r.activity_id=x.activity_id) req
    FROM extension_activity x WHERE x.status IN ('open','ongoing','completed')
    ORDER BY d ASC, x.activity_id DESC LIMIT 6")->fetchAll();
$myMap = q('SELECT activity_id,status,assigned_role FROM volunteer_assignment WHERE volunteer_id=?', [$vid])->fetchAll(PDO::FETCH_UNIQUE);

$stats = [
    'assigned' => count($assigns),
    'completed' => (int)q('SELECT COUNT(*) FROM volunteer_assignment WHERE volunteer_id=? AND status="completed"', [$vid])->fetchColumn(),
    'skills' => count($mySkills),
    'certs' => count($certs),
    'open_acts' => (int)q("SELECT COUNT(*) FROM extension_activity WHERE status='open'")->fetchColumn(),
];
$initials = strtoupper(substr($v['first_name'], 0, 1) . substr($v['last_name'], 0, 1));

page_header('Volunteer Dashboard', 'volunteer');
?>
<style>
  .profile-banner {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    overflow: hidden;
    margin-bottom: 1.25rem;
  }
  .profile-cover {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    height: 92px;
    padding: .85rem 1.4rem;
    display: flex;
    justify-content: flex-end;
    align-items: flex-start;
  }
  .profile-body {
    padding: 0 1.6rem 1.35rem;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1.25rem;
    flex-wrap: wrap;
    margin-top: -38px;
  }
  .profile-left { display: flex; align-items: flex-end; gap: 1.1rem; flex-wrap: wrap; }
  .profile-avatar {
    width: 84px;
    height: 84px;
    border-radius: 14px;
    background: linear-gradient(135deg, var(--maroon-700), var(--maroon-950));
    border: 4px solid #fff;
    box-shadow: 0 6px 18px rgba(0,0,0,0.12);
    color: var(--gold-400);
    font-family: var(--serif);
    font-size: 2rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .profile-name {
    font-family: var(--serif);
    font-size: 1.75rem;
    font-weight: 700;
    color: #111827;
    margin: .2rem 0 .15rem;
  }
  .service-box {
    background: #F9FAFB;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .75rem 1.15rem;
    display: flex;
    align-items: center;
    gap: .85rem;
  }
  .vol-grid {
    display: grid;
    grid-template-columns: 1.45fr 1fr;
    gap: 1.15rem;
    align-items: start;
  }
  .skill-item {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .75rem .95rem;
    margin-bottom: .6rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #FAFBFD;
  }
  .cert-card {
    background: #fff;
    border: 1px solid var(--line);
    border-top: 4px solid var(--maroon-800);
    border-radius: 12px;
    padding: 1.15rem;
  }
  @media (max-width: 900px) { .vol-grid { grid-template-columns: 1fr; } }
</style>

<!-- Institutional Student/Personnel Sub-banner -->
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem;font-size:.76rem;color:var(--muted)">
  <div><i class="fas fa-shield-halved" style="color:var(--maroon-800)"></i> <strong>INSTITUTIONAL VOLUNTEER PORTAL</strong> &bull; A.Y. 2026–2027 CCMS Community Outreach Registry</div>
  <div><span class="chip chip-accepted">● Extension Ledger: Synchronized</span></div>
</div>

<!-- Profile Hero Banner -->
<div class="profile-banner">
  <div class="profile-cover" style="<?= e(vol_cover_style($v)) ?>;height:120px">
    <a href="/volunteer/profile.php" class="chip" style="background:rgba(0,0,0,0.48);color:#fff;border:1px solid rgba(255,255,255,0.3);text-transform:none"><i class="fas fa-camera"></i> Change Profile / Cover Photo</a>
  </div>
  <div class="profile-body">
    <div class="profile-left">
      <a href="/volunteer/profile.php" title="Edit Profile Picture"><?= vol_avatar_html($v, 'profile-avatar') ?></a>
      <div>
        <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
          <span class="chip" style="background:var(--maroon-800);color:#fff"><?= $v['volunteer_type'] === 'student' ? 'CCMS STUDENT VOLUNTEER' : 'NON-TEACHING PERSONNEL' ?></span>
          <span class="chip chip-accepted">● ACCEPTED &amp; IN GOOD STANDING</span>
        </div>
        <div class="profile-name"><?= e(full_name($v)) ?></div>
        <div class="hint">
          <?php if ($v['volunteer_type'] === 'student'): ?>
            <?= e($v['program_name'] ?: 'CCMS Program') ?> (Year <?= (int)$v['year_level'] ?>) &bull; <?= e($v['college_name']) ?>
          <?php else: ?>
            <?= e($v['designation'] ?: 'Personnel') ?> <?= $v['office_unit'] ? '&bull; ' . e($v['office_unit']) : '' ?> &bull; <?= e($v['college_name']) ?>
          <?php endif; ?>
        </div>
        <div style="font-size:.75rem;color:var(--muted);margin-top:.2rem">
          Volunteer ID: <strong><?= e($v['volunteer_code']) ?></strong>
          <?php if ($v['student_number']): ?> &nbsp;&bull;&nbsp; Student No: <strong><?= e($v['student_number']) ?></strong><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="service-box">
      <div>
        <div style="font-size:.66rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--muted)">Registered Competencies</div>
        <div style="font-family:var(--serif);font-size:1.75rem;font-weight:700;color:var(--maroon-800);line-height:1.1"><?= $stats['skills'] ?> <small style="font-size:.82rem;color:var(--muted)">Skills</small></div>
        <div style="font-size:.7rem;color:var(--muted)"><a href="/volunteer/profile.php">About Me &amp; Training &rarr;</a></div>
      </div>
      <div style="width:40px;height:40px;border-radius:10px;background:var(--gold-100);color:var(--gold-800);display:flex;align-items:center;justify-content:center;font-size:1.1rem">
        <i class="fas fa-trophy"></i>
      </div>
    </div>
  </div>
</div>

<!-- 4 Summary KPI Cards -->
<div class="grid g4" style="margin-bottom:1.5rem">
  <div class="kpi-card maroon-fill">
    <div class="kpi-top"><span>Open Opportunities</span><i class="fas fa-bullhorn"></i></div>
    <div class="kpi-num"><?= $stats['open_acts'] ?> <small>Posted</small></div>
    <div class="kpi-foot"><span>Extension Office Activities</span><a href="/volunteer/activities.php" style="color:var(--gold-400)">Browse &rarr;</a></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>My Joined Activities</span><i class="far fa-calendar-check"></i></div>
    <div class="kpi-num"><?= $stats['assigned'] ?> <small>Engagements</small></div>
    <div class="kpi-foot"><span>Extension Office roster</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:#059669">
    <div class="kpi-top"><span>Completed Missions</span><i class="fas fa-circle-check" style="color:#059669"></i></div>
    <div class="kpi-num"><?= $stats['completed'] ?> <small style="color:#059669">Accomplished</small></div>
    <div class="kpi-foot"><span>Attendance &amp; progress record</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>Skills &amp; Training</span><i class="fas fa-medal" style="color:var(--gold-500)"></i></div>
    <div class="kpi-num"><?= $stats['skills'] ?> <small>Skills / <?= count($trainings) ?> Trainings</small></div>
    <div class="kpi-foot"><a href="/volunteer/profile.php">Manage in About Me &rarr;</a></div>
  </div>
</div>

<!-- Extension Activities Posted by the Extension Office (Photo Cards Grid!) -->
<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
  <div>
    <div style="font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-satellite-dish"></i> Extension Office Feed</div>
    <h2 style="margin:.1rem 0 0;font-size:1.45rem">Extension Activities Posted by the Office</h2>
  </div>
  <a class="btn btn-outline btn-sm" href="/volunteer/activities.php">View All Activities &rarr;</a>
</div>

<div class="grid g3" style="margin-bottom:1.5rem">
  <?php foreach ($postedActs as $a):
      $aid = (int)$a['activity_id'];
      $my = $myMap[$aid] ?? null;
      $ms = $my['status'] ?? null;
      [$badgeLabel, $badgeStyle] = activity_badge($a['status']);
      $pct = $a['volunteers_needed'] ? min(100, round($a['filled'] * 100 / $a['volunteers_needed'])) : 0;
  ?>
    <div class="mission-card">
      <a href="/activity.php?id=<?= $aid ?>" class="mission-img" style="background-image:url('<?= e(activity_cover_url($a)) ?>');display:flex;justify-content:space-between;align-items:flex-start">
        <span class="chip" style="<?= e($badgeStyle) ?>;text-transform:uppercase"><?= e($badgeLabel) ?></span>
        <?php if ($ms && $ms !== 'cancelled'): ?><?= status_chip($ms) ?><?php endif; ?>
      </a>
      <div class="mission-body">
        <div class="mission-meta"><i class="fas fa-location-dot" style="color:var(--maroon-800)"></i> <?= e($a['venue'] ?: 'Venue TBA') ?> &bull; <?= e(fmt_date($a['d'])) ?></div>
        <a href="/activity.php?id=<?= $aid ?>" style="color:inherit"><div class="mission-title"><?= e($a['title']) ?></div></a>
        <p class="hint" style="margin-bottom:.65rem"><?= e(mb_strimwidth(trim((string)$a['description']), 0, 120, '...')) ?></p>
        <div style="font-size:.74rem;color:var(--muted);margin-bottom:.5rem"><i class="fas fa-user-tie"></i> Lead: <strong><?= e($a['team_lead_name']) ?></strong> &bull; <?= (int)$a['filled'] ?>/<?= (int)$a['volunteers_needed'] ?> slots</div>
        <div style="height:5px;border-radius:99px;background:#E4E7EF;overflow:hidden"><div style="height:100%;width:<?= $pct ?>%;background:var(--maroon-800)"></div></div>
      </div>
      <div style="padding:.7rem 1.2rem;border-top:1px solid var(--line);background:#FAFBFD;display:flex;justify-content:space-between;align-items:center;gap:.4rem">
        <a class="btn btn-outline btn-sm" href="/activity.php?id=<?= $aid ?>">View Details</a>
        <?php if ($ms && $ms !== 'cancelled'): ?>
          <span class="hint" style="font-weight:700">Joined (<?= e(status_label($ms)) ?>)</span>
        <?php elseif ($a['status'] === 'open' && $a['allow_applications']): ?>
          <form method="post" action="/volunteer/activities.php" style="margin:0">
            <?= csrf_field() ?><input type="hidden" name="activity_id" value="<?= $aid ?>">
            <button class="btn btn-sm" name="action" value="apply"><i class="fas fa-hand"></i> Join</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; if (!$postedActs): ?>
    <div class="card" style="grid-column:1/-1"><p class="hint" style="margin:0">No extension activities have been posted yet. Once the Extension Office creates an activity, it will appear right here on your dashboard.</p></div>
  <?php endif; ?>
</div>

<!-- 2-Column Main Content: Left = My Assigned Activities, Right = Verified Skills & Portfolio -->
<div class="vol-grid">
  <div>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> My Joined &amp; Assigned Activities</h2>
        <span class="chip">Engagements (<?= count($assigns) ?>)</span>
      </div>
      <?php if (!$assigns): ?>
        <div style="border:1px dashed var(--line);border-radius:10px;padding:1.25rem;background:#FAFBFD">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
            <span class="chip chip-accepted">● Eligible for Deployment</span>
            <span class="hint">CCMS Outreach Pool</span>
          </div>
          <h3 style="font-size:1.1rem;margin:.2rem 0 .35rem">Ready for Extension Activity Assignment</h3>
          <p class="hint" style="margin:0">Click <strong>Join</strong> on any open activity above or wait for the Extension Office to assign you to an upcoming outreach mission.</p>
        </div>
      <?php else: foreach ($assigns as $a): ?>
        <div style="border:1px solid var(--line);border-radius:10px;padding:1rem;margin-bottom:.75rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
          <div>
            <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
              <a href="/activity.php?id=<?= (int)$a['activity_id'] ?>" style="font-weight:700;font-size:1rem;color:#111827"><?= e($a['title']) ?></a>
              <?= status_chip($a['status']) ?>
            </div>
            <div class="hint" style="margin-top:.25rem">
              <i class="far fa-calendar"></i> <?= e(fmt_date($a['d'])) ?> &bull;
              <i class="fas fa-location-dot"></i> <?= e($a['venue'] ?: 'TBA') ?> &bull;
              Role: <strong><?= e($a['assigned_role']) ?></strong>
            </div>
          </div>
          <div style="display:flex;gap:.45rem;flex-wrap:wrap">
            <?php if ($a['status'] === 'completed' && !empty($a['cert_file_id'])): ?>
              <a class="btn btn-gold btn-sm" href="/certificate.php?activity_id=<?= (int)$a['activity_id'] ?>" target="_blank"><i class="fas fa-download"></i> Download Certificate</a>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="/activity.php?id=<?= (int)$a['activity_id'] ?>">Details &rarr;</a>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- Right Column: Verified Skills & Portfolio -->
  <div>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> My Skills &amp; Training</h2>
        <span class="chip"><?= count($mySkills) ?> Skills</span>
      </div>
      <?php foreach ($mySkills as $sk): ?>
        <div class="skill-item">
          <div style="display:flex;align-items:center;gap:.65rem">
            <div style="width:32px;height:32px;border-radius:8px;background:var(--gold-100);color:var(--gold-800);display:flex;align-items:center;justify-content:center">
              <i class="fas fa-code"></i>
            </div>
            <div>
              <strong style="display:block;font-size:.88rem"><?= e($sk['skill_name']) ?></strong>
              <span class="hint">Proficiency: <?= e(ucfirst($sk['proficiency'])) ?></span>
            </div>
          </div>
          <span class="chip <?= $sk['verification_status'] === 'verified' ? 'chip-accepted' : 'chip-pending' ?>">
            <?= e(ucfirst($sk['verification_status'])) ?>
          </span>
        </div>
      <?php endforeach; if (!$mySkills): ?>
        <p class="hint">No skills listed yet.</p>
      <?php endif; ?>
      <div style="margin-top:1rem">
        <a class="btn btn-outline btn-sm" href="/volunteer/profile.php" style="width:100%"><i class="fas fa-id-card"></i> Open About Me (Edit Info, Skills &amp; Training)</a>
      </div>
    </div>
  </div>
</div>

<!-- My Extension Certificates Vault -->
<div class="card" style="margin-top:.5rem">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
    <div>
      <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> My Extension Certificates Vault</h2>
      <p class="hint" style="margin:.15rem 0 0">Official training and participation certificates recorded by the Extension Office.</p>
    </div>
  </div>
  <?php if (!$certs): ?>
    <p class="hint" style="margin:0">No certificates unlocked yet. Once an activity you joined is marked <strong>Completed</strong> by the Extension Office and a certificate template is uploaded, your personalized certificate will appear here ready for download.</p>
  <?php else: ?>
    <div class="grid g3">
      <?php foreach ($certs as $c): ?>
        <div class="cert-card">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <span class="hint" style="font-weight:800;font-size:.68rem;letter-spacing:.05em">INSTITUTIONAL CERTIFICATE</span>
            <span class="chip chip-accepted">● Completed</span>
          </div>
          <h3 style="font-size:1.1rem;margin:.35rem 0"><?= e($c['title']) ?></h3>
          <div class="hint" style="margin-bottom:.85rem">Role: <strong><?= e($c['assigned_role']) ?></strong> &bull; Date: <?= e(fmt_date($c['issued_date'])) ?></div>
          <a class="btn btn-sm" style="width:100%" href="/certificate.php?activity_id=<?= (int)$c['activity_id'] ?>" target="_blank">
            <i class="fas fa-download"></i> Download Personalized Certificate
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php page_footer();
