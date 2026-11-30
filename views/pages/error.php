<?php /** @var int $status @var string $message */ ?>
<div>
  <div class="eyebrow">ERREUR <?= (int) $status ?></div>
  <h1><?= e($message) ?></h1>
</div>
<a class="btn" href="<?= url('/') ?>">Retour à l'accueil</a>
