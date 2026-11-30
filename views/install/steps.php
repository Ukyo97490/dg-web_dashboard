<?php /** Barre de progression de l'installateur. @var int $stepIndex @var int $stepCount */ ?>
<div class="steps" aria-label="Étape <?= $stepIndex + 1 ?> sur <?= $stepCount ?>">
  <?php for ($i = 0; $i < $stepCount; $i++): ?><span<?= $i <= $stepIndex ? ' class="done"' : '' ?>></span><?php endfor; ?>
</div>
