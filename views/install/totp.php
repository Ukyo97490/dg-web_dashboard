<?php /** @var string $qr @var string $secret */ use App\Core\View; ?>
<?= View::capture('install/steps', get_defined_vars()) ?>
<div>
  <div class="eyebrow">INSTALLATION · ÉTAPE 4 / 5</div>
  <h1>Double authentification</h1>
</div>
<p>Scannez ce QR code avec Google Authenticator (ou une application compatible), puis saisissez le code affiché.</p>
<div class="qr"><?= $qr /* SVG généré par QrCode, sans donnée utilisateur brute */ ?></div>
<div class="field">
  <span class="label">Ou saisissez la clé manuellement</span>
  <div class="secret"><?= e($secret) ?></div>
</div>
<form class="form" method="post" action="<?= url('install.php?step=totp') ?>" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field">
    <label for="code">Code à 6 chiffres</label>
    <input class="input code" id="code" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]{6,7}">
  </div>
  <button type="submit" class="btn-primary btn-block">Activer la 2FA</button>
</form>
