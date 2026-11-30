<?php
/**
 * Dernières lignes des logs d'erreurs PHP, lues en direct par l'agent.
 * @var array $site @var array $logs @var int $lines @var ?string $error
 */
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow"><a href="<?= url('/sites/' . (int) $site['id']) ?>">← <?= e(mb_strtoupper($site['name'])) ?></a></div>
    <h1>Erreurs PHP</h1>
  </div>
  <form method="get" action="<?= url('/sites/' . (int) $site['id'] . '/errors') ?>" class="inline-select">
    <label for="lignes" class="small muted">Lignes</label>
    <select class="input" id="lignes" name="lignes">
      <?php foreach ([50, 100, 200, 500] as $n): ?><option value="<?= $n ?>"<?= $lines === $n ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Actualiser</button>
  </form>
</header>

<?php if ($error): ?>
  <div class="flash error"><span class="dot"></span><span><?= e($error) ?></span></div>
<?php elseif (!$logs): ?>
  <section class="panel"><div class="empty">
    <h2>Aucun fichier de log trouvé</h2>
    <p>L'agent cherche error_log (cPanel), wp-content/debug.log (WordPress) et storage/logs (Laravel).<br>
       Vous pouvez indiquer un chemin précis dans la constante DGAGENT_ERROR_LOG de l'agent.</p>
  </div></section>
<?php endif; ?>

<?php foreach ($logs as $log): ?>
  <section class="panel">
    <div class="panel-head">
      <h2 class="mono"><?= e($log['file']) ?></h2>
      <span class="muted small"><?= e(format_bytes($log['size'] ?? 0)) ?> · modifié <?= e(ago(date('Y-m-d H:i:s', (int) $log['modified']))) ?></span>
    </div>
    <?php if (!$log['lines'] || $log['lines'] === ['']): ?>
      <div class="empty small">Fichier vide.</div>
    <?php else: ?>
      <pre class="log"><?php foreach (array_reverse($log['lines']) as $l):
          $cls = preg_match('/(Fatal|Parse) error|CRITICAL|EMERGENCY|\.ERROR:/i', $l) ? 'log-down'
              : (preg_match('/Warning|WARNING|Deprecated|DEPRECATED/i', $l) ? 'log-warn' : ''); ?>
<span class="<?= $cls ?>"><?= e($l) ?></span>
<?php endforeach; ?></pre>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<p class="muted small">Lignes les plus récentes en haut. Lecture en direct, rien n'est stocké dans le dashboard.</p>
