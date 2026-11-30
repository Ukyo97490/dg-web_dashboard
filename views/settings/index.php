<?php
/**
 * Réglages.
 * @var array $s @var string $ip @var string $cronCmd @var string $cronAlt @var bool $demo
 */
$on = static fn (?string $v): bool => $v === '1';
$smtpLog = $_SESSION['_smtp_log'] ?? null;
unset($_SESSION['_smtp_log']);
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow">SYSTÈME · <?= e(date_eyebrow()) ?></div>
    <h1>Réglages</h1>
  </div>
</header>

<nav class="subnav" aria-label="Sections des réglages">
  <a href="#email">E-mail des alertes</a><a href="#cron">Tâche cron</a><a href="#surveillance">Surveillance</a><a href="#sauvegardes">Sauvegardes</a><a href="#securite">Sécurité</a><a href="#demo">Démonstration</a><a href="<?= url('/audit') ?>">Journal d'audit →</a>
</nav>

<section class="panel panel-pad" id="email">
  <h2>E-mail des alertes</h2>
  <p class="muted small">Un seul e-mail par passage du cron regroupe les changements. Rappel au maximum une fois par jour tant qu'une alerte n'est pas marquée « traitée ».</p>
  <form class="form" method="post" action="<?= url('/settings/mail') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="alerts_email_enabled" value="1"<?= $on($s['alerts_email_enabled']) ? ' checked' : '' ?>> Envoyer les alertes par e-mail</label>
    <div class="row2">
      <div class="field"><label for="alert_email">Destinataire des alertes</label><input class="input" type="email" id="alert_email" name="alert_email" value="<?= e($s['alert_email']) ?>"></div>
      <div class="field"><label for="mail_from">Adresse d'expédition</label><input class="input" type="email" id="mail_from" name="mail_from" value="<?= e($s['mail_from']) ?>"></div>
      <div class="field"><label for="mail_from_name">Nom d'expéditeur</label><input class="input" id="mail_from_name" name="mail_from_name" value="<?= e($s['mail_from_name']) ?>"></div>
    </div>
    <div class="row2">
      <div class="field"><label for="smtp_host">Serveur SMTP</label><input class="input" id="smtp_host" name="smtp_host" value="<?= e($s['smtp_host']) ?>"></div>
      <div class="field"><label for="smtp_port">Port</label><input class="input" id="smtp_port" name="smtp_port" inputmode="numeric" value="<?= e($s['smtp_port']) ?>"></div>
      <div class="field">
        <label for="smtp_encryption">Chiffrement</label>
        <select class="input" id="smtp_encryption" name="smtp_encryption">
          <?php foreach (['ssl' => 'SSL/TLS (port 465)', 'tls' => 'STARTTLS (port 587)', 'none' => 'Aucun (déconseillé)'] as $k => $label): ?>
            <option value="<?= $k ?>"<?= $s['smtp_encryption'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row2">
      <div class="field"><label for="smtp_user">Identifiant SMTP</label><input class="input" id="smtp_user" name="smtp_user" autocomplete="off" value="<?= e($s['smtp_user']) ?>"></div>
      <div class="field">
        <label for="smtp_password">Mot de passe SMTP</label>
        <input class="input" type="password" id="smtp_password" name="smtp_password" autocomplete="new-password" placeholder="<?= $s['smtp_password_set'] ? '•••••••• (enregistré, laisser vide pour le garder)' : 'Mot de passe de la boîte mail' ?>">
        <span class="hint">Stocké chiffré en base.<?= $s['smtp_password_set'] ? '' : ' Aucun mot de passe enregistré pour l\'instant.' ?></span>
        <?php if ($s['smtp_password_set']): ?><label class="check small"><input type="checkbox" name="smtp_password_clear" value="1"> Effacer le mot de passe enregistré</label><?php endif; ?>
      </div>
    </div>
    <label class="check"><input type="checkbox" name="smtp_verify_peer" value="1"<?= $s['smtp_verify_peer'] !== '0' ? ' checked' : '' ?>> Vérifier le certificat du serveur mail (recommandé)</label>
    <div class="form-actions">
      <button type="submit" class="btn-primary">Enregistrer</button>
    </div>
  </form>
  <form method="post" action="<?= url('/settings/mail/test') ?>" class="inline-form">
    <?= csrf_field() ?>
    <button type="submit" class="btn">Envoyer un e-mail de test</button>
    <span class="muted small">à <?= e($s['alert_email'] ?: '(aucun destinataire)') ?>, avec les réglages enregistrés</span>
  </form>
  <?php if ($smtpLog): ?>
    <details class="smtp-log" open><summary>Dialogue avec le serveur SMTP</summary><pre><?= e(implode("\n", $smtpLog)) ?></pre></details>
  <?php endif; ?>
</section>

<section class="panel panel-pad" id="cron">
  <h2>Tâche cron</h2>
  <p class="muted small">Dans cPanel &gt; Tâches cron, choisissez « Une fois toutes les cinq minutes (*/5 * * * *) » et collez la commande :</p>
  <pre class="code-block"><?= e($cronCmd) ?></pre>
  <p class="muted small">Si le journal indique une version de PHP trop ancienne, utilisez cette variante (PHP 8.3) :</p>
  <pre class="code-block"><?= e($cronAlt) ?></pre>
  <p class="small">Dernier passage : <strong class="mono"><?= $s['cron_last_run'] ? e(fr_datetime($s['cron_last_run']) . ' (' . ago($s['cron_last_run']) . ')') : 'jamais' ?></strong></p>
</section>

<section class="panel panel-pad" id="surveillance">
  <h2>Surveillance</h2>
  <form class="form" method="post" action="<?= url('/settings/monitoring') ?>">
    <?= csrf_field() ?>
    <div class="row2">
      <div class="field">
        <label for="retention_days">Conservation des relevés (jours)</label>
        <input class="input" type="number" min="7" max="730" id="retention_days" name="retention_days" value="<?= e($s['retention_days'] ?? '90') ?>">
        <span class="hint">Les relevés plus anciens sont supprimés chaque nuit.</span>
      </div>
      <div class="field">
        <label for="php_min_version">PHP obsolète en dessous de</label>
        <input class="input" id="php_min_version" name="php_min_version" value="<?= e($s['php_min_version'] ?? '8.2') ?>">
        <span class="hint">Format : 8.2. Une alerte est levée pour les sites en dessous.</span>
      </div>
    </div>
    <label class="check"><input type="checkbox" name="thumbnails_enabled" value="1"<?= ($s['thumbnails_enabled'] ?? '1') !== '0' ? ' checked' : '' ?>>
      <span>Miniatures automatiques des sites<br><span class="hint">Capture hebdomadaire demandée au service Microlink (seule l'URL publique du site lui est transmise), puis stockée sur votre serveur.</span></span></label>
    <div class="form-actions"><button type="submit" class="btn-primary">Enregistrer</button></div>
  </form>
</section>

<section class="panel panel-pad" id="sauvegardes">
  <h2>Sauvegardes</h2>
  <p class="muted small">Planification : quotidienne à partir de 2 h (celle du dimanche compte comme hebdomadaire), hebdomadaire le dimanche à partir de 3 h.
     Nombre de sauvegardes conservées par site :</p>
  <form class="form" method="post" action="<?= url('/settings/backups') ?>">
    <?= csrf_field() ?>
    <div class="row2">
      <div class="field"><label for="retention_daily">Quotidiennes</label><input class="input" type="number" min="1" max="60" id="retention_daily" name="retention_daily" value="<?= e($s['retention_daily'] ?? '7') ?>"></div>
      <div class="field"><label for="retention_weekly">Hebdomadaires</label><input class="input" type="number" min="1" max="52" id="retention_weekly" name="retention_weekly" value="<?= e($s['retention_weekly'] ?? '4') ?>"></div>
      <div class="field"><label for="retention_manual">Manuelles</label><input class="input" type="number" min="1" max="50" id="retention_manual" name="retention_manual" value="<?= e($s['retention_manual'] ?? '3') ?>"></div>
      <div class="field">
        <label for="backup_part_mb">Taille max. d'une partie (Mo)</label>
        <input class="input" type="number" min="10" max="500" id="backup_part_mb" name="backup_part_mb" value="<?= e($s['backup_part_mb'] ?? '50') ?>">
        <span class="hint">Les fichiers du site sont archivés en plusieurs zip de cette taille, pour rester sous les limites du mutualisé.</span>
      </div>
    </div>
    <div class="form-actions"><button type="submit" class="btn-primary">Enregistrer</button></div>
  </form>
</section>

<section class="panel panel-pad" id="securite">
  <h2>Sécurité</h2>
  <form class="form" method="post" action="<?= url('/settings/security') ?>">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="ip_whitelist_enabled" value="1"<?= $on($s['ip_whitelist_enabled']) ? ' checked' : '' ?>> N'autoriser l'accès au dashboard que depuis ces adresses IP</label>
    <div class="field">
      <label for="ip_whitelist">Adresses autorisées (une par ligne, plages CIDR acceptées)</label>
      <textarea class="input mono" id="ip_whitelist" name="ip_whitelist" rows="4" placeholder="ex. 203.0.113.42&#10;2a01:cb00::/32"><?= e($s['ip_whitelist']) ?></textarea>
      <span class="hint">Votre adresse actuelle : <span class="mono"><?= e($ip) ?></span>. En cas de blocage, créez le fichier vide config/ip-whitelist.off par FTP.</span>
    </div>
    <div class="field">
      <label for="admin_ip">IP autorisée pendant les maintenances des sites</label>
      <input class="input mono" id="admin_ip" name="admin_ip" value="<?= e($s['admin_ip'] ?? '') ?>" placeholder="<?= e($ip) ?>">
      <span class="hint">Écrite dans chaque agent généré : cette adresse voit le site normalement pendant une maintenance. Vide = votre adresse au moment du téléchargement. Plusieurs adresses : séparez-les par des virgules.</span>
    </div>
    <div class="form-actions"><button type="submit" class="btn-primary">Enregistrer</button></div>
  </form>
</section>

<section class="panel panel-pad" id="demo">
  <h2>Données de démonstration</h2>
  <p class="muted small">Six sites fictifs avec historique et alertes, pour voir l'interface remplie. Ils ne sont jamais contrôlés et se retirent sans toucher à vos vrais sites.</p>
  <form method="post" action="<?= url($demo ? '/demo/disable' : '/demo/enable') ?>"<?= $demo ? ' data-confirm="Supprimer toutes les données de démonstration ?"' : '' ?>>
    <?= csrf_field() ?>
    <button type="submit" class="btn"><?= $demo ? 'Retirer la démo' : 'Activer la démo' ?></button>
  </form>
</section>
