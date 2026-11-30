<?php /** Compteurs de la vue d'ensemble. @var array $kpis */ ?>
<div class="kpi"><div class="lbl">Sites suivis</div><div class="val"><?= (int) $kpis['sites'] ?></div></div>
<div class="kpi"><div class="lbl">En ligne</div><div class="val ok"><?= (int) $kpis['online'] ?><small> / <?= (int) $kpis['sites'] ?></small></div></div>
<div class="kpi<?= $kpis['alerts'] > 0 ? ' warn' : '' ?>"><div class="lbl">Alertes ouvertes</div><div class="val"><?= (int) $kpis['alerts'] ?></div></div>
<div class="kpi"><div class="lbl">Sauvegardes à jour</div><div class="val"><?= (int) $kpis['backup_ok'] ?><small> / <?= (int) $kpis['backup_total'] ?></small></div></div>
