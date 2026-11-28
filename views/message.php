<?php $pageTitle = $title; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <img class="logo big" src="/assets/logo.png" width="96" height="96" alt="<?= e(SITE_NAME) ?>">
  <?php if ($title !== SITE_NAME): ?><h1><?= e($title) ?></h1><?php endif ?>
  <p><?= e($message) ?></p>
</main>
</body>
</html>
