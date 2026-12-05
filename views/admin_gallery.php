<?php
$pageTitle = $g['title'];
require __DIR__ . '/_head.php';
$link = base_url() . '/g/' . $g['slug'];
$back = $g['client_id'] ? '/admin/client/' . (int) $g['client_id'] : '/admin';
$byToken = [];
foreach ($files as $f) { $byToken[$f['token']] = $f; }
?>
<body>
<?php
$gclient = $g['client_id'] ? Db::one('SELECT * FROM clients WHERE id = ?', [$g['client_id']]) : null;
$siblings = $gclient ? galleries_with_stats('g.client_id = ?', [$gclient['id']]) : galleries_with_stats('g.client_id IS NULL');
$bytes = array_sum(array_column($files, 'size'));
?>
<header class="bar">
  <?= logo() ?>
  <nav class="crumbs" aria-label="Pfad">
    <a href="/admin">Kunden</a><i>/</i>
    <?php if ($gclient): ?><a href="/admin/client/<?= (int) $gclient['id'] ?>"><?= e($gclient['name']) ?></a><i>/</i><?php endif ?>
    <b><?= e($g['title']) ?></b>
  </nav>
</header>
<div class="shell">
<aside class="side">
  <h1><?= e($g['title']) ?></h1>
  <span class="muted"><span id="count"><?= count($files) ?></span> Dateien, <?= e(human_size((int) $bytes)) ?></span>

  <div class="side-acts">
    <a class="btn" href="#settings" onclick="document.getElementById('settings').open=true">Einstellen</a>
    <a class="btn" href="/g/<?= e($g['slug']) ?>" target="_blank" rel="noopener">Vorschau</a>
    <button class="btn" id="copy" type="button"><i id="copytext" style="font-style:normal">Link kopieren</i></button>
  </div>
  <input type="text" id="link" readonly value="<?= e($link) ?>" aria-label="Link zur Galerie" style="font-size:.8rem;margin-top:8px">

  <div class="dl">
    <label class="btn primary">Dateien hochladen
JPG, RAW, TIFF, Video<input type="file" id="pick" multiple hidden></label>
    <?php if ($files): ?>
    <form method="post" action="/g/<?= e($g['slug']) ?>/zip"><input type="hidden" name="raw" value="1">
      <button class="btn">Alle <?= count($files) ?> Dateien herunterladen
<?= e(human_size((int) $bytes)) ?> als ZIP</button></form>
    <?php endif ?>
  </div>

  <details class="side-sec" open>
    <summary><?= $gclient ? e($gclient['name']) : 'Ohne Kunde' ?></summary>
    <ul class="nav">
      <li><a class="up" href="<?= e($back) ?>"><span>← <?= $gclient ? 'Zum Kunden' : 'Zur Übersicht' ?></span><span></span></a></li>
      <?php foreach ($siblings as $sg): ?>
      <li><a href="/admin/gallery/<?= (int) $sg['id'] ?>"<?= (int) $sg['id'] === (int) $g['id'] ? ' class="on" aria-current="page"' : '' ?>><span><?= e($sg['title']) ?></span><span><?= (int) $sg['n'] ?></span></a></li>
      <?php endforeach ?>
    </ul>
  </details>

  <?php $acts = Db::one('SELECT COUNT(DISTINCT COALESCE(person_name, device)) AS who, SUM(kind IN ("download", "save", "zip")) AS dl FROM activity WHERE gallery_id = ?', [$g['id']]); ?>
  <div class="side-sec">
    <h2>Aktivität</h2>
    <div class="facts">
      <div>Besucher:innen <b><?= (int) $acts['who'] ?></b></div>
      <div>Downloads <b><?= (int) $acts['dl'] ?></b></div>
    </div>
    <a class="linkbtn" href="/admin/log?g=<?= (int) $g['id'] ?>">Protokoll dieser Galerie</a>
  </div>
  <div class="side-sec">
    <h2>So ist die Galerie eingestellt</h2>
    <div class="facts">
      <div>Abstimmung <b><?= $g['voting'] ? 'an' : 'aus' ?></b></div>
      <div>Wasserzeichen <b><?= $g['watermark'] ? 'an' : 'aus' ?></b></div>
      <div>Download <b><?= $g['allow_download'] ? 'erlaubt' : 'gesperrt' ?></b></div>
      <div>Passwort <b><?= $g['password_hash'] ? 'ja' : 'nein' ?></b></div>
    </div>
  </div>
</aside>
<main class="main">
  <div id="drop" class="drop">
    <p><strong>Dateien hierher ziehen</strong> oder links „Dateien hochladen“ wählen</p>
    <p class="muted">JPG, CR2, CR3, DNG, TIFF, Video. Abgebrochene Uploads werden beim erneuten Auswählen fortgesetzt.</p>
  </div>
  <div id="queue" class="queue" hidden>
    <div class="row"><strong id="qtitle">Upload</strong><span class="muted" id="qstat"></span></div>
    <div class="progress"><i id="qbar"></i></div>
    <ul id="qlist"></ul>
  </div>

  <div class="row"><h2>Dateien</h2></div>
  <ul id="files" class="tiles"></ul>

  <?php if ($people): ?>
  <section class="panel" style="margin-top:26px">
  <div class="row"><h2>Favoriten, Sperren und Kommentare</h2><span class="muted" id="vcount"></span></div>
  <div class="filters h" id="vfilters">
    <button class="btn on" data-f="any">Alle markierten</button>
    <button class="btn" data-f="fav">Favoriten</button>
    <button class="btn" data-f="allfav">Favorit von allen</button>
    <button class="btn" data-f="block">Gesperrt</button>
    <button class="btn" data-f="mixed">Umstritten</button>
    <button class="btn" data-f="cmt">Mit Kommentar</button>
    <button class="btn ghost" id="vcopy" type="button">Dateinamen kopieren</button>
  </div>
  <div class="tablewrap">
  <table class="votes" id="vtable">
    <thead><tr><th></th><th>Datei</th><?php foreach ($people as $p): ?><th><?= e($p['name']) ?></th><?php endforeach ?><th>Kommentare</th></tr></thead>
    <tbody>
    <?php foreach ($files as $f):
        $v = [];
        foreach ($votes[$f['token']] ?? [] as [$pid, $mark]) { $v[$pid] = $mark; }
        $cm = $comments[$f['token']] ?? [];
        if (!$v && !$cm) { continue; }
        $fav = count(array_keys($v, 'fav')); $block = count(array_keys($v, 'block')); ?>
      <tr data-fav="<?= $fav ?>" data-block="<?= $block ?>" data-cmt="<?= count($cm) ?>" data-name="<?= e(pathinfo($f['name'], PATHINFO_FILENAME)) ?>">
        <td><?php if ($f['w']): ?><img src="/f/<?= e($f['token']) ?>/t" alt="" loading="lazy"><?php endif ?></td>
        <td><?= e($f['name']) ?></td>
        <?php foreach ($people as $p): $mk = $v[$p['id']] ?? null; ?>
        <td class="<?= e((string) $mk) ?>"><?= $mk === 'fav' ? '♥' : ($mk === 'block' ? '✕' : '–') ?></td>
        <?php endforeach ?>
        <td class="cmts"><?php $names = array_column($people, 'name', 'id'); foreach ($cm as [$cid, $pid, $body]): ?>
          <div><b><?= e($names[$pid] ?? '?') ?>:</b> <?= nl2br(e($body)) ?>
            <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/uncomment" onsubmit="return confirm('Kommentar löschen?')"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="comment" value="<?= (int) $cid ?>"><button title="Kommentar löschen" aria-label="Kommentar löschen">✕</button></form></div>
        <?php endforeach ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <p class="muted" id="vempty" hidden>Keine Bilder in dieser Ansicht.</p>
  <script>
  (function () {
    var total = <?= count($people) ?>, rows = [].slice.call(document.querySelectorAll('#vtable tbody tr')), cur = 'any';
    function show(f) {
      cur = f; var n = 0;
      rows.forEach(function (r) {
        var fav = +r.dataset.fav, bl = +r.dataset.block;
        var ok = f === 'any' || (f === 'cmt' && +r.dataset.cmt > 0) || (f === 'fav' && fav > 0) || (f === 'allfav' && fav === total) || (f === 'block' && bl > 0) || (f === 'mixed' && fav > 0 && bl > 0);
        r.hidden = !ok; if (ok) n++;
      });
      document.getElementById('vcount').textContent = n + ' Bilder';
      document.getElementById('vempty').hidden = n > 0;
      [].forEach.call(document.querySelectorAll('#vfilters [data-f]'), function (b) { b.classList.toggle('on', b.dataset.f === f); });
    }
    document.getElementById('vfilters').addEventListener('click', function (e) { if (e.target.dataset.f) show(e.target.dataset.f); });
    document.getElementById('vcopy').addEventListener('click', function () {
      var names = rows.filter(function (r) { return !r.hidden; }).map(function (r) { return r.dataset.name; }).join(' ');
      var done = function () { e.textContent = 'Kopiert'; setTimeout(function () { e.textContent = 'Dateinamen kopieren'; }, 1500); }, e = this;
      (navigator.clipboard ? navigator.clipboard.writeText(names) : Promise.reject()).then(done, function () {
        var t = document.createElement('textarea'); t.value = names; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done();
      });
    });
    show('any');
  })();
  </script>
  </section>
  <?php endif ?>

  <details class="settings panel" id="settings" style="margin-top:26px"<?= isset($_GET['saved']) ? ' open' : '' ?>>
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
      <fieldset class="radios"><legend>Kunde</legend>
        <label class="check"><input type="radio" name="client_id" value="0"<?= $g['client_id'] ? '' : ' checked' ?>> Ohne Kunde</label>
        <?php foreach ($clients as $cl): ?>
        <label class="check"><input type="radio" name="client_id" value="<?= (int) $cl['id'] ?>"<?= (int) $g['client_id'] === (int) $cl['id'] ? ' checked' : '' ?>> <?= e($cl['name']) ?></label>
        <?php endforeach ?>
        <p class="muted">Beim Wechsel des Kunden werden die bisherigen Favoriten und Sperren dieser Galerie gelöscht.</p>
      </fieldset>
      <label class="check"><input type="checkbox" name="watermark" value="1"<?= $g['watermark'] ? ' checked' : '' ?>> Wasserzeichen auf allen Vorschaubildern</label>
      <label class="check"><input type="checkbox" name="voting" value="1"<?= $g['voting'] ? ' checked' : '' ?>> Abstimmung: Namen abfragen, Favoriten, Sperren und Kommentare</label>
      <label>Nutzungshinweis nur für diese Galerie (leer = Text des Kunden bzw. der allgemeine)
        <textarea name="notice" rows="4" placeholder="<?= e(notice_for(null, $g['client_id'] ? Db::one('SELECT * FROM clients WHERE id = ?', [$g['client_id']]) : null)) ?>"><?= e((string) $g['notice']) ?></textarea></label>
      <label class="check"><input type="checkbox" name="allow_download" value="1"<?= $g['allow_download'] ? ' checked' : '' ?>> Download der Originale erlauben</label>
      <button class="btn primary">Speichern</button>
    </form>
    <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/delete" class="danger">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <p class="muted">Die Galerie verschwindet sofort aus allen Ansichten, der Link funktioniert nicht mehr. Im Papierkorb bleibt sie <?= TRASH_DAYS ?> Tage wiederherstellbar.</p>
      <button class="btn warn">In den Papierkorb</button>
    </form>
  </details>
</main>
</div>
<script>
window.FP = {
  gallery: <?= (int) $g['id'] ?>,
  csrf: <?= json_encode(csrf()) ?>,
  files: <?= json_encode(array_map('file_json', $files), JSON_HEX_TAG | JSON_HEX_AMP) ?>
};
</script>
<script src="/assets/upload.js?v=5"></script>
</body>
</html>
