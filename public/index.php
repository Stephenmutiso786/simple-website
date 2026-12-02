<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$openCount = (int) db()->query("SELECT COUNT(*) FROM found_items WHERE status = 'open'")->fetchColumn();
$returnedCount = (int) db()->query("SELECT COUNT(*) FROM found_items WHERE status = 'returned' AND returned_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY")->fetchColumn();
$recent = db()->query("SELECT id, ref_no, title, category, location, found_date FROM found_items WHERE status = 'open' ORDER BY found_date DESC, id DESC LIMIT 3")->fetchAll();
$user = current_user();
render_header('Campus Lost & Found', 'home', false, 'landing');
?>
<main id="main" class="landing-main">
  <section class="hero shell">
    <div class="hero-copy">
      <p class="eyebrow"><span class="eyebrow-mark">●</span> Campus lost &amp; found, connected</p>
      <h1>Found something?<br><em>Return it with ease.</em></h1>
      <p class="hero-lead">One campus register brings finders, owners, and staff together. Search an item, report a loss, or start a verified handoff.</p>
      <form class="hero-search" action="/found-items.php" method="get"><label class="visually-hidden" for="hero-q">Search found items</label><span aria-hidden="true">⌕</span><input id="hero-q" type="search" name="q" maxlength="100" placeholder="Try “calculator” or “library”"><button type="submit">Search</button></form>
      <div class="hero-actions"><a class="button button-light" href="/return-item.php">Return an item <span aria-hidden="true">→</span></a><a class="quiet-link" href="/how-it-works.php">See the process <span aria-hidden="true">↗</span></a></div>
      <div class="hero-trust"><span class="trust-icon" aria-hidden="true">✦</span><span>Verified handoffs earn campus recognition.</span></div>
    </div>
    <div class="hero-visual" role="img" aria-label="Illustration of a campus backpack, student card, and keys">
      <div class="visual-sun"></div><div class="visual-blob"></div>
      <div class="campus-card"><span class="card-hole"></span><span class="card-photo"></span><span class="card-lines"></span><span class="card-label">CAMPUS ID</span></div>
      <div class="backpack"><span class="bag-handle"></span><span class="bag-pocket"></span><span class="bag-seam"></span></div>
      <div class="key-ring"><span class="ring"></span><span class="key key-one"></span><span class="key key-two"></span><span class="key-tag">RETURNED</span></div>
      <div class="float-note note-one"><span>ITEMS WAITING</span><b><?= number_format($openCount) ?> listed</b></div>
      <div class="float-note note-two"><span>RETURNED THIS MONTH</span><b><?= number_format($returnedCount) ?> found their owner</b></div>
      <span class="visual-spark spark-one">✳</span><span class="visual-spark spark-two">✦</span>
      <p class="visual-caption">Good finds.<br>Good people.</p>
    </div>
  </section>

  <div class="home-lower shell">
    <section class="notice-strip"><div class="notice-inner"><span class="notice-symbol" aria-hidden="true">↗</span><p>Found an item on campus? <strong>Keep it safe and hand it to the Lost &amp; Found Office.</strong> Staff will log it before it appears in the register.</p><a href="/return-item.php">Start a handoff <span aria-hidden="true">→</span></a></div></section>

    <section class="section home-section">
      <div class="section-heading"><div><p class="eyebrow">A simple route back</p><h2>Find it. Report it.<br><em>Return it with care.</em></h2></div><p class="section-intro">No more going office to office. ReturnPoint gives everyone one clear process, from finding an item to confirming it is back with its owner.</p></div>
      <div class="steps-grid">
        <article class="step-card"><span class="step-icon icon-search" aria-hidden="true">⌕</span><span class="step-no">01 / FIND</span><h3>Search one register</h3><p>Filter current listings by item, category, location, or date. Private identifying details stay hidden.</p><a class="inline-link" href="/found-items.php">Browse found items <span aria-hidden="true">→</span></a></article>
        <article class="step-card"><span class="step-icon icon-report" aria-hidden="true">＋</span><span class="step-no">02 / REPORT</span><h3>Tell staff what’s missing</h3><p>Share where you last saw it and details staff can use to match it safely.</p><a class="inline-link" href="/report-lost.php">Report a loss <span aria-hidden="true">→</span></a></article>
        <article class="step-card"><span class="step-icon icon-claim" aria-hidden="true">↗</span><span class="step-no">03 / VERIFY</span><h3>Claim it in person</h3><p>Staff check proof of ownership, record the handover, and close the item’s register entry.</p><a class="inline-link" href="/how-it-works.php">See how it works <span aria-hidden="true">→</span></a></article>
      </div>
    </section>

    <section class="finder-section"><div class="finder-copy"><p class="eyebrow">For finders</p><h2>Your next good deed<br><em>might earn a badge.</em></h2><p>Hand in an item at the office. Once staff verify receipt, your account earns a digital award and points. More verified handoffs unlock higher badges.</p><a class="button" href="/return-item.php">Return a found item <span aria-hidden="true">→</span></a><small>Awards are digital recognition, not cash. Campus policy may adjust eligibility.</small></div><div class="award-preview"><div class="award-medal"><span>RP</span><i>✦</i></div><div><span class="award-kicker">FIRST VERIFIED HANDOFF</span><h3>Good Neighbor</h3><p>10 recognition points</p></div><a href="/how-it-works.php#recognition" aria-label="Read recognition details">↗</a></div></section>

    <section class="recent-section"><div class="recent-inner"><div class="recent-copy"><p class="eyebrow">One shared register</p><h2>Recently handed in</h2><p>Check current listings before filing a lost-item report.</p><a class="button button-outline" href="/found-items.php">Open the register <span aria-hidden="true">→</span></a></div>
      <div class="recent-list">
        <?php if (!$recent): ?><p class="empty-state">There are no open listings at the moment. If you lost something, submit a report and staff can match it later.</p><?php endif; ?>
        <?php foreach ($recent as $item): ?>
          <a class="recent-item" href="/found-items.php?q=<?= rawurlencode($item['ref_no']) ?>"><span class="item-glyph" aria-hidden="true">✦</span><span class="recent-detail"><b><?= e($item['title']) ?></b><small><?= e($item['location']) ?> · <?= e(date_label($item['found_date'])) ?></small></span><span class="item-ref"><?= e($item['ref_no']) ?> <b>↗</b></span></a>
        <?php endforeach; ?>
      </div>
    </div></section>

    <section class="cta-band"><div><p class="eyebrow">Can’t find your item?</p><h2>Give staff a few clues.<br><em>They’ll know what to look for.</em></h2></div><a class="button button-light" href="/report-lost.php">Report a lost item <span aria-hidden="true">→</span></a></section>
  </div>
</main>
<?php render_footer(); ?>
