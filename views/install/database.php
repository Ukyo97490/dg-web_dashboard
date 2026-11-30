<?php /** @var array $form */ use App\Core\View; ?>
<?= View::capture('install/steps', get_defined_vars()) ?>
<div>
  <div class="eyebrow">INSTALLATION · ÉTAPE 2 / 5</div>
  <h1>Base de données</h1>
</div>
<p>Créez d'abord la base et son utilisateur dans cPanel &gt; Bases de données MySQL, avec tous les privilèges.</p>
<form class="form" method="post" action="<?= url('install.php?step=database') ?>" autocomplete="off">
  <?= csrf_field() ?>
  <div class="row2">
    <div class="field"><label for="host">Hôte</label><input class="input" id="host" name="host" required value="<?= e($form['host']) ?>"></div>
    <div class="field"><label for="port">Port</label><input class="input" id="port" name="port" inputmode="numeric" required value="<?= e($form['port']) ?>"></div>
  </div>
  <div class="field"><label for="name">Nom de la base</label><input class="input" id="name" name="name" required value="<?= e($form['name']) ?>"></div>
  <div class="field"><label for="user">Utilisateur</label><input class="input" id="user" name="user" required value="<?= e($form['user']) ?>"></div>
  <div class="field"><label for="password">Mot de passe</label><input class="input" type="password" id="password" name="password" autocomplete="new-password"></div>
  <div class="field">
    <label for="app_url">URL du dashboard</label>
    <input class="input" type="url" id="app_url" name="app_url" required value="<?= e($form['app_url']) ?>">
    <span class="hint">Exemple : https://dashboard.dg-web.re</span>
  </div>
  <button type="submit" class="btn-primary btn-block">Connecter et créer les tables</button>
</form>
