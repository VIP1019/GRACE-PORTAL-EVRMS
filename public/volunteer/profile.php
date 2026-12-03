<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/volunteer_lib.php';
require __DIR__ . '/../../includes/upload_lib.php';
csrf_check();
$u = require_volunteer();
$uid = (int)$u['user_id'];

$v = q('SELECT v.*,c.college_code,c.college_name,p.program_name FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id WHERE v.user_id=?', [$uid])->fetch();
if (!$v) exit('No volunteer record is linked to this account.');
$vid = (int)$v['volunteer_id'];
$lk = lookups();
$err = [];
$tErr = [];
$openEditModal = false;
$openTrainingModal = false;

$mine = [];
foreach (q('SELECT skill_id,proficiency,experience_notes,verification_status FROM volunteer_skill WHERE volunteer_id=?', [$vid])->fetchAll() as $r) {
    $mine[(int)$r['skill_id']] = $r;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['form_action'] ?? 'save_profile';

    if ($formAction === 'upload_avatar') {
        [$newId, $errMsg] = save_image_upload('avatar_file', $uid);
        if ($errMsg) flash('error', $errMsg);
        elseif (!$newId) flash('error', 'Please select a profile picture.');
        else {
            $oldId = $v['photo_file_id'] ? (int)$v['photo_file_id'] : null;
            q('UPDATE volunteer SET photo_file_id=? WHERE volunteer_id=?', [$newId, $vid]);
            if ($oldId) delete_file_asset($oldId);
            audit($uid, 'upload_avatar', 'volunteer', $vid);
            flash('success', 'Profile picture updated!');
        }
        redirect('/volunteer/profile.php');
    } elseif ($formAction === 'upload_cover') {
        [$newId, $errMsg] = save_image_upload('cover_file', $uid);
        if ($errMsg) flash('error', $errMsg);
        elseif (!$newId) flash('error', 'Please select a cover photo.');
        else {
            $oldId = !empty($v['cover_file_id']) ? (int)$v['cover_file_id'] : null;
            q('UPDATE volunteer SET cover_file_id=? WHERE volunteer_id=?', [$newId, $vid]);
            if ($oldId) delete_file_asset($oldId);
            audit($uid, 'upload_cover', 'volunteer', $vid);
            flash('success', 'Cover photo updated!');
        }
        redirect('/volunteer/profile.php');
    } elseif ($formAction === 'save_profile') {
        [$err, $d] = validate_volunteer($_POST, true, $lk);
        $newSkills = parse_skills($_POST, $lk);
        if (!empty($_POST['other_skill_check']) && !s_in($_POST, 'other_skill_name', 100)) {
            $err['skills'] = 'Please specify your custom skill under "Others".';
        } elseif (!$newSkills) {
            $err['skills'] = 'Select at least one skill.';
        }

        if (!$err) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                q('UPDATE volunteer SET first_name=?,middle_name=?,last_name=?,suffix=?,birth_date=?,contact_number=?,address=?,emergency_name=?,emergency_contact=?,
                   volunteer_type=?,college_id=?,program_id=?,student_number=?,year_level=?,designation=?,office_unit=? WHERE volunteer_id=?',
                  [$d['first_name'], $d['middle_name'], $d['last_name'], $d['suffix'], $d['birth_date'], $d['contact_number'], $d['address'], $d['emergency_name'], $d['emergency_contact'],
                   $d['volunteer_type'], $d['college_id'], $d['program_id'], $d['student_number'], $d['year_level'], $d['designation'], $d['office_unit'], $vid]);
                save_skills($vid, $newSkills);
                audit($uid, 'profile_update', 'volunteer', $vid);
                $pdo->commit();
                flash('success', 'Your profile and technical competencies have been updated.');
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            redirect('/volunteer/profile.php');
        }
        $v = array_merge($v, $_POST);
        $mine = $newSkills;
        $openEditModal = true;
    } elseif ($formAction === 'add_training') {
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
        $provider = mb_substr(trim((string)($_POST['provider'] ?? '')), 0, 200);
        $year = (int)($_POST['training_year'] ?? 0);
        $date = trim((string)($_POST['training_date'] ?? ''));
        $skillIds = array_map('intval', array_keys((array)($_POST['tr_skills'] ?? [])));
        $valid = array_map('intval', array_column($lk['skills'], 'skill_id'));
        $skillIds = array_values(array_intersect($skillIds, $valid));

        if ($title === '') $tErr['title'] = 'Training title is required.';
        if ($year < 1990 || $year > (int)date('Y') + 1) $tErr['training_year'] = 'Enter a valid training year.';
        if ($date !== '' && !DateTime::createFromFormat('Y-m-d', $date)) $tErr['training_date'] = 'Invalid date.';
        if (!$skillIds) $tErr['skills'] = 'Pick at least one skill this training supports.';

        if (!$tErr) {
            $pdo = db();
            $pdo->beginTransaction();
            $row = q('SELECT training_id FROM training WHERE title=? AND IFNULL(provider,"")=?', [$title, $provider])->fetch();
            if ($row) $tid = (int)$row['training_id'];
            else {
                q('INSERT INTO training (title,provider) VALUES (?,?)', [$title, $provider ?: null]);
                $tid = (int)$pdo->lastInsertId();
            }
            foreach ($skillIds as $sid) q('INSERT IGNORE INTO training_skill (training_id,skill_id) VALUES (?,?)', [$tid, $sid]);
            q('INSERT INTO volunteer_training (volunteer_id,training_id,training_date,training_year) VALUES (?,?,?,?)', [$vid, $tid, $date ?: null, $year]);
            foreach ($skillIds as $sid) {
                q('UPDATE volunteer_skill SET verification_status="supported" WHERE volunteer_id=? AND skill_id=? AND verification_status="claimed"', [$vid, $sid]);
            }
            audit($uid, 'add_training', 'volunteer', $vid, null, ['title' => $title]);
            $pdo->commit();
            flash('success', 'Training record added to your portfolio.');
            redirect('/volunteer/profile.php');
        }
        $openTrainingModal = true;
    } elseif ($formAction === 'delete_training') {
        $id = (int)($_POST['id'] ?? 0);
        q('DELETE FROM volunteer_training WHERE volunteer_training_id=? AND volunteer_id=?', [$id, $vid]);
        flash('success', 'Training record removed.');
        redirect('/volunteer/profile.php');
    } elseif ($formAction === 'edit_training') {
        $id = (int)($_POST['id'] ?? 0);
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
        $provider = mb_substr(trim((string)($_POST['provider'] ?? '')), 0, 200);
        $year = (int)($_POST['training_year'] ?? date('Y'));
        $vt = q('SELECT training_id FROM volunteer_training WHERE volunteer_training_id=? AND volunteer_id=?', [$id, $vid])->fetch();
        if ($vt && $title !== '') {
            q('UPDATE training SET title=?,provider=? WHERE training_id=?', [$title, $provider ?: null, $vt['training_id']]);
            q('UPDATE volunteer_training SET training_year=? WHERE volunteer_training_id=? AND volunteer_id=?', [$year, $id, $vid]);
            flash('success', 'Training record updated.');
        }
        redirect('/volunteer/profile.php');
    }
}

$mySkillsList = q('SELECT s.skill_name,c.category_name,vs.proficiency,vs.verification_status FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id LEFT JOIN skill_category c ON c.category_id=s.category_id WHERE vs.volunteer_id=? ORDER BY s.skill_name', [$vid])->fetchAll();
$trainings = q('SELECT vt.*,t.title,t.provider,(SELECT GROUP_CONCAT(s.skill_name SEPARATOR ", ") FROM training_skill ts JOIN skill s ON s.skill_id=ts.skill_id WHERE ts.training_id=t.training_id) sk
           FROM volunteer_training vt JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_id=? ORDER BY vt.training_year DESC', [$vid])->fetchAll();
$initials = strtoupper(substr($v['first_name'], 0, 1) . substr($v['last_name'], 0, 1));

page_header('About Me — Profile, Skills & Training', 'volunteer');
?>
<style>
  .about-hero {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 1.35rem;
    box-shadow: 0 4px 20px rgba(45, 3, 11, 0.05);
  }
  .about-cover {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    height: 96px;
    padding: .9rem 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .about-head {
    padding: 1.05rem 1.6rem 1.4rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.15rem;
    flex-wrap: wrap;
    background: #fff;
  }
  .about-avatar-wrap {
    position: relative;
    margin-top: -58px;
    z-index: 2;
    flex-shrink: 0;
  }
  .about-avatar {
    width: 92px;
    height: 92px;
    border-radius: 16px;
    background: linear-gradient(135deg, var(--maroon-700), var(--maroon-950));
    border: 4px solid #fff;
    box-shadow: 0 6px 18px rgba(0,0,0,0.16);
    color: var(--gold-400);
    font-family: var(--serif);
    font-size: 2rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(225px, 1fr));
    gap: .85rem;
    padding: 1.35rem 1.6rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
  }
  .info-box {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 11px;
    padding: .8rem 1rem;
    transition: transform .15s, box-shadow .15s;
  }
  .info-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0,0,0,0.04);
  }
  .info-box .lbl {
    font-size: .68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--muted);
    margin-bottom: .25rem;
    display: flex;
    align-items: center;
    gap: .35rem;
  }
  .info-box .lbl i { color: var(--maroon-800); }
  .info-box .val {
    font-weight: 700;
    color: #111827;
    font-size: .92rem;
    word-break: break-word;
  }

  /* Portfolio 2-Col Grid */
  .about-cols {
    display: grid;
    grid-template-columns: 1fr 1.25fr;
    gap: 1.25rem;
    align-items: start;
  }
  .skill-card {
    border: 1px solid var(--line);
    border-radius: 11px;
    padding: .85rem 1rem;
    margin-bottom: .65rem;
    background: #FAFBFD;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
  }
  .prof-bar {
    height: 5px;
    width: 90px;
    background: #E4E7EF;
    border-radius: 99px;
    overflow: hidden;
    margin-top: .3rem;
  }
  .prof-fill { height: 100%; background: var(--maroon-800); border-radius: 99px; }

  /* Interactive Modal Interface */
  .ev-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(17, 24, 39, 0.62);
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
    box-shadow: 0 24px 60px rgba(0,0,0,0.28);
    border: 1px solid var(--line);
    animation: modalPop .2s ease-out;
    overflow: hidden;
  }
  @keyframes modalPop {
    from { opacity: 0; transform: translateY(14px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }
  .ev-modal-head {
    background: linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%);
    color: #fff;
    padding: 1.1rem 1.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
  }
  .ev-modal-head h2 { color: #fff; margin: 0; font-size: 1.25rem; }
  .ev-modal-close {
    width: 34px; height: 34px;
    border-radius: 8px;
    background: rgba(255,255,255,0.14);
    border: 0;
    color: #fff;
    cursor: pointer;
    font-size: 1rem;
    display: inline-flex; align-items: center; justify-content: center;
  }
  .ev-modal-close:hover { background: rgba(255,255,255,0.25); }

  .ev-tabs {
    display: flex;
    background: #F4F6FB;
    border-bottom: 1px solid var(--line);
    padding: 0 1.25rem;
    gap: .35rem;
    overflow-x: auto;
  }
  .ev-tab-btn {
    background: none;
    border: 0;
    border-bottom: 3px solid transparent;
    padding: .75rem 1rem;
    font-family: var(--sans);
    font-size: .82rem;
    font-weight: 700;
    color: var(--muted);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    white-space: nowrap;
  }
  .ev-tab-btn.active {
    color: var(--maroon-800);
    border-bottom-color: var(--maroon-800);
    background: rgba(93, 11, 27, 0.04);
  }
  .ev-modal-body {
    padding: 1.4rem 1.5rem;
    overflow-y: auto;
    flex: 1;
  }
  .ev-tab-pane { display: none; }
  .ev-tab-pane.active { display: block; }
  .ev-modal-foot {
    padding: .95rem 1.5rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    flex-wrap: wrap;
  }

  @media (max-width: 880px) {
    .about-cols { grid-template-columns: 1fr; }
    .about-head { padding: .95rem 1rem 1.15rem; }
    .about-avatar-wrap { margin-top: -46px; }
    .about-avatar { width: 78px; height: 78px; font-size: 1.6rem; }
    .info-grid { padding: 1rem; grid-template-columns: 1fr; }
  }
</style>

<!-- Complete About Me Summary Dossier -->
<div class="about-hero">
  <div class="about-cover" style="<?= e(vol_cover_style($v)) ?>;height:130px;position:relative">
    <span class="chip" style="background:rgba(0,0,0,0.45);color:#fff;border:1px solid rgba(255,255,255,0.28)"><i class="fas fa-id-card"></i> Official Volunteer Dossier</span>
    <div style="display:flex;align-items:center;gap:.5rem">
      <form method="post" enctype="multipart/form-data" id="coverUploadForm" style="margin:0">
        <?= csrf_field() ?><input type="hidden" name="form_action" value="upload_cover">
        <input type="file" id="coverFileInput" name="cover_file" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="document.getElementById('coverUploadForm').submit()">
        <label for="coverFileInput" class="chip" style="background:rgba(0,0,0,0.55);color:#fff;border:1px solid rgba(255,255,255,0.35);cursor:pointer;margin:0;text-transform:none"><i class="fas fa-camera"></i> Change Cover Photo</label>
      </form>
      <span class="chip chip-accepted">● <?= e(strtoupper($v['active_status'])) ?></span>
    </div>
  </div>
  <div class="about-head">
    <div style="display:flex;align-items:flex-start;gap:1.1rem;flex-wrap:wrap">
      <div class="about-avatar-wrap">
        <?= vol_avatar_html($v, 'about-avatar') ?>
        <form method="post" enctype="multipart/form-data" id="avatarUploadForm" style="margin:0">
          <?= csrf_field() ?><input type="hidden" name="form_action" value="upload_avatar">
          <input type="file" id="avatarFileInput" name="avatar_file" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="document.getElementById('avatarUploadForm').submit()">
          <label for="avatarFileInput" title="Upload Profile Picture" style="position:absolute;bottom:-4px;right:-4px;width:30px;height:30px;border-radius:50%;background:var(--maroon-800);color:var(--gold-400);border:2.5px solid #fff;display:flex;align-items:center;justify-content:center;cursor:pointer;margin:0;box-shadow:0 3px 8px rgba(0,0,0,.25)">
            <i class="fas fa-camera" style="font-size:.75rem"></i>
          </label>
        </form>
      </div>
      <div>
        <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
          <span class="chip" style="background:var(--maroon-800);color:#fff"><?= $v['volunteer_type'] === 'student' ? 'STUDENT VOLUNTEER' : 'NON-TEACHING PERSONNEL' ?></span>
          <span class="chip" style="background:var(--gold-100);color:var(--gold-800)"><?= e($v['volunteer_code']) ?></span>
        </div>
        <h1 style="margin:.25rem 0 .1rem;font-size:1.75rem"><?= e(full_name($v)) ?></h1>
        <div class="hint"><?= e($v['college_code'] . ' — ' . $v['college_name']) ?></div>
      </div>
    </div>
    <div style="display:flex;gap:.55rem;flex-wrap:wrap">
      <button type="button" class="btn btn-sm" onclick="openModal('editProfileModal')"><i class="fas fa-user-pen"></i> Edit My Info &amp; Skills</button>
      <button type="button" class="btn btn-gold btn-sm" onclick="openModal('addTrainingModal')"><i class="fas fa-graduation-cap"></i> Add Training Record</button>
    </div>
  </div>

  <!-- All Information Cards -->
  <div class="info-grid">
    <div class="info-box">
      <div class="lbl"><i class="fas fa-id-badge"></i> Volunteer ID &amp; Status</div>
      <div class="val"><?= e($v['volunteer_code']) ?> &bull; <?= e(ucfirst($v['registration_status'])) ?></div>
    </div>
    <div class="info-box">
      <div class="lbl"><i class="fas fa-envelope"></i> Registered Email</div>
      <div class="val"><?= e($v['email']) ?></div>
    </div>
    <div class="info-box">
      <div class="lbl"><i class="fas fa-phone"></i> Contact Number</div>
      <div class="val"><?= e($v['contact_number']) ?></div>
    </div>
    <div class="info-box">
      <div class="lbl"><i class="fas fa-cake-candles"></i> Date of Birth</div>
      <div class="val"><?= e($v['birth_date'] ?: 'Not specified') ?></div>
    </div>
    <div class="info-box">
      <div class="lbl"><i class="fas fa-location-dot"></i> Address</div>
      <div class="val"><?= e($v['address'] ?: 'Not specified') ?></div>
    </div>
    <?php if ($v['volunteer_type'] === 'student'): ?>
      <div class="info-box">
        <div class="lbl"><i class="fas fa-graduation-cap"></i> Program &amp; Year Level</div>
        <div class="val"><?= e($v['program_name'] ?: 'CCMS') ?> &bull; Year <?= (int)$v['year_level'] ?></div>
      </div>
      <div class="info-box">
        <div class="lbl"><i class="fas fa-hashtag"></i> Student Number</div>
        <div class="val"><?= e($v['student_number'] ?: '-') ?></div>
      </div>
    <?php else: ?>
      <div class="info-box">
        <div class="lbl"><i class="fas fa-briefcase"></i> Designation &amp; Office</div>
        <div class="val"><?= e($v['designation'] ?: '-') ?> <?= $v['office_unit'] ? '(' . e($v['office_unit']) . ')' : '' ?></div>
      </div>
    <?php endif; ?>
    <div class="info-box">
      <div class="lbl"><i class="fas fa-kit-medical"></i> Emergency Contact</div>
      <div class="val"><?= e($v['emergency_name'] ?: '-') ?> (<?= e($v['emergency_contact'] ?: '-') ?>)</div>
    </div>
  </div>
</div>

<!-- Clean 2-Column Portfolio: My Technical Skills + My Training Background -->
<div class="about-cols">
  <!-- Left Column: Technical Competencies -->
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.9rem">
      <div>
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--maroon-800);border-radius:2px;display:inline-block"></span> My Skills &amp; Expertise</h2>
        <div class="hint">Competencies used for extension activity suitability matching</div>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="openModal('editProfileModal','tab-skills')"><i class="fas fa-sliders"></i> Edit Skills</button>
    </div>

    <?php foreach ($mySkillsList as $sk):
        $w = $sk['proficiency'] === 'advanced' ? 100 : ($sk['proficiency'] === 'intermediate' ? 66 : 36);
    ?>
      <div class="skill-card">
        <div style="display:flex;align-items:center;gap:.75rem">
          <div style="width:36px;height:36px;border-radius:9px;background:#FDF2F4;color:var(--maroon-800);display:flex;align-items:center;justify-content:center;font-size:.95rem">
            <i class="fas fa-laptop-code"></i>
          </div>
          <div>
            <strong style="display:block;color:#111827;font-size:.92rem"><?= e($sk['skill_name']) ?></strong>
            <div style="display:flex;align-items:center;gap:.5rem">
              <span class="hint"><?= e(ucfirst($sk['proficiency'])) ?></span>
              <div class="prof-bar"><div class="prof-fill" style="width:<?= $w ?>%"></div></div>
            </div>
          </div>
        </div>
        <?php
          $skChip = $sk['verification_status'] === 'verified'
              ? 'class="chip chip-accepted"'
              : ($sk['verification_status'] === 'supported' ? 'class="chip" style="background:#EFF6FF;color:#1D4ED8"' : 'class="chip chip-pending"');
        ?>
        <span <?= $skChip ?>>
          <?= e(ucfirst($sk['verification_status'])) ?>
        </span>
      </div>
    <?php endforeach; if (!$mySkillsList): ?>
      <p class="hint">No skills selected yet. Click <strong>Edit Skills</strong> to add your competencies.</p>
    <?php endif; ?>
  </div>

  <!-- Right Column: My Training Background -->
  <div class="card table-wrap" id="training-section">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.9rem">
      <div>
        <h2 style="margin:0"><span style="width:4px;height:18px;background:var(--gold-500);border-radius:2px;display:inline-block"></span> My Training Background</h2>
        <div class="hint">Workshops, seminars, and certifications supporting your skills</div>
      </div>
      <button type="button" class="btn btn-gold btn-sm" onclick="openModal('addTrainingModal')"><i class="fas fa-plus"></i> Add Training</button>
    </div>
    <table>
      <thead><tr><th>Title &amp; Provider</th><th>Year</th><th>Supported Skills</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($trainings as $t): ?>
        <tr>
          <td>
            <strong><?= e($t['title']) ?></strong>
            <div class="hint"><?= e($t['provider'] ?: 'Self-reported') ?><?= $t['training_date'] ? ' &bull; ' . e($t['training_date']) : '' ?></div>
          </td>
          <td><?= (int)$t['training_year'] ?></td>
          <td><?= e($t['sk'] ?: '-') ?></td>
          <td><span class="chip <?= $t['verification_status'] === 'verified' ? 'chip-accepted' : ($t['verification_status'] === 'rejected' ? 'chip-rejected' : 'chip-pending') ?>"><?= e(ucfirst($t['verification_status'])) ?></span></td>
          <td>
            <?php if ($t['verification_status'] === 'unverified'): ?>
              <form method="post" data-confirm="Remove this training record?" style="margin:0">
                <?= csrf_field() ?><input type="hidden" name="form_action" value="delete_training"><input type="hidden" name="id" value="<?= (int)$t['volunteer_training_id'] ?>">
                <button class="btn btn-outline btn-sm">Remove</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; if (!$trainings): ?>
        <tr><td colspan="5" class="hint" style="padding:1.5rem;text-align:center">No training records added yet. Click <strong>+ Add Training</strong> above to record workshops or certifications you have attended.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ===================================================================
     SEPARATE INTERACTIVE MODAL 1: EDIT MY INFO, CLASSIFICATION & SKILLS
     (Opens when clicking "Edit My Info & Skills")
     =================================================================== -->
<div class="ev-modal-backdrop<?= $openEditModal ? ' open' : '' ?>" id="editProfileModal">
  <div class="ev-modal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">
    <div class="ev-modal-head">
      <div>
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">Interactive Profile Editor</div>
        <h2 id="editModalTitle"><i class="fas fa-user-pen"></i> Edit My Information &amp; Skills</h2>
      </div>
      <button type="button" class="ev-modal-close" onclick="closeModal('editProfileModal')" aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>

    <div class="ev-tabs">
      <button type="button" class="ev-tab-btn active" data-tab="tab-personal" onclick="switchTab('tab-personal')"><i class="fas fa-user"></i> 1. Personal &amp; Contact</button>
      <button type="button" class="ev-tab-btn" data-tab="tab-class" onclick="switchTab('tab-class')"><i class="fas fa-graduation-cap"></i> 2. Classification</button>
      <button type="button" class="ev-tab-btn" data-tab="tab-skills" onclick="switchTab('tab-skills')"><i class="fas fa-laptop-code"></i> 3. Skills &amp; Expertise</button>
    </div>

    <form method="post" novalidate style="display:flex;flex-direction:column;flex:1;overflow:hidden">
      <?= csrf_field() ?>
      <input type="hidden" name="form_action" value="save_profile">

      <div class="ev-modal-body">
        <?php if ($err): ?>
          <div class="alert alert-error"><i class="fas fa-triangle-exclamation"></i> <span>Please fix: <?= e(implode(' ', $err)) ?></span></div>
        <?php endif; ?>

        <!-- Tab 1: Personal & Contact -->
        <div class="ev-tab-pane active" id="tab-personal">
          <div class="grid g2">
            <div><label for="first_name">First name *</label><input type="text" id="first_name" name="first_name" value="<?= val($v, 'first_name') ?>" required maxlength="80"><?= field_err($err, 'first_name') ?></div>
            <div><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= val($v, 'middle_name') ?>" maxlength="80"></div>
            <div><label for="last_name">Last name *</label><input type="text" id="last_name" name="last_name" value="<?= val($v, 'last_name') ?>" required maxlength="80"><?= field_err($err, 'last_name') ?></div>
            <div><label for="suffix">Suffix (Jr., III)</label><input type="text" id="suffix" name="suffix" value="<?= val($v, 'suffix') ?>" maxlength="10"></div>
            <div><label for="birth_date">Date of birth</label><input type="date" id="birth_date" name="birth_date" value="<?= val($v, 'birth_date') ?>"><?= field_err($err, 'birth_date') ?></div>
          </div>
          <?php render_contact_fields($v, $err); ?>
        </div>

        <!-- Tab 2: Volunteer Classification -->
        <div class="ev-tab-pane" id="tab-class">
          <div class="grid g2">
            <div><label for="volunteer_type">Volunteer type *</label>
              <select id="volunteer_type" name="volunteer_type" required>
                <option value="student"<?= ($v['volunteer_type'] ?? '') === 'student' ? ' selected' : '' ?>>Student</option>
                <option value="non_teaching"<?= ($v['volunteer_type'] ?? '') === 'non_teaching' ? ' selected' : '' ?>>Non-Teaching Personnel</option>
              </select><?= field_err($err, 'volunteer_type') ?></div>
            <div><label for="college_id">College / school *</label>
              <select id="college_id" name="college_id" required>
                <?php foreach ($lk['colleges'] as $c): ?>
                  <option value="<?= (int)$c['college_id'] ?>"<?= (int)($v['college_id'] ?? 0) === (int)$c['college_id'] ? ' selected' : '' ?>><?= e($c['college_code'] . ' - ' . $c['college_name']) ?></option>
                <?php endforeach; ?>
              </select><?= field_err($err, 'college_id') ?></div>
            <div data-for="student"><label for="program_id">Program *</label>
              <select id="program_id" name="program_id">
                <option value="">-- Select --</option>
                <?php foreach ($lk['programs'] as $p): ?>
                  <option value="<?= (int)$p['program_id'] ?>" data-college="<?= (int)$p['college_id'] ?>"<?= (int)($v['program_id'] ?? 0) === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['program_name']) ?></option>
                <?php endforeach; ?>
              </select><?= field_err($err, 'program_id') ?></div>
            <div data-for="student"><label for="year_level">Year level *</label>
              <select id="year_level" name="year_level"><option value="">-- Select --</option>
                <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"<?= (int)($v['year_level'] ?? 0) === $i ? ' selected' : '' ?>>Year <?= $i ?></option><?php endfor; ?>
              </select><?= field_err($err, 'year_level') ?></div>
            <div data-for="student"><label for="student_number">Student number *</label><input type="text" id="student_number" name="student_number" value="<?= val($v, 'student_number') ?>" maxlength="30"><?= field_err($err, 'student_number') ?></div>
            <div data-for="non_teaching"><label for="designation">Designation / position *</label><input type="text" id="designation" name="designation" value="<?= val($v, 'designation') ?>" maxlength="120"><?= field_err($err, 'designation') ?></div>
            <div data-for="non_teaching"><label for="office_unit">Office / unit</label><input type="text" id="office_unit" name="office_unit" value="<?= val($v, 'office_unit') ?>" maxlength="120"></div>
          </div>
        </div>

        <!-- Tab 3: Skills & Expertise -->
        <div class="ev-tab-pane" id="tab-skills">
          <?php render_skills($lk, $mine); echo field_err($err, 'skills'); ?>
        </div>
      </div>

      <div class="ev-modal-foot">
        <span class="hint"><i class="fas fa-circle-check" style="color:var(--ok)"></i> Changes update your official volunteer dossier</span>
        <div style="display:flex;gap:.5rem">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('editProfileModal')">Cancel</button>
          <button type="submit" class="btn btn-sm"><i class="fas fa-floppy-disk"></i> Save Changes</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ===================================================================
     SEPARATE INTERACTIVE MODAL 2: ADD TRAINING RECORD
     =================================================================== -->
<div class="ev-modal-backdrop<?= $openTrainingModal ? ' open' : '' ?>" id="addTrainingModal">
  <div class="ev-modal" style="max-width:640px" role="dialog" aria-modal="true">
    <div class="ev-modal-head">
      <div>
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-400);font-weight:700">Competency Portfolio</div>
        <h2><i class="fas fa-graduation-cap"></i> Add Training Background</h2>
      </div>
      <button type="button" class="ev-modal-close" onclick="closeModal('addTrainingModal')" aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>

    <form method="post" novalidate style="display:flex;flex-direction:column;flex:1;overflow:hidden">
      <?= csrf_field() ?>
      <input type="hidden" name="form_action" value="add_training">
      <div class="ev-modal-body">
        <p class="hint" style="margin-top:0">Record workshops, bootcamps, or certifications you have attended. Linking a training to a skill upgrades that skill to <strong>Supported</strong> for activity suitability ranking.</p>
        <?php if ($tErr): ?>
          <div class="alert alert-error"><i class="fas fa-triangle-exclamation"></i> <span><?= e(implode(' ', $tErr)) ?></span></div>
        <?php endif; ?>
        <label for="title">Training Title / Competency *</label>
        <input type="text" id="title" name="title" maxlength="200" placeholder="e.g. Cisco Networking Essentials / Graphic Design Workshop" value="<?= val($_POST, 'title') ?>"><?= field_err($tErr, 'title') ?>
        <div class="grid g2">
          <div>
            <label for="provider">Provider / Organizer</label>
            <input type="text" id="provider" name="provider" maxlength="200" placeholder="e.g. DICT, TESDA, CCMS" value="<?= val($_POST, 'provider') ?>">
          </div>
          <div>
            <label for="training_year">Training Year *</label>
            <input type="text" id="training_year" name="training_year" inputmode="numeric" maxlength="4" placeholder="<?= date('Y') ?>" value="<?= val($_POST, 'training_year') ?: date('Y') ?>"><?= field_err($tErr, 'training_year') ?>
          </div>
        </div>
        <label for="training_date">Training Date (optional)</label>
        <input type="date" id="training_date" name="training_date" value="<?= val($_POST, 'training_date') ?>"><?= field_err($tErr, 'training_date') ?>

        <label>Skills This Training Supports *</label>
        <div class="skills-box" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr))">
          <?php foreach ($lk['skills'] as $s): ?>
            <label class="skill-row nolabel">
              <input type="checkbox" name="tr_skills[<?= (int)$s['skill_id'] ?>]" value="1"<?= !empty($_POST['tr_skills'][$s['skill_id']]) ? ' checked' : '' ?>>
              <?= e($s['skill_name']) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <?= field_err($tErr, 'skills') ?>
      </div>
      <div class="ev-modal-foot">
        <span class="hint">Starts as Unverified until checked by staff</span>
        <div style="display:flex;gap:.5rem">
          <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('addTrainingModal')">Cancel</button>
          <button type="submit" class="btn btn-sm"><i class="fas fa-plus"></i> Add Training Record</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="/assets/js/app.js"></script>
<script>
function openModal(id, tabId) {
  document.getElementById(id).classList.add('open');
  if (tabId) switchTab(tabId);
}
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}
function switchTab(tabId) {
  document.querySelectorAll('.ev-tab-btn').forEach(function (b) {
    b.classList.toggle('active', b.getAttribute('data-tab') === tabId);
  });
  document.querySelectorAll('.ev-tab-pane').forEach(function (p) {
    p.classList.toggle('active', p.id === tabId);
  });
}
document.querySelectorAll('.ev-modal-backdrop').forEach(function (bd) {
  bd.addEventListener('click', function (e) {
    if (e.target === bd) bd.classList.remove('open');
  });
});
if (window.location.hash === '#edit-profile') openModal('editProfileModal');
</script>
<?php page_footer();
