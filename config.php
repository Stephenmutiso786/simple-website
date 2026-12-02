<?php
declare(strict_types=1);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
$readConfig = static function (string $key, mixed $default = null) use ($localConfig): mixed {
    $environment = getenv($key);
    return $environment !== false ? $environment : ($localConfig[$key] ?? $default);
};

return [
    'db_host' => (string) $readConfig('DB_HOST', '127.0.0.1'),
    'db_port' => (int) $readConfig('DB_PORT', '3306'),
    'db_name' => (string) $readConfig('DB_NAME', 'returnpoint'),
    'db_user' => (string) $readConfig('DB_USER', 'returnpoint'),
    'db_password' => (string) $readConfig('DB_PASSWORD', ''),
    'session_secure' => filter_var($readConfig('SESSION_SECURE', '1'), FILTER_VALIDATE_BOOLEAN),
];
