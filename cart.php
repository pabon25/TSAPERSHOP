<?php
require __DIR__.'/inc.php';
if(!isset($_SESSION['cart']))$_SESSION['cart']=[];$c=&$_SESSION['cart'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=$_POST['a']??'';$id=(int)($_POST['id']??0);$s=$pdo->prepare('SELECT stock FROM products WHERE id=?');$s->execute([$id]);$stock=$s->fetchColumn();$n=null;
 if($stock!==false){$stock=(int)$stock;if($a==='add')$n=min($stock,($c[$id]??0)+max(1,(int)($_POST['qty']??1)));if($a==='set')$n=min($stock,max(0,(int)($_POST['qty']??1)));if($a==='del')$n=0;}
 if($n!==null){if($n>0)$c[$id]=$n;else unset($c[$id]);}
 $target=is_string($_POST['return']??null)?$_POST['return']:'';$parts=$target!==''?parse_url($target):false;$base=rtrim($APP_BASE,'/');
 $isLocal=$target!==''&&str_starts_with($target,'/')&&!str_starts_with($target,'//')&&!str_contains($target,'\\')&&!preg_match('/[\x00-\x1F\x7F]/',$target)&&is_array($parts)&&!isset($parts['scheme'])&&!isset($parts['host'])&&isset($parts['path']);
 if($isLocal&&$base!=='')$isLocal=$parts['path']===$base||str_starts_with($parts['path'],$base.'/');
 if(!$isLocal)$target=$APP_BASE.($a==='add'?'/index.php':'/cart.php');
 if(($_POST['intent']??'')==='order'&&!empty($c))$target=$APP_BASE.'/checkout.php';
 header('Location: '.$target);exit;
}
$items=cartItems($pdo);$subtotal=array_sum(array_map(fn($r)=>$r['price']*$r['qty'],$items));head(t('cart'));?>
<main class="container cart-page py-4 py-lg-5">
 <div class="d-flex justify-content-between align-items-center mb-4">
  <div><small class="text-secondary text-uppercase">TSAPER SHOP</small><h1 class="section-title mb-0"><?=e(t('cart'))?></h1></div>
  <a href="<?=$APP_BASE?>/index.php#collection" class="btn btn-outline-dark"><?=e(t('continue'))?></a>
 </div>
 <?php if(isset($_GET['err'])):?><div class="alert alert-warning"><?=($_GET['err']==='details'?e(t('detailsError')):e(t('stockerr').$_GET['err']))?></div><?php endif?>
 <?php if(!$items):?>
  <div class="card card-p cart-empty-state p-5 text-center"><p class="text-secondary mb-3"><?=e(t('empty'))?></p><a class="btn btn-saf align-self-center" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('continue'))?></a></div>
 <?php else:?>
  <div class="row g-4">
   <section class="col-lg-8">
    <div class="card card-p cart-items-card p-3 p-md-4">
     <div class="d-flex justify-content-between border-bottom pb-3 mb-2 fw-semibold"><span><?=e(t('yourItems'))?></span><span><?=array_sum(array_column($items,'qty'))?> <?=e(t('items'))?></span></div>
     <?php foreach($items as $r):?>
      <div class="cart-item-row d-flex align-items-center gap-3 py-3 border-bottom flex-wrap">
       <?php if(!empty($r['image'])):?><img class="cart-item-image" src="<?=$APP_BASE?>/uploads/<?=e($r['image'])?>" alt="<?=e(pname($r))?>" loading="lazy"><?php else:?><div class="cart-item-image cart-item-placeholder" aria-hidden="true">R</div><?php endif?>
       <div class="cart-item-details flex-grow-1"><div class="fw-semibold"><?=e(pname($r))?></div><small class="text-secondary"><?=money($r['price'])?> <?=e(t('each'))?></small></div>
       <form method="post" class="cart-quantity-form d-flex align-items-center gap-2"><input type="hidden" name="a" value="set"><input type="hidden" name="id" value="<?=$r['id']?>"><input type="hidden" name="return" value="<?=e(cartReturnUrl($APP_BASE.'/cart.php'))?>"><input type="number" name="qty" value="<?=$r['qty']?>" min="1" max="<?=$r['stock']?>" class="form-control" aria-label="<?=e(t('qty'))?>"><button class="btn btn-outline-dark btn-sm"><?=e(t('update'))?></button></form>
       <b class="cart-item-total text-nowrap"><?=money($r['price']*$r['qty'])?></b>
       <form method="post"><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?=$r['id']?>"><input type="hidden" name="return" value="<?=e(cartReturnUrl($APP_BASE.'/cart.php'))?>"><button class="btn btn-link text-danger"><?=e(t('remove'))?></button></form>
      </div>
     <?php endforeach?>
    </div>
   </section>
   <aside class="col-lg-4"><div class="card card-p cart-summary-card p-3 p-md-4">
    <h2 class="h5 mb-3"><?=e(t('orderSummary'))?></h2>
    <div class="d-flex justify-content-between mb-2"><span><?=e(t('subtotal'))?></span><span><?=money($subtotal)?></span></div>
    <div class="d-flex justify-content-between mb-3"><span><?=e(t('delivery'))?></span><span><?=money(DELIVERY_FEE)?></span></div>
    <hr><div class="d-flex justify-content-between fs-5 fw-bold mb-3"><span><?=e(t('pay'))?></span><span><?=money($subtotal+DELIVERY_FEE)?></span></div>
    <a class="btn btn-saf btn-lg w-100" href="<?=$APP_BASE?>/checkout.php"><?=e(t('complete'))?></a>
    <a class="btn btn-outline-dark btn-lg w-100 cart-continue-button" href="<?=$APP_BASE?>/index.php#collection"><?=e(t('continue'))?></a>
    <small class="text-secondary mt-3"><?=e(t('transportNote'))?></small>
   </div></aside>
  </div>
 <?php endif?>
</main>
<?php foot();
