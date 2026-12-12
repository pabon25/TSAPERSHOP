<?php
require __DIR__.'/inc.php';
$buyer=currentBuyer();
$items=cartItems($pdo);if(!$items){header('Location: cart.php');exit;}
$paymentMethods=[
 'momo_pay'=>['name'=>'MoMo Pay','details'=>'536580 - MASENGESHO Pacifique'],
 'ekash'=>['name'=>'eKash (MoMo)','details'=>'+250 792 359 800 - MASENGESHO Pacifique'],
];
$subtotal=array_sum(array_map(fn($r)=>$r['price']*$r['qty'],$items));$delivery=DELIVERY_FEE;
if($_SERVER['REQUEST_METHOD']==='POST'){
 $submittedToken=$_POST['csrf_token']??'';
 if(!is_string($submittedToken)||!hash_equals(buyerCsrfToken(),$submittedToken)){http_response_code(400);exit('Invalid form token. Reload the page and try again.');}
 $name=trim($_POST['name']??'');$phone=trim($_POST['phone']??'');$area=$_POST['area']??'';$address=trim($_POST['address']??'');
 $paymentMethod=$_POST['payment_method']??'';
 if(!is_string($paymentMethod)||!isset($paymentMethods[$paymentMethod])){header('Location: checkout.php?err=payment');exit;}
 if($name===''||$phone===''||!in_array($area,['Nyagatare','outside'],true)||$address===''){header('Location: checkout.php?err=details');exit;}
 $deliveryAddress=($area==='Nyagatare'?'Nyagatare':'Outside Nyagatare').' - '.$address;$total=$subtotal+$delivery;
 try{$pdo->beginTransaction();if($buyer){$pdo->prepare('UPDATE buyer_accounts SET full_name=?,phone=? WHERE id=?')->execute([$name,$phone,$buyer['id']]);}$pdo->prepare('INSERT INTO orders(customer,phone,address,total,created_by,buyer_id) VALUES(?,?,?,?,NULL,?)')->execute([$name,$phone,$deliveryAddress,$total,$buyer['id']??null]);$oid=(int)$pdo->lastInsertId();
  foreach($items as $r){$u=$pdo->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');$u->execute([$r['qty'],$r['id'],$r['qty']]);if($u->rowCount()!==1){$pdo->rollBack();header('Location: cart.php?err='.urlencode($r['name_en']));exit;}$pdo->prepare('INSERT INTO order_items(order_id,product_id,category_id,name,price,qty) VALUES(?,?,?,?,?,?)')->execute([$oid,$r['id'],$r['category_id'],$r['name_en'],$r['price'],$r['qty']]);}$pdo->commit();
 }catch(Throwable $x){if($pdo->inTransaction())$pdo->rollBack();http_response_code(500);exit('We could not save your order. Please try again.');}
 $selectedPayment=$paymentMethods[$paymentMethod];$m=t('hello')." #$oid\n";foreach($items as $r)$m.='- '.pname($r).' × '.$r['qty'].' @ '.money($r['price']).' = '.money($r['price']*$r['qty'])."\n";$m.="\n".t('subtotal').': '.money($subtotal)."\n".t('delivery').': '.money($delivery)."\n".t('pay').': '.money($total)."\n".t('paymentMethod').': '.$selectedPayment['name']."\n".$selectedPayment['details']."\n".t('cust').': '.$name."\n".t('tel').': '.$phone."\n".t('addr').': '.$deliveryAddress."\n\n".t('buyerTrackLink').': '.siteBaseUrl().'/buyer.php';$_SESSION['cart']=[];header('Location: https://wa.me/'.WA.'?text='.rawurlencode($m));exit;
}
head(t('complete'));?>
<main class="container checkout-page py-4 py-lg-5">
 <a href="<?=$APP_BASE?>/cart.php" class="checkout-back-link">← <?=e(t('cart'))?></a>
 <div class="checkout-heading"><small><?=e(t('deliveryStep'))?></small><h1 class="section-title mb-2"><?=e(t('complete'))?></h1><p class="text-secondary mb-0"><?=e(t('deliveryPrompt'))?></p><p class="small mt-2 mb-0"><?php if($buyer):?><?=e(t('buyerAccountLinked'))?> <a href="<?=$APP_BASE?>/buyer.php"><?=e(t('buyerDashboard'))?></a><?php else:?><?=e(t('buyerOptionalCheckout'))?> <a href="<?=$APP_BASE?>/buyer.php"><?=e(t('buyerSignIn'))?></a><?php endif?></p></div>
 <?php if(($_GET['err']??'')==='payment'):?><div class="alert alert-warning"><?=e(t('paymentError'))?></div><?php elseif(isset($_GET['err'])):?><div class="alert alert-warning"><?=e(t('detailsError'))?></div><?php endif?>
 <div class="row g-4">
  <section class="col-lg-7">
   <form method="post" class="card card-p checkout-form p-3 p-md-4 vstack gap-3">
    <input type="hidden" name="csrf_token" value="<?=e(buyerCsrfToken())?>">
    <label class="form-label mb-0"><?=e(t('name'))?><input class="form-control mt-1" name="name" required autocomplete="name" value="<?=e($_POST['name']??($buyer['full_name']??''))?>"></label>
    <label class="form-label mb-0"><?=e(t('phone'))?><input class="form-control mt-1" name="phone" required autocomplete="tel" inputmode="tel" value="<?=e($_POST['phone']??($buyer['phone']??''))?>"></label>
    <label class="form-label mb-0"><?=e(t('location'))?><select class="form-select mt-1" name="area" required><option value=""><?=e(t('choose'))?></option><option value="Nyagatare"><?=e(t('Nyagatare'))?></option><option value="outside"><?=e(t('outside'))?></option></select></label>
    <label class="form-label mb-0"><?=e(t('address'))?><textarea class="form-control mt-1" name="address" required rows="3" placeholder="<?=e(t('addressHint'))?>"><?=e($_POST['address']??'')?></textarea></label>
    <fieldset class="checkout-payment border rounded p-3">
     <legend class="float-none w-auto px-1 fs-6 mb-2"><?=e(t('paymentMethod'))?></legend>
     <p class="checkout-payment-note mb-3"><?=e(t('paymentInstructions'))?></p>
     <?php foreach($paymentMethods as $value=>$method):?>
      <label class="checkout-payment-option d-flex align-items-start gap-2 mb-2">
       <input class="form-check-input mt-1" type="radio" name="payment_method" value="<?=e($value)?>" required <?=($_POST['payment_method']??'')===$value?'checked':''?>>
       <span><strong><?=e($method['name'])?></strong><br><span class="small"><?=e($method['details'])?></span></span>
      </label>
     <?php endforeach?>
    </fieldset>
    <button class="btn btn-saf btn-lg w-100" type="submit"><?=e(t('send'))?></button>
   </form>
  </section>
  <aside class="col-lg-5"><div class="card card-p checkout-summary p-3 p-md-4">
   <h2 class="h5 mb-3"><?=e(t('orderSummary'))?></h2>
   <?php foreach($items as $r):?><div class="d-flex justify-content-between gap-3 mb-2"><span><?=e(pname($r))?> × <?=$r['qty']?></span><span class="text-nowrap"><?=money($r['price']*$r['qty'])?></span></div><?php endforeach?>
   <hr><div class="d-flex justify-content-between mb-2"><span><?=e(t('subtotal'))?></span><span><?=money($subtotal)?></span></div>
   <div class="d-flex justify-content-between mb-3"><span><?=e(t('delivery'))?></span><span><?=money($delivery)?></span></div>
   <div class="d-flex justify-content-between fw-bold fs-5"><span><?=e(t('pay'))?></span><span><?=money($subtotal+$delivery)?></span></div>
  </div></aside>
 </div>
</main>
<?php foot();
