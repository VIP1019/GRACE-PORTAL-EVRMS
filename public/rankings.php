<?php
require __DIR__ . '/../includes/bootstrap.php';

$colleges = q('SELECT college_id, college_code, college_name FROM college WHERE is_enabled=1 ORDER BY college_code')->fetchAll();

// Fetch active, accepted volunteers with service metrics
$rows = q("
    SELECT
        v.volunteer_id,
        v.volunteer_code,
        v.first_name,
        v.middle_name,
        v.last_name,
        v.suffix,
        v.photo_file_id,
        v.cover_file_id,
        v.volunteer_type,
        v.year_level,
        v.designation,
        v.office_unit,
        v.college_id,
        c.college_code,
        c.college_name,
        p.program_name,
        (SELECT COUNT(*) FROM volunteer_assignment va
         WHERE va.volunteer_id = v.volunteer_id AND va.status = 'completed') AS completed_count,
        (SELECT COUNT(*) FROM volunteer_assignment va
         WHERE va.volunteer_id = v.volunteer_id AND va.status IN ('accepted','assigned','completed')) AS active_joined_count,
        (SELECT COUNT(*) FROM attendance att
         JOIN volunteer_assignment va2 ON va2.assignment_id = att.assignment_id
         WHERE va2.volunteer_id = v.volunteer_id AND att.status IN ('present','late')) AS attended_count,
        (SELECT COUNT(*) FROM volunteer_training vt
         WHERE vt.volunteer_id = v.volunteer_id AND vt.verification_status <> 'rejected') AS training_count,
        (SELECT COUNT(*) FROM volunteer_skill vs
         WHERE vs.volunteer_id = v.volunteer_id AND vs.verification_status IN ('supported','verified')) AS verified_skill_count,
        (SELECT COUNT(*) FROM volunteer_skill vs2
         WHERE vs2.volunteer_id = v.volunteer_id) AS total_skill_count
    FROM volunteer v
    JOIN college c ON c.college_id = v.college_id
    LEFT JOIN program p ON p.program_id = v.program_id
    WHERE v.registration_status = 'accepted' AND v.active_status = 'active'
")->fetchAll();

// Fetch volunteer skills and recent activity titles in bulk for the interactive profile modal (privacy-safe)
$skillsByVol = [];
foreach (q("SELECT vs.volunteer_id, s.skill_name, vs.verification_status, vs.proficiency
            FROM volunteer_skill vs
            JOIN skill s ON s.skill_id = vs.skill_id
            ORDER BY FIELD(vs.verification_status,'verified','supported','claimed'), s.skill_name")->fetchAll() as $sk) {
    $skillsByVol[(int)$sk['volunteer_id']][] = [
        'name' => $sk['skill_name'],
        'status' => $sk['verification_status'],
        'proficiency' => $sk['proficiency'],
    ];
}

$actsByVol = [];
foreach (q("SELECT va.volunteer_id, x.title,
                   (SELECT MIN(s.session_date) FROM activity_session s WHERE s.activity_id = x.activity_id) AS act_date,
                   va.assigned_role, va.status
            FROM volunteer_assignment va
            JOIN extension_activity x ON x.activity_id = va.activity_id
            WHERE va.status IN ('completed','accepted','assigned')
            ORDER BY va.assigned_at DESC")->fetchAll() as $ac) {
    $vid = (int)$ac['volunteer_id'];
    if (count($actsByVol[$vid] ?? []) < 5) {
        $actsByVol[$vid][] = [
            'title' => $ac['title'],
            'date' => $ac['act_date'] ? date('M j, Y', strtotime($ac['act_date'])) : 'Scheduled',
            'role' => $ac['assigned_role'] ?: 'Volunteer',
            'status' => $ac['status'],
        ];
    }
}

$ranked = [];
foreach ($rows as $r) {
    $vid = (int)$r['volunteer_id'];
    $completed = (int)$r['completed_count'];
    $joined = (int)$r['active_joined_count'];
    $attended = (int)$r['attended_count'];
    $trainings = (int)$r['training_count'];
    $vSkills = (int)$r['verified_skill_count'];
    $allSkills = (int)$r['total_skill_count'];

    // Transparent, balanced service score
    $points = ($completed * 30) + ($attended * 15) + ($joined * 10) + ($trainings * 10) + ($vSkills * 5) + ($allSkills * 2);

    $name = ucwords(strtolower(full_name($r)));
    $typeLabel = $r['volunteer_type'] === 'student' ? 'Student Volunteer' : 'Non-Teaching Personnel';
    $subInfo = $r['volunteer_type'] === 'student'
        ? trim(($r['program_name'] ?: $r['college_name']) . ($r['year_level'] ? ' • Year ' . (int)$r['year_level'] : ''))
        : trim(($r['designation'] ?: 'University Personnel') . ($r['office_unit'] ? ' • ' . $r['office_unit'] : ''));

    $ranked[] = [
        'volunteer_id' => $vid,
        'volunteer_code' => $r['volunteer_code'] ?: ('VOL-' . $vid),
        'name' => $name,
        'initials' => vol_initials($r),
        'photo_url' => vol_avatar_url($r),
        'cover_url' => !empty($r['cover_file_id']) ? '/media.php?id=' . (int)$r['cover_file_id'] : null,
        'volunteer_type' => $r['volunteer_type'],
        'type_label' => $typeLabel,
        'college_id' => (int)$r['college_id'],
        'college_code' => $r['college_code'],
        'college_name' => $r['college_name'],
        'sub_info' => $subInfo,
        'completed' => $completed,
        'joined' => $joined,
        'attended' => $attended,
        'trainings' => $trainings,
        'verified_skills' => $vSkills,
        'total_skills' => $allSkills,
        'points' => $points,
        'skills' => $skillsByVol[$vid] ?? [],
        'activities' => $actsByVol[$vid] ?? [],
    ];
}

usort($ranked, function ($a, $b) {
    return [$b['points'], $b['completed'], $b['attended'], $b['trainings'], $a['name']]
       <=> [$a['points'], $a['completed'], $a['attended'], $a['trainings'], $b['name']];
});

$maxPoints = $ranked ? max(1, (int)$ranked[0]['points']) : 1;
foreach ($ranked as $idx => &$item) {
    $item['rank'] = $idx + 1;
}
unset($item);

$topThree = array_slice($ranked, 0, 3);
// Arrange podium order visually on desktop: #2, #1, #3 when 3 exist
$podiumOrder = count($topThree) === 3 ? [$topThree[1], $topThree[0], $topThree[2]] : $topThree;

page_header('Top Volunteers');
?>
<style>
  .rank-hero {
    background: linear-gradient(135deg, #FFFFFF 0%, #FDF8EE 100%);
    border: 1px solid #E6E0D6;
    border-radius: 18px;
    padding: 1.75rem 2rem;
    margin-bottom: 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1.25rem;
    box-shadow: 0 8px 24px rgba(45, 3, 11, 0.05);
  }
  .rank-eyebrow {
    font-size: .72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .1em;
    color: var(--maroon-800);
    margin-bottom: .3rem;
  }
  .rank-hero h1 {
    margin: 0 0 .3rem;
    font-size: 2rem;
    color: #111827;
  }
  .rank-hero p {
    margin: 0;
    color: #475467;
    max-width: 600px;
    font-size: .92rem;
  }
  .score-key {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .6rem .95rem;
    font-size: .78rem;
    color: #475467;
  }
  .score-key summary {
    font-weight: 700;
    color: var(--maroon-800);
    cursor: pointer;
    list-style: none;
    display: flex;
    align-items: center;
    gap: .4rem;
  }
  .score-key ul {
    margin: .55rem 0 0;
    padding-left: 1.1rem;
    line-height: 1.6;
  }

  /* PODIUM TOP 3 */
  .podium-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1.15rem;
    align-items: end;
    margin-bottom: 1.75rem;
  }
  .podium-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 1.45rem 1.25rem 1.3rem;
    text-align: center;
    position: relative;
    cursor: pointer;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    box-shadow: 0 4px 14px rgba(17, 24, 39, 0.04);
  }
  .podium-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 14px 30px rgba(45, 3, 11, 0.1);
    border-color: var(--maroon-800);
  }
  .podium-card.rank-1 {
    border: 1.5px solid #E5A93C;
    background: linear-gradient(180deg, #FFFDF8 0%, #FFFFFF 55%);
    padding-top: 1.75rem;
    box-shadow: 0 10px 28px rgba(229, 169, 60, 0.16);
  }
  .podium-ribbon {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    font-size: .7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    padding: .24rem .7rem;
    border-radius: 999px;
    margin-bottom: .9rem;
  }
  .ribbon-1 { background: #FEF3C7; color: #92400E; border: 1px solid #F59E0B; }
  .ribbon-2 { background: #F1F5F9; color: #334155; border: 1px solid #CBD5E1; }
  .ribbon-3 { background: #FFEDD5; color: #9A3412; border: 1px solid #FDBA74; }

  .podium-avatar {
    width: 84px;
    height: 84px;
    border-radius: 50%;
    margin: 0 auto .85rem;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-family: var(--serif);
    font-size: 1.7rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 3px solid #E4E7EF;
    box-shadow: 0 6px 16px rgba(45, 3, 11, 0.12);
  }
  .podium-card.rank-1 .podium-avatar {
    width: 96px;
    height: 96px;
    border-color: #E5A93C;
  }
  .podium-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  .podium-name {
    font-family: var(--serif);
    font-size: 1.2rem;
    font-weight: 700;
    color: #111827;
    margin: 0 0 .25rem;
  }
  .podium-sub {
    font-size: .78rem;
    color: var(--muted);
    margin-bottom: .95rem;
  }
  .podium-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: .4rem;
    padding-top: .85rem;
    border-top: 1px solid var(--line);
  }
  .podium-stat strong {
    display: block;
    font-size: 1.05rem;
    color: #111827;
  }
  .podium-card.rank-1 .podium-stat.pts strong { color: var(--maroon-800); }
  .podium-stat span {
    font-size: .66rem;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--muted);
    font-weight: 700;
  }

  /* FILTER TOOLBAR */
  .rank-toolbar {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: .9rem 1.15rem;
    margin-bottom: 1.15rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .75rem;
  }
  .rank-filter-group {
    display: flex;
    align-items: center;
    gap: .55rem;
    flex-wrap: wrap;
    flex: 1;
  }
  .rank-filter-group input,
  .rank-filter-group select {
    width: auto;
    min-width: 170px;
    margin: 0;
    padding: .5rem .75rem;
    font-size: .84rem;
  }
  .type-tabs {
    display: inline-flex;
    background: #F4F6FB;
    border-radius: 9px;
    padding: 3px;
    gap: 2px;
  }
  .type-tab {
    border: 0;
    background: transparent;
    color: #475467;
    font-size: .78rem;
    font-weight: 700;
    padding: .42rem .75rem;
    border-radius: 7px;
    cursor: pointer;
    transition: all .15s;
  }
  .type-tab.active {
    background: #fff;
    color: var(--maroon-800);
    box-shadow: 0 1px 4px rgba(0,0,0,0.08);
  }

  /* LEADERBOARD TABLE */
  .rank-table-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 16px rgba(17, 24, 39, 0.03);
  }
  .rank-table {
    width: 100%;
    border-collapse: collapse;
  }
  .rank-table th {
    background: #FAFBFD;
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--muted);
    padding: .85rem 1rem;
    text-align: left;
    border-bottom: 1px solid var(--line);
  }
  .rank-table td {
    padding: .85rem 1rem;
    border-bottom: 1px solid #F1F3F8;
    vertical-align: middle;
  }
  .rank-row {
    cursor: pointer;
    transition: background .14s;
  }
  .rank-row:hover { background: #FDF9F9; }
  .rank-num {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    font-weight: 800;
    font-size: .82rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #F3F4F6;
    color: #374151;
  }
  .rank-num.r1 { background: #FEF3C7; color: #92400E; }
  .rank-num.r2 { background: #E2E8F0; color: #334155; }
  .rank-num.r3 { background: #FFEDD5; color: #9A3412; }

  .vol-cell {
    display: flex;
    align-items: center;
    gap: .75rem;
  }
  .vol-thumb {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-weight: 700;
    font-size: .9rem;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
    border: 2px solid #EAECEF;
  }
  .vol-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .pts-bar-wrap {
    display: flex;
    align-items: center;
    gap: .6rem;
    min-width: 130px;
  }
  .pts-track {
    flex: 1;
    height: 7px;
    background: #EEF1F6;
    border-radius: 99px;
    overflow: hidden;
  }
  .pts-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--maroon-800), var(--gold-500));
    border-radius: 99px;
  }

  /* INTERACTIVE PROFILE MODAL */
  .rk-modal-bg {
    position: fixed;
    inset: 0;
    background: rgba(17, 24, 39, 0.6);
    backdrop-filter: blur(4px);
    z-index: 500;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 1rem;
  }
  .rk-modal-bg.open { display: flex; }
  .rk-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 540px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 24px 54px rgba(0, 0, 0, 0.28);
    border: 1px solid var(--line);
    position: relative;
  }
  .rk-modal-cover {
    height: 108px;
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    background-size: cover;
    background-position: center;
    position: relative;
  }
  .rk-modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 0;
    background: rgba(0, 0, 0, 0.35);
    color: #fff;
    cursor: pointer;
    font-size: .95rem;
  }
  .rk-modal-body {
    padding: 0 1.5rem 1.5rem;
  }
  .rk-modal-avatar {
    width: 88px;
    height: 88px;
    border-radius: 50%;
    border: 4px solid #fff;
    margin-top: -44px;
    position: relative;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-family: var(--serif);
    font-size: 1.7rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    box-shadow: 0 8px 20px rgba(0,0,0,0.16);
  }
  .rk-modal-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .rk-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: .55rem;
    margin: 1rem 0 1.15rem;
  }
  .rk-stat-box {
    background: #FAFBFD;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .65rem .45rem;
    text-align: center;
  }
  .rk-stat-box strong { display: block; font-size: 1.15rem; color: var(--maroon-800); }
  .rk-stat-box span { font-size: .66rem; text-transform: uppercase; font-weight: 700; color: var(--muted); }
  .rk-tags { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .45rem; }
  .rk-tag {
    font-size: .74rem;
    font-weight: 600;
    padding: .24rem .6rem;
    border-radius: 999px;
    background: #F4F6FB;
    color: #344054;
    border: 1px solid var(--line);
  }
  .rk-tag.verified { background: #ECFDF5; color: #065F46; border-color: #A7F3D0; }
  .rk-tag.supported { background: #EFF6FF; color: #1D4ED8; border-color: #BFDBFE; }

  @media (max-width: 760px) {
    .rank-hero { padding: 1.25rem 1.15rem; }
    .rank-hero h1 { font-size: 1.55rem; }
    .rank-toolbar { flex-direction: column; align-items: stretch; padding: .85rem; }
    .rank-filter-group { flex-direction: column; align-items: stretch; }
    .rank-filter-group input, .rank-filter-group select { width: 100%; min-width: 0; }
    .type-tabs { width: 100%; display: grid; grid-template-columns: repeat(3, 1fr); }
    .rk-stat-grid { grid-template-columns: 1fr 1fr; }
    .pts-bar-wrap { min-width: 90px; }
    .pts-track { display: none; }
    .rank-table th, .rank-table td { padding: .65rem .55rem; font-size: .8rem; }
    .rank-table th:nth-child(4), .rank-table td:nth-child(4),
    .rank-table th:nth-child(5), .rank-table td:nth-child(5),
    .rank-table th:nth-child(7), .rank-table td:nth-child(7) { display: none; }
  }
</style>

<!-- Header -->
<section class="rank-hero">
  <div>
    <div class="rank-eyebrow"><i class="fas fa-award"></i> University of Camarines Norte • Extension Office</div>
    <h1>Top Extension Volunteers</h1>
    <p>Recognizing our most active student and non-teaching personnel volunteers based on completed activities, attendance, trainings, and verified skills.</p>
  </div>
  <details class="score-key">
    <summary><i class="fas fa-circle-info"></i> How Service Points Work</summary>
    <ul>
      <li><strong>+30 pts</strong> per Completed Activity</li>
      <li><strong>+15 pts</strong> per Attended Session</li>
      <li><strong>+10 pts</strong> per Active Activity Joined</li>
      <li><strong>+10 pts</strong> per Recorded Training</li>
      <li><strong>+5 pts</strong> per Verified/Supported Skill</li>
    </ul>
  </details>
</section>

<?php if ($podiumOrder): ?>
<!-- Top 3 Spotlight Cards -->
<section class="podium-grid">
  <?php foreach ($podiumOrder as $v):
      $rk = (int)$v['rank'];
      $medalLabel = $rk === 1 ? 'Top Volunteer • #1' : ($rk === 2 ? '2nd Place • #2' : '3rd Place • #3');
      $medalIcon = $rk === 1 ? 'fa-crown' : 'fa-medal';
  ?>
    <article class="podium-card rank-<?= $rk ?>" onclick="openVolunteerModal(<?= (int)$v['volunteer_id'] ?>)" role="button" tabindex="0">
      <div class="podium-ribbon ribbon-<?= $rk ?>">
        <i class="fas <?= $medalIcon ?>"></i> <?= $medalLabel ?>
      </div>
      <div class="podium-avatar">
        <?php if ($v['photo_url']): ?>
          <img src="<?= e($v['photo_url']) ?>" alt="<?= e($v['name']) ?>">
        <?php else: ?>
          <?= e($v['initials']) ?>
        <?php endif; ?>
      </div>
      <h2 class="podium-name"><?= e($v['name']) ?></h2>
      <div class="podium-sub">
        <span class="chip" style="background:#FDF2F4;color:var(--maroon-800);margin-right:.25rem"><?= e($v['college_code']) ?></span>
        <?= e($v['type_label']) ?>
      </div>
      <div class="podium-stats">
        <div class="podium-stat"><strong><?= (int)$v['completed'] ?></strong><span>Completed</span></div>
        <div class="podium-stat"><strong><?= (int)$v['attended'] ?></strong><span>Sessions</span></div>
        <div class="podium-stat pts"><strong><?= (int)$v['points'] ?></strong><span>Points</span></div>
      </div>
    </article>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- Interactive Filter Toolbar -->
<section class="rank-toolbar">
  <div class="rank-filter-group">
    <input type="search" id="rkSearch" placeholder="Search volunteer name..." aria-label="Search volunteer name">
    <select id="rkCollege" aria-label="Filter by college">
      <option value="">All UCN Colleges</option>
      <?php foreach ($colleges as $c): ?>
        <option value="<?= e($c['college_code']) ?>"><?= e($c['college_code'] . ' — ' . $c['college_name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select id="rkSort" aria-label="Sort rankings">
      <option value="points">Sort: Highest Points</option>
      <option value="completed">Sort: Most Completed</option>
      <option value="attended">Sort: Most Sessions</option>
      <option value="trainings">Sort: Most Trainings</option>
    </select>
  </div>
  <div class="type-tabs" role="tablist">
    <button type="button" class="type-tab active" data-type="">All</button>
    <button type="button" class="type-tab" data-type="student">Students</button>
    <button type="button" class="type-tab" data-type="non_teaching">Non-Teaching</button>
  </div>
</section>

<!-- Ranked Leaderboard Table -->
<section class="rank-table-card">
  <div style="overflow-x:auto">
    <table class="rank-table">
      <thead>
        <tr>
          <th style="width:72px">Rank</th>
          <th>Volunteer</th>
          <th>College &amp; Role</th>
          <th>Completed</th>
          <th>Sessions</th>
          <th>Service Points</th>
          <th style="width:105px"></th>
        </tr>
      </thead>
      <tbody id="rkTableBody">
        <?php if (!$ranked): ?>
          <tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--muted)">No active volunteers registered yet. Be the first to <a href="/register.php"><strong>register as a volunteer</strong></a>!</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Interactive Volunteer Recognition Modal -->
<div class="rk-modal-bg" id="rkModal">
  <div class="rk-modal" role="dialog" aria-modal="true" aria-labelledby="rkModalName">
    <div class="rk-modal-cover" id="rkModalCover">
      <button type="button" class="rk-modal-close" onclick="closeVolunteerModal()" aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="rk-modal-body">
      <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
        <div class="rk-modal-avatar" id="rkModalAvatar"></div>
        <span class="chip" id="rkModalRankChip" style="background:#FEF3C7;color:#92400E;font-weight:800"></span>
      </div>
      <h2 id="rkModalName" style="margin:.7rem 0 .15rem;font-size:1.45rem;color:#111827"></h2>
      <div id="rkModalSub" class="hint" style="margin:0"></div>

      <div class="rk-stat-grid">
        <div class="rk-stat-box"><strong id="rkStatPts">0</strong><span>Points</span></div>
        <div class="rk-stat-box"><strong id="rkStatComp">0</strong><span>Completed</span></div>
        <div class="rk-stat-box"><strong id="rkStatAtt">0</strong><span>Sessions</span></div>
        <div class="rk-stat-box"><strong id="rkStatTr">0</strong><span>Trainings</span></div>
      </div>

      <div id="rkModalSkillsWrap" style="margin-bottom:1rem">
        <strong style="font-size:.82rem;color:#111827;text-transform:uppercase;letter-spacing:.05em">Recorded Skills</strong>
        <div class="rk-tags" id="rkModalSkills"></div>
      </div>

      <div id="rkModalActsWrap">
        <strong style="font-size:.82rem;color:#111827;text-transform:uppercase;letter-spacing:.05em">Recent Extension Activities</strong>
        <div id="rkModalActs" style="margin-top:.45rem;display:flex;flex-direction:column;gap:.45rem"></div>
      </div>
    </div>
  </div>
</div>

<script>
const VOLUNTEERS = <?= json_encode($ranked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const MAX_POINTS = <?= (int)$maxPoints ?>;
let activeType = '';

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s == null ? '' : String(s);
  return d.innerHTML;
}

function renderTable() {
  const q = (document.getElementById('rkSearch').value || '').trim().toLowerCase();
  const col = document.getElementById('rkCollege').value;
  const sortBy = document.getElementById('rkSort').value;

  let list = VOLUNTEERS.filter(v => {
    if (activeType && v.volunteer_type !== activeType) return false;
    if (col && v.college_code !== col) return false;
    if (q && !(v.name.toLowerCase().includes(q) || v.college_code.toLowerCase().includes(q) || v.volunteer_code.toLowerCase().includes(q))) return false;
    return true;
  });

  list.sort((a, b) => (b[sortBy] - a[sortBy]) || (b.points - a.points) || a.name.localeCompare(b.name));

  const tbody = document.getElementById('rkTableBody');
  if (!list.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--muted)">No volunteers match your filter.</td></tr>';
    return;
  }

  const localMax = Math.max(1, ...list.map(x => x.points));
  tbody.innerHTML = list.map((v, idx) => {
    const pos = idx + 1;
    const rankCls = pos === 1 ? 'r1' : (pos === 2 ? 'r2' : (pos === 3 ? 'r3' : ''));
    const pct = Math.max(8, Math.round((v.points / localMax) * 100));
    const avatar = v.photo_url
      ? `<img src="${esc(v.photo_url)}" alt="${esc(v.name)}">`
      : esc(v.initials);
    return `
      <tr class="rank-row" onclick="openVolunteerModal(${v.volunteer_id})">
        <td><span class="rank-num ${rankCls}">#${pos}</span></td>
        <td>
          <div class="vol-cell">
            <div class="vol-thumb">${avatar}</div>
            <div>
              <strong style="display:block;color:#111827">${esc(v.name)}</strong>
              <span class="hint" style="font-size:.75rem">${esc(v.volunteer_code)}</span>
            </div>
          </div>
        </td>
        <td>
          <span class="chip" style="background:#FDF2F4;color:var(--maroon-800)">${esc(v.college_code)}</span>
          <div class="hint" style="font-size:.76rem;margin-top:.2rem">${esc(v.type_label)}</div>
        </td>
        <td><strong>${v.completed}</strong> <span class="hint" style="font-size:.76rem">/ ${v.joined} joined</span></td>
        <td><strong>${v.attended}</strong></td>
        <td>
          <div class="pts-bar-wrap">
            <div class="pts-track"><div class="pts-fill" style="width:${pct}%"></div></div>
            <strong style="color:var(--maroon-800);min-width:46px;text-align:right">${v.points} pts</strong>
          </div>
        </td>
        <td style="text-align:right">
          <button type="button" class="btn btn-soft btn-sm" onclick="event.stopPropagation();openVolunteerModal(${v.volunteer_id})">Profile</button>
        </td>
      </tr>
    `;
  }).join('');
}

function openVolunteerModal(vid) {
  const v = VOLUNTEERS.find(x => x.volunteer_id === vid);
  if (!v) return;

  const cover = document.getElementById('rkModalCover');
  cover.style.backgroundImage = v.cover_url
    ? `linear-gradient(180deg, rgba(45,3,11,.25), rgba(45,3,11,.65)), url('${v.cover_url}')`
    : 'linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%)';

  document.getElementById('rkModalAvatar').innerHTML = v.photo_url
    ? `<img src="${esc(v.photo_url)}" alt="${esc(v.name)}">`
    : esc(v.initials);

  document.getElementById('rkModalRankChip').innerHTML = `<i class="fas fa-award"></i> Rank #${v.rank} Overall`;
  document.getElementById('rkModalName').textContent = v.name;
  document.getElementById('rkModalSub').textContent = `${v.college_code} • ${v.type_label}` + (v.sub_info ? ` — ${v.sub_info}` : '');

  document.getElementById('rkStatPts').textContent = v.points;
  document.getElementById('rkStatComp').textContent = v.completed;
  document.getElementById('rkStatAtt').textContent = v.attended;
  document.getElementById('rkStatTr').textContent = v.trainings;

  const skillsEl = document.getElementById('rkModalSkills');
  if (v.skills.length) {
    skillsEl.innerHTML = v.skills.map(s => `<span class="rk-tag ${esc(s.status)}">${esc(s.name)}</span>`).join('');
  } else {
    skillsEl.innerHTML = '<span class="hint">No skills listed yet.</span>';
  }

  const actsEl = document.getElementById('rkModalActs');
  if (v.activities.length) {
    actsEl.innerHTML = v.activities.map(a => `
      <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.5rem .7rem;border:1px solid var(--line);border-radius:9px;background:#FAFBFD;font-size:.82rem">
        <div>
          <strong style="color:#111827">${esc(a.title)}</strong>
          <div class="hint" style="font-size:.74rem">${esc(a.date)} • Role: ${esc(a.role)}</div>
        </div>
        <span class="chip chip-${esc(a.status)}">${esc(a.status)}</span>
      </div>
    `).join('');
  } else {
    actsEl.innerHTML = '<span class="hint">No completed activities recorded yet.</span>';
  }

  document.getElementById('rkModal').classList.add('open');
}

function closeVolunteerModal() {
  document.getElementById('rkModal').classList.remove('open');
}

document.getElementById('rkSearch').addEventListener('input', renderTable);
document.getElementById('rkCollege').addEventListener('change', renderTable);
document.getElementById('rkSort').addEventListener('change', renderTable);
document.querySelectorAll('.type-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.type-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    activeType = btn.dataset.type || '';
    renderTable();
  });
});
document.getElementById('rkModal').addEventListener('click', e => {
  if (e.target.id === 'rkModal') closeVolunteerModal();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeVolunteerModal();
});

if (VOLUNTEERS.length) renderTable();
</script>
<?php page_footer();
