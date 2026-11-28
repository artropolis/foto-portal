<?php $pageTitle = $c['name']; require __DIR__ . '/_head.php'; ?>
<body class="client">
<header class="bar"><span class="brand"><?= e(SITE_NAME) ?></span></header>
<main class="wrap">
  <h1><?= e($c['name']) ?></h1>
  <?php if (!$galleries): ?><p class="muted">Hier liegen noch keine Galerien.</p><?php endif ?>
  <?php $prefix = '/g/'; require __DIR__ . '/_gal_list.php'; ?>
</main>
</body>
</html>
