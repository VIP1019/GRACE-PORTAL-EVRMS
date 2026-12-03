<?php
declare(strict_types=1);

$CONFIG = require __DIR__ . '/../config/config.php';

ini_set('display_errors', $CONFIG['debug'] ? '1' : '0');
error_reporting(E_ALL);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $isHttps]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; script-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://images.unsplash.com;");

const ROLE_COORDINATOR = 1;
const ROLE_PERSONNEL = 2;
const ROLE_VOLUNTEER = 3;

function cfg(string $k) { global $CONFIG; return $CONFIG[$k] ?? null; }

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function redirect(string $url): never { header('Location: ' . $url); exit; }

// ---- CSRF ----
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_POST['csrf'] ?? '';
        if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
            http_response_code(419);
            exit('Invalid or expired form. Please go back and try again.');
        }
    }
}

// ---- Flash ----
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---- Auth ----
function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $idle = cfg('session_idle_minutes') * 60;
    if (time() - ($_SESSION['last'] ?? 0) > $idle) { logout_user(); return null; }
    $_SESSION['last'] = time();
    static $u = null;
    if ($u === null) {
        $u = q('SELECT user_id,email,role_id,full_name,account_status,must_change_password FROM user_account WHERE user_id=?', [$_SESSION['uid']])->fetch() ?: null;
        if (!$u || $u['account_status'] !== 'active') { logout_user(); return null; }
    }
    return $u;
}
function login_user(int $uid): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['last'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
function logout_user(): void {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}
function require_role(array $roles): array {
    $u = current_user();
    if (!$u) { flash('error', 'Please log in.'); redirect('/login.php'); }
    if (!in_array((int)$u['role_id'], $roles, true)) { http_response_code(403); exit('403 Forbidden: you do not have access to this page.'); }
    return $u;
}
function require_admin(): array { return require_role([ROLE_COORDINATOR, ROLE_PERSONNEL]); }
function require_volunteer(): array { return require_role([ROLE_VOLUNTEER]); }

function can_decide(array $u): bool {
    return (int)$u['role_id'] === ROLE_COORDINATOR || (cfg('personnel_can_decide') && (int)$u['role_id'] === ROLE_PERSONNEL);
}

function audit(?int $uid, string $action, string $entity, ?int $eid, $old = null, $new = null): void {
    q('INSERT INTO audit_log (user_id,action,entity,entity_id,old_values,new_values,ip_address) VALUES (?,?,?,?,?,?,?)',
      [$uid, $action, $entity, $eid, $old === null ? null : json_encode($old), $new === null ? null : json_encode($new), $_SERVER['REMOTE_ADDR'] ?? null]);
}

function notify(int $uid, string $type, string $title, ?string $body = null, ?string $link = null, bool $sendEmail = false): void {
    q('INSERT INTO notification (user_id,type,title,body,link) VALUES (?,?,?,?,?)', [$uid, $type, $title, $body, $link]);
    $nid = (int)db()->lastInsertId();
    // Only send Gmail for important individual notifications explicitly marked with $sendEmail = true
    if (!$sendEmail) return;

    $userRow = q('SELECT u.role_id, u.email, u.full_name, v.first_name, v.email AS vol_email
                  FROM user_account u
                  LEFT JOIN volunteer v ON v.user_id=u.user_id
                  WHERE u.user_id=?', [$uid])->fetch();
    if (!$userRow) return;

    // Strictly use this specific individual's own email address
    $targetEmail = '';
    if ((int)$userRow['role_id'] === ROLE_VOLUNTEER && !empty($userRow['vol_email']) && filter_var($userRow['vol_email'], FILTER_VALIDATE_EMAIL)) {
        $targetEmail = trim((string)$userRow['vol_email']);
    } elseif (!empty($userRow['email']) && filter_var($userRow['email'], FILTER_VALIDATE_EMAIL)) {
        $targetEmail = trim((string)$userRow['email']);
    }

    if ($targetEmail !== '') {
        $firstName = trim((string)($userRow['first_name'] ?: $userRow['full_name'] ?: 'Volunteer'));
        $personalBody = "Hello " . $firstName . ",\n\n" . (string)($body ?? $title);
        require_once __DIR__ . '/mailer_lib.php';
        [$ok, $_err] = send_gmail_notification($targetEmail, $title, $personalBody, $link);
        if ($ok && $nid) {
            q('UPDATE notification SET emailed_at=NOW() WHERE notification_id=?', [$nid]);
        }
    }
}

function status_label(string $s): string { return ucwords(str_replace('_', ' ', $s)); }
function status_chip(string $s): string { return '<span class="chip chip-' . e($s) . '">' . e(status_label($s)) . '</span>'; }
function full_name(array $v): string {
    $suf = trim((string)($v['suffix'] ?? ''));
    if (strtolower($suf) === 'n/a' || strtolower($suf) === 'none' || $suf === '-') $suf = '';
    return trim($v['first_name'] . ' ' . ($v['middle_name'] ? $v['middle_name'] . ' ' : '') . $v['last_name'] . ($suf !== '' ? ' ' . $suf : ''));
}

function vol_initials(array $v): string {
    return strtoupper(substr((string)($v['first_name'] ?? 'V'), 0, 1) . substr((string)($v['last_name'] ?? ''), 0, 1));
}
function vol_avatar_url(array $v): ?string {
    return !empty($v['photo_file_id']) ? '/media.php?id=' . (int)$v['photo_file_id'] : null;
}
function vol_cover_style(array $v): string {
    if (!empty($v['cover_file_id'])) {
        return "background:linear-gradient(180deg,rgba(45,3,11,.25),rgba(45,3,11,.72)),url('/media.php?id=" . (int)$v['cover_file_id'] . "') center/cover no-repeat";
    }
    return 'background:linear-gradient(135deg, var(--maroon-950) 0%, var(--maroon-800) 100%)';
}
function vol_avatar_html(array $v, string $class = 'about-avatar'): string {
    $url = vol_avatar_url($v);
    if ($url) {
        return '<div class="' . e($class) . '" style="background-image:url(\'' . e($url) . '\');background-size:cover;background-position:center;color:transparent">' . e(vol_initials($v)) . '</div>';
    }
    return '<div class="' . e($class) . '">' . e(vol_initials($v)) . '</div>';
}

function site_settings(): array {
    static $s = null;
    if ($s === null) {
        $defaults = [
            'landing_announce_tag'   => 'Volunteer Drive Open',
            'landing_announce_text'  => 'A.Y. 2026–2027 UCN Extension Volunteer Registration is Now Open',
            'landing_hero_pill'      => 'University of Camarines Norte • Extension Office',
            'landing_hero_title'     => 'Join Us: Be a UCN Extension <em>Volunteer</em> Today',
            'landing_hero_desc'      => 'Students and Non-Teaching Personnel across all 10 UCN colleges are invited to join community outreach programs, share your skills, and earn verified extension certificates.',
            'landing_hero_badge'     => 'Volunteer Drive Open',
            'landing_float_title'    => 'Instant Activation',
            'landing_float_desc'     => 'Register once and join activities right away',
            'landing_hero_file_id'   => '',
            'landing_student_title'  => 'UCN Student Volunteers',
            'landing_student_desc'   => 'Open to undergraduate and graduate students from all 10 UCN colleges ready to serve and build real-world skills.',
            'landing_staff_title'    => 'Non-Teaching Personnel',
            'landing_staff_desc'     => 'Open to university administrative and support staff helping guide, organize, and support community outreach.',
            'site_url'               => 'http://ucngraceportal.rf.gd',
        ];
        $rows = q('SELECT setting_key,setting_value FROM system_setting')->fetchAll(PDO::FETCH_KEY_PAIR);
        $s = array_merge($defaults, $rows ?: []);
    }
    return $s;
}
function set_setting(string $k, string $v, int $uid): void {
    q('INSERT INTO system_setting (setting_key,setting_value,updated_by) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by),updated_at=NOW()', [$k, $v, $uid]);
}

function page_header(string $title, string $area = 'public'): void {
    $u = current_user();
    $cur = preg_replace('#^/public(?=/|$)#', '', $_SERVER['SCRIPT_NAME'] ?? '');
    $nav = [
        '/index.php' => '<i class="fas fa-house"></i> Home',
        '/index.php#benefits' => '<i class="fas fa-gift"></i> Benefits',
        '/activities.php' => '<i class="fas fa-calendar-check"></i> Activities',
        '/rankings.php' => '<i class="fas fa-trophy"></i> Top Volunteers',
        '/register.php' => '<i class="fas fa-user-plus"></i> Register as Volunteer',
    ];
    if ($u && (int)$u['role_id'] === ROLE_VOLUNTEER) {
        $nav = [
            '/volunteer/dashboard.php' => '<i class="fas fa-gauge-high"></i> Dashboard',
            '/volunteer/activities.php' => '<i class="fas fa-calendar-check"></i> Available Activities',
            '/rankings.php' => '<i class="fas fa-trophy"></i> Top Volunteers',
            '/volunteer/profile.php' => '<i class="fas fa-id-card"></i> About Me',
        ];
    } elseif ($u) {
        $nav = [
            '/index.php' => '<i class="fas fa-globe"></i> Public Home',
            '/admin/dashboard.php' => '<i class="fas fa-chart-pie"></i> Administrative Dashboard',
            '/admin/directory.php' => '<i class="fas fa-id-card-clip"></i> Volunteer Directory &amp; Skills',
            '/admin/activities.php' => '<i class="fas fa-calendar-days"></i> Extension Activities',
            '/rankings.php' => '<i class="fas fa-trophy"></i> Top Volunteers',
            '/admin/reports.php' => '<i class="fas fa-chart-column"></i> Reports &amp; Analytics',
        ];
    }
    $unreadCount = $u ? (int)q('SELECT COUNT(*) FROM notification WHERE user_id=? AND is_read=0', [$u['user_id']])->fetchColumn() : 0;
    $roleLabel = 'Visitor Portal';
    $roleSub = 'Public Access';
    if ($u) {
        if ((int)$u['role_id'] === ROLE_COORDINATOR) { $roleLabel = 'Extension Coordinator'; $roleSub = '(Super Admin)'; }
        elseif ((int)$u['role_id'] === ROLE_PERSONNEL) { $roleLabel = 'Extension Personnel'; $roleSub = '(Staff Admin)'; }
        else { $roleLabel = $u['email']; $roleSub = '(Volunteer)'; }
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">';
    echo '<meta name="theme-color" content="#4A0714">';
    echo '<meta name="apple-mobile-web-app-capable" content="yes">';
    echo '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">';
    echo '<meta name="apple-mobile-web-app-title" content="GRACE PORTAL">';
    echo '<link rel="manifest" href="/manifest.json">';
    echo '<link rel="icon" type="image/png" href="/assets/img/esd_logo.png">';
    echo '<title>' . e($title) . ' | GRACE PORTAL: Extension Volunteer Registration for Students and Non-Teaching Personnel</title>';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<link rel="stylesheet" href="/assets/css/style.css"></head><body>';
    echo '<header class="ev-header">';
    echo '  <div class="ev-top"><div class="ev-top-inner">';
    echo '    <a class="ev-brand" href="' . ($u && (int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/dashboard.php' : '/index.php') . '">';
    echo '      <div class="ev-seal"><img src="/assets/img/esd_logo.png" alt="Extension Services Division Logo"></div>';
    echo '      <div class="ev-brand-text">';
    echo '        <div class="ev-brand-row"><span class="ev-title">GRACE PORTAL</span> <span class="ev-badge">UCN EXTENSION</span></div>';
    echo '        <div class="ev-sub">Extension Volunteer Registration for Students and Non-Teaching Personnel</div>';
    echo '      </div>';
    echo '    </a>';
    echo '    <div class="ev-top-right">';
    echo '      <span class="ev-ay-pill"><i class="far fa-calendar-check"></i> A.Y. 2026-2027 UCN Extension</span>';
    if ($u) {
        $notifHref = (int)$u['role_id'] === ROLE_VOLUNTEER ? '/volunteer/notifications.php' : '/admin/notifications.php';
        $badgeHtml = $unreadCount > 0 ? '<span style="position:absolute;top:-5px;right:-5px;background:#DC2626;color:#fff;font-size:.62rem;font-weight:800;min-width:17px;height:17px;border-radius:99px;display:inline-flex;align-items:center;justify-content:center;padding:0 4px;border:1.5px solid #2D030B">' . $unreadCount . '</span>' : '';
        echo '  <a href="' . $notifHref . '" class="ev-notif-btn" style="position:relative" title="Announcements &amp; Notifications (' . $unreadCount . ' unread)"><i class="fas fa-bell"></i>' . $badgeHtml . '</a>';
        echo '  <div class="ev-user-box"><div><strong>' . e($roleLabel) . '</strong><small>' . e($roleSub) . '</small></div><a href="/logout.php" class="ev-logout" title="Sign Out"><i class="fas fa-right-from-bracket"></i></a></div>';
    } else {
        echo '  <a href="/login.php" class="ev-user-box" style="color:#fff"><div><strong>Sign In</strong><small>Volunteer / Admin</small></div><i class="fas fa-user-circle" style="font-size:1.25rem;color:#F0C850"></i></a>';
    }
    echo '    </div>';
    echo '  </div></div>';
    echo '  <nav class="ev-nav"><div class="ev-nav-inner">';
    foreach ($nav as $href => $label) {
        $active = ($cur === $href) ? ' class="active"' : '';
        echo '<a href="' . $href . '"' . $active . '>' . $label . '</a>';
    }
    if ($u && (int)$u['role_id'] === ROLE_COORDINATOR) {
        echo '<a href="/admin/accounts.php"' . ($cur === '/admin/accounts.php' ? ' class="active"' : '') . '>Admin Accounts</a>';
    }
    echo '  </div></nav>';
    echo '</header>';
    echo '<main class="container">';
    foreach (flashes() as [$t, $m]) echo '<div class="alert alert-' . e($t) . '"><i class="fas fa-circle-info"></i> <span>' . e($m) . '</span></div>';
}
function page_footer(): void {
    $u = current_user();
    $cur = preg_replace('#^/public(?=/|$)#', '', $_SERVER['SCRIPT_NAME'] ?? '');
    echo '</main>';
    if ($u && (int)$u['role_id'] === ROLE_VOLUNTEER) {
        echo '<nav class="mobile-bottom-nav no-print">';
        echo '  <a href="/volunteer/dashboard.php"' . ($cur === '/volunteer/dashboard.php' ? ' class="active"' : '') . '><i class="fas fa-gauge-high"></i><span>Dashboard</span></a>';
        echo '  <a href="/volunteer/activities.php"' . ($cur === '/volunteer/activities.php' ? ' class="active"' : '') . '><i class="fas fa-calendar-check"></i><span>Activities</span></a>';
        echo '  <a href="/volunteer/notifications.php"' . ($cur === '/volunteer/notifications.php' ? ' class="active"' : '') . '><i class="fas fa-bullhorn"></i><span>Alerts</span></a>';
        echo '  <a href="/volunteer/profile.php"' . ($cur === '/volunteer/profile.php' ? ' class="active"' : '') . '><i class="fas fa-id-card"></i><span>About Me</span></a>';
        echo '</nav>';
    } elseif ($u) {
        echo '<nav class="mobile-bottom-nav no-print">';
        echo '  <a href="/admin/dashboard.php"' . ($cur === '/admin/dashboard.php' ? ' class="active"' : '') . '><i class="fas fa-chart-pie"></i><span>Command</span></a>';
        echo '  <a href="/admin/activities.php"' . ($cur === '/admin/activities.php' ? ' class="active"' : '') . '><i class="fas fa-calendar-days"></i><span>Activities</span></a>';
        echo '  <a href="/admin/directory.php"' . ($cur === '/admin/directory.php' ? ' class="active"' : '') . '><i class="fas fa-users"></i><span>Directory</span></a>';
        echo '  <a href="/admin/reports.php"' . ($cur === '/admin/reports.php' ? ' class="active"' : '') . '><i class="fas fa-file-lines"></i><span>Reports</span></a>';
        echo '</nav>';
    } else {
        echo '<nav class="mobile-bottom-nav no-print">';
        echo '  <a href="/index.php"' . ($cur === '/index.php' ? ' class="active"' : '') . '><i class="fas fa-house"></i><span>Home</span></a>';
        echo '  <a href="/activities.php"' . ($cur === '/activities.php' ? ' class="active"' : '') . '><i class="fas fa-calendar-check"></i><span>Activities</span></a>';
        echo '  <a href="/rankings.php"' . ($cur === '/rankings.php' ? ' class="active"' : '') . '><i class="fas fa-trophy"></i><span>Top</span></a>';
        echo '  <a href="/register.php"' . ($cur === '/register.php' ? ' class="active"' : '') . '><i class="fas fa-user-plus"></i><span>Register</span></a>';
        echo '</nav>';
    }
    echo '<footer class="ev-footer"><div class="ev-footer-inner">';
    echo '<div><strong class="ev-foot-brand">GRACE PORTAL:</strong> <span>Extension Volunteer Registration for Students and Non-Teaching Personnel</span></div>';
    echo '<div>&copy; ' . date('Y') . ' University of Camarines Norte &bull; Extension Office. Official Institutional Portal.</div>';
    echo '</div></footer></body></html>';
}
