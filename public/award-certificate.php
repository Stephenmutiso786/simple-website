<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$statement = db()->prepare('SELECT a.id, a.title, a.points, a.award_code, a.awarded_at, a.user_id, u.name AS recipient FROM awards a JOIN users u ON u.id = a.user_id WHERE a.id = ? LIMIT 1');
$statement->execute([$id ?: 0]);
$award = $statement->fetch();
if (!$award || ($user['role'] !== 'admin' && (int) $award['user_id'] !== (int) $user['id'])) {
    http_response_code(404);
    exit('Award not found.');
}
render_header('Recognition Certificate');
?>
<main id="main" class="shell certificate-page"><div class="certificate"><div class="certificate-mark">R</div><p class="eyebrow">ReturnPoint campus recognition</p><h1>Certificate of<br><em>Good Neighborship</em></h1><p class="certificate-presented">Awarded to</p><h2><?= e($award['recipient']) ?></h2><p class="certificate-copy">In recognition of a verified act of returning a found item to the campus Lost &amp; Found Office.</p><div class="certificate-award"><span>✦</span><div><small><?= e(strtoupper(str_replace('_', ' ', $award['award_code']))) ?></small><b><?= e($award['title']) ?></b></div><strong><?= (int) $award['points'] ?> pts</strong></div><div class="certificate-foot"><span>Issued <?= e(date_label($award['awarded_at'])) ?></span><span>ReturnPoint · Verified by campus staff</span></div></div><div class="certificate-actions"><button class="button" type="button" onclick="window.print()">Print certificate <span aria-hidden="true">↗</span></button><a class="quiet-link" href="/dashboard.php#awards">Back to awards</a></div></main>
<?php render_footer(); ?>
