<?php
require __DIR__.'/inc.php';
head(t('guide'), t('guideIntro'));
$steps = [
    ['guideStep1Title', 'guideStep1'],
    ['guideStep2Title', 'guideStep2'],
    ['guideStep3Title', 'guideStep3'],
    ['guideStep4Title', 'guideStep4'],
];
?>
<header class="guide-hero">
 <div class="container">
  <p class="text-uppercase small fw-semibold mb-2"><?=e(t('guide'))?> · TSAPER SHOP</p>
  <h1 class="mb-3"><?=e(t('guideTitle'))?></h1>
  <p class="lead mb-4"><?=e(t('guideIntro'))?></p>
  <a class="btn btn-saf px-4" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('guideCta'))?> <span aria-hidden="true">→</span></a>
 </div>
</header>
<main class="container py-5">
 <div class="row g-3 g-lg-4">
  <?php foreach($steps as $index=>$step):?>
   <div class="col-sm-6">
    <article class="guide-step">
     <span class="guide-step-number" aria-hidden="true"><?=$index+1?></span>
     <h2><?=e(t($step[0]))?></h2>
     <p><?=e(t($step[1]))?></p>
    </article>
   </div>
  <?php endforeach?>
 </div>
 <aside class="guide-fee d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-4 mt-4">
  <div><strong class="d-block mb-1"><?=e(t('delivery'))?></strong><span><?=e(t('guideFee'))?></span></div>
  <a class="btn btn-outline-dark flex-shrink-0" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('guideBack'))?></a>
 </aside>
</main>
<?php foot();
