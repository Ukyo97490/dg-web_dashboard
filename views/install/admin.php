<?php /** @var array $form @var int $existing */ use App\Core\View; ?>
<?= View::capture('install/steps', get_defined_vars()) ?>
<div>
  <div class="eyebrow">INSTALLATION · ÉTAPE 3 / 5</div>
  <h1>Compte administrateur</h1>
</div>
<?php if ($existing > 0): ?>
  <div class="flash warn"><span class="dot"></span><span>Un compte d'une installation précédente non terminée existe : il sera remplacé.</span></div>
<?php endif; ?>
<form class="form" method="post" action="<?= url('install.php?step=admin') ?>" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field"><label for="name">Nom</label><input class="input" id="name" name="name" autocomplete="name" value="<?= e($form['name']) ?>"></div>
  <div class="field"><label for="email">Adresse e-mail</label><input class="input" type="email" id="email" name="email" required autocomplete="username" value="<?= e($form['email']) ?>"></div>
  <div class="field">
    <label for="password">Mot de passe</label>
    <input class="input" type="password" id="password" name="password" required minlength="12" autocomplete="new-password">
    <span class="hint">12 caractères minimum. Une phrase de passe est idéale.</span>
  </div>
  <div class="field"><label for="password_confirm">Confirmation</label><input class="input" type="password" id="password_confirm" name="password_confirm" required minlength="12" autocomplete="new-password"></div>
  <button type="submit" class="btn-primary btn-block">Créer le compte</button>
</form>
