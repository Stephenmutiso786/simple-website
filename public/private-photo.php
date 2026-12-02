<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$kind = (string) ($_GET['kind'] ?? '');
if (!$id || !in_array($kind, ['report', 'item'], true)) {
    http_response_code(404);
    exit('Photo not found.');
}
if ($kind === 'report') {
    $statement = db()->prepare('SELECT user_id, photo_file FROM lost_reports WHERE id = ? LIMIT 1');
    $statement->execute([$id]);
    $photo = $statement->fetch();
    if (!$photo || ($user['role'] !== 'admin' && (int) $photo['user_id'] !== (int) $user['id'])) {
        http_response_code(404);
        exit('Photo not found.');
    }
} else {
    if ($user['role'] !== 'admin') {
        http_response_code(404);
        exit('Photo not found.');
    }
    $statement = db()->prepare('SELECT photo_file FROM found_items WHERE id = ? LIMIT 1');
    $statement->execute([$id]);
    $photo = $statement->fetch();
}
$filename = $photo['photo_file'] ?? '';
if (!preg_match('/\A[a-f0-9]{48}\.(jpg|png|webp)\z/', $filename)) {
    http_response_code(404);
    exit('Photo not found.');
}
$path = STORAGE_ROOT . '/uploads/' . $filename;
if (!is_file($path)) {
    http_response_code(404);
    exit('Photo not found.');
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit('Photo not found.');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('Content-Disposition: inline; filename="item-photo.' . ($mime === 'image/jpeg' ? 'jpg' : substr($mime, 6)) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
