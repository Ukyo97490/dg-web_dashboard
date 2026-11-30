<?php /** Alertes récentes. @var array $alerts */ ?>
<?php if (!$alerts): ?>
  <p class="muted small">Aucune alerte. Tout est calme.</p>
<?php endif; ?>
<?php foreach ($alerts as $a):
    $dot = $a['state'] !== 'open' ? 'neutral' : ($a['severity'] === 'down' ? 'down' : ($a['severity'] === 'warn' ? 'warn' : 'neutral'));
    $detail = trim(($a['detail'] ?? '') . ($a['state'] === 'open' ? ' · ' . ago($a['first_seen_at']) : ($a['state'] === 'acknowledged' ? ' · traitée' : ' · résolue')), ' ·');
?>
  <div class="alert">
    <span class="dot <?= $dot ?>" aria-hidden="true"></span>
    <div>
      <div class="alert-t"><?= e($a['title']) ?></div>
      <div class="alert-d"><?= e($detail) ?></div>
    </div>
  </div>
<?php endforeach; ?>
