<?php
/**
 * Section « Agent » de la fiche site : état, installation, infos serveur, actions.
 * @var array $site @var ?array $server
 */
$id = (int) $site['id'];
$installed = $site['agent_last_ok_at'] !== null;
$failing = $installed && $site['agent_error'] !== null && $site['agent_checked_at'] > $site['agent_last_ok_at'];
$where = [
    'laravel'   => 'dans le dossier <span class="mono">public/</span> du projet Laravel',
    'wordpress' => 'dans le dossier qui contient <span class="mono">wp-config.php</span>',
    'react'     => 'dans le dossier du build déployé, à côté de <span class="mono">index.html</span>',
][$site['stack']] ?? 'à la racine publique du site (souvent <span class="mono">public_html/</span>)';
?>
<section class="panel" id="agent">
  <div class="panel-head">
    <h2>Agent</h2>
    <?php if (!$installed): ?>
      <span class="badge neutral"><span class="dot"></span>Pas encore installé</span>
    <?php elseif ($failing): ?>
      <span class="badge down"><span class="dot"></span>Injoignable</span>
    <?php else: ?>
      <span class="badge ok"><span class="dot"></span>Connecté</span>
    <?php endif; ?>
  </div>

  <div class="panel-pad">
    <?php if (!\App\Services\Agent\AgentClient::isSecure((string) $site['agent_url'])): ?>
      <div class="flash warn"><span class="dot"></span><span>Agent en HTTP (sans SSL) : les échanges circulent en clair. Pratique pour un site de test ; les sauvegardes sont désactivées tant que le site n'est pas en HTTPS.</span></div>
    <?php endif; ?>
    <?php if ($failing): ?>
      <div class="flash error"><span class="dot"></span><span><?= e($site['agent_error']) ?> (<?= e(ago($site['agent_checked_at'])) ?>)</span></div>
    <?php elseif (!$installed && $site['agent_error']): ?>
      <div class="flash warn"><span class="dot"></span><span>Dernier test : <?= e($site['agent_error']) ?></span></div>
    <?php endif; ?>

    <?php if (!$installed): ?>
      <ol class="steps-list">
        <li>Téléchargez le fichier <span class="mono">dgagent.php</span> généré pour ce site (il contient sa clé secrète).</li>
        <li>Déposez-le par FTP <?= $where ?>.</li>
        <li>Vérifiez que l'URL de l'agent est bonne : <span class="mono small"><?= e($site['agent_url']) ?></span></li>
        <li>Cliquez sur « Tester l'agent ».</li>
      </ol>
      <?php if ($site['stack'] === 'react'): ?>
        <p class="muted small">Site React : l'agent fonctionne si l'hébergement exécute du PHP (O2switch, cPanel…). Sur Vercel ou Netlify, il ne peut pas être installé :
          la surveillance de la disponibilité, du SSL et du domaine continue de fonctionner sans lui. Pensez à ne pas écraser dgagent.php lors du prochain déploiement du build.</p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($server): $db = $server['db'] ?? []; $cms = $server['cms'] ?? [];
        $missing = array_keys(array_filter($server['extensions'] ?? [], static fn ($v) => !$v)); ?>
      <dl class="info info-flat">
        <dt>PHP</dt><dd class="mono"><?= e($server['php_version'] ?? '—') ?> <span class="muted small">(<?= e($server['php_sapi'] ?? '') ?>)</span></dd>
        <dt>CMS / framework</dt><dd><?= e(\App\Models\Site::CMS_LABELS[$cms['name'] ?? ''] ?? '—') ?> <span class="mono small"><?= e($cms['version'] ?? '') ?></span></dd>
        <dt>Serveur</dt><dd class="small"><?= e($server['server_software'] ?? '—') ?></dd>
        <dt>Espace disque libre</dt><dd class="mono"><?= e(format_bytes($server['disk_free_bytes'] ?? null)) ?><?php if (!empty($server['disk_total_bytes'])): ?> <span class="muted small">/ <?= e(format_bytes($server['disk_total_bytes'])) ?></span><?php endif; ?></dd>
        <dt>Base de données</dt><dd>
          <?php if (isset($site['has_db']) && !(int) $site['has_db']): ?><span class="muted">aucune (site sans base de données)</span>
          <?php elseif (!empty($db['error'])): ?><span class="is-warn"><?= e($db['error']) ?></span>
          <?php elseif (!empty($db['configured'])): ?><span class="mono"><?= e(format_bytes($db['size_bytes'] ?? null)) ?></span> · <?= (int) ($db['tables'] ?? 0) ?> tables <span class="muted small">(<?= e($db['name'] ?? '') ?>, via <?= e($db['source'] ?? '') ?>)</span>
          <?php else: ?><span class="muted">non détectée — renseignez DGAGENT_DB_* dans l'agent</span><?php endif; ?>
        </dd>
        <dt>memory_limit</dt><dd class="mono"><?= e($server['memory_limit'] ?? '—') ?></dd>
        <dt>max_execution_time</dt><dd class="mono"><?= e((string) ($server['max_execution_time'] ?? '—')) ?> s</dd>
        <dt>Upload max</dt><dd class="mono"><?= e($server['upload_max_filesize'] ?? '—') ?> <span class="muted small">(POST <?= e($server['post_max_size'] ?? '—') ?>)</span></dd>
        <dt>Sauvegardes</dt><dd class="small">
          mysqldump <?= !empty($server['mysqldump_available']) ? '<span class="is-ok">oui</span>' : '<span class="muted">non (dump PHP)</span>' ?> ·
          zip <?= !empty($server['zip_available']) ? '<span class="is-ok">oui</span>' : '<span class="is-warn">non</span>' ?>
        </dd>
        <dt>Extensions absentes</dt><dd class="small"><?= $missing ? e(implode(', ', $missing)) : '<span class="muted">aucune</span>' ?></dd>
        <dt>Agent</dt><dd class="small">version <span class="mono"><?= e($site['agent_version'] ?? '?') ?></span> · dernier contact <?= e(ago($site['agent_last_ok_at'])) ?></dd>
      </dl>
    <?php endif; ?>

    <div class="btn-row">
      <a class="btn" href="<?= url('/sites/' . $id . '/agent/download') ?>">Télécharger l'agent</a>
      <form method="post" action="<?= url('/sites/' . $id . '/agent/test') ?>"><?= csrf_field() ?><button type="submit" class="btn-primary">Tester l'agent</button></form>
      <?php if ($installed): ?><a class="btn" href="<?= url('/sites/' . $id . '/errors') ?>">Voir les erreurs PHP</a><?php endif; ?>
      <form method="post" action="<?= url('/sites/' . $id . '/agent/rotate') ?>" data-confirm="Générer une nouvelle clé ? L'agent actuellement installé cessera de répondre jusqu'à son remplacement.">
        <?= csrf_field() ?><button type="submit" class="link-btn">Régénérer la clé</button>
      </form>
    </div>
  </div>
</section>
