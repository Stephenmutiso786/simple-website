<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$itemId = filter_var($_GET['item'] ?? $_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
if (!$itemId) {
    flash('error', 'Choose an item from the found register first.');
    redirect('/found-items.php');
}
$statement = db()->prepare("SELECT id, ref_no, title, category, public_description, location, found_date FROM found_items WHERE id = ? AND status IN ('open', 'matched') LIMIT 1");
$statement->execute([$itemId]);
$item = $statement->fetch();
if (!$item) {
    flash('error', 'That item is no longer available in the register.');
    redirect('/found-items.php');
}
$existing = db()->prepare('SELECT id, status, created_at FROM claims WHERE item_id = ? AND user_id = ? LIMIT 1');
$existing->execute([$itemId, $user['id']]);
$claim = $existing->fetch();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $proof = trim((string) ($_POST['proof_text'] ?? ''));
    if (mb_strlen($proof) < 10 || mb_strlen($proof) > 2000) $error = 'Add 10 to 2,000 characters explaining how you can prove ownership.';
    elseif ($claim) $error = 'You already have a claim for this item. Check your dashboard for its status.';
    else {
        try {
            $save = db()->prepare('INSERT INTO claims (item_id, user_id, proof_text) VALUES (?, ?, ?)');
            $save->execute([$itemId, $user['id'], $proof]);
            $claimId = (int) db()->lastInsertId();
            audit((int) $user['id'], 'claim_submitted', 'claim', $claimId, $item['ref_no']);
            flash('success', 'Your claim was sent to office staff. They will verify proof in person before returning the item.');
            redirect('/dashboard.php#claims');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') $error = 'You already have a claim for this item.';
            else { error_log('ReturnPoint claim error: ' . $exception->getMessage()); $error = 'We could not save your claim right now.'; }
        }
    }
}
render_header('Claim an Item', 'found');
?>
<main id="main"><section class="page-hero shell"><div><p class="eyebrow"><span class="eyebrow-mark">●</span> Possible match</p><h1>Tell staff why<br><em>it belongs to you.</em></h1><p class="page-lead">This request is private. Staff compare your proof with the item in person before approving a return.</p></div><div class="page-badge badge-how" aria-hidden="true"><span>✓</span><small>OWNER<br>CHECK</small></div></section>
<section class="section shell claim-form-layout"><article class="claim-item-summary"><span class="item-category"><?= e(category_label($item['category'])) ?></span><h2><?= e($item['title']) ?></h2><p><?= e($item['public_description']) ?></p><dl><div><dt>Reference</dt><dd><?= e($item['ref_no']) ?></dd></div><div><dt>Found near</dt><dd><?= e($item['location']) ?></dd></div><div><dt>Date found</dt><dd><?= e(date_label($item['found_date'])) ?></dd></div></dl><a class="inline-link" href="/found-items.php">← Back to register</a></article>
<section class="form-main"><div class="form-heading"><p class="eyebrow">Claim request</p><h2>Private proof of ownership</h2><p>Signed in as <?= e($user['name']) ?>.</p></div>
<?php if ($claim): ?><div class="form-errors" role="status">You already have a <?= e($claim['status']) ?> claim for this item. Check <a href="/dashboard.php#claims">your dashboard</a> for updates.</div><?php elseif ($error): ?><div class="form-errors" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$claim): ?><form method="post" class="demo-form" action="/claim.php?item=<?= (int) $itemId ?>"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int) $itemId ?>"><div class="field"><label for="proof_text">What can you show or describe? <span>*</span></label><textarea id="proof_text" name="proof_text" rows="6" minlength="10" maxlength="2000" placeholder="For example, describe a private mark, unlock the device, or bring a receipt. Do not write account passwords here." required></textarea></div><p class="form-disclaimer">Staff see this information. It is not shown in the public item register.</p><button class="button" type="submit">Send claim for review <span aria-hidden="true">→</span></button></form><?php endif; ?></section></section></main>
<?php render_footer(); ?>
