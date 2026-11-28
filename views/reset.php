<?php $pageTitle = 'Passwort zurücksetzen'; require __DIR__ . '/_head.php'; ?>
<body class="center">
<main class="card">
  <?= logo(true) ?>
  <h1>Passwort zurücksetzen</h1>
  <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
  <?php if ($mode === 'request' && $sent): ?>
    <p>Falls eine E-Mail-Adresse hinterlegt ist, ist jetzt ein Link dorthin unterwegs. Er gilt eine Stunde.</p>
    <p><a class="muted" href="/admin/login">Zurück zur Anmeldung</a></p>
  <?php elseif ($mode === 'request'): ?>
    <p>Du bekommst einen Link an die E-Mail-Adresse, die in den Einstellungen hinterlegt ist.</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <button class="btn primary" type="submit">Link schicken</button>
    </form>
    <p><a class="muted" href="/admin/login">Zurück zur Anmeldung</a></p>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <label>Neues Passwort <input type="password" name="password" required autofocus autocomplete="new-password"></label>
      <label>Neues Passwort wiederholen <input type="password" name="password2" required autocomplete="new-password"></label>
      <button class="btn primary" type="submit">Speichern</button>
    </form>
  <?php endif ?>
</main>
</body>
</html>
