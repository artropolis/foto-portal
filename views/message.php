<?php $pageTitle = $title; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <?= logo(true) ?>
  <?php if ($title !== SITE_NAME): ?><h1><?= e($title) ?></h1><?php endif ?>
  <p><?= e($message) ?></p>
  <?php if (!empty($home)): ?>
  <div class="homelinks">
    <a class="btn primary" href="<?= e(HOMEPAGE) ?>"><?= e(homepage_label()) ?></a>
    <a class="btn" href="/admin"><?= is_admin() ? 'Zur Verwaltung' : 'Anmelden' ?></a>
  </div>
  <p class="foot-inline"><a class="muted" href="/datenschutz">Datenschutz</a></p>
  <?php elseif (!empty($back)): ?>
  <p><button class="btn" type="button" onclick="history.length > 1 ? history.back() : location.assign('/')">Zurück</button></p>
  <?php else: ?>
  <p><a class="muted" href="<?= e(HOMEPAGE) ?>"><?= e(homepage_label()) ?></a></p>
  <?php endif ?>
</main>
</body>
</html>
