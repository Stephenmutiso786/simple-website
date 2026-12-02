<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    return trim((string) fgets(STDIN));
}

function ask_secret(string $label): string
{
    fwrite(STDOUT, $label);
    $isTerminal = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($isTerminal) shell_exec('stty -echo');
    $value = trim((string) fgets(STDIN));
    if ($isTerminal) {
        shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }
    return $value;
}

fwrite(STDOUT, "Create the first ReturnPoint administrator\n\n");
$name = ask('Full name: ');
$staffNumber = ask('Campus/staff number: ');
$email = mb_strtolower(ask('Email address: '));
$password = ask_secret('Password (10 to 200 characters): ');
$confirmation = ask_secret('Confirm password: ');

if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
    fwrite(STDERR, "Enter a name between 2 and 120 characters.\n");
    exit(1);
}
if (mb_strlen($staffNumber) < 2 || mb_strlen($staffNumber) > 40) {
    fwrite(STDERR, "Enter a campus/staff number between 2 and 40 characters.\n");
    exit(1);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    fwrite(STDERR, "Enter a valid email address.\n");
    exit(1);
}
if (strlen($password) < 10 || strlen($password) > 200 || $password !== $confirmation) {
    fwrite(STDERR, "Passwords must match and contain 10 to 200 characters.\n");
    exit(1);
}

try {
    $statement = db()->prepare('INSERT INTO users (name, student_number, email, password_hash, role) VALUES (?, ?, ?, ?, \'admin\')');
    $statement->execute([$name, $staffNumber, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $id = (int) db()->lastInsertId();
    audit($id, 'administrator_created', 'user', $id);
    fwrite(STDOUT, "Administrator created. Sign in at /login.php using {$email}.\n");
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        fwrite(STDERR, "That email or campus/staff number already exists. No account was changed.\n");
        exit(1);
    }
    error_log('ReturnPoint admin setup failed: ' . $exception->getMessage());
    fwrite(STDERR, "Could not create the administrator. Check the database connection and schema.\n");
    exit(1);
}
