<?php /** @var bool $expired */ ?>
<div>
  <div class="eyebrow">ACCÈS SÉCURISÉ</div>
  <h1>Connexion</h1>
</div>
<?php if ($expired): ?>
  <div class="flash warn"><span class="dot"></span><span>Votre session a expiré après une période d'inactivité.</span></div>
<?php endif; ?>
<form class="form" method="post" action="<?= url('/login') ?>" autocomplete="on">
  <?= csrf_field() ?>
  <div class="field">
    <label for="email">Adresse e-mail</label>
    <input class="input" type="email" id="email" name="email" required autocomplete="username" value="<?= e(old('email')) ?>" autofocus>
  </div>
  <div class="field">
    <label for="password">Mot de passe</label>
    <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
  </div>
  <button type="submit" class="btn-primary btn-block">Continuer</button>
</form>
<?php unset($_SESSION['_old']); ?>
