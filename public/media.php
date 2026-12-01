<?php
// Serves activity cover photos, volunteer profile/cover photos, and landing page hero photos.
require __DIR__ . '/../includes/bootstrap.php';
$id = (int)($_GET['id'] ?? 0);
$landingFileId = (int)(site_settings()['landing_hero_file_id'] ?? 0);
$row = q('SELECT f.file_id,f.storage_path,f.mime_type,x.status AS act_status,v.volunteer_id AS vol_id,v.registration_status AS vol_reg,v.active_status AS vol_active
          FROM file_asset f
          LEFT JOIN extension_activity x ON (x.cover_file_id=f.file_id OR x.cert_file_id=f.file_id)
          LEFT JOIN volunteer v ON (v.photo_file_id=f.file_id OR v.cover_file_id=f.file_id)
          WHERE f.file_id=? AND f.is_deleted=0 LIMIT 1', [$id])->fetch();

if ($row) {
    if ((int)$row['file_id'] === $landingFileId) {
        // Public landing page hero image
    } elseif ($row['act_status'] === 'draft') {
        $u = current_user();
        if (!$u || !in_array((int)$u['role_id'], [ROLE_COORDINATOR, ROLE_PERSONNEL], true)) $row = false;
    } elseif ($row['vol_id'] && !$row['act_status']) {
        $isPublicVol = ($row['vol_reg'] === 'accepted' && $row['vol_active'] === 'active');
        if (!$isPublicVol && !current_user()) $row = false;
    }
}
$path = $row ? dirname(__DIR__) . '/storage/uploads/' . $row['storage_path'] : '';
if (!$row || !is_file($path)) { http_response_code(404); exit('Not found'); }
session_write_close();
header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
readfile($path);
