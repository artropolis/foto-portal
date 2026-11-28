<?php $pageTitle = $g['title']; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <img class="logo big" src="/assets/logo.png" width="96" height="96" alt="<?= e(SITE_NAME) ?>">
  <h1><?= e($g['title']) ?></h1>
  <p>Diese Galerie ist mit einem Passwort geschützt.</p>
  <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
  <form method="post" action="/g/<?= e($g['slug']) ?>/unlock">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Passwort
      <input type="password" name="password" required autofocus>
    </label>
    <button class="btn primary" type="submit">Galerie öffnen</button>
  </form>
</main>
</body>
</html>
