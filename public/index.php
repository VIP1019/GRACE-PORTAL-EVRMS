<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/activity_lib.php';
require __DIR__ . '/../includes/activity_cards.php';
require __DIR__ . '/../includes/volunteer_lib.php';
require __DIR__ . '/../includes/upload_lib.php';
csrf_check();

$u = current_user();
if ($u && (int)$u['role_id'] === ROLE_VOLUNTEER) {
    redirect('/volunteer/dashboard.php');
}
$isAdmin = $u && in_array((int)$u['role_id'], [ROLE_COORDINATOR, ROLE_PERSONNEL], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin && ($_POST['form_action'] ?? '') === 'save_landing') {
    $uid = (int)$u['user_id'];
    $fields = [
        'landing_hero_pill'     => 120,
        'landing_hero_title'    => 250,
        'landing_hero_desc'     => 480,
        'landing_hero_badge'    => 60,
        'landing_student_title' => 120,
        'landing_student_desc'  => 300,
        'landing_staff_title'   => 120,
        'landing_staff_desc'    => 300,
    ];
    foreach ($fields as $key => $maxLen) {
        if (isset($_POST[$key])) {
            $val = mb_substr(trim((string)$_POST[$key]), 0, $maxLen);
            if ($val !== '') set_setting($key, $val, $uid);
        }
    }
    [$newHeroId, $upErr] = save_image_upload('hero_photo', $uid);
    if ($upErr) {
        flash('error', $upErr);
    } elseif ($newHeroId) {
        $oldId = (int)(site_settings()['landing_hero_file_id'] ?? 0);
        set_setting('landing_hero_file_id', (string)$newHeroId, $uid);
        if ($oldId) delete_file_asset($oldId);
    }
    audit($uid, 'update_landing', 'system_setting', null);
    flash('success', 'Landing page content and photo updated!');
    redirect('/index.php');
}

$cfg = site_settings();
$heroPhotoUrl = !empty($cfg['landing_hero_file_id'])
    ? '/media.php?id=' . (int)$cfg['landing_hero_file_id']
    : '/assets/img/ucn_hero.jpg';

$lk = lookups();
$totalVol = (int)q('SELECT COUNT(*) FROM volunteer WHERE registration_status<>"draft"')->fetchColumn();
$totalColleges = (int)q('SELECT COUNT(*) FROM college WHERE is_enabled=1')->fetchColumn();
$totalSkills = (int)q('SELECT COUNT(*) FROM skill WHERE is_active=1')->fetchColumn();
$totalPublishedActs = (int)q("SELECT COUNT(*) FROM extension_activity WHERE status IN ('open','ongoing','completed','postponed')")->fetchColumn();
// Show a concise highlight (top 3) on Home; full list & filters live on /activities.php
$missions = q(activity_card_sql(
    "x.status IN ('open','ongoing','completed','postponed')",
    "FIELD(x.status,'open','ongoing','postponed','completed'), d DESC, x.activity_id DESC",
    "LIMIT 3"
))->fetchAll();

// Top 3 volunteers preview for landing spotlight
$topVolunteers = q("
    SELECT v.volunteer_id, v.first_name, v.middle_name, v.last_name, v.suffix,
           v.photo_file_id, v.volunteer_type, c.college_code,
           (SELECT COUNT(*) FROM volunteer_assignment va WHERE va.volunteer_id=v.volunteer_id AND va.status='completed') AS completed_count,
           (SELECT COUNT(*) FROM volunteer_assignment va WHERE va.volunteer_id=v.volunteer_id AND va.status IN ('accepted','assigned','completed')) AS joined_count,
           (SELECT COUNT(*) FROM attendance att JOIN volunteer_assignment va2 ON va2.assignment_id=att.assignment_id WHERE va2.volunteer_id=v.volunteer_id AND att.status IN ('present','late')) AS attended_count,
           (SELECT COUNT(*) FROM volunteer_training vt WHERE vt.volunteer_id=v.volunteer_id AND vt.verification_status<>'rejected') AS training_count,
           (SELECT COUNT(*) FROM volunteer_skill vs WHERE vs.volunteer_id=v.volunteer_id AND vs.verification_status IN ('supported','verified')) AS vskill_count,
           (SELECT COUNT(*) FROM volunteer_skill vs2 WHERE vs2.volunteer_id=v.volunteer_id) AS allskill_count
    FROM volunteer v
    JOIN college c ON c.college_id=v.college_id
    WHERE v.registration_status='accepted' AND v.active_status='active'
")->fetchAll();
foreach ($topVolunteers as &$tv) {
    $tv['points'] = ((int)$tv['completed_count'] * 30) + ((int)$tv['attended_count'] * 15) + ((int)$tv['joined_count'] * 10) + ((int)$tv['training_count'] * 10) + ((int)$tv['vskill_count'] * 5) + ((int)$tv['allskill_count'] * 2);
}
unset($tv);
usort($topVolunteers, fn($a, $b) => [$b['points'], $b['completed_count']] <=> [$a['points'], $a['completed_count']]);
$topVolunteers = array_slice($topVolunteers, 0, 3);

// Allow safe <em> highlight inside hero title
$safeHeroTitle = preg_replace('/&lt;(\/?em)&gt;/i', '<$1>', e($cfg['landing_hero_title']));

page_header('Home');
?>
<style>
  /* HERO INVITATION — FIRST THING VISIBLE */
  .invite-hero {
    background: radial-gradient(circle at top right, #FDF6E8 0%, #FFFFFF 65%);
    border: 1px solid #E6E0D6;
    border-radius: 20px;
    padding: 2.5rem 2.6rem;
    display: grid;
    grid-template-columns: 1.12fr 0.88fr;
    gap: 2.25rem;
    align-items: center;
    margin-bottom: 1.25rem;
    box-shadow: 0 12px 32px rgba(45, 3, 11, 0.06);
  }
  .invite-pill {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    background: #FDF2F4;
    border: 1px solid #F3D5D5;
    color: var(--maroon-800);
    font-size: .74rem;
    font-weight: 800;
    padding: .34rem .85rem;
    border-radius: 999px;
    margin-bottom: .95rem;
    text-transform: uppercase;
    letter-spacing: .04em;
  }
  .invite-hero h1 {
    font-family: var(--serif);
    font-size: 2.75rem;
    line-height: 1.1;
    color: #111827;
    margin: 0 0 .9rem;
    letter-spacing: -0.01em;
  }
  .invite-hero h1 em {
    color: var(--maroon-800);
    font-style: italic;
  }
  .invite-hero p {
    color: #475467;
    font-size: 1rem;
    line-height: 1.65;
    margin: 0 0 1.4rem;
    max-width: 540px;
  }
  .invite-actions {
    display: flex;
    gap: .65rem;
    flex-wrap: wrap;
    align-items: center;
  }
  .invite-meta {
    display: flex;
    gap: 1.25rem;
    flex-wrap: wrap;
    margin-top: 1.25rem;
    padding-top: 1rem;
    border-top: 1px solid var(--line);
    font-size: .8rem;
    color: #475467;
    font-weight: 600;
  }
  .invite-meta span { display: inline-flex; align-items: center; gap: .4rem; }
  .invite-meta i { color: var(--maroon-800); }

  .invite-photo-wrap { position: relative; }
  .invite-photo {
    width: 100%;
    height: 320px;
    object-fit: cover;
    border-radius: 16px;
    box-shadow: 0 16px 36px rgba(45, 3, 11, 0.16);
    border: 4px solid #fff;
    display: block;
  }
  .invite-photo-badge {
    position: absolute;
    top: 14px;
    right: 14px;
    background: rgba(45, 3, 11, 0.88);
    backdrop-filter: blur(6px);
    color: var(--gold-400);
    border: 1px solid rgba(244, 196, 94, 0.45);
    padding: .3rem .75rem;
    border-radius: 999px;
    font-size: .7rem;
    font-weight: 800;
    letter-spacing: .05em;
    text-transform: uppercase;
  }

  /* COMPACT METRICS STRIP */
  .metrics-strip {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1rem 1.5rem;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1rem;
    margin-bottom: 2.25rem;
    box-shadow: 0 3px 12px rgba(0,0,0,0.03);
  }
  .metric-item { display: flex; align-items: center; gap: .8rem; }
  .metric-icon {
    width: 40px; height: 40px;
    border-radius: 10px;
    background: #FDF2F4;
    color: var(--maroon-800);
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
  }
  .metric-num { font-family: var(--serif); font-size: 1.45rem; font-weight: 700; line-height: 1.05; color: #111827; }
  .metric-label { font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); margin-top: .12rem; }

  /* CLEAN SECTION HEADINGS */
  .section-bar {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: 1.1rem;
  }
  .section-bar h2 { margin: 0; font-size: 1.55rem; }
  .section-bar p { margin: .2rem 0 0; color: var(--muted); font-size: .88rem; }

  /* VOLUNTEER BENEFITS GRID */
  .benefits-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(225px, 1fr));
    gap: 1rem;
    margin-bottom: 2.3rem;
  }
  .benefit-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.25rem;
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
  }
  .benefit-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(45, 3, 11, 0.07);
    border-color: var(--maroon-800);
  }
  .benefit-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    background: linear-gradient(135deg, #FDF2F4, #FEF3C7);
    color: var(--maroon-800);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    margin-bottom: .75rem;
  }
  .benefit-card h3 {
    margin: 0 0 .3rem;
    font-size: 1.02rem;
    color: #111827;
  }
  .benefit-card p {
    margin: 0;
    font-size: .84rem;
    color: #475467;
    line-height: 1.5;
  }

  /* COMPACT TOP VOLUNTEERS SPOTLIGHT */
  .top-vol-bar {
    background: linear-gradient(135deg, #FFFFFF 0%, #FDF8EE 100%);
    border: 1px solid #E6E0D6;
    border-radius: 16px;
    padding: 1.35rem 1.5rem;
    margin-bottom: 2.35rem;
  }
  .top-vol-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: .85rem;
    margin-top: 1rem;
  }
  .top-vol-mini {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .85rem 1rem;
    display: flex;
    align-items: center;
    gap: .8rem;
    color: inherit;
    transition: border-color .15s, transform .15s;
  }
  .top-vol-mini:hover {
    border-color: var(--maroon-800);
    transform: translateY(-2px);
  }
  .top-vol-pic {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
    border: 2px solid #E5A93C;
  }
  .top-vol-pic img { width: 100%; height: 100%; object-fit: cover; display: block; }

  /* COMPACT WHO CAN JOIN CARDS */
  .join-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 1.5rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 1rem;
    transition: transform .16s, box-shadow .16s, border-color .16s;
  }
  .join-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 26px rgba(45, 3, 11, 0.08);
    border-color: var(--maroon-800);
  }
  .join-card h3 { font-size: 1.22rem; margin: .35rem 0 .35rem; color: #111827; }
  .join-card p { margin: 0; color: #475467; font-size: .9rem; line-height: 1.55; }

  /* COMPACT UCN COLLEGES PILLS */
  .colleges-wrap {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: .65rem;
    margin-bottom: 2.25rem;
  }
  .college-chip {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .6rem .8rem;
    display: flex;
    align-items: center;
    gap: .65rem;
  }
  .college-code-tag {
    min-width: 46px;
    height: 32px;
    padding: 0 .4rem;
    border-radius: 7px;
    background: var(--maroon-900);
    color: var(--gold-400);
    font-weight: 800;
    font-size: .7rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .college-chip span { font-size: .8rem; font-weight: 600; color: #1F2937; line-height: 1.25; }

  /* COLLAPSED FAQ */
  .faq-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: .8rem; margin-bottom: 1.5rem; }
  details.faq-item {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .9rem 1.1rem;
  }
  details.faq-item summary {
    font-weight: 700;
    font-size: .88rem;
    color: #111827;
    cursor: pointer;
    list-style: none;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .5rem;
  }
  details.faq-item summary::after { content: '+'; font-size: 1.15rem; color: var(--maroon-800); font-weight: 800; }
  details.faq-item[open] summary::after { content: '−'; }
  details.faq-item p { margin: .55rem 0 0; color: var(--muted); font-size: .84rem; line-height: 1.5; }

  /* ADMIN LANDING PAGE EDITOR MODAL */
  .ev-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(17, 24, 39, 0.65);
    backdrop-filter: blur(4px);
    z-index: 500;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 1.25rem;
    overflow-y: auto;
  }
  .ev-modal-backdrop.open { display: flex; }
  .ev-modal {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 780px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 24px 60px rgba(0,0,0,0.3);
    border: 1px solid var(--line);
    overflow: hidden;
  }
  .ev-modal-head {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    color: #fff;
    padding: 1.1rem 1.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .ev-modal-head h2 { color: #fff; margin: 0; font-size: 1.18rem; }
  .ev-modal-close {
    width: 34px; height: 34px;
    border-radius: 8px;
    background: rgba(255,255,255,0.15);
    border: 0;
    color: #fff;
    cursor: pointer;
  }
  .ev-modal-body { padding: 1.35rem 1.5rem; overflow-y: auto; flex: 1; }
  .ev-modal-foot {
    padding: .9rem 1.5rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
    display: flex;
    justify-content: flex-end;
    gap: .5rem;
  }

  @media (max-width: 860px) {
    .invite-hero { grid-template-columns: 1fr; padding: 1.35rem 1.15rem; gap: 1.35rem; }
    .invite-hero h1 { font-size: 1.85rem; }
    .invite-hero p { font-size: .92rem; }
    .invite-actions .btn { flex: 1 1 auto; text-align: center; }
    .invite-photo { height: 210px; }
    .metrics-strip { grid-template-columns: 1fr 1fr; padding: .9rem 1rem; gap: .8rem; }
    .metric-num { font-size: 1.25rem; }
    .colleges-wrap { grid-template-columns: 1fr; }
  }
</style>

<!-- 1. VOLUNTEER INVITATION HERO (IMMEDIATELY VISIBLE) -->
<section class="invite-hero" id="outreach">
  <div>
    <div class="invite-pill">
      <i class="fas fa-bullhorn"></i> <?= e($cfg['landing_hero_pill']) ?>
    </div>
    <h1><?= $safeHeroTitle ?></h1>
    <p><?= nl2br(e($cfg['landing_hero_desc'])) ?></p>

    <div class="invite-actions">
      <?php if ($isAdmin): ?>
        <button type="button" class="btn btn-gold" onclick="document.getElementById('landingEditorModal').classList.add('open')">
          <i class="fas fa-pen-to-square"></i> Edit Page Content &amp; Photo
        </button>
        <span class="chip" style="background:#FAFBFD;color:var(--muted);border:1px solid var(--line);font-size:.76rem">
          <i class="fas fa-eye"></i> Admin Public Preview Mode
        </span>
      <?php else: ?>
        <a class="btn" href="/register.php"><i class="fas fa-user-plus"></i> Register as Volunteer</a>
        <a class="btn btn-outline" href="/activities.php"><i class="fas fa-calendar-check"></i> View Activities</a>
        <a class="btn btn-soft" href="/login.php"><i class="fas fa-right-to-bracket"></i> Sign In</a>
      <?php endif; ?>
    </div>

    <div class="invite-meta">
      <span><i class="fas fa-circle-check"></i> Open to Students &amp; Non-Teaching Personnel</span>
      <span><i class="fas fa-bolt"></i> Instant Account Activation</span>
    </div>
  </div>

  <div class="invite-photo-wrap">
    <span class="invite-photo-badge">● <?= e($cfg['landing_hero_badge']) ?></span>
    <img class="invite-photo" src="<?= e($heroPhotoUrl) ?>" alt="University of Camarines Norte Extension Volunteers">
  </div>
</section>

<!-- 2. QUICK SNAPSHOT NUMBERS -->
<section class="metrics-strip">
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-users"></i></div>
    <div><div class="metric-num"><?= $totalVol ?></div><div class="metric-label">Registered Volunteers</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-calendar-check"></i></div>
    <div><div class="metric-num"><?= $totalPublishedActs ?></div><div class="metric-label">Extension Activities</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-building-columns"></i></div>
    <div><div class="metric-num"><?= $totalColleges ?></div><div class="metric-label">UCN Colleges</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-laptop-code"></i></div>
    <div><div class="metric-num"><?= $totalSkills ?>+</div><div class="metric-label">Volunteer Skills</div></div>
  </div>
</section>

<!-- 3. BENEFITS OF VOLUNTEERING -->
<section id="benefits">
  <div class="section-bar">
    <div>
      <h2>Why Volunteer? Benefits You'll Gain</h2>
      <p>Make a real community impact while building your personal and academic credentials.</p>
    </div>
  </div>
  <div class="benefits-grid">
    <div class="benefit-card">
      <div class="benefit-icon"><i class="fas fa-certificate"></i></div>
      <h3>Official Certificates</h3>
      <p>Download verified UCN Extension certificates automatically once you complete an activity.</p>
    </div>
    <div class="benefit-card">
      <div class="benefit-icon"><i class="fas fa-briefcase"></i></div>
      <h3>Hands-On Experience</h3>
      <p>Apply your skills in real outreach projects and strengthen your resume or service portfolio.</p>
    </div>
    <div class="benefit-card">
      <div class="benefit-icon"><i class="fas fa-award"></i></div>
      <h3>Verified Skills &amp; Training</h3>
      <p>Keep an official university record of your competencies, seminars, and workshops.</p>
    </div>
    <div class="benefit-card">
      <div class="benefit-icon"><i class="fas fa-trophy"></i></div>
      <h3>Campus Recognition</h3>
      <p>Earn service points for every activity and be recognized on the Top Volunteers board.</p>
    </div>
  </div>
</section>

<!-- 4. FEATURED EXTENSION ACTIVITIES PREVIEW -->
<section id="missions" style="margin-bottom:2.3rem">
  <div class="section-bar">
    <div>
      <h2>Featured Extension Activities</h2>
      <p>A quick look at our latest community programs. Open the full directory to filter ongoing and completed activities.</p>
    </div>
    <?php if (!$isAdmin): ?>
      <div style="display:flex;gap:.5rem;align-items:center">
        <a class="btn btn-sm" href="/activities.php">View All Activities (<?= $totalPublishedActs ?>) &rarr;</a>
      </div>
    <?php endif; ?>
  </div>

  <div class="grid g3">
    <?php foreach ($missions as $m) render_activity_card($m, $isAdmin ? '/admin/activity.php?id=' . (int)$m['activity_id'] : ''); ?>
    <?php if (!$missions): ?>
      <div class="card" style="grid-column:1/-1"><p class="hint" style="margin:0">No extension activities posted yet. Check back soon!</p></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($topVolunteers): ?>
<!-- 5. TOP VOLUNTEERS SPOTLIGHT -->
<section class="top-vol-bar">
  <div class="section-bar" style="margin-bottom:0">
    <div>
      <h2 style="font-size:1.35rem"><i class="fas fa-trophy" style="color:var(--gold-500)"></i> Top Volunteers Spotlight</h2>
      <p>Recognizing our leading UCN extension volunteers this academic year.</p>
    </div>
    <a class="btn btn-sm" href="/rankings.php">View Full Rankings &rarr;</a>
  </div>
  <div class="top-vol-grid">
    <?php foreach ($topVolunteers as $idx => $tv):
        $pic = vol_avatar_url($tv);
        $rankNo = $idx + 1;
    ?>
      <a href="/rankings.php" class="top-vol-mini">
        <div class="top-vol-pic">
          <?php if ($pic): ?>
            <img src="<?= e($pic) ?>" alt="<?= e(full_name($tv)) ?>">
          <?php else: ?>
            <?= e(vol_initials($tv)) ?>
          <?php endif; ?>
        </div>
        <div style="min-width:0;flex:1">
          <div style="font-size:.7rem;font-weight:800;color:var(--maroon-800);text-transform:uppercase">#<?= $rankNo ?> Top Volunteer</div>
          <strong style="display:block;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e(ucwords(strtolower(full_name($tv)))) ?></strong>
          <div class="hint" style="font-size:.76rem"><?= e($tv['college_code']) ?> &bull; <strong><?= (int)$tv['points'] ?> pts</strong></div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- 4. WHO CAN JOIN & QUICK REGISTRATION -->
<section id="join" style="margin-bottom:2.4rem">
  <div class="section-bar">
    <div>
      <h2>Who Can Join?</h2>
      <p>Choose your role to start your volunteer registration in minutes.</p>
    </div>
  </div>

  <div class="grid g2" style="margin-bottom:1.25rem">
    <div class="join-card">
      <div>
        <span class="chip" style="background:#EEF2FF;color:#3730A3"><i class="fas fa-user-graduate"></i> Students</span>
        <h3><?= e($cfg['landing_student_title']) ?></h3>
        <p><?= e($cfg['landing_student_desc']) ?></p>
      </div>
      <?php if (!$isAdmin): ?>
        <div><a class="btn" href="/register.php?type=student" style="width:100%">Register as Student Volunteer &rarr;</a></div>
      <?php endif; ?>
    </div>

    <div class="join-card">
      <div>
        <span class="chip" style="background:#FDF2F4;color:var(--maroon-800)"><i class="fas fa-id-badge"></i> Non-Teaching Personnel</span>
        <h3><?= e($cfg['landing_staff_title']) ?></h3>
        <p><?= e($cfg['landing_staff_desc']) ?></p>
      </div>
      <?php if (!$isAdmin): ?>
        <div><a class="btn btn-soft" href="/register.php?type=non_teaching" style="width:100%">Register as Non-Teaching Personnel &rarr;</a></div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$isAdmin): ?>
  <div class="card" style="padding:1.25rem 1.4rem">
    <form action="/register.php" method="get">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem">
        <strong style="font-size:1rem;color:#111827"><i class="fas fa-bolt" style="color:var(--gold-500)"></i> Quick Start Registration</strong>
        <div style="display:flex;gap:1rem;font-size:.86rem;font-weight:600">
          <label style="margin:0;display:inline-flex;align-items:center;gap:.35rem;cursor:pointer;text-transform:none">
            <input type="radio" name="type" value="student" checked style="accent-color:var(--maroon-800)"> Student
          </label>
          <label style="margin:0;display:inline-flex;align-items:center;gap:.35rem;cursor:pointer;text-transform:none">
            <input type="radio" name="type" value="non_teaching" style="accent-color:var(--maroon-800)"> Non-Teaching Personnel
          </label>
        </div>
      </div>
      <div class="grid g3" style="align-items:end">
        <div>
          <label for="college_id" style="margin-top:0">College / Campus</label>
          <select id="college_id" name="college_id">
            <?php foreach ($lk['colleges'] as $c): ?>
              <option value="<?= (int)$c['college_id'] ?>"><?= e($c['college_code'] . ' — ' . $c['college_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="program_id" style="margin-top:0">Degree Program</label>
          <select id="program_id" name="program_id">
            <?php foreach ($lk['programs'] as $p): ?>
              <option value="<?= (int)$p['program_id'] ?>" data-college="<?= (int)$p['college_id'] ?>"><?= e($p['program_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <button type="submit" class="btn" style="width:100%">Continue to Registration &rarr;</button>
        </div>
      </div>
    </form>
  </div>
  <?php endif; ?>
</section>

<!-- 5. PARTICIPATING COLLEGES (COMPACT) -->
<section id="colleges" style="margin-bottom:2rem">
  <div class="section-bar">
    <div>
      <h2>Participating UCN Colleges</h2>
      <p>Open across all <?= $totalColleges ?> colleges and campuses of the University of Camarines Norte.</p>
    </div>
  </div>
  <div class="colleges-wrap">
    <?php foreach ($lk['colleges'] as $c): ?>
      <div class="college-chip">
        <div class="college-code-tag"><?= e($c['college_code']) ?></div>
        <span><?= e($c['college_name']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- 6. QUICK FAQ (COLLAPSED BY DEFAULT) -->
<section id="faq">
  <div class="section-bar">
    <div>
      <h2>Quick Questions</h2>
    </div>
  </div>
  <div class="faq-list">
    <details class="faq-item">
      <summary>How do I join an extension activity?</summary>
      <p>Register once and your account is activated right away. Log in, open <strong>Available Activities</strong>, and click <strong>Join Activity</strong>.</p>
    </details>
    <details class="faq-item">
      <summary>How will I receive updates?</summary>
      <p>Activity updates, role assignments, and certificate alerts appear in your portal bell icon and are automatically emailed to your Gmail.</p>
    </details>
    <details class="faq-item">
      <summary>How do I get my volunteer certificate?</summary>
      <p>Once the Extension Office marks your participation as <strong>Completed</strong>, you can download your personalized certificate from your dashboard.</p>
    </details>
  </div>
</section>

<?php if ($isAdmin): ?>
<!-- ADMIN LANDING PAGE CONTENT & PHOTO EDITOR MODAL -->
<div class="ev-modal-backdrop" id="landingEditorModal">
  <div class="ev-modal" role="dialog" aria-modal="true">
    <div class="ev-modal-head">
      <div>
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">Landing Page Editor</div>
        <h2><i class="fas fa-pen-to-square"></i> Edit Volunteer Invitation &amp; Photo</h2>
      </div>
      <button type="button" class="ev-modal-close" onclick="document.getElementById('landingEditorModal').classList.remove('open')"><i class="fas fa-xmark"></i></button>
    </div>

    <form method="post" enctype="multipart/form-data" style="display:flex;flex-direction:column;flex:1;overflow:hidden">
      <?= csrf_field() ?>
      <input type="hidden" name="form_action" value="save_landing">
      <div class="ev-modal-body">
        <h3 style="font-size:1rem;margin:0 0 .5rem;color:var(--maroon-800)"><i class="fas fa-image"></i> 1. Featured Photo</h3>
        <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem;padding:.8rem;background:#FAFBFD;border:1px solid var(--line);border-radius:12px">
          <img id="landingHeroPreview" src="<?= e($heroPhotoUrl) ?>" alt="Hero Preview" style="width:170px;height:105px;object-fit:cover;border-radius:10px;border:1px solid var(--line)">
          <div style="flex:1;min-width:220px">
            <label for="hero_photo" style="margin-top:0">Upload New Hero Photo (JPG, PNG, WEBP up to 5 MB)</label>
            <input type="file" id="hero_photo" name="hero_photo" accept="image/jpeg,image/png,image/webp">
          </div>
        </div>

        <h3 style="font-size:1rem;margin:1rem 0 .5rem;color:var(--maroon-800)"><i class="fas fa-heading"></i> 2. Volunteer Invitation Headline</h3>
        <div class="grid g2">
          <div>
            <label>Eyebrow Label</label>
            <input type="text" name="landing_hero_pill" value="<?= e($cfg['landing_hero_pill']) ?>" maxlength="120">
          </div>
          <div>
            <label>Photo Corner Badge</label>
            <input type="text" name="landing_hero_badge" value="<?= e($cfg['landing_hero_badge']) ?>" maxlength="60">
          </div>
        </div>

        <label>Main Headline (wrap italic words in &lt;em&gt;...&lt;/em&gt;)</label>
        <input type="text" name="landing_hero_title" value="<?= e($cfg['landing_hero_title']) ?>" maxlength="250">

        <label>Short Invitation Message</label>
        <textarea name="landing_hero_desc" rows="2" maxlength="480"><?= e($cfg['landing_hero_desc']) ?></textarea>

        <h3 style="font-size:1rem;margin:1rem 0 .5rem;color:var(--maroon-800)"><i class="fas fa-users"></i> 3. Who Can Join Cards</h3>
        <div class="grid g2">
          <div>
            <label>Student Card Title</label>
            <input type="text" name="landing_student_title" value="<?= e($cfg['landing_student_title']) ?>" maxlength="120">
            <label>Student Card Description</label>
            <textarea name="landing_student_desc" rows="2" maxlength="300"><?= e($cfg['landing_student_desc']) ?></textarea>
          </div>
          <div>
            <label>Personnel Card Title</label>
            <input type="text" name="landing_staff_title" value="<?= e($cfg['landing_staff_title']) ?>" maxlength="120">
            <label>Personnel Card Description</label>
            <textarea name="landing_staff_desc" rows="2" maxlength="300"><?= e($cfg['landing_staff_desc']) ?></textarea>
          </div>
        </div>
      </div>

      <div class="ev-modal-foot">
        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('landingEditorModal').classList.remove('open')">Cancel</button>
        <button type="submit" class="btn btn-sm"><i class="fas fa-floppy-disk"></i> Save Changes</button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('hero_photo').addEventListener('change', function () {
  var f = this.files[0];
  if (f && f.type.indexOf('image/') === 0) document.getElementById('landingHeroPreview').src = URL.createObjectURL(f);
});
document.getElementById('landingEditorModal').addEventListener('click', function (e) {
  if (e.target === this) this.classList.remove('open');
});
</script>
<?php endif; ?>

<script src="/assets/js/app.js"></script>
<?php page_footer();
