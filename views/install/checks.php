<?php /** @var array $checks @var bool $canContinue */ use App\Core\View; ?>
<?= View::capture('install/steps', get_defined_vars()) ?>
<div>
  <div class="eyebrow">INSTALLATION · ÉTAPE 1 / 5</div>
  <h1>Vérification du serveur</h1>
</div>
<ul class="checks">
  <?php foreach ($checks as $c): $cls = $c['ok'] ? 'ok' : ($c['required'] ? 'down' : 'warn'); ?>
    <li>
      <span class="dot <?= $cls ?>"></span>
      <span><?= e($c['label']) ?></span>
      <span class="val <?= $c['ok'] ? '' : ($c['required'] ? 'is-down' : 'is-warn') ?>"><?= e($c['value']) ?><?= !$c['ok'] ? ($c['required'] ? ' · bloquant' : ' · conseillé') : '' ?></span>
    </li>
  <?php endforeach; ?>
</ul>
<?php if ($canContinue): ?>
  <a class="btn-primary btn-block" href="<?= url('install.php?step=database') ?>">Continuer</a>
<?php else: ?>
  <p class="is-down">Corrigez les points bloquants (en rouge), puis rechargez la page.</p>
  <a class="btn btn-block" href="<?= url('install.php') ?>">Revérifier</a>
<?php endif; ?>
