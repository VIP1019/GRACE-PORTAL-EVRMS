<?php
// CLI only: php scripts/create_admin.php <email> <coordinator|personnel> "Full Name"
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/bootstrap.php';
[$_, $email, $role, $name] = $argv + [null, null, null, null];
if (!$email || !in_array($role, ['coordinator', 'personnel'], true) || !$name) { fwrite(STDERR, "Usage: php scripts/create_admin.php <email> <coordinator|personnel> \"Full Name\"\n"); exit(1); }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Invalid email.\n"); exit(1); }
fwrite(STDOUT, 'Password (min 10 chars, visible as typed): ');
$pw = trim((string)fgets(STDIN));
if (strlen($pw) < 10) { fwrite(STDERR, "Password too short.\n"); exit(1); }
q('INSERT INTO user_account (email,password_hash,role_id,full_name) VALUES (?,?,?,?)',
  [strtolower($email), password_hash($pw, PASSWORD_DEFAULT), $role === 'coordinator' ? 1 : 2, $name]);
echo "Created $role account for $email\n";
