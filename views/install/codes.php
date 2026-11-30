<?php /** @var string[] $codes */ use App\Core\View; ?>
<?= View::capture('install/steps', get_defined_vars()) ?>
<div>
  <div class="eyebrow">INSTALLATION · ÉTAPE 5 / 5</div>
  <h1>Codes de secours</h1>
</div>
<p>Si vous perdez votre téléphone, chacun de ces codes permet de vous connecter <strong>une seule fois</strong>.
   Notez-les dans votre gestionnaire de mots de passe : ils ne seront plus jamais affichés.</p>
<ul class="codes">
  <?php foreach ($codes as $code): ?><li><?= e($code) ?></li><?php endforeach; ?>
</ul>
<form class="form" method="post" action="<?= url('install.php?step=codes') ?>">
  <?= csrf_field() ?>
  <label class="check"><input type="checkbox" name="saved" value="1" required> J'ai noté mes codes de secours en lieu sûr.</label>
  <button type="submit" class="btn-primary btn-block">Terminer l'installation</button>
</form>
