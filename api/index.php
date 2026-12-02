<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

function respond(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requestMethod(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function routePath(): string
{
    if (isset($_GET['path'])) {
        return '/' . trim((string) $_GET['path'], '/');
    }
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = preg_replace('#^/api(?:/|$)#', '/', $path) ?? '/';
    return '/' . trim($path, '/');
}

function payload(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        respond(['error' => 'Send a valid JSON request.'], 400);
    }
    return $data;
}

function db(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) return $connection;
    $config = require dirname(__DIR__) . '/config.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $connection = new mysqli($config['db_host'], $config['db_user'], $config['db_password'], $config['db_name'], $config['db_port']);
    $connection->set_charset('utf8mb4');
    return $connection;
}

function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $config = require dirname(__DIR__) . '/config.php';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', '14400');
    session_name('RETURNPOINT_ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $config['session_secure'],
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
    if (isset($_SESSION['admin_id']) && time() - (int) ($_SESSION['last_activity'] ?? 0) > 14400) {
        $_SESSION = [];
        session_destroy();
        respond(['authenticated' => false], 401);
    }
    if (isset($_SESSION['admin_id'])) $_SESSION['last_activity'] = time();
}

function requireAdmin(): array
{
    startAdminSession();
    if (empty($_SESSION['admin_id']) || empty($_SESSION['csrf_token'])) {
        respond(['error' => 'Sign in to continue.'], 401);
    }
    return ['id' => (int) $_SESSION['admin_id'], 'email' => (string) $_SESSION['admin_email']];
}

function requireCsrf(): void
{
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($token === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)) {
        respond(['error' => 'Your security token expired. Sign in again and retry.'], 419);
    }
}

function validItem(array $data, array $current = []): array
{
    $type = trim((string) ($data['type'] ?? $current['type'] ?? 'found'));
    $title = trim((string) ($data['title'] ?? $current['title'] ?? ''));
    $category = trim((string) ($data['category'] ?? $current['category'] ?? ''));
    $location = trim((string) ($data['location'] ?? $current['location'] ?? ''));
    $date = trim((string) ($data['date'] ?? $current['date'] ?? ''));
    $description = trim((string) ($data['publicDescription'] ?? $current['public_description'] ?? ''));
    $status = trim((string) ($data['status'] ?? $current['status'] ?? 'available'));
    $categories = ['Electronics', 'IDs & cards', 'Bags', 'Keys', 'Other'];
    $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!in_array($type, ['found', 'lost'], true)) respond(['error' => 'Choose found item or lost item.'], 422);
    if (strlen($title) < 2 || strlen($title) > 100) respond(['error' => 'Item name must be 2 to 100 characters.'], 422);
    if (!in_array($category, $categories, true)) respond(['error' => 'Choose a valid item category.'], 422);
    if (strlen($location) < 2 || strlen($location) > 120) respond(['error' => 'Enter a location up to 120 characters.'], 422);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) respond(['error' => 'Choose a valid item date.'], 422);
    if (strlen($description) < 8 || strlen($description) > 400) respond(['error' => 'Public description must be 8 to 400 characters.'], 422);
    if (!in_array($status, ['available', 'returned'], true)) respond(['error' => 'Choose a valid item status.'], 422);
    return ['type' => $type, 'title' => $title, 'category' => $category, 'location' => $location, 'date' => $date, 'public_description' => $description, 'status' => $status];
}

function itemRows(mysqli_result $result): array
{
    $emojis = ['Electronics' => '🎧', 'IDs & cards' => '💳', 'Bags' => '🎒', 'Keys' => '🔑', 'Other' => '✦'];
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = [
            'id' => (int) $row['id'], 'ref' => $row['ref_no'], 'type' => $row['type'],
            'title' => $row['title'], 'category' => $row['category'], 'location' => $row['location'],
            'date' => $row['item_date'], 'publicDescription' => $row['public_description'],
            'status' => $row['status'], 'emoji' => $emojis[$row['category']] ?? '✦',
        ];
    }
    return $items;
}

$method = requestMethod();
$path = routePath();

try {
    if ($path === '/items' && $method === 'GET') {
        $type = (string) ($_GET['type'] ?? 'all');
        if (!in_array($type, ['all', 'found', 'lost'], true)) respond(['error' => 'Invalid listing type.'], 400);
        $sql = "SELECT id, ref_no, type, title, category, location, item_date, public_description, status FROM items WHERE status = 'available'";
        if ($type !== 'all') $sql .= ' AND type = ?';
        $sql .= ' ORDER BY item_date DESC, id DESC';
        if ($type === 'all') $result = db()->query($sql);
        else { $statement = db()->prepare($sql); $statement->bind_param('s', $type); $statement->execute(); $result = $statement->get_result(); }
        respond(['items' => itemRows($result)]);
    }

    if ($path === '/admin/session' && $method === 'GET') {
        startAdminSession();
        if (empty($_SESSION['admin_id'])) respond(['authenticated' => false]);
        respond(['authenticated' => true, 'admin' => ['email' => $_SESSION['admin_email']], 'csrfToken' => $_SESSION['csrf_token']]);
    }

    if ($path === '/admin/login' && $method === 'POST') {
        $data = payload();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || $password === '' || strlen($password) > 200) {
            respond(['error' => 'Email or password is incorrect.'], 401);
        }
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
        $cleanup = db()->prepare('DELETE FROM admin_login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $cleanup->execute();
        $limit = db()->prepare('SELECT COUNT(*) AS total FROM admin_login_attempts WHERE email = ? AND ip_address = ? AND attempted_at >= NOW() - INTERVAL 15 MINUTE');
        $limit->bind_param('ss', $email, $ip); $limit->execute();
        if ((int) $limit->get_result()->fetch_assoc()['total'] >= 10) respond(['error' => 'Too many sign-in attempts. Wait 15 minutes and try again.'], 429);
        $find = db()->prepare('SELECT id, email, password_hash FROM admins WHERE email = ? AND is_active = 1 LIMIT 1');
        $find->bind_param('s', $email); $find->execute();
        $admin = $find->get_result()->fetch_assoc();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            $attempt = db()->prepare('INSERT INTO admin_login_attempts (email, ip_address) VALUES (?, ?)');
            $attempt->bind_param('ss', $email, $ip); $attempt->execute();
            respond(['error' => 'Email or password is incorrect.'], 401);
        }
        $clear = db()->prepare('DELETE FROM admin_login_attempts WHERE email = ? AND ip_address = ?');
        $clear->bind_param('ss', $email, $ip); $clear->execute();
        startAdminSession();
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_email'] = $admin['email'];
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(['authenticated' => true]);
    }

    if (str_starts_with($path, '/admin/')) $admin = requireAdmin();

    if ($path === '/admin/logout' && $method === 'POST') {
        requireCsrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $params['path'], 'domain' => $params['domain'], 'secure' => $params['secure'], 'httponly' => true, 'samesite' => 'Strict']);
        }
        session_destroy();
        respond(['ok' => true]);
    }

    if ($path === '/admin/items' && $method === 'GET') {
        $result = db()->query('SELECT id, ref_no, type, title, category, location, item_date, public_description, status FROM items ORDER BY created_at DESC, id DESC');
        respond(['items' => itemRows($result)]);
    }

    if ($path === '/admin/items' && $method === 'POST') {
        requireCsrf();
        $item = validItem(payload());
        $temporary = 'TEMP-' . bin2hex(random_bytes(8));
        $statement = db()->prepare('INSERT INTO items (ref_no, type, title, category, location, item_date, public_description, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->bind_param('ssssssssi', $temporary, $item['type'], $item['title'], $item['category'], $item['location'], $item['date'], $item['public_description'], $item['status'], $admin['id']);
        $statement->execute();
        $id = (int) db()->insert_id;
        $ref = 'RP-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $update = db()->prepare('UPDATE items SET ref_no = ? WHERE id = ?');
        $update->bind_param('si', $ref, $id); $update->execute();
        respond(['ok' => true, 'id' => $id, 'ref' => $ref], 201);
    }

    if (preg_match('#^/admin/items/(\d+)$#', $path, $matches) && in_array($method, ['PATCH', 'DELETE'], true)) {
        requireCsrf();
        $id = (int) $matches[1];
        if ($method === 'DELETE') {
            $delete = db()->prepare('DELETE FROM items WHERE id = ?');
            $delete->bind_param('i', $id); $delete->execute();
            if ($delete->affected_rows < 1) respond(['error' => 'That item was not found.'], 404);
            respond(['ok' => true]);
        }
        $find = db()->prepare('SELECT type, title, category, location, item_date AS date, public_description, status FROM items WHERE id = ?');
        $find->bind_param('i', $id); $find->execute();
        $current = $find->get_result()->fetch_assoc();
        if (!$current) respond(['error' => 'That item was not found.'], 404);
        $item = validItem(payload(), $current);
        $update = db()->prepare('UPDATE items SET type = ?, title = ?, category = ?, location = ?, item_date = ?, public_description = ?, status = ? WHERE id = ?');
        $update->bind_param('sssssssi', $item['type'], $item['title'], $item['category'], $item['location'], $item['date'], $item['public_description'], $item['status'], $id);
        $update->execute();
        respond(['ok' => true]);
    }

    respond(['error' => 'API route not found.'], 404);
} catch (Throwable $error) {
    error_log('ReturnPoint API error: ' . $error->getMessage());
    respond(['error' => 'The server could not complete that request. Check server configuration or try again.'], 500);
}
