<?php /** @var string $noticeText @var bool $noticeVoting */ $contact = trim((string) Db::setting('contact')); ?>
<?php if ($noticeText !== '' || $contact !== ''): ?>
<div class="notice">
  <strong class="tape">Nutzung der Fotos</strong>
  <?php if ($noticeText !== ''): ?><p><?= rich($noticeText) ?></p><?php endif ?>
  <?php if (!empty($noticeVoting)): ?><p><b>Gesperrte Fotos</b> sind durchgestrichen: Jemand möchte nicht, dass sie veröffentlicht werden. Bitte nehmt darauf Rücksicht.</p>
  <p id="vote-hint" class="vote-hint"></p><?php endif ?>
  <?php if ($contact !== ''): ?>
  <details><summary>Kontakt</summary><p class="muted contact"><?= rich($contact) ?></p></details>
  <?php endif ?>
</div>
<?php endif ?>
