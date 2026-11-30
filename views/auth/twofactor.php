<div>
  <div class="eyebrow">ÉTAPE 2 / 2</div>
  <h1>Double authentification</h1>
</div>
<p>Saisissez le code à 6 chiffres affiché dans votre application d'authentification, ou un code de secours.</p>
<form class="form" method="post" action="<?= url('/login/2fa') ?>" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field">
    <label for="code">Code</label>
    <input class="input code" type="text" id="code" name="code" required inputmode="text" autocomplete="one-time-code" maxlength="12" autofocus>
    <span class="hint">Code de secours : format XXXX-XXXX.</span>
  </div>
  <button type="submit" class="btn-primary btn-block">Valider</button>
</form>
<a class="small center" href="<?= url('/login') ?>">← Revenir à la connexion</a>
