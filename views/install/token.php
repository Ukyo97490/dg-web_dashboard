<?php /** @var bool $missing */ ?>
<div>
  <div class="eyebrow">INSTALLATION</div>
  <h1>Jeton d'installation</h1>
</div>
<?php if ($missing): ?>
  <p>Pour des raisons de sécurité, l'installation nécessite un jeton.</p>
  <p>Créez via FTP le fichier <span class="mono">config/install.token</span> (hors du dossier public)
     contenant une suite aléatoire d'au moins 24 caractères, puis rechargez cette page.</p>
  <a class="btn btn-block" href="<?= url('install.php') ?>">Recharger</a>
<?php else: ?>
  <p>Saisissez le jeton contenu dans le fichier <span class="mono">config/install.token</span>.</p>
  <form class="form" method="post" action="<?= url('install.php') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="field">
      <label for="token">Jeton</label>
      <input class="input mono" id="token" name="token" required autofocus>
    </div>
    <button type="submit" class="btn-primary btn-block">Commencer l'installation</button>
  </form>
<?php endif; ?>
