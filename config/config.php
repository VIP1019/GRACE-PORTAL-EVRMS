<?php
// Edit for your server (XAMPP defaults shown). Never commit real passwords.
return [
    'db_host' => getenv('EVRMS_DB_HOST') ?: '127.0.0.1',
    'db_name' => getenv('EVRMS_DB_NAME') ?: 'evrms',
    'db_user' => getenv('EVRMS_DB_USER') ?: 'root',
    'db_pass' => getenv('EVRMS_DB_PASS') ?: '',
    'app_name' => 'GRACE PORTAL: Extension Volunteer Registration for Students and Non-Teaching Personnel',
    'office_name' => 'Extension Office',
    'session_idle_minutes' => 60,
    // Both Coordinator and Extension Office Personnel can manage volunteer statuses.
    'personnel_can_decide' => true,
    'debug' => true,
];
