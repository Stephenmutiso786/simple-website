<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$errors = [];
$values = ['title' => '', 'category' => '', 'description' => '', 'private_details' => '', 'location' => '', 'date_lost' => date('Y-m-d')];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $_) $values[$key] = trim((string) ($_POST[$key] ?? ''));
    if (mb_strlen($values['title']) < 2 || mb_strlen($values['title']) > 140) $errors[] = 'Add a short item name, up to 140 characters.';
    if (!isset(categories()[$values['category']])) $errors[] = 'Choose an item category.';
    if (mb_strlen($values['description']) < 10 || mb_strlen($values['description']) > 5000) $errors[] = 'Describe the item in 10 to 5,000 characters.';
    if (mb_strlen($values['private_details']) > 1500) $errors[] = 'Keep private identifying details under 1,500 characters.';
    if (mb_strlen($values['location']) < 2 || mb_strlen($values['location']) > 160) $errors[] = 'Enter where you last saw the item.';
    if (!valid_date($values['date_lost']) || $values['date_lost'] > date('Y-m-d')) $errors[] = 'Choose a valid date today or earlier.';
    if (!$errors) {
        $photo = null;
        try {
            $photo = upload_private_photo($_FILES['photo'] ?? []);
            $statement = db()->prepare('INSERT INTO lost_reports (user_id, category, title, description, private_details, location, date_lost, photo_file) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$user['id'], $values['category'], $values['title'], $values['description'], $values['private_details'] ?: null, $values['location'], $values['date_lost'], $photo]);
            $id = (int) db()->lastInsertId();
            audit((int) $user['id'], 'lost_report_created', 'lost_report', $id);
            flash('success', 'Your report was saved. You can track its status from your dashboard.');
            redirect('/dashboard.php#reports');
        } catch (RuntimeException $exception) {
            delete_private_photo($photo);
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            delete_private_photo($photo);
            error_log('ReturnPoint lost report error: ' . $exception->getMessage());
            $errors[] = 'We could not save the report right now. Please try again.';
        }
    }
}
render_header('Report a Lost Item', 'report');
?>
<main id="main">
  <section class="page-hero shell"><div><p class="eyebrow"><span class="eyebrow-mark">●</span> Lost something on campus?</p><h1>Tell us what’s<br><em>missing.</em></h1><p class="page-lead">Your report is visible only to you and authorized office staff. Keep one unique ownership detail private so staff can verify a future match.</p></div><div class="page-badge badge-report" aria-hidden="true"><span>02</span><small>REPORT<br>A LOSS</small></div></section>
  <section class="section shell form-layout">
    <div class="form-main"><div class="form-heading"><p class="eyebrow">Lost item report</p><h2>Share the details</h2><p>Signed in as <?= e($user['name']) ?>. Staff can contact you using your account details.</p></div>
      <?php if ($errors): ?><div class="form-errors" role="alert"><strong>Please check these details:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" action="/report-lost.php" enctype="multipart/form-data" class="demo-form">
        <?= csrf_field() ?>
        <div class="field"><label for="title">What did you lose? <span>*</span></label><input id="title" name="title" value="<?= e($values['title']) ?>" placeholder="e.g. Black calculator case" maxlength="140" required></div>
        <div class="form-row"><div class="field"><label for="category">Item category <span>*</span></label><select id="category" name="category" required><option value="" disabled <?= $values['category'] === '' ? 'selected' : '' ?>>Select a category</option><?php foreach (categories() as $key => $label): ?><option value="<?= e($key) ?>" <?= $values['category'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div class="field"><label for="date_lost">Date last seen <span>*</span></label><input id="date_lost" type="date" name="date_lost" value="<?= e($values['date_lost']) ?>" max="<?= e(date('Y-m-d')) ?>" required></div></div>
        <div class="field"><label for="location">Where did you last see it? <span>*</span></label><input id="location" name="location" value="<?= e($values['location']) ?>" placeholder="Building, room, or campus area" maxlength="160" required></div>
        <div class="field"><label for="description">Describe the item <span>*</span></label><textarea id="description" name="description" rows="5" minlength="10" maxlength="5000" placeholder="Colour, brand, case, or another helpful detail." required><?= e($values['description']) ?></textarea></div>
        <div class="field"><label for="private_details">Private ownership clues <small>Visible only to staff</small></label><textarea id="private_details" name="private_details" rows="3" maxlength="1500" placeholder="A serial number, passcode clue, or distinguishing mark. Do not include passwords."><?= e($values['private_details']) ?></textarea></div>
        <div class="field"><label for="photo">Photo <small>Optional · JPG, PNG, WebP · up to 3 MB</small></label><input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></div>
        <button class="button" type="submit">Save lost-item report <span aria-hidden="true">→</span></button><p class="form-disclaimer">Photos and private details are stored outside the public website and can be viewed only by you and authorized staff.</p>
      </form>
    </div>
    <aside class="form-aside"><div class="aside-card"><span class="aside-icon" aria-hidden="true">✦</span><p class="eyebrow">Make a useful report</p><h3>Details help staff match it.</h3><p>Try to remember what makes your item different from similar items.</p><ul class="check-list"><li>Colour, make, or general size</li><li>Where and when you last had it</li><li>A unique mark or accessory</li><li>How staff can contact you</li></ul></div><div class="aside-tip"><b>Already see a possible match?</b><p>Ask to claim the listing. Staff will verify ownership in person before returning it.</p><a href="/found-items.php">Search the register <span aria-hidden="true">→</span></a></div></aside>
  </section>
</main>
<?php render_footer(); ?>
