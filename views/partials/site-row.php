<?php
/**
 * Une ligne du tableau des sites (vue d'ensemble et page Sites).
 * @var array $site @var array $d (SiteStatus::describe) @var bool $showClient
 */
$showClient ??= false;
?>
<tr data-st="<?= e($d['state']) ?>" data-search="<?= e(mb_strtolower($site['name'] . ' ' . $site['url'] . ' ' . ($site['client_name'] ?? ''))) ?>">
  <td><div class="site-name"><?= e($site['name']) ?><?php if ($site['is_demo']): ?> <span class="tag">démo</span><?php endif; ?></div><div class="site-stack"><?= e($d['stack']) ?></div></td>
  <?php if ($showClient): ?><td><?= e($site['client_name'] ?? '—') ?></td><?php endif; ?>
  <td><span class="badge <?= e($d['state']) ?>"><span class="dot"></span><?= e($d['label']) ?></span></td>
  <td class="num"><?= e($d['response']) ?></td>
  <td class="num<?= $d['ssl_warn'] ? ' is-warn' : '' ?>"><?= e($d['ssl']) ?></td>
  <td<?= $d['backup_warn'] ? ' class="is-warn"' : '' ?>><?= e($d['backup']) ?></td>
  <td class="num<?= $d['php_warn'] ? ' is-warn' : '' ?>"><?= e($d['php']) ?></td>
  <td><a href="<?= url('/sites/' . (int) $site['id']) ?>" class="manage">Gérer →</a></td>
</tr>
