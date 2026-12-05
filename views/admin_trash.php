<?php $pageTitle = 'Papierkorb'; require __DIR__ . '/_head.php'; $total = array_sum(array_column($galleries, 'bytes')); ?>
<body>
<header class="bar"><?= logo() ?><a class="brand grow" href="/admin">← Kunden</a></header>
<main class="wrap">
  <div class="row"><h1>Papierkorb</h1><?php if ($galleries): ?><span class="muted">belegt <?= e(human_size((int) $total)) ?></span><?php endif ?></div>
  <p class="muted">Gelöschte Galerien bleiben <?= TRASH_DAYS ?> Tage hier und werden danach automatisch endgültig entfernt. Solange sie hier liegen, belegen sie weiter Speicher.</p>
  <?php if (!$galleries): ?><p>Der Papierkorb ist leer.</p><?php endif ?>
  <ul class="gal-list trash">
  <?php foreach ($galleries as $g): $left = max(0, (int) ceil(($g['deleted_at'] + TRASH_DAYS * 86400 - time()) / 86400)); ?>
    <li>
      <span class="meta">
        <strong><?= e($g['title']) ?></strong>
        <span class="muted"><?= (int) $g['n'] ?> Dateien, <?= e(human_size((int) $g['bytes'])) ?>, gelöscht am <?= date('d.m.Y', (int) $g['deleted_at']) ?>, noch <?= $left ?> <?= $left === 1 ? 'Tag' : 'Tage' ?></span>
      </span>
      <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/restore"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><button class="btn">Wiederherstellen</button></form>
      <form method="post" action="/admin/gallery/<?= (int) $g['id'] ?>/purge" onsubmit="return confirm('Diese Galerie jetzt endgültig löschen? Das lässt sich nicht rückgängig machen.')"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><button class="btn warn">Endgültig löschen</button></form>
    </li>
  <?php endforeach ?>
  </ul>
</main>
</body>
</html>
