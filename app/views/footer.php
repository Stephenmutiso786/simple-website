  <footer class="site-footer">
    <div class="shell footer-top">
      <a class="brand brand-light" href="/index.php"><span class="brand-mark" aria-hidden="true">R</span><span>return<span class="brand-accent">point</span></span></a>
      <p>Helping campus belongings find their way back.</p>
      <nav aria-label="Footer navigation">
        <a href="/found-items.php">Found items</a><a href="/report-lost.php">Report a loss</a><a href="/return-item.php">Return an item</a><a href="/how-it-works.php">How it works</a><a href="/contact.php">Contact</a>
        <?php if ($user = current_user()): ?>
          <a href="<?= $user['role'] === 'admin' ? '/admin.php' : '/dashboard.php' ?>"><?= $user['role'] === 'admin' ? 'Admin dashboard' : 'My dashboard' ?></a>
          <form class="inline-form" method="post" action="/logout.php"><?= csrf_field() ?><button type="submit" class="footer-link">Sign out</button></form>
        <?php else: ?>
          <a href="/register.php">Create account</a>
        <?php endif; ?>
      </nav>
    </div>
    <div class="shell footer-bottom"><span>© <?= date('Y') ?> ReturnPoint · Campus lost &amp; found</span><a href="#main">Back to top ↑</a></div>
  </footer>
</body>
</html>
