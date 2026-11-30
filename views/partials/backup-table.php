<?php
/**
 * Tableau des sauvegardes (page Sauvegardes et fiche site).
 * @var array $backups @var bool $showSite @var string $back URL de retour après suppression
 */
use App\Services\Backup\BackupRunner;

$showSite ??= false;
$back ??= '/backups';
$kinds = ['daily' => 'quotidienne', 'weekly' => 'hebdomadaire', 'manual' => 'manuelle'];
$statuses = ['done' => ['ok', 'Terminée'], 'failed' => ['down', 'Échec'], 'running' => ['warn', 'En cours'], 'pending' => ['neutral', 'En attente']];
?>
<div class="table-wrap">
  <table class="table-compact backups-table">
    <thead><tr>
      <th>Date</th><?php if ($showSite): ?><th>Site</th><?php endif; ?><th>Contenu</th><th>Taille</th><th>Statut</th><th><span class="sr">Actions</span></th>
    </tr></thead>
    <tbody>
      <?php foreach ($backups as $b):
          $st = $statuses[$b['status']] ?? ['neutral', $b['status']];
          $active = in_array($b['status'], ['pending', 'running'], true) && !$b['is_demo'];
          $files = BackupRunner::files($b); ?>
        <tr<?= $active ? ' data-backup-step="' . url('/backups/' . (int) $b['id'] . '/step') . '"' : '' ?>>
          <td class="num"><?= e(fr_datetime($b['created_at'])) ?></td>
          <?php if ($showSite): ?><td><a href="<?= url('/sites/' . (int) $b['site_id']) ?>"><?= e($b['site_name']) ?></a></td><?php endif; ?>
          <td><?= $b['type'] === 'db' ? 'Base de données' : 'Fichiers' ?> <span class="muted small">· <?= e($kinds[$b['kind']] ?? $b['kind']) ?><?= $b['mode'] ? ' · ' . e($b['mode']) : '' ?></span></td>
          <td class="num"><?= $b['size_bytes'] ? e(format_bytes((int) $b['size_bytes'])) : '—' ?><?= count($files) > 1 ? ' <span class="muted small">(' . count($files) . ' parties)</span>' : '' ?></td>
          <td>
            <span class="badge <?= e($st[0]) ?>"><span class="dot"></span><?= e($st[1]) ?></span>
            <?php if ($b['status'] === 'failed' && $b['error']): ?><div class="alert-d is-down"><?= e($b['error']) ?></div><?php endif; ?>
            <?php if ($active): ?><div class="alert-d" data-backup-progress>En attente du cron, ou de cette page…</div><?php endif; ?>
          </td>
          <td class="actions-cell">
            <?php if ($b['status'] === 'done' && !$b['is_demo']): ?>
              <?php if (count($files) === 1): ?>
                <a class="btn btn-sm" href="<?= url('/backups/' . (int) $b['id'] . '/download') ?>" download>Télécharger</a>
              <?php else: ?>
                <details class="parts-menu">
                  <summary class="btn btn-sm">Télécharger (<?= count($files) ?>)</summary>
                  <div class="parts-list">
                    <?php foreach ($files as $i => $f): ?>
                      <a href="<?= url('/backups/' . (int) $b['id'] . '/download' . ($i > 0 ? '?partie=' . $i : '')) ?>" download>Partie <?= $i + 1 ?> <span class="muted small mono"><?= e(format_bytes((int) (json_decode((string) $b['parts_info'], true)[$i]['size'] ?? 0))) ?></span></a>
                    <?php endforeach; ?>
                  </div>
                </details>
              <?php endif; ?>
            <?php endif; ?>
            <?php if (!$active): ?>
              <form method="post" action="<?= url('/backups/' . (int) $b['id'] . '/delete') ?>" data-confirm="Supprimer cette sauvegarde<?= $b['batch'] ? ' (et les autres parties du même lot)' : '' ?> ?">
                <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="link-btn">Supprimer</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
