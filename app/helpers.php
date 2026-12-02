<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'returnpoint';
    $user = getenv('DB_USER') ?: 'returnpoint';
    $password = getenv('DB_PASSWORD') ?: '';
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    try {
        $connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $connection->exec("SET time_zone = '+00:00'");
    } catch (PDOException $exception) {
        error_log('ReturnPoint database connection failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('<!doctype html><html lang="en"><meta charset="utf-8"><title>ReturnPoint unavailable</title><body><h1>ReturnPoint is not connected to its database.</h1><p>Check the database setup in README.md, then reload this page.</p></body></html>');
    }

    return $connection;
}
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function csrf_token(): string
{
    if (!isset($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your form session expired. Go back, reload the page, and try again.');
    }
}

function flash(string $type, ?string $message = null): ?string
{
    static $lastType = 'success';
    if ($message !== null) {
        $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
        return null;
    }
    $notice = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    $lastType = is_array($notice) ? (string) $notice['type'] : 'success';
    $GLOBALS['_returnpoint_flash_type'] = $lastType;
    return is_array($notice) ? (string) $notice['message'] : null;
}

function flash_type(): string
{
    return (string) ($GLOBALS['_returnpoint_flash_type'] ?? 'success');
}

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        return null;
    }
    $statement = db()->prepare('SELECT id, name, student_number, email, role, is_active FROM users WHERE id = ? LIMIT 1');
    $statement->execute([$id]);
    $user = $statement->fetch() ?: null;
    if (!$user || !(int) $user['is_active']) {
        unset($_SESSION['user_id']);
        $user = null;
    }
    return $user;
}

function safe_return_path(mixed $candidate): ?string
{
    if (!is_string($candidate) || $candidate === '' || str_contains($candidate, "\r") || str_contains($candidate, "\n") || str_contains($candidate, '\\') || !str_starts_with($candidate, '/') || str_starts_with($candidate, '//')) {
        return null;
    }
    $path = parse_url($candidate, PHP_URL_PATH);
    $allowed = ['/admin.php', '/award-certificate.php', '/claim.php', '/dashboard.php', '/private-photo.php', '/report-lost.php', '/return-item.php'];
    return is_string($path) && in_array($path, $allowed, true) ? $candidate : null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['return_to'] = safe_return_path($_SERVER['REQUEST_URI'] ?? null);
        flash('error', 'Please sign in to continue.');
        redirect('/login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('You do not have permission to view this page.');
    }
    return $user;
}

function categories(): array
{
    return [
        'electronics' => 'Electronics',
        'ids_documents' => 'IDs & documents',
        'bags_clothing' => 'Bags & clothing',
        'keys_other' => 'Keys & other',
    ];
}

function category_label(string $key): string
{
    return categories()[$key] ?? 'Other';
}

function valid_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function audit(?int $actorId, string $action, string $entity, ?int $entityId = null, ?string $detail = null): void
{
    $statement = db()->prepare('INSERT INTO activity_log (actor_id, action, entity_type, entity_id, detail, ip_hash) VALUES (?, ?, ?, ?, ?, ?)');
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $appKey = getenv('APP_KEY');
    $ipHash = $appKey ? hash_hmac('sha256', $ip, $appKey) : null;
    $statement->execute([$actorId, $action, $entity, $entityId, $detail, $ipHash]);
}

function notify_user(int $userId, string $title, string $message, ?string $url = null): void
{
    $statement = db()->prepare('INSERT INTO notifications (user_id, title, message, target_url) VALUES (?, ?, ?, ?)');
    $statement->execute([$userId, $title, $message, $url]);
}

function login_throttle_keys(string $email): array
{
    $secret = getenv('APP_KEY') ?: '';
    if (strlen($secret) < 32) return [];
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return [
        hash_hmac('sha256', 'email:' . mb_strtolower($email), $secret),
        hash_hmac('sha256', 'ip:' . $ip, $secret),
    ];
}

function login_is_throttled(array $keys): bool
{
    if (!$keys) return false;
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $statement = db()->prepare("SELECT COUNT(*) FROM auth_throttles WHERE throttle_key IN ($placeholders) AND locked_until > UTC_TIMESTAMP()");
    $statement->execute($keys);
    return (int) $statement->fetchColumn() > 0;
}

function record_failed_login(array $keys): bool
{
    if (!$keys) return false;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $locked = false;
        foreach ($keys as $key) {
            $pdo->prepare('INSERT INTO auth_throttles (throttle_key, failures, window_started_at) VALUES (?, 0, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE throttle_key = throttle_key')->execute([$key]);
            $statement = $pdo->prepare('SELECT failures, window_started_at, (locked_until > UTC_TIMESTAMP()) AS is_locked FROM auth_throttles WHERE throttle_key = ? FOR UPDATE');
            $statement->execute([$key]);
            $row = $statement->fetch();
            if (!$row) throw new RuntimeException('Could not update login protection.');
            if ((int) $row['is_locked'] === 1) {
                $locked = true;
                continue;
            }
            $expired = strtotime((string) $row['window_started_at'] . ' UTC') <= time() - 900;
            $failures = $expired ? 1 : (int) $row['failures'] + 1;
            $pdo->prepare('UPDATE auth_throttles SET failures = ?, window_started_at = IF(?, UTC_TIMESTAMP(), window_started_at), locked_until = IF(? >= 5, UTC_TIMESTAMP() + INTERVAL 5 MINUTE, NULL) WHERE throttle_key = ?')->execute([$failures, $expired ? 1 : 0, $failures, $key]);
            $locked = $locked || $failures >= 5;
        }
        $pdo->commit();
        return $locked;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function clear_login_throttle(array $keys): void
{
    if (!$keys) return;
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    db()->prepare("DELETE FROM auth_throttles WHERE throttle_key IN ($placeholders)")->execute($keys);
}

function upload_private_photo(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        throw new RuntimeException('The photo upload did not complete. Try a JPG, PNG, or WebP image under 3 MB.');
    }
    if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Photos must be 3 MB or smaller.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Use a JPG, PNG, or WebP photo.');
    }
    $image = getimagesize((string) $file['tmp_name']);
    if ($image === false || $image[0] > 6000 || $image[1] > 6000) {
        throw new RuntimeException('The image dimensions are invalid or too large.');
    }
    $directory = STORAGE_ROOT . '/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('The private upload folder could not be created.');
    }
    $filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
    if (!move_uploaded_file((string) $file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('The photo could not be saved.');
    }
    return $filename;
}

function delete_private_photo(?string $filename): void
{
    if ($filename === null || !preg_match('/\A[a-f0-9]{48}\.(jpg|png|webp)\z/', $filename)) {
        return;
    }
    $path = STORAGE_ROOT . '/uploads/' . $filename;
    if (is_file($path)) {
        unlink($path);
    }
}

function render_header(string $title, string $active = '', bool $staff = false, string $pageClass = ''): void
{
    $pageTitle = $title;
    $activePage = $active;
    $staffLayout = $staff;
    $bodyClass = trim(($staffLayout ? 'admin-page ' : '') . $pageClass);
    require APP_ROOT . '/app/views/header.php';
}

function render_footer(): void
{
    require APP_ROOT . '/app/views/footer.php';
}

function date_label(?string $date): string
{
    if (!$date) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($date))->format('d M Y');
    } catch (Throwable) {
        return '—';
    }
}
