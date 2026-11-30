<?php $list = flashes(); if ($list): ?>
<div class="flashes" role="status">
  <?php foreach ($list as $f): ?>
    <div class="flash <?= e($f['type']) ?>"><span class="dot"></span><span><?= e($f['message']) ?></span></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
