<?php
// Secure image upload for activity cover photos.
const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;

function upload_dir(): string {
    $dir = dirname(__DIR__) . '/storage/uploads/activity';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    return $dir;
}

/** @return array{0:?int,1:?string} [file_id, error] — [null,null] when no file was chosen */
function save_image_upload(string $field, int $uid): array {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) return [null, 'Photo is too large (maximum 5 MB).'];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'Photo upload failed. Please try again.'];
    if ($f['size'] > UPLOAD_MAX_BYTES) return [null, 'Photo is too large (maximum 5 MB).'];
    if (!is_uploaded_file($f['tmp_name'])) return [null, 'Invalid upload.'];
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($types[$info[2]])) return [null, 'Photo must be a JPG, PNG or WEBP image.'];
    if ($info[0] > 8000 || $info[1] > 8000) return [null, 'Photo dimensions are too large (maximum 8000 px).'];
    $stored = bin2hex(random_bytes(20));
    $path = upload_dir() . '/' . $stored;
    if (!move_uploaded_file($f['tmp_name'], $path)) return [null, 'Could not save the photo.'];
    $orig = mb_substr(preg_replace('/[^\w.\- ]/u', '_', basename((string)$f['name'])), 0, 200);
    q('INSERT INTO file_asset (original_name,stored_name,storage_path,mime_type,size_bytes,sha256,uploaded_by) VALUES (?,?,?,?,?,?,?)',
      [$orig, $stored, 'activity/' . $stored, $types[$info[2]], (int)$f['size'], hash_file('sha256', $path), $uid]);
    return [(int)db()->lastInsertId(), null];
}

function delete_file_asset(?int $fileId): void {
    if (!$fileId) return;
    $row = q('SELECT storage_path FROM file_asset WHERE file_id=?', [$fileId])->fetch();
    if (!$row) return;
    q('UPDATE file_asset SET is_deleted=1 WHERE file_id=?', [$fileId]);
    $p = dirname(__DIR__) . '/storage/uploads/' . $row['storage_path'];
    if (is_file($p)) @unlink($p);
}
