<?php
$pageTitle = $g['title'];
require __DIR__ . '/_head.php';
$mayDownload = is_admin() || $g['allow_download'];
$items = [];
foreach ($files as $f) {
    $items[] = [
        't' => $f['token'], 'n' => $f['name'], 'w' => (int) $f['w'], 'h' => (int) $f['h'],
        'k' => $f['kind'], 's' => human_size((int) $f['size']), 'b' => (int) $f['size'], 'note' => $f['note'],
    ];
}
?>
<body class="client">
<header class="bar">
  <?php if ($client): ?><img class="logo" src="/assets/logo.png" width="36" height="36" alt="<?= e(SITE_NAME) ?>"><a class="brand grow" href="/c/<?= e($client['slug']) ?>">← <?= e($client['name']) ?></a>
  <?php else: ?><img class="logo" src="/assets/logo.png" width="36" height="36" alt="<?= e(SITE_NAME) ?>"><?php endif ?>
  <span class="muted"><span id="who"></span><?= count($files) ?> Dateien</span>
</header>
<main class="wrap wide">
  <h1><?= e($g['title']) ?></h1>
  <?php if (!$files): ?><p class="muted">In dieser Galerie liegen noch keine Bilder.</p><?php endif ?>
  <?php $open = $client && $client['open_names']; if (($people || $open) && $files): ?>
  <div class="filters" id="filters">
    <button class="btn on" data-f="all">Alle</button>
    <button class="btn" data-f="mine">Meine Favoriten</button>
    <button class="btn" data-f="fav">Alle Favoriten</button>
    <button class="btn" data-f="block">Gesperrt</button>
  </div>
  <?php endif ?>
  <div id="grid" class="grid"></div>
</main>
<?php if ($mayDownload && $files): ?>
<form id="zipform" method="post" action="/g/<?= e($g['slug']) ?>/zip" hidden><input type="hidden" name="tokens" id="ziptokens"></form>
<div class="dlbar">
  <span id="dl-info" class="muted">Bilder antippen zum Ansehen, Haken setzen für eine Auswahl</span>
  <span class="dl-actions">
    <button class="btn ghost" id="dl-clear" hidden>Auswahl aufheben</button>
    <button class="btn" id="dl-sel" hidden></button>
    <button class="btn primary" id="dl-all"></button>
  </span>
</div>
<?php endif ?>

<div id="whois" class="whois" hidden>
  <div class="card">
    <h1>Wer bist du?</h1>
    <p class="muted">Damit deine Favoriten und Sperren unter deinem Namen gespeichert werden.</p>
    <div id="whois-list" class="whois-list"></div>
    <form id="whois-open" class="inline" hidden>
      <input type="text" id="whois-name" placeholder="Dein Name" maxlength="40" autocomplete="name">
      <button class="btn primary">Weiter</button>
    </form>
    <button class="btn ghost" id="whois-skip">Jemand anderes (nur ansehen)</button>
  </div>
</div>

<div id="lb" class="lb" hidden>
  <div class="lb-top">
    <span id="lb-name"></span>
    <span class="lb-actions">
      <button class="btn vote fav" id="lb-fav" hidden>♥ Favorit</button>
      <button class="btn vote block" id="lb-block" hidden>⊘ Sperren</button>
      <button class="btn" id="lb-pick" hidden>Auswählen</button>
      <button class="btn" id="lb-save" hidden>Auf dem Handy sichern</button>
      <a class="btn" id="lb-dl" hidden>Download</a>
      <button class="btn ghost" id="lb-close" aria-label="Schließen">✕</button>
    </span>
  </div>
  <button class="lb-nav prev" id="lb-prev" aria-label="Vorheriges Bild">‹</button>
  <div class="lb-stage"><img id="lb-img" alt=""><p id="lb-votes" class="lb-votes"></p><p id="lb-note" class="muted"></p></div>
  <button class="lb-nav next" id="lb-next" aria-label="Nächstes Bild">›</button>
</div>
<script>
window.FP = {
  items: <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  download: <?= $mayDownload ? 'true' : 'false' ?>,
  slug: <?= json_encode($g['slug']) ?>,
  client: <?= (int) $g['client_id'] ?>,
  csrf: <?= json_encode(csrf()) ?>,
  open: <?= !empty($client['open_names']) ? 'true' : 'false' ?>,
  people: <?= json_encode($people, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  votes: <?= json_encode((object) votes_of((int) $g['id']), JSON_HEX_TAG | JSON_HEX_AMP) ?>
};
</script>
<script src="/assets/gallery.js?v=5"></script>
</body>
</html>
