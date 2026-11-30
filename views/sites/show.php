<?php
/**
 * Fiche d'un site (version de base ; graphiques et actions agent aux étapes 4 à 7).
 * @var array $site @var array $d @var array $alerts @var array $backups @var ?array $server
 * @var ?array $lastRun @var array $pendingRuns
 * @var string $period @var array $series @var array $summary @var array $incidents
 */
use App\Core\View;
use App\Models\Site;

$archived = $site['archived_at'] !== null;
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow"><a href="<?= url('/sites') ?>">← SITES</a></div>
    <h1><?= e($site['name']) ?></h1>
    <div class="head-sub">
      <span class="badge <?= e($d['state']) ?>"><span class="dot"></span><?= e($d['label']) ?></span>
      <a href="<?= e($site['url']) ?>" target="_blank" rel="noopener noreferrer" class="mono small"><?= e($site['url']) ?></a>
      <?php if ($site['is_demo']): ?><span class="tag">démo</span><?php endif; ?>
      <?php if ($archived): ?><span class="tag">archivé le <?= e(fr_date($site['archived_at'])) ?></span><?php endif; ?>
    </div>
  </div>
  <a class="btn" href="<?= url('/sites/' . (int) $site['id'] . '/edit') ?>">Modifier</a>
</header>

<?php if ($d['warnings']): ?>
  <div class="flash warn"><span class="dot"></span><span><?= e(implode(' · ', $d['warnings'])) ?></span></div>
<?php endif; ?>

<section class="kpis" aria-label="État du site">
  <div class="kpi"><div class="lbl">Temps de réponse</div><div class="val"><?= e($d['response']) ?></div></div>
  <div class="kpi<?= $d['ssl_warn'] ? ' warn' : '' ?>"><div class="lbl">Certificat SSL</div><div class="val"><?= e($d['ssl']) ?></div></div>
  <div class="kpi<?= $d['domain_warn'] ? ' warn' : '' ?>"><div class="lbl">Nom de domaine</div><div class="val"><?= e($d['domain']) ?></div></div>
  <div class="kpi<?= $d['php_warn'] ? ' warn' : '' ?>"><div class="lbl">PHP</div><div class="val"><?= e($d['php']) ?></div></div>
</section>

<div class="cols">
  <div class="sites stack-col">
    <?php View::partial('stats-panel', ['site' => $site, 'period' => $period, 'series' => $series, 'summary' => $summary, 'incidents' => $incidents]); ?>

    <section class="panel">
      <div class="panel-head"><h2>Informations</h2></div>
      <dl class="info">
        <dt>Client</dt><dd><?= e($site['client_name'] ?? '—') ?></dd>
        <dt>Stack</dt><dd><?= e(Site::stackLabel($site)) ?><?php if ($site['cms_version']): ?> <span class="mono small muted"><?= e($site['cms_version']) ?></span><?php endif; ?></dd>
        <dt>Hébergeur</dt><dd><?= e($site['host'] ?: '—') ?></dd>
        <dt>URL de l'agent</dt><dd class="mono small"><?= e($site['agent_url'] ?: '—') ?></dd>
        <dt>Sauvegardes</dt><dd><?= e(Site::BACKUP_FREQUENCIES[$site['backup_frequency']] ?? '—') ?><?= $site['backup_frequency'] !== 'none' ? ' · ' . e(Site::BACKUP_SCOPES[$site['backup_scope']] ?? '') : '' ?></dd>
        <dt>Certificat SSL</dt><dd><?= $site['ssl_expires_at'] ? e('Expire le ' . fr_date($site['ssl_expires_at'])) . ($site['ssl_issuer'] ? ' · ' . e($site['ssl_issuer']) : '') : '—' ?></dd>
        <dt>Nom de domaine</dt><dd><?= $site['domain_expires_at'] ? e('Expire le ' . fr_date($site['domain_expires_at'])) : '—' ?><?php if ($site['domain_error']): ?> <span class="muted small">(<?= e($site['domain_error']) ?>)</span><?php endif; ?></dd>
        <dt>Dernier contrôle</dt><dd><?= e($site['last_check_at'] ? fr_datetime($site['last_check_at']) . ' (' . ago($site['last_check_at']) . ')' : 'jamais') ?></dd>
        <?php if ($site['last_error']): ?><dt>Dernière erreur</dt><dd class="is-down"><?= e($site['last_error']) ?></dd><?php endif; ?>
        <dt>Ajouté le</dt><dd><?= e(fr_date($site['created_at'])) ?></dd>
      </dl>
      <?php if (trim((string) $site['notes']) !== ''): ?>
        <div class="notes"><?= nl2br(e($site['notes'])) ?></div>
      <?php endif; ?>
    </section>

    <?php if (!$site['is_demo']) {
        View::partial('agent-panel', ['site' => $site, 'server' => $server]);
        View::partial('integrity-panel', ['site' => $site, 'lastRun' => $lastRun, 'pendingRuns' => $pendingRuns]);
    } ?>

    <section class="panel" id="sauvegardes">
      <div class="panel-head">
        <h2>Sauvegardes</h2>
        <?php if (!$site['is_demo'] && \App\Services\SiteStatus::backupCapable($site)): ?>
          <form method="post" action="<?= url('/sites/' . (int) $site['id'] . '/backup') ?>"
                data-confirm="Lancer maintenant une sauvegarde (<?= e(mb_strtolower(Site::BACKUP_SCOPES[$site['backup_scope']] ?? '')) ?>) ?">
            <?= csrf_field() ?><button type="submit" class="btn-primary btn-sm">Sauvegarder maintenant</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if (!$site['is_demo'] && !\App\Services\SiteStatus::backupCapable($site)): ?>
        <div class="empty small">Les sauvegardes nécessitent l'agent connecté, en HTTPS (voir la section Agent).</div>
      <?php elseif (!$backups): ?>
        <div class="empty small">Aucune sauvegarde pour l'instant.<?= $site['backup_frequency'] !== 'none' ? ' La première aura lieu cette nuit.' : '' ?></div>
      <?php else: ?>
        <?php View::partial('backup-table', ['backups' => $backups, 'back' => '/sites/' . (int) $site['id'] . '#sauvegardes']); ?>
      <?php endif; ?>
      <div class="foot"><?= e(Site::BACKUP_FREQUENCIES[$site['backup_frequency']] ?? '') ?><?= $site['backup_frequency'] !== 'none' ? ' · ' . e(Site::BACKUP_SCOPES[$site['backup_scope']] ?? '') : '' ?> · <a href="<?= url('/backups?site=' . (int) $site['id']) ?>">tout l'historique →</a></div>
    </section>
  </div>

  <aside class="aside">
    <section class="panel" aria-label="Actions rapides">
      <h2>Actions</h2>
      <a class="side-thumb" href="<?= e($site['url']) ?>" target="_blank" rel="noopener noreferrer" title="Ouvrir le site"><?php View::partial('site-thumb', ['site' => $site]); ?></a>
      <?php if (!$site['is_demo']): ?>
        <form method="post" action="<?= url('/sites/' . (int) $site['id'] . '/thumb') ?>" class="action-form">
          <?= csrf_field() ?>
          <button type="submit" class="link-btn" data-thumb-refresh="<?= url('/sites/' . (int) $site['id'] . '/thumb/auto') ?>">Actualiser la miniature</button>
          <?php if ($site['thumb_error'] && !\App\Services\Thumbnailer::exists($site)): ?><span class="muted small"> · <?= e($site['thumb_error']) ?></span><?php endif; ?>
        </form>
      <?php endif; ?>
      <?php if (!$site['is_demo'] && !$archived): ?>
        <form method="post" action="<?= url('/sites/' . (int) $site['id'] . '/check') ?>" class="action-form">
          <?= csrf_field() ?>
          <button type="submit" class="btn-primary btn-block">Contrôler maintenant</button>
        </form>
      <?php endif; ?>
      <?php if (!$site['is_demo'] && $site['agent_last_ok_at']): $sid = (int) $site['id']; ?>
        <div class="action-group">
          <?php if ($site['maintenance_on']): ?>
            <form method="post" action="<?= url('/sites/' . $sid . '/maintenance/off') ?>" data-confirm="Désactiver la maintenance et rouvrir le site à tous ?">
              <?= csrf_field() ?><button type="submit" class="btn btn-block btn-warn">Désactiver la maintenance</button>
            </form>
            <p class="muted small">En maintenance depuis <?= e(ago($site['maintenance_since'])) ?>. Votre IP voit le site normalement.</p>
          <?php else: ?>
            <details class="maint-form">
              <summary class="btn btn-block">Mode maintenance…</summary>
              <form class="form" method="post" action="<?= url('/sites/' . $sid . '/maintenance/on') ?>" data-confirm="Activer la maintenance ? Les visiteurs verront une page « Maintenance en cours » (code 503).">
                <?= csrf_field() ?>
                <div class="field">
                  <label for="maint-msg">Message affiché aux visiteurs (facultatif)</label>
                  <textarea class="input" id="maint-msg" name="message" maxlength="500" rows="3" placeholder="Le site fait l'objet d'une maintenance. Il sera de retour très bientôt."></textarea>
                  <span class="hint">Votre adresse IP actuelle (<?= e(client_ip()) ?>) gardera l'accès normal au site.</span>
                </div>
                <button type="submit" class="btn-primary btn-block">Activer la maintenance</button>
              </form>
            </details>
          <?php endif; ?>
          <form method="post" action="<?= url('/sites/' . $sid . '/cache') ?>" data-confirm="Vider les caches du site (Laravel, WordPress, dossier cache/, OPcache) ?">
            <?= csrf_field() ?><button type="submit" class="btn btn-block">Vider le cache</button>
          </form>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= url('/sites/' . (int) $site['id'] . '/archive') ?>"
            data-confirm="<?= $archived ? 'Réactiver ce site ?' : 'Archiver ce site ? Il ne sera plus contrôlé.' ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-block"><?= $archived ? 'Réactiver le site' : 'Archiver le site' ?></button>
      </form>
    </section>

    <section class="panel" aria-label="Alertes du site">
      <h2>Alertes</h2>
      <?php View::partial('overview-alerts', ['alerts' => $alerts]); ?>
      <p class="small"><a href="<?= url('/audit?site=' . (int) $site['id']) ?>">Journal des actions sur ce site →</a></p>
    </section>

    <section class="panel danger-zone" aria-label="Suppression">
      <h2>Supprimer</h2>
      <p class="muted small">Supprime le site et tout son historique (relevés, alertes, sauvegardes en base). Irréversible.</p>
      <form class="form" method="post" action="<?= url('/sites/' . (int) $site['id'] . '/delete') ?>"
            data-confirm="Supprimer définitivement « <?= e($site['name']) ?> » ?">
        <?= csrf_field() ?>
        <div class="field">
          <label for="confirm_name">Tapez « <?= e($site['name']) ?> » pour confirmer</label>
          <input class="input" id="confirm_name" name="confirm_name" required autocomplete="off">
        </div>
        <button type="submit" class="btn-danger btn-block">Supprimer définitivement</button>
      </form>
    </section>
  </aside>
</div>
