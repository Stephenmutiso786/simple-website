<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

if ($user = current_user()) {
    redirect($user['role'] === 'admin' ? '/admin.php' : '/dashboard.php');
}

$returnTo = safe_return_path($_POST['return_to'] ?? $_GET['return_to'] ?? $_SESSION['return_to'] ?? null);
$error = '';
$email = '';
$lockUntil = (int) ($_SESSION['login_lock_until'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $throttleKeys = login_throttle_keys($email);
    if ($lockUntil > time() || login_is_throttled($throttleKeys)) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $statement = db()->prepare('SELECT id, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $account = $statement->fetch();
        if ($account && (int) $account['is_active'] === 1 && password_verify($password, $account['password_hash'])) {
            if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
                $rehash = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $rehash->execute([password_hash($password, PASSWORD_DEFAULT), $account['id']]);
            }
            session_regenerate_id(true);
            unset($_SESSION['_csrf']);
            $_SESSION['user_id'] = (int) $account['id'];
            csrf_token();
            unset($_SESSION['login_failures'], $_SESSION['login_lock_until']);
            clear_login_throttle($throttleKeys);
            audit((int) $account['id'], 'login', 'user', (int) $account['id']);
            unset($_SESSION['return_to']);
            if ($returnTo) redirect($returnTo);
            redirect($account['role'] === 'admin' ? '/admin.php' : '/dashboard.php');
        }
        $failures = (int) ($_SESSION['login_failures'] ?? 0) + 1;
        $_SESSION['login_failures'] = $failures;
        if ($failures >= 5) {
            $_SESSION['login_lock_until'] = time() + 300;
            $_SESSION['login_failures'] = 0;
        }
        if (record_failed_login($throttleKeys)) {
            $_SESSION['login_lock_until'] = time() + 300;
            $_SESSION['login_failures'] = 0;
        }
        $error = 'The email or password was not recognized.';
    }
}

render_header('Sign in');
?>
<main id="main" class="auth-shell shell">
  <section class="auth-card"><p class="eyebrow">Welcome back</p><h1>Sign in to ReturnPoint</h1><p class="auth-intro">Track your reports and claims, or return a found item to campus.</p>
    <?php if ($error): ?><div class="form-errors" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/login.php" class="auth-form">
      <?= csrf_field() ?>
      <?php if ($returnTo): ?><input type="hidden" name="return_to" value="<?= e($returnTo) ?>"><?php endif; ?>
      <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" autocomplete="username" value="<?= e($email) ?>" required></div>
      <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
      <div class="auth-inline"><a href="/forgot-password.php">Forgot password?</a><a href="/register.php">Create account</a></div>
      <button class="button" type="submit">Sign in <span aria-hidden="true">→</span></button>
    </form>
  </section>
</main>
<?php render_footer(); ?>
