<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($config['db_host'], $config['db_user'], $config['db_password'], $config['db_name'], $config['db_port']);
$db->set_charset('utf8mb4');

fwrite(STDOUT, 'Admin email: ');
$email = strtolower(trim((string) fgets(STDIN)));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    fwrite(STDERR, "Enter a valid email address.\n");
    exit(1);
}

fwrite(STDOUT, 'Password (minimum 12 characters): ');
if (function_exists('shell_exec') && function_exists('posix_isatty') && posix_isatty(STDIN)) {
    shell_exec('stty -echo');
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if (function_exists('shell_exec') && function_exists('posix_isatty') && posix_isatty(STDIN)) {
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
}
if (strlen($password) < 12 || strlen($password) > 200) {
    fwrite(STDERR, "Use a password between 12 and 200 characters.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$statement = $db->prepare('INSERT INTO admins (email, password_hash) VALUES (?, ?)');
$statement->bind_param('ss', $email, $hash);
try {
    $statement->execute();
    fwrite(STDOUT, "Administrator created. Keep the password private.\n");
} catch (mysqli_sql_exception $error) {
    fwrite(STDERR, $error->getCode() === 1062 ? "An admin with that email already exists.\n" : "Could not create the administrator. Check database setup.\n");
    exit(1);
}
