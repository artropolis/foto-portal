<?php
$pageTitle = $g['title'];
require __DIR__ . '/_head.php';
$mayDownload = is_admin() || $g['allow_download'];
$items = [];
foreach ($files as $f) {
    $items[] = [
        't' => $f['token'], 'n' => $f['name'], 'w' => (int) $f['w'], 'h' => (int) $f['h'],
        'k' => $f['kind'], 's' => human_size((int) $f['size']), 'note' => $f['note'],
    ];
}
?>
<body class="client">
<header class="bar">
  <span class="brand"><?= e(SITE_NAME) ?></span>
  <span class="muted"><?= count($files) ?> Dateien</span>
</header>
<main class="wrap wide">
  <h1><?= e($g['title']) ?></h1>
  <?php if (!$files): ?><p class="muted">In dieser Galerie liegen noch keine Bilder.</p><?php endif ?>
  <div id="grid" class="grid"></div>
</main>

<div id="lb" class="lb" hidden>
  <div class="lb-top">
    <span id="lb-name"></span>
    <span class="lb-actions">
      <button class="btn" id="lb-save" hidden>Auf dem Handy sichern</button>
      <a class="btn" id="lb-dl" hidden>Download</a>
      <button class="btn ghost" id="lb-close" aria-label="Schließen">✕</button>
    </span>
  </div>
  <button class="lb-nav prev" id="lb-prev" aria-label="Vorheriges Bild">‹</button>
  <div class="lb-stage"><img id="lb-img" alt=""><p id="lb-note" class="muted"></p></div>
  <button class="lb-nav next" id="lb-next" aria-label="Nächstes Bild">›</button>
</div>
<script>
window.FP = { items: <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP) ?>, download: <?= $mayDownload ? 'true' : 'false' ?> };
</script>
<script src="/assets/gallery.js?v=1"></script>
</body>
</html>
