<?php
/**
 * Layout des écrans hors connexion (login, 2FA, installateur, erreurs) : une carte centrée.
 * @var string $content
 */
use App\Core\View;
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ?? 'DG-Web Manager') ?> · DG Manager</title>
<link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="auth">
  <div class="auth-card<?= !empty($wide) ? ' wide' : '' ?>">
    <div class="brand"><span class="brand-logo">DG</span><span class="brand-name">Manager</span></div>
    <?php View::partial('flashes'); ?>
    <?= $content ?>
  </div>
</div>
</body>
</html>
