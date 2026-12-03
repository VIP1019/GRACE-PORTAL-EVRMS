<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
require __DIR__ . '/../../includes/upload_lib.php';
csrf_check();
$u = require_admin();
$uid = (int)$u['user_id'];
$aid = (int)($_GET['id'] ?? 0);
$act = q('SELECT * FROM extension_activity WHERE activity_id=?', [$aid])->fetch();
if (!$act) { http_response_code(404); exit('Activity not found.'); }
$self = '/admin/activity.php?id=' . $aid;

function load_assignment(int $aid, int $asid): ?array {
    return q('SELECT a.*,v.user_id,v.first_name,v.last_name FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id WHERE a.assignment_id=? AND a.activity_id=?', [$asid, $aid])->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $asid = (int)($_POST['assignment_id'] ?? 0);
    [$need, $filled] = activity_slots($aid);
    $title = $act['title'];

    if ($action === 'set_status' && in_array($_POST['status'] ?? '', ACTIVITY_STATUSES, true)) {
        q('UPDATE extension_activity SET status=? WHERE activity_id=?', [$_POST['status'], $aid]);
        if (in_array($_POST['status'], ['cancelled', 'postponed'], true)) {
            foreach (q("SELECT v.user_id FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id WHERE a.activity_id=? AND a.status IN ('pending','accepted','assigned')", [$aid])->fetchAll(PDO::FETCH_COLUMN) as $vu)
                notify((int)$vu, 'activity', 'Activity ' . $_POST['status'] . ': ' . $title, 'Please check the activity page for updates.', '/volunteer/activities.php', true);
        }
        audit($uid, 'activity_status', 'extension_activity', $aid, ['status' => $act['status']], ['status' => $_POST['status']]);
        flash('success', 'Activity status updated.');
    } elseif ($action === 'update_details') {
        $n = max(1, min(500, (int)($_POST['volunteers_needed'] ?? $need)));
        $titleNew = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200) ?: $act['title'];
        $descNew = trim((string)($_POST['description'] ?? '')) ?: $act['description'];
        $lead = trim((string)($_POST['team_lead_name'] ?? '')) ?: $act['team_lead_name'];
        $venue = trim((string)($_POST['venue'] ?? '')) ?: $act['venue'];
        $apply = !empty($_POST['allow_applications']) ? 1 : 0;
        q('UPDATE extension_activity SET title=?,description=?,volunteers_needed=?,team_lead_name=?,venue=?,allow_applications=? WHERE activity_id=?',
          [$titleNew, $descNew, $n, $lead, $venue, $apply, $aid]);
        $sDate = trim((string)($_POST['session_date'] ?? ''));
        $sStart = trim((string)($_POST['start_time'] ?? ''));
        $sEnd = trim((string)($_POST['end_time'] ?? ''));
        if ($sDate !== '' && DateTime::createFromFormat('Y-m-d', $sDate)) {
            $firstSid = (int)q('SELECT session_id FROM activity_session WHERE activity_id=? ORDER BY session_date LIMIT 1', [$aid])->fetchColumn();
            if ($firstSid) {
                q('UPDATE activity_session SET session_date=?,start_time=?,end_time=? WHERE session_id=?', [$sDate, $sStart ?: null, $sEnd ?: null, $firstSid]);
            }
        }
        audit($uid, 'activity_update', 'extension_activity', $aid, null, ['title' => $titleNew, 'needed' => $n]);
        flash('success', 'Activity details updated.');
    } elseif ($action === 'delete_activity') {
        $pdo = db();
        $pdo->beginTransaction();
        q('DELETE FROM attendance WHERE assignment_id IN (SELECT assignment_id FROM volunteer_assignment WHERE activity_id=?)', [$aid]);
        q('DELETE FROM activity_progress WHERE assignment_id IN (SELECT assignment_id FROM volunteer_assignment WHERE activity_id=?)', [$aid]);
        q('DELETE FROM volunteer_assignment WHERE activity_id=?', [$aid]);
        q('DELETE FROM activity_requirement WHERE activity_id=?', [$aid]);
        q('DELETE FROM activity_session WHERE activity_id=?', [$aid]);
        q('DELETE FROM certificate WHERE activity_id=?', [$aid]);
        q('DELETE FROM announcement WHERE activity_id=?', [$aid]);
        q('DELETE FROM extension_activity WHERE activity_id=?', [$aid]);
        audit($uid, 'delete_activity', 'extension_activity', $aid, ['title' => $act['title']], null);
        $pdo->commit();
        flash('success', 'Extension activity "' . $act['title'] . '" has been permanently deleted.');
        redirect('/admin/activities.php');
    } elseif ($action === 'upload_cover') {
        [$newId, $errMsg] = save_image_upload('cover', $uid);
        if ($errMsg) { flash('error', $errMsg); }
        elseif (!$newId) { flash('error', 'Please select an image file first.'); }
        else {
            $oldId = $act['cover_file_id'] ? (int)$act['cover_file_id'] : null;
            q('UPDATE extension_activity SET cover_file_id=? WHERE activity_id=?', [$newId, $aid]);
            if ($oldId) delete_file_asset($oldId);
            audit($uid, 'activity_cover', 'extension_activity', $aid, ['old' => $oldId], ['new' => $newId]);
            flash('success', 'Activity photo updated.');
        }
    } elseif ($action === 'upload_cert_template') {
        $xPct = max(10, min(90, (int)($_POST['cert_name_x'] ?? ($act['cert_name_x'] ?? 50))));
        $yPct = max(10, min(90, (int)($_POST['cert_name_y'] ?? ($act['cert_name_y'] ?? 50))));
        $sizeScale = max(16, min(110, (int)($_POST['cert_name_size'] ?? ($act['cert_name_size'] ?? 44))));
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $_POST['cert_name_color'] ?? '') ? $_POST['cert_name_color'] : '#2D030B';
        [$newId, $errMsg] = save_image_upload('cert_template', $uid);
        if ($errMsg) {
            flash('error', $errMsg);
        } elseif ($newId) {
            $oldId = !empty($act['cert_file_id']) ? (int)$act['cert_file_id'] : null;
            q('UPDATE extension_activity SET cert_file_id=?,cert_name_x=?,cert_name_y=?,cert_name_size=?,cert_name_color=? WHERE activity_id=?', [$newId, $xPct, $yPct, $sizeScale, $color, $aid]);
            if ($oldId) delete_file_asset($oldId);
            foreach (q("SELECT v.user_id,v.volunteer_id FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id WHERE a.activity_id=? AND a.status='completed'", [$aid])->fetchAll() as $cv) {
                q('INSERT IGNORE INTO certificate (volunteer_id,title,issuer,issued_date,activity_id,file_id,uploaded_by) VALUES (?,?,?,CURDATE(),?,?,?)',
                  [(int)$cv['volunteer_id'], $title . ' — Certificate of Participation', 'UCN Extension Office', $aid, $newId, $uid]);
                notify((int)$cv['user_id'], 'certificate', 'Certificate ready: ' . $title, 'Your personalized certificate is now ready to download!', '/certificate.php?activity_id=' . $aid, true);
            }
            audit($uid, 'activity_cert_template', 'extension_activity', $aid);
            flash('success', 'Blank certificate template uploaded! Completed participants can now download it with their name automatically printed.');
        } else {
            q('UPDATE extension_activity SET cert_name_x=?,cert_name_y=?,cert_name_size=?,cert_name_color=? WHERE activity_id=?', [$xPct, $yPct, $sizeScale, $color, $aid]);
            flash('success', 'Certificate name size, position, and color saved.');
        }
    } elseif (in_array($action, ['accept', 'decline', 'remove'], true)) {
        $as = load_assignment($aid, $asid);
        if (!$as) { flash('error', 'Application not found.'); redirect($self); }
        if ($action === 'accept') {
            if (!in_array($as['status'], ['pending', 'declined', 'cancelled'], true)) { flash('error', 'Already accepted.'); redirect($self); }
            if ($filled >= $need) { flash('error', "Quota full ($filled / $need). Raise the quota first or decline other applicants."); redirect($self); }
            $role = mb_substr(trim((string)($_POST['assigned_role'] ?? '')), 0, 100) ?: 'Volunteer';
            q("UPDATE volunteer_assignment SET status='accepted',assigned_role=?,assigned_by=? WHERE assignment_id=?", [$role, $uid, $asid]);
            notify((int)$as['user_id'], 'assignment', 'Selected for: ' . $title, 'You were accepted as ' . $role . '. Check the schedule and venue in your portal.', '/volunteer/activities.php', true);
            flash('success', 'Volunteer accepted.');
        } elseif ($action === 'decline') {
            q("UPDATE volunteer_assignment SET status='declined',assigned_by=? WHERE assignment_id=?", [$uid, $asid]);
            notify((int)$as['user_id'], 'assignment', 'Application update: ' . $title, 'Your application was not selected for this activity. Thank you for volunteering.', '/volunteer/activities.php', true);
            flash('success', 'Application declined.');
        } else {
            q("UPDATE volunteer_assignment SET status='cancelled',assigned_by=? WHERE assignment_id=?", [$uid, $asid]);
            flash('success', 'Volunteer removed from the activity.');
        }
        audit($uid, 'assignment_' . $action, 'volunteer_assignment', $asid);
    } elseif ($action === 'assign') {
        $vid = (int)($_POST['volunteer_id'] ?? 0);
        $vol = q('SELECT user_id FROM volunteer WHERE volunteer_id=? AND registration_status="accepted" AND active_status="active"', [$vid])->fetch();
        $existingAs = q('SELECT * FROM volunteer_assignment WHERE volunteer_id=? AND activity_id=?', [$vid, $aid])->fetch();
        if (!$vol) {
            flash('error', 'Select an active volunteer.');
        } else {
            $role = mb_substr(trim((string)($_POST['assigned_role'] ?? '')), 0, 100) ?: 'Volunteer';
            if ($existingAs) {
                $alreadyCounted = in_array($existingAs['status'], ['accepted', 'assigned', 'completed'], true);
                if (!$alreadyCounted && $filled >= $need) {
                    flash('error', "Quota full ($filled / $need).");
                } else {
                    $newSt = $existingAs['status'] === 'completed' ? 'completed' : 'accepted';
                    q('UPDATE volunteer_assignment SET assigned_role=?,status=?,assigned_by=? WHERE assignment_id=?', [$role, $newSt, $uid, $existingAs['assignment_id']]);
                    notify((int)$vol['user_id'], 'assignment', 'Role assigned in: ' . $title, 'You have been assigned the role of ' . $role . '.', '/volunteer/activities.php', true);
                    audit($uid, 'assign_role_volunteer', 'volunteer_assignment', (int)$existingAs['assignment_id'], null, ['role' => $role]);
                    flash('success', 'Volunteer assigned as ' . $role . '.');
                }
            } elseif ($filled >= $need) {
                flash('error', "Quota full ($filled / $need).");
            } else {
                q("INSERT INTO volunteer_assignment (volunteer_id,activity_id,assigned_role,source,status,assigned_by) VALUES (?,?,?,'assigned','assigned',?)", [$vid, $aid, $role, $uid]);
                notify((int)$vol['user_id'], 'assignment', 'Assigned to: ' . $title, 'You were assigned as ' . $role . '.', '/volunteer/activities.php', true);
                audit($uid, 'assign_volunteer', 'volunteer_assignment', (int)db()->lastInsertId());
                flash('success', 'Volunteer assigned as ' . $role . '.');
            }
        }
    } elseif ($action === 'attendance') {
        $sid = (int)($_POST['session_id'] ?? 0);
        if (!q('SELECT 1 FROM activity_session WHERE session_id=? AND activity_id=?', [$sid, $aid])->fetch()) { flash('error', 'Invalid session.'); redirect($self); }
        $n = 0;
        foreach ((array)($_POST['att'] ?? []) as $asKey => $st) {
            if (!in_array($st, ['present', 'late', 'absent', 'excused'], true)) continue;
            $as = load_assignment($aid, (int)$asKey);
            if (!$as || !in_array($as['status'], ['accepted', 'assigned', 'completed'], true)) continue;
            q('INSERT INTO attendance (assignment_id,session_id,status,recorded_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),recorded_by=VALUES(recorded_by),recorded_at=NOW()', [(int)$asKey, $sid, $st, $uid]);
            $n++;
        }
        audit($uid, 'record_attendance', 'extension_activity', $aid, null, ['session' => $sid, 'rows' => $n]);
        flash('success', "Attendance saved for $n volunteer(s).");
    } elseif ($action === 'complete') {
        $as = load_assignment($aid, $asid);
        if (!$as || !in_array($as['status'], ['accepted', 'assigned'], true)) {
            flash('error', 'Only accepted or assigned volunteers can be marked completed.');
        } else {
            // Ensure attendance is recorded as present if not yet logged
            $firstSid = (int)q('SELECT session_id FROM activity_session WHERE activity_id=? ORDER BY session_date LIMIT 1', [$aid])->fetchColumn();
            if ($firstSid) {
                q('INSERT IGNORE INTO attendance (assignment_id,session_id,status,recorded_by) VALUES (?,?,"present",?)', [$asid, $firstSid, $uid]);
            }
            q("UPDATE volunteer_assignment SET status='completed' WHERE assignment_id=?", [$asid]);
            q("INSERT INTO activity_progress (assignment_id,progress_status,percent_complete,note,recorded_by) VALUES (?,'completed',100,'Marked completed',?)", [$asid, $uid]);
            if (!empty($act['cert_file_id'])) {
                q('INSERT IGNORE INTO certificate (volunteer_id,title,issuer,issued_date,activity_id,file_id,uploaded_by) VALUES (?,?,?,CURDATE(),?,?,?)',
                  [(int)$as['volunteer_id'], $title . ' — Certificate of Participation', 'UCN Extension Office', $aid, (int)$act['cert_file_id'], $uid]);
            }
            notify((int)$as['user_id'], 'progress', 'Activity completed: ' . $title, 'Your participation was marked Completed! You can now download your personalized certificate.', '/volunteer/dashboard.php', true);
            flash('success', 'Marked as completed! This participant can now download their certificate.');
        }
    }
    redirect($self);
}

$act = q('SELECT * FROM extension_activity WHERE activity_id=?', [$aid])->fetch();
$sessions = q('SELECT * FROM activity_session WHERE activity_id=? ORDER BY session_date,start_time', [$aid])->fetchAll();
$reqs = q('SELECT s.skill_name FROM activity_requirement r JOIN skill s ON s.skill_id=r.skill_id WHERE r.activity_id=? ORDER BY s.skill_name', [$aid])->fetchAll(PDO::FETCH_COLUMN);
[$need, $filled] = activity_slots($aid);

$collegeFilter = (int)($_GET['college'] ?? 0);
$sql = 'SELECT a.*,v.volunteer_id,v.volunteer_code,v.first_name,v.middle_name,v.last_name,v.suffix,v.volunteer_type,v.year_level,v.designation,c.college_id,c.college_code,p.program_name
        FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id
        WHERE a.activity_id=?';
$p = [$aid];
if ($collegeFilter) { $sql .= ' AND v.college_id=?'; $p[] = $collegeFilter; }
$rows = q($sql, $p)->fetchAll();
$rank = rank_volunteers($aid, array_column($rows, 'volunteer_id'));
usort($rows, function ($x, $y) use ($rank) {
    $px = in_array($x['status'], ['pending'], true) ? 0 : 1; $py = in_array($y['status'], ['pending'], true) ? 0 : 1;
    if ($px !== $py) return $px <=> $py;
    $sx = $rank[(int)$x['volunteer_id']]['score']; $sy = $rank[(int)$y['volunteer_id']]['score'];
    if ($sx !== $sy) return $sy <=> $sx;
    return ((int)$y['year_level']) <=> ((int)$x['year_level']);
});
$byCollege = q("SELECT c.college_code,c.college_id,COUNT(*) total,SUM(a.status='pending') pending,SUM(a.status IN ('accepted','assigned','completed')) accepted
                FROM volunteer_assignment a JOIN volunteer v ON v.volunteer_id=a.volunteer_id JOIN college c ON c.college_id=v.college_id
                WHERE a.activity_id=? AND a.status<>'cancelled' GROUP BY c.college_id,c.college_code", [$aid])->fetchAll();
$colleges = q('SELECT college_id,college_code FROM college WHERE is_enabled=1')->fetchAll();
$eligible = q("SELECT v.volunteer_id,v.first_name,v.last_name,v.year_level,v.volunteer_type,c.college_code,a.status AS cur_status,a.assigned_role AS cur_role
               FROM volunteer v JOIN college c ON c.college_id=v.college_id
               LEFT JOIN volunteer_assignment a ON (a.volunteer_id=v.volunteer_id AND a.activity_id=?)
               WHERE v.registration_status='accepted' AND v.active_status='active'
               ORDER BY CASE WHEN a.assignment_id IS NOT NULL THEN 0 ELSE 1 END, v.last_name", [$aid])->fetchAll();

$selSession = (int)($_GET['session'] ?? ($sessions[0]['session_id'] ?? 0));
$attMap = [];
if ($selSession) foreach (q('SELECT assignment_id,status FROM attendance WHERE session_id=?', [$selSession])->fetchAll() as $r) $attMap[(int)$r['assignment_id']] = $r['status'];
$team = array_filter($rows, fn($r) => in_array($r['status'], ['accepted', 'assigned', 'completed'], true));

page_header('Manage Activity', 'admin');
?>
<p><a href="/admin/activities.php">&larr; All activities</a> | <a href="/admin/reports.php?report=suitability&activity=<?= $aid ?>&pool=applicants">Open suitability report</a></p>
<div class="card">
  <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap">
    <div>
      <div class="hint"><?= e($act['activity_code']) ?></div>
      <h1 style="margin:0"><?= e($act['title']) ?></h1>
      <p class="hint" style="max-width:700px"><?= nl2br(e($act['description'])) ?></p>
    </div>
    <div><?= activity_status_chip($act['status']) ?></div>
  </div>
  <dl class="kv">
    <dt>Team lead</dt><dd><?= e($act['team_lead_name']) ?></dd>
    <dt>Schedule</dt><dd><?php $parts = []; foreach ($sessions as $s) { $parts[] = fmt_date($s['session_date']) . ($s['start_time'] ? ', ' . fmt_time($s['start_time']) . ($s['end_time'] ? ' - ' . fmt_time($s['end_time']) : '') : ''); } echo e(implode(' | ', $parts)); ?></dd>
    <dt>Location</dt><dd><?= e($act['venue']) ?></dd>
    <dt>Slots filled</dt><dd><strong><?= $filled ?> / <?= $need ?></strong> <?= $filled >= $need ? '<span class="chip chip-rejected">Quota full</span>' : '<span class="chip chip-accepted">' . ($need - $filled) . ' open</span>' ?></dd>
    <dt>Required skills</dt><dd><?= $reqs ? e(implode(', ', $reqs)) : '<span class="hint">None specified</span>' ?></dd>
    <dt>Applications</dt><dd><?= $act['allow_applications'] ? 'Volunteers may apply' : 'Assigned by office only' ?></dd>
  </dl>
  <form method="post" class="filters" style="margin-top:1rem">
    <?= csrf_field() ?><input type="hidden" name="action" value="set_status">
    <div><label for="status">Change status</label><select id="status" name="status"><?php foreach (ACTIVITY_STATUSES as $s): ?><option value="<?= $s ?>"<?= $s === $act['status'] ? ' selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-sm" type="submit">Update status</button></div>
  </form>
  <form method="post" style="margin-top:.75rem;padding-top:.75rem;border-top:1px dashed var(--line)">
    <?= csrf_field() ?><input type="hidden" name="action" value="update_details">
    <div class="grid g3">
      <div><label>Activity Title</label><input type="text" name="title" value="<?= e($act['title']) ?>" required></div>
      <div><label>Team Lead</label><input type="text" name="team_lead_name" value="<?= e($act['team_lead_name']) ?>"></div>
      <div><label>Location / Venue</label><input type="text" name="venue" value="<?= e($act['venue']) ?>"></div>
    </div>
    <label>Description</label>
    <textarea name="description" rows="2"><?= e($act['description']) ?></textarea>
    <?php $firstSess = $sessions[0] ?? null; ?>
    <div class="grid g4">
      <div><label>Session Date</label><input type="date" name="session_date" value="<?= e($firstSess['session_date'] ?? '') ?>"></div>
      <div><label>Start Time</label><input type="time" name="start_time" value="<?= e($firstSess['start_time'] ?? '') ?>"></div>
      <div><label>End Time</label><input type="time" name="end_time" value="<?= e($firstSess['end_time'] ?? '') ?>"></div>
      <div><label>Volunteers Needed</label><input type="text" name="volunteers_needed" value="<?= (int)$need ?>"></div>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-top:.75rem">
      <label class="nolabel" style="display:flex;gap:.4rem;align-items:center"><input type="checkbox" name="allow_applications" value="1"<?= $act['allow_applications'] ? ' checked' : '' ?>> Allow volunteers to apply/join</label>
      <div style="display:flex;gap:.5rem">
        <button class="btn btn-sm" type="submit"><i class="fas fa-floppy-disk"></i> Save Activity Changes</button>
        <button class="btn btn-bad btn-sm" type="submit" form="deleteActivityForm"><i class="fas fa-trash"></i> Delete Activity</button>
      </div>
    </div>
  </form>
  <form method="post" id="deleteActivityForm" data-confirm="Permanently delete this extension activity and all its assignments?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_activity"></form>
</div>

<div class="card">
  <h2><i class="fas fa-building-columns" style="color:var(--maroon-800)"></i> Interested Colleges</h2>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.5rem">
    <a class="chip<?= $collegeFilter ? '' : ' chip-accepted' ?>" href="<?= e($self) ?>">All colleges</a>
    <?php foreach ($byCollege as $b): ?>
      <a class="chip<?= $collegeFilter === (int)$b['college_id'] ? ' chip-accepted' : '' ?>" href="<?= e($self . '&college=' . (int)$b['college_id']) ?>"><?= e($b['college_code']) ?>: <?= (int)$b['total'] ?> applicant(s), <?= (int)$b['accepted'] ?> accepted</a>
    <?php endforeach; if (!$byCollege) echo '<span class="hint">No volunteers have applied yet.</span>'; ?>
  </div>
</div>

<div class="card table-wrap">
  <h2><i class="fas fa-ranking-star" style="color:var(--maroon-800)"></i> Applicants Ranked by Suitability</h2>
  <p class="hint">Pending applicants appear first, ranked by skill match (verified skills count more), related training, and past participation. Year level is shown and breaks ties. You can accept only up to the quota (<?= $need ?>).</p>
  <table>
    <thead><tr><th>#</th><th>Volunteer</th><th>College / Year</th><th>Skill match</th><th>Training</th><th>Engagement</th><th>Score</th><th>Status</th><th>Decision</th></tr></thead>
    <tbody>
    <?php $i = 0; foreach ($rows as $r): $i++; $rk = $rank[(int)$r['volunteer_id']]; ?>
      <tr>
        <td><?= $i ?></td>
        <td><a href="/admin/volunteer.php?id=<?= (int)$r['volunteer_id'] ?>"><strong><?= e(full_name($r)) ?></strong></a><div class="hint"><?= e($r['volunteer_code']) ?> &bull; <?= $r['volunteer_type'] === 'student' ? 'Student' : 'Non-Teaching' ?></div></td>
        <td><?= e($r['college_code']) ?><div class="hint"><?= $r['volunteer_type'] === 'student' ? e(($r['program_name'] ?: '') . ' - Year ' . (int)$r['year_level']) : e($r['designation']) ?></div></td>
        <td><?= count($rk['matched']) ?>/<?= $rk['required'] ?>
          <div style="display:flex;gap:.25rem;flex-wrap:wrap"><?php foreach ($rk['matched'] as $m): ?><span class="chip <?= $m['basis'] === 'claimed' ? 'chip-pending' : 'chip-accepted' ?>" title="<?= e(ucfirst($m['basis']) . ', ' . $m['level']) ?>"><?= e($m['name']) ?></span><?php endforeach; ?></div></td>
        <td><?= $rk['trained'] ? e(implode(', ', $rk['trained'])) : '<span class="hint">-</span>' ?></td>
        <td><?= $rk['attended'] ?> attended<div class="hint"><?= $rk['completed'] ?> completed</div></td>
        <td><strong><?= $rk['score'] ?></strong></td>
        <td><?= status_chip($r['status']) ?><div class="hint"><?= e($r['assigned_role']) ?></div></td>
        <td>
          <form method="post" style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center"><?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= (int)$r['assignment_id'] ?>">
            <?php if (in_array($r['status'], ['pending', 'declined', 'cancelled'], true)): ?>
              <input type="text" name="assigned_role" placeholder="Role" style="width:100px;padding:.3rem .5rem">
              <button class="btn btn-ok btn-sm" name="action" value="accept">Accept</button>
            <?php endif; ?>
            <?php if ($r['status'] === 'pending'): ?><button class="btn btn-bad btn-sm" name="action" value="decline">Decline</button><?php endif; ?>
            <?php if (in_array($r['status'], ['accepted', 'assigned'], true)): ?><button class="btn btn-outline btn-sm" name="action" value="remove">Remove</button><?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$rows) echo '<tr><td colspan="9" class="hint">No applicants or assigned volunteers yet.</td></tr>'; ?>
    </tbody>
  </table>
</div>

<div class="card">
  <h2><i class="fas fa-user-plus" style="color:var(--maroon-800)"></i> Assign a Volunteer or Set Role Directly</h2>
  <p class="hint">Select any volunteer who has joined/applied to this activity (or any active volunteer from the directory) to assign them or update their specific responsibility (e.g. Trainer, Speaker, Team Lead, Photographer).</p>
  <form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <div><label for="volunteer_id">Volunteer (Joined or Active Roster)</label><select id="volunteer_id" name="volunteer_id" required><option value="">-- Select volunteer --</option>
      <?php foreach ($eligible as $e2):
          $tag = $e2['cur_status'] ? ' ★ [Joined: ' . ucfirst($e2['cur_status']) . ($e2['cur_role'] ? ' - ' . $e2['cur_role'] : '') . ']' : '';
      ?>
        <option value="<?= (int)$e2['volunteer_id'] ?>"><?= e($e2['last_name'] . ', ' . $e2['first_name'] . ' (' . $e2['college_code'] . ($e2['volunteer_type'] === 'student' ? ', Year ' . (int)$e2['year_level'] : ', Staff') . ')' . $tag) ?></option>
      <?php endforeach; ?></select></div>
    <div><label for="assigned_role">Role / responsibility</label><input type="text" id="assigned_role" name="assigned_role" placeholder="e.g. Trainer, Photographer, Coach"></div>
    <div><button class="btn" type="submit">Assign / Update Role</button></div>
  </form>
</div>

<div class="card table-wrap">
  <h2><i class="fas fa-clipboard-user" style="color:var(--maroon-800)"></i> Attendance &amp; Completion</h2>
  <?php if (!$team): ?><p class="hint">Accepted or assigned volunteers will appear here for attendance.</p><?php else: ?>
  <form method="get" class="filters"><input type="hidden" name="id" value="<?= $aid ?>">
    <div><label for="session">Session date</label><select id="session" name="session"><?php foreach ($sessions as $s): ?><option value="<?= (int)$s['session_id'] ?>"<?= (int)$s['session_id'] === $selSession ? ' selected' : '' ?>><?= e(fmt_date($s['session_date'])) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-sm btn-outline" type="submit">Load</button></div>
  </form>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="attendance"><input type="hidden" name="session_id" value="<?= $selSession ?>">
    <table><thead><tr><th>Volunteer</th><th>Role</th><th>Attendance</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($team as $r): $cur = $attMap[(int)$r['assignment_id']] ?? ''; ?>
      <tr><td><?= e(full_name($r)) ?><div class="hint"><?= e($r['college_code']) ?></div></td><td><?= e($r['assigned_role']) ?></td>
        <td><select name="att[<?= (int)$r['assignment_id'] ?>]"><option value="">-- not recorded --</option><?php foreach (['present', 'late', 'absent', 'excused'] as $st): ?><option value="<?= $st ?>"<?= $cur === $st ? ' selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></td>
        <td><?= status_chip($r['status']) ?></td>
        <td>
          <?php if ($r['status'] !== 'completed'): ?>
            <button class="btn btn-ok btn-sm" type="submit" form="complete-<?= (int)$r['assignment_id'] ?>"><i class="fas fa-check"></i> Mark completed</button>
          <?php elseif (!empty($act['cert_file_id'])): ?>
            <a class="btn btn-gold btn-sm" href="/certificate.php?activity_id=<?= $aid ?>&volunteer_id=<?= (int)$r['volunteer_id'] ?>" target="_blank"><i class="fas fa-award"></i> View Certificate</a>
          <?php else: ?>
            <span class="hint">Upload certificate template below</span>
          <?php endif; ?>
        </td></tr>
    <?php endforeach; ?></tbody></table>
    <p><button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Save attendance</button></p>
  </form>
  <?php foreach ($team as $r): if ($r['status'] === 'completed') continue; ?>
    <form id="complete-<?= (int)$r['assignment_id'] ?>" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="assignment_id" value="<?= (int)$r['assignment_id'] ?>"></form>
  <?php endforeach; endif; ?>
</div>

<!-- Blank Certificate Template Uploader & Interactive Name Size/Position Designer -->
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
    <div>
      <h2 style="margin:0"><i class="fas fa-certificate" style="color:var(--gold-500)"></i> Blank Certificate Photo &amp; Interactive Name Designer</h2>
      <p class="hint" style="margin:.15rem 0 0">Upload a blank certificate image, drag or slide to position the participant's name, and resize the font with the slider. Every participant marked <strong>Completed</strong> can download it with their full name automatically printed.</p>
    </div>
    <?php if (!empty($act['cert_file_id'])): ?>
      <a class="btn btn-gold btn-sm" href="/certificate.php?activity_id=<?= $aid ?>&preview=1" target="_blank"><i class="fas fa-eye"></i> Open Full-Size Preview</a>
    <?php endif; ?>
  </div>

  <?php
    $cx = (int)($act['cert_name_x'] ?? 50);
    $cy = (int)($act['cert_name_y'] ?? 50);
    $cs = (int)($act['cert_name_size'] ?? 44);
    $cc = $act['cert_name_color'] ?? '#2D030B';
  ?>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload_cert_template">

    <div style="display:grid;grid-template-columns:1.1fr 1fr;gap:1.35rem;align-items:center">
      <!-- Interactive Live Certificate Stage -->
      <div id="certTplPreview" style="width:100%;aspect-ratio:1.414/1;min-height:220px;border-radius:12px;border:2px dashed #D0D5DD;background:#F9FAFB <?= !empty($act['cert_file_id']) ? "url('/media.php?id=" . (int)$act['cert_file_id'] . "')" : '' ?> center/contain no-repeat;position:relative;display:flex;align-items:center;justify-content:center;overflow:hidden;user-select:none">
        <?php if (empty($act['cert_file_id'])): ?>
          <span class="hint" id="certEmptyHint" style="text-align:center"><i class="fas fa-image" style="font-size:1.5rem;display:block;margin-bottom:.3rem"></i>Choose a blank certificate image<br>to preview &amp; position the name</span>
        <?php endif; ?>
        <div id="certNameLine" title="Drag to reposition name" style="position:absolute;left:<?= $cx ?>%;top:<?= $cy ?>%;transform:translate(-50%,-50%);text-align:center;font-family:var(--serif);font-weight:700;font-size:<?= round($cs * 0.42) ?>px;color:<?= e($cc) ?>;background:rgba(255,255,255,0.65);border:1.5px dashed rgba(93,11,27,0.45);border-radius:4px;padding:2px 10px;cursor:move;white-space:nowrap">
          JUAN DELA CRUZ
        </div>
      </div>

      <!-- Controls: Upload, Resize Font, X/Y Position, Color -->
      <div>
        <label for="cert_template" style="margin-top:0">1. Blank Certificate Image (JPG, PNG, WEBP)</label>
        <input type="file" id="cert_template" name="cert_template" accept="image/jpeg,image/png,image/webp">

        <div class="grid g2">
          <div>
            <label for="cert_name_size">2. Name Font Size (<span id="sizeValLbl"><?= $cs ?></span> pt)</label>
            <input type="range" id="cert_name_size" name="cert_name_size" min="16" max="110" value="<?= $cs ?>" style="width:100%" oninput="updateCertPreview()">
          </div>
          <div>
            <label for="cert_name_color">3. Name Text Color</label>
            <input type="color" id="cert_name_color" name="cert_name_color" value="<?= e($cc) ?>" style="width:100%;height:38px;border:1px solid #D0D5DD;border-radius:8px;padding:2px" oninput="updateCertPreview()">
          </div>
          <div>
            <label for="cert_name_y">4. Vertical Position (<span id="yValLbl"><?= $cy ?></span>%)</label>
            <input type="range" id="cert_name_y" name="cert_name_y" min="10" max="90" value="<?= $cy ?>" style="width:100%" oninput="updateCertPreview()">
          </div>
          <div>
            <label for="cert_name_x">5. Horizontal Position (<span id="xValLbl"><?= $cx ?></span>%)</label>
            <input type="range" id="cert_name_x" name="cert_name_x" min="10" max="90" value="<?= $cx ?>" style="width:100%" oninput="updateCertPreview()">
          </div>
        </div>
        <div class="hint" style="margin-top:.35rem"><i class="fas fa-arrows-up-down-left-right"></i> Tip: You can also drag <strong>JUAN DELA CRUZ</strong> directly inside the certificate preview box!</div>

        <p style="margin:.9rem 0 0">
          <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Save Certificate Template &amp; Name Size</button>
        </p>
      </div>
    </div>
  </form>
  <script>
  function updateCertPreview() {
    var x = document.getElementById('cert_name_x').value;
    var y = document.getElementById('cert_name_y').value;
    var s = document.getElementById('cert_name_size').value;
    var c = document.getElementById('cert_name_color').value;
    document.getElementById('xValLbl').textContent = x;
    document.getElementById('yValLbl').textContent = y;
    document.getElementById('sizeValLbl').textContent = s;
    var el = document.getElementById('certNameLine');
    el.style.left = x + '%';
    el.style.top = y + '%';
    el.style.fontSize = Math.round(s * 0.42) + 'px';
    el.style.color = c;
  }
  document.getElementById('cert_template').addEventListener('change', function () {
    var f = this.files[0];
    if (f && f.type.indexOf('image/') === 0) {
      var box = document.getElementById('certTplPreview');
      box.style.backgroundImage = 'url(' + URL.createObjectURL(f) + ')';
      var hint = document.getElementById('certEmptyHint');
      if (hint) hint.style.display = 'none';
    }
  });
  // Drag-to-move name inside preview box
  (function () {
    var box = document.getElementById('certTplPreview');
    var tag = document.getElementById('certNameLine');
    var dragging = false;
    tag.addEventListener('mousedown', function (e) { dragging = true; e.preventDefault(); });
    window.addEventListener('mouseup', function () { dragging = false; });
    box.addEventListener('mousemove', function (e) {
      if (!dragging) return;
      var r = box.getBoundingClientRect();
      var xp = Math.max(10, Math.min(90, Math.round(((e.clientX - r.left) / r.width) * 100)));
      var yp = Math.max(10, Math.min(90, Math.round(((e.clientY - r.top) / r.height) * 100)));
      document.getElementById('cert_name_x').value = xp;
      document.getElementById('cert_name_y').value = yp;
      updateCertPreview();
    });
  })();
  </script>
</div>
<?php page_footer();
