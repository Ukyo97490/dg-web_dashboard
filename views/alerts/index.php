<?php
/**
 * Page Alertes.
 * @var string $tab @var array $tabs @var array $counts @var array $alerts
 */
$labels = ['down' => 'Hors ligne', 'ssl_expiry' => 'SSL', 'domain_expiry' => 'Domaine', 'backup_late' => 'Sauvegarde',
           'integrity' => 'Intégrité', 'php_obsolete' => 'PHP', 'php_errors' => 'Erreurs PHP'];
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow">SYSTÈME · <?= e(date_eyebrow()) ?></div>
    <h1>Alertes</h1>
  </div>
</header>

<section class="panel">
  <div class="panel-head">
    <div class="filters" role="tablist" aria-label="État des alertes">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="pill pill-link<?= $tab === $key ? ' on' : '' ?>" href="<?= url('/alerts?etat=' . $key) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
          <?= e($label) ?> <span class="mono">(<?= (int) ($counts[$key] ?? 0) ?>)</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if (!$alerts): ?>
    <div class="empty"><?= $tab === 'open' ? 'Aucune alerte ouverte. Tout est calme.' : 'Rien à afficher.' ?></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table-compact">
        <thead><tr><th>Alerte</th><th>Type</th><th>Site</th><th><?= $tab === 'resolved' ? 'Résolue' : 'Depuis' ?></th><th><span class="sr">Action</span></th></tr></thead>
        <tbody>
          <?php foreach ($alerts as $a):
              $dot = $a['state'] !== 'open' ? 'neutral' : ($a['severity'] === 'down' ? 'down' : ($a['severity'] === 'warn' ? 'warn' : 'neutral')); ?>
            <tr>
              <td>
                <div class="alert-inline"><span class="dot <?= $dot ?>" aria-hidden="true"></span>
                  <div><div class="alert-t"><?= e($a['title']) ?></div><div class="alert-d"><?= e($a['detail'] ?? '') ?></div></div>
                </div>
              </td>
              <td><?= e($labels[$a['type']] ?? $a['type']) ?></td>
              <td><?php if ($a['site_id']): ?><a href="<?= url('/sites/' . (int) $a['site_id']) ?>"><?= e($a['site_name'] ?? '—') ?></a><?php else: ?>—<?php endif; ?></td>
              <td class="num"><?= e($tab === 'resolved' ? fr_datetime($a['resolved_at']) : ago($a['first_seen_at'])) ?>
                <?php if ($tab === 'acknowledged'): ?><div class="alert-d">traitée <?= e(ago($a['acknowledged_at'])) ?><?= $a['ack_name'] ? ' par ' . e($a['ack_name']) : '' ?></div><?php endif; ?></td>
              <td>
                <?php if ($a['state'] === 'open'): ?>
                  <form method="post" action="<?= url('/alerts/' . (int) $a['id'] . '/ack') ?>">
                    <?= csrf_field() ?><input type="hidden" name="back" value="/alerts">
                    <button type="submit" class="btn btn-sm">Marquer comme traitée</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="foot">Une alerte traitée n'est plus relancée ; elle passe en « Résolues » quand le problème disparaît.</div>
</section>
