<?php
/**
 * Formulaire d'ajout / modification d'un site.
 * @var array $v valeurs @var ?array $site @var array $errors @var array $clients
 */
use App\Models\Site;

$val = static fn (string $k, string $d = ''): string => (string) ($v[$k] ?? $d);
$err = static fn (string $k): string => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$back = $site ? '/sites/' . (int) $site['id'] : '/sites';
$action = $site ? url('/sites/' . (int) $site['id']) : url('/sites');
?>
<header class="head">
  <div class="head-titles">
    <div class="eyebrow"><a href="<?= url($back) ?>">← <?= $site ? e(mb_strtoupper($site['name'])) : 'SITES' ?></a></div>
    <h1><?= $site ? 'Modifier le site' : 'Ajouter un site' ?></h1>
  </div>
</header>

<?php if ($errors): ?>
  <div class="flash error" role="alert"><span class="dot"></span><span>Le formulaire contient des erreurs : corrigez les champs signalés.</span></div>
<?php endif; ?>

<form class="panel panel-pad form form-narrow" method="post" action="<?= $action ?>" novalidate>
  <?= csrf_field() ?>
  <h2>Identité</h2>
  <div class="row2">
    <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>">
      <label for="name">Nom du site *</label>
      <input class="input" id="name" name="name" required maxlength="120" value="<?= e($val('name')) ?>">
      <?= $err('name') ?>
    </div>
    <div class="field">
      <label for="client">Client</label>
      <input class="input" id="client" name="client" maxlength="120" list="clients-list" value="<?= e($val('client')) ?>">
      <datalist id="clients-list"><?php foreach ($clients as $c): ?><option value="<?= e($c['name']) ?>"><?php endforeach; ?></datalist>
      <span class="hint">Un client existant, ou un nouveau nom : il sera créé.</span>
    </div>
  </div>
  <div class="field<?= isset($errors['url']) ? ' has-error' : '' ?>">
    <label for="url">URL du site *</label>
    <input class="input" type="url" id="url" name="url" required maxlength="255" placeholder="https://www.exemple.re" value="<?= e($val('url')) ?>">
    <?= $err('url') ?>
  </div>
  <div class="row2">
    <div class="field<?= isset($errors['stack']) ? ' has-error' : '' ?>">
      <label for="stack">Stack</label>
      <select class="input" id="stack" name="stack">
        <?php foreach (Site::STACKS as $k => $label): ?><option value="<?= e($k) ?>"<?= $val('stack') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
      <?= $err('stack') ?>
    </div>
    <div class="field">
      <label for="stack_detail">Précision</label>
      <input class="input" id="stack_detail" name="stack_detail" maxlength="60" placeholder="ex. Stripe, WooCommerce" value="<?= e($val('stack_detail')) ?>">
    </div>
    <div class="field">
      <label for="host">Hébergeur</label>
      <input class="input" id="host" name="host" maxlength="80" value="<?= e($val('host')) ?>">
    </div>
  </div>

  <h2>Agent</h2>
  <div class="field<?= isset($errors['agent_url']) ? ' has-error' : '' ?>">
    <label for="agent_url">URL de l'agent</label>
    <input class="input" type="url" id="agent_url" name="agent_url" maxlength="255" placeholder="Laisser vide : URL du site + /dgagent.php" value="<?= e($val('agent_url')) ?>">
    <span class="hint">Pour Laravel, l'agent se place dans public/ : l'URL reste celle du site + /dgagent.php.
      Sans SSL (http://), l'agent fonctionne mais les échanges circulent en clair et les sauvegardes sont désactivées.</span>
    <?= $err('agent_url') ?>
  </div>
  <div class="agent-gen">
    <?php if ($site): ?>
      <a class="btn" href="<?= url('/sites/' . (int) $site['id'] . '/agent/download') ?>" download>Télécharger dgagent.php</a>
      <span class="hint">Fichier configuré avec la clé de ce site.</span>
    <?php else: ?>
      <input type="hidden" name="agent_token" value="<?= e($val('agent_token')) ?>">
      <button type="button" class="btn" data-agent-generate="<?= url('/sites/agent/pending') ?>" data-token="<?= e($val('agent_token')) ?>">Générer dgagent.php</button>
      <span class="hint" data-agent-status aria-live="polite">Une clé est réservée pour ce site : l'agent téléchargé fonctionnera dès que vous aurez cliqué sur « Ajouter le site ».</span>
    <?php endif; ?>
  </div>

  <h2>Sauvegardes</h2>
  <?php $noDb = ($v['no_db'] ?? '') === '1' || (isset($v['has_db']) && !(int) $v['has_db']); ?>
  <label class="check"><input type="checkbox" name="no_db" value="1" data-no-db<?= $noDb ? ' checked' : '' ?>>
    Site sans base de données (React, site statique…) : seuls les fichiers sont sauvegardés et aucune base n'est attendue.</label>
  <div class="row2">
    <div class="field">
      <label for="backup_frequency">Fréquence</label>
      <select class="input" id="backup_frequency" name="backup_frequency">
        <?php foreach (Site::BACKUP_FREQUENCIES as $k => $label): ?><option value="<?= e($k) ?>"<?= $val('backup_frequency') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="backup_scope">Contenu</label>
      <select class="input" id="backup_scope" name="backup_scope" data-backup-scope>
        <?php foreach (Site::BACKUP_SCOPES as $k => $label): ?><option value="<?= e($k) ?>"<?= $val('backup_scope') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>

  <h2>Notes</h2>
  <div class="field">
    <label for="notes" class="sr">Notes</label>
    <textarea class="input" id="notes" name="notes" maxlength="5000" placeholder="Accès, particularités, contacts…"><?= e($val('notes')) ?></textarea>
  </div>

  <div class="form-actions">
    <a class="btn" href="<?= url($back) ?>">Annuler</a>
    <button type="submit" class="btn-primary"><?= $site ? 'Enregistrer' : 'Ajouter le site' ?></button>
  </div>
</form>
