<?php $pageTitle = 'Kunden'; require __DIR__ . '/_head.php'; ?>
<body>
<header class="bar">
  <?= logo(false) ?>
  <a class="btn ghost" href="/admin/log" style="margin-left:auto">Protokoll</a>
  <a class="btn ghost" href="/admin/trash">Papierkorb<?= $trash ? ' (' . (int) $trash . ')' : '' ?></a>
  <a class="btn ghost" href="/admin/settings" style="margin-right:8px">Einstellungen</a>
  <form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><button class="btn ghost">Abmelden</button></form>
</header>
<main class="wrap">
  <div class="row">
    <h1>Kunden</h1>
    <?php if ($free !== null): ?><span class="muted"><?= e(human_size($free)) ?> frei</span><?php endif ?>
  </div>
  <form method="post" action="/admin/client/create" class="inline">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="text" name="name" placeholder="Name des neuen Kunden, z. B. SDP" required maxlength="120">
    <button class="btn primary">Kunde anlegen</button>
  </form>
  <?php if (!$clients): ?><p class="muted">Noch kein Kunde angelegt.</p><?php endif ?>
  <ul class="gal-list">
  <?php foreach ($clients as $c): ?>
    <li><a href="/admin/client/<?= (int) $c['id'] ?>">
      <span class="meta">
        <strong><?= e($c['name']) ?></strong>
        <span class="muted"><?= (int) $c['n'] ?> Galerien<?= $c['people'] ? ', ' . e($c['people']) : ', noch keine Personen' ?></span>
      </span>
    </a></li>
  <?php endforeach ?>
  </ul>

  <div class="row"><h2>Galerien ohne Kunde</h2></div>
  <form method="post" action="/admin/gallery/create" class="inline">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="text" name="title" placeholder="Titel der neuen Galerie" required maxlength="120">
    <button class="btn">Galerie anlegen</button>
  </form>
  <?php $prefix = '/admin/gallery/'; require __DIR__ . '/_gal_list.php'; ?>
</main>
</body>
</html>
