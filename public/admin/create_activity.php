<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/volunteer_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
require __DIR__ . '/../../includes/upload_lib.php';
csrf_check();
$u = require_admin();
$uid = (int)$u['user_id'];
$err = []; $f = [];

$skills = q('SELECT skill_id,skill_name FROM skill WHERE is_active=1 AND approval_status="approved" ORDER BY skill_name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_POST;
    $title = trim((string)($_POST['title'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $lead = trim((string)($_POST['team_lead_name'] ?? ''));
    $date = trim((string)($_POST['session_date'] ?? ''));
    $start = trim((string)($_POST['start_time'] ?? ''));
    $end = trim((string)($_POST['end_time'] ?? ''));
    $venue = trim((string)($_POST['venue'] ?? ''));
    $need = (int)($_POST['volunteers_needed'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['draft', 'open'], true) ? $_POST['status'] : 'open';
    $allowApply = !empty($_POST['allow_applications']) ? 1 : 0;
    $reqSkills = array_map('intval', array_keys((array)($_POST['req_skills'] ?? [])));
    $validSkillIds = array_map('intval', array_column($skills, 'skill_id'));
    $reqSkills = array_values(array_intersect($reqSkills, $validSkillIds));

    if ($title === '' || mb_strlen($title) > 200) $err['title'] = 'Activity title is required (max 200 characters).';
    if ($desc === '') $err['description'] = 'Description is required.';
    if ($lead === '') $err['team_lead_name'] = 'Team lead is required.';
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) $err['session_date'] = 'Select a valid activity date.';
    if ($venue === '') $err['venue'] = 'Location is required.';
    if ($need < 1 || $need > 500) $err['volunteers_needed'] = 'Enter the number of volunteers needed (1-500).';
    if ($start !== '' && $end !== '' && $end <= $start) $err['end_time'] = 'End time must be after the start time.';

    $coverId = null;
    if (!$err) {
        [$coverId, $coverErr] = save_image_upload('cover', $uid);
        if ($coverErr) $err['cover'] = $coverErr;
    }

    if (!$err) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            q('INSERT INTO extension_activity (activity_code,title,description,team_lead_name,venue,volunteers_needed,allow_applications,status,created_by) VALUES (?,?,?,?,?,?,?,?,?)',
              ['TMP' . bin2hex(random_bytes(6)), $title, $desc, $lead, $venue, $need, $allowApply, $status, $uid]);
            $aid = (int)$pdo->lastInsertId();
            q('UPDATE extension_activity SET activity_code=?,cover_file_id=? WHERE activity_id=?', [sprintf('ACT-%s-%04d', date('Y'), $aid), $coverId, $aid]);
            q('INSERT INTO activity_session (activity_id,session_date,start_time,end_time) VALUES (?,?,?,?)', [$aid, $date, $start ?: null, $end ?: null]);
            foreach ($reqSkills as $sid) {
                q('INSERT INTO activity_requirement (activity_id,skill_id,volunteers_needed) VALUES (?,?,1)', [$aid, $sid]);
            }
            if ($status === 'open') {
                foreach (q('SELECT user_id FROM volunteer WHERE registration_status="accepted" AND active_status="active"')->fetchAll(PDO::FETCH_COLUMN) as $vu) {
                    notify((int)$vu, 'activity', 'New extension activity: ' . $title, fmt_date($date) . ' at ' . $venue . '. Open the Available Activities page to join.', '/volunteer/activities.php');
                }
            }
            audit($uid, 'create_activity', 'extension_activity', $aid, null, ['title' => $title]);
            $pdo->commit();
            flash('success', 'Activity created' . ($status === 'open' ? ' and published to volunteers.' : ' as a draft.'));
            redirect('/activity.php?id=' . $aid);
        } catch (Throwable $ex) { $pdo->rollBack(); delete_file_asset($coverId); throw $ex; }
    }
}

page_header('Create Extension Activity', 'admin');
?>
<p><a href="/admin/activities.php">&larr; Back to Extension Activities</a></p>

<div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem">
  <div>
    <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--maroon-800)"><i class="fas fa-calendar-plus"></i> Outreach Deployment Builder</div>
    <h1 style="margin:.15rem 0 0">Create Extension Activity</h1>
    <p class="hint" style="margin:.15rem 0 0">Publish a new community extension program, upload a cover photo, specify required skills, and set the volunteer quota.</p>
  </div>
</div>

<?php if ($err): ?>
  <div class="alert alert-error"><i class="fas fa-triangle-exclamation"></i> <span>Please fix: <?= e(implode(' ', $err)) ?></span></div>
<?php endif; ?>

<div class="card">
  <h2><i class="fas fa-plus-circle" style="color:var(--maroon-800)"></i> Activity Details &amp; Requirements</h2>
  <form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="grid g2">
      <div><label for="title">Activity Title *</label><input type="text" id="title" name="title" maxlength="200" value="<?= val($f, 'title') ?>" placeholder="e.g. Community Computer Literacy Training" required><?= field_err($err, 'title') ?></div>
      <div><label for="team_lead_name">Team Lead *</label><input type="text" id="team_lead_name" name="team_lead_name" maxlength="150" value="<?= val($f, 'team_lead_name') ?>" placeholder="Assigned personnel / faculty / volunteer"><?= field_err($err, 'team_lead_name') ?></div>
    </div>
    <label for="description">Description *</label>
    <textarea id="description" name="description" rows="3" placeholder="Describe the community outreach objective, activities, and volunteer duties..."><?= val($f, 'description') ?></textarea><?= field_err($err, 'description') ?>
    <div class="grid g4">
      <div><label for="session_date">Date *</label><input type="date" id="session_date" name="session_date" value="<?= val($f, 'session_date') ?>"><?= field_err($err, 'session_date') ?></div>
      <div><label for="start_time">Start time</label><input type="time" id="start_time" name="start_time" value="<?= val($f, 'start_time') ?>"></div>
      <div><label for="end_time">End time</label><input type="time" id="end_time" name="end_time" value="<?= val($f, 'end_time') ?>"><?= field_err($err, 'end_time') ?></div>
      <div><label for="volunteers_needed">Volunteers needed *</label><input type="text" id="volunteers_needed" name="volunteers_needed" inputmode="numeric" placeholder="e.g. 15" value="<?= val($f, 'volunteers_needed') ?>"><?= field_err($err, 'volunteers_needed') ?></div>
    </div>
    <label for="venue">Location / Venue *</label>
    <input type="text" id="venue" name="venue" maxlength="255" value="<?= val($f, 'venue') ?>" placeholder="e.g. Barangay Hall, Daet, Camarines Norte"><?= field_err($err, 'venue') ?>

    <label for="cover">Activity Photo (shown on the home page card and details page)</label>
    <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
      <div id="coverPreview" style="width:200px;height:112px;border-radius:10px;border:2px dashed #D0D5DD;background:#F9FAFB center/cover no-repeat;display:flex;align-items:center;justify-content:center;color:#98A2B3;font-size:.78rem;text-align:center"><span>No photo<br>selected</span></div>
      <div style="flex:1;min-width:220px">
        <input type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp">
        <div class="hint">JPG, PNG or WEBP, up to 5 MB. Landscape photos look best. If you skip this, a default photo is used.</div>
        <?= field_err($err, 'cover') ?>
      </div>
    </div>

    <label>Required skills / expertise (used to rank suitable volunteers)</label>
    <div class="skills-box">
      <?php foreach ($skills as $s): ?>
        <label class="skill-row nolabel"><input type="checkbox" name="req_skills[<?= (int)$s['skill_id'] ?>]" value="1"<?= !empty($f['req_skills'][$s['skill_id']]) ? ' checked' : '' ?>> <?= e($s['skill_name']) ?></label>
      <?php endforeach; ?>
    </div>
    <div class="grid g2" style="margin-top:.6rem">
      <div><label for="status">Publish status</label>
        <select id="status" name="status"><option value="open">Open &mdash; publish now (volunteers are notified)</option><option value="draft">Draft &mdash; save without publishing</option></select></div>
      <div style="display:flex;align-items:end"><label class="nolabel" style="display:flex;gap:.5rem;align-items:center"><input type="checkbox" name="allow_applications" value="1" checked> Allow volunteers to apply/join this activity</label></div>
    </div>
    <p style="display:flex;gap:.6rem;margin-top:1.25rem">
      <button class="btn" type="submit"><i class="fas fa-bullhorn"></i> Publish Extension Activity</button>
      <a class="btn btn-outline" href="/admin/activities.php">Cancel</a>
    </p>
  </form>
</div>

<script>
document.getElementById('cover').addEventListener('change', function () {
  var box = document.getElementById('coverPreview'), f = this.files[0];
  if (f && f.type.indexOf('image/') === 0) { box.style.backgroundImage = 'url(' + URL.createObjectURL(f) + ')'; box.innerHTML = ''; }
});
</script>
<?php page_footer();
