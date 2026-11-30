<?php /** Lignes du tableau « Mes sites ». @var array $rows */ use App\Core\View; ?>
<?php foreach ($rows as $r): View::partial('site-row', $r); endforeach; ?>
<tr class="no-result" data-empty hidden><td colspan="7" class="empty">Aucun site ne correspond.</td></tr>
