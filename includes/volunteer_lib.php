<?php
// Shared helpers for volunteer registration/profile forms.

function lookups(): array {
    return [
        'colleges' => q('SELECT college_id,college_code,college_name FROM college WHERE is_enabled=1 ORDER BY CASE WHEN college_code="CCMS" THEN 0 ELSE 1 END, college_name')->fetchAll(),
        'programs' => q('SELECT p.program_id,p.college_id,p.program_name FROM program p JOIN college c ON c.college_id=p.college_id WHERE p.is_active=1 AND c.is_enabled=1 ORDER BY p.program_name')->fetchAll(),
        'skills'   => q('SELECT s.skill_id,s.skill_name,c.category_name FROM skill s LEFT JOIN skill_category c ON c.category_id=s.category_id WHERE s.is_active=1 AND s.approval_status="approved" ORDER BY c.category_name,s.skill_name')->fetchAll(),
    ];
}

const PROFICIENCIES = ['beginner', 'intermediate', 'advanced'];

function s_in(array $in, string $k, int $max = 255): ?string {
    $v = isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
    $v = preg_replace('/\s+/u', ' ', $v);
    if (mb_strlen($v) > $max) $v = mb_substr($v, 0, $max);
    return $v === '' ? null : $v;
}

/** Validate classification + personal data. $full=false => only contact fields (limited profile edit). */
function validate_volunteer(array $in, bool $full, array $lk): array {
    $err = []; $d = [];
    $d['contact_number'] = s_in($in, 'contact_number', 30);
    $d['address'] = s_in($in, 'address', 255);
    $d['emergency_name'] = s_in($in, 'emergency_name', 120);
    $d['emergency_contact'] = s_in($in, 'emergency_contact', 30);
    if (!$d['contact_number'] || strlen(preg_replace('/\D/', '', $d['contact_number'])) < 7) $err['contact_number'] = 'Enter a valid contact number (at least 7 digits).';
    if (!$d['emergency_name']) $err['emergency_name'] = 'Emergency contact name is required.';
    if (!$d['emergency_contact'] || strlen(preg_replace('/\D/', '', $d['emergency_contact'])) < 7) $err['emergency_contact'] = 'Enter a valid emergency contact number (at least 7 digits).';
    if (!$full) return [$err, $d];

    $d['first_name'] = s_in($in, 'first_name', 80);
    $d['middle_name'] = s_in($in, 'middle_name', 80);
    $d['last_name'] = s_in($in, 'last_name', 80);
    $d['suffix'] = s_in($in, 'suffix', 10);
    if ($d['suffix'] && in_array(strtolower($d['suffix']), ['n/a', 'none', '-'], true)) $d['suffix'] = null;
    $d['birth_date'] = s_in($in, 'birth_date', 20);
    if (!$d['first_name']) $err['first_name'] = 'First name is required.';
    if (!$d['last_name']) $err['last_name'] = 'Last name is required.';
    if ($d['birth_date'] && strtolower($d['birth_date']) !== 'n/a') {
        $ts = strtotime($d['birth_date']);
        if ($ts === false || $ts > strtotime('-10 years')) {
            $err['birth_date'] = 'Enter a valid date of birth (YYYY-MM-DD).';
        } else {
            $d['birth_date'] = date('Y-m-d', $ts);
        }
    } else {
        $d['birth_date'] = null;
    }
    $d['volunteer_type'] = s_in($in, 'volunteer_type', 20);
    if (!in_array($d['volunteer_type'], ['student', 'non_teaching'], true)) $err['volunteer_type'] = 'Select a volunteer type.';
    $d['college_id'] = (int)($in['college_id'] ?? 0);
    $collegeIds = array_column($lk['colleges'], 'college_id');
    if (!in_array($d['college_id'], array_map('intval', $collegeIds), true)) $err['college_id'] = 'Select a college.';
    $d['program_id'] = null; $d['student_number'] = null; $d['year_level'] = null; $d['designation'] = null; $d['office_unit'] = null;
    if ($d['volunteer_type'] === 'student') {
        $pid = (int)($in['program_id'] ?? 0);
        $ok = false;
        foreach ($lk['programs'] as $p) if ((int)$p['program_id'] === $pid && (int)$p['college_id'] === $d['college_id']) $ok = true;
        if (!$ok) $err['program_id'] = 'Select your program.'; else $d['program_id'] = $pid;
        $yl = (int)($in['year_level'] ?? 0);
        if ($yl < 1 || $yl > 5) $err['year_level'] = 'Select your year level.'; else $d['year_level'] = $yl;
        $d['student_number'] = s_in($in, 'student_number', 30);
        if (!$d['student_number']) $err['student_number'] = 'Student number is required.';
    } elseif ($d['volunteer_type'] === 'non_teaching') {
        $d['designation'] = s_in($in, 'designation', 120);
        $d['office_unit'] = s_in($in, 'office_unit', 120);
        if (!$d['designation']) $err['designation'] = 'Designation is required.';
    }
    return [$err, $d];
}

/** Parse submitted skills: skills[<id>]=on, proficiency[<id>], experience[<id>], plus custom other_skill. */
function parse_skills(array $in, array $lk): array {
    $valid = array_map('intval', array_column($lk['skills'], 'skill_id'));
    $out = [];
    foreach ((array)($in['skills'] ?? []) as $sid => $_) {
        $sid = (int)$sid;
        if (!in_array($sid, $valid, true)) continue;
        $prof = $in['proficiency'][$sid] ?? 'beginner';
        if (!in_array($prof, PROFICIENCIES, true)) $prof = 'beginner';
        $exp = isset($in['experience'][$sid]) && is_string($in['experience'][$sid]) ? mb_substr(trim($in['experience'][$sid]), 0, 500) : null;
        $out[$sid] = ['proficiency' => $prof, 'experience' => $exp ?: null];
    }
    if (!empty($in['other_skill_check'])) {
        $otherName = s_in($in, 'other_skill_name', 100);
        if ($otherName) {
            $row = q('SELECT skill_id FROM skill WHERE LOWER(skill_name)=LOWER(?)', [$otherName])->fetch();
            if ($row) {
                $sid = (int)$row['skill_id'];
            } else {
                q('INSERT INTO skill (skill_name, approval_status, is_active) VALUES (?, "suggested", 1)', [$otherName]);
                $sid = (int)db()->lastInsertId();
            }
            $prof = $in['other_skill_proficiency'] ?? 'beginner';
            if (!in_array($prof, PROFICIENCIES, true)) $prof = 'beginner';
            $out[$sid] = ['proficiency' => $prof, 'experience' => null];
        }
    }
    return $out;
}

function save_skills(int $vid, array $skills): void {
    $existing = q('SELECT skill_id,verification_status FROM volunteer_skill WHERE volunteer_id=?', [$vid])->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($existing as $sid => $_) {
        if (!isset($skills[$sid]) && $existing[$sid] === 'claimed') q('DELETE FROM volunteer_skill WHERE volunteer_id=? AND skill_id=?', [$vid, $sid]);
    }
    foreach ($skills as $sid => $s) {
        q('INSERT INTO volunteer_skill (volunteer_id,skill_id,proficiency,experience_notes) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE proficiency=VALUES(proficiency), experience_notes=VALUES(experience_notes)', [$vid, $sid, $s['proficiency'], $s['experience']]);
    }
}

function field_err(array $err, string $k): string { return isset($err[$k]) ? '<div class="err">' . e($err[$k]) . '</div>' : ''; }
function val(array $v, string $k): string { return e($v[$k] ?? ''); }

function render_contact_fields(array $v, array $err): void { ?>
  <label for="contact_number">Contact number *</label>
  <input type="tel" id="contact_number" name="contact_number" value="<?= val($v, 'contact_number') ?>" required maxlength="20">
  <?= field_err($err, 'contact_number') ?>
  <label for="address">Address (barangay / city)</label>
  <input type="text" id="address" name="address" value="<?= val($v, 'address') ?>" maxlength="255">
  <div class="grid g2">
    <div><label for="emergency_name">Emergency contact name *</label>
      <input type="text" id="emergency_name" name="emergency_name" value="<?= val($v, 'emergency_name') ?>" required maxlength="120"><?= field_err($err, 'emergency_name') ?></div>
    <div><label for="emergency_contact">Emergency contact number *</label>
      <input type="tel" id="emergency_contact" name="emergency_contact" value="<?= val($v, 'emergency_contact') ?>" required maxlength="20"><?= field_err($err, 'emergency_contact') ?></div>
  </div>
<?php }

function render_full_fields(array $v, array $err, array $lk): void { ?>
  <h2>Personal Information</h2>
  <div class="grid g2">
    <div><label for="first_name">First name *</label><input type="text" id="first_name" name="first_name" value="<?= val($v, 'first_name') ?>" required maxlength="80"><?= field_err($err, 'first_name') ?></div>
    <div><label for="middle_name">Middle name</label><input type="text" id="middle_name" name="middle_name" value="<?= val($v, 'middle_name') ?>" maxlength="80"></div>
    <div><label for="last_name">Last name *</label><input type="text" id="last_name" name="last_name" value="<?= val($v, 'last_name') ?>" required maxlength="80"><?= field_err($err, 'last_name') ?></div>
    <div><label for="suffix">Suffix (Jr., III)</label><input type="text" id="suffix" name="suffix" value="<?= val($v, 'suffix') ?>" maxlength="10"></div>
    <div><label for="birth_date">Date of birth</label><input type="date" id="birth_date" name="birth_date" value="<?= val($v, 'birth_date') ?>"><?= field_err($err, 'birth_date') ?></div>
  </div>
  <?php render_contact_fields($v, $err); ?>
  <h2 class="mt">Volunteer Classification</h2>
  <div class="grid g2">
    <div><label for="volunteer_type">Volunteer type *</label>
      <select id="volunteer_type" name="volunteer_type" required>
        <option value="">-- Select --</option>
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
<?php }

function render_skills(array $lk, array $mine): void {
    $otherChecked = !empty($_POST['other_skill_check']);
    $otherName = e($_POST['other_skill_name'] ?? '');
    $otherProf = $_POST['other_skill_proficiency'] ?? 'beginner';
?>
  <h2 class="mt">Skills and Expertise</h2>
  <p class="hint">Tick the skills you can contribute and set your level. These are your own claims; the Extension Office may verify them against your training records.</p>
  <div class="skills-box">
    <?php foreach ($lk['skills'] as $s): $sid = (int)$s['skill_id']; $m = $mine[$sid] ?? null; ?>
      <div class="skill-row">
        <input class="skill-check" type="checkbox" id="sk<?= $sid ?>" name="skills[<?= $sid ?>]" value="1"<?= $m ? ' checked' : '' ?>>
        <label for="sk<?= $sid ?>" class="nolabel"><?= e($s['skill_name']) ?></label>
        <select name="proficiency[<?= $sid ?>]" aria-label="Level for <?= e($s['skill_name']) ?>">
          <?php foreach (PROFICIENCIES as $p): ?><option value="<?= $p ?>"<?= ($m['proficiency'] ?? 'beginner') === $p ? ' selected' : '' ?>><?= ucfirst($p) ?></option><?php endforeach; ?>
        </select>
      </div>
    <?php endforeach; ?>
    <div class="skill-row">
      <input class="skill-check" type="checkbox" id="sk_other" name="other_skill_check" value="1"<?= $otherChecked ? ' checked' : '' ?>>
      <label for="sk_other" class="nolabel">Others</label>
      <input type="text" id="other_skill_name" name="other_skill_name" placeholder="Specify skill..." value="<?= $otherName ?>" maxlength="100" style="flex:1;min-width:110px;padding:.3rem .5rem">
      <select name="other_skill_proficiency" aria-label="Level for Other skill">
        <?php foreach (PROFICIENCIES as $p): ?><option value="<?= $p ?>"<?= $otherProf === $p ? ' selected' : '' ?>><?= ucfirst($p) ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>
<?php }
