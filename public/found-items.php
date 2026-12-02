<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$query = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');
$location = trim((string) ($_GET['location'] ?? ''));
$after = (string) ($_GET['after'] ?? '');
$before = (string) ($_GET['before'] ?? '');
$page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
$perPage = 9;
$where = ["status = 'open'"];
$params = [];
if ($query !== '') {
    $where[] = '(ref_no LIKE ? OR title LIKE ? OR public_description LIKE ? OR location LIKE ?)';
    $needle = '%' . $query . '%';
    array_push($params, $needle, $needle, $needle, $needle);
}
if (isset(categories()[$category])) {
    $where[] = 'category = ?';
    $params[] = $category;
} else {
    $category = '';
}
if ($location !== '') {
    $where[] = 'location LIKE ?';
    $params[] = '%' . $location . '%';
}
if (valid_date($after)) {
    $where[] = 'found_date >= ?';
    $params[] = $after;
} else {
    $after = '';
}
if (valid_date($before)) {
    $where[] = 'found_date <= ?';
    $params[] = $before;
} else {
    $before = '';
}
$whereSql = implode(' AND ', $where);
$count = db()->prepare("SELECT COUNT(*) FROM found_items WHERE {$whereSql}");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$statement = db()->prepare("SELECT id, ref_no, title, category, public_description, location, found_date FROM found_items WHERE {$whereSql} ORDER BY found_date DESC, id DESC LIMIT {$perPage} OFFSET {$offset}");
$statement->execute($params);
$items = $statement->fetchAll();
render_header('Found Items', 'found');
?>
<main id="main">
  <section class="page-hero shell"><div><p class="eyebrow"><span class="eyebrow-mark">●</span> The campus register</p><h1>Found on campus.<br><em>Ready to go home.</em></h1><p class="page-lead">Search items handed in to the Lost &amp; Found Office. Listings keep unique details private so staff can verify the real owner.</p></div><div class="page-badge badge-register" aria-hidden="true"><span>RP</span><small>ONE SHARED<br>REGISTER</small></div></section>
  <section class="section shell" id="register">
    <div class="section-heading"><div><p class="eyebrow">Current listings</p><h2>Browse found items</h2></div><p class="section-intro"><?= number_format($total) ?> open <?= $total === 1 ? 'item' : 'items' ?><?= $query !== '' ? ' matching “' . e($query) . '”' : '' ?>. If yours is not listed, <a class="inline-link" href="/report-lost.php">report it to staff</a>.</p></div>
    <form class="register-search" action="/found-items.php" method="get">
      <div class="field search-field"><label for="q">Keyword or reference</label><input id="q" type="search" name="q" value="<?= e($query) ?>" maxlength="100" placeholder="e.g. RP-000024, calculator"></div>
      <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option><?php foreach (categories() as $key => $label): ?><option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="location">Location</label><input id="location" name="location" value="<?= e($location) ?>" maxlength="100" placeholder="Any campus area"></div>
      <div class="field"><label for="after">Found after</label><input id="after" type="date" name="after" value="<?= e($after) ?>"></div>
      <button class="button" type="submit">Search <span aria-hidden="true">⌕</span></button>
      <?php if ($query !== '' || $category !== '' || $location !== '' || $after !== '' || $before !== ''): ?><a class="clear-filters" href="/found-items.php">Clear filters</a><?php endif; ?>
      <div class="field date-before"><label for="before">Found before</label><input id="before" type="date" name="before" value="<?= e($before) ?>"></div>
    </form>
    <div class="item-grid live-item-grid">
      <?php if (!$items): ?><div class="empty-results"><span aria-hidden="true">⌕</span><h3>No matching items yet</h3><p>Try a broader search or report the item so staff can look for it.</p><a class="button" href="/report-lost.php">Report a lost item <span aria-hidden="true">→</span></a></div><?php endif; ?>
      <?php foreach ($items as $item): ?>
        <article class="found-card"><div class="found-card-top"><span class="found-art" aria-hidden="true">✦</span><span class="status-pill">Open</span></div><p class="item-category"><?= e(category_label($item['category'])) ?></p><h3><?= e($item['title']) ?></h3><p class="found-location"><?= e($item['location']) ?> · <?= e(date_label($item['found_date'])) ?></p><p class="public-description"><?= e($item['public_description']) ?></p><div class="found-card-bottom"><span><?= e($item['ref_no']) ?></span><a href="/claim.php?item=<?= (int) $item['id'] ?>">Ask to claim <span aria-hidden="true">→</span></a></div></article>
      <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?><nav class="pagination" aria-label="Register pages"><?php if ($page > 1): ?><a href="<?= e('/found-items.php?' . http_build_query(array_merge($_GET, ['page' => $page - 1]))) ?>">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pages ?></span><?php if ($page < $pages): ?><a href="<?= e('/found-items.php?' . http_build_query(array_merge($_GET, ['page' => $page + 1]))) ?>">Next →</a><?php endif; ?></nav><?php endif; ?>
    <p class="demo-note"><span aria-hidden="true">ⓘ</span> A listing is only a possible match. Staff verify ownership in person before returning any item.</p>
    <div class="register-help"><div><span class="help-mark" aria-hidden="true">?</span><p><b>Couldn’t find yours?</b><br>File a lost-item report and include where you last saw it.</p></div><a class="inline-link" href="/report-lost.php">Report a loss <span aria-hidden="true">→</span></a></div>
  </section>
</main>
<?php render_footer(); ?>
