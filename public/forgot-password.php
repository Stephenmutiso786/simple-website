<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $find = db()->prepare('SELECT id, email FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $find->execute([$email]);
        if ($account = $find->fetch()) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $expire = (new DateTimeImmutable('+1 hour', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            db()->prepare('DELETE FROM password_resets WHERE user_id = ? OR expires_at < UTC_TIMESTAMP()')->execute([$account['id']]);
            $save = db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
            $save->execute([$account['id'], $tokenHash, $expire]);
            $baseUrl = rtrim(getenv('APP_BASE_URL') ?: 'http://localhost:8000', '/');
            $link = $baseUrl . '/reset-password.php?email=' . rawurlencode($account['email']) . '&token=' . rawurlencode($token);
            $from = getenv('MAIL_FROM');
            if ($from && filter_var($from, FILTER_VALIDATE_EMAIL)) {
                $headers = "From: ReturnPoint <{$from}>\r\nContent-Type: text/plain; charset=UTF-8";
                if (!mail($account['email'], 'ReturnPoint password reset', "Use this one-time link within one hour:\n\n{$link}\n" . 'If you did not request this, ignore this message.', $headers)) {
                    error_log('ReturnPoint could not send password reset email. Configure a mail transport.');
                }
            } elseif ((getenv('APP_ENV') ?: 'development') === 'development') {
                $outbox = STORAGE_ROOT . '/reset-links.log';
                if (!is_dir(STORAGE_ROOT)) mkdir(STORAGE_ROOT, 0700, true);
                file_put_contents($outbox, '[' . gmdate('c') . '] ' . $email . ' ' . $link . PHP_EOL, FILE_APPEND | LOCK_EX);
                @chmod($outbox, 0600);
            }
        }
    }
    $sent = true;
}
render_header('Reset password');
?>
<main id="main" class="auth-shell shell"><section class="auth-card"><p class="eyebrow">Account recovery</p><h1>Reset your password</h1>
  <?php if ($sent): ?><p class="auth-intro">If an active account uses that email, a reset link has been prepared. In local development without email configured, the link is written to the private storage/reset-links.log file.</p><?php else: ?>
  <p class="auth-intro">Enter the email address on your account. Reset links expire after one hour and can be used once.</p>
  <form method="post" class="auth-form"><?= csrf_field() ?><div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" autocomplete="email" required></div><button class="button" type="submit">Request reset link <span aria-hidden="true">→</span></button></form>
  <?php endif; ?>
  <p class="auth-switch"><a href="/login.php">Back to sign in</a></p>
</section></main>
<?php render_footer(); ?>
