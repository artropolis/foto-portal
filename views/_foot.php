<?php $adminTarget = $adminTarget ?? '/admin'; ?>
<footer class="foot">
  <a href="<?= e(HOMEPAGE) ?>" target="_blank" rel="noopener"><?= e(SITE_NAME) ?>, <?= e(homepage_label()) ?></a>
  <a href="/datenschutz">Datenschutz</a>
  <a href="<?= e($adminTarget) ?>"><?= is_admin() ? 'Verwaltung' : 'Anmelden' ?></a>
</footer>
