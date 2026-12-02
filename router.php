<?php
declare(strict_types=1);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$relativePath = trim($path, '/');
if (preg_match('#(^|/)\.#', $relativePath) || preg_match('#^(config\.php|config\.local\.php|router\.php|database/|setup/)#', $relativePath)) {
    http_response_code(404);
    exit('Not found');
}
if (str_starts_with($path, '/api/')) {
    $_GET['path'] = substr($path, strlen('/api/'));
    require __DIR__ . '/api/index.php';
    exit;
}
if ($path === '/api') {
    $_GET['path'] = '';
    require __DIR__ . '/api/index.php';
    exit;
}
$file = realpath(__DIR__ . $path);
if ($file && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}
if ($path === '/' || str_ends_with($path, '/')) {
    $index = realpath(__DIR__ . rtrim($path, '/') . '/index.html');
    if ($index && str_starts_with($index, __DIR__ . DIRECTORY_SEPARATOR) && is_file($index)) {
        header('Location: ' . rtrim($path, '/') . '/index.html');
        exit;
    }
}
http_response_code(404);
echo 'Not found';
