<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') redirect('/admin.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
    if ($notificationId) {
        db()->prepare('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ?')->execute([$notificationId, $user['id']]);
        redirect('/dashboard.php#notifications');
    }
}
$reportsQuery = db()->prepare('SELECT r.id, r.title, r.category, r.location, r.date_lost, r.status, r.matched_item_id, r.photo_file, r.created_at, f.ref_no FROM lost_reports r LEFT JOIN found_items f ON f.id = r.matched_item_id WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 30');
$reportsQuery->execute([$user['id']]);
$reports = $reportsQuery->fetchAll();
$handoffsQuery = db()->prepare('SELECT h.id, h.category, h.item_description, h.found_location, h.found_date, h.status, h.created_at, i.ref_no FROM item_handoffs h LEFT JOIN found_items i ON i.id = h.found_item_id WHERE h.finder_id = ? ORDER BY h.created_at DESC LIMIT 30');
$handoffsQuery->execute([$user['id']]);
$handoffs = $handoffsQuery->fetchAll();
$claimsQuery = db()->prepare('SELECT c.id, c.status, c.created_at, i.ref_no, i.title, i.location FROM claims c JOIN found_items i ON i.id = c.item_id WHERE c.user_id = ? ORDER BY c.created_at DESC LIMIT 30');
$claimsQuery->execute([$user['id']]);
$claims = $claimsQuery->fetchAll();
$awardsQuery = db()->prepare('SELECT id, award_code, title, points, awarded_at FROM awards WHERE user_id = ? ORDER BY awarded_at DESC');
$awardsQuery->execute([$user['id']]);
$awards = $awardsQuery->fetchAll();
$noticeQuery = db()->prepare('SELECT id, title, message, target_url, created_at FROM notifications WHERE user_id = ? AND read_at IS NULL ORDER BY created_at DESC LIMIT 10');
$noticeQuery->execute([$user['id']]);
$notifications = $noticeQuery->fetchAll();
render_header('My Dashboard');
?>
<main id="main" class="shell dashboard-shell">
  <section class="dashboard-welcome"><div><p class="eyebrow">Your ReturnPoint account</p><h1>Welcome back, <em><?= e(explode(' ', trim($user['name']))[0]) ?>.</em></h1><p>Track reports, check claim decisions, and see recognition for verified handoffs.</p></div><div class="dashboard-actions"><a class="button" href="/report-lost.php">Report a loss <span aria-hidden="true">＋</span></a><a class="button button-outline" href="/return-item.php">Return an item <span aria-hidden="true">↗</span></a></div></section>
  <?php if ($notifications): ?><section class="dashboard-section" id="notifications"><div class="section-heading"><div><p class="eyebrow">Account updates</p><h2>New notifications</h2></div></div><div class="notification-list"><?php foreach ($notifications as $notification): ?><article class="notification-card"><span class="notice-dot" aria-hidden="true">●</span><div><b><?= e($notification['title']) ?></b><p><?= e($notification['message']) ?></p><small><?= e(date_label($notification['created_at'])) ?></small></div><?php if ($notification['target_url']): ?><a class="inline-link" href="<?= e($notification['target_url']) ?>">View <span>→</span></a><?php endif; ?><form method="post"><?= csrf_field() ?><input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>"><button class="text-button" type="submit">Mark read</button></form></article><?php endforeach; ?></div></section><?php endif; ?>

  <section class="dashboard-section" id="reports"><div class="section-heading"><div><p class="eyebrow">Your lost items</p><h2>Reports you’ve submitted</h2></div><a class="inline-link" href="/report-lost.php">New report <span>→</span></a></div>
    <?php if (!$reports): ?><div class="empty-panel"><p>You haven’t reported a lost item yet.</p><a href="/report-lost.php">Start a report →</a></div><?php else: ?><div class="table-scroll"><table><caption>Your private lost-item reports</caption><thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Last seen</th><th scope="col">Date lost</th><th scope="col">Status</th><th scope="col">Photo</th></tr></thead><tbody><?php foreach ($reports as $report): ?><tr><td><?= e($report['title']) ?></td><td><?= e(category_label($report['category'])) ?></td><td><?= e($report['location']) ?></td><td><?= e(date_label($report['date_lost'])) ?></td><td><span class="status-pill status-<?= e($report['status']) ?>"><?= e(ucfirst($report['status'])) ?></span><?php if ($report['matched_item_id']): ?> <a class="table-action" href="/claim.php?item=<?= (int) $report['matched_item_id'] ?>">Match <?= e($report['ref_no']) ?></a><?php endif; ?></td><td><?php if ($report['photo_file']): ?><a href="/private-photo.php?kind=report&amp;id=<?= (int) $report['id'] ?>">View photo</a><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

  <section class="dashboard-section" id="claims"><div class="section-heading"><div><p class="eyebrow">Your claim requests</p><h2>Claims in review</h2></div><a class="inline-link" href="/found-items.php">Browse register <span>→</span></a></div>
    <?php if (!$claims): ?><div class="empty-panel"><p>No claims yet. If a listing looks like your item, request a private ownership check.</p><a href="/found-items.php">View open items →</a></div><?php else: ?><div class="table-scroll"><table><caption>Your found-item claim requests</caption><thead><tr><th scope="col">Reference</th><th scope="col">Item</th><th scope="col">Found near</th><th scope="col">Requested</th><th scope="col">Status</th></tr></thead><tbody><?php foreach ($claims as $claim): ?><tr><td><?= e($claim['ref_no']) ?></td><td><?= e($claim['title']) ?></td><td><?= e($claim['location']) ?></td><td><?= e(date_label($claim['created_at'])) ?></td><td><span class="status-pill status-<?= e($claim['status']) ?>"><?= e(ucfirst($claim['status'])) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

  <section class="dashboard-section" id="handoffs"><div class="section-heading"><div><p class="eyebrow">Your found-item handoffs</p><h2>Good deeds in progress</h2></div><a class="inline-link" href="/return-item.php">Return another item <span>→</span></a></div>
    <?php if (!$handoffs): ?><div class="empty-panel"><p>When you hand in an item and staff verify receipt, it will appear here.</p><a href="/return-item.php">Start a handoff →</a></div><?php else: ?><div class="table-scroll"><table><caption>Your reported handoffs</caption><thead><tr><th scope="col">Description</th><th scope="col">Found near</th><th scope="col">Date found</th><th scope="col">Status</th><th scope="col">Register ref</th></tr></thead><tbody><?php foreach ($handoffs as $handoff): ?><tr><td><?= e($handoff['item_description']) ?></td><td><?= e($handoff['found_location']) ?></td><td><?= e(date_label($handoff['found_date'])) ?></td><td><span class="status-pill status-<?= e($handoff['status']) ?>"><?= e($handoff['status'] === 'received' ? 'Verified' : ucfirst($handoff['status'])) ?></span></td><td><?= e($handoff['ref_no'] ?: 'Awaiting staff') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

  <section class="dashboard-section" id="awards"><div class="section-heading"><div><p class="eyebrow">Recognition</p><h2>Your verified-return awards</h2></div><a class="inline-link" href="/how-it-works.php#recognition">How awards work <span>→</span></a></div>
    <?php if (!$awards): ?><div class="award-empty"><span class="award-medal small-medal"><span>✦</span></span><div><b>Your first badge is waiting.</b><p>Hand in an item and ask staff to confirm receipt. Recognition is awarded after verification.</p><a href="/return-item.php">Return a found item →</a></div></div><?php else: ?><div class="award-grid"><?php foreach ($awards as $award): ?><article class="award-card"><span class="award-medal"><span><?= $award['award_code'] === 'return_champion' ? '★' : '✦' ?></span></span><small><?= e(strtoupper(str_replace('_', ' ', $award['award_code']))) ?></small><h3><?= e($award['title']) ?></h3><p><?= (int) $award['points'] ?> recognition points · <?= e(date_label($award['awarded_at'])) ?></p><a href="/award-certificate.php?id=<?= (int) $award['id'] ?>">View certificate <span aria-hidden="true">↗</span></a></article><?php endforeach; ?></div><?php endif; ?>
  </section>
</main>
<?php render_footer(); ?>
