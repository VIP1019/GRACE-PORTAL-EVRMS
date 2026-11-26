<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/bootstrap.php';

$accounts = [
    ['admin', 'admin123', 1, 'Extension Coordinator (Admin)'],
    ['coordinator@example.edu', 'Coordinator#2026', 1, 'Extension Coordinator'],
    ['personnel@example.edu', 'Personnel#2026', 2, 'Extension Office Personnel'],
];
foreach ($accounts as [$em, $pw, $role, $name]) {
    q('INSERT INTO user_account (email,password_hash,role_id,full_name,account_status,failed_logins) VALUES (?,?,?,?,"active",0)
       ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), account_status="active", failed_logins=0',
      [$em, password_hash($pw, PASSWORD_DEFAULT), $role, $name]);
}
foreach (q('SELECT user_id,email,role_id,account_status FROM user_account')->fetchAll() as $r) {
    echo "{$r['user_id']} | {$r['email']} | role={$r['role_id']} | {$r['account_status']}\n";
}
