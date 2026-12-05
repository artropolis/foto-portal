<?php
$pageTitle = 'Protokoll';
require __DIR__ . '/_head.php';
$q = function (array $over) use ($gid, $cid, $who, $kind, $fid) {
    $p = array_filter(array_merge(['g' => $gid ?: null, 'c' => $cid ?: null, 'p' => $who ?: null, 'k' => $kind ?: null, 'f' => $fid ?: null], $over), fn($v) => $v !== null && $v !== '');
    return $p ? '?' . http_build_query($p) : '';
};
$scope = $fileRow ? $fileRow['name'] : ($galleryRow ? $galleryRow['title'] : ($clientRow ? $clientRow['name'] : 'Alle Kunden'));
$fileLink = fn($id) => '/admin/log' . $q(['f' => $id, 'p' => null, 'k' => null, 's' => null]);
$thumb = function ($token, $id, $name, $size = 'sm') use ($fileLink) {
    return '<a class="lthumb ' . $size . '" href="' . e($fileLink($id)) . '" title="' . e($name) . ': wer hat dieses Foto genutzt?"><img src="/f/' . e($token) . '/t" alt="" loading="lazy"></a>';
};
?>
<body>
<header class="bar">
  <?= logo() ?>
  <nav class="crumbs" aria-label="Pfad"><a href="/admin">Kunden</a><i>/</i><b>Protokoll</b></nav>
  <a class="btn ghost" href="/admin/log.csv<?= e($q(['s' => null])) ?>">Als Tabelle herunterladen</a>
</header>
<main class="wrap wide-log">
  <h1>Protokoll: <?= e($scope) ?></h1>
  <?php if ($fileRow): ?>
  <div class="lfile">
    <?php if ($fileRow['w']): ?><a href="/f/<?= e($fileRow['token']) ?>/l" target="_blank" rel="noopener"><img src="/f/<?= e($fileRow['token']) ?>/t" alt=""></a><?php endif ?>
    <div><b><?= e($fileRow['name']) ?></b><br><span class="muted">aus „<?= e($fileRow['gallery']) ?>“</span><br>
      <a class="linkbtn" href="/admin/log<?= e($q(['f' => null, 's' => null])) ?>">Alle Dateien zeigen</a></div>
  </div>
  <?php endif ?>
  <p class="muted">Wer wann was angesehen, markiert, kommentiert oder heruntergeladen hat. Deine eigenen Aufrufe als angemeldeter Fotograf stehen nicht drin. Einträge werden nach <?= LOG_DAYS ?> Tagen gelöscht.</p>

  <div class="filters h">
    <a class="btn<?= !$gid && !$cid ? ' on' : '' ?>" href="/admin/log<?= e($q(['g' => null, 'c' => null, 'p' => null])) ?>">Alle Kunden</a>
    <?php foreach ($clients as $cl): ?>
    <a class="btn<?= $cid === (int) $cl['id'] && !$gid ? ' on' : '' ?>" href="/admin/log<?= e($q(['c' => $cl['id'], 'g' => null, 'p' => null])) ?>"><?= e($cl['name']) ?></a>
    <?php endforeach ?>
    <?php if ($galleryRow): ?><span class="btn on"><?= e($galleryRow['title']) ?></span><?php endif ?>
  </div>
  <div class="filters h">
    <a class="btn<?= $kind === '' ? ' on' : '' ?>" href="/admin/log<?= e($q(['k' => null, 's' => null])) ?>">Alles</a>
    <a class="btn<?= $kind === 'dl' ? ' on' : '' ?>" href="/admin/log<?= e($q(['k' => 'dl', 's' => null])) ?>">Downloads</a>
    <a class="btn<?= $kind === 'vote' ? ' on' : '' ?>" href="/admin/log<?= e($q(['k' => 'vote', 's' => null])) ?>">Markierungen und Kommentare</a>
    <a class="btn<?= $kind === 'view' ? ' on' : '' ?>" href="/admin/log<?= e($q(['k' => 'view', 's' => null])) ?>">Aufrufe und Namen</a>
    <?php if ($who !== ''): ?><a class="btn on" href="/admin/log<?= e($q(['p' => null, 's' => null])) ?>"><?= e($who) ?> ✕</a><?php endif ?>
  </div>

  <?php if ($summary): ?>
  <h2 class="gap-s">Wer war da</h2>
  <div class="tablewrap">
  <table class="votes log-sum">
    <thead><tr><th>Name</th><th>Aufrufe</th><th>Einzel-Downloads</th><th>ZIPs</th><th>Favoriten</th><th>Sperren</th><th>Kommentare</th><th>Geräte</th><th>Zuletzt</th></tr></thead>
    <tbody>
    <?php foreach ($summary as $s): ?>
      <tr>
        <td><a href="/admin/log<?= e($q(['p' => $s['name'] === 'ohne Namen' ? null : $s['name'], 's' => null])) ?>"><?= e($s['name']) ?></a><?= !$s['voter'] && $s['name'] !== 'ohne Namen' ? ' <span class="muted">(ohne Abstimmung)</span>' : '' ?></td>
        <td><?= (int) $s['views'] ?></td><td><?= (int) $s['files'] ?></td><td><?= (int) $s['zips'] ?></td>
        <td><?= max(0, (int) $s['favs']) ?></td><td><?= max(0, (int) $s['blocks']) ?></td><td><?= (int) $s['comments'] ?></td>
        <td><?= (int) $s['devices'] ?></td><td><?= date('d.m.Y H:i', (int) $s['last']) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <?php endif ?>

  <h2 class="gap-s">Verlauf</h2>
  <?php if (!$rows): ?><p class="muted">Noch keine Einträge.</p><?php endif ?>
  <div class="tablewrap">
  <table class="votes log">
    <tbody>
    <?php $lastDay = ''; foreach (array_slice($rows, 0, 200) as $r): $day = date('d.m.Y', (int) $r['at']); ?>
      <?php if ($day !== $lastDay): $lastDay = $day; ?><tr class="day"><th colspan="5"><?= e($day) ?></th></tr><?php endif ?>
      <tr class="k-<?= e($r['kind']) ?>">
        <td class="t"><?= date('H:i', (int) $r['at']) ?></td>
        <td><?= $r['person_name'] !== null ? '<a href="/admin/log' . e($q(['p' => $r['person_name'], 's' => null])) . '">' . e($r['person_name']) . '</a>' : '<span class="muted">ohne Namen</span>' ?></td>
        <td class="act"><div class="actw">
          <?php if ($r['file_id'] && $r['file_token'] && $r['file_w']): ?><?= $thumb($r['file_token'], $r['file_id'], $r['file_name']) ?><?php endif ?>
          <div>
            <b><?= e(LOG_KINDS[$r['kind']] ?? $r['kind']) ?></b>
            <?php if ($r['file_name']): ?><?= $r['file_id'] ? '<a href="' . e($fileLink($r['file_id'])) . '">' . e($r['file_name']) . '</a>' : e($r['file_name']) ?><?php endif ?>
            <?= $r['detail'] !== '' && $r['detail'] !== null ? '<div class="muted d">' . e($r['detail']) . '</div>' : '' ?>
            <?php $ids = array_filter(explode(',', (string) $r['files'])); if ($ids): $shown = 0; ?>
            <details class="zipfiles"><summary><?= count($ids) ?> Dateien anzeigen</summary>
              <div class="zipgrid">
              <?php foreach ($ids as $id): $t = $thumbs[(int) $id] ?? null; if (!$t) { continue; } ?>
                <a href="<?= e($fileLink($t['id'])) ?>" title="<?= e($t['name']) ?>"><?php if ($t['w']): ?><img src="/f/<?= e($t['token']) ?>/t" alt="" loading="lazy"><?php endif ?><span><?= e($t['name']) ?></span></a>
              <?php endforeach ?>
              </div>
            </details>
            <?php endif ?>
          </div>
        </div></td>
        <td><?php if ($r['gallery_id']): ?><a href="/admin/log<?= e($q(['g' => $r['gallery_id'], 'c' => null, 's' => null])) ?>"><?= e((string) $r['gallery']) ?></a><?php else: ?><?= e((string) $r['client']) ?><?php endif ?></td>
        <td class="muted"><?= e((string) $r['device_label']) ?> <span title="Gerätekennung">#<?= e(substr((string) $r['device'], 0, 4)) ?></span></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <div class="row">
    <?php if ($page > 1): ?><a class="btn" href="/admin/log<?= e($q(['s' => $page - 1])) ?>">Neuere</a><?php else: ?><span></span><?php endif ?>
    <?php if (count($rows) > 200): ?><a class="btn" href="/admin/log<?= e($q(['s' => $page + 1])) ?>">Ältere</a><?php endif ?>
  </div>
</main>
</body>
</html>
