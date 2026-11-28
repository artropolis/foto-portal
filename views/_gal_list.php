<?php /** @var array $galleries @var string $prefix */ ?>
<ul class="gal-list">
<?php foreach ($galleries as $gl): ?>
  <li>
    <a href="<?= e($prefix === '/g/' ? '/g/' . $gl['slug'] : $prefix . (int) $gl['id']) ?>">
      <span class="cover"><?php if ($gl['cover'] && ($prefix !== '/g/' || !$gl['password_hash'])): ?><img src="/f/<?= e($gl['cover']) ?>/t" alt="" loading="lazy"><?php endif ?></span>
      <span class="meta">
        <strong><?= e($gl['title']) ?></strong>
        <span class="muted"><?= (int) $gl['n'] ?> Dateien<?php if ($prefix !== '/g/'): ?> · <?= e(human_size((int) $gl['bytes'])) ?><?php endif ?> · <?= date('d.m.Y', (int) $gl['created_at']) ?><?= $gl['password_hash'] ? ' · Passwort' : '' ?></span>
      </span>
    </a>
  </li>
<?php endforeach ?>
</ul>
