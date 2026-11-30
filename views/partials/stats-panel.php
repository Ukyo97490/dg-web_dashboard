<?php
/**
 * Graphiques de disponibilité et de temps de réponse (fiche site).
 * @var array $site @var string $period @var array $series @var array $summary @var array $incidents
 */
use App\Services\Charts;
use App\Services\SiteStats;

$id = (int) $site['id'];
$uptime = $summary['uptime'];
$uptimeCls = $uptime === null ? '' : ($uptime >= 99.5 ? 'is-ok' : ($uptime >= 95 ? 'is-warn' : 'is-down'));
?>
<section class="panel" id="statistiques">
  <div class="panel-head">
    <h2>Disponibilité et temps de réponse</h2>
    <nav class="filters" aria-label="Période">
      <?php foreach (SiteStats::PERIODS as $key => [$label]): ?>
        <a class="pill pill-link<?= $period === $key ? ' on' : '' ?>" href="<?= url('/sites/' . $id . '?periode=' . $key . '#statistiques') ?>"<?= $period === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if ($summary['checks'] === 0): ?>
    <div class="empty small">Aucun relevé sur cette période. Les contrôles se font toutes les 5 minutes par le cron.</div>
  <?php else: ?>
    <div class="stats-summary">
      <div><span class="lbl">Disponibilité</span><span class="val mono <?= $uptimeCls ?>"><?= $uptime === null ? '—' : e(rtrim(rtrim(number_format($uptime, 2, ',', ''), '0'), ',')) . ' %' ?></span></div>
      <div><span class="lbl">Temps moyen</span><span class="val mono"><?= $summary['avg'] !== null ? (int) $summary['avg'] . ' ms' : '—' ?></span></div>
      <div><span class="lbl">Incidents</span><span class="val mono<?= $incidents ? ' is-warn' : '' ?>"><?= count($incidents) ?></span></div>
      <div><span class="lbl">Contrôles</span><span class="val mono"><?= number_format($summary['checks'], 0, ',', ' ') ?></span></div>
    </div>

    <div class="chart-block">
      <h3 class="chart-title">Disponibilité</h3>
      <?= Charts::uptimeBars($series) ?>
      <div class="chart-legend small"><span><i class="lg ok"></i>≥ 99,5 %</span><span><i class="lg warn"></i>≥ 95 %</span><span><i class="lg down"></i>&lt; 95 %</span><span><i class="lg none"></i>aucun relevé</span></div>
    </div>
    <div class="chart-block">
      <h3 class="chart-title">Temps de réponse</h3>
      <?= Charts::responseLine($series) ?>
      <div class="chart-legend small"><span><i class="lg line"></i>moyenne</span><span><i class="lg band"></i>minimum – maximum</span></div>
    </div>

    <div class="panel-pad">
      <h3 class="chart-title">Incidents</h3>
      <?php if (!$incidents): ?>
        <p class="muted small">Aucune panne sur la période (une panne = au moins 2 contrôles consécutifs en échec).</p>
      <?php else: ?>
        <ul class="incidents">
          <?php foreach ($incidents as $inc): ?>
            <li>
              <span class="dot <?= $inc['ongoing'] ? 'down' : 'warn' ?>" aria-hidden="true"></span>
              <span class="mono small"><?= e(fr_datetime($inc['start'])) ?></span>
              <span><?= e($inc['error']) ?></span>
              <span class="mono small <?= $inc['ongoing'] ? 'is-down' : 'muted' ?>"><?= $inc['ongoing'] ? 'en cours depuis ' : 'durée ' ?><?= e(SiteStats::duration($inc['duration'])) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <details class="file-list">
        <summary>Voir les données sous forme de tableau</summary>
        <div class="table-wrap">
          <table class="table-compact">
            <thead><tr><th><?= $period === '24h' ? 'Heure' : 'Jour' ?></th><th>Disponibilité</th><th>Moyenne</th><th>Min</th><th>Max</th><th>Contrôles</th></tr></thead>
            <tbody>
              <?php foreach (array_reverse($series) as $b): ?>
                <tr>
                  <td class="num"><?= e($period === '24h' ? date('d/m H\h', $b['start']) : date('d/m/Y', $b['start'])) ?></td>
                  <td class="num"><?= $b['total'] ? e(number_format($b['ok'] / $b['total'] * 100, 1, ',', '')) . ' %' : '—' ?></td>
                  <td class="num"><?= $b['avg'] !== null ? (int) $b['avg'] . ' ms' : '—' ?></td>
                  <td class="num"><?= $b['min'] !== null ? (int) $b['min'] . ' ms' : '—' ?></td>
                  <td class="num"><?= $b['max'] !== null ? (int) $b['max'] . ' ms' : '—' ?></td>
                  <td class="num"><?= (int) $b['total'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
    </div>
  <?php endif; ?>
</section>
