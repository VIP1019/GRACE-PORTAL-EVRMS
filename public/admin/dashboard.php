<?php
require __DIR__ . '/../../includes/bootstrap.php';
$u = require_admin();
$one = fn(string $sql) => (int)q($sql)->fetchColumn();

$totalRoster = $one('SELECT COUNT(*) FROM volunteer WHERE registration_status<>"draft"');
$studentCount = $one('SELECT COUNT(*) FROM volunteer WHERE volunteer_type="student"');
$staffCount = $one('SELECT COUNT(*) FROM volunteer WHERE volunteer_type="non_teaching"');
$activeCount = $one('SELECT COUNT(*) FROM volunteer WHERE active_status="active"');
$skillVerifiedCount = $one('SELECT COUNT(*) FROM volunteer_skill WHERE verification_status IN ("supported","verified")');
$skillClaimedCount = $one('SELECT COUNT(*) FROM volunteer_skill WHERE verification_status="claimed"');
$activityCount = $one('SELECT COUNT(*) FROM extension_activity');

$recentVols = q('SELECT v.*,c.college_code,p.program_name FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id ORDER BY v.created_at DESC LIMIT 8')->fetchAll();
$skillsByVol = [];
foreach (q('SELECT vs.volunteer_id,s.skill_name,vs.proficiency,vs.verification_status FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id')->fetchAll() as $sr) {
    $skillsByVol[(int)$sr['volunteer_id']][] = $sr;
}
$topSkills = q('SELECT s.skill_name,COUNT(*) n FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id GROUP BY s.skill_name ORDER BY n DESC LIMIT 5')->fetchAll();
require __DIR__ . '/../../includes/activity_lib.php';
$liveActs = q("SELECT x.*,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status IN ('accepted','assigned','completed')) filled,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.activity_id=x.activity_id AND a.status='pending') pending_n
    FROM extension_activity x WHERE x.status IN ('open','ongoing','draft') ORDER BY d ASC LIMIT 5")->fetchAll();
$pendingApps = $one("SELECT COUNT(*) FROM volunteer_assignment WHERE status='pending'");

page_header('Extension Office Command Center', 'admin');
?>
<style>
  .cmd-banner {
    background: linear-gradient(135deg, #FFFFFF 0%, #FDF8EE 100%);
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.5rem 1.75rem;
    margin-bottom: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    flex-wrap: wrap;
  }
  .cmd-pills { display: flex; gap: .45rem; flex-wrap: wrap; margin-bottom: .5rem; }
  .cmd-title { font-family: var(--serif); font-size: 2rem; font-weight: 700; color: #111827; margin: 0 0 .35rem; }
  .cmd-title em { font-weight: 500; color: var(--muted); font-size: 1.35rem; }
  .cmd-layout {
    display: grid;
    grid-template-columns: 1.65fr 0.95fr;
    gap: 1.15rem;
    align-items: start;
  }
  .act-item {
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .9rem 1rem;
    margin-bottom: .75rem;
    background: #FAFBFD;
  }
  .quota-bar {
    height: 6px;
    border-radius: 999px;
    background: #E4E7EF;
    overflow: hidden;
    margin: .45rem 0;
  }
  .quota-fill { height: 100%; background: var(--maroon-800); border-radius: 999px; }
  @media (max-width: 940px) { .cmd-layout { grid-template-columns: 1fr; } }
</style>

<!-- Command Center Header Banner -->
<div class="cmd-banner">
  <div>
    <div class="cmd-pills">
      <span class="chip" style="background:#FEE2E2;color:#991B1B">● Live Operational Node</span>
      <span class="chip" style="background:#EEF2FF;color:#3730A3"><i class="far fa-calendar"></i> A.Y. 2026–2027 &bull; UCN Extension</span>
    </div>
    <h1 class="cmd-title">Extension Office Command Center <em>&mdash; UCN Extension</em></h1>
    <p class="hint" style="margin:0;max-width:620px">Centralized volunteer governance, skills profiling, activity deployment verification, and real-time community engagement directory for the University of Camarines Norte.</p>
  </div>
  <div style="display:flex;gap:.55rem;flex-wrap:wrap">
    <a class="btn" href="/admin/create_activity.php"><i class="fas fa-calendar-plus"></i> Create Activity<?= $pendingApps ? ' (' . $pendingApps . ' applicants)' : '' ?></a>
    <a class="btn btn-soft" href="/admin/reports.php"><i class="fas fa-chart-column"></i> Reports</a>
    <a class="btn btn-outline" href="/index.php"><i class="fas fa-wand-magic-sparkles"></i> Edit Landing Page</a>
    <?php if ((int)$u['role_id'] === ROLE_COORDINATOR): ?>
      <a class="btn btn-gold" href="/admin/accounts.php"><i class="fas fa-users-gear"></i> Admin Accounts</a>
    <?php endif; ?>
  </div>
</div>

<!-- 4 KPI Cards (Stitch Screen 2 Style) -->
<div class="grid g4" style="margin-bottom:1.25rem">
  <div class="kpi-card maroon-fill">
    <div class="kpi-top"><span>Registered Roster</span><span class="chip" style="background:var(--gold-500);color:#2D030B">Active DB</span></div>
    <div class="kpi-num"><?= $totalRoster ?> <small>volunteers</small></div>
    <div class="kpi-foot"><span><i class="fas fa-user-graduate"></i> Students: <?= $studentCount ?></span><span><i class="fas fa-id-badge"></i> Staff: <?= $staffCount ?></span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>Active Volunteers</span><span class="chip chip-accepted">● Ready</span></div>
    <div class="kpi-num" style="color:var(--maroon-800)"><?= $activeCount ?> <small>in good standing</small></div>
    <div class="kpi-foot"><span>Instant registration enabled</span><a href="/admin/directory.php">Inspect &rarr;</a></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>Skills Recorded</span><span class="chip" style="background:#EEF2FF;color:#3730A3"><?= $skillVerifiedCount ?> Verified</span></div>
    <div class="kpi-num"><?= $skillVerifiedCount + $skillClaimedCount ?> <small>competencies</small></div>
    <div class="kpi-foot"><span>Claimed: <?= $skillClaimedCount ?></span><span>Verified: <?= $skillVerifiedCount ?></span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>College Coverage</span><span class="chip chip-pending">CCMS Pilot</span></div>
    <div class="kpi-num" style="color:var(--maroon-800)">CCMS <small>primary</small></div>
    <div class="kpi-foot"><span><i class="fas fa-shield-halved"></i> Multi-college ready</span><span>100% Audited</span></div>
  </div>
</div>

<!-- Main 2-Column Command Layout -->
<div class="cmd-layout">
  <div>
    <div class="card">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
        <div>
          <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> Registered Volunteer Roster</h2>
          <p class="hint" style="margin:.15rem 0 0">Recent student and non-teaching personnel registrations stored in MySQL.</p>
        </div>
        <a class="btn btn-outline btn-sm" href="/admin/directory.php">Open Full Directory &rarr;</a>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Volunteer &amp; Standing</th>
              <th>Program / Dept</th>
              <th>Recorded Tech Skills</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($recentVols as $r):
              $vid = (int)$r['volunteer_id'];
              $initials = strtoupper(substr($r['first_name'], 0, 1) . substr($r['last_name'], 0, 1));
              $vSkills = $skillsByVol[$vid] ?? [];
          ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:.65rem">
                  <span class="avatar-circle"><?= e($initials) ?></span>
                  <div>
                    <strong style="color:#111827;display:block"><?= e(full_name($r)) ?></strong>
                    <span class="chip" style="font-size:.65rem;padding:.05rem .45rem"><?= $r['volunteer_type'] === 'student' ? 'Student' : 'Non-Teaching' ?></span>
                    <?php if ($r['year_level']): ?><span class="hint">&bull; Year <?= (int)$r['year_level'] ?></span><?php endif; ?>
                  </div>
                </div>
              </td>
              <td>
                <strong><?= e($r['program_name'] ?: ($r['designation'] ?: $r['college_code'])) ?></strong>
                <div class="hint"><?= e($r['volunteer_code']) ?></div>
              </td>
              <td>
                <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                  <?php foreach (array_slice($vSkills, 0, 3) as $sk): ?>
                    <span class="chip <?= $sk['verification_status'] === 'verified' ? 'chip-accepted' : 'chip-pending' ?>"><?= e($sk['skill_name']) ?></span>
                  <?php endforeach; if (!$vSkills) echo '<span class="hint">-</span>'; ?>
                </div>
              </td>
              <td><?= status_chip($r['active_status']) ?></td>
              <td><a class="btn btn-soft btn-sm" href="/admin/volunteer.php?id=<?= $vid ?>"><i class="fas fa-eye"></i> Profile</a></td>
            </tr>
          <?php endforeach; if (!$recentVols): ?>
            <tr><td colspan="5" class="hint">No volunteers registered yet.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <h2><i class="fas fa-clipboard-check" style="color:var(--maroon-800)"></i> Extension Personnel Verification Alerts</h2>
      <div class="grid g2">
        <div class="act-item">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <strong><?= $skillClaimedCount ?> Claimed Skills</strong>
            <span class="chip chip-pending">Awaiting Verification</span>
          </div>
          <p class="hint" style="margin:.4rem 0">Volunteer-claimed skills ready for staff verification against training records.</p>
          <a href="/admin/directory.php" style="font-size:.78rem;font-weight:700">Review in Directory &rarr;</a>
        </div>
        <div class="act-item">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <strong>Volunteer Directory Queries</strong>
            <span class="chip chip-accepted">CCMS Enabled</span>
          </div>
          <p class="hint" style="margin:.4rem 0">Filter volunteers by college, year level, skill, training background, and participation.</p>
          <a href="/admin/directory.php" style="font-size:.78rem;font-weight:700">Launch Filter Tool &rarr;</a>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Sidebar Column -->
  <div>
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> Extension Activities</h2>
        <span class="chip"><?= $activityCount ?> Listed</span>
      </div>
      <?php foreach ($liveActs as $la): $pct = $la['volunteers_needed'] ? min(100, round($la['filled'] * 100 / $la['volunteers_needed'])) : 0; ?>
      <a href="/admin/activity.php?id=<?= (int)$la['activity_id'] ?>" class="act-item" style="display:block;color:inherit">
        <div style="display:flex;justify-content:space-between"><strong><?= e($la['title']) ?></strong><?= activity_status_chip($la['status']) ?></div>
        <div class="hint"><?= e($la['venue']) ?> &bull; <?= e(fmt_date($la['d'])) ?></div>
        <div class="quota-bar"><div class="quota-fill" style="width:<?= $pct ?>%"></div></div>
        <div style="display:flex;justify-content:space-between;font-size:.73rem;color:var(--muted)"><span><?= (int)$la['filled'] ?>/<?= (int)$la['volunteers_needed'] ?> volunteers<?= (int)$la['pending_n'] ? ' &bull; ' . (int)$la['pending_n'] . ' applicant(s) to review' : '' ?></span><span>Lead: <?= e($la['team_lead_name']) ?></span></div>
      </a>
      <?php endforeach; if (!$liveActs) echo '<p class="hint">No activities yet.</p>'; ?>
      <a class="btn btn-sm" href="/admin/activities.php" style="width:100%"><i class="fas fa-plus"></i> Create / Manage Activities</a>
    </div>

    <div class="card">
      <h2><i class="fas fa-chart-simple" style="color:var(--maroon-800)"></i> Top Volunteer Competencies</h2>
      <?php foreach ($topSkills as $ts): ?>
        <div style="margin-bottom:.65rem">
          <div style="display:flex;justify-content:space-between;font-size:.82rem;font-weight:600">
            <span><?= e($ts['skill_name']) ?></span>
            <span><?= (int)$ts['n'] ?> volunteer(s)</span>
          </div>
          <div class="quota-bar"><div class="quota-fill" style="width:<?= min(100, (int)$ts['n'] * 25) ?>%"></div></div>
        </div>
      <?php endforeach; if (!$topSkills) echo '<p class="hint">No skills recorded yet.</p>'; ?>
    </div>
  </div>
</div>
<?php page_footer();
