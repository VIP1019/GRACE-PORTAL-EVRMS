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
        'landing_announce_tag'  => 60,
        'landing_announce_text' => 250,
        'landing_hero_pill'     => 120,
        'landing_hero_title'    => 250,
        'landing_hero_desc'     => 480,
        'landing_hero_badge'    => 60,
        'landing_float_title'   => 80,
        'landing_float_desc'    => 160,
        'landing_student_title' => 120,
        'landing_student_desc'  => 400,
        'landing_staff_title'   => 120,
        'landing_staff_desc'    => 400,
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
$missions = q(activity_card_sql("x.status<>'draft'", "x.activity_id DESC", "LIMIT 6"))->fetchAll();

// Allow safe <em> highlight inside hero title
$safeHeroTitle = preg_replace('/&lt;(\/?em)&gt;/i', '<$1>', e($cfg['landing_hero_title']));

page_header('University of Camarines Norte — Extension Volunteer Portal');
?>
<style>
  .announce-strip {
    background: linear-gradient(90deg, #3D040E 0%, #680D1F 55%, #4A0714 100%);
    color: #fff;
    border-radius: 12px;
    padding: .65rem 1.2rem;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    flex-wrap: wrap;
    font-size: .8rem;
    box-shadow: 0 4px 16px rgba(74, 7, 20, 0.16);
    border: 1px solid rgba(244, 196, 94, 0.25);
  }
  .announce-tag {
    background: var(--gold-500);
    color: #2D030B;
    font-weight: 800;
    font-size: .68rem;
    padding: .22rem .6rem;
    border-radius: 5px;
    text-transform: uppercase;
    letter-spacing: .06em;
  }
  .sub-nav-bar {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .6rem 1.1rem;
    margin-bottom: 1.4rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .65rem;
    box-shadow: 0 2px 10px rgba(0,0,0,0.03);
  }
  .sub-nav-links { display: flex; gap: 1.25rem; flex-wrap: wrap; font-size: .82rem; font-weight: 700; }
  .sub-nav-links a { color: #344054; display: inline-flex; align-items: center; gap: .4rem; }
  .sub-nav-links a i { color: var(--maroon-800); }
  .sub-nav-links a:hover { color: var(--maroon-800); }

  /* HERO */
  .landing-hero {
    background: radial-gradient(circle at top right, #FDF5E6 0%, #FFFFFF 60%);
    border: 1px solid #E6E0D6;
    border-radius: 20px;
    padding: 2.75rem 2.6rem;
    display: grid;
    grid-template-columns: 1.18fr 0.82fr;
    gap: 2.5rem;
    align-items: center;
    margin-bottom: 1.4rem;
    box-shadow: 0 14px 36px rgba(45, 3, 11, 0.07);
    position: relative;
    overflow: hidden;
  }
  .hero-pill {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    background: #FDF2F4;
    border: 1px solid #F3D5D5;
    color: var(--maroon-800);
    font-size: .75rem;
    font-weight: 800;
    padding: .36rem .9rem;
    border-radius: 999px;
    margin-bottom: 1.05rem;
    text-transform: uppercase;
    letter-spacing: .04em;
  }
  .landing-hero h1 {
    font-family: var(--serif);
    font-size: 2.9rem;
    line-height: 1.08;
    color: #111827;
    margin: 0 0 1.05rem;
    letter-spacing: -0.01em;
  }
  .landing-hero h1 em {
    color: var(--maroon-800);
    font-style: italic;
  }
  .landing-hero p {
    color: #475467;
    font-size: .98rem;
    line-height: 1.68;
    margin-bottom: 1.55rem;
    max-width: 570px;
  }
  .hero-checks {
    display: flex;
    gap: 1.25rem;
    flex-wrap: wrap;
    margin-top: 1.45rem;
    padding-top: 1.2rem;
    border-top: 1px solid var(--line);
    font-size: .76rem;
    color: var(--muted);
    font-weight: 700;
  }
  .hero-checks span { display: inline-flex; align-items: center; gap: .4rem; }
  .hero-checks i { color: var(--gold-500); font-size: .92rem; }

  .hero-photo-wrap { position: relative; }
  .hero-photo {
    width: 100%;
    height: 350px;
    object-fit: cover;
    border-radius: 16px;
    box-shadow: 0 20px 44px rgba(45, 3, 11, 0.2);
    border: 4px solid #fff;
  }
  .hero-live-badge {
    position: absolute;
    top: 16px;
    right: 16px;
    background: rgba(45, 3, 11, 0.86);
    backdrop-filter: blur(6px);
    color: var(--gold-400);
    border: 1px solid rgba(244, 196, 94, 0.45);
    padding: .32rem .8rem;
    border-radius: 999px;
    font-size: .7rem;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
  }
  .hero-float-card {
    position: absolute;
    bottom: -16px;
    left: -16px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: .9rem 1.15rem;
    box-shadow: 0 14px 32px rgba(0,0,0,0.14);
    display: flex;
    align-items: center;
    gap: .8rem;
    max-width: 295px;
  }
  .hero-float-icon {
    width: 44px;
    height: 44px;
    border-radius: 11px;
    background: var(--gold-100);
    color: var(--gold-800);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    flex-shrink: 0;
  }

  /* METRICS STRIP */
  .metrics-strip {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 1.3rem 1.65rem;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.15rem;
    margin-bottom: 2.5rem;
    box-shadow: 0 4px 14px rgba(0,0,0,0.03);
  }
  .metric-item { display: flex; align-items: center; gap: .9rem; }
  .metric-icon {
    width: 46px; height: 46px;
    border-radius: 12px;
    background: linear-gradient(135deg, #FDF2F4, #FCE7EB);
    color: var(--maroon-800);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem;
    flex-shrink: 0;
  }
  .metric-num { font-family: var(--serif); font-size: 1.7rem; font-weight: 700; line-height: 1.05; color: #111827; }
  .metric-label { font-size: .7rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin-top: .18rem; }

  /* SECTION HEADERS */
  .sec-head { text-align: center; margin: 2.5rem 0 1.5rem; }
  .sec-eyebrow {
    font-size: .72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .12em;
    color: var(--maroon-800);
    margin-bottom: .35rem;
  }
  .sec-head h2 { justify-content: center; font-size: 1.9rem; margin-bottom: .35rem; }
  .sec-head p { color: var(--muted); max-width: 630px; margin: 0 auto; font-size: .9rem; }

  /* PATHWAY CARDS */
  .pathway-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 1.75rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: transform .18s, box-shadow .18s, border-color .18s;
  }
  .pathway-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 32px rgba(45, 3, 11, 0.09);
    border-color: var(--maroon-800);
  }
  .pathway-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: .9rem; flex-wrap: wrap; gap: .4rem; }
  .pathway-list { list-style: none; padding: 0; margin: 1.1rem 0 1.5rem; display: flex; flex-direction: column; gap: .75rem; font-size: .86rem; color: #344054; }
  .pathway-list li { display: flex; gap: .6rem; align-items: flex-start; }
  .pathway-list i { color: var(--maroon-800); margin-top: 3px; }

  /* STEPPER ENROLLMENT */
  .stepper-bar {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    background: #F4F6FB;
    border-radius: 10px;
    padding: .75rem;
    margin-bottom: 1.35rem;
    text-align: center;
    font-size: .76rem;
    font-weight: 700;
    color: var(--muted);
  }
  .stepper-bar .step-active { color: var(--maroon-800); }
  .step-dot {
    width: 22px; height: 22px;
    border-radius: 50%;
    background: #E4E7EF;
    color: #475467;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .72rem;
    margin-right: .35rem;
  }
  .step-active .step-dot { background: var(--maroon-800); color: #fff; }

  /* UCN COLLEGES SHOWCASE */
  .college-pill-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: .9rem 1.05rem;
    display: flex;
    align-items: center;
    gap: .8rem;
    transition: border-color .15s, transform .15s, box-shadow .15s;
  }
  .college-pill-card:hover {
    border-color: var(--maroon-800);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(45, 3, 11, 0.06);
  }
  .college-code-box {
    width: 48px;
    height: 48px;
    border-radius: 11px;
    background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
    color: var(--gold-400);
    font-weight: 800;
    font-size: .73rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    letter-spacing: .03em;
  }

  /* FAQ ACCORDION */
  .faq-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1rem; }
  details.faq-item {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 1.05rem 1.25rem;
  }
  details.faq-item summary {
    font-weight: 700;
    color: #111827;
    cursor: pointer;
    list-style: none;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .5rem;
  }
  details.faq-item summary::after {
    content: '+';
    font-size: 1.2rem;
    color: var(--maroon-800);
    font-weight: 800;
  }
  details.faq-item[open] summary::after { content: '−'; }
  details.faq-item p { margin: .65rem 0 0; color: var(--muted); font-size: .86rem; }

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
    max-width: 820px;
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
  .ev-modal-head h2 { color: #fff; margin: 0; font-size: 1.2rem; }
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
    padding: .95rem 1.5rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .75rem;
  }

  @media (max-width: 860px) {
    .landing-hero { grid-template-columns: 1fr; padding: 1.65rem 1.35rem; }
    .landing-hero h1 { font-size: 2.1rem; }
    .stepper-bar { grid-template-columns: 1fr 1fr; gap: .4rem; }
  }
</style>

<!-- Institutional Announcement Strip -->
<div class="announce-strip">
  <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap">
    <span class="announce-tag"><?= e($cfg['landing_announce_tag']) ?></span>
    <span><strong><?= e($cfg['landing_announce_text']) ?></strong></span>
  </div>
  <div style="display:flex;align-items:center;gap:.9rem;font-size:.75rem;color:var(--gold-400);font-weight:600">
    <span><i class="fas fa-shield-halved"></i> CHED Compliant Unit</span>
    <?php if ($isAdmin): ?>
      <button type="button" class="btn btn-gold btn-sm" onclick="document.getElementById('landingEditorModal').classList.add('open')">
        <i class="fas fa-pen-to-square"></i> Customize Landing Page &amp; Photo
      </button>
    <?php else: ?>
      <span><i class="fas fa-bolt"></i> Instant Volunteer Activation</span>
    <?php endif; ?>
  </div>
</div>

<!-- Secondary Quick Action Bar -->
<div class="sub-nav-bar">
  <div class="sub-nav-links">
    <a href="#outreach"><i class="fas fa-compass"></i> About Outreach</a>
    <a href="#missions"><i class="fas fa-satellite-dish"></i> Active Programs (<?= count($missions) ?>)</a>
    <a href="#pathways"><i class="fas fa-route"></i> Volunteer Pathways</a>
    <a href="#enrollment"><i class="fas fa-file-signature"></i> Quick Enrollment</a>
    <a href="#colleges"><i class="fas fa-building-columns"></i> UCN Colleges (<?= $totalColleges ?>)</a>
    <a href="#faq"><i class="fas fa-circle-question"></i> FAQ</a>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($isAdmin): ?>
      <button type="button" class="btn btn-gold btn-sm" onclick="document.getElementById('landingEditorModal').classList.add('open')">
        <i class="fas fa-Sliders"></i><i class="fas fa-image"></i> Edit Page Content &amp; Hero Photo
      </button>
    <?php endif; ?>
    <?php if ($u): ?>
      <a class="btn btn-sm" href="<?= (int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/admin/dashboard.php' ?>">
        <i class="fas fa-gauge-high"></i> My Dashboard
      </a>
    <?php else: ?>
      <a class="btn btn-soft btn-sm" href="/login.php"><i class="fas fa-right-to-bracket"></i> Volunteer Login</a>
      <a class="btn btn-sm" href="/register.php"><i class="fas fa-user-plus"></i> Register Now</a>
    <?php endif; ?>
  </div>
</div>

<!-- Hero Section -->
<section class="landing-hero" id="outreach">
  <div>
    <div class="hero-pill"><i class="fas fa-circle" style="font-size:.45rem;color:var(--gold-500)"></i> <?= e($cfg['landing_hero_pill']) ?></div>
    <h1><?= $safeHeroTitle ?></h1>
    <p><?= nl2br(e($cfg['landing_hero_desc'])) ?></p>
    <div style="display:flex;gap:.75rem;flex-wrap:wrap">
      <a class="btn" href="/register.php"><i class="fas fa-id-card-clip"></i> Start Volunteer Registration</a>
      <?php if ($u): ?>
        <a class="btn btn-outline" href="<?= (int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/admin/dashboard.php' ?>"><i class="fas fa-table-columns"></i> Open My Portal</a>
      <?php else: ?>
        <a class="btn btn-outline" href="/login.php"><i class="fas fa-table-columns"></i> Access Volunteer Portal</a>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <button type="button" class="btn btn-gold" onclick="document.getElementById('landingEditorModal').classList.add('open')">
          <i class="fas fa-camera"></i> Edit Hero &amp; Photo
        </button>
      <?php endif; ?>
    </div>
    <div class="hero-checks">
      <span><i class="fas fa-certificate"></i> ISO 9001:2015 Accredited Process</span>
      <span><i class="fas fa-lock"></i> Data Privacy Act (RA 10173) Compliant</span>
      <span><i class="fas fa-medal"></i> Official UCN Extension Service Record</span>
    </div>
  </div>
  <div class="hero-photo-wrap">
    <span class="hero-live-badge">● <?= e($cfg['landing_hero_badge']) ?></span>
    <img class="hero-photo" src="<?= e($heroPhotoUrl) ?>" alt="UCN Extension Volunteers">
    <div class="hero-float-card">
      <div class="hero-float-icon"><i class="fas fa-award"></i></div>
      <div>
        <div style="font-weight:800;font-size:.84rem;color:#111827"><?= e($cfg['landing_float_title']) ?></div>
        <div style="font-size:.72rem;color:var(--muted)"><?= e($cfg['landing_float_desc']) ?></div>
      </div>
    </div>
  </div>
</section>

<!-- Live Metrics Strip -->
<section class="metrics-strip">
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-users"></i></div>
    <div><div class="metric-num"><?= $totalVol ?> <?= $totalVol === 1 ? 'Volunteer' : 'Volunteers' ?></div><div class="metric-label">Registered in UCN Roster</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-calendar-check"></i></div>
    <div><div class="metric-num"><?= count($missions) ?> Active</div><div class="metric-label">Published Extension Missions</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-building-columns"></i></div>
    <div><div class="metric-num"><?= $totalColleges ?> Colleges</div><div class="metric-label">UCN Main &amp; Satellite Campuses</div></div>
  </div>
  <div class="metric-item">
    <div class="metric-icon"><i class="fas fa-laptop-code"></i></div>
    <div><div class="metric-num"><?= $totalSkills ?>+ Skills</div><div class="metric-label">Tracked Technical Competencies</div></div>
  </div>
</section>

<!-- Recent Missions & Active Field Projects -->
<div style="display:flex;align-items:flex-end;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-bottom:1.1rem" id="missions">
  <div>
    <div class="sec-eyebrow"><i class="fas fa-satellite-dish"></i> Extension Impact &amp; Opportunities</div>
    <h2 style="margin:0;font-size:1.65rem">Recent Missions &amp; Active Field Projects</h2>
    <p class="hint" style="margin:.2rem 0 0">Click any activity card to inspect the full schedule, required skills, team lead, and confirmed participants.</p>
  </div>
  <div style="display:flex;gap:.5rem;align-items:center">
    <span class="chip chip-accepted">● <?= count($missions) ?> Mission(s) Posted</span>
    <?php if ($isAdmin): ?>
      <a class="btn btn-sm" href="/admin/create_activity.php"><i class="fas fa-plus"></i> Post New Activity</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid g3" style="margin-bottom:2.5rem">
  <?php foreach ($missions as $m) render_activity_card($m, $isAdmin ? '/admin/activity.php?id=' . (int)$m['activity_id'] : ''); ?>
  <?php if (!$missions): ?>
    <div class="card" style="grid-column:1/-1"><p class="hint" style="margin:0">No extension activities have been posted yet. New activities created by the Extension Office will appear here automatically.</p></div>
  <?php endif; ?>
</div>

<!-- Dedicated Volunteer Pathways -->
<div class="sec-head" id="pathways">
  <div class="sec-eyebrow">Institutional Cohorts</div>
  <h2>Choose Your Dedicated Volunteer Pathway</h2>
  <p>EVRMS supports two distinct volunteer categories across all University of Camarines Norte colleges and campuses.</p>
</div>

<div class="grid g2">
  <div class="pathway-card">
    <div>
      <div class="pathway-head">
        <span class="chip" style="background:#EEF2FF;color:#3730A3"><i class="fas fa-user-graduate"></i> Student Pathway</span>
        <span style="font-size:.74rem;font-weight:800;color:var(--maroon-800)">All 10 UCN Colleges &amp; Campuses</span>
      </div>
      <h3 style="font-size:1.35rem;margin:0 0 .4rem"><?= e($cfg['landing_student_title']) ?></h3>
      <p class="hint"><?= e($cfg['landing_student_desc']) ?></p>
      <ul class="pathway-list">
        <li><i class="fas fa-circle-check"></i> <div><strong>Skills &amp; Training Portfolio:</strong> Record your programming, web development, graphic design, troubleshooting, and custom skills.</div></li>
        <li><i class="fas fa-circle-check"></i> <div><strong>Smart Suitability Matching:</strong> Get matched to extension activities based on your verified skills, training background, and year level.</div></li>
        <li><i class="fas fa-circle-check"></i> <div><strong>Participation &amp; Certificates:</strong> Track your joined missions, attendance logs, and official extension certificates.</div></li>
      </ul>
    </div>
    <a class="btn" href="/register.php?type=student" style="width:100%">Register as Student Volunteer &rarr;</a>
  </div>

  <div class="pathway-card">
    <div>
      <div class="pathway-head">
        <span class="chip" style="background:#FDF2F4;color:var(--maroon-800)"><i class="fas fa-id-badge"></i> Personnel Pathway</span>
        <span style="font-size:.74rem;font-weight:800;color:var(--gold-800)">Administrative &amp; Support Staff</span>
      </div>
      <h3 style="font-size:1.35rem;margin:0 0 .4rem"><?= e($cfg['landing_staff_title']) ?></h3>
      <p class="hint"><?= e($cfg['landing_staff_desc']) ?></p>
      <ul class="pathway-list">
        <li><i class="fas fa-circle-check"></i> <div><strong>Mentorship &amp; Event Logistics:</strong> Guide student cohorts in barangay outreach, registration setups, and field coordination.</div></li>
        <li><i class="fas fa-circle-check"></i> <div><strong>Institutional Recognition:</strong> Maintain a verified record of community extension engagement and completed missions.</div></li>
        <li><i class="fas fa-circle-check"></i> <div><strong>Cross-Office Collaboration:</strong> Partner with the Extension Office to deliver impactful community programs across Camarines Norte.</div></li>
      </ul>
    </div>
    <a class="btn btn-soft" href="/register.php?type=non_teaching" style="width:100%">Register as Non-Teaching Personnel &rarr;</a>
  </div>
</div>

<!-- Interactive Step-1 Enrollment Launcher -->
<div class="sec-head" id="enrollment">
  <div class="sec-eyebrow"><span class="chip chip-pending"><i class="fas fa-pen-to-square"></i> Fast-Track Enrollment</span></div>
  <h2>Volunteer Registration Application</h2>
  <p>Select your volunteer classification, college, and degree program below to launch your pre-filled registration form.</p>
</div>

<div class="card" style="max-width:880px;margin:0 auto 2.5rem">
  <div class="stepper-bar">
    <div class="step-active"><span class="step-dot">1</span> Classification</div>
    <div><span class="step-dot">2</span> Personal Data</div>
    <div><span class="step-dot">3</span> Competencies</div>
    <div><span class="step-dot">4</span> Instant Access</div>
  </div>
  <form action="/register.php" method="get">
    <h3 style="font-size:1.08rem;margin:0 0 .25rem">Step 1: Volunteer Classification &amp; UCN Affiliation</h3>
    <p class="hint" style="margin-top:0">Choose your category and college to continue directly to Step 2.</p>
    <div class="grid g2" style="margin-bottom:1rem">
      <label style="border:1.5px solid var(--maroon-800);background:#FDF2F4;padding:.85rem 1rem;border-radius:10px;display:flex;align-items:center;gap:.65rem;cursor:pointer;text-transform:none">
        <input type="radio" name="type" value="student" checked style="accent-color:var(--maroon-800)">
        <span><strong style="display:block;color:#111827">UCN Student Volunteer</strong><small class="hint">Undergraduate or Graduate Student</small></span>
      </label>
      <label style="border:1.5px solid var(--line);background:#F9FAFB;padding:.85rem 1rem;border-radius:10px;display:flex;align-items:center;gap:.65rem;cursor:pointer;text-transform:none">
        <input type="radio" name="type" value="non_teaching" style="accent-color:var(--maroon-800)">
        <span><strong style="display:block;color:#111827">Non-Teaching Personnel Volunteer</strong><small class="hint">University administrative staff or support member</small></span>
      </label>
    </div>
    <div class="grid g3">
      <div>
        <label for="college_id">College / Campus</label>
        <select id="college_id" name="college_id">
          <?php foreach ($lk['colleges'] as $c): ?>
            <option value="<?= (int)$c['college_id'] ?>"><?= e($c['college_code'] . ' — ' . $c['college_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="program_id">Academic Degree Program</label>
        <select id="program_id" name="program_id">
          <?php foreach ($lk['programs'] as $p): ?>
            <option value="<?= (int)$p['program_id'] ?>" data-college="<?= (int)$p['college_id'] ?>"><?= e($p['program_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="year_level">Current Year Level</label>
        <select id="year_level" name="year_level">
          <option value="1">1st Year Standing</option>
          <option value="2">2nd Year Standing</option>
          <option value="3" selected>3rd Year Standing</option>
          <option value="4">4th Year Standing</option>
        </select>
      </div>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:1.15rem">
      <button type="submit" class="btn">Continue to Full Registration &rarr;</button>
    </div>
  </form>
</div>

<!-- UCN Participating Colleges & Satellite Campuses Showcase -->
<div class="sec-head" id="colleges">
  <div class="sec-eyebrow">University-Wide Coverage</div>
  <h2>Supported UCN Colleges &amp; Campuses</h2>
  <p>Open to student and non-teaching personnel volunteers across all 10 University of Camarines Norte colleges and satellite campuses.</p>
</div>

<div class="grid g2" style="margin-bottom:2.5rem">
  <?php foreach ($lk['colleges'] as $c): ?>
    <div class="college-pill-card">
      <div class="college-code-box"><?= e($c['college_code']) ?></div>
      <div>
        <strong style="display:block;color:#111827;font-size:.9rem"><?= e($c['college_name']) ?></strong>
        <span class="hint">Eligible for Extension Volunteer Registration &amp; Activity Deployment</span>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- FAQ & Accreditation Section -->
<div class="sec-head" id="faq">
  <div class="sec-eyebrow">Volunteer Guide</div>
  <h2>Frequently Asked Questions</h2>
  <p>How the EVRMS Volunteer Registration and Suitability Matching works.</p>
</div>

<div class="faq-grid" style="margin-bottom:1.5rem">
  <details class="faq-item" open>
    <summary>How do I join an extension activity?</summary>
    <p>Create your volunteer account once. Your account is activated immediately, allowing you to browse open extension activities on your dashboard and click <strong>Join Activity</strong>.</p>
  </details>
  <details class="faq-item" open>
    <summary>How are volunteers selected when slots are limited?</summary>
    <p>When an activity has a limited volunteer quota, EVRMS ranks applicants by how closely their skills match the activity's required competencies, whether they have recorded trainings in those skills, their past attendance, and student year level.</p>
  </details>
  <details class="faq-item">
    <summary>How do I upgrade my skills from Claimed to Supported/Verified?</summary>
    <p>Open the <strong>About Me</strong> tab in your portal and click <strong>Add Training Record</strong>. Linking a workshop or seminar to a skill automatically upgrades it to <em>Supported</em>, and Extension Office staff can verify it.</p>
  </details>
</div>

<?php if ($isAdmin): ?>
<!-- ===================================================================
     ADMIN INTERACTIVE LANDING PAGE CONTENT & PHOTO EDITOR MODAL
     =================================================================== -->
<div class="ev-modal-backdrop" id="landingEditorModal">
  <div class="ev-modal" role="dialog" aria-modal="true">
    <div class="ev-modal-head">
      <div>
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">CMS Landing Page Customizer</div>
        <h2><i class="fas fa-wand-magic-sparkles"></i> Edit Landing Page Content &amp; Hero Photo</h2>
      </div>
      <button type="button" class="ev-modal-close" onclick="document.getElementById('landingEditorModal').classList.remove('open')"><i class="fas fa-xmark"></i></button>
    </div>

    <form method="post" enctype="multipart/form-data" style="display:flex;flex-direction:column;flex:1;overflow:hidden">
      <?= csrf_field() ?>
      <input type="hidden" name="form_action" value="save_landing">
      <div class="ev-modal-body">
        <h3 style="font-size:1.05rem;margin:0 0 .5rem;color:var(--maroon-800)"><i class="fas fa-image"></i> 1. Hero Featured Photo &amp; Badges</h3>
        <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem;padding:.85rem;background:#FAFBFD;border:1px solid var(--line);border-radius:12px">
          <img id="landingHeroPreview" src="<?= e($heroPhotoUrl) ?>" alt="Hero Preview" style="width:180px;height:110px;object-fit:cover;border-radius:10px;border:1px solid var(--line)">
          <div style="flex:1;min-width:220px">
            <label for="hero_photo" style="margin-top:0">Upload New Hero Photo (JPG, PNG, WEBP up to 5 MB)</label>
            <input type="file" id="hero_photo" name="hero_photo" accept="image/jpeg,image/png,image/webp">
            <div class="hint">Leave blank to keep the current hero photo.</div>
          </div>
        </div>

        <div class="grid g3">
          <div>
            <label>Photo Corner Badge</label>
            <input type="text" name="landing_hero_badge" value="<?= e($cfg['landing_hero_badge']) ?>" maxlength="60">
          </div>
          <div>
            <label>Floating Card Title</label>
            <input type="text" name="landing_float_title" value="<?= e($cfg['landing_float_title']) ?>" maxlength="80">
          </div>
          <div>
            <label>Floating Card Subtitle</label>
            <input type="text" name="landing_float_desc" value="<?= e($cfg['landing_float_desc']) ?>" maxlength="160">
          </div>
        </div>

        <h3 style="font-size:1.05rem;margin:1.25rem 0 .5rem;color:var(--maroon-800)"><i class="fas fa-heading"></i> 2. Hero Headline &amp; Announcement Banner</h3>
        <div class="grid g2">
          <div>
            <label>Announcement Tag</label>
            <input type="text" name="landing_announce_tag" value="<?= e($cfg['landing_announce_tag']) ?>" maxlength="60">
          </div>
          <div>
            <label>Hero Eyebrow Pill</label>
            <input type="text" name="landing_hero_pill" value="<?= e($cfg['landing_hero_pill']) ?>" maxlength="120">
          </div>
        </div>
        <label>Top Announcement Banner Text</label>
        <input type="text" name="landing_announce_text" value="<?= e($cfg['landing_announce_text']) ?>" maxlength="250">

        <label>Main Hero Title (wrap italic words in &lt;em&gt;...&lt;/em&gt;)</label>
        <input type="text" name="landing_hero_title" value="<?= e($cfg['landing_hero_title']) ?>" maxlength="250">

        <label>Hero Description Paragraph</label>
        <textarea name="landing_hero_desc" rows="3" maxlength="480"><?= e($cfg['landing_hero_desc']) ?></textarea>

        <h3 style="font-size:1.05rem;margin:1.25rem 0 .5rem;color:var(--maroon-800)"><i class="fas fa-route"></i> 3. Volunteer Pathway Cards</h3>
        <div class="grid g2">
          <div>
            <label>Student Pathway Title</label>
            <input type="text" name="landing_student_title" value="<?= e($cfg['landing_student_title']) ?>" maxlength="120">
            <label>Student Pathway Description</label>
            <textarea name="landing_student_desc" rows="2" maxlength="400"><?= e($cfg['landing_student_desc']) ?></textarea>
          </div>
          <div>
            <label>Personnel Pathway Title</label>
            <input type="text" name="landing_staff_title" value="<?= e($cfg['landing_staff_title']) ?>" maxlength="120">
            <label>Personnel Pathway Description</label>
            <textarea name="landing_staff_desc" rows="2" maxlength="400"><?= e($cfg['landing_staff_desc']) ?></textarea>
          </div>
        </div>
      </div>

      <div class="ev-modal-foot">
        <span class="hint"><i class="fas fa-database"></i> Saved in MySQL <code>system_setting</code> table</span>
        <div style="display:flex;gap:.5rem">
          <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('landingEditorModal').classList.remove('open')">Cancel</button>
          <button type="submit" class="btn btn-sm"><i class="fas fa-floppy-disk"></i> Save Landing Page</button>
        </div>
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
