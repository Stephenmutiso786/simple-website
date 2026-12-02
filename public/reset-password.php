<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$email = mb_strtolower(trim((string) ($_REQUEST['email'] ?? '')));
$token = (string) ($_REQUEST['token'] ?? '');
$error = '';
$validReset = false;
if (filter_var($email, FILTER_VALIDATE_EMAIL) && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $check = db()->prepare('SELECT pr.id FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE u.email = ? AND u.is_active = 1 AND pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > UTC_TIMESTAMP() LIMIT 1');
    $check->execute([$email, hash('sha256', $token)]);
    $validReset = (bool) $check->fetchColumn();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirmation'] ?? '');
    if (!$validReset) $error = 'This reset link is invalid or expired. Request another one.';
    elseif (strlen($password) < 10 || strlen($password) > 200) $error = 'Choose a password between 10 and 200 characters.';
    elseif ($password !== $confirm) $error = 'The password confirmation does not match.';
    else {
        db()->beginTransaction();
        try {
            $find = db()->prepare('SELECT pr.id, pr.user_id FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE u.email = ? AND pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > UTC_TIMESTAMP() FOR UPDATE');
            $find->execute([$email, hash('sha256', $token)]);
            $reset = $find->fetch();
            if (!$reset) throw new RuntimeException('This reset link is invalid or expired. Request another one.');
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            db()->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$reset['id']]);
            db()->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')->execute([$reset['user_id'], $reset['id']]);
            audit((int) $reset['user_id'], 'password_reset', 'user', (int) $reset['user_id']);
            db()->commit();
            flash('success', 'Your password has been changed. Sign in with the new password.');
            redirect('/login.php');
        } catch (Throwable $exception) {
            if (db()->inTransaction()) db()->rollBack();
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'The password could not be changed right now.';
            if (!$exception instanceof RuntimeException) error_log('ReturnPoint reset error: ' . $exception->getMessage());
        }
    }
}
render_header('Choose a new password');
?>
<main id="main" class="auth-shell shell"><section class="auth-card"><p class="eyebrow">Account recovery</p><h1>Choose a new password</h1>
  <?php if (!$validReset && !$error): $error = 'This reset link is invalid or expired. Request another one.'; endif; ?>
  <?php if ($error): ?><div class="form-errors" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($validReset): ?><form method="post" class="auth-form"><?= csrf_field() ?><input type="hidden" name="email" value="<?= e($email) ?>"><input type="hidden" name="token" value="<?= e($token) ?>"><div class="field"><label for="password">New password</label><input id="password" type="password" name="password" minlength="10" maxlength="200" autocomplete="new-password" required></div><div class="field"><label for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" minlength="10" maxlength="200" autocomplete="new-password" required></div><button class="button" type="submit">Update password <span aria-hidden="true">→</span></button></form><?php endif; ?>
</section></main>
<?php render_footer(); ?>
