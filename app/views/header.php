<?php
$signedInUser = current_user();
$navigation = [
    'Home' => ['/index.php', 'home'],
    'Found items' => ['/found-items.php', 'found'],
    'Report a loss' => ['/report-lost.php', 'report'],
    'Return an item' => ['/return-item.php', 'return'],
    'How it works' => ['/how-it-works.php', 'how'],
    'Contact' => ['/contact.php', 'contact'],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="ReturnPoint campus lost and found service.">
  <title><?= e($pageTitle) ?> | ReturnPoint</title>
  <link rel="stylesheet" href="/css/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="shell header-inner">
      <a class="brand" href="/index.php" aria-label="ReturnPoint home"><span class="brand-mark" aria-hidden="true">R</span><span>return<span class="brand-accent">point</span></span></a>
      <nav class="main-nav" aria-label="Main navigation">
        <?php foreach ($navigation as $label => [$href, $key]): ?>
          <a class="<?= $activePage === $key ? 'current' : '' ?>" <?= $activePage === $key ? 'aria-current="page"' : '' ?> href="<?= e($href) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php if ($staffLayout): ?>
        <span class="admin-label">STAFF AREA</span>
      <?php elseif ($signedInUser): ?>
        <a class="button button-small" href="<?= $signedInUser['role'] === 'admin' ? '/admin.php' : '/dashboard.php' ?>"><?= $signedInUser['role'] === 'admin' ? 'Admin' : 'My account' ?> <span aria-hidden="true">↗</span></a>
      <?php else: ?>
        <a class="button button-small" href="/login.php">Sign in <span aria-hidden="true">↗</span></a>
      <?php endif; ?>
    </div>
  </header>
  <?php if ($message = flash()): ?>
    <div class="shell"><div class="flash-message flash-<?= e(flash_type()) ?>" role="status"><?= e($message) ?></div></div>
  <?php endif; ?>
