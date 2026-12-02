<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$errors = [];
$values = ['name' => '', 'email' => '', 'subject' => '', 'body' => ''];
$subjects = ['Ask about a found item', 'Report a lost item', 'Hand in an item', 'Account help', 'Other question'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $_) $values[$key] = trim((string) ($_POST[$key] ?? ''));
    if (mb_strlen($values['name']) < 2 || mb_strlen($values['name']) > 120) $errors[] = 'Enter your name.';
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190) $errors[] = 'Enter a valid email.';
    if (!in_array($values['subject'], $subjects, true)) $errors[] = 'Choose a message topic.';
    if (mb_strlen($values['body']) < 10 || mb_strlen($values['body']) > 5000) $errors[] = 'Write a message between 10 and 5,000 characters.';
    if (!$errors) {
        try {
            $statement = db()->prepare('INSERT INTO contact_messages (name, email, subject, body) VALUES (?, ?, ?, ?)');
            $statement->execute([$values['name'], mb_strtolower($values['email']), $values['subject'], $values['body']]);
            flash('success', 'Your message was saved for the Lost & Found team. They can review it in the staff dashboard.');
            redirect('/contact.php');
        } catch (Throwable $exception) {
            error_log('ReturnPoint contact form error: ' . $exception->getMessage());
            $errors[] = 'We could not save your message right now. Please try again later.';
        }
    }
}
$officeLocation = getenv('OFFICE_LOCATION') ?: 'Set your campus Lost & Found Office location';
$officeHours = getenv('OFFICE_HOURS') ?: 'Set official campus office hours';
$officeEmail = getenv('OFFICE_EMAIL') ?: '';
$officePhone = getenv('OFFICE_PHONE') ?: '';
render_header('Contact the Office', 'contact');
?>
<main id="main">
  <section class="page-hero shell"><div><p class="eyebrow"><span class="eyebrow-mark">●</span> One campus contact point</p><h1>We’ll point you<br><em>in the right direction.</em></h1><p class="page-lead">Ask about an item reference, check your claim process, or find out how to hand in something you found.</p></div><div class="page-badge badge-contact" aria-hidden="true"><span>✉</span><small>GET IN<br>TOUCH</small></div></section>
  <section class="section shell contact-layout"><div class="contact-details"><p class="eyebrow">Lost &amp; Found Office</p><h2>Visit or get in touch.</h2><p class="contact-intro">The office details below are read from the site configuration so your campus can keep them current.</p>
      <div class="contact-card"><span class="contact-icon" aria-hidden="true">⌖</span><div><small>FIND US</small><b><?= e($officeLocation) ?></b><p>Ask reception or campus security if you need directions.</p></div></div>
      <div class="contact-card"><span class="contact-icon" aria-hidden="true">◷</span><div><small>OFFICE HOURS</small><b><?= e($officeHours) ?></b><p>Confirm the current hours before travelling.</p></div></div>
      <div class="contact-card"><span class="contact-icon" aria-hidden="true">✉</span><div><small>EMAIL</small><?php if ($officeEmail && filter_var($officeEmail, FILTER_VALIDATE_EMAIL)): ?><b><a href="mailto:<?= e($officeEmail) ?>"><?= e($officeEmail) ?></a></b><?php else: ?><b>Not configured</b><?php endif; ?><p>Use the form to leave a message for staff.</p></div></div>
      <div class="contact-card"><span class="contact-icon" aria-hidden="true">☎</span><div><small>PHONE</small><?php if ($officePhone): ?><b><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $officePhone)) ?>"><?= e($officePhone) ?></a></b><?php else: ?><b>Not configured</b><?php endif; ?><p>Replace with a verified campus office number.</p></div></div>
      <div class="contact-reminder"><span aria-hidden="true">i</span><p>When asking about a listing, include its reference number. Keep unique proof of ownership private until staff ask for it.</p></div>
    </div>
    <div class="contact-form-card"><div class="form-heading"><p class="eyebrow">Message the office</p><h2>How can we help?</h2><p>Messages are saved to the secure staff inbox.</p></div>
      <?php if ($errors): ?><div class="form-errors" role="alert"><strong>Please check these details:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" class="demo-form" action="/contact.php"><?= csrf_field() ?><div class="field"><label for="name">Your name <span>*</span></label><input id="name" name="name" value="<?= e($values['name']) ?>" autocomplete="name" maxlength="120" required></div><div class="field"><label for="email">Email address <span>*</span></label><input id="email" type="email" name="email" value="<?= e($values['email']) ?>" autocomplete="email" maxlength="190" required></div><div class="field"><label for="subject">Subject <span>*</span></label><select id="subject" name="subject" required><option value="" disabled <?= $values['subject'] === '' ? 'selected' : '' ?>>Choose a topic</option><?php foreach ($subjects as $subject): ?><option <?= $values['subject'] === $subject ? 'selected' : '' ?>><?= e($subject) ?></option><?php endforeach; ?></select></div><div class="field"><label for="body">Message <span>*</span></label><textarea id="body" name="body" rows="5" minlength="10" maxlength="5000" required><?= e($values['body']) ?></textarea></div><button class="button" type="submit">Send message <span aria-hidden="true">→</span></button><p class="form-disclaimer">The office team can read messages in the admin dashboard.</p></form>
    </div>
  </section>
</main>
<?php render_footer(); ?>
