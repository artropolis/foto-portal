<?php /** @var string $noticeText @var bool $noticeVoting */ $contact = trim((string) Db::setting('contact')); ?>
<?php if ($noticeText !== '' || $contact !== ''): ?>
<div class="notice">
  <strong>Nutzung der Fotos</strong>
  <?php if ($noticeText !== ''): ?><p><?= rich($noticeText) ?></p><?php endif ?>
  <?php if (!empty($noticeVoting)): ?><p><b class="blockmark">⊘ Gesperrt:</b> auf keinen Fall veröffentlichen</p><?php endif ?>
  <?php if ($contact !== ''): ?>
  <details><summary>Kontakt</summary><p class="muted contact"><?= rich($contact) ?></p></details>
  <?php endif ?>
</div>
<?php endif ?>
