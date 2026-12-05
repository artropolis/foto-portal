<?php $pageTitle = $c['name']; require __DIR__ . '/_head.php'; ?>
<body class="client">
<header class="bar"><?= logo(false, $c) ?><a class="btn ghost" href="<?= e(HOMEPAGE) ?>" target="_blank" rel="noopener"><?= e(homepage_label()) ?> ↗</a></header>
<main class="wrap">
  <h1><?= e($c['name']) ?></h1>
  <?php $noticeText = notice_for(null, $c); $noticeVoting = false; require __DIR__ . '/_notice.php'; ?>
  <?php if (!$galleries): ?><p class="muted">Hier liegen noch keine Galerien.</p><?php endif ?>
  <?php $prefix = '/g/'; require __DIR__ . '/_gal_list.php'; ?>
</main>
<?php require __DIR__ . '/_foot.php'; ?>
</body>
</html>
