<?php
require __DIR__.'/inc.php';
$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$productId || $productId < 1) {
    http_response_code(404);
    head(t('shop'));
    ?><main class="container py-5 text-center"><h1 class="section-title"><?=e(t('none'))?></h1><a class="btn btn-saf mt-3" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('back'))?></a></main><?php
    foot();
    exit;
}
$statement = $pdo->prepare('SELECT p.*,c.name_en category_en,c.name_rw category_rw FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id=?');
$statement->execute([$productId]);
$product = $statement->fetch();
if (!$product) {
    http_response_code(404);
    head(t('shop'));
    ?><main class="container py-5 text-center"><h1 class="section-title"><?=e(t('none'))?></h1><a class="btn btn-saf mt-3" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('back'))?></a></main><?php
    foot();
    exit;
}
$images = productPhotos($pdo, (int)$product['id'], $product['image']);
$imageUrl = static fn(string $image): string => $APP_BASE.'/uploads/'.rawurlencode($image);
$returnUrl = cartReturnUrl($_SERVER['REQUEST_URI'] ?? ($APP_BASE.'/product.php?id='.$productId));
$categoryName = $L === 'rw' && !empty($product['category_rw']) ? $product['category_rw'] : ($product['category_en'] ?? '');
$description = $L === 'rw' && !empty($product['description_rw']) ? $product['description_rw'] : ($product['description'] ?? '');
$productDescription = trim(preg_replace('/\s+/', ' ', strip_tags((string)$description)));
head(
    pname($product),
    $productDescription !== '' ? $productDescription : 'Shop '.pname($product).' at TSAPER SHOP in NYAGATARE, Rwanda.',
    substr(productUrl($product), strlen($APP_BASE))
);
?>
<main class="container py-4 py-lg-5">
 <a href="<?=$APP_BASE?>/index.php#collection" class="text-decoration-none small">← <?=e(t('back'))?></a>
 <article class="row g-4 g-lg-5 mt-1 align-items-start">
  <section class="col-lg-7" aria-label="<?=e(t('gallery'))?>">
   <?php if($images):?>
    <div class="product-detail-gallery">
     <img class="product-detail-main" id="productMainImage" src="<?=e($imageUrl($images[0]))?>" alt="<?=e(pname($product))?>">
     <div class="product-detail-thumbnails" role="group" aria-label="<?=e(t('gallery'))?>">
      <?php foreach($images as $index=>$image):?>
       <button type="button" class="product-thumbnail" data-image-src="<?=e($imageUrl($image))?>" data-image-alt="<?=e(pname($product).' '.($index+1))?>" aria-label="<?=e(t('photos'))?> <?=$index+1?>" aria-pressed="<?=$index===0?'true':'false'?>">
        <img src="<?=e($imageUrl($image))?>" alt="" loading="lazy">
       </button>
      <?php endforeach?>
     </div>
    </div>
   <?php else:?>
    <div class="product-detail-gallery"><div class="product-detail-empty product-detail-main text-secondary"><?=e(t('gallery'))?></div></div>
   <?php endif?>
  </section>
  <section class="col-lg-5">
   <?php if($categoryName!==''):?><p class="small text-uppercase text-secondary mb-2"><?=e($categoryName)?></p><?php endif?>
   <h1 class="section-title mb-3"><?=e(pname($product))?></h1>
   <p class="h3 fw-bold mb-3"><?=money($product['price'])?></p>
   <p class="mb-4"><?=nl2br(e($description ?: t('details')))?></p>
   <p class="<?=$product['stock']>0?'text-success':'text-danger'?> fw-semibold mb-4"><?=e($product['stock']>0?t('stock'):t('outOfStock'))?><?php if($product['stock']>0):?> · <?=$product['stock']?> <?=e(t('left'))?><?php endif?></p>
   <?php if($product['stock']>0):?>
    <form method="post" action="<?=$APP_BASE?>/cart.php" class="d-grid gap-2">
     <input type="hidden" name="a" value="add">
     <input type="hidden" name="id" value="<?=$product['id']?>">
     <input type="hidden" name="return" value="<?=e($returnUrl)?>">
     <label class="form-label"><?=e(t('qty'))?><input class="form-control mt-1" type="number" name="qty" value="1" min="1" max="<?=$product['stock']?>" required></label>
     <button class="btn btn-saf btn-lg" name="intent" value="cart"><?=e(t('add'))?></button>
     <button class="btn btn-outline-dark btn-lg" name="intent" value="order"><?=e(t('orderNow'))?></button>
    </form>
   <?php endif?>
   <?php if($images):?><p class="small text-secondary mt-3 mb-0"><?=e(t('photos'))?>: <?=count($images)?></p><?php endif?>
  </section>
 </article>
</main>
<script>
document.querySelectorAll('.product-thumbnail').forEach(function (thumbnail) {
    thumbnail.addEventListener('click', function () {
        var mainImage = document.getElementById('productMainImage');
        if (!mainImage) return;
        mainImage.src = thumbnail.dataset.imageSrc || '';
        mainImage.alt = thumbnail.dataset.imageAlt || '';
        document.querySelectorAll('.product-thumbnail').forEach(function (item) {
            item.setAttribute('aria-pressed', item === thumbnail ? 'true' : 'false');
        });
    });
});
</script>
<?php foot();
