<?php
require __DIR__ . '/../includes/bootstrap.php';
csrf_check();

if ($u = current_user()) redirect((int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/admin/dashboard.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $row = q('SELECT * FROM user_account WHERE email=?', [$email])->fetch();
    $generic = 'Authentication Failed: Invalid email or password. Please try again.';
    if ($row && $row['account_status'] === 'locked') {
        flash('error', 'This account is locked after too many failed attempts. Contact the Extension Office.');
    } elseif ($row && $row['account_status'] === 'disabled') {
        flash('error', 'This account has been disabled. Contact the Extension Office.');
    } elseif ($row && password_verify($pass, $row['password_hash'])) {
        q('UPDATE user_account SET failed_logins=0,last_login_at=NOW() WHERE user_id=?', [$row['user_id']]);
        login_user((int)$row['user_id']);
        audit((int)$row['user_id'], 'login', 'user_account', (int)$row['user_id']);
        redirect((int)$row['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/admin/dashboard.php');
    } else {
        if ($row) {
            q('UPDATE user_account SET failed_logins=failed_logins+1, account_status=IF(failed_logins+1>=5,"locked",account_status) WHERE user_id=?', [$row['user_id']]);
        }
        flash('error', $generic);
    }
    redirect('/login.php');
}
$flashes = flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" href="/assets/img/esd_logo.png">
  <title>Sign In | GRACE PORTAL: Extension Volunteer Registration for Students and Non-Teaching Personnel</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: var(--sans);
      background: #F4F6F9;
      min-height: 100vh;
      display: flex;
    }
    .auth-shell {
      display: flex;
      min-height: 100vh;
      width: 100%;
    }

    /* ===== LEFT INSTITUTIONAL PANEL (CLEAN, NO REDUNDANCY) ===== */
    .auth-hero {
      flex: 1.05;
      background:
        linear-gradient(155deg, rgba(45, 3, 11, 0.90) 0%, rgba(93, 11, 27, 0.85) 55%, rgba(74, 7, 20, 0.92) 100%),
        url('/assets/img/ucn_hero.jpg') center/cover no-repeat;
      color: #fff;
      padding: 2.25rem 3rem;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      position: relative;
    }
    .auth-hero-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      flex-wrap: wrap;
    }
    .auth-home-btn {
      display: inline-flex;
      align-items: center;
      gap: .45rem;
      color: #F4C45E;
      font-size: .82rem;
      font-weight: 700;
      padding: .45rem .9rem;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.08);
      border: 1px solid rgba(244, 196, 94, 0.35);
      transition: background .15s;
    }
    .auth-home-btn:hover {
      background: rgba(255, 255, 255, 0.16);
      color: #fff;
    }
    .auth-ay {
      font-size: .74rem;
      font-weight: 700;
      color: rgba(255, 255, 255, 0.78);
      letter-spacing: .06em;
      text-transform: uppercase;
    }

    .auth-hero-center {
      max-width: 490px;
      margin: auto 0;
      padding: 2rem 0;
    }
    .auth-round-logo {
      width: 96px;
      height: 96px;
      border-radius: 50%;
      background: #fff;
      border: 3px solid rgba(244, 196, 94, 0.8);
      box-shadow: 0 12px 30px rgba(0, 0, 0, 0.32);
      overflow: hidden;
      margin-bottom: 1.35rem;
    }
    .auth-round-logo img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 50%;
      display: block;
    }
    .auth-uni-eyebrow {
      font-size: .75rem;
      font-weight: 700;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: #F4C45E;
      margin-bottom: .45rem;
    }
    .auth-hero-title {
      font-family: var(--serif);
      font-size: 2.75rem;
      font-weight: 700;
      line-height: 1.05;
      color: #fff;
      margin-bottom: .55rem;
    }
    .auth-hero-sub {
      font-size: 1.05rem;
      color: rgba(255, 255, 255, 0.9);
      line-height: 1.5;
      margin-bottom: 1.5rem;
    }
    .auth-points {
      list-style: none;
      display: flex;
      flex-direction: column;
      gap: .65rem;
      font-size: .9rem;
      color: rgba(255, 255, 255, 0.85);
    }
    .auth-points li {
      display: flex;
      align-items: center;
      gap: .6rem;
    }
    .auth-points i {
      color: #F4C45E;
      font-size: .9rem;
    }

    .auth-hero-foot {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: .75rem;
      padding-top: 1.15rem;
      border-top: 1px solid rgba(255, 255, 255, 0.14);
      font-size: .76rem;
      color: rgba(255, 255, 255, 0.72);
    }

    /* ===== RIGHT SIGN-IN PANEL ===== */
    .auth-form-panel {
      flex: 0.95;
      background: #F8F9FC;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem;
    }
    .auth-card {
      width: 100%;
      max-width: 430px;
      background: #fff;
      border: 1px solid #E4E7EF;
      border-radius: 18px;
      padding: 2.1rem 2rem;
      box-shadow: 0 14px 36px rgba(17, 24, 39, 0.06);
    }
    .auth-card-head {
      display: flex;
      align-items: center;
      gap: .85rem;
      margin-bottom: 1.4rem;
    }
    .auth-card-logo {
      width: 48px;
      height: 48px;
      border-radius: 50%;
      overflow: hidden;
      border: 2px solid #E5A93C;
      background: #fff;
      flex-shrink: 0;
    }
    .auth-card-logo img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 50%;
      display: block;
    }
    .auth-card h2 {
      font-family: var(--serif);
      font-size: 1.65rem;
      color: #111827;
      margin: 0;
      line-height: 1.15;
    }
    .auth-card-sub {
      font-size: .84rem;
      color: var(--muted);
      margin-top: .15rem;
    }

    .auth-alert {
      display: flex;
      gap: .65rem;
      align-items: flex-start;
      padding: .8rem .95rem;
      border-radius: 10px;
      font-size: .84rem;
      margin-bottom: 1.15rem;
      background: #FEF2F2;
      border: 1px solid #FECACA;
      color: #991B1B;
    }
    .auth-alert.ok {
      background: #ECFDF5;
      border-color: #A7F3D0;
      color: #065F46;
    }

    .auth-field { margin-bottom: 1rem; }
    .auth-field label {
      display: block;
      font-size: .74rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: .05em;
      color: #374151;
      margin-bottom: .4rem;
    }
    .input-icon-wrap {
      position: relative;
    }
    .input-icon-wrap i {
      position: absolute;
      left: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: #9CA3AF;
      font-size: .9rem;
    }
    .input-icon-wrap input {
      width: 100%;
      padding: .72rem .9rem .72rem 2.35rem;
      border: 1px solid #D1D5DB;
      border-radius: 10px;
      font-size: .92rem;
      font-family: inherit;
      background: #F9FAFB;
      color: #111827;
      transition: border-color .15s, background .15s, box-shadow .15s;
    }
    .input-icon-wrap input:focus {
      outline: none;
      background: #fff;
      border-color: var(--maroon-800);
      box-shadow: 0 0 0 3px rgba(93, 11, 27, 0.1);
    }

    .auth-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: .82rem;
      margin: .35rem 0 1.25rem;
      gap: .5rem;
      flex-wrap: wrap;
    }
    .auth-row label {
      display: inline-flex;
      align-items: center;
      gap: .4rem;
      margin: 0;
      color: #4B5563;
      font-weight: 500;
      text-transform: none;
      cursor: pointer;
    }
    .auth-row a {
      color: var(--maroon-800);
      font-weight: 700;
    }

    .auth-submit {
      width: 100%;
      padding: .82rem 1rem;
      border: 0;
      border-radius: 10px;
      background: linear-gradient(135deg, var(--maroon-800), var(--maroon-950));
      color: #fff;
      font-size: .94rem;
      font-weight: 700;
      cursor: pointer;
      transition: transform .12s, box-shadow .15s;
      box-shadow: 0 6px 18px rgba(74, 7, 20, 0.22);
    }
    .auth-submit:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(74, 7, 20, 0.28);
    }

    .auth-card-foot {
      margin-top: 1.35rem;
      padding-top: 1rem;
      border-top: 1px solid #EEF1F6;
      text-align: center;
      font-size: .8rem;
      color: var(--muted);
    }
    .auth-card-foot a {
      color: var(--maroon-800);
      font-weight: 600;
    }

    @media (max-width: 900px) {
      .auth-hero { display: none; }
      .auth-form-panel { flex: 1; padding: 1rem; }
      .auth-card { padding: 1.5rem 1.25rem; border-radius: 14px; }
      .input-icon-wrap input { font-size: 16px; min-height: 44px; }
      .auth-submit { min-height: 44px; }
    }
  </style>
</head>
<body>
<div class="auth-shell">

  <!-- LEFT PANEL -->
  <section class="auth-hero">
    <div class="auth-hero-top">
      <a href="/index.php" class="auth-home-btn"><i class="fas fa-arrow-left"></i> Back to Home</a>
      <span class="auth-ay">A.Y. 2026–2027</span>
    </div>

    <div class="auth-hero-center">
      <div class="auth-round-logo">
        <img src="/assets/img/esd_logo.png" alt="Extension Services Division Logo">
      </div>
      <div class="auth-uni-eyebrow">University of Camarines Norte &bull; Extension Services Division</div>
      <h1 class="auth-hero-title">GRACE PORTAL</h1>
      <p class="auth-hero-sub">Extension Volunteer Registration for Students and Non-Teaching Personnel</p>
      <ul class="auth-points">
        <li><i class="fas fa-circle-check"></i> Join accredited community outreach programs</li>
        <li><i class="fas fa-circle-check"></i> Track your skills, trainings, and service points</li>
        <li><i class="fas fa-circle-check"></i> Download official extension certificates</li>
      </ul>
    </div>

    <div class="auth-hero-foot">
      <span><i class="fas fa-map-marker-alt"></i> UCN Main Campus, Daet, Camarines Norte</span>
      <span>From Classroom to Communities</span>
    </div>
  </section>

  <!-- RIGHT SIGN-IN FORM PANEL -->
  <section class="auth-form-panel">
    <div class="auth-card">
      <div class="auth-card-head">
        <div class="auth-card-logo">
          <img src="/assets/img/esd_logo.png" alt="Extension Services Division Logo">
        </div>
        <div>
          <h2>Account Sign In</h2>
          <div class="auth-card-sub">Volunteer or Extension Office account</div>
        </div>
      </div>

      <?php foreach ($flashes as [$t, $m]): ?>
        <div class="auth-alert <?= $t === 'success' ? 'ok' : '' ?>">
          <i class="fas <?= $t === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>" style="margin-top:2px"></i>
          <span><?= e($m) ?></span>
        </div>
      <?php endforeach; ?>

      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <div class="auth-field">
          <label for="sso-email">Email or Username</label>
          <div class="input-icon-wrap">
            <i class="fas fa-envelope"></i>
            <input type="text" id="sso-email" name="email" placeholder="yourname@gmail.com" required>
          </div>
        </div>

        <div class="auth-field">
          <label for="sso-password">Password</label>
          <div class="input-icon-wrap">
            <i class="fas fa-lock"></i>
            <input type="password" id="sso-password" name="password" placeholder="Enter your password" required>
          </div>
        </div>

        <div class="auth-row">
          <label><input type="checkbox" id="remember-ws"> Remember me</label>
          <a href="/register.php">Create Volunteer Account &rarr;</a>
        </div>

        <button type="submit" class="auth-submit">Sign In &rarr;</button>
      </form>

      <div class="auth-card-foot">
        <a href="/index.php">Home</a> &nbsp;&bull;&nbsp;
        <a href="/rankings.php">Top Volunteers</a> &nbsp;&bull;&nbsp;
        <a href="/register.php">Register</a>
      </div>
    </div>
  </section>

</div>
</body>
</html>
