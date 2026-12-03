<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/activity_lib.php';
require __DIR__ . '/../../includes/activity_cards.php';
csrf_check();
$u = require_admin();
$vid = (int)($_GET['id'] ?? $_POST['volunteer_id'] ?? 0);
$v = q('SELECT v.*,c.college_code,c.college_name,p.program_name FROM volunteer v JOIN college c ON c.college_id=v.college_id LEFT JOIN program p ON p.program_id=v.program_id WHERE v.volunteer_id=?', [$vid])->fetch();
if (!$v) { http_response_code(404); exit('Volunteer not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $remark = mb_substr(trim((string)($_POST['remark'] ?? '')), 0, 500);
    $uid = (int)$u['user_id'];
    $map = [
        'accept'     => ['from' => ['pending', 'needs_correction', 'rejected'], 'reg' => 'accepted', 'decide' => true, 'remark' => false, 'label' => 'Registration accepted'],
        'reject'     => ['from' => ['pending', 'needs_correction', 'accepted'], 'reg' => 'rejected', 'decide' => true, 'remark' => true, 'label' => 'Registration rejected'],
        'correction' => ['from' => ['pending', 'accepted'], 'reg' => 'needs_correction', 'decide' => false, 'remark' => true, 'label' => 'Correction requested'],
    ];
    if ((int)$v['user_id'] === $uid) { http_response_code(403); exit('You cannot change your own registration.'); }

    if (isset($map[$action])) {
        $m = $map[$action];
        if ($m['decide'] && !can_decide($u)) { http_response_code(403); exit('Only the Extension Coordinator may perform this action.'); }
        if ($m['remark'] && $remark === '') { flash('error', 'A remark/reason is required for this action.'); redirect("/admin/volunteer.php?id=$vid"); }
        $pdo = db(); $pdo->beginTransaction();
        q('UPDATE volunteer SET registration_status=?,status_remark=?,active_status=IF(?="accepted","active",active_status) WHERE volunteer_id=?', [$m['reg'], $remark ?: null, $m['reg'], $vid]);
        q('INSERT INTO volunteer_status_history (volunteer_id,old_status,new_status,remark,changed_by) VALUES (?,?,?,?,?)', [$vid, $v['registration_status'], $m['reg'], $remark ?: $m['label'], $uid]);
        notify((int)$v['user_id'], 'registration', $m['label'], $remark ?: null, '/volunteer/dashboard.php', true);
        audit($uid, $action, 'volunteer', $vid, ['status' => $v['registration_status']], ['status' => $m['reg'], 'remark' => $remark]);
        $pdo->commit();
        flash('success', $m['label'] . '.');
    } elseif (in_array($action, ['inactivate', 'reactivate'], true)) {
        if (!can_decide($u)) { http_response_code(403); exit('Only the Extension Coordinator may perform this action.'); }
        if ($action === 'inactivate' && $remark === '') { flash('error', 'A reason is required to set a volunteer inactive.'); redirect("/admin/volunteer.php?id=$vid"); }
        $new = $action === 'inactivate' ? 'inactive' : 'active';
        q('UPDATE volunteer SET active_status=?,status_remark=? WHERE volunteer_id=?', [$new, $remark ?: null, $vid]);
        q('INSERT INTO volunteer_status_history (volunteer_id,old_status,new_status,remark,changed_by) VALUES (?,?,?,?,?)', [$vid, $v['active_status'], $new, $remark ?: 'Status changed', $uid]);
        notify((int)$v['user_id'], 'status', 'Volunteer status: ' . $new, $remark ?: null, '/volunteer/dashboard.php', true);
        audit($uid, $action, 'volunteer', $vid, ['active' => $v['active_status']], ['active' => $new, 'remark' => $remark]);
        flash('success', 'Volunteer set to ' . $new . '.');
    } elseif ($action === 'verify_skill') {
        $vsid = (int)($_POST['volunteer_skill_id'] ?? 0);
        $sid = (int)($_POST['skill_id'] ?? 0);
        $reqLevel = (string)($_POST['level'] ?? 'verified');
        $st = in_array($reqLevel, ['claimed', 'supported', 'verified'], true) ? $reqLevel : 'verified';

        $skRow = $vsid
            ? q('SELECT vs.volunteer_skill_id, vs.skill_id, s.skill_name FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_skill_id=? AND vs.volunteer_id=?', [$vsid, $vid])->fetch()
            : q('SELECT vs.volunteer_skill_id, vs.skill_id, s.skill_name FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_id=? AND vs.skill_id=?', [$vid, $sid])->fetch();

        if (!$skRow) {
            flash('error', 'Skill record could not be found for this volunteer.');
        } else {
            $verifiedBy = $st === 'claimed' ? null : $uid;
            if ($st === 'claimed') {
                q('UPDATE volunteer_skill SET verification_status="claimed", verified_by=NULL, verified_at=NULL WHERE volunteer_skill_id=?', [$skRow['volunteer_skill_id']]);
            } else {
                q('UPDATE volunteer_skill SET verification_status=?, verified_by=?, verified_at=NOW() WHERE volunteer_skill_id=?', [$st, $verifiedBy, $skRow['volunteer_skill_id']]);
                q('UPDATE skill SET approval_status="approved" WHERE skill_id=? AND approval_status="suggested"', [$skRow['skill_id']]);
            }
            audit($uid, 'verify_skill', 'volunteer', $vid, null, ['skill_id' => (int)$skRow['skill_id'], 'status' => $st]);
            if ($st === 'verified' || $st === 'supported') {
                notify(
                    (int)$v['user_id'],
                    'skill',
                    'Skill ' . ucfirst($st) . ': ' . $skRow['skill_name'],
                    'Your skill "' . $skRow['skill_name'] . '" has been marked as ' . ucfirst($st) . ' by the Extension Office.',
                    '/volunteer/profile.php',
                    true
                );
            }
            flash('success', 'Skill "' . $skRow['skill_name'] . '" marked as ' . ucfirst($st) . '.');
        }
    } elseif ($action === 'verify_training') {
        $tid = (int)($_POST['training_id'] ?? 0);
        $st = ($_POST['level'] ?? '') === 'rejected' ? 'rejected' : 'verified';
        q('UPDATE volunteer_training SET verification_status=?,verified_by=? WHERE volunteer_training_id=? AND volunteer_id=?', [$st, $uid, $tid, $vid]);
        if ($st === 'verified') {
            q('UPDATE volunteer_skill vs JOIN volunteer_training vt ON vt.volunteer_id=vs.volunteer_id JOIN training_skill ts ON ts.training_id=vt.training_id AND ts.skill_id=vs.skill_id
               SET vs.verification_status="supported" WHERE vt.volunteer_training_id=? AND vs.verification_status="claimed"', [$tid]);
        }
        $trTitle = (string)q('SELECT t.title FROM volunteer_training vt JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_training_id=?', [$tid])->fetchColumn();
        audit($uid, 'verify_training', 'volunteer', $vid, null, ['training' => $tid, 'status' => $st]);
        if ($trTitle !== '') {
            notify(
                (int)$v['user_id'],
                'training',
                'Training ' . ucfirst($st) . ': ' . $trTitle,
                'Your training record "' . $trTitle . '" was marked as ' . ucfirst($st) . ' by the Extension Office.',
                '/volunteer/profile.php#training-section',
                true
            );
        }
        flash('success', 'Training marked as ' . ucfirst($st) . '.');
    } elseif ($action === 'admin_edit_volunteer') {
        $fn = mb_substr(trim((string)($_POST['first_name'] ?? '')), 0, 80) ?: $v['first_name'];
        $mn = mb_substr(trim((string)($_POST['middle_name'] ?? '')), 0, 80) ?: null;
        $ln = mb_substr(trim((string)($_POST['last_name'] ?? '')), 0, 80) ?: $v['last_name'];
        $cn = mb_substr(trim((string)($_POST['contact_number'] ?? '')), 0, 30) ?: $v['contact_number'];
        $ad = mb_substr(trim((string)($_POST['address'] ?? '')), 0, 255) ?: null;
        $yl = (int)($_POST['year_level'] ?? $v['year_level']);
        $sn = mb_substr(trim((string)($_POST['student_number'] ?? '')), 0, 30) ?: null;
        $dg = mb_substr(trim((string)($_POST['designation'] ?? '')), 0, 120) ?: null;
        q('UPDATE volunteer SET first_name=?,middle_name=?,last_name=?,contact_number=?,address=?,year_level=?,student_number=?,designation=? WHERE volunteer_id=?',
          [$fn, $mn, $ln, $cn, $ad, $yl ?: null, $sn, $dg, $vid]);
        audit($uid, 'admin_edit_volunteer', 'volunteer', $vid);
        flash('success', 'Volunteer profile record updated.');
    } elseif ($action === 'delete_volunteer') {
        if ((int)$v['user_id'] === $uid) { flash('error', 'You cannot delete your own account.'); redirect("/admin/volunteer.php?id=$vid"); }
        $pdo = db();
        $pdo->beginTransaction();
        q('DELETE FROM attendance WHERE assignment_id IN (SELECT assignment_id FROM volunteer_assignment WHERE volunteer_id=?)', [$vid]);
        q('DELETE FROM activity_progress WHERE assignment_id IN (SELECT assignment_id FROM volunteer_assignment WHERE volunteer_id=?)', [$vid]);
        q('DELETE FROM volunteer_assignment WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM volunteer_skill WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM volunteer_training WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM volunteer_availability WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM certificate WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM volunteer_status_history WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM notification WHERE user_id=?', [$v['user_id']]);
        q('DELETE FROM volunteer WHERE volunteer_id=?', [$vid]);
        q('DELETE FROM user_account WHERE user_id=?', [$v['user_id']]);
        audit($uid, 'delete_volunteer', 'volunteer', $vid, ['code' => $v['volunteer_code']], null);
        $pdo->commit();
        flash('success', 'Volunteer record ' . $v['volunteer_code'] . ' deleted.');
        redirect('/admin/directory.php');
    }
    redirect("/admin/volunteer.php?id=$vid");
}

$skills = q('SELECT vs.*,s.skill_name FROM volunteer_skill vs JOIN skill s ON s.skill_id=vs.skill_id WHERE vs.volunteer_id=? ORDER BY s.skill_name', [$vid])->fetchAll();
$trainings = q('SELECT vt.*,t.title,t.provider,(SELECT GROUP_CONCAT(s.skill_name SEPARATOR ", ") FROM training_skill ts JOIN skill s ON s.skill_id=ts.skill_id WHERE ts.training_id=t.training_id) sk FROM volunteer_training vt JOIN training t ON t.training_id=vt.training_id WHERE vt.volunteer_id=? ORDER BY vt.training_year DESC', [$vid])->fetchAll();
$assign = q('SELECT a.*,x.activity_id,x.activity_code,x.title,x.venue,x.team_lead_name,x.cover_file_id,x.status AS act_status,(SELECT MIN(session_date) FROM activity_session s WHERE s.activity_id=x.activity_id) d,
             (SELECT COUNT(*) FROM attendance t WHERE t.assignment_id=a.assignment_id AND t.status IN ("present","late")) AS attended_sessions
             FROM volunteer_assignment a JOIN extension_activity x ON x.activity_id=a.activity_id WHERE a.volunteer_id=? ORDER BY a.assigned_at DESC', [$vid])->fetchAll();
$attRows = q('SELECT t.status,t.recorded_at,s.session_date,x.title,x.activity_id FROM attendance t JOIN activity_session s ON s.session_id=t.session_id JOIN volunteer_assignment a ON a.assignment_id=t.assignment_id JOIN extension_activity x ON x.activity_id=a.activity_id WHERE a.volunteer_id=? ORDER BY s.session_date DESC', [$vid])->fetchAll();
$history = q('SELECT h.*,IFNULL(a.full_name,a.email) actor FROM volunteer_status_history h JOIN user_account a ON a.user_id=h.changed_by WHERE volunteer_id=? ORDER BY changed_at DESC', [$vid])->fetchAll();

page_header(full_name($v) . ' — Volunteer Dossier', 'admin');
?>
<style>
  .dossier-hero {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 1.25rem;
    box-shadow: 0 4px 20px rgba(45, 3, 11, 0.05);
  }
  .dossier-cover {
    height: 120px;
    padding: .9rem 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .dossier-head {
    padding: 1.05rem 1.6rem 1.35rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.15rem;
    flex-wrap: wrap;
    background: #fff;
  }
  .dossier-avatar {
    width: 92px;
    height: 92px;
    margin-top: -58px;
    position: relative;
    z-index: 2;
    flex-shrink: 0;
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
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: .8rem;
    padding: 1.25rem 1.6rem;
    border-top: 1px solid var(--line);
    background: #FAFBFD;
  }
  .info-box {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .75rem .95rem;
  }
  .info-box .lbl {
    font-size: .68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--muted);
    margin-bottom: .2rem;
  }
  .info-box .val { font-weight: 700; color: #111827; font-size: .92rem; word-break: break-word; }
</style>

<p><a href="/admin/directory.php">&larr; Back to Volunteer Directory &amp; Skills</a></p>

<!-- Full Volunteer Dossier Header with Profile Picture, Cover Photo, and All Info Cards -->
<div class="dossier-hero">
  <div class="dossier-cover" style="<?= e(vol_cover_style($v)) ?>">
    <span class="chip" style="background:rgba(0,0,0,0.48);color:#fff;border:1px solid rgba(255,255,255,0.28)"><i class="fas fa-id-card"></i> Official Volunteer Dossier &bull; <?= e($v['volunteer_code']) ?></span>
    <div style="display:flex;gap:.4rem">
      <?= status_chip($v['registration_status']) ?>
      <?= status_chip($v['active_status']) ?>
    </div>
  </div>

  <div class="dossier-head">
    <div style="display:flex;align-items:flex-start;gap:1.1rem;flex-wrap:wrap">
      <?= vol_avatar_html($v, 'dossier-avatar') ?>
      <div>
        <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
          <span class="chip" style="background:var(--maroon-800);color:#fff"><?= $v['volunteer_type'] === 'student' ? 'STUDENT VOLUNTEER' : 'NON-TEACHING PERSONNEL' ?></span>
          <span class="chip" style="background:var(--gold-100);color:var(--gold-800)"><?= e($v['college_code']) ?></span>
        </div>
        <h1 style="margin:.25rem 0 .1rem;font-size:1.8rem"><?= e(full_name($v)) ?></h1>
        <div class="hint"><?= e($v['college_name']) ?> &bull; Registered <?= e($v['submitted_at'] ?: $v['created_at']) ?></div>
      </div>
    </div>

    <!-- Quick Stats Bar -->
    <div style="display:flex;gap:.65rem;flex-wrap:wrap">
      <div class="info-box" style="text-align:center;min-width:95px"><div class="lbl">Skills</div><div class="val" style="font-size:1.25rem;color:var(--maroon-800)"><?= count($skills) ?></div></div>
      <div class="info-box" style="text-align:center;min-width:95px"><div class="lbl">Trainings</div><div class="val" style="font-size:1.25rem;color:var(--maroon-800)"><?= count($trainings) ?></div></div>
      <div class="info-box" style="text-align:center;min-width:95px"><div class="lbl">Activities</div><div class="val" style="font-size:1.25rem;color:var(--maroon-800)"><?= count($assign) ?></div></div>
      <div class="info-box" style="text-align:center;min-width:95px"><div class="lbl">Attended</div><div class="val" style="font-size:1.25rem;color:#059669"><?= count($attRows) ?></div></div>
    </div>
  </div>

  <div class="info-grid">
    <div class="info-box"><div class="lbl"><i class="fas fa-id-badge"></i> Volunteer ID</div><div class="val"><?= e($v['volunteer_code']) ?></div></div>
    <div class="info-box"><div class="lbl"><i class="fas fa-envelope"></i> Email Address</div><div class="val"><?= e($v['email']) ?></div></div>
    <div class="info-box"><div class="lbl"><i class="fas fa-phone"></i> Contact Number</div><div class="val"><?= e($v['contact_number']) ?></div></div>
    <div class="info-box"><div class="lbl"><i class="fas fa-cake-candles"></i> Date of Birth</div><div class="val"><?= e($v['birth_date'] ?: 'Not specified') ?></div></div>
    <div class="info-box"><div class="lbl"><i class="fas fa-location-dot"></i> Address</div><div class="val"><?= e($v['address'] ?: 'Not specified') ?></div></div>
    <?php if ($v['volunteer_type'] === 'student'): ?>
      <div class="info-box"><div class="lbl"><i class="fas fa-graduation-cap"></i> Program &amp; Year</div><div class="val"><?= e($v['program_name'] ?: 'CCMS') ?> &bull; Year <?= (int)$v['year_level'] ?></div></div>
      <div class="info-box"><div class="lbl"><i class="fas fa-hashtag"></i> Student Number</div><div class="val"><?= e($v['student_number'] ?: '-') ?></div></div>
    <?php else: ?>
      <div class="info-box"><div class="lbl"><i class="fas fa-briefcase"></i> Designation &amp; Office</div><div class="val"><?= e($v['designation'] ?: '-') ?> <?= $v['office_unit'] ? '(' . e($v['office_unit']) . ')' : '' ?></div></div>
    <?php endif; ?>
    <div class="info-box"><div class="lbl"><i class="fas fa-kit-medical"></i> Emergency Contact</div><div class="val"><?= e($v['emergency_name'] ?: '-') ?> (<?= e($v['emergency_contact'] ?: '-') ?>)</div></div>
  </div>
</div>

<!-- Activities Joined & Participation Record -->
<div class="card table-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
    <div>
      <h2 style="margin:0"><i class="fas fa-calendar-check" style="color:var(--maroon-800)"></i> Activities Joined &amp; Participation History (<?= count($assign) ?>)</h2>
      <div class="hint">All extension activities this volunteer has applied to, joined, or completed</div>
    </div>
  </div>
  <table>
    <thead><tr><th>Activity Code &amp; Title</th><th>Date &amp; Venue</th><th>Team Lead</th><th>Assigned Role</th><th>Sessions Attended</th><th>Participation Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($assign as $a): ?>
      <tr>
        <td>
          <a href="/activity.php?id=<?= (int)$a['activity_id'] ?>"><strong><?= e($a['title']) ?></strong></a>
          <div class="hint"><?= e($a['activity_code']) ?></div>
        </td>
        <td><?= e(fmt_date($a['d'])) ?><div class="hint"><?= e($a['venue']) ?></div></td>
        <td><?= e($a['team_lead_name']) ?></td>
        <td><strong><?= e($a['assigned_role']) ?></strong><div class="hint">Source: <?= e(ucfirst($a['source'])) ?></div></td>
        <td><?= (int)$a['attended_sessions'] ?> session(s)</td>
        <td><?= status_chip($a['status']) ?></td>
        <td><a class="btn btn-outline btn-sm" href="/admin/activity.php?id=<?= (int)$a['activity_id'] ?>">Manage in Activity &rarr;</a></td>
      </tr>
    <?php endforeach; if (!$assign): ?>
      <tr><td colspan="7" class="hint">This volunteer has not joined any extension activities yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- Skills & Training Verification (2 Columns) -->
<div class="grid g2">
  <div class="card table-wrap">
    <h2><i class="fas fa-laptop-code" style="color:var(--maroon-800)"></i> Skills &amp; Expertise (<?= count($skills) ?>)</h2>
    <table>
      <thead><tr><th>Skill</th><th>Level</th><th>Basis</th><th>Verify</th></tr></thead>
      <tbody>
      <?php foreach ($skills as $s):
          $vs = (string)$s['verification_status'];
          $chipStyle = $vs === 'verified'
              ? 'class="chip chip-accepted"'
              : ($vs === 'supported' ? 'class="chip" style="background:#EFF6FF;color:#1D4ED8"' : 'class="chip chip-pending"');
      ?>
        <tr>
          <td><strong><?= e($s['skill_name']) ?></strong></td>
          <td><?= e(ucfirst($s['proficiency'])) ?></td>
          <td><span <?= $chipStyle ?>><?= e(ucfirst($vs)) ?></span></td>
          <td>
            <form method="post" action="/admin/volunteer.php?id=<?= $vid ?>" style="display:flex;gap:.3rem;flex-wrap:wrap;margin:0">
              <?= csrf_field() ?>
              <input type="hidden" name="volunteer_id" value="<?= $vid ?>">
              <input type="hidden" name="action" value="verify_skill">
              <input type="hidden" name="volunteer_skill_id" value="<?= (int)$s['volunteer_skill_id'] ?>">
              <input type="hidden" name="skill_id" value="<?= (int)$s['skill_id'] ?>">
              <?php if ($vs !== 'supported'): ?>
                <button type="submit" class="btn btn-sm btn-outline" name="level" value="supported">Supported</button>
              <?php endif; ?>
              <?php if ($vs !== 'verified'): ?>
                <button type="submit" class="btn btn-sm btn-ok" name="level" value="verified"><i class="fas fa-check"></i> Verify</button>
              <?php else: ?>
                <button type="submit" class="btn btn-sm btn-outline" name="level" value="claimed" title="Reset to Claimed">Unverify</button>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; if (!$skills) echo '<tr><td colspan="4" class="hint">No skills recorded.</td></tr>'; ?>
      </tbody>
    </table>
  </div>

  <div class="card table-wrap">
    <h2><i class="fas fa-graduation-cap" style="color:var(--gold-500)"></i> Training Background (<?= count($trainings) ?>)</h2>
    <table>
      <thead><tr><th>Title &amp; Provider</th><th>Year</th><th>Skills Supported</th><th>Status</th><th>Verify</th></tr></thead>
      <tbody>
      <?php foreach ($trainings as $t): ?>
        <tr>
          <td><strong><?= e($t['title']) ?></strong><div class="hint"><?= e($t['provider']) ?></div></td>
          <td><?= (int)$t['training_year'] ?></td>
          <td><?= e($t['sk'] ?: '-') ?></td>
          <td><span class="chip <?= $t['verification_status'] === 'verified' ? 'chip-accepted' : 'chip-pending' ?>"><?= e(ucfirst($t['verification_status'])) ?></span></td>
          <td>
            <form method="post" action="/admin/volunteer.php?id=<?= $vid ?>" style="display:flex;gap:.25rem;margin:0">
              <?= csrf_field() ?>
              <input type="hidden" name="volunteer_id" value="<?= $vid ?>">
              <input type="hidden" name="action" value="verify_training">
              <input type="hidden" name="training_id" value="<?= (int)$t['volunteer_training_id'] ?>">
              <button type="submit" class="btn btn-sm btn-ok" name="level" value="verified">Verify</button>
              <button type="submit" class="btn btn-sm btn-bad" name="level" value="rejected">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; if (!$trainings) echo '<tr><td colspan="5" class="hint">No training records.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Administrative Standing & Status History -->
<div class="grid g2">
  <div class="card">
    <h2><i class="fas fa-user-shield" style="color:var(--maroon-800)"></i> Administrative Standing Control</h2>
    <?php if ((int)$v['user_id'] === (int)$u['user_id']): ?>
      <p class="hint">You cannot modify your own standing.</p>
    <?php else: ?>
      <form method="post" data-confirm="Confirm this standing change? The volunteer will be notified.">
        <?= csrf_field() ?>
        <label for="remark" style="margin-top:0">Administrative Remark / Reason</label>
        <textarea id="remark" name="remark" rows="2" maxlength="500" placeholder="Enter reason for status update..."><?= e($v['status_remark']) ?></textarea>
        <p style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.75rem">
          <?php if ($v['active_status'] === 'active'): ?>
            <button class="btn btn-bad btn-sm" name="action" value="inactivate"><i class="fas fa-user-slash"></i> Set Inactive</button>
          <?php else: ?>
            <button class="btn btn-ok btn-sm" name="action" value="reactivate"><i class="fas fa-user-check"></i> Reactivate Volunteer</button>
          <?php endif; ?>
          <button class="btn btn-warn btn-sm" name="action" value="correction">Request Profile Correction</button>
          <button class="btn btn-outline btn-sm" type="button" onclick="document.getElementById('adminEditVolBox').classList.toggle('hidden')"><i class="fas fa-user-pen"></i> Edit Volunteer Info</button>
          <button class="btn btn-bad btn-sm" name="action" value="delete_volunteer"><i class="fas fa-trash"></i> Delete Volunteer</button>
        </p>
      </form>
      <form method="post" id="adminEditVolBox" class="hidden" style="margin-top:1rem;padding-top:1rem;border-top:1px dashed var(--line)">
        <?= csrf_field() ?><input type="hidden" name="action" value="admin_edit_volunteer">
        <div class="grid g3">
          <div><label>First Name</label><input type="text" name="first_name" value="<?= e($v['first_name']) ?>" required></div>
          <div><label>Middle Name</label><input type="text" name="middle_name" value="<?= e($v['middle_name']) ?>"></div>
          <div><label>Last Name</label><input type="text" name="last_name" value="<?= e($v['last_name']) ?>" required></div>
          <div><label>Contact Number</label><input type="text" name="contact_number" value="<?= e($v['contact_number']) ?>"></div>
          <div><label>Address</label><input type="text" name="address" value="<?= e($v['address']) ?>"></div>
          <?php if ($v['volunteer_type'] === 'student'): ?>
            <div><label>Year Level</label><input type="text" name="year_level" value="<?= (int)$v['year_level'] ?>"></div>
            <div><label>Student Number</label><input type="text" name="student_number" value="<?= e($v['student_number']) ?>"></div>
          <?php else: ?>
            <div><label>Designation</label><input type="text" name="designation" value="<?= e($v['designation']) ?>"></div>
          <?php endif; ?>
        </div>
        <p style="margin-top:.75rem"><button class="btn btn-sm" type="submit"><i class="fas fa-floppy-disk"></i> Save Volunteer Record</button></p>
      </form>
    <?php endif; ?>
  </div>

  <div class="card table-wrap">
    <h2><i class="fas fa-clock-rotate-left" style="color:var(--maroon-800)"></i> Status &amp; Audit History</h2>
    <table>
      <thead><tr><th>Date</th><th>Change</th><th>By</th><th>Remark</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td><?= e($h['changed_at']) ?></td>
          <td><?= e(status_label((string)$h['old_status'])) ?> &rarr; <strong><?= e(status_label($h['new_status'])) ?></strong></td>
          <td><?= e($h['actor']) ?></td>
          <td><?= e($h['remark']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="/assets/js/app.js"></script>
<?php page_footer();
