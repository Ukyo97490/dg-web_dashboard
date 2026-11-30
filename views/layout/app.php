<?php
/**
 * Layout principal (utilisateur connecté) : menu latéral + contenu.
 * @var string $content  HTML de la page
 * @var string $title
 * @var string $nav      entrée de menu active
 */
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;

$nav ??= '';
['alertCount' => $alertCount, 'lastCheck' => $lastCheck] = \App\Services\LayoutData::get();
$menu = [
    'overview' => ["Vue d'ensemble", '/'],
    'sites'    => ['Sites', '/sites'],
    'backups'  => ['Sauvegardes', '/backups'],
    'alerts'   => ['Alertes', '/alerts'],
    'reports'  => ['Rapports clients', '/reports'],
    'settings' => ['Réglages', '/settings'],
];
$user = Auth::user();
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<title><?= e($title ?? 'DG-Web Manager') ?> · DG Manager</title>
<link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script src="<?= asset('js/app.js') ?>" defer></script>
</head>
<body>
<div class="app">

  <nav class="side" aria-label="Navigation principale">
    <a class="brand" href="<?= url('/') ?>"><span class="brand-logo">DG</span><span class="brand-name">Manager</span></a>
    <div class="nav">
      <?php foreach ($menu as $key => [$label, $href]): ?>
        <a href="<?= url($href) ?>"<?= $nav === $key ? ' class="active" aria-current="page"' : '' ?>>
          <?php View::partial('icon', ['name' => $key]); ?><?= e($label) ?>
          <?php if ($key === 'alerts'): ?><span class="count" data-alert-count aria-label="<?= (int) $alertCount ?> alertes ouvertes"<?= $alertCount > 0 ? '' : ' hidden' ?>><?= (int) $alertCount ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="side-foot">
      <div class="lastcheck">
        <div class="lbl"><span class="dot <?= e($lastCheck['state']) ?>" data-lastcheck-dot></span>Dernier contrôle</div>
        <div class="when" data-lastcheck><?= e($lastCheck['label']) ?></div>
        <div class="next">Cron toutes les 5 min</div>
      </div>
      <?php if ($user): ?>
      <form class="user-box" method="post" action="<?= url('/logout') ?>">
        <?= csrf_field() ?>
        <span class="who" title="<?= e($user['email']) ?>"><?= e($user['name'] ?: $user['email']) ?></span>
        <button type="submit" class="link-btn">Déconnexion</button>
      </form>
      <?php endif; ?>
    </div>
  </nav>

  <main class="main" id="contenu">
    <?php View::partial('flashes'); ?>
    <?= $content ?>
  </main>
</div>
</body>
</html>
