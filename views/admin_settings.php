<?php $pageTitle = 'Einstellungen'; require __DIR__ . '/_head.php'; ?>
<body>
<header class="bar"><?= logo() ?><a class="brand grow" href="/admin">← Kunden</a></header>
<main class="wrap narrow">
  <h1>Einstellungen</h1>
  <?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif ?>
  <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>

  <h2>E-Mail</h2>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Deine E-Mail-Adresse, für „Passwort vergessen“ und Benachrichtigungen
      <input type="text" name="email" value="<?= e($email) ?>" inputmode="email" autocomplete="email" placeholder="name@beispiel.at"></label>
    <label class="check"><input type="checkbox" name="notify_comments" value="1"<?= $notify ? ' checked' : '' ?>> Bei neuen Kommentaren benachrichtigen (gesammelt, höchstens alle zehn Minuten)</label>
    <label class="check"><input type="checkbox" name="testmail" value="1"> Beim Speichern eine Test-E-Mail schicken</label>
    <button class="btn primary">Speichern</button>
  </form>

  <h2 class="gap">Nutzungshinweis und Kontakt</h2>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Allgemeiner Hinweis, gilt für alle Galerien ohne eigenen Text
      <textarea name="notice_default" rows="3"><?= e($noticeDefault) ?></textarea></label>
    <label>Kontakt, steht unter jedem Hinweis
      <textarea name="contact" rows="8"><?= e($contact) ?></textarea></label>
    <button class="btn primary">Speichern</button>
  </form>

  <h2 class="gap">Datenschutzseite</h2>
  <p class="muted">Erscheint unter <a href="/datenschutz" target="_blank" rel="noopener">/datenschutz</a> und ist in der Fußzeile jeder Galerie verlinkt. <?= $privacyOwn ? 'Du verwendest einen eigenen Text.' : 'Gerade steht dort die Vorlage, die beschreibt, was das Portal speichert. Bitte prüfen lassen.' ?> Zeilen mit „## “ am Anfang werden Überschriften, eine Leerzeile beginnt einen neuen Absatz.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <textarea name="privacy_text" rows="18"><?= e($privacy) ?></textarea>
    <?php if ($privacyOwn): ?><label class="check"><input type="checkbox" name="privacy_reset" value="1"> Eigenen Text verwerfen und wieder die Vorlage verwenden</label><?php endif ?>
    <button class="btn primary">Speichern</button>
  </form>

  <h2 class="gap">Passwort ändern</h2>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Aktuelles Passwort <input type="password" name="current" required autocomplete="current-password"></label>
    <label>Neues Passwort <input type="password" name="new" required autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen <input type="password" name="new2" required autocomplete="new-password"></label>
    <button class="btn">Passwort ändern</button>
  </form>
</main>
</body>
</html>
