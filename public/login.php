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
  <title>Login | GRACE PORTAL- EVRMS</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', sans-serif; background: #F4F6F9; min-height: 100vh; display: flex; }
    .sso-page { display: flex; min-height: 100vh; width: 100%; }

    /* ===== LEFT HERO PANEL ===== */
    .hero-panel {
      flex: 1.1;
      background: linear-gradient(160deg, rgba(61,0,0,0.82) 0%, rgba(107,0,0,0.78) 45%, rgba(139,26,26,0.82) 100%), url('/assets/img/ucn_hero.jpg') center/cover no-repeat;
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      padding: 2.5rem 3rem;
      min-height: 100vh;
    }
    .hero-panel::before {
      content: '';
      position: absolute;
      inset: 0;
      background: radial-gradient(circle at center, rgba(0,0,0,0.15) 0%, rgba(45,3,11,0.55) 100%);
      z-index: 0;
    }
    .hero-panel > * { position: relative; z-index: 1; }

    .hero-uni-header {
      display: flex;
      align-items: center;
      gap: 1rem;
      background: rgba(0,0,0,0.35);
      border: 1px solid rgba(255,255,255,0.12);
      border-radius: 10px;
      padding: 0.85rem 1.2rem;
      margin-bottom: 2rem;
    }
    .hero-uni-seals { display: flex; gap: 0.5rem; align-items: center; }
    .seal-circle {
      width: 46px; height: 46px;
      background: rgba(255,255,255,0.15);
      border: 1.5px solid rgba(255,255,255,0.25);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      color: rgba(255,255,255,0.85);
      font-size: 1.2rem;
    }
    .hero-uni-text { color: rgba(255,255,255,0.9); }
    .hero-uni-text .republic { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.08em; color: rgba(255,255,255,0.6); }
    .hero-uni-text .uni-name { font-size: 0.92rem; font-weight: 700; line-height: 1.2; }
    .hero-uni-text .college { font-size: 0.72rem; color: rgba(255,255,255,0.65); }

    .hero-logo-area { margin-bottom: 1.75rem; display: flex; gap: .6rem; flex-wrap: wrap; }
    .ucn-logo-box {
      background: rgba(255,255,255,0.12);
      border: 1px solid rgba(255,255,255,0.2);
      border-radius: 8px;
      padding: 0.55rem 1rem;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      color: white;
      font-size: 0.82rem;
      font-weight: 600;
    }

    .hero-main { flex: 1; display: flex; flex-direction: column; justify-content: center; }
    .hero-badge {
      display: inline-flex; align-items: center; gap: 0.5rem;
      background: rgba(218,165,32,0.2);
      border: 1px solid rgba(218,165,32,0.4);
      border-radius: 20px;
      padding: 0.4rem 1rem;
      color: #F0C850;
      font-size: 0.75rem;
      font-weight: 600;
      letter-spacing: 0.05em;
      margin-bottom: 1.2rem;
      text-transform: uppercase;
      width: fit-content;
    }
    .hero-title {
      font-size: 2.65rem;
      font-weight: 900;
      color: #fff;
      line-height: 1.06;
      margin-bottom: 0.55rem;
      font-family: 'Poppins', sans-serif;
      letter-spacing: -0.5px;
    }
    .hero-title .grace { color: #F0C850; font-style: italic; }
    .hero-subtitle {
      font-size: 1.02rem;
      color: rgba(255,255,255,0.78);
      font-weight: 500;
      margin-bottom: 0.9rem;
      font-style: italic;
    }
    .hero-desc {
      font-size: 0.88rem;
      color: rgba(255,255,255,0.62);
      line-height: 1.7;
      max-width: 500px;
      margin-bottom: 2.2rem;
    }

    .hero-features { display: flex; gap: 0.75rem; margin-bottom: 2.2rem; flex-wrap: wrap; }
    .feat-card {
      flex: 1; min-width: 140px;
      background: rgba(255,255,255,0.08);
      border: 1px solid rgba(255,255,255,0.14);
      border-radius: 10px;
      padding: 1rem;
      backdrop-filter: blur(4px);
    }
    .feat-card .feat-icon {
      width: 32px; height: 32px;
      background: rgba(218,165,32,0.2);
      border-radius: 6px;
      display: flex; align-items: center; justify-content: center;
      color: #F0C850;
      font-size: 0.85rem;
      margin-bottom: 0.6rem;
    }
    .feat-card .feat-title { font-size: 0.7rem; font-weight: 700; color: #F0C850; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 0.3rem; }
    .feat-card .feat-desc { font-size: 0.72rem; color: rgba(255,255,255,0.62); line-height: 1.5; }

    .hero-footer {
      display: flex; justify-content: space-between; align-items: center;
      border-top: 1px solid rgba(255,255,255,0.12);
      padding-top: 1.1rem;
      font-size: 0.72rem;
      color: rgba(255,255,255,0.48);
      flex-wrap: wrap;
      gap: .5rem;
    }
    .hero-footer .location { display: flex; align-items: center; gap: 0.4rem; }
    .hero-footer .motto { letter-spacing: 0.12em; font-weight: 600; color: rgba(255,255,255,0.55); }

    /* ===== RIGHT SSO FORM PANEL ===== */
    .sso-panel {
      flex: 0.9;
      background: #F4F6F9;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 2.5rem;
      min-height: 100vh;
      overflow-y: auto;
    }
    .sso-card { width: 100%; max-width: 480px; }

    .sso-header {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin-bottom: 1.6rem;
      background: white;
      border: 1px solid #E5E7EB;
      border-radius: 10px;
      padding: 0.85rem 1.1rem;
      box-shadow: 0 1px 4px rgba(0,0,0,0.05);
    }
    .sso-logo {
      width: 40px; height: 40px;
      background: linear-gradient(135deg, #8B1A1A, #6B0000);
      border-radius: 8px;
      display: flex; align-items: center; justify-content: center;
      color: #F0C850;
      font-weight: 800;
      font-size: 0.78rem;
      font-family: 'Poppins', sans-serif;
      flex-shrink: 0;
    }
    .sso-header-text { flex: 1; }
    .sso-header-text .sso-name { font-size: 0.78rem; font-weight: 700; color: #1F2937; }
    .sso-header-text .sso-sub { font-size: 0.68rem; color: #6B7280; }
    .ay-badge {
      background: #ECFDF5; color: #047857;
      border: 1px solid #A7F3D0;
      border-radius: 12px;
      padding: 0.25rem 0.7rem;
      font-size: 0.68rem;
      font-weight: 600;
      white-space: nowrap;
    }
    .ay-badge::before { content: '● '; }

    .sso-title { font-size: 1.7rem; font-weight: 800; color: #111827; margin-bottom: 0.35rem; font-family: 'Poppins', sans-serif; }
    .sso-subtitle { font-size: 0.84rem; color: #6B7280; line-height: 1.5; margin-bottom: 1.25rem; }

    .auth-alert {
      background: #FEF2F2;
      border: 1px solid #FECACA;
      border-left: 4px solid #DC2626;
      border-radius: 8px;
      padding: 0.85rem 1rem;
      margin-bottom: 1.15rem;
      display: flex;
      gap: 0.6rem;
      align-items: flex-start;
    }
    .auth-alert.ok { background: #ECFDF5; border-color: #A7F3D0; border-left-color: #059669; }
    .auth-alert-icon { color: #DC2626; font-size: 0.9rem; margin-top: 2px; flex-shrink: 0; }
    .auth-alert.ok .auth-alert-icon { color: #059669; }
    .auth-alert-content .alert-title { font-size: 0.76rem; font-weight: 700; color: #991B1B; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 0.15rem; }
    .auth-alert.ok .alert-title { color: #065F46; }
    .auth-alert-content .alert-msg { font-size: 0.8rem; color: #B91C1C; }
    .auth-alert.ok .alert-msg { color: #047857; }

    .sso-form { display: flex; flex-direction: column; gap: 1rem; }
    .sso-field label {
      display: block;
      font-size: 0.72rem;
      font-weight: 700;
      color: #374151;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      margin: 0 0 0.4rem;
    }
    .sso-field label .req { color: #DC2626; }
    .sso-field .field-wrap { position: relative; }
    .sso-field .field-icon {
      position: absolute; left: 0.9rem; top: 50%; transform: translateY(-50%);
      color: #9CA3AF; font-size: 0.82rem;
    }
    .sso-field .field-hint { font-size: 0.7rem; color: #9CA3AF; margin-top: 0.35rem; }
    .sso-input {
      width: 100%;
      padding: 0.72rem 1rem 0.72rem 2.6rem !important;
      border: 1.5px solid #D1D5DB;
      border-radius: 8px;
      font-size: 0.88rem;
      color: #1F2937;
      background: white;
      transition: border-color 0.2s, box-shadow 0.2s;
      font-family: 'Inter', sans-serif;
    }
    .sso-input:focus { outline: none; border-color: #8B1A1A; box-shadow: 0 0 0 3px rgba(139,26,26,0.1); }
    .sso-input.password-input { padding-right: 5.5rem !important; }
    .case-note { position: absolute; right: 0.9rem; top: 50%; transform: translateY(-50%); font-size: 0.68rem; color: #9CA3AF; }

    .sso-check-row { display: flex; justify-content: space-between; align-items: center; }
    .sso-check-label { display: flex; align-items: center; gap: 0.5rem; font-size: 0.82rem; color: #374151; cursor: pointer; font-weight: 500; text-transform: none; letter-spacing: 0; margin: 0; }
    .sso-check-label input[type="checkbox"] { width: 14px; height: 14px; accent-color: #8B1A1A; }
    .forgot-link { font-size: 0.82rem; color: #8B1A1A; font-weight: 600; text-decoration: none; }
    .forgot-link:hover { text-decoration: underline; }

    .sso-submit {
      width: 100%;
      padding: 0.9rem;
      background: linear-gradient(135deg, #8B1A1A, #6B0000);
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 0.95rem;
      font-weight: 700;
      font-family: 'Poppins', sans-serif;
      cursor: pointer;
      transition: opacity 0.2s, transform 0.15s;
      display: flex; align-items: center; justify-content: center; gap: 0.5rem;
      box-shadow: 0 4px 14px rgba(139, 26, 26, 0.3);
    }
    .sso-submit:hover { opacity: 0.92; transform: translateY(-1px); }

    .personas-box {
      background: white;
      border: 1px solid #E5E7EB;
      border-radius: 8px;
      padding: 0.85rem 1rem;
      margin-top: 1rem;
    }
    .personas-title {
      display: flex; align-items: center; gap: 0.4rem;
      font-size: 0.72rem; font-weight: 700; color: #374151;
      text-transform: uppercase; letter-spacing: 0.06em;
      margin-bottom: 0.5rem;
    }
    .personas-title i { color: #DC2626; }
    .personas-list { display: flex; flex-wrap: wrap; gap: 0.4rem; }
    .persona-tag {
      font-size: 0.73rem;
      color: #6B7280;
      background: #F3F4F6;
      border: 1px solid #E5E7EB;
      border-radius: 4px;
      padding: 0.2rem 0.55rem;
    }

    .demo-divider { text-align: center; position: relative; margin: 0.85rem 0; }
    .demo-divider::before { content: ''; position: absolute; top: 50%; left: 0; right: 0; height: 1px; background: #E5E7EB; }
    .demo-divider span { position: relative; background: #F4F6F9; padding: 0 0.6rem; font-size: 0.73rem; color: #9CA3AF; }
    .demo-btns { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .demo-btn {
      flex: 1;
      padding: 0.5rem 0.65rem;
      border: 1.5px solid #D1D5DB;
      border-radius: 6px;
      background: white;
      font-size: 0.73rem;
      font-weight: 600;
      color: #374151;
      cursor: pointer;
      transition: all 0.15s;
      text-align: center;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: .35rem;
    }
    .demo-btn:hover { border-color: #8B1A1A; color: #8B1A1A; background: #FEF2F2; }

    .sso-foot {
      margin-top: 1.4rem;
      text-align: center;
      font-size: 0.7rem;
      color: #9CA3AF;
      line-height: 1.8;
    }
    .sso-foot a { color: #8B1A1A; text-decoration: none; font-weight: 600; }
    .sso-foot a:hover { text-decoration: underline; }
    .sso-foot .cert { display: flex; align-items: center; justify-content: center; gap: 0.45rem; margin-bottom: 0.4rem; flex-wrap: wrap; }
    .cert-badge {
      display: inline-flex; align-items: center; gap: 0.3rem;
      font-size: 0.67rem; color: #6B7280;
      border: 1px solid #E5E7EB;
      background: #fff;
      border-radius: 4px;
      padding: 0.15rem 0.5rem;
    }
    .cert-badge i { color: #059669; font-size: 0.65rem; }
    .team-credit { font-size: 0.68rem; color: #9CA3AF; margin-top: 0.45rem; }

    @media (max-width: 920px) {
      .hero-panel { display: none; }
      .sso-panel { flex: 1; }
    }
  </style>
</head>
<body>
<div class="sso-page">

  <!-- ===== LEFT HERO PANEL ===== -->
  <div class="hero-panel">
    <div class="hero-uni-header">
      <div class="hero-uni-seals">
        <div class="seal-circle"><i class="fas fa-sun"></i></div>
        <div class="seal-circle"><i class="fas fa-university"></i></div>
      </div>
      <div class="hero-uni-text">
        <div class="republic">Republic of the Philippines</div>
        <div class="uni-name">University of Camarines Norte</div>
        <div class="college">Extension Services Office &bull; From Classroom to Communities</div>
      </div>
    </div>

    <div class="hero-logo-area">
      <div class="ucn-logo-box">
        <i class="fas fa-shield-halved"></i>
        <span>UCN — Extension Office</span>
      </div>
      <a href="/index.php" class="ucn-logo-box" style="color:#F0C850;border-color:rgba(240,200,80,.35)">
        <i class="fas fa-house"></i>
        <span>Public Home</span>
      </a>
    </div>

    <div class="hero-main">
      <div class="hero-badge">
        <i class="fas fa-star"></i>
        From Classroom to Communities
      </div>
      <h1 class="hero-title"><span class="grace">GRACE PORTAL</span>- EVRMS</h1>
      <p class="hero-subtitle">Extension Volunteer Registration &amp; Management System</p>
      <p class="hero-desc">A centralized institutional platform for student and non-teaching personnel volunteer registration, skills &amp; training profiling, extension activity assignments, and participation monitoring.</p>

      <div class="hero-features">
        <div class="feat-card">
          <div class="feat-icon"><i class="fas fa-id-card-clip"></i></div>
          <div class="feat-title">Skills Profiling</div>
          <div class="feat-desc">Centralized directory of volunteer skills, proficiency, and verified trainings.</div>
        </div>
        <div class="feat-card">
          <div class="feat-icon"><i class="fas fa-people-group"></i></div>
          <div class="feat-title">Activity Matching</div>
          <div class="feat-desc">Coordinate and assign qualified volunteers to community extension programs.</div>
        </div>
        <div class="feat-card">
          <div class="feat-icon"><i class="fas fa-chart-line"></i></div>
          <div class="feat-title">Progress &amp; Certificates</div>
          <div class="feat-desc">Track attendance, participation milestones, and official certificates.</div>
        </div>
      </div>
    </div>

    <div class="hero-footer">
      <div class="location">
        <i class="fas fa-map-marker-alt"></i>
        UCN Main Campus, F. Pimentel Avenue, Daet, Camarines Norte
      </div>
      <div class="motto">INNOVATE · LEAD · TRANSFORM</div>
    </div>
  </div>

  <!-- ===== RIGHT SSO FORM PANEL ===== -->
  <div class="sso-panel">
    <div class="sso-card">

      <div class="sso-header">
        <div class="sso-logo">GP</div>
        <div class="sso-header-text">
          <div class="sso-name">GRACE PORTAL- EVRMS</div>
          <div class="sso-sub">University of Camarines Norte &bull; Extension Office</div>
        </div>
        <div class="ay-badge">AY 2026–2027</div>
      </div>

      <h2 class="sso-title">Account Sign In</h2>
      <p class="sso-subtitle">Authenticate with your registered volunteer email or Extension Office administrative credential.</p>

      <?php foreach ($flashes as [$t, $m]): ?>
      <div class="auth-alert <?= $t === 'success' ? 'ok' : '' ?>">
        <div class="auth-alert-icon"><i class="fas <?= $t === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i></div>
        <div class="auth-alert-content">
          <div class="alert-title"><?= $t === 'success' ? 'Notice' : 'Authentication Notice' ?></div>
          <div class="alert-msg"><?= e($m) ?></div>
        </div>
      </div>
      <?php endforeach; ?>

      <form class="sso-form" method="post" autocomplete="on">
        <?= csrf_field() ?>

        <div class="sso-field">
          <label for="sso-email">Institutional or Registered Email / Username <span class="req">*</span></label>
          <div class="field-wrap">
            <i class="fas fa-envelope field-icon"></i>
            <input type="text" id="sso-email" name="email" class="sso-input" placeholder="volunteer@ucn.edu.ph" required>
          </div>
          <div class="field-hint">Use the email address you registered with or your Extension Office account.</div>
        </div>

        <div class="sso-field">
          <label for="sso-password">Password <span class="req">*</span></label>
          <div class="field-wrap">
            <i class="fas fa-lock field-icon"></i>
            <input type="password" id="sso-password" name="password" class="sso-input password-input" placeholder="••••••••••••" required>
            <span class="case-note">Case-sensitive</span>
          </div>
        </div>

        <div class="sso-check-row">
          <label class="sso-check-label">
            <input type="checkbox" id="remember-ws">
            Remember this workstation
          </label>
          <a href="/register.php" class="forgot-link">Create Volunteer Account &rarr;</a>
        </div>

        <button type="submit" class="sso-submit">
          Sign In to GRACE PORTAL- EVRMS &rarr;
        </button>
      </form>

      <div class="sso-foot">
        <div class="cert">
          <span class="cert-badge"><i class="fas fa-shield-halved"></i> Protected by UCN IT Security Policy</span>
          <span class="cert-badge"><i class="fas fa-lock"></i> 256-Bit TLS Encryption</span>
          <span class="cert-badge"><i class="fas fa-certificate"></i> ISO 9001:2015 QMS Audited</span>
        </div>
        <div>
          <a href="/index.php">Home</a> &nbsp;•&nbsp;
          <a href="/about.php">About the Program</a> &nbsp;•&nbsp;
          <a href="/register.php">Volunteer Registration</a>
        </div>
        <div class="team-credit">
          University of Camarines Norte &bull; Extension Office
        </div>
      </div>

    </div>
  </div>
</div>
</body>
</html>
