<?php
/**
 * Section « Intégrité des fichiers » de la fiche site.
 * @var array $site @var ?array $lastRun @var array $pendingRuns
 */
$id = (int) $site['id'];
$status = $site['integrity_status'] ?? null;
$badge = ['ok' => ['ok', 'Aucun changement'], 'changed' => ['warn', 'Fichiers modifiés'], 'error' => ['down', 'Contrôle en échec']][$status] ?? ['neutral', 'Jamais contrôlé'];
$labels = ['added' => ['Ajoutés', 'is-warn'], 'modified' => ['Modifiés', 'is-warn'], 'removed' => ['Supprimés', 'is-down']];
?>
<section class="panel" id="integrite">
  <div class="panel-head">
    <h2>Intégrité des fichiers</h2>
    <span class="badge <?= $badge[0] ?>"><span class="dot"></span><?= e($badge[1]) ?></span>
  </div>
  <div class="panel-pad">
    <p class="muted small">Empreinte de chaque fichier PHP, JS et .htaccess, comparée chaque nuit au relevé précédent.
      <?php if ($site['integrity_checked_at']): ?>Dernier contrôle : <?= e(fr_datetime($site['integrity_checked_at'])) ?><?= $lastRun && !$lastRun['error'] ? ' · ' . (int) $lastRun['files_count'] . ' fichiers' : '' ?>.<?php endif; ?></p>

    <?php if ($lastRun && $lastRun['error']): ?>
      <div class="flash error"><span class="dot"></span><span><?= e($lastRun['error']) ?></span></div>
    <?php endif; ?>
    <?php if ($lastRun && $lastRun['truncated']): ?>
      <div class="flash warn"><span class="dot"></span><span>Le dernier relevé est incomplet (trop de fichiers pour le temps disponible côté agent) : les suppressions ne sont pas détectées.</span></div>
    <?php endif; ?>

    <?php foreach ($pendingRuns as $run): $details = json_decode((string) $run['details'], true) ?: []; ?>
      <div class="integrity-run">
        <div class="integrity-run-head">
          <strong><?= e(fr_datetime($run['created_at'])) ?></strong>
          <span class="mono small"><?= (int) $run['added'] ?> ajouté(s) · <?= (int) $run['modified'] ?> modifié(s) · <?= (int) $run['removed'] ?> supprimé(s)</span>
        </div>
        <?php foreach ($labels as $key => [$label, $cls]): if (empty($details[$key])) { continue; } ?>
          <details class="file-list"<?= count($pendingRuns) === 1 ? ' open' : '' ?>>
            <summary><?= e($label) ?> (<?= (int) $run[$key] ?>)</summary>
            <ul class="mono small <?= $cls ?>">
              <?php foreach ($details[$key] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
              <?php if ((int) $run[$key] > count($details[$key])): ?><li class="muted">… et <?= (int) $run[$key] - count($details[$key]) ?> autre(s)</li><?php endif; ?>
            </ul>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <div class="btn-row">
      <?php if ($pendingRuns): ?>
        <form method="post" action="<?= url('/sites/' . $id . '/integrity/accept') ?>"
              data-confirm="Valider ces changements ? Ne le faites que si vous les reconnaissez (mise à jour, déploiement…).">
          <?= csrf_field() ?><button type="submit" class="btn-primary">Valider les changements</button>
        </form>
      <?php endif; ?>
      <?php if ($site['agent_last_ok_at']): ?>
        <form method="post" action="<?= url('/sites/' . $id . '/integrity') ?>"><?= csrf_field() ?><button type="submit" class="btn">Contrôler maintenant</button></form>
      <?php else: ?>
        <span class="muted small">Nécessite l'agent connecté.</span>
      <?php endif; ?>
    </div>
    <?php if ($pendingRuns): ?>
      <p class="muted small integrity-hint">Des fichiers modifiés sans que vous ayez fait de mise à jour peuvent signaler un piratage :
        ouvrez-les par FTP avant de valider (code obfusqué, <span class="mono">eval(base64_decode(…))</span>, fichiers PHP dans les uploads…).</p>
    <?php endif; ?>
  </div>
</section>
