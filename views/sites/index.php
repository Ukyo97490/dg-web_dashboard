<?php
/**
 * Liste des sites (actifs ou archivés), en grille avec miniatures ou en liste.
 * @var array $rows @var bool $archived @var int $archivedCount
 */
use App\Core\View;
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow">SYSTÈME · <?= e(date_eyebrow()) ?></div>
    <h1><?= $archived ? 'Sites archivés' : 'Sites' ?></h1>
  </div>
  <label class="search">
    <?php View::partial('icon', ['name' => 'search', 'size' => 15]); ?>
    <span class="sr">Rechercher un site</span>
    <input type="search" placeholder="Nom, URL ou client…" data-search-input="#sites-table">
  </label>
  <a class="btn-primary" href="<?= url('/sites/new') ?>"><?php View::partial('icon', ['name' => 'plus', 'size' => 14]); ?>Ajouter un site</a>
</header>

<section class="panel">
  <div class="panel-head">
    <h2><?= count($rows) ?> site<?= count($rows) > 1 ? 's' : '' ?></h2>
    <div class="filters" role="group" aria-label="Filtrer par statut" data-filters="#sites-table">
      <button type="button" class="pill on" data-f="all" aria-pressed="true">Tous</button>
      <button type="button" class="pill" data-f="ok" aria-pressed="false">En ligne</button>
      <button type="button" class="pill" data-f="warn" aria-pressed="false">À surveiller</button>
      <button type="button" class="pill" data-f="down" aria-pressed="false">Hors ligne</button>
    </div>
    <?php if ($rows): ?>
      <div class="filters view-toggle" role="group" aria-label="Affichage" data-view-toggle="#sites-table">
        <button type="button" class="pill on" data-view="grid" aria-pressed="true">Grille</button>
        <button type="button" class="pill" data-view="list" aria-pressed="false">Liste</button>
      </div>
    <?php endif; ?>
  </div>
  <?php if (!$rows): ?>
    <div class="empty">
      <h2><?= $archived ? 'Aucun site archivé' : "Aucun site pour l'instant" ?></h2>
      <?php if (!$archived): ?><p>Commencez par ajouter le site d'un client.</p><?php endif; ?>
    </div>
  <?php else: ?>
    <div id="sites-table" class="sites-view" data-view="grid">
      <div class="site-grid">
        <?php foreach ($rows as $r): View::partial('site-card', $r); endforeach; ?>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Site</th><th>Client</th><th>Statut</th><th>Réponse</th><th>SSL</th><th>Sauvegarde</th><th>PHP</th><th><span class="sr">Action</span></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $r): View::partial('site-row', $r + ['showClient' => true]); endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="empty" data-empty hidden>Aucun site ne correspond.</div>
    </div>
  <?php endif; ?>
  <div class="foot">
    <?php if ($archived): ?>
      <a href="<?= url('/sites') ?>">← Retour aux sites actifs</a>
    <?php else: ?>
      <a href="<?= url('/sites?vue=archives') ?>">Voir les sites archivés (<?= (int) $archivedCount ?>)</a>
    <?php endif; ?>
  </div>
</section>
