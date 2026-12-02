<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$admin = require_admin();

$tabs = ['overview', 'items', 'handoffs', 'reports', 'claims', 'users', 'messages', 'activity'];
$tab = (string) ($_GET['tab'] ?? 'overview');
if (!in_array($tab, $tabs, true) && $tab !== 'export') $tab = 'overview';

function admin_notice(string $message, string $type = 'success'): never
{
    flash($type, $message);
    $tab = preg_replace('/[^a-z]/', '', (string) ($_POST['return_tab'] ?? 'overview')) ?: 'overview';
    redirect('/admin.php?tab=' . rawurlencode($tab));
}

function csv_cell(mixed $value): string
{
    $value = (string) $value;
    if ($value !== '' && preg_match('/\A[\s]*[=+@\-]/u', $value)) $value = "'" . $value;
    return $value;
}

if ($tab === 'export' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="returnpoint-report-' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Type', 'Reference / ID', 'Item or subject', 'Category', 'Location', 'Owner / sender', 'Status', 'Date']);
    $items = db()->query('SELECT id, ref_no, title, category, location, found_date, status FROM found_items ORDER BY id')->fetchAll();
    foreach ($items as $row) fputcsv($output, array_map('csv_cell', ['Found item', $row['ref_no'], $row['title'], category_label($row['category']), $row['location'], '', $row['status'], $row['found_date']]));
    $reports = db()->query('SELECT r.id, r.title, r.category, r.location, r.status, r.date_lost, u.student_number FROM lost_reports r JOIN users u ON u.id = r.user_id ORDER BY r.id')->fetchAll();
    foreach ($reports as $row) fputcsv($output, array_map('csv_cell', ['Lost report', $row['id'], $row['title'], category_label($row['category']), $row['location'], $row['student_number'], $row['status'], $row['date_lost']]));
    fclose($output);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $uploadedPhoto = null;
    try {
        if ($action === 'save_item') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: null;
            $title = trim((string) ($_POST['title'] ?? ''));
            $category = (string) ($_POST['category'] ?? '');
            $description = trim((string) ($_POST['public_description'] ?? ''));
            $private = trim((string) ($_POST['private_details'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? ''));
            $foundDate = trim((string) ($_POST['found_date'] ?? ''));
            $status = (string) ($_POST['status'] ?? 'open');
            if (mb_strlen($title) < 2 || mb_strlen($title) > 140 || !isset(categories()[$category]) || mb_strlen($description) < 8 || mb_strlen($description) > 500 || mb_strlen($private) > 1500 || mb_strlen($location) < 2 || mb_strlen($location) > 160 || !valid_date($foundDate) || $foundDate > date('Y-m-d')) {
                throw new RuntimeException('Check the item title, category, description, location, and date.');
            }
            if (!in_array($status, ['open', 'matched', 'returned', 'archived'], true)) throw new RuntimeException('Choose a valid item status.');
            $photo = $uploadedPhoto = upload_private_photo($_FILES['photo'] ?? []);
            $oldPhoto = null;
            if ($id) {
                $old = db()->prepare('SELECT photo_file FROM found_items WHERE id = ?');
                $old->execute([$id]);
                $oldRow = $old->fetch();
                if (!$oldRow) throw new RuntimeException('That item no longer exists.');
                $oldPhoto = $oldRow['photo_file'];
                $sql = "UPDATE found_items SET title=?, category=?, public_description=?, private_details=?, location=?, found_date=?, status=?, photo_file=COALESCE(?, photo_file), returned_at=IF(?='returned', COALESCE(returned_at, UTC_TIMESTAMP()), NULL), returned_to=IF(?='returned', returned_to, NULL) WHERE id=?";
                db()->beginTransaction();
                db()->prepare($sql)->execute([$title, $category, $description, $private ?: null, $location, $foundDate, $status, $photo, $status, $status, $id]);
                audit((int) $admin['id'], 'item_updated', 'found_item', $id, $status);
                db()->commit();
                if ($photo && $oldPhoto) delete_private_photo($oldPhoto);
                admin_notice('Found item updated.');
            } else {
                $temporaryRef = 'RP-PENDING-' . bin2hex(random_bytes(5));
                db()->beginTransaction();
                $insert = db()->prepare('INSERT INTO found_items (ref_no, title, category, public_description, private_details, location, found_date, status, photo_file, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([$temporaryRef, $title, $category, $description, $private ?: null, $location, $foundDate, $status, $photo, $admin['id']]);
                $newId = (int) db()->lastInsertId();
                $ref = 'RP-' . str_pad((string) $newId, 6, '0', STR_PAD_LEFT);
                db()->prepare('UPDATE found_items SET ref_no = ? WHERE id = ?')->execute([$ref, $newId]);
                audit((int) $admin['id'], 'item_created', 'found_item', $newId, $ref);
                db()->commit();
                admin_notice('Found item added to the register as ' . $ref . '.');
            }
        } elseif ($action === 'delete_item') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || ($_POST['confirm'] ?? '') !== 'yes') throw new RuntimeException('Confirm the item deletion first.');
            $find = db()->prepare('SELECT photo_file, ref_no FROM found_items WHERE id = ?');
            $find->execute([$id]);
            $item = $find->fetch();
            if (!$item) throw new RuntimeException('That item no longer exists.');
            db()->beginTransaction();
            db()->prepare("UPDATE lost_reports SET status = 'open', matched_item_id = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE matched_item_id = ? AND status = 'matched'")->execute([$id]);
            audit((int) $admin['id'], 'item_deleted', 'found_item', $id, $item['ref_no']);
            db()->prepare('DELETE FROM found_items WHERE id = ?')->execute([$id]);
            db()->commit();
            delete_private_photo($item['photo_file']);
            admin_notice('The item and its related claim records were deleted.');
        } elseif ($action === 'accept_handoff') {
            $handoffId = filter_var($_POST['handoff_id'] ?? null, FILTER_VALIDATE_INT);
            $title = trim((string) ($_POST['public_title'] ?? ''));
            $description = trim((string) ($_POST['public_description'] ?? ''));
            $private = trim((string) ($_POST['private_details'] ?? ''));
            if (!$handoffId || mb_strlen($title) < 2 || mb_strlen($title) > 140 || mb_strlen($description) < 8 || mb_strlen($description) > 500 || mb_strlen($private) > 1500) throw new RuntimeException('Add a public-safe item title and description before accepting the handoff.');
            db()->beginTransaction();
            $find = db()->prepare("SELECT * FROM item_handoffs WHERE id = ? AND status = 'pending' FOR UPDATE");
            $find->execute([$handoffId]);
            $handoff = $find->fetch();
            if (!$handoff) throw new RuntimeException('This handoff has already been reviewed.');
            $temporaryRef = 'RP-PENDING-' . bin2hex(random_bytes(5));
            $insert = db()->prepare("INSERT INTO found_items (ref_no, title, category, public_description, private_details, location, found_date, status, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'open', ?)");
            $insert->execute([$temporaryRef, $title, $handoff['category'], $description, $private ?: null, $handoff['found_location'], $handoff['found_date'], $admin['id']]);
            $itemId = (int) db()->lastInsertId();
            $reference = 'RP-' . str_pad((string) $itemId, 6, '0', STR_PAD_LEFT);
            db()->prepare('UPDATE found_items SET ref_no = ? WHERE id = ?')->execute([$reference, $itemId]);
            db()->prepare("UPDATE item_handoffs SET status = 'received', found_item_id = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$itemId, $admin['id'], $handoffId]);
            $numberOfReturns = db()->prepare("SELECT COUNT(*) FROM item_handoffs WHERE finder_id = ? AND status = 'received'");
            $numberOfReturns->execute([$handoff['finder_id']]);
            $milestones = [1 => ['good_neighbor', 'Good Neighbor', 10], 3 => ['campus_helper', 'Campus Helper', 25], 5 => ['return_champion', 'ReturnPoint Champion', 50]];
            $verifiedCount = (int) $numberOfReturns->fetchColumn();
            if (isset($milestones[$verifiedCount])) {
                [$code, $awardTitle, $points] = $milestones[$verifiedCount];
                $awardInsert = db()->prepare('INSERT IGNORE INTO awards (user_id, handoff_id, award_code, title, points) VALUES (?, ?, ?, ?, ?)');
                $awardInsert->execute([$handoff['finder_id'], $handoffId, $code, $awardTitle, $points]);
                if ($awardInsert->rowCount() === 1) notify_user((int) $handoff['finder_id'], 'You earned a ' . $awardTitle . ' award', 'Staff verified your found-item handoff. ' . $points . ' recognition points were added to your account.', '/dashboard.php#awards');
            }
            notify_user((int) $handoff['finder_id'], 'Your handoff was verified', 'The office accepted your item. Register reference: ' . $reference . '.', '/found-items.php?q=' . rawurlencode($reference));
            audit((int) $admin['id'], 'handoff_verified', 'handoff', $handoffId, $reference);
            db()->commit();
            admin_notice('Handoff verified and listing ' . $reference . ' created.');
        } elseif ($action === 'decline_handoff') {
            $id = filter_var($_POST['handoff_id'] ?? null, FILTER_VALIDATE_INT);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (!$id) throw new RuntimeException('Choose a handoff to review.');
            db()->beginTransaction();
            $find = db()->prepare("SELECT finder_id FROM item_handoffs WHERE id = ? AND status = 'pending' FOR UPDATE");
            $find->execute([$id]);
            $handoff = $find->fetch();
            if (!$handoff) throw new RuntimeException('This handoff has already been reviewed.');
            db()->prepare("UPDATE item_handoffs SET status = 'declined', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$admin['id'], $id]);
            notify_user((int) $handoff['finder_id'], 'Handoff needs follow-up', $reason ?: 'The office could not verify receipt of this item. Please contact the Lost & Found Office.', '/contact.php');
            audit((int) $admin['id'], 'handoff_declined', 'handoff', $id);
            db()->commit();
            admin_notice('Handoff reviewed. The finder was notified.');
        } elseif ($action === 'match_report') {
            $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
            $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$reportId || !$itemId) throw new RuntimeException('Select both a lost report and found item.');
            db()->beginTransaction();
            $reportQuery = db()->prepare("SELECT user_id, matched_item_id FROM lost_reports WHERE id = ? AND status IN ('open', 'matched') FOR UPDATE");
            $reportQuery->execute([$reportId]);
            $report = $reportQuery->fetch();
            $itemQuery = db()->prepare("SELECT ref_no, title FROM found_items WHERE id = ? AND status = 'open' FOR UPDATE");
            $itemQuery->execute([$itemId]);
            $item = $itemQuery->fetch();
            if (!$report || !$item) throw new RuntimeException('The report or item is no longer available for matching.');
            if ($report['matched_item_id'] && (int) $report['matched_item_id'] !== $itemId) {
                db()->prepare("UPDATE found_items SET status = 'open' WHERE id = ? AND status = 'matched' AND NOT EXISTS (SELECT 1 FROM lost_reports WHERE matched_item_id = ? AND status = 'matched' AND id <> ?)")->execute([$report['matched_item_id'], $report['matched_item_id'], $reportId]);
            }
            db()->prepare("UPDATE lost_reports SET status = 'matched', matched_item_id = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$itemId, $admin['id'], $reportId]);
            db()->prepare("UPDATE found_items SET status = 'matched' WHERE id = ?")->execute([$itemId]);
            notify_user((int) $report['user_id'], 'Possible match found', 'Staff found a possible match for your report: ' . $item['ref_no'] . ' ' . $item['title'] . '. Send a claim request and bring proof of ownership to the office.', '/claim.php?item=' . $itemId);
            audit((int) $admin['id'], 'report_matched', 'lost_report', $reportId, $item['ref_no']);
            db()->commit();
            admin_notice('Possible match recorded and the student was notified.');
        } elseif ($action === 'review_claim') {
            $claimId = filter_var($_POST['claim_id'] ?? null, FILTER_VALIDATE_INT);
            $decision = (string) ($_POST['decision'] ?? '');
            if (!$claimId || !in_array($decision, ['approved', 'rejected'], true)) throw new RuntimeException('Choose a claim and a valid decision.');
            db()->beginTransaction();
            $find = db()->prepare("SELECT c.user_id, c.item_id, i.ref_no, i.title, i.status FROM claims c JOIN found_items i ON i.id = c.item_id WHERE c.id = ? AND c.status = 'pending' FOR UPDATE");
            $find->execute([$claimId]);
            $claim = $find->fetch();
            if (!$claim) throw new RuntimeException('This claim has already been reviewed.');
            if ($decision === 'approved' && !in_array($claim['status'], ['open', 'matched'], true)) throw new RuntimeException('This item is no longer available to return.');
            db()->prepare('UPDATE claims SET status = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$decision, $admin['id'], $claimId]);
            if ($decision === 'approved') {
                db()->prepare("UPDATE found_items SET status = 'returned', returned_to = ?, returned_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$claim['user_id'], $claim['item_id']]);
                db()->prepare("UPDATE lost_reports SET status = 'closed', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE matched_item_id = ? AND status = 'matched'")->execute([$admin['id'], $claim['item_id']]);
                notify_user((int) $claim['user_id'], 'Your claim was approved', 'Visit the Lost & Found Office with your campus ID to collect item ' . $claim['ref_no'] . '.', '/contact.php');
                $otherClaims = db()->prepare("SELECT id, user_id FROM claims WHERE item_id = ? AND id <> ? AND status = 'pending' FOR UPDATE");
                $otherClaims->execute([$claim['item_id'], $claimId]);
                foreach ($otherClaims->fetchAll() as $otherClaim) {
                    db()->prepare("UPDATE claims SET status = 'rejected', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$admin['id'], $otherClaim['id']]);
                    notify_user((int) $otherClaim['user_id'], 'Item returned to its verified owner', 'The item ' . $claim['ref_no'] . ' has been returned after staff verified another claim.', '/found-items.php');
                }
            } else {
                db()->prepare("UPDATE found_items SET status = 'open' WHERE id = ? AND status = 'matched'")->execute([$claim['item_id']]);
                db()->prepare("UPDATE lost_reports SET status = 'open', matched_item_id = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE matched_item_id = ? AND status = 'matched'")->execute([$claim['item_id']]);
                notify_user((int) $claim['user_id'], 'Your claim was not approved', 'Staff could not verify this ownership claim. Contact the office if you need clarification.', '/contact.php');
            }
            audit((int) $admin['id'], 'claim_' . $decision, 'claim', $claimId, $claim['ref_no']);
            db()->commit();
            admin_notice('Claim ' . $decision . '.');
        } elseif ($action === 'user_update') {
            $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
            $role = (string) ($_POST['role'] ?? 'student');
            $active = (string) ($_POST['is_active'] ?? '1');
            if (!$id || !in_array($role, ['student', 'admin'], true) || !in_array($active, ['0', '1'], true)) throw new RuntimeException('Choose a valid user role and status.');
            if ((int) $id === (int) $admin['id'] && ($role !== 'admin' || $active !== '1')) throw new RuntimeException('You cannot remove your own active administrator access.');
            if ($role !== 'admin' || $active !== '1') {
                $admins = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                $current = db()->prepare("SELECT role, is_active FROM users WHERE id = ?");
                $current->execute([$id]);
                $old = $current->fetch();
                if ($old && $old['role'] === 'admin' && (int) $old['is_active'] === 1 && $admins <= 1) throw new RuntimeException('Keep at least one active administrator account.');
            }
            db()->prepare('UPDATE users SET role = ?, is_active = ? WHERE id = ?')->execute([$role, (int) $active, $id]);
            audit((int) $admin['id'], 'user_access_updated', 'user', $id, $role . ':' . $active);
            admin_notice('User access updated.');
        } elseif ($action === 'mark_message_read') {
            $id = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Choose a message.');
            db()->prepare('UPDATE contact_messages SET read_at = COALESCE(read_at, UTC_TIMESTAMP()) WHERE id = ?')->execute([$id]);
            audit((int) $admin['id'], 'message_read', 'contact_message', $id);
            admin_notice('Message marked as read.');
        } else {
            throw new RuntimeException('That admin action is not available.');
        }
    } catch (Throwable $exception) {
        if (db()->inTransaction()) db()->rollBack();
        delete_private_photo($uploadedPhoto);
        if ($exception instanceof PDOException) {
            error_log('ReturnPoint admin database error: ' . $exception->getMessage());
            admin_notice('That change could not be saved. Please review the record and try again.', 'error');
        }
        if ($exception instanceof RuntimeException) admin_notice($exception->getMessage(), 'error');
        error_log('ReturnPoint admin action error: ' . $exception->getMessage());
        admin_notice('That action could not be completed. Check the form and try again.', 'error');
    }
}

$counts = [
    'open' => (int) db()->query("SELECT COUNT(*) FROM found_items WHERE status IN ('open', 'matched')")->fetchColumn(),
    'reports' => (int) db()->query("SELECT COUNT(*) FROM lost_reports WHERE status = 'open'")->fetchColumn(),
    'handoffs' => (int) db()->query("SELECT COUNT(*) FROM item_handoffs WHERE status = 'pending'")->fetchColumn(),
    'claims' => (int) db()->query("SELECT COUNT(*) FROM claims WHERE status = 'pending'")->fetchColumn(),
    'returned' => (int) db()->query("SELECT COUNT(*) FROM found_items WHERE status = 'returned' AND returned_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY")->fetchColumn(),
];
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$editItem = null;
if ($editId) { $q = db()->prepare('SELECT * FROM found_items WHERE id = ?'); $q->execute([$editId]); $editItem = $q->fetch() ?: null; }
$items = db()->query("SELECT * FROM found_items WHERE status <> 'archived' ORDER BY found_date DESC, id DESC LIMIT 100")->fetchAll();
$reports = db()->query("SELECT r.*, u.name AS reporter, u.student_number, f.ref_no FROM lost_reports r JOIN users u ON u.id = r.user_id LEFT JOIN found_items f ON f.id = r.matched_item_id WHERE r.status IN ('open','matched') ORDER BY r.created_at DESC LIMIT 100")->fetchAll();
$openItems = db()->query("SELECT id, ref_no, title FROM found_items WHERE status = 'open' ORDER BY found_date DESC")->fetchAll();
$handoffs = db()->query("SELECT h.*, u.name AS finder, u.student_number, u.email FROM item_handoffs h JOIN users u ON u.id = h.finder_id WHERE h.status = 'pending' ORDER BY h.created_at ASC LIMIT 100")->fetchAll();
$claims = db()->query("SELECT c.*, u.name AS claimant, u.student_number, i.ref_no, i.title, i.status AS item_status FROM claims c JOIN users u ON u.id = c.user_id JOIN found_items i ON i.id = c.item_id WHERE c.status = 'pending' ORDER BY c.created_at ASC LIMIT 100")->fetchAll();
$users = db()->query('SELECT id, name, student_number, email, role, is_active, created_at FROM users ORDER BY created_at DESC LIMIT 200')->fetchAll();
$messages = db()->query('SELECT * FROM contact_messages ORDER BY (read_at IS NULL) DESC, created_at DESC LIMIT 100')->fetchAll();
$activity = db()->query('SELECT a.*, u.name AS actor FROM activity_log a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.created_at DESC LIMIT 100')->fetchAll();
render_header('Staff Dashboard', '', true, 'staff-dashboard');
?>
<main id="main" class="shell admin-shell">
  <div class="admin-warning"><span aria-hidden="true">✓</span><p><b>Secure staff area.</b> You are signed in as <?= e($admin['name']) ?>. Actions are role-checked, recorded, and saved to the campus database.</p><a href="/admin.php?tab=export">Export CSV ↗</a></div>
  <div class="admin-heading"><div><p class="eyebrow">Lost &amp; Found Office · staff workspace</p><h1>ReturnPoint <em>control desk.</em></h1><p>Review handoffs, connect lost reports, and make sure every item is properly returned.</p></div><a class="button" href="/admin.php?tab=items#item-form">＋ Add found item</a></div>
  <nav class="admin-tabs" aria-label="Admin sections"><?php foreach (['overview' => 'Overview', 'items' => 'Found items', 'handoffs' => 'Handoffs', 'reports' => 'Lost reports', 'claims' => 'Claims', 'users' => 'Users', 'messages' => 'Messages', 'activity' => 'Activity'] as $key => $label): ?><a class="<?= $tab === $key ? 'selected' : '' ?>" href="/admin.php?tab=<?= e($key) ?>"><?= e($label) ?><?php if ($key === 'handoffs' && $counts['handoffs']): ?> <b><?= $counts['handoffs'] ?></b><?php elseif ($key === 'reports' && $counts['reports']): ?> <b><?= $counts['reports'] ?></b><?php elseif ($key === 'claims' && $counts['claims']): ?> <b><?= $counts['claims'] ?></b><?php endif; ?></a><?php endforeach; ?></nav>
  <section class="admin-stats" aria-label="Live register summary"><article><span class="stat-icon stat-orange" aria-hidden="true">▤</span><div><small>OPEN / MATCHED ITEMS</small><b><?= number_format($counts['open']) ?></b></div></article><article><span class="stat-icon stat-gold" aria-hidden="true">↗</span><div><small>PENDING HANDOFFS</small><b><?= number_format($counts['handoffs']) ?></b></div></article><article><span class="stat-icon stat-blue" aria-hidden="true">⌕</span><div><small>LOST REPORTS</small><b><?= number_format($counts['reports']) ?></b></div></article><article><span class="stat-icon stat-lilac" aria-hidden="true">✓</span><div><small>CLAIMS TO REVIEW</small><b><?= number_format($counts['claims']) ?></b></div></article></section>

  <?php if ($tab === 'overview'): ?>
    <section class="admin-grid"><article class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Office queue</p><h2>Items needing attention</h2></div><span class="request-count"><?= $counts['handoffs'] + $counts['claims'] ?></span></div><div class="queue-links"><a href="/admin.php?tab=handoffs"><b><?= $counts['handoffs'] ?></b><span>found-item handoffs to verify</span><em>Review →</em></a><a href="/admin.php?tab=reports"><b><?= $counts['reports'] ?></b><span>open lost reports</span><em>Match →</em></a><a href="/admin.php?tab=claims"><b><?= $counts['claims'] ?></b><span>ownership claims to review</span><em>Review →</em></a></div><div class="panel-footnote"><?= $counts['returned'] ?> items were marked returned during the last 30 days.</div></article><article class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Quick links</p><h2>Manage ReturnPoint</h2></div></div><div class="quick-links"><a href="/admin.php?tab=items#item-form">＋ Add or update a listing</a><a href="/admin.php?tab=users">♙ Review user roles</a><a href="/admin.php?tab=messages">✉ Read contact messages</a><a href="/admin.php?tab=activity">◷ View the audit trail</a><a href="/admin.php?tab=export">⇩ Download a CSV report</a></div></article></section>
    <section class="admin-panel admin-latest"><div class="panel-heading"><div><p class="eyebrow">Recent register activity</p><h2>Latest found items</h2></div><a href="/admin.php?tab=items">Manage items ↗</a></div><div class="table-scroll"><table><caption>Latest found items</caption><thead><tr><th>Reference</th><th>Item</th><th>Location</th><th>Found date</th><th>Status</th><th></th></tr></thead><tbody><?php foreach (array_slice($items, 0, 6) as $item): ?><tr><td><?= e($item['ref_no']) ?></td><td><?= e($item['title']) ?></td><td><?= e($item['location']) ?></td><td><?= e(date_label($item['found_date'])) ?></td><td><span class="status-pill status-<?= e($item['status']) ?>"><?= e(ucfirst($item['status'])) ?></span></td><td><a class="table-action" href="/admin.php?tab=items&amp;edit=<?= (int) $item['id'] ?>#item-form">Edit</a></td></tr><?php endforeach; ?><?php if (!$items): ?><tr><td colspan="6">No listings yet. Add an item after the office receives it.</td></tr><?php endif; ?></tbody></table></div></section>
  <?php elseif ($tab === 'items'): ?>
    <section class="admin-panel admin-latest"><div class="panel-heading"><div><p class="eyebrow">Register management</p><h2>Found items</h2></div><a href="/found-items.php">Public register ↗</a></div><div class="table-scroll"><table><caption>Items managed by the Lost &amp; Found Office</caption><thead><tr><th>Reference</th><th>Item</th><th>Category</th><th>Location</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td><?= e($item['ref_no']) ?></td><td><?= e($item['title']) ?></td><td><?= e(category_label($item['category'])) ?></td><td><?= e($item['location']) ?></td><td><span class="status-pill status-<?= e($item['status']) ?>"><?= e(ucfirst($item['status'])) ?></span><?php if ($item['photo_file']): ?> <a href="/private-photo.php?kind=item&amp;id=<?= (int) $item['id'] ?>">Photo</a><?php endif; ?></td><td class="action-cell"><a class="table-action" href="/admin.php?tab=items&amp;edit=<?= (int) $item['id'] ?>#item-form">Edit</a><form method="post" class="inline-form" onsubmit="return confirm('Delete this item and its claim records?')"><?= csrf_field() ?><input type="hidden" name="return_tab" value="items"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="confirm" value="yes"><button class="table-action danger-action" type="submit">Delete</button></form></td></tr><?php endforeach; ?><?php if (!$items): ?><tr><td colspan="6">No found items have been entered.</td></tr><?php endif; ?></tbody></table></div></section>
    <section class="admin-panel add-item-panel" id="item-form"><div class="panel-heading"><div><p class="eyebrow">Register entry</p><h2><?= $editItem ? 'Edit ' . e($editItem['ref_no']) : 'Add found item' ?></h2></div><?php if ($editItem): ?><a href="/admin.php?tab=items#item-form">Cancel edit</a><?php endif; ?></div><form class="admin-form admin-item-form" method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="return_tab" value="items"><input type="hidden" name="action" value="save_item"><input type="hidden" name="id" value="<?= (int) ($editItem['id'] ?? 0) ?>"><div class="form-row"><div class="field"><label for="title">Public item name</label><input id="title" name="title" maxlength="140" value="<?= e($editItem['title'] ?? '') ?>" required></div><div class="field"><label for="category">Category</label><select id="category" name="category" required><?php foreach (categories() as $key => $label): ?><option value="<?= e($key) ?>" <?= ($editItem['category'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div></div><div class="form-row"><div class="field"><label for="location">Found near</label><input id="location" name="location" maxlength="160" value="<?= e($editItem['location'] ?? '') ?>" required></div><div class="field"><label for="found_date">Found date</label><input id="found_date" type="date" name="found_date" value="<?= e($editItem['found_date'] ?? date('Y-m-d')) ?>" required></div></div><div class="field"><label for="public_description">Public-safe description</label><textarea id="public_description" name="public_description" rows="3" maxlength="500" required><?= e($editItem['public_description'] ?? '') ?></textarea></div><div class="field"><label for="private_details">Private identifying details <small>Office staff only</small></label><textarea id="private_details" name="private_details" rows="2" maxlength="1500"><?= e($editItem['private_details'] ?? '') ?></textarea></div><div class="form-row"><div class="field"><label for="status">Status</label><select id="status" name="status"><?php foreach (['open' => 'Open', 'matched' => 'Matched', 'returned' => 'Returned', 'archived' => 'Archived'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($editItem['status'] ?? 'open') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div class="field"><label for="photo">Private reference photo <small>JPG, PNG, WebP · max 3 MB</small></label><input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></div></div><button class="button" type="submit"><?= $editItem ? 'Save changes' : 'Add to register' ?> <span>→</span></button><p class="form-disclaimer">Keep unique details private. Photos are available to staff only.</p></form></section>
  <?php elseif ($tab === 'handoffs'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Finder submissions</p><h2>Verify item handoffs</h2></div></div><?php if (!$handoffs): ?><div class="empty-panel"><p>No handoffs are waiting for review.</p></div><?php endif; ?><div class="handoff-admin-list"><?php foreach ($handoffs as $handoff): ?><article class="handoff-admin-card"><div class="handoff-admin-meta"><span class="status-pill status-pending">Pending physical check</span><span><?= e(date_label($handoff['created_at'])) ?></span></div><h3><?= e(category_label($handoff['category'])) ?> · found <?= e(date_label($handoff['found_date'])) ?></h3><p><?= e($handoff['item_description']) ?></p><div class="handoff-finder"><b><?= e($handoff['finder']) ?> · <?= e($handoff['student_number']) ?></b><a href="mailto:<?= e($handoff['email']) ?>"><?= e($handoff['email']) ?></a><span><?= e($handoff['found_location']) ?></span></div><?php if ($handoff['finder_note']): ?><p class="private-proof"><b>Finder note:</b> <?= e($handoff['finder_note']) ?></p><?php endif; ?><div class="handoff-admin-actions"><form method="post" class="accept-handoff-form"><?= csrf_field() ?><input type="hidden" name="return_tab" value="handoffs"><input type="hidden" name="action" value="accept_handoff"><input type="hidden" name="handoff_id" value="<?= (int) $handoff['id'] ?>"><div class="field"><label>Public item name</label><input name="public_title" maxlength="140" placeholder="e.g. Stainless water bottle" required></div><div class="field"><label>Public-safe description</label><input name="public_description" maxlength="500" placeholder="Keep unique clues private" required></div><div class="field"><label>Private detail for verification <small>Optional</small></label><input name="private_details" maxlength="1500"></div><button class="button" type="submit">Verify &amp; list item</button></form><form method="post" class="decline-handoff-form"><?= csrf_field() ?><input type="hidden" name="return_tab" value="handoffs"><input type="hidden" name="action" value="decline_handoff"><input type="hidden" name="handoff_id" value="<?= (int) $handoff['id'] ?>"><div class="field"><label>Follow-up note</label><input name="reason" maxlength="500" placeholder="Optional note to finder"></div><button class="table-action danger-action" type="submit">Decline / follow up</button></form></div></article><?php endforeach; ?></div></section>
  <?php elseif ($tab === 'reports'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Private student reports</p><h2>Review and match lost items</h2></div></div><div class="admin-record-list"><?php foreach ($reports as $report): ?><article class="review-card"><div class="review-top"><span class="status-pill status-<?= e($report['status']) ?>"><?= e(ucfirst($report['status'])) ?></span><small><?= e(date_label($report['created_at'])) ?></small></div><h3><?= e($report['title']) ?> <span>· <?= e(category_label($report['category'])) ?></span></h3><p><?= e($report['description']) ?></p><dl><div><dt>Reporter</dt><dd><?= e($report['reporter']) ?> · <?= e($report['student_number']) ?></dd></div><div><dt>Last seen</dt><dd><?= e($report['location']) ?> · <?= e(date_label($report['date_lost'])) ?></dd></div><?php if ($report['private_details']): ?><div><dt>Private proof</dt><dd><?= e($report['private_details']) ?></dd></div><?php endif; ?><?php if ($report['photo_file']): ?><div><dt>Photo</dt><dd><a href="/private-photo.php?kind=report&amp;id=<?= (int) $report['id'] ?>">View private photo</a></dd></div><?php endif; ?></dl><?php if ($report['status'] === 'open'): ?><form class="match-form" method="post"><?= csrf_field() ?><input type="hidden" name="return_tab" value="reports"><input type="hidden" name="action" value="match_report"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><label for="match-<?= (int) $report['id'] ?>">Possible found-item match</label><select id="match-<?= (int) $report['id'] ?>" name="item_id" required><option value="">Select an open listing</option><?php foreach ($openItems as $openItem): ?><option value="<?= (int) $openItem['id'] ?>"><?= e($openItem['ref_no'] . ' · ' . $openItem['title']) ?></option><?php endforeach; ?></select><button class="button button-small" type="submit">Match &amp; notify</button></form><?php elseif ($report['ref_no']): ?><p class="matched-item-note">Matched to <?= e($report['ref_no']) ?> · <?= e($report['title']) ?></p><?php endif; ?></article><?php endforeach; ?><?php if (!$reports): ?><div class="empty-panel"><p>No open or matched reports.</p></div><?php endif; ?></div></section>
  <?php elseif ($tab === 'claims'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Ownership verification</p><h2>Review claims in person</h2></div></div><div class="admin-record-list"><?php foreach ($claims as $claim): ?><article class="review-card"><div class="review-top"><span class="status-pill status-pending">Pending</span><small><?= e(date_label($claim['created_at'])) ?></small></div><h3><?= e($claim['ref_no']) ?> · <?= e($claim['title']) ?></h3><p class="private-proof"><b>Claimant:</b> <?= e($claim['claimant']) ?> · <?= e($claim['student_number']) ?></p><p class="private-proof"><b>Ownership proof:</b> <?= e($claim['proof_text']) ?></p><p class="claim-reminder">Approve only after checking the claimant and item face to face.</p><div class="claim-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="return_tab" value="claims"><input type="hidden" name="action" value="review_claim"><input type="hidden" name="claim_id" value="<?= (int) $claim['id'] ?>"><input type="hidden" name="decision" value="approved"><button class="button button-small" type="submit">Approve &amp; mark returned</button></form><form method="post"><?= csrf_field() ?><input type="hidden" name="return_tab" value="claims"><input type="hidden" name="action" value="review_claim"><input type="hidden" name="claim_id" value="<?= (int) $claim['id'] ?>"><input type="hidden" name="decision" value="rejected"><button class="table-action danger-action" type="submit">Decline claim</button></form></div></article><?php endforeach; ?><?php if (!$claims): ?><div class="empty-panel"><p>No claims are waiting for review.</p></div><?php endif; ?></div></section>
  <?php elseif ($tab === 'users'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Account access</p><h2>Manage users and roles</h2></div></div><p class="form-disclaimer">Registration creates student accounts only. Promote trusted staff accounts carefully; all changes are recorded.</p><div class="table-scroll"><table><caption>Student and staff accounts</caption><thead><tr><th>Name</th><th>Campus number</th><th>Email</th><th>Role / status</th><th>Save</th></tr></thead><tbody><?php foreach ($users as $account): ?><tr><td><?= e($account['name']) ?></td><td><?= e($account['student_number']) ?></td><td><?= e($account['email']) ?></td><td colspan="2"><form method="post" class="user-role-form"><?= csrf_field() ?><input type="hidden" name="return_tab" value="users"><input type="hidden" name="action" value="user_update"><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><select name="role" aria-label="Role for <?= e($account['name']) ?>"><option value="student" <?= $account['role'] === 'student' ? 'selected' : '' ?>>Student</option><option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>Admin</option></select><select name="is_active" aria-label="Account status for <?= e($account['name']) ?>"><option value="1" <?= (int) $account['is_active'] ? 'selected' : '' ?>>Active</option><option value="0" <?= !(int) $account['is_active'] ? 'selected' : '' ?>>Suspended</option></select><button class="table-action" type="submit">Save</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
  <?php elseif ($tab === 'messages'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Contact inbox</p><h2>Messages to the office</h2></div></div><div class="admin-record-list"><?php foreach ($messages as $message): ?><article class="review-card"><div class="review-top"><span class="status-pill <?= $message['read_at'] ? 'status-returned' : 'status-pending' ?>"><?= $message['read_at'] ? 'Read' : 'New' ?></span><small><?= e(date_label($message['created_at'])) ?></small></div><h3><?= e($message['subject']) ?></h3><p><b><?= e($message['name']) ?></b> · <a href="mailto:<?= e($message['email']) ?>"><?= e($message['email']) ?></a></p><p class="message-body"><?= nl2br(e($message['body'])) ?></p><?php if (!$message['read_at']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="return_tab" value="messages"><input type="hidden" name="action" value="mark_message_read"><input type="hidden" name="message_id" value="<?= (int) $message['id'] ?>"><button class="table-action" type="submit">Mark read</button></form><?php endif; ?></article><?php endforeach; ?><?php if (!$messages): ?><div class="empty-panel"><p>No contact messages yet.</p></div><?php endif; ?></div></section>
  <?php elseif ($tab === 'activity'): ?>
    <section class="admin-panel"><div class="panel-heading"><div><p class="eyebrow">Accountability</p><h2>Recent admin activity</h2></div></div><div class="table-scroll"><table><caption>Most recent actions</caption><thead><tr><th>Time</th><th>Staff member</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody><?php foreach ($activity as $entry): ?><tr><td><?= e(date_label($entry['created_at'])) ?></td><td><?= e($entry['actor'] ?: 'Removed account') ?></td><td><?= e(str_replace('_', ' ', $entry['action'])) ?></td><td><?= e($entry['entity_type']) ?> #<?= (int) $entry['entity_id'] ?></td><td><?= e($entry['detail']) ?></td></tr><?php endforeach; ?><?php if (!$activity): ?><tr><td colspan="5">No activity recorded yet.</td></tr><?php endif; ?></tbody></table></div></section>
  <?php endif; ?>
  <p class="admin-back"><a href="/index.php">← Return to public site</a></p>
</main>
<?php render_footer(); ?>
