<?php
$pageTitle = $g['title'];
require __DIR__ . '/_head.php';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$link = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . '/g/' . $g['slug'];
?>
<body>
<header class="bar">
  <a class="brand" href="/admin">← Galerien</a>
  <a class="btn ghost" href="/g/<?= e($g['slug']) ?>" target="_blank" rel="noopener">Kundenansicht</a>
</header>
<main class="wrap">
  <h1><?= e($g['title']) ?></h1>
  <div class="linkbox">
    <input type="text" id="link" readonly value="<?= e($link) ?>">
    <button class="btn" id="copy" type="button">Link kopieren</button>
  </div>

  <div id="drop" class="drop">
    <p><strong>Dateien hierher ziehen</strong> oder</p>
    <label class="btn primary">Dateien auswählen<input type="file" id="pick" multiple hidden></label>
    <p class="muted">JPG, CR2, CR3, DNG, TIFF, Video. Abgebrochene Uploads werden beim erneuten Auswählen fortgesetzt.</p>
  </div>
  <div id="queue" class="queue" hidden>
    <div class="row"><strong id="qtitle">Upload</strong><span class="muted" id="qstat"></span></div>
    <div class="progress"><i id="qbar"></i></div>
    <ul id="qlist"></ul>
  </div>

  <div class="row"><h2><span id="count"><?= count($files) ?></span> Dateien</h2></div>
  <ul id="files" class="tiles"></ul>

  <details class="settings"<?= isset($_GET['saved']) ? ' open' : '' ?>>
    <summary>Einstellungen</summary>
    <?php if (isset($_GET['saved'])): ?><p class="ok">Gespeichert.</p><?php endif ?>
    <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/save">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <label>Titel <input type="text" name="title" value="<?= e($g['title']) ?>" maxlength="120" required></label>
      <label><?= $g['password_hash'] ? 'Neues Passwort (leer lassen = unverändert)' : 'Passwort (leer = nur Link)' ?>
        <input type="text" name="password" autocomplete="off"></label>
      <?php if ($g['password_hash']): ?>
      <label class="check"><input type="checkbox" name="remove_password" value="1"> Passwortschutz entfernen</label>
      <?php endif ?>
      <label class="check"><input type="checkbox" name="allow_download" value="1"<?= $g['allow_download'] ? ' checked' : '' ?>> Download der Originale erlauben</label>
      <button class="btn primary">Speichern</button>
    </form>
    <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/delete" class="danger">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <label>Galerie mit allen Dateien endgültig löschen. Zur Bestätigung den Titel eingeben:
        <input type="text" name="confirm" autocomplete="off" required></label>
      <button class="btn warn">Galerie löschen</button>
    </form>
  </details>
</main>
<script>
window.FP = {
  gallery: <?= (int) $g['id'] ?>,
  csrf: <?= json_encode(csrf()) ?>,
  files: <?= json_encode(array_map('file_json', $files), JSON_HEX_TAG | JSON_HEX_AMP) ?>
};
</script>
<script src="/assets/upload.js?v=1"></script>
</body>
</html>
