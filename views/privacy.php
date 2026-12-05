<?php $pageTitle = 'Datenschutz'; require __DIR__ . '/_head.php'; ?>
<body>
<header class="bar"><?= logo() ?><a class="brand grow" href="javascript:history.length > 1 ? history.back() : location.assign('/')">← Zurück</a></header>
<main class="wrap narrow prose">
  <h1>Datenschutz</h1>
  <?= render_rich_text($text) ?>
</main>
<?php require __DIR__ . '/_foot.php'; ?>
</body>
</html>
