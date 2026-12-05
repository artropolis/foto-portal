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
<?php
$open = $g['voting'] && $client && $client['open_names'];
$votingUi = ($people || $open) && $files;
$siblings = $client ? galleries_with_stats('g.client_id = ?', [$client['id']]) : [];
?>
<header class="bar">
  <?= logo(false, $client) ?>
  <nav class="crumbs" aria-label="Pfad">
    <?php if ($client): ?><a href="/c/<?= e($client['slug']) ?>"><?= e($client['name']) ?></a><i>/</i><?php endif ?>
    <b><?= e($g['title']) ?></b>
  </nav>
  <?php if ($g['watermark'] && is_admin()): ?><a class="btn ghost wz" href="/g/<?= e($g['slug']) ?><?= isset($_GET['wz']) ? '' : '?wz=1' ?>"><?= isset($_GET['wz']) ? 'Ohne Wasserzeichen ansehen' : 'Mit Wasserzeichen ansehen' ?></a><?php endif ?>
  <a class="btn ghost" href="<?= e(HOMEPAGE) ?>" target="_blank" rel="noopener"><?= e(homepage_label()) ?></a>
</header>
<div class="shell">
<aside class="side">
  <h1><?= e($g['title']) ?></h1>
  <span class="muted"><?= count($items) ?> <?= count($items) === 1 ? 'Bild' : 'Bilder' ?></span>

  <?php if ($mayDownload && $files): ?>
  <form id="zipform" method="post" action="/g/<?= e($g['slug']) ?>/zip" hidden><input type="hidden" name="tokens" id="ziptokens"><input type="hidden" name="raw" id="zipraw"></form>
  <div class="dl">
    <button class="btn primary" id="dl-all"></button>
    <button class="btn primary" id="dl-sel" hidden></button>
    <button class="btn ghost" id="dl-clear" hidden>Auswahl aufheben</button>
    <label class="check" id="dl-rawbox" hidden><input type="checkbox" id="dl-raw"> RAW-Dateien mitladen</label>
    <span id="dl-info" class="muted">Haken auf den Bildern setzen, um nur eine Auswahl zu laden</span>
  </div>
  <?php endif ?>

  <?php if ($votingUi): ?>
  <div class="side-sec">
    <h2>Filter</h2>
    <div class="filters" id="filters">
      <button class="btn on" data-f="all">Alle Bilder</button>
      <button class="btn" data-f="mine">Meine Favoriten</button>
      <button class="btn" data-f="fav">Favoriten von allen</button>
      <button class="btn" data-f="block">Gesperrt</button>
      <button class="btn" data-f="cmt">Mit Kommentar</button>
    </div>
  </div>
  <?php endif ?>
  <?php if ($files): ?>
  <div class="side-sec">
    <h2>Du bist</h2>
    <span class="who" id="who"></span>
  </div>
  <?php endif ?>

  <?php if (count($items) > 1): $wzq = isset($_GET['wz']) ? '&wz=1' : ''; ?>
  <div class="side-sec">
    <h2>Sortierung</h2>
    <div class="seg">
      <a class="btn<?= $sort === 'time' ? ' on' : '' ?>" href="/g/<?= e($g['slug']) ?><?= $wzq ? '?wz=1' : '' ?>"<?= $sort === 'time' ? ' aria-current="true"' : '' ?>>Aufnahmezeit</a>
      <a class="btn<?= $sort === 'name' ? ' on' : '' ?>" href="/g/<?= e($g['slug']) ?>?sort=name<?= $wzq ?>"<?= $sort === 'name' ? ' aria-current="true"' : '' ?>>Dateiname</a>
    </div>
  </div>
  <?php endif ?>

  <?php if (count($siblings) > 1): ?>
  <details class="side-sec" id="sidenav" open>
    <summary><?= e($client['name']) ?></summary>
    <ul class="nav">
      <?php foreach ($siblings as $sg): ?>
      <li><a href="/g/<?= e($sg['slug']) ?>"<?= (int) $sg['id'] === (int) $g['id'] ? ' class="on" aria-current="page"' : '' ?>><span><?= e($sg['title']) ?></span><span><?= (int) $sg['n'] ?></span></a></li>
      <?php endforeach ?>
    </ul>
  </details>
  <?php endif ?>
</aside>
<main class="main">
  <?php $noticeText = notice_for($g, $client); $noticeVoting = $g['voting'] && ($people || $open); require __DIR__ . '/_notice.php'; ?>
  <?php if (!$files): ?><p class="muted">In dieser Galerie liegen noch keine Bilder.</p><?php endif ?>
  <div id="grid" class="grid"></div>
  <?php require __DIR__ . '/_foot.php'; ?>
</main>
</div>

<div id="whois" class="whois" hidden>
  <div class="card" role="dialog" aria-modal="true" aria-labelledby="whois-title">
    <h1 id="whois-title">Wer bist du?</h1>
    <div id="whois-list" class="whois-list"></div>
    <button class="btn ghost" id="whois-other" hidden>Jemand anderes</button>
    <form id="whois-open" class="inline" hidden>
      <input type="text" id="whois-name" placeholder="Dein Vor- und Nachname" maxlength="40" autocomplete="name">
      <button class="btn primary">Weiter</button>
    </form>
    <p class="muted whois-note" id="whois-note"></p>
    <p class="muted whois-privacy">Dein Name wird zusammen mit deinen Aufrufen, Downloads und Markierungen gespeichert, damit <?= e(SITE_NAME) ?> nachvollziehen kann, wer welche Fotos nutzt.</p>
    <button class="linkbtn" id="whois-cancel" hidden>Abbrechen</button>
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
  admin: <?= is_admin() ? 'true' : 'false' ?>,
  slug: <?= json_encode($g['slug']) ?>,
  client: <?= (int) $g['client_id'] ?>,
  csrf: <?= json_encode(csrf()) ?>,
  open: <?= $g['voting'] && !empty($client['open_names']) ? 'true' : 'false' ?>,
  serverMe: <?= $mePerson && $people ? (int) $mePerson['id'] : 0 ?>,
  guest: <?= json_encode($guest) ?>,
  people: <?= json_encode($people, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  votes: <?= json_encode((object) votes_of((int) $g['id']), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  comments: <?= json_encode((object) comments_of((int) $g['id']), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  large: <?= json_encode($marked ? 'w' : 'l') ?>,
  thumb: <?= json_encode($marked ? 'tw' : 't') ?>
};
</script>
<script src="/assets/gallery.js?v=16"></script>
</body>
</html>
