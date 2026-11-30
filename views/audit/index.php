<?php
/**
 * Journal d'audit.
 * @var array $rows @var string $family @var int $siteId @var array $sites @var int $page @var int $pages @var int $total
 */
use App\Controllers\AuditController;

$query = static fn (int $p): string => url('/audit?' . http_build_query(array_filter(['type' => $family, 'site' => $siteId ?: null, 'page' => $p > 1 ? $p : null])));
$sensitive = ['auth.login_failed', 'auth.2fa_failed', 'auth.backup_code_used', 'agent.rotate_key', 'site.delete', 'backup.delete', 'settings.security'];
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow"><a href="<?= url('/settings') ?>">← RÉGLAGES</a></div>
    <h1>Journal d'audit</h1>
  </div>
  <form method="get" action="<?= url('/audit') ?>" class="inline-select">
    <label for="type" class="sr">Type d'action</label>
    <select class="input" id="type" name="type">
      <option value="">Toutes les actions</option>
      <?php foreach (AuditController::FAMILIES as $k => $label): ?><option value="<?= e($k) ?>"<?= $family === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <label for="site" class="sr">Site</label>
    <select class="input" id="site" name="site">
      <option value="0">Tous les sites</option>
      <?php foreach ($sites as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $siteId === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filtrer</button>
  </form>
</header>

<section class="panel">
  <div class="panel-head"><h2><?= number_format($total, 0, ',', ' ') ?> événement<?= $total > 1 ? 's' : '' ?></h2><span class="muted small">Conservés 2 ans</span></div>
  <?php if (!$rows): ?>
    <div class="empty">Aucun événement pour ces filtres.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table-compact">
        <thead><tr><th>Date</th><th>Action</th><th>Site</th><th>Utilisateur</th><th>IP</th><th>Détails</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r):
              $details = $r['details'] ? json_decode((string) $r['details'], true) : null;
              $isSensitive = in_array($r['action'], $sensitive, true); ?>
            <tr>
              <td class="num"><?= e(fr_datetime($r['created_at'])) ?></td>
              <td><span class="dot <?= $isSensitive ? 'warn' : 'neutral' ?>" aria-hidden="true"></span> <?= e(AuditController::label((string) $r['action'])) ?></td>
              <td><?php if ($r['site_id'] && $r['site_name']): ?><a href="<?= url('/sites/' . (int) $r['site_id']) ?>"><?= e($r['site_name']) ?></a><?php elseif ($r['site_id']): ?><span class="muted">#<?= (int) $r['site_id'] ?> (supprimé)</span><?php else: ?>—<?php endif; ?></td>
              <td class="small"><?= e($r['user_name'] ?: ($r['user_email'] ?? '—')) ?></td>
              <td class="num small"><?= e($r['ip'] ?? '') ?></td>
              <td class="small muted audit-details"><?= $details ? e(mb_substr(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 160)) : '' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <?php if ($pages > 1): ?>
    <div class="foot foot-row">
      <span>Page <?= $page ?> / <?= $pages ?></span>
      <span class="btn-row">
        <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= $query($page - 1) ?>">← Plus récents</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= $query($page + 1) ?>">Plus anciens →</a><?php endif; ?>
      </span>
    </div>
  <?php endif; ?>
</section>
