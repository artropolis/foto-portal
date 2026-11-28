<?php $pageTitle = $title; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <?= logo(true) ?>
  <?php if ($title !== SITE_NAME): ?><h1><?= e($title) ?></h1><?php endif ?>
  <p><?= e($message) ?></p>
  <?php if (!empty($home)): ?>
  <div class="homelinks">
    <a class="btn primary" href="<?= e(HOMEPAGE) ?>"><?= e(homepage_label()) ?> ↗</a>
    <a class="btn" href="/admin"><?= is_admin() ? 'Zur Verwaltung' : 'Anmelden' ?></a>
  </div>
  <?php else: ?>
  <p><a class="muted" href="<?= e(HOMEPAGE) ?>"><?= e(homepage_label()) ?> ↗</a></p>
  <?php endif ?>
</main>
</body>
</html>
