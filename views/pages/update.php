<?php /** @var string[] $pending */ ?>
<div>
  <div class="eyebrow">MISE À JOUR</div>
  <h1>Mise à jour de la base requise</h1>
</div>
<p>Une nouvelle version a été envoyée. Les modifications suivantes doivent être appliquées à la base de données :</p>
<ul class="checks">
  <?php foreach ($pending as $m): ?><li><span class="dot warn"></span><span class="mono"><?= e($m) ?></span></li><?php endforeach; ?>
</ul>
<p class="small">Conseil : faites une sauvegarde de la base depuis cPanel (phpMyAdmin) avant d'appliquer.</p>
<form method="post" action="<?= url('/update/migrate') ?>">
  <?= csrf_field() ?>
  <button type="submit" class="btn-primary btn-block">Appliquer la mise à jour</button>
</form>
