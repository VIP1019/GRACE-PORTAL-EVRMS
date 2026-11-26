<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/volunteer_lib.php';
csrf_check();

if ($u = current_user()) redirect((int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/admin/dashboard.php');

$lk = lookups();
$err = [];
$v = [
    'volunteer_type' => in_array($_GET['type'] ?? '', ['student', 'non_teaching'], true) ? $_GET['type'] : 'student',
    'college_id' => (int)($_GET['college_id'] ?? ($lk['colleges'][0]['college_id'] ?? 1)),
    'program_id' => (int)($_GET['program_id'] ?? 0),
    'year_level' => (int)($_GET['year_level'] ?? 0),
];
$mine = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = $_POST;
    [$err, $d] = validate_volunteer($_POST, true, $lk);
    $mine = parse_skills($_POST, $lk);

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pw = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password2'] ?? '');
    if ($email === '' || strlen($email) > 190) $err['email'] = 'Enter a valid email address or username.';
    elseif (q('SELECT 1 FROM user_account WHERE email=?', [$email])->fetch()) $err['email'] = 'This email/username is already registered.';
    if (strlen($pw) < 6) $err['password'] = 'Password must be at least 6 characters.';
    if ($pw !== $pw2) $err['password2'] = 'Passwords do not match.';
    if (empty($_POST['consent'])) $err['consent'] = 'You must accept the data privacy and accuracy declaration.';
    if (!empty($_POST['other_skill_check']) && !s_in($_POST, 'other_skill_name', 100)) {
        $err['skills'] = 'Please specify your custom skill under "Others".';
    } elseif (!$mine) {
        $err['skills'] = 'Select at least one skill.';
    }

    if (!$err) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('INSERT INTO user_account (email,password_hash,role_id) VALUES (?,?,3)', [$email, password_hash($pw, PASSWORD_DEFAULT)]);
            $uid = (int)$pdo->lastInsertId();
            q('INSERT INTO volunteer (user_id,first_name,middle_name,last_name,suffix,contact_number,email,birth_date,address,emergency_name,emergency_contact,
                 volunteer_type,college_id,program_id,student_number,year_level,designation,office_unit,registration_status,active_status,privacy_consent_at,submitted_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,"accepted","active",NOW(),NOW())',
              [$uid, $d['first_name'], $d['middle_name'], $d['last_name'], $d['suffix'], $d['contact_number'], $email, $d['birth_date'], $d['address'],
               $d['emergency_name'], $d['emergency_contact'], $d['volunteer_type'], $d['college_id'], $d['program_id'], $d['student_number'],
               $d['year_level'], $d['designation'], $d['office_unit']]);
            $vid = (int)$pdo->lastInsertId();
            q('UPDATE volunteer SET volunteer_code=? WHERE volunteer_id=?', [sprintf('VOL-%s-%05d', date('Y'), $vid), $vid]);
            save_skills($vid, $mine);
            q('INSERT INTO volunteer_status_history (volunteer_id,old_status,new_status,remark,changed_by) VALUES (?,NULL,"accepted","Account registered and automatically activated",?)', [$vid, $uid]);
            notify($uid, 'registration', 'Welcome to CCMS G.R.A.C.E. Volunteers!', 'Your volunteer account is active. You can now view activities, track your progress, and manage your skills.', '/volunteer/dashboard.php');
            foreach (q('SELECT user_id FROM user_account WHERE role_id IN (1,2) AND account_status="active"')->fetchAll(PDO::FETCH_COLUMN) as $aid) {
                notify((int)$aid, 'registration', 'New volunteer registered', $d['first_name'] . ' ' . $d['last_name'] . ' registered as an active volunteer.', '/admin/volunteer.php?id=' . $vid);
            }
            audit($uid, 'register', 'volunteer', $vid);
            $pdo->commit();
            login_user($uid);
            flash('success', 'Welcome! Your volunteer account has been created and is now Active.');
            redirect('/volunteer/dashboard.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            if (cfg('debug')) throw $ex;
            $err['form'] = 'Something went wrong. Please try again.';
        }
    }
}

page_header('Volunteer Registration');
?>
<h1>Volunteer Registration</h1>
<?php if (!empty($err)): ?>
  <div class="alert alert-error" style="flex-direction:column;align-items:flex-start">
    <div><i class="fas fa-triangle-exclamation"></i> <strong>Please fix the following before submitting:</strong></div>
    <ul style="margin:.4rem 0 0 1.4rem;padding:0;list-style:disc">
      <?php foreach ($err as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>
<form method="post" class="card" novalidate>
  <?= csrf_field() ?>
  <h2>Account</h2>
  <div class="grid g2">
    <div><label for="email">Email or Username (used to log in) *</label><input type="text" id="email" name="email" value="<?= val($v, 'email') ?>" required maxlength="190" autocomplete="username"><?= field_err($err, 'email') ?></div>
    <div></div>
    <div><label for="password">Password *</label><input type="password" id="password" name="password" value="<?= val($v, 'password') ?>" required autocomplete="new-password"><div class="hint">At least 6 characters.</div><?= field_err($err, 'password') ?></div>
    <div><label for="password2">Confirm password *</label><input type="password" id="password2" name="password2" value="<?= val($v, 'password2') ?>" required autocomplete="new-password"><?= field_err($err, 'password2') ?></div>
  </div>
  <?php render_full_fields($v, $err, $lk); ?>
  <?php render_skills($lk, $mine); echo field_err($err, 'skills'); ?>
  <p class="hint">You can add training records and certificates from your portal after registering.</p>
  <label><input type="checkbox" name="consent" value="1"<?= !empty($v['consent']) ? ' checked' : '' ?>> I confirm the information is true and I consent to the Extension Office collecting and processing my personal data for volunteer management. *</label>
  <?= field_err($err, 'consent') ?>
  <p><button class="btn" type="submit">Submit registration</button></p>
</form>
<script src="/assets/js/app.js"></script>
<?php page_footer();
