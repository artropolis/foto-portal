<?php
$pageTitle = $g['title'];
require __DIR__ . '/_head.php';
$mayDownload = is_admin() || $g['allow_download'];
[$raws, $primaries] = pairs($files);
$marked = $g['watermark'] && (!is_admin() || isset($_GET['wz']));
$items = [];
foreach ($files as $f) {
    if (isset($primaries[$f['id']])) {
        continue; // RAW hängt an seinem JPG
    }
    $item = [
        't' => $f['token'], 'n' => $f['name'], 'w' => (int) $f['w'], 'h' => (int) $f['h'],
        'k' => $f['kind'], 's' => human_size((int) $f['size']), 'b' => (int) $f['size'],
    ];
    if (isset($raws[$f['id']]) && $mayDownload) {
        $r = $raws[$f['id']];
        $item['r'] = ['t' => $r['token'], 'n' => $r['name'], 's' => human_size((int) $r['size']), 'b' => (int) $r['size']];
    }
    $items[] = $item;
}
?>
<body class="client<?= $mayDownload ? '' : ' nodl' ?>">
<header class="bar">
  <?php if ($client): ?><?= logo(false, $client) ?><a class="brand grow" href="/c/<?= e($client['slug']) ?>">← <?= e($client['name']) ?></a>
  <?php else: ?><?= logo(false, $client) ?><?php endif ?>
  <?php if ($g['watermark'] && is_admin()): ?><a class="btn ghost wz" href="/g/<?= e($g['slug']) ?><?= isset($_GET['wz']) ? '' : '?wz=1' ?>"><?= isset($_GET['wz']) ? 'Ohne Wasserzeichen ansehen' : 'Mit Wasserzeichen ansehen' ?></a><?php endif ?>
  <span class="muted"><span id="who"></span><?= count($items) ?> <?= count($items) === 1 ? 'Bild' : 'Bilder' ?></span>
</header>
<main class="wrap wide">
  <h1><?= e($g['title']) ?></h1>
  <?php $noticeText = notice_for($g, $client); $noticeVoting = $g['voting'] && ($people || ($client && $client['open_names'])); require __DIR__ . '/_notice.php'; ?>
  <?php if (!$files): ?><p class="muted">In dieser Galerie liegen noch keine Bilder.</p><?php endif ?>
  <?php $open = $g['voting'] && $client && $client['open_names']; if (($people || $open) && $files): ?>
  <div class="filters" id="filters">
    <button class="btn on" data-f="all">Alle</button>
    <button class="btn" data-f="mine">Meine Favoriten</button>
    <button class="btn" data-f="fav">Alle Favoriten</button>
    <button class="btn" data-f="block">Gesperrt</button>
    <button class="btn" data-f="cmt">Mit Kommentar</button>
  </div>
  <?php endif ?>
  <div id="grid" class="grid"></div>
</main>
<?php require __DIR__ . '/_foot.php'; ?>
<?php if ($mayDownload && $files): ?>
<form id="zipform" method="post" action="/g/<?= e($g['slug']) ?>/zip" hidden><input type="hidden" name="tokens" id="ziptokens"><input type="hidden" name="raw" id="zipraw"></form>
<div class="dlbar">
  <span class="dl-left">
    <span id="dl-info" class="muted">Bilder antippen zum Ansehen, Haken setzen für eine Auswahl</span>
    <label class="check" id="dl-rawbox" hidden><input type="checkbox" id="dl-raw"> RAW-Dateien mitladen</label>
  </span>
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
      <button class="btn" id="lb-cmt" hidden>Kommentare</button>
      <button class="btn" id="lb-pick" hidden>Auswählen</button>
      <button class="btn" id="lb-save" hidden>Auf dem Handy sichern</button>
      <a class="btn" id="lb-dl" hidden>Download</a>
      <a class="btn" id="lb-raw" hidden>RAW</a>
      <button class="btn ghost" id="lb-close" aria-label="Schließen">✕</button>
    </span>
  </div>
  <button class="lb-nav prev" id="lb-prev" aria-label="Vorheriges Bild">‹</button>
  <div class="lb-stage"><img id="lb-img" alt=""><video id="lb-video" controls playsinline preload="metadata" controlslist="nodownload" hidden></video><p id="lb-votes" class="lb-votes"></p><p id="lb-note" class="muted"></p></div>
  <button class="lb-nav next" id="lb-next" aria-label="Nächstes Bild">›</button>
  <div class="lb-panel" id="lb-panel" hidden>
    <div class="row"><strong>Kommentare</strong><button class="btn ghost" id="lb-panel-close" aria-label="Kommentare schließen">✕</button></div>
    <ul id="lb-cmts"></ul>
    <form id="lb-cmtform">
      <textarea id="lb-cmttext" rows="2" maxlength="1000" placeholder="Kommentar schreiben, z. B. Retusche-Wunsch"></textarea>
      <button class="btn primary">Senden</button>
    </form>
  </div>
</div>
<script>
window.FP = {
  items: <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  download: <?= $mayDownload ? 'true' : 'false' ?>,
  slug: <?= json_encode($g['slug']) ?>,
  client: <?= (int) $g['client_id'] ?>,
  csrf: <?= json_encode(csrf()) ?>,
  open: <?= $g['voting'] && !empty($client['open_names']) ? 'true' : 'false' ?>,
  people: <?= json_encode($people, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  votes: <?= json_encode((object) votes_of((int) $g['id']), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  comments: <?= json_encode((object) comments_of((int) $g['id']), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  large: <?= json_encode($marked ? 'w' : 'l') ?>,
  thumb: <?= json_encode($marked ? 'tw' : 't') ?>
};
</script>
<script src="/assets/gallery.js?v=8"></script>
</body>
</html>
