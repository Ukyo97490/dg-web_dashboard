<?php
/**
 * Carte d'un site (vue grille de la page Sites).
 * @var array $site @var array $d (SiteStatus::describe)
 */
use App\Core\View;

$href = url('/sites/' . (int) $site['id']);
?>
<article class="site-card" data-st="<?= e($d['state']) ?>" data-search="<?= e(mb_strtolower($site['name'] . ' ' . $site['url'] . ' ' . ($site['client_name'] ?? ''))) ?>">
  <a class="site-thumb" href="<?= $href ?>" tabindex="-1" aria-hidden="true"><?php View::partial('site-thumb', ['site' => $site]); ?></a>
  <div class="site-card-body">
    <div class="site-card-top">
      <div class="site-card-title">
        <h3><a href="<?= $href ?>"><?= e($site['name']) ?></a><?php if ($site['is_demo']): ?> <span class="tag">démo</span><?php endif; ?></h3>
        <div class="site-stack"><?= e($d['stack']) ?><?= !empty($site['client_name']) ? ' · ' . e($site['client_name']) : '' ?></div>
      </div>
      <span class="badge <?= e($d['state']) ?>"><span class="dot"></span><?= e($d['label']) ?></span>
    </div>
    <dl class="site-card-meta">
      <div><dt>Réponse</dt><dd class="mono"><?= e($d['response']) ?></dd></div>
      <div><dt>SSL</dt><dd class="mono<?= $d['ssl_warn'] ? ' is-warn' : '' ?>"><?= e($d['ssl']) ?></dd></div>
      <div><dt>PHP</dt><dd class="mono<?= $d['php_warn'] ? ' is-warn' : '' ?>"><?= e($d['php']) ?></dd></div>
      <div><dt>Sauvegarde</dt><dd<?= $d['backup_warn'] ? ' class="is-warn"' : '' ?>><?= e($d['backup']) ?></dd></div>
    </dl>
    <div class="site-card-foot">
      <a href="<?= e($site['url']) ?>" target="_blank" rel="noopener noreferrer" class="site-url mono"><?= e(preg_replace('#^https?://#', '', $site['url'])) ?></a>
      <a href="<?= $href ?>" class="manage">Gérer →</a>
    </div>
  </div>
</article>
