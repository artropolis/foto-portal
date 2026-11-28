<?php $pageTitle = 'Galerien'; require __DIR__ . '/_head.php'; ?>
<body>
<header class="bar">
  <span class="brand"><?= e(SITE_NAME) ?></span>
  <form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><button class="btn ghost">Abmelden</button></form>
</header>
<main class="wrap">
  <div class="row">
    <h1>Galerien</h1>
    <?php if ($free !== null): ?><span class="muted"><?= e(human_size($free)) ?> frei</span><?php endif ?>
  </div>
  <form method="post" action="/admin/gallery/create" class="inline">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="text" name="title" placeholder="Titel der neuen Galerie" required maxlength="120">
    <button class="btn primary">Galerie anlegen</button>
  </form>
  <?php if (!$galleries): ?><p class="muted">Noch keine Galerie angelegt.</p><?php endif ?>
  <ul class="gal-list">
  <?php foreach ($galleries as $g): ?>
    <li>
      <a href="/admin/gallery/<?= (int) $g['id'] ?>">
        <span class="cover"><?php if ($g['cover']): ?><img src="/f/<?= e($g['cover']) ?>/t" alt="" loading="lazy"><?php endif ?></span>
        <span class="meta">
          <strong><?= e($g['title']) ?></strong>
          <span class="muted"><?= (int) $g['n'] ?> Dateien · <?= e(human_size((int) $g['bytes'])) ?> · <?= date('d.m.Y', (int) $g['created_at']) ?><?= $g['password_hash'] ? ' · Passwort' : '' ?></span>
        </span>
      </a>
    </li>
  <?php endforeach ?>
  </ul>
</main>
</body>
</html>
