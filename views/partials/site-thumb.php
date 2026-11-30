<?php
/**
 * Miniature d'un site, ou vignette avec ses initiales si aucune capture n'existe encore.
 * @var array $site
 */
$hasThumb = \App\Services\Thumbnailer::exists($site);
$words = preg_split('/[\s\-_.]+/u', trim((string) $site['name']), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
$initials = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1)));
?>
<?php if ($hasThumb): ?>
  <img src="<?= url('/sites/' . (int) $site['id'] . '/thumb') ?>?v=<?= strtotime((string) $site['thumb_at']) ?>"
       alt="Aperçu de la page d'accueil de <?= e($site['name']) ?>" width="640" height="400" loading="lazy" decoding="async">
<?php else: ?>
  <span class="thumb-placeholder" aria-hidden="true"
        <?php if (\App\Services\Thumbnailer::canAutoCapture($site)): ?>data-thumb-auto="<?= url('/sites/' . (int) $site['id'] . '/thumb/auto') ?>" data-thumb-alt="Aperçu de la page d'accueil de <?= e($site['name']) ?>"<?php endif; ?>><?= e($initials) ?></span>
<?php endif; ?>
