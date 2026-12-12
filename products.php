<?php
require __DIR__.'/_h.php';
requirePermission('products');
$viewInput = $_GET['view'] ?? 'products';
$view = is_string($viewInput) && in_array($viewInput, ['products','stock','edit'], true) ? $viewInput : 'products';
$cats = $pdo->query('SELECT * FROM categories ORDER BY sort_order,name_en')->fetchAll();
$photoError = '';
$stockError = '';
$stockProductInput = '';
$stockQuantityInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'stock_in') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrfToken(), $submittedToken)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }

    $productInput = $_POST['product_id'] ?? '';
    $stockProductInput = is_scalar($productInput) ? (string)$productInput : '';
    $quantityInput = $_POST['quantity'] ?? '';
    $stockQuantityInput = is_scalar($quantityInput) ? (string)$quantityInput : '';
    $productId = filter_var($stockProductInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $quantity = filter_var($stockQuantityInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);

    if ($productId === false || $quantity === false) {
        $stockError = 'Select a product and enter a valid stock-in quantity greater than zero.';
    } else {
        try {
            $pdo->beginTransaction();
            $productQuery = $pdo->prepare('SELECT id,stock FROM products WHERE id=?');
            $productQuery->execute([$productId]);
            $product = $productQuery->fetch();
            if (!$product) {
                throw new DomainException('The selected product could not be found.');
            }
            if ($quantity > 2147483647 - (int)$product['stock']) {
                throw new DomainException('The stock-in quantity is too large for this product.');
            }
            $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([$quantity,$productId]);
            $pdo->commit();
            header('Location: products.php?view=stock&stocked='.$productId.'&amount='.$quantity.'#stock-in');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception instanceof DomainException) {
                $stockError = $exception->getMessage();
            } else {
                error_log('Stock intake failed: '.$exception->getMessage());
                $stockError = 'Stock could not be added. Please try again.';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['del'])) {
        $pdo->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['del']]);
        header('Location: products.php?view=products');
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $existingImages = [];
    if ($id > 0) {
        $existing = $pdo->prepare('SELECT id,image FROM products WHERE id=?');
        $existing->execute([$id]);
        $existingProduct = $existing->fetch();
        if ($existingProduct) $existingImages = productPhotos($pdo, $id, $existingProduct['image']);
    }
    $removeImages = [];
    if (isset($_POST['remove_images']) && is_array($_POST['remove_images'])) {
        $requestedRemovals = array_filter($_POST['remove_images'], 'is_string');
        $removeImages = array_values(array_intersect($existingImages, $requestedRemovals));
        $existingImages = array_values(array_diff($existingImages, $removeImages));
    }
    $coverFile = null;
    $coverUpload = $_FILES['cover'] ?? null;
    if (is_array($coverUpload)) {
        $error = (int)($coverUpload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_NO_FILE) {
            if ($error !== UPLOAD_ERR_OK) {
                $photoError = t('photoError');
            } else {
                $tmp = $coverUpload['tmp_name'] ?? '';
                $size = (int)($coverUpload['size'] ?? 0);
                $info = $tmp !== '' ? getimagesize($tmp) : false;
                $mime = $info['mime'] ?? '';
                $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
                if (!$extension || $size <= 0 || $size > 5 * 1024 * 1024 || !is_uploaded_file($tmp)) {
                    $photoError = t('photoError');
                } else {
                    $coverFile = ['tmp'=>$tmp,'extension'=>$extension];
                }
            }
        }
    }
    $files = [];
    $imageFiles = $_FILES['images'] ?? null;
    if ($photoError === '' && is_array($imageFiles) && isset($imageFiles['name']) && is_array($imageFiles['name'])) {
        foreach ($imageFiles['name'] as $index => $name) {
            $error = (int)($imageFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE && $name === '') continue;
            if ($error !== UPLOAD_ERR_OK) {
                $photoError = t('photoError');
                break;
            }
            $tmp = $imageFiles['tmp_name'][$index] ?? '';
            $size = (int)($imageFiles['size'][$index] ?? 0);
            $info = $tmp !== '' ? getimagesize($tmp) : false;
            $mime = $info['mime'] ?? '';
            $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
            if (!$extension || $size <= 0 || $size > 5 * 1024 * 1024 || !is_uploaded_file($tmp)) {
                $photoError = t('photoError');
                break;
            }
            $files[] = ['tmp'=>$tmp,'extension'=>$extension];
        }
    }
    $coverIsRequired = $id === 0;
    if ($photoError === '' && $coverIsRequired && !$coverFile) $photoError = t('photoRequired');
    if ($photoError === '' && $coverIsRequired && count($files) < 2) $photoError = t('photoRequired');
    if ($photoError === '' && count($existingImages) + count($files) + ($id === 0 ? 1 : 0) > 8) $photoError = t('photoLimit');

    if ($photoError === '' && !$cats) $photoError = 'Add a category before creating products.';
    if ($photoError === '') {
        $newImages = [];
        $newCover = null;
        $uploadDirectory = __DIR__.'/uploads';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $photoError = t('photoError');
        }
        if ($photoError === '' && $coverFile) {
            $filename = bin2hex(random_bytes(16)).'.'.$coverFile['extension'];
            if (!move_uploaded_file($coverFile['tmp'], $uploadDirectory.'/'.$filename)) {
                $photoError = t('photoError');
            } else {
                $newImages[] = $filename;
                $newCover = $filename;
            }
        }
        foreach ($files as $file) {
            if ($photoError !== '') break;
            $filename = bin2hex(random_bytes(16)).'.'.$file['extension'];
            if (!move_uploaded_file($file['tmp'], $uploadDirectory.'/'.$filename)) {
                $photoError = t('photoError');
                break;
            }
            $newImages[] = $filename;
        }
        if ($photoError !== '') {
            foreach ($newImages as $filename) {
                if (is_file($uploadDirectory.'/'.$filename)) unlink($uploadDirectory.'/'.$filename);
            }
        } else {
            $existingCover = $existingProduct['image'] ?? '';
            if ($newCover === null && !in_array($existingCover, $existingImages, true)) {
                $existingCover = $existingImages[0] ?? '';
            }
            $primaryImage = $newCover ?? $existingCover;
            $galleryImages = array_values(array_diff($existingImages, [$existingCover]));
            $allImages = array_values(array_unique(array_merge($primaryImage !== '' ? [$primaryImage] : [], $galleryImages, array_diff($newImages, [$newCover]))));
            $values = [
                trim($_POST['name_en'] ?? ''),
                trim($_POST['name_rw'] ?? ''),
                trim($_POST['description'] ?? ''),
                trim($_POST['description_rw'] ?? ''),
                (int)($_POST['category'] ?? 0),
                max(0, (int)($_POST['price'] ?? 0)),
                max(0, (int)($_POST['stock'] ?? 0)),
                $primaryImage,
            ];
            if ($id > 0) {
                $pdo->prepare('UPDATE products SET name_en=?,name_rw=?,description=?,description_rw=?,category_id=?,price=?,stock=?,image=? WHERE id=?')->execute([...$values,$id]);
                $productId = $id;
            } else {
                $pdo->prepare('INSERT INTO products(name_en,name_rw,description,description_rw,category_id,price,stock,image) VALUES(?,?,?,?,?,?,?,?)')->execute($values);
                $productId = (int)$pdo->lastInsertId();
            }
            $removePhoto = $pdo->prepare('DELETE FROM product_images WHERE product_id=? AND image=?');
            foreach ($removeImages as $image) $removePhoto->execute([$productId,$image]);
            $savePhoto = $pdo->prepare('INSERT OR IGNORE INTO product_images(product_id,image,sort_order) VALUES(?,?,?)');
            $sortPhoto = $pdo->prepare('UPDATE product_images SET sort_order=? WHERE product_id=? AND image=?');
            foreach ($allImages as $position => $image) {
                $savePhoto->execute([$productId,$image,$position]);
                $sortPhoto->execute([$position,$productId,$image]);
            }
            $imageReferences = $pdo->prepare('SELECT (SELECT COUNT(*) FROM product_images WHERE image=?)+(SELECT COUNT(*) FROM products WHERE image=?)');
            foreach ($removeImages as $image) {
                $imageReferences->execute([$image,$image]);
                if ((int)$imageReferences->fetchColumn() === 0 && is_file($uploadDirectory.'/'.$image)) unlink($uploadDirectory.'/'.$image);
            }
            header('Location: products.php?view=products');
            exit;
        }
    }
}

$ed = null;
$editImages = [];
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM products WHERE id=?');
    $statement->execute([(int)$_GET['edit']]);
    $ed = $statement->fetch();
    if ($ed) $view = 'edit';
    if ($ed) $editImages = productPhotos($pdo, (int)$ed['id'], $ed['image']);
}
$list = $pdo->query('SELECT p.*,c.name_en category,c.department category_department FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC')->fetchAll();
$stockProducts = $pdo->query('SELECT id,name_en,stock FROM products ORDER BY name_en')->fetchAll();
ahead('Products');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
 <h1 class="h3 mb-0"><?=$view==='stock'?'Stock intake':($view==='edit'?($ed?'Edit product':'Add product'):'Products')?></h1>
 <a class="btn btn-outline-dark" href="admin/index.php">Dashboard</a>
</div>
<p class="admin-page-intro"><?=$view==='stock'?'Record incoming inventory.':'Manage products and assign each one to a reporting category.'?></p>
<nav class="admin-page-switch mb-4" aria-label="Product management views">
 <a class="<?=$view==='products'?'is-active':''?>" href="products.php?view=products"<?=$view==='products'?' aria-current="page"':''?>>Products</a>
 <a class="<?=$view==='edit'?'is-active':''?>" href="products.php?view=edit"<?=$view==='edit'?' aria-current="page"':''?>><?=$ed?'Edit product':'Add product'?></a>
 <a class="<?=$view==='stock'?'is-active':''?>" href="products.php?view=stock#stock-in"<?=$view==='stock'?' aria-current="page"':''?>>Stock in</a>
</nav>
<?php if($photoError!==''):?><div class="alert alert-danger" role="alert"><?=e($photoError)?></div><?php endif?>
<?php if($view==='stock'):?>
<section class="card p-3 mb-4" id="stock-in" aria-labelledby="stock-in-heading">
<h2 class="h5" id="stock-in-heading">Record stock in</h2>
<?php if(isset($_GET['stocked'],$_GET['amount'])):?>
  <div class="alert alert-success" role="status">Stock updated. Added <?=e($_GET['amount'])?> units to product #<?=e($_GET['stocked'])?>.</div>
 <?php endif?>
 <?php if($stockError!==''):?><div class="alert alert-danger" role="alert"><?=e($stockError)?></div><?php endif?>
 <?php if(!$stockProducts):?><div class="alert alert-warning mb-0">Add a product before recording stock in.</div><?php else:?>
  <form method="post" class="row g-3 align-items-end">
   <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
   <input type="hidden" name="action" value="stock_in">
   <div class="col-md-6">
    <label class="form-label" for="stock-product">Product</label>
    <select class="form-select" id="stock-product" name="product_id" required>
     <option value="">Select a product</option>
     <?php foreach($stockProducts as $stockProduct):?>
      <option value="<?=$stockProduct['id']?>" <?=$stockProductInput===(string)$stockProduct['id']?'selected':''?>><?=e($stockProduct['name_en'])?> · current stock: <?=$stockProduct['stock']?></option>
     <?php endforeach?>
    </select>
   </div>
   <div class="col-md-3">
    <label class="form-label" for="stock-quantity">Quantity to add</label>
    <input class="form-control" id="stock-quantity" type="number" name="quantity" min="1" max="2147483647" step="1" value="<?=e($stockQuantityInput)?>" required>
   </div>
   <div class="col-md-3"><button class="btn btn-dark w-100" type="submit">Stock in</button></div>
  </form>
 <?php endif?>
</section>
<?php elseif($view==='edit'):?>
<?php if(!$cats):?>
 <div class="alert alert-warning">Add a category before creating products. <a href="categories.php">Manage categories</a></div>
<?php else:?>
 <form method="post" enctype="multipart/form-data" class="card p-3 mb-4 row g-2 flex-row">
  <input type="hidden" name="id" value="<?=$ed['id']??''?>">
  <div class="col-md-4"><label class="form-label">Name (English)</label><input class="form-control" name="name_en" required value="<?=e($ed['name_en']??$_POST['name_en']??'')?>"></div>
  <div class="col-md-4"><label class="form-label">Izina (Kinyarwanda)</label><input class="form-control" name="name_rw" value="<?=e($ed['name_rw']??$_POST['name_rw']??'')?>"></div>
  <div class="col-md-4"><label class="form-label">Category and report department</label><select class="form-select" name="category" required><?php foreach($cats as $category):?><option value="<?=$category['id']?>" <?=($ed['category_id']??$_POST['category']??'')==$category['id']?'selected':''?>><?=e($category['name_en'])?> · <?=$category['department']==='cosmetics'?'Cosmetics':'Clothes & Shoes'?></option><?php endforeach?></select></div>
  <div class="col-md-3"><label class="form-label">Price RWF</label><input class="form-control" type="number" min="0" name="price" required value="<?=$ed['price']??$_POST['price']??''?>"></div>
  <div class="col-md-3"><label class="form-label">Stock</label><input class="form-control" type="number" min="0" name="stock" required value="<?=$ed['stock']??$_POST['stock']??''?>"></div>
  <div class="col-md-6">
   <label class="form-label" for="product-cover">Cover photo</label>
   <input class="form-control" id="product-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" <?=!$ed?'required':''?>>
   <small class="form-text">JPEG, PNG, or WebP · maximum 5 MB. <?=$ed?'Leave empty to keep the current cover photo.':'This image appears on product cards.'?></small>
   <?php if($ed && !empty($ed['image']) && in_array($ed['image'], $editImages, true)):?><div class="mt-2"><small class="form-text d-block">Current cover photo</small><div class="d-flex flex-column align-items-start gap-1"><img class="admin-photo-preview" src="uploads/<?=e($ed['image'])?>" alt="Current cover photo"><label class="small"><input type="checkbox" name="remove_images[]" value="<?=e($ed['image'])?>"> Remove cover photo</label></div></div><?php endif?>
  </div>
  <div class="col-md-6">
   <label class="form-label" for="product-photos">Additional photos</label>
   <input class="form-control" id="product-photos" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
   <small class="form-text"><?=e(t('photoCount'))?> · JPEG, PNG, or WebP · maximum 5 MB each.</small>
  </div>
  <?php $galleryPreviews = array_values(array_diff($editImages, [$ed['image']??'']));if($galleryPreviews):?><div class="col-12"><small class="form-text d-block mb-2">Current additional photos</small><div class="d-flex flex-wrap gap-3"><?php foreach($galleryPreviews as $image):?><label class="d-flex flex-column align-items-start gap-1"><img class="admin-photo-preview" src="uploads/<?=e($image)?>" alt="<?=e(t('photos'))?>"><span class="small"><input type="checkbox" name="remove_images[]" value="<?=e($image)?>"> Remove photo</span></label><?php endforeach?></div></div><?php endif?>
  <div class="col-md-6"><label class="form-label">Description (English)</label><textarea class="form-control" name="description" rows="3"><?=e($ed['description']??$_POST['description']??'')?></textarea></div>
  <div class="col-md-6"><label class="form-label">Ibisobanuro (Kinyarwanda)</label><textarea class="form-control" name="description_rw" rows="3"><?=e($ed['description_rw']??$_POST['description_rw']??'')?></textarea></div>
  <div class="col-12"><button class="btn btn-dark"><?=$ed?'Update':'Save'?> product</button></div>
 </form>
<?php endif?>
<?php else:?>
<div class="table-responsive"><table class="table bg-white align-middle"><thead><tr><th></th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr></thead><tbody>
 <?php foreach($list as $row):?><tr>
  <td><?php if($row['image']):?><img src="uploads/<?=e($row['image'])?>" width="44" height="44" style="object-fit:cover" class="rounded" alt=""><?php endif?></td>
  <td><?=e($row['name_en'])?></td><td><?=e($row['category']??'—')?><?php if($row['category']):?><br><span class="admin-department-badge <?=$row['category_department']==='cosmetics'?'is-cosmetics':'is-clothes'?> mt-1"><?=$row['category_department']==='cosmetics'?'Cosmetics':'Clothes & Shoes'?></span><?php endif?></td><td><?=money($row['price'])?></td><td class="<?=$row['stock']<=5?'text-danger fw-bold':''?>"><?=$row['stock']?></td>
  <td class="text-end"><a class="btn btn-sm btn-outline-dark" href="?edit=<?=$row['id']?>">Edit</a> <form method="post" class="d-inline" onsubmit="return confirm('Delete this product?')"><button class="btn btn-sm btn-outline-danger" name="del" value="<?=$row['id']?>">Delete</button></form></td>
 </tr><?php endforeach?>
</tbody></table></div>
<?php endif?>
<?php afoot();
