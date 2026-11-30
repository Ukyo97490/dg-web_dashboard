<?php
/**
 * Vue d'ensemble.
 * @var array $kpis @var array $rows @var array $alerts @var array $tasks @var bool $demo
 */
use App\Core\View;
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow">SYSTÈME · <?= e(date_eyebrow()) ?></div>
    <h1>Vue d'ensemble</h1>
  </div>
  <label class="search">
    <?php View::partial('icon', ['name' => 'search', 'size' => 15]); ?>
    <span class="sr">Rechercher un site</span>
    <input type="search" placeholder="Rechercher un site…" data-search-input="#sites-table">
  </label>
  <a class="btn-primary" href="<?= url('/sites/new') ?>"><?php View::partial('icon', ['name' => 'plus', 'size' => 14]); ?>Ajouter un site</a>
</header>

<section class="kpis" aria-label="Indicateurs" data-refresh="kpis">
  <?php View::partial('overview-kpis', ['kpis' => $kpis]); ?>
</section>

<div class="cols" data-overview data-refresh-url="<?= url('/api/overview') ?>">
  <section class="panel sites" aria-label="Sites">
    <div class="panel-head">
      <h2>Mes sites</h2>
      <div class="filters" role="group" aria-label="Filtrer par statut" data-filters="#sites-table">
        <button type="button" class="pill on" data-f="all" aria-pressed="true">Tous</button>
        <button type="button" class="pill" data-f="ok" aria-pressed="false">En ligne</button>
        <button type="button" class="pill" data-f="warn" aria-pressed="false">À surveiller</button>
        <button type="button" class="pill" data-f="down" aria-pressed="false">Hors ligne</button>
      </div>
    </div>
    <?php if (!$rows): ?>
      <div class="empty">
        <h2>Aucun site pour l'instant</h2>
        <p>Ajoutez votre premier site, ou activez les données de démonstration pour voir l'interface remplie.</p>
        <div class="empty-actions">
          <a class="btn-primary" href="<?= url('/sites/new') ?>">Ajouter un site</a>
          <form method="post" action="<?= url('/demo/enable') ?>"><?= csrf_field() ?><button type="submit" class="btn">Activer la démo</button></form>
        </div>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table id="sites-table">
          <thead><tr><th>Site</th><th>Statut</th><th>Réponse</th><th>SSL</th><th>Sauvegarde</th><th>PHP</th><th><span class="sr">Action</span></th></tr></thead>
          <tbody data-refresh="rows">
            <?php View::partial('overview-rows', ['rows' => $rows]); ?>
          </tbody>
        </table>
      </div>
      <div class="foot foot-row">
        <span>Mise à jour automatique toutes les 60 s<?= $demo ? ' · données de démonstration' : '' ?></span>
        <?php if ($demo): ?>
          <form method="post" action="<?= url('/demo/disable') ?>" data-confirm="Supprimer toutes les données de démonstration ?"><?= csrf_field() ?><button type="submit" class="link-btn">Retirer la démo</button></form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <aside class="aside">
    <section class="panel" aria-label="Alertes récentes">
      <h2>Alertes récentes</h2>
      <div data-refresh="alerts"><?php View::partial('overview-alerts', ['alerts' => $alerts]); ?></div>
    </section>
    <section class="panel" aria-label="Tâches planifiées">
      <h2>Tâches planifiées</h2>
      <?php foreach ($tasks as $t): ?>
        <div class="task"><span><?= e($t['label']) ?></span><span class="mono"><?= e($t['when']) ?></span></div>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
