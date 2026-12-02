<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$errors = [];
$values = ['category' => '', 'item_description' => '', 'found_location' => '', 'found_date' => date('Y-m-d'), 'finder_note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $_) $values[$key] = trim((string) ($_POST[$key] ?? ''));
    if (!isset(categories()[$values['category']])) $errors[] = 'Choose the item category.';
    if (mb_strlen($values['item_description']) < 8 || mb_strlen($values['item_description']) > 500) $errors[] = 'Describe the item in 8 to 500 characters.';
    if (mb_strlen($values['found_location']) < 2 || mb_strlen($values['found_location']) > 160) $errors[] = 'Add the campus location where you found it.';
    if (!valid_date($values['found_date']) || $values['found_date'] > date('Y-m-d')) $errors[] = 'Choose a valid date today or earlier.';
    if (mb_strlen($values['finder_note']) > 500) $errors[] = 'Keep the note under 500 characters.';
    if (($_POST['will_handoff'] ?? '') !== '1') $errors[] = 'Confirm that you will bring the item to the office.';
    if (!$errors) {
        try {
            $statement = db()->prepare('INSERT INTO item_handoffs (finder_id, category, item_description, found_location, found_date, finder_note) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->execute([$user['id'], $values['category'], $values['item_description'], $values['found_location'], $values['found_date'], $values['finder_note'] ?: null]);
            $id = (int) db()->lastInsertId();
            audit((int) $user['id'], 'handoff_submitted', 'handoff', $id);
            flash('success', 'Your handoff details were recorded. Bring the item to the office; staff will verify receipt before listing it or awarding recognition.');
            redirect('/dashboard.php#handoffs');
        } catch (Throwable $exception) {
            error_log('ReturnPoint handoff error: ' . $exception->getMessage());
            $errors[] = 'We could not record the handoff right now. Please try again.';
        }
    }
}
render_header('Return a Found Item', 'return');
?>
<main id="main">
  <section class="page-hero shell"><div><p class="eyebrow"><span class="eyebrow-mark">●</span> For campus finders</p><h1>Help it find<br><em>its way home.</em></h1><p class="page-lead">Keep the item safe, tell the Lost &amp; Found Office what you found, and bring it in. Staff will check it, log a public-safe listing, and confirm your recognition.</p></div><div class="page-badge badge-return" aria-hidden="true"><span>↗</span><small>GOOD FIND<br>GOOD DEED</small></div></section>
  <section class="section shell handoff-layout">
    <div class="handoff-steps"><p class="eyebrow">How to return it</p><h2>Three thoughtful steps</h2><ol class="compact-steps"><li><b>Keep it safe</b><span>Don’t post private details or try to use a found phone, card, or device.</span></li><li><b>Bring it to the office</b><span>Visit the Lost &amp; Found Office during its published hours. Ask reception or campus security if you need directions.</span></li><li><b>Log the handoff</b><span>Submit the details below and show the item to staff. Your handoff becomes verified only when staff receive it in person.</span></li></ol><div class="award-callout"><span class="award-medal small-medal"><span>✦</span></span><div><b>Recognition follows verification</b><p>Verified returns earn digital points and badges in your account. No award is issued while a handoff is still pending.</p><a href="/how-it-works.php#recognition">See recognition levels →</a></div></div></div>
    <div class="form-main"><div class="form-heading"><p class="eyebrow">Found-item handoff</p><h2>Tell us what you found</h2><p>Signed in as <?= e($user['name']) ?>. This starts the record; staff still need to accept the physical item.</p></div>
      <?php if ($errors): ?><div class="form-errors" role="alert"><strong>Please check these details:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" class="demo-form" action="/return-item.php"><?= csrf_field() ?>
        <div class="field"><label for="category">Category <span>*</span></label><select id="category" name="category" required><option value="" disabled <?= $values['category'] === '' ? 'selected' : '' ?>>Choose a category</option><?php foreach (categories() as $key => $label): ?><option value="<?= e($key) ?>" <?= $values['category'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="item_description">What does it look like? <span>*</span></label><textarea id="item_description" name="item_description" rows="4" minlength="8" maxlength="500" placeholder="A short description for the office team." required><?= e($values['item_description']) ?></textarea></div>
        <div class="field"><label for="found_location">Where did you find it? <span>*</span></label><input id="found_location" name="found_location" value="<?= e($values['found_location']) ?>" maxlength="160" placeholder="Building, room, or campus area" required></div>
        <div class="field"><label for="found_date">When did you find it? <span>*</span></label><input id="found_date" type="date" name="found_date" value="<?= e($values['found_date']) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
        <div class="field"><label for="finder_note">Note for staff <small>Optional</small></label><textarea id="finder_note" name="finder_note" rows="3" maxlength="500" placeholder="Anything useful for the handoff. Leave private owner details out."><?= e($values['finder_note']) ?></textarea></div>
        <label class="check-row"><input type="checkbox" name="will_handoff" value="1" required><span>I will bring the physical item to the Lost &amp; Found Office for staff to verify.</span></label>
        <button class="button" type="submit">Record found item <span aria-hidden="true">→</span></button>
      </form>
    </div>
  </section>
</main>
<?php render_footer(); ?>
