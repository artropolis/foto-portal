<?php $pageTitle = $c['name']; require __DIR__ . '/_head.php'; $link = base_url() . '/c/' . $c['slug']; ?>
<body>
<header class="bar">
  <?= logo() ?><a class="brand grow" href="/admin">← Kunden</a>
  <a class="btn ghost" href="/admin/log?c=<?= (int) $c['id'] ?>">Protokoll</a>
  <a class="btn ghost" href="/c/<?= e($c['slug']) ?>" target="_blank" rel="noopener">Kundenansicht</a>
</header>
<main class="wrap">
  <h1><?= e($c['name']) ?></h1>
  <p class="muted">Ein Link für alle Galerien dieses Kunden:</p>
  <div class="linkbox">
    <input type="text" id="link" readonly value="<?= e($link) ?>">
    <button class="btn" type="button" onclick="var i=document.getElementById('link');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).catch(function(){document.execCommand('copy')});this.textContent='Kopiert'">Link kopieren</button>
  </div>

  <div class="row"><h2>Personen</h2><span class="muted">gelten für alle Galerien dieses Kunden</span></div>
  <div class="chips">
    <?php foreach ($people as $p): ?>
    <form method="post" action="/admin/client/<?= (int) $c['id'] ?>/people/delete" onsubmit="return confirm('<?= e(addslashes($p['name'])) ?> entfernen? Alle Markierungen dieser Person werden gelöscht.')">
      <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="person" value="<?= (int) $p['id'] ?>">
      <span class="chip<?= !empty($p['extra']) ? ' extra' : '' ?>" title="<?= !empty($p['extra']) ? 'selbst unter „Jemand anderes“ eingetragen' : '' ?>"><?= e($p['name']) ?><?= !empty($p['extra']) ? ' <small>selbst eingetragen</small>' : '' ?><button title="Entfernen" aria-label="<?= e($p['name']) ?> entfernen">✕</button></span>
    </form>
    <?php endforeach ?>
    <?php if (!$people): ?><span class="muted"><?= $c['open_names'] ? 'Noch niemand eingetragen. Namen erscheinen hier, sobald jemand abstimmt.' : 'Noch niemand angelegt. Ohne Personen gibt es keine Favoriten und Sperren.' ?></span><?php endif ?>
  </div>
  <form method="post" action="/admin/client/<?= (int) $c['id'] ?>/people/add" class="inline">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="text" name="names" placeholder="Namen, mit Komma getrennt: Dag, Vincent" required>
    <button class="btn">Hinzufügen</button>
  </form>

  <form method="post" action="/admin/client/<?= (int) $c['id'] ?>/save" class="openform">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="name" value="<?= e($c['name']) ?>">
    <label class="check"><input type="checkbox" name="open_names" value="1"<?= $c['open_names'] ? ' checked' : '' ?> onchange="this.form.submit()">
      Offene Namensabfrage: Besucher:innen tragen ihren Namen selbst ein</label>
  </form>

  <div class="row"><h2>Nutzungshinweis</h2><span class="muted">steht in jeder Galerie dieses Kunden</span></div>
  <form method="post" action="/admin/client/<?= (int) $c['id'] ?>/save">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <textarea name="notice" rows="4" placeholder="<?= e((string) Db::setting('notice_default')) ?>"><?= e((string) $c['notice']) ?></textarea>
    <p class="muted">Leer lassen, um den allgemeinen Text aus den Einstellungen zu verwenden.</p>
    <button class="btn">Hinweis speichern</button>
  </form>

  <div class="row"><h2>Galerien</h2></div>
  <form method="post" action="/admin/gallery/create" class="inline">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="client_id" value="<?= (int) $c['id'] ?>">
    <input type="text" name="title" placeholder="Titel der neuen Galerie" required maxlength="120">
    <button class="btn primary">Galerie anlegen</button>
  </form>
  <?php $prefix = '/admin/gallery/'; require __DIR__ . '/_gal_list.php'; ?>

  <?php if (!$galleries): ?>
  <form method="post" action="/admin/client/<?= (int) $c['id'] ?>/delete" class="danger" onsubmit="return confirm('Kunde endgültig löschen?')">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <button class="btn warn">Kunde löschen</button>
  </form>
  <?php endif ?>
</main>
</body>
</html>
