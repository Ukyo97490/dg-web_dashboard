<?php
/**
 * Page Sauvegardes.
 * @var array $backups @var array $usage @var int $total @var array $sites @var int $siteId @var ?float $free
 */
use App\Core\Settings;
use App\Core\View;
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow">SYSTÈME · <?= e(date_eyebrow()) ?></div>
    <h1>Sauvegardes</h1>
  </div>
  <form method="get" action="<?= url('/backups') ?>" class="inline-select">
    <label for="site" class="small muted">Site</label>
    <select class="input" id="site" name="site">
      <option value="0">Tous les sites</option>
      <?php foreach ($sites as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $siteId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filtrer</button>
  </form>
</header>

<section class="kpis" aria-label="Stockage">
  <div class="kpi"><div class="lbl">Espace utilisé</div><div class="val"><?= e(format_bytes($total)) ?></div></div>
  <div class="kpi"><div class="lbl">Sites sauvegardés</div><div class="val"><?= count($usage) ?></div></div>
  <div class="kpi"><div class="lbl">Espace libre du serveur</div><div class="val"><?= e(format_bytes($free)) ?></div></div>
  <div class="kpi"><div class="lbl">Rétention</div><div class="val val-sm"><?= (int) Settings::get('retention_daily', 7) ?> j · <?= (int) Settings::get('retention_weekly', 4) ?> sem.</div></div>
</section>

<section class="panel panel-pad">
  <h2>Copie mensuelle sur disque externe</h2>
  <p class="muted small">Toutes les sauvegardes sont rangées par site dans un seul dossier. Pour votre copie du mois, téléchargez-le avec FileZilla
     (même compte FTP que pour le déploiement) et glissez-le sur votre SSD :</p>
  <pre class="code-block">storage/backups/</pre>
  <p class="muted small">Chaque site a son dossier (<span class="mono">site-13-nom-du-site/</span>), et chaque fichier est daté :
     <span class="mono">2026-11-30_0200_db_daily_…sql.gz</span> pour la base, <span class="mono">…_files_…-part001.zip</span> pour les fichiers.</p>
</section>

<section class="panel">
  <div class="panel-head"><h2>Historique</h2><a class="small" href="<?= url('/settings#sauvegardes') ?>">Réglages de rétention →</a></div>
  <?php if (!$backups): ?>
    <div class="empty">
      <h2>Aucune sauvegarde pour l'instant</h2>
      <p>Les sauvegardes planifiées démarrent à 2 h pour les sites dont l'agent est connecté en HTTPS.<br>
         Vous pouvez aussi lancer une sauvegarde depuis la fiche d'un site.</p>
    </div>
  <?php else: ?>
    <?php View::partial('backup-table', ['backups' => $backups, 'showSite' => true, 'back' => '/backups' . ($siteId ? '?site=' . $siteId : '')]); ?>
  <?php endif; ?>
  <div class="foot">Fichiers stockés hors du dossier public (storage/backups). Les dumps .sql.gz se restaurent avec phpMyAdmin ou « gunzip &lt; fichier.sql.gz | mysql nom_base ».</div>
</section>
