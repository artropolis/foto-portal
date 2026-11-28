<?php $pageTitle = $setup ? 'Einrichtung' : 'Anmelden'; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <img class="logo big" src="/assets/logo.png" width="96" height="96" alt="<?= e(SITE_NAME) ?>">
  <h1><?= $setup ? 'Passwort festlegen' : 'Anmelden' ?></h1>
  <?php if ($setup): ?><p>Einmalige Einrichtung: Lege das Passwort für die Verwaltung fest.</p><?php endif ?>
  <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Passwort
      <input type="password" name="password" required autofocus autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>">
    </label>
    <?php if ($setup): ?>
    <label>Passwort wiederholen
      <input type="password" name="password2" required autocomplete="new-password">
    </label>
    <?php endif ?>
    <button class="btn primary" type="submit"><?= $setup ? 'Speichern' : 'Anmelden' ?></button>
  </form>
</main>
</body>
</html>
