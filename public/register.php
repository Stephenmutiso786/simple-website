<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

if ($user = current_user()) {
    redirect($user['role'] === 'admin' ? '/admin.php' : '/dashboard.php');
}

$errors = [];
$values = ['name' => '', 'student_number' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $_) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');

    if (mb_strlen($values['name']) < 2 || mb_strlen($values['name']) > 120) $errors[] = 'Enter your full name.';
    if (mb_strlen($values['student_number']) < 2 || mb_strlen($values['student_number']) > 40) $errors[] = 'Enter a valid campus or registration number.';
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190) $errors[] = 'Enter a valid email address.';
    if ($values['phone'] !== '' && mb_strlen($values['phone']) > 40) $errors[] = 'Check your phone number.';
    if (strlen($password) < 10 || strlen($password) > 200) $errors[] = 'Choose a password between 10 and 200 characters.';
    if ($password !== $confirmation) $errors[] = 'The password confirmation does not match.';

    if (!$errors) {
        try {
            $statement = db()->prepare('INSERT INTO users (name, student_number, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)');
            $statement->execute([$values['name'], $values['student_number'], mb_strtolower($values['email']), $values['phone'] ?: null, password_hash($password, PASSWORD_DEFAULT)]);
            $id = (int) db()->lastInsertId();
            session_regenerate_id(true);
            unset($_SESSION['_csrf']);
            $_SESSION['user_id'] = $id;
            csrf_token();
            audit($id, 'account_registered', 'user', $id);
            flash('success', 'Your account is ready. Welcome to ReturnPoint.');
            redirect('/dashboard.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $errors[] = 'That campus number or email is already registered. Try signing in.';
            } else {
                error_log('ReturnPoint registration error: ' . $exception->getMessage());
                $errors[] = 'We could not create the account right now. Please try again.';
            }
        }
    }
}

render_header('Create account');
?>
<main id="main" class="auth-shell shell">
  <section class="auth-card"><p class="eyebrow">Join the campus register</p><h1>Create your account</h1><p class="auth-intro">Register as a student or staff member to report a loss, request a claim, and track handoffs.</p>
    <?php if ($errors): ?><div class="form-errors" role="alert"><strong>Please check these details:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="/register.php" class="auth-form" autocomplete="on">
      <?= csrf_field() ?>
      <div class="field"><label for="name">Full name</label><input id="name" name="name" autocomplete="name" value="<?= e($values['name']) ?>" required maxlength="120"></div>
      <div class="field"><label for="student_number">Campus or registration number</label><input id="student_number" name="student_number" value="<?= e($values['student_number']) ?>" required maxlength="40"></div>
      <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" autocomplete="email" value="<?= e($values['email']) ?>" required maxlength="190"></div>
      <div class="field"><label for="phone">Phone <small>Optional</small></label><input id="phone" type="tel" name="phone" autocomplete="tel" value="<?= e($values['phone']) ?>" maxlength="40"></div>
      <div class="form-row"><div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="200" required></div><div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" maxlength="200" required></div></div>
      <button class="button" type="submit">Create account <span aria-hidden="true">→</span></button>
      <p class="form-disclaimer">Your password is stored as a secure hash. Accounts created here receive the student role; only an administrator can create staff accounts.</p>
    </form>
    <p class="auth-switch">Already registered? <a href="/login.php">Sign in</a></p>
  </section>
</main>
<?php render_footer(); ?>
