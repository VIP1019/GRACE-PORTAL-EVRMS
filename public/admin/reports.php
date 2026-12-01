<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
$u = require_admin();

$f = [];
foreach (['college', 'type', 'year', 'skill', 'activity', 'from', 'to', 'pool', 'trained_only'] as $k) {
    $f[$k] = trim((string)($_GET[$k] ?? ''));
}
if ($f['pool'] === '') $f['pool'] = 'applicants';

$colleges = q('SELECT college_id,college_code,college_name FROM college WHERE is_enabled=1 ORDER BY CASE WHEN college_code="CCMS" THEN 0 ELSE 1 END, college_code')->fetchAll();
$skills = q('SELECT skill_id,skill_name FROM skill WHERE is_active=1 ORDER BY skill_name')->fetchAll();
$activities = q("SELECT x.activity_id,x.title,x.volunteers_needed,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d FROM extension_activity x ORDER BY d DESC, x.activity_id DESC")->fetchAll();
if ($f['activity'] === '' && $activities) {
    $f['activity'] = (string)$activities[0]['activity_id'];
}

function vol_base(array $f, string $extraWhere = '', array $extraP = []): array {
    $w = ['v.registration_status="accepted"', 'v.active_status="active"'];
    $p = [];
    if ($f['college'] !== '') { $w[] = 'v.college_id=?'; $p[] = (int)$f['college']; }
    if (in_array($f['type'], ['student', 'non_teaching'], true)) { $w[] = 'v.volunteer_type=?'; $p[] = $f['type']; }
    if ($f['year'] !== '') { $w[] = 'v.year_level=?'; $p[] = (int)$f['year']; }
    if ($f['skill'] !== '') { $w[] = 'EXISTS (SELECT 1 FROM volunteer_skill z WHERE z.volunteer_id=v.volunteer_id AND z.skill_id=?)'; $p[] = (int)$f['skill']; }
    if ($extraWhere !== '') { $w[] = $extraWhere; $p = array_merge($p, $extraP); }
    return [implode(' AND ', $w), $p];
}

const VOL_COLS = "v.volunteer_id,v.volunteer_code,v.first_name,v.middle_name,v.last_name,v.suffix,v.volunteer_type,v.year_level,v.designation,c.college_code,pr.program_name,
  (SELECT GROUP_CONCAT(CONCAT(s.skill_name,' (',vs.verification_status,')') ORDER BY s.skill_name SEPARATOR ', ') FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_id=v.volunteer_id) AS skills,
  (SELECT GROUP_CONCAT(DISTINCT t.title ORDER BY t.title SEPARATOR ', ') FROM volunteer_training vt JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_id=v.volunteer_id AND vt.verification_status<>'rejected') AS trainings,
  (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.volunteer_id=v.volunteer_id AND a.status IN ('accepted','assigned','completed')) AS joined,
  (SELECT COUNT(*) FROM attendance t JOIN volunteer_assignment a ON a.assignment_id=t.assignment_id WHERE a.volunteer_id=v.volunteer_id AND t.status IN ('present','late')) AS attended";
const VOL_FROM = " FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program pr ON pr.program_id=v.program_id WHERE ";

function type_label(array $r): string { return $r['volunteer_type'] === 'student' ? 'Student' : 'Non-Teaching'; }
function standing(array $r): string { return $r['volunteer_type'] === 'student' ? trim(($r['program_name'] ?? '') . ' - Year ' . (int)$r['year_level'], ' -') : (string)$r['designation']; }

// 1. Suitability Ranking for Selected Activity
$aid = (int)$f['activity'];
$suitRows = [];
$suitNote = '';
$selectedActTitle = 'Selected Activity';
foreach ($activities as $a) {
    if ((int)$a['activity_id'] === $aid) $selectedActTitle = $a['title'] . ' (' . fmt_date($a['d']) . ')';
}
if ($aid) {
    $req = q('SELECT s.skill_name FROM activity_requirement r JOIN skill s ON s.skill_id=r.skill_id WHERE r.activity_id=?', [$aid])->fetchAll(PDO::FETCH_COLUMN);
    $suitNote = $req ? 'Required skills: ' . implode(', ', $req) . '.' : 'No specific skills required; ranked by past engagement & year level.';
    $appStatus = q('SELECT volunteer_id,status FROM volunteer_assignment WHERE activity_id=?', [$aid])->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($f['pool'] === 'all') {
        [$w, $p] = vol_base($f);
        $vols = q('SELECT ' . VOL_COLS . VOL_FROM . $w, $p)->fetchAll();
    } else {
        $w = ['a.activity_id=?', "a.status<>'cancelled'"];
        $p = [$aid];
        if ($f['college'] !== '') { $w[] = 'v.college_id=?'; $p[] = (int)$f['college']; }
        $vols = q('SELECT ' . VOL_COLS . ' FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id LEFT JOIN program pr ON pr.program_id=v.program_id WHERE ' . implode(' AND ', $w), $p)->fetchAll();
    }
    $rank = rank_volunteers($aid, array_column($vols, 'volunteer_id'));
    usort($vols, function ($x, $y) use ($rank) {
        $c = $rank[(int)$y['volunteer_id']]['score'] <=> $rank[(int)$x['volunteer_id']]['score'];
        return $c ?: ((int)$y['year_level'] <=> (int)$x['year_level']);
    });
    $i = 0;
    foreach ($vols as $r) {
        $i++;
        $rk = $rank[(int)$r['volunteer_id']];
        $suitRows[] = [
            $i, $r['volunteer_code'], full_name($r), $r['college_code'], type_label($r), $r['year_level'] ? 'Year ' . $r['year_level'] : 'Staff',
            count($rk['matched']) . '/' . $rk['required'] . ($rk['matched'] ? ' (' . implode(', ', array_map(fn($m) => $m['name'] . ' - ' . $m['basis'], $rk['matched'])) . ')' : ''),
            $rk['trained'] ? implode(', ', $rk['trained']) : 'None', $rk['attended'], $rk['completed'], $rk['score'],
            isset($appStatus[$r['volunteer_id']]) ? status_label($appStatus[$r['volunteer_id']]) : 'Not applied',
        ];
    }
}

// 2. Participation by Activity & College
$partW = ['1=1']; $partP = [];
if ($f['college'] !== '') { $partW[] = 'v.college_id=?'; $partP[] = (int)$f['college']; }
if ($f['from'] !== '') { $partW[] = 'EXISTS (SELECT 1 FROM activity_session s WHERE s.activity_id=x.activity_id AND s.session_date>=?)'; $partP[] = $f['from']; }
if ($f['to'] !== '') { $partW[] = 'EXISTS (SELECT 1 FROM activity_session s WHERE s.activity_id=x.activity_id AND s.session_date<=?)'; $partP[] = $f['to']; }
$partRows = [];
$partSql = "SELECT x.title,x.volunteers_needed,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,c.college_code,
    COUNT(DISTINCT CASE WHEN a.status<>'cancelled' THEN a.assignment_id END) applied,
    COUNT(DISTINCT CASE WHEN a.status IN ('accepted','assigned','completed') THEN a.assignment_id END) accepted,
    COUNT(DISTINCT CASE WHEN t.status IN ('present','late') THEN a.assignment_id END) attended,
    COUNT(DISTINCT CASE WHEN a.status='completed' THEN a.assignment_id END) completed
    FROM extension_activity x JOIN volunteer_assignment a ON a.activity_id=x.activity_id JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id
    LEFT JOIN attendance t ON t.assignment_id=a.assignment_id WHERE " . implode(' AND ', $partW) . " GROUP BY x.activity_id,c.college_id,c.college_code ORDER BY d DESC,x.title,c.college_code";
foreach (q($partSql, $partP)->fetchAll() as $r) {
    $partRows[] = [$r['title'], fmt_date($r['d']), $r['college_code'], $r['applied'], $r['accepted'], $r['attended'], $r['completed'], $r['volunteers_needed']];
}

// 3. Volunteers by Skill & Training (Per College)
$sid = (int)$f['skill'];
$skExtra = ''; $skEp = [];
if ($sid && $f['trained_only'] === '1') {
    $skExtra = 'EXISTS (SELECT 1 FROM volunteer_training vt JOIN training_skill ts ON ts.training_id=vt.training_id WHERE vt.volunteer_id=v.volunteer_id AND ts.skill_id=? AND vt.verification_status<>"rejected")';
    $skEp = [$sid];
}
[$skW, $skP] = vol_base($f, $skExtra, $skEp);
$skSel = VOL_COLS . ($sid ? ",(SELECT CONCAT(UPPER(LEFT(vs.proficiency,1)),SUBSTRING(vs.proficiency,2),' / ',vs.verification_status) FROM volunteer_skill vs WHERE vs.volunteer_id=v.volunteer_id AND vs.skill_id=$sid) AS lvl,
    (SELECT GROUP_CONCAT(DISTINCT t.title SEPARATOR ', ') FROM volunteer_training vt JOIN training_skill ts ON ts.training_id=vt.training_id JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_id=v.volunteer_id AND ts.skill_id=$sid AND vt.verification_status<>'rejected') AS skill_training" : ",NULL AS lvl,NULL AS skill_training");
$skillRows = [];
foreach (q('SELECT ' . $skSel . VOL_FROM . $skW . ' ORDER BY c.college_code, v.year_level DESC, v.last_name', $skP)->fetchAll() as $r) {
    $skillRows[] = [$r['college_code'], $r['volunteer_code'], full_name($r), type_label($r), $r['year_level'] ? 'Year ' . $r['year_level'] : 'Staff', $sid ? ($r['lvl'] ?: 'None') : ($r['skills'] ?: 'None'), $sid ? ($r['skill_training'] ?: 'No related training') : ($r['trainings'] ?: 'None'), $r['attended']];
}

// 4. Active Volunteers Roster (Per College & Year Level)
[$actW, $actP] = vol_base($f);
$activeRows = [];
foreach (q('SELECT ' . VOL_COLS . VOL_FROM . $actW . ' ORDER BY c.college_code, v.year_level DESC, v.last_name', $actP)->fetchAll() as $r) {
    $activeRows[] = [$r['volunteer_code'], full_name($r), type_label($r), $r['college_code'], standing($r), $r['year_level'] ? 'Year ' . $r['year_level'] : 'Staff', $r['skills'] ?: 'None', $r['joined'], $r['attended']];
}

// 5. College & Year Level Breakdown + Attendance Summary
$yearRows = [];
foreach (q('SELECT c.college_code, v.volunteer_type, v.year_level, COUNT(*) n' . VOL_FROM . $actW . ' GROUP BY c.college_code, v.volunteer_type, v.year_level ORDER BY c.college_code, v.volunteer_type, v.year_level', $actP)->fetchAll() as $r) {
    $yearRows[] = [$r['college_code'], type_label($r), $r['year_level'] ? 'Year ' . $r['year_level'] : 'Non-Teaching Staff', $r['n']];
}

$attRows = [];
$attSql = "SELECT x.title,s.session_date,v.volunteer_code,v.first_name,v.middle_name,v.last_name,v.suffix,v.year_level,c.college_code,t.status
    FROM attendance t JOIN activity_session s ON s.session_id=t.session_id JOIN volunteer_assignment a ON a.assignment_id=t.assignment_id JOIN extension_activity x ON x.activity_id=a.activity_id
    JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id WHERE " . implode(' AND ', $partW) . " ORDER BY s.session_date DESC,x.title,c.college_code,v.last_name";
foreach (q($attSql, $partP)->fetchAll() as $r) {
    $attRows[] = [$r['title'], fmt_date($r['session_date']), $r['volunteer_code'], full_name($r), $r['college_code'], $r['year_level'] ? 'Year ' . $r['year_level'] : 'Staff', status_label($r['status'])];
}

// Graph Data Aggregations
$graphColleges = q('SELECT c.college_code, COUNT(v.volunteer_id) n FROM college c LEFT JOIN volunteer v ON (v.college_id=c.college_id AND v.registration_status="accepted" AND v.active_status="active") WHERE c.is_enabled=1 GROUP BY c.college_id, c.college_code ORDER BY n DESC, c.college_code')->fetchAll();
$graphSkills = q('SELECT s.skill_name,
    COUNT(vs.volunteer_id) total,
    SUM(vs.verification_status IN ("supported","verified")) verified
    FROM skill s LEFT JOIN volunteer_skill vs ON vs.skill_id=s.skill_id
    WHERE s.is_active=1 GROUP BY s.skill_id, s.skill_name ORDER BY total DESC, s.skill_name LIMIT 8')->fetchAll();
$graphYears = q('SELECT
    SUM(volunteer_type="student" AND year_level=1) y1,
    SUM(volunteer_type="student" AND year_level=2) y2,
    SUM(volunteer_type="student" AND year_level=3) y3,
    SUM(volunteer_type="student" AND year_level=4) y4,
    SUM(volunteer_type="non_teaching") staff
    FROM volunteer WHERE registration_status="accepted" AND active_status="active"')->fetch();

// Build human-readable filter summary for CSV header block
$filterParts = [];
if ($f['activity']) $filterParts[] = 'Activity: ' . $selectedActTitle;
if ($f['pool']) $filterParts[] = 'Pool: ' . ($f['pool'] === 'all' ? 'All Active Volunteers' : 'Applicants/Assigned Only');
if ($f['college']) {
    foreach ($colleges as $c) if ((int)$c['college_id'] === (int)$f['college']) $filterParts[] = 'College: ' . $c['college_code'];
}
if ($f['type']) $filterParts[] = 'Type: ' . ucfirst($f['type']);
if ($f['year']) $filterParts[] = 'Year Level: Year ' . $f['year'];
if ($f['skill']) {
    foreach ($skills as $s) if ((int)$s['skill_id'] === (int)$f['skill']) $filterParts[] = 'Skill: ' . $s['skill_name'];
}
$filterSummary = $filterParts ? implode(' | ', $filterParts) : 'All Active UCN Extension Records';

// Formatted CSV Export Handler
if (($_GET['format'] ?? '') === 'csv') {
    $sec = $_GET['report'] ?? 'master';
    q('INSERT INTO report_log (user_id,report_name,filters,format) VALUES (?,?,?,"csv")', [$u['user_id'], $sec, json_encode($f)]);
    $suitCols = ['Rank', 'Volunteer ID', 'Full Name', 'College', 'Volunteer Type', 'Year / Standing', 'Required Skills Matched', 'Trained in Required Skills', 'Sessions Attended', 'Activities Completed', 'Suitability Score', 'Application Status'];
    $partCols = ['Activity Title', 'Activity Date', 'College', 'Applied / Assigned', 'Accepted', 'Attended', 'Completed', 'Volunteer Quota'];
    $yearCols = ['College', 'Volunteer Type', 'Year Level / Group', 'Active Volunteers Count'];
    $skillCols = ['College', 'Volunteer ID', 'Full Name', 'Volunteer Type', 'Year / Standing', $sid ? 'Skill Level / Basis' : 'All Recorded Skills', $sid ? 'Trained in This Skill' : 'Recorded Trainings', 'Sessions Attended'];
    $activeCols = ['Volunteer ID', 'Full Name', 'Volunteer Type', 'College', 'Program / Designation', 'Year / Standing', 'Recorded Skills', 'Activities Joined', 'Sessions Attended'];
    $attCols = ['Activity Title', 'Session Date', 'Volunteer ID', 'Full Name', 'College', 'Year / Standing', 'Attendance Status'];

    if ($sec === 'active') {
        send_csv('UCN_GRACE_PORTAL_Active_Volunteers_' . date('Ymd') . '.csv', $activeCols, $activeRows, 'Complete Active Volunteers Roster (Per College)', $filterSummary);
    } elseif ($sec === 'participation') {
        send_csv('UCN_GRACE_PORTAL_College_Participation_' . date('Ymd') . '.csv', $partCols, $partRows, 'Colleges Participating per Extension Activity', $filterSummary);
    } elseif ($sec === 'year_level') {
        send_csv('UCN_GRACE_PORTAL_Year_Level_Breakdown_' . date('Ymd') . '.csv', $yearCols, $yearRows, 'Volunteers by College & Year Level Distribution', $filterSummary);
    } elseif ($sec === 'skill_trained') {
        send_csv('UCN_GRACE_PORTAL_Skills_And_Training_' . date('Ymd') . '.csv', $skillCols, $skillRows, 'Volunteers by Skill & Training Background (Per College)', $filterSummary);
    } elseif ($sec === 'attendance') {
        send_csv('UCN_GRACE_PORTAL_Attendance_Log_' . date('Ymd') . '.csv', $attCols, $attRows, 'Official Activity Attendance Log', $filterSummary);
    } elseif ($sec === 'suitability') {
        send_csv('UCN_GRACE_PORTAL_Suitability_Ranking_' . date('Ymd') . '.csv', $suitCols, $suitRows, 'Volunteer Suitability Ranking — ' . $selectedActTitle, $filterSummary);
    } else {
        send_master_csv('UCN_GRACE_PORTAL_Master_Analytics_Report_' . date('Ymd') . '.csv', [
            ['title' => '1. Volunteer Suitability Ranking — ' . $selectedActTitle, 'cols' => $suitCols, 'rows' => $suitRows],
            ['title' => '2. Colleges Participating per Activity', 'cols' => $partCols, 'rows' => $partRows],
            ['title' => '3. Volunteers by College & Year Level', 'cols' => $yearCols, 'rows' => $yearRows],
            ['title' => '4. Volunteers by Skill & Training Background', 'cols' => $skillCols, 'rows' => $skillRows],
            ['title' => '5. Complete Active Volunteers Roster', 'cols' => $activeCols, 'rows' => $activeRows],
            ['title' => '6. Activity Attendance Log', 'cols' => $attCols, 'rows' => $attRows],
        ], $filterSummary);
    }
}
q('INSERT INTO report_log (user_id,report_name,filters,format) VALUES (?,?,?,"view")', [$u['user_id'], 'unified_all', json_encode($f)]);

$qs = http_build_query(array_filter(array_merge($_GET, ['format' => null, 'report' => null])));
function selopt(string $cur, string $val, string $label): string { return '<option value="' . e($val) . '"' . ($cur === $val ? ' selected' : '') . '>' . e($label) . '</option>'; }

page_header('Unified Reports & Analytics Center', 'admin');
?>
<style>
  .charts-grid {
    display: grid;
    grid-template-columns: 1.15fr 1.15fr 0.9fr;
    gap: 1.15rem;
    margin-bottom: 1.25rem;
  }
  .chart-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.25rem 1.35rem;
    box-shadow: 0 2px 10px rgba(16, 24, 40, 0.03);
    display: flex;
    flex-direction: column;
  }
  .bar-row {
    margin-bottom: .62rem;
  }
  .bar-meta {
    display: flex;
    justify-content: space-between;
    font-size: .78rem;
    font-weight: 700;
    color: #1F2937;
    margin-bottom: .22rem;
  }
  .bar-track {
    height: 9px;
    background: #F1F3F9;
    border-radius: 99px;
    overflow: hidden;
    display: flex;
  }
  .bar-fill-maroon {
    height: 100%;
    background: linear-gradient(90deg, var(--maroon-800), #9B1B30);
    border-radius: 99px;
    transition: width .4s ease;
  }
  .bar-fill-gold {
    height: 100%;
    background: linear-gradient(90deg, var(--gold-500), var(--gold-400));
    border-radius: 99px;
    transition: width .4s ease;
  }
  .v-chart-box {
    display: flex;
    align-items: flex-end;
    justify-content: space-around;
    height: 170px;
    padding: 1rem .5rem .35rem;
    border-bottom: 1.5px solid var(--line);
    gap: .55rem;
    margin-top: auto;
  }
  .v-col {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    height: 100%;
    justify-content: flex-end;
  }
  .v-bar {
    width: 100%;
    max-width: 38px;
    border-radius: 6px 6px 0 0;
    background: linear-gradient(180deg, var(--maroon-700), var(--maroon-950));
    min-height: 6px;
    transition: height .4s ease;
    position: relative;
  }
  .v-bar.gold { background: linear-gradient(180deg, var(--gold-400), var(--gold-500)); }
  .v-num { font-size: .74rem; font-weight: 800; color: var(--maroon-800); margin-bottom: .25rem; }
  .v-lbl { font-size: .68rem; font-weight: 700; color: var(--muted); margin-top: .4rem; text-align: center; }

  @media (max-width: 980px) { .charts-grid { grid-template-columns: 1fr; } }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-chart-column"></i> Institutional Intelligence &amp; Accreditation</div>
    <h1 style="margin:.15rem 0 0">Unified Reports &amp; Analytics Center</h1>
    <p class="hint" style="margin:.15rem 0 0">Visual analytics graphs and formatted institutional reports in one interface: suitability ranking, colleges, skills &amp; training, active roster, and attendance.</p>
  </div>
  <div class="no-print" style="display:flex;gap:.45rem;flex-wrap:wrap">
    <a class="btn btn-sm" href="?<?= e($qs) ?>&report=master&format=csv"><i class="fas fa-file-excel"></i> Export Master Excel Report</a>
    <a class="btn btn-soft btn-sm" href="?<?= e($qs) ?>&report=suitability&format=csv"><i class="fas fa-file-excel"></i> Export Suitability Excel</a>
    <a class="btn btn-soft btn-sm" href="?<?= e($qs) ?>&report=active&format=csv"><i class="fas fa-file-excel"></i> Export Active Roster Excel</a>
    <button class="btn btn-outline btn-sm" type="button" onclick="window.print()"><i class="fas fa-print"></i> Print / Save Full PDF</button>
  </div>
</div>

<!-- Single Unified Global Filter Bar -->
<div class="card no-print">
  <form method="get" class="filters">
    <div><label>Target Activity (for Suitability)</label><select name="activity"><?php if (!$activities) echo '<option value="">No activities yet</option>'; foreach ($activities as $a) echo selopt($f['activity'], (string)$a['activity_id'], $a['title'] . ' (' . fmt_date($a['d']) . ')'); ?></select></div>
    <div><label>Candidate Pool</label><select name="pool"><?= selopt($f['pool'], 'applicants', 'Applicants / Assigned Only') . selopt($f['pool'], 'all', 'All Active Volunteers') ?></select></div>
    <div><label>College</label><select name="college"><option value="">All Colleges</option><?php foreach ($colleges as $c) echo selopt($f['college'], (string)$c['college_id'], $c['college_code']); ?></select></div>
    <div><label>Volunteer Type</label><select name="type"><option value="">All Types</option><?= selopt($f['type'], 'student', 'Student') . selopt($f['type'], 'non_teaching', 'Non-Teaching') ?></select></div>
    <div><label>Year Level</label><select name="year"><option value="">All Years</option><?php for ($i = 1; $i <= 5; $i++) echo selopt($f['year'], (string)$i, 'Year ' . $i); ?></select></div>
    <div><label>Skill / Competency</label><select name="skill"><option value="">All Skills</option><?php foreach ($skills as $s) echo selopt($f['skill'], (string)$s['skill_id'], $s['skill_name']); ?></select></div>
    <div><label class="nolabel" style="display:flex;gap:.4rem;align-items:center;margin-top:1.4rem"><input type="checkbox" name="trained_only" value="1"<?= $f['trained_only'] === '1' ? ' checked' : '' ?>> Trained in skill only</label></div>
    <div style="display:flex;gap:.4rem"><button class="btn" type="submit"><i class="fas fa-filter"></i> Apply Filters</button><a class="btn btn-outline" href="/admin/reports.php">Reset</a></div>
  </form>
</div>

<!-- Summary KPI Row -->
<div class="grid g4" style="margin-bottom:1.25rem">
  <div class="kpi-card maroon-fill">
    <div class="kpi-top"><span>Active Volunteers</span><i class="fas fa-users"></i></div>
    <div class="kpi-num"><?= count($activeRows) ?></div>
    <div class="kpi-foot"><span>Matching current filter</span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top"><span>Ranked Candidates</span><i class="fas fa-ranking-star" style="color:var(--maroon-800)"></i></div>
    <div class="kpi-num"><?= count($suitRows) ?></div>
    <div class="kpi-foot"><span>For selected activity</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:var(--gold-500)">
    <div class="kpi-top"><span>College Participations</span><i class="fas fa-building-columns" style="color:var(--gold-500)"></i></div>
    <div class="kpi-num"><?= count($partRows) ?></div>
    <div class="kpi-foot"><span>Activity-college groups</span></div>
  </div>
  <div class="kpi-card" style="border-top-color:#059669">
    <div class="kpi-top"><span>Attendance Logs</span><i class="fas fa-clipboard-check" style="color:#059669"></i></div>
    <div class="kpi-num"><?= count($attRows) ?></div>
    <div class="kpi-foot"><span>Recorded sessions</span></div>
  </div>
</div>

<!-- ===================================================================
     VISUAL ANALYTICS GRAPHS (3 INTERACTIVE CHARTS)
     =================================================================== -->
<div class="charts-grid">
  <!-- Graph 1: Volunteers by UCN College -->
  <div class="chart-card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
      <div>
        <h2 style="margin:0;font-size:1.08rem"><i class="fas fa-chart-bar" style="color:var(--maroon-800)"></i> Volunteers per UCN College</h2>
        <div class="hint">Active registered volunteers across all 10 colleges</div>
      </div>
      <span class="chip chip-accepted">UCN Roster</span>
    </div>
    <?php
      $maxCol = 1;
      foreach ($graphColleges as $gc) if ((int)$gc['n'] > $maxCol) $maxCol = (int)$gc['n'];
      foreach (array_slice($graphColleges, 0, 7) as $gc):
          $cnt = (int)$gc['n'];
          $pct = $cnt > 0 ? max(10, round(($cnt / $maxCol) * 100)) : 0;
    ?>
      <div class="bar-row">
        <div class="bar-meta"><span><?= e($gc['college_code']) ?></span><span><?= $cnt ?> volunteer(s)</span></div>
        <div class="bar-track"><div class="bar-fill-maroon" style="width:<?= $pct ?>%"></div></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Graph 2: Top Technical Skills & Trained/Verified Breakdown -->
  <div class="chart-card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
      <div>
        <h2 style="margin:0;font-size:1.08rem"><i class="fas fa-laptop-code" style="color:var(--gold-500)"></i> Skills &amp; Training Competency Graph</h2>
        <div class="hint">Claimed vs. Supported/Verified skills across roster</div>
      </div>
      <span class="chip chip-pending">Competencies</span>
    </div>
    <?php
      $maxSk = 1;
      foreach ($graphSkills as $gs) if ((int)$gs['total'] > $maxSk) $maxSk = (int)$gs['total'];
      foreach (array_slice($graphSkills, 0, 7) as $gs):
          $tot = (int)$gs['total'];
          $ver = (int)$gs['verified'];
          $pct = $tot > 0 ? max(10, round(($tot / $maxSk) * 100)) : 0;
    ?>
      <div class="bar-row">
        <div class="bar-meta">
          <span><?= e($gs['skill_name']) ?></span>
          <span><?= $tot ?> total <?= $ver > 0 ? '(' . $ver . ' verified)' : '' ?></span>
        </div>
        <div class="bar-track"><div class="bar-fill-gold" style="width:<?= $pct ?>%"></div></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Graph 3: Vertical Column Chart — Cohort & Year Level Distribution -->
  <div class="chart-card">
    <div style="margin-bottom:.5rem">
      <h2 style="margin:0;font-size:1.08rem"><i class="fas fa-chart-Simple" style="color:var(--maroon-800)"></i> Cohort &amp; Year Level Graph</h2>
      <div class="hint">Student standing (Years 1–4) vs. Non-Teaching Staff</div>
    </div>
    <?php
      $cohorts = [
          ['lbl' => '1st Yr', 'n' => (int)($graphYears['y1'] ?? 0), 'cls' => ''],
          ['lbl' => '2nd Yr', 'n' => (int)($graphYears['y2'] ?? 0), 'cls' => ''],
          ['lbl' => '3rd Yr', 'n' => (int)($graphYears['y3'] ?? 0), 'cls' => ''],
          ['lbl' => '4th Yr', 'n' => (int)($graphYears['y4'] ?? 0), 'cls' => ''],
          ['lbl' => 'Staff',  'n' => (int)($graphYears['staff'] ?? 0), 'cls' => 'gold'],
      ];
      $maxCoh = 1;
      foreach ($cohorts as $ch) if ($ch['n'] > $maxCoh) $maxCoh = $ch['n'];
    ?>
    <div class="v-chart-box">
      <?php foreach ($cohorts as $ch):
          $hPct = $ch['n'] > 0 ? max(15, round(($ch['n'] / $maxCoh) * 100)) : 5;
      ?>
        <div class="v-col">
          <div class="v-num"><?= $ch['n'] ?></div>
          <div class="v-bar <?= $ch['cls'] ?>" style="height:<?= $hPct ?>%"></div>
          <div class="v-lbl"><?= e($ch['lbl']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:.72rem;color:var(--muted);margin-top:.6rem">
      <span><span style="display:inline-block;width:9px;height:9px;border-radius:2px;background:var(--maroon-800)"></span> Student Years</span>
      <span><span style="display:inline-block;width:9px;height:9px;border-radius:2px;background:var(--gold-500)"></span> Non-Teaching Personnel</span>
    </div>
  </div>
</div>

<!-- REPORT SECTION 1: Activity Suitability Ranking (Limited Quota Selection Helper) -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem">
    <div>
      <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> 1. Volunteer Suitability Ranking for Limited-Slot Activities</h2>
      <div class="hint"><?= e($suitNote) ?> Ranked by required skills, verified training, active engagement, and student year level.</div>
    </div>
    <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=suitability&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
  </div>
  <table>
    <thead><tr><th>Rank</th><th>Volunteer ID</th><th>Name</th><th>College</th><th>Type</th><th>Year</th><th>Required Skills Matched</th><th>Trained in Required Skills</th><th>Attended</th><th>Completed</th><th>Suitability Score</th><th>Application</th></tr></thead>
    <tbody>
    <?php foreach ($suitRows as $r): ?>
      <tr><?php foreach ($r as $idx => $cell): ?><td><?= $idx === 10 ? '<strong>' . e($cell) . '</strong>' : e($cell) ?></td><?php endforeach; ?></tr>
    <?php endforeach; if (!$suitRows): ?>
      <tr><td colspan="12" class="hint">No candidates in this pool yet. Switch "Candidate Pool" above to "All Active Volunteers" to rank the entire roster for this activity.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- REPORT SECTION 2: Colleges Participating per Activity + Year Level Breakdown -->
<div class="grid g2">
  <div class="card table-wrap">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
      <div>
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> 2. Colleges Participating per Activity</h2>
        <div class="hint">Shows which colleges applied, were accepted, attended, and completed</div>
      </div>
      <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=participation&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
    </div>
    <table>
      <thead><tr><th>Activity</th><th>Date</th><th>College</th><th>Applied</th><th>Accepted</th><th>Attended</th><th>Completed</th><th>Quota</th></tr></thead>
      <tbody>
      <?php foreach ($partRows as $r): ?><tr><?php foreach ($r as $cell) echo '<td>' . e($cell) . '</td>'; ?></tr><?php endforeach; ?>
      <?php if (!$partRows) echo '<tr><td colspan="8" class="hint">No activity participation records yet.</td></tr>'; ?>
      </tbody>
    </table>
  </div>

  <div class="card table-wrap">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
      <div>
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> 3. Volunteers by College &amp; Year Level</h2>
        <div class="hint">Distribution of active students by year level and non-teaching personnel per college</div>
      </div>
      <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=year_level&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
    </div>
    <table>
      <thead><tr><th>College</th><th>Volunteer Type</th><th>Year Level</th><th>Active Volunteers</th></tr></thead>
      <tbody>
      <?php foreach ($yearRows as $r): ?><tr><?php foreach ($r as $cell) echo '<td>' . e($cell) . '</td>'; ?></tr><?php endforeach; ?>
      <?php if (!$yearRows) echo '<tr><td colspan="4" class="hint">No records match.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- REPORT SECTION 4: Volunteers by Skill & Training Background (Per College) -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem">
    <div>
      <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> 4. Volunteers by Skill &amp; Training Background (Per College)</h2>
      <div class="hint">Identifies who possesses or is formally trained in specific skills, their student year level, and past attendance</div>
    </div>
    <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=skill_trained&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
  </div>
  <table>
    <thead><tr><th>College</th><th>Volunteer ID</th><th>Name</th><th>Type</th><th>Year</th><th><?= $sid ? 'Skill Level / Basis' : 'All Recorded Skills' ?></th><th><?= $sid ? 'Trained in This Skill' : 'Recorded Trainings' ?></th><th>Sessions Attended</th></tr></thead>
    <tbody>
    <?php foreach ($skillRows as $r): ?><tr><?php foreach ($r as $cell) echo '<td>' . e($cell) . '</td>'; ?></tr><?php endforeach; ?>
    <?php if (!$skillRows) echo '<tr><td colspan="8" class="hint">No volunteers match this skill/training filter.</td></tr>'; ?>
    </tbody>
  </table>
</div>

<!-- REPORT SECTION 5: Complete Active Volunteers Roster per College -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem">
    <div>
      <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> 5. Complete Active Volunteers Roster (Per College)</h2>
      <div class="hint">Master list of all active volunteers, their college, program/designation, year level, skills, and engagement counts</div>
    </div>
    <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=active&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
  </div>
  <table>
    <thead><tr><th>Volunteer ID</th><th>Name</th><th>Type</th><th>College</th><th>Program / Designation</th><th>Year</th><th>Skills</th><th>Activities Joined</th><th>Sessions Attended</th></tr></thead>
    <tbody>
    <?php foreach ($activeRows as $r): ?><tr><?php foreach ($r as $cell) echo '<td>' . e($cell) . '</td>'; ?></tr><?php endforeach; ?>
    <?php if (!$activeRows) echo '<tr><td colspan="9" class="hint">No active volunteers match.</td></tr>'; ?>
    </tbody>
  </table>
</div>

<!-- REPORT SECTION 6: Attendance Report -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem">
    <h2 style="margin:0"><span style="width:4px;height:18px;background:#059669;border-radius:2px;display:inline-block"></span> 6. Activity Attendance Log</h2>
    <a class="btn btn-soft btn-sm no-print" href="?<?= e($qs) ?>&report=attendance&format=csv"><i class="fas fa-file-excel"></i> Export Styled Excel</a>
  </div>
  <table>
    <thead><tr><th>Activity</th><th>Session Date</th><th>Volunteer ID</th><th>Name</th><th>College</th><th>Year</th><th>Attendance Status</th></tr></thead>
    <tbody>
    <?php foreach ($attRows as $r): ?><tr><?php foreach ($r as $cell) echo '<td>' . e($cell) . '</td>'; ?></tr><?php endforeach; ?>
    <?php if (!$attRows) echo '<tr><td colspan="7" class="hint">No attendance records logged yet.</td></tr>'; ?>
    </tbody>
  </table>
</div>
<?php page_footer();
