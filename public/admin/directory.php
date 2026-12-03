<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_admin();

$f = [];
foreach (['q', 'type', 'college', 'program', 'year', 'skill', 'active', 'participation'] as $k) {
    $f[$k] = trim((string)($_GET[$k] ?? ''));
}

$where = ['v.registration_status<>"draft"'];
$p = [];
if ($f['q'] !== '') {
    $where[] = '(v.volunteer_code LIKE ? OR v.first_name LIKE ? OR v.last_name LIKE ? OR CONCAT(v.first_name," ",v.last_name) LIKE ? OR v.email LIKE ? OR v.student_number LIKE ? OR v.designation LIKE ? OR pr.program_name LIKE ?
      OR EXISTS (SELECT 1 FROM volunteer_skill qvs JOIN skill qs ON qs.skill_id=qvs.skill_id WHERE qvs.volunteer_id=v.volunteer_id AND qs.skill_name LIKE ?)
      OR EXISTS (SELECT 1 FROM volunteer_training qvt JOIN training qt ON qt.training_id=qvt.training_id WHERE qvt.volunteer_id=v.volunteer_id AND qt.title LIKE ?))';
    $l = '%' . $f['q'] . '%';
    array_push($p, $l, $l, $l, $l, $l, $l, $l, $l, $l, $l);
}
if (in_array($f['type'], ['student', 'non_teaching'], true)) { $where[] = 'v.volunteer_type=?'; $p[] = $f['type']; }
if ($f['college'] !== '') { $where[] = 'v.college_id=?'; $p[] = (int)$f['college']; }
if ($f['program'] !== '') { $where[] = 'v.program_id=?'; $p[] = (int)$f['program']; }
if ($f['year'] !== '') { $where[] = 'v.year_level=?'; $p[] = (int)$f['year']; }
if ($f['skill'] !== '') { $where[] = 'EXISTS (SELECT 1 FROM volunteer_skill vs WHERE vs.volunteer_id=v.volunteer_id AND vs.skill_id=?)'; $p[] = (int)$f['skill']; }
if (in_array($f['active'], ['active', 'inactive'], true)) { $where[] = 'v.active_status=?'; $p[] = $f['active']; }
$partSql = 'EXISTS (SELECT 1 FROM volunteer_assignment a WHERE a.volunteer_id=v.volunteer_id AND a.status IN ("accepted","assigned","completed"))';
if ($f['participation'] === 'yes') $where[] = $partSql;
if ($f['participation'] === 'no') $where[] = 'NOT ' . $partSql;

$perPage = 18;
$page = max(1, (int)($_GET['page'] ?? 1));
$from = ' FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program pr ON pr.program_id=v.program_id WHERE ' . implode(' AND ', $where);
$total = (int)q('SELECT COUNT(*)' . $from, $p)->fetchColumn();
$rows = q('SELECT v.*,c.college_code,c.college_name,pr.program_name,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.volunteer_id=v.volunteer_id AND a.status IN ("accepted","assigned","completed")) AS act_joined,
    (SELECT COUNT(*) FROM volunteer_assignment a WHERE a.volunteer_id=v.volunteer_id AND a.status="completed") AS act_completed,
    (SELECT COUNT(*) FROM volunteer_training vt WHERE vt.volunteer_id=v.volunteer_id) AS train_count'
    . $from . " ORDER BY v.created_at DESC, v.last_name ASC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $p)->fetchAll();
$pages = max(1, (int)ceil($total / $perPage));

$skillsByVol = [];
if ($rows) {
    $inIds = implode(',', array_map('intval', array_column($rows, 'volunteer_id')));
    foreach (q("SELECT vs.volunteer_id,s.skill_name,vs.proficiency,vs.verification_status FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_id IN ($inIds) ORDER BY s.skill_name")->fetchAll() as $sr) {
        $skillsByVol[(int)$sr['volunteer_id']][] = $sr;
    }
}

$colleges = q('SELECT college_id,college_code FROM college WHERE is_enabled=1')->fetchAll();
$programs = q('SELECT program_id,program_name FROM program WHERE is_active=1 ORDER BY program_name')->fetchAll();
$skills = q('SELECT skill_id,skill_name FROM skill WHERE is_active=1 ORDER BY skill_name')->fetchAll();

function qs(array $over = []): string { return '?' . http_build_query(array_merge($_GET, $over)); }
function sel(string $a, string $b): string { return $a === $b ? ' selected' : ''; }

page_header('Volunteer Directory & Skills', 'admin');
?>
<style>
  .dir-search-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.15rem 1.35rem;
    margin-bottom: 1.25rem;
    box-shadow: 0 2px 12px rgba(45, 3, 11, 0.04);
  }
  .unified-search-bar {
    display: flex;
    gap: .65rem;
    align-items: center;
    flex-wrap: wrap;
  }
  .search-input-wrap {
    position: relative;
    flex: 1;
    min-width: 240px;
  }
  .search-input-wrap i {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--maroon-800);
    font-size: .95rem;
  }
  .search-input-wrap input {
    padding: .75rem 1rem .75rem 2.7rem !important;
    border-radius: 10px !important;
    font-size: .92rem !important;
    background: #F9FAFB;
    border: 1.5px solid #D0D5DD;
  }
  .filter-pills-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: .6rem;
    margin-top: .85rem;
    padding-top: .85rem;
    border-top: 1px dashed var(--line);
  }

  .vol-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
    gap: 1.15rem;
  }
  .vol-profile-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    cursor: pointer;
    color: inherit;
  }
  .vol-profile-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(45, 3, 11, 0.12);
    border-color: var(--maroon-800);
  }
  .vpc-cover {
    height: 78px;
    padding: .65rem 1rem;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .vpc-body {
    padding: 0 1.25rem 1.15rem;
    margin-top: -32px;
    flex: 1;
    display: flex;
    flex-direction: column;
  }
  .vpc-avatar {
    width: 64px;
    height: 64px;
    border-radius: 13px;
    background: linear-gradient(135deg, var(--maroon-700), var(--maroon-950));
    border: 3.5px solid #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.14);
    color: var(--gold-400);
    font-family: var(--serif);
    font-size: 1.45rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .vpc-name {
    font-family: var(--serif);
    font-size: 1.22rem;
    font-weight: 700;
    color: #111827;
    margin: .35rem 0 .1rem;
    line-height: 1.2;
  }
  .vpc-meta {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .45rem .75rem;
    background: #F9FAFB;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .65rem .85rem;
    margin: .75rem 0;
    font-size: .76rem;
  }
  .vpc-meta div strong { display: block; color: #111827; font-size: .8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .vpc-meta div span { color: var(--muted); font-size: .68rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 700; }
  .vpc-foot {
    padding: .75rem 1.25rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: .76rem;
    color: var(--muted);
  }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-id-card-clip"></i> Centralized Volunteer Registry</div>
    <h1 style="margin:.15rem 0 0">Volunteer Directory &amp; Skills</h1>
  </div>
  <span class="chip chip-accepted">● <?= $total ?> Volunteer(s) Found</span>
</div>

<!-- Single Unified Search Bar + Quick Filters -->
<form method="get" class="dir-search-card">
  <div class="unified-search-bar">
    <div class="search-input-wrap">
      <i class="fas fa-magnifying-glass"></i>
      <input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Search by volunteer name, Volunteer ID, skill, training title, email, program, or student number...">
    </div>
    <button class="btn" type="submit"><i class="fas fa-search"></i> Search</button>
    <?php if (array_filter($f)): ?>
      <a class="btn btn-outline" href="/admin/directory.php">Reset</a>
    <?php endif; ?>
  </div>

  <div class="filter-pills-row">
    <div><label for="type" style="margin-top:0">Volunteer Type</label><select id="type" name="type" onchange="this.form.submit()"><option value="">All Types</option><option value="student"<?= sel($f['type'], 'student') ?>>Student</option><option value="non_teaching"<?= sel($f['type'], 'non_teaching') ?>>Non-Teaching</option></select></div>
    <div><label for="college" style="margin-top:0">College</label><select id="college" name="college" onchange="this.form.submit()"><option value="">All Colleges</option><?php foreach ($colleges as $c) echo '<option value="' . (int)$c['college_id'] . '"' . sel($f['college'], (string)$c['college_id']) . '>' . e($c['college_code']) . '</option>'; ?></select></div>
    <div><label for="program" style="margin-top:0">Program</label><select id="program" name="program" onchange="this.form.submit()"><option value="">All Programs</option><?php foreach ($programs as $c) echo '<option value="' . (int)$c['program_id'] . '"' . sel($f['program'], (string)$c['program_id']) . '>' . e($c['program_name']) . '</option>'; ?></select></div>
    <div><label for="year" style="margin-top:0">Year Level</label><select id="year" name="year" onchange="this.form.submit()"><option value="">All Years</option><?php for ($i = 1; $i <= 5; $i++) echo '<option value="' . $i . '"' . sel($f['year'], (string)$i) . '>Year ' . $i . '</option>'; ?></select></div>
    <div><label for="skill" style="margin-top:0">Skill / Expertise</label><select id="skill" name="skill" onchange="this.form.submit()"><option value="">All Skills</option><?php foreach ($skills as $c) echo '<option value="' . (int)$c['skill_id'] . '"' . sel($f['skill'], (string)$c['skill_id']) . '>' . e($c['skill_name']) . '</option>'; ?></select></div>
    <div><label for="active" style="margin-top:0">Standing</label><select id="active" name="active" onchange="this.form.submit()"><option value="">All</option><option value="active"<?= sel($f['active'], 'active') ?>>Active</option><option value="inactive"<?= sel($f['active'], 'inactive') ?>>Inactive</option></select></div>
    <div><label for="participation" style="margin-top:0">Activity Participation</label><select id="participation" name="participation" onchange="this.form.submit()"><option value="">Any</option><option value="yes"<?= sel($f['participation'], 'yes') ?>>Joined Activities</option><option value="no"<?= sel($f['participation'], 'no') ?>>No Activities Yet</option></select></div>
  </div>
</form>

<!-- Clickable Card-Based Volunteer Directory Grid -->
<div class="vol-cards-grid">
<?php foreach ($rows as $r):
    $vid = (int)$r['volunteer_id'];
    $vSkills = $skillsByVol[$vid] ?? [];
    $detailUrl = '/admin/volunteer.php?id=' . $vid;
?>
  <a href="<?= e($detailUrl) ?>" class="vol-profile-card">
    <div class="vpc-cover" style="<?= e(vol_cover_style($r)) ?>">
      <span class="chip" style="background:rgba(0,0,0,0.48);color:#fff;border:1px solid rgba(255,255,255,0.28)"><?= e($r['volunteer_code']) ?></span>
      <?= status_chip($r['active_status']) ?>
    </div>

    <div class="vpc-body">
      <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:.5rem">
        <?= vol_avatar_html($r, 'vpc-avatar') ?>
        <span class="chip" style="background:var(--gold-100);color:var(--gold-800)">
          <?= $r['volunteer_type'] === 'student' ? 'Student' . ($r['year_level'] ? ' &bull; Year ' . (int)$r['year_level'] : '') : 'Non-Teaching' ?>
        </span>
      </div>

      <div class="vpc-name"><?= e(full_name($r)) ?></div>
      <div class="hint" style="font-size:.78rem">
        <?= $r['volunteer_type'] === 'student' ? e($r['program_name'] ?: $r['college_name']) : e(($r['designation'] ?: 'Staff') . ($r['office_unit'] ? ' &bull; ' . $r['office_unit'] : '')) ?>
      </div>

      <div class="vpc-meta">
        <div><span>College</span><strong><?= e($r['college_code']) ?></strong></div>
        <div><span>Contact</span><strong><?= e($r['contact_number']) ?></strong></div>
        <div><span>Email</span><strong title="<?= e($r['email']) ?>"><?= e($r['email']) ?></strong></div>
        <div><span><?= $r['volunteer_type'] === 'student' ? 'Student No.' : 'Office' ?></span><strong><?= e($r['volunteer_type'] === 'student' ? ($r['student_number'] ?: '-') : ($r['office_unit'] ?: '-')) ?></strong></div>
      </div>

      <div style="margin-top:auto">
        <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin-bottom:.35rem">Skills &amp; Competencies (<?= count($vSkills) ?>)</div>
        <div style="display:flex;flex-wrap:wrap;gap:.3rem">
          <?php foreach (array_slice($vSkills, 0, 4) as $sk): ?>
            <span class="chip <?= $sk['verification_status'] === 'verified' ? 'chip-accepted' : 'chip-pending' ?>" style="font-size:.65rem"><?= e($sk['skill_name']) ?></span>
          <?php endforeach; if (count($vSkills) > 4): ?>
            <span class="chip" style="font-size:.65rem">+<?= count($vSkills) - 4 ?> more</span>
          <?php endif; if (!$vSkills): ?>
            <span class="hint">No skills listed</span>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="vpc-foot">
      <span><i class="fas fa-calendar-check" style="color:var(--maroon-800)"></i> <strong><?= (int)$r['act_joined'] ?></strong> joined &bull; <strong><?= (int)$r['act_completed'] ?></strong> completed &bull; <strong><?= (int)$r['train_count'] ?></strong> trainings</span>
      <span style="color:var(--maroon-800);font-weight:700">Full Profile &rarr;</span>
    </div>
  </a>
<?php endforeach; ?>
</div>

<?php if (!$rows): ?>
  <div class="card"><p class="hint" style="margin:0">No volunteers match your search or filter criteria.</p></div>
<?php endif; ?>

<div class="pager"><?php for ($i = 1; $i <= $pages; $i++) echo $i === $page ? '<span class="cur">' . $i . '</span>' : '<a href="' . e(qs(['page' => $i])) . '">' . $i . '</a>'; ?></div>
<?php page_footer();
