<?php
require __DIR__.'/_h.php';
requirePermission('categories');
$viewInput=$_GET['view']??'list';
$view=is_string($viewInput)&&in_array($viewInput,['list','edit'],true)?$viewInput:'list';
if($_SERVER['REQUEST_METHOD']==='POST'){
 $submittedToken=$_POST['csrf_token']??'';
 if(!is_string($submittedToken)||!hash_equals(csrfToken(),$submittedToken)){http_response_code(400);exit('Invalid form token. Reload the page and try again.');}
 $action=$_POST['action']??'';
 if($action==='save'){
  $id=(int)($_POST['id']??0);$en=trim($_POST['name_en']??'');$rw=trim($_POST['name_rw']??'');$department=$_POST['department']??'';
  $slug=strtolower(trim(preg_replace('/[^a-z0-9]+/i','-',iconv('UTF-8','ASCII//TRANSLIT',$en)),'-'));
  if($en!==''&&$slug!==''&&in_array($department,['clothes_shoes','cosmetics'],true)){
   if($id)$pdo->prepare('UPDATE categories SET name_en=?,name_rw=?,slug=?,department=? WHERE id=?')->execute([$en,$rw,$slug,$department,$id]);
   else $pdo->prepare('INSERT INTO categories(name_en,name_rw,slug,department) VALUES(?,?,?,?)')->execute([$en,$rw,$slug,$department]);
  }
 }elseif($action==='toggle'){$pdo->prepare('UPDATE categories SET active=1-active WHERE id=?')->execute([(int)($_POST['id']??0)]);}
 header('Location: categories.php');exit;
}
$edit=null;
if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM categories WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch();if($edit)$view='edit';}
$all=$pdo->query('SELECT c.*,COUNT(p.id) products FROM categories c LEFT JOIN products p ON p.category_id=c.id GROUP BY c.id ORDER BY c.sort_order,c.name_en')->fetchAll();
ahead('Categories');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2"><div><span class="admin-login-eyebrow">CATALOG SETUP</span><h1 class="h3 mb-0"><?=$view==='edit'?($edit?'Edit category':'Add category'):'Categories'?></h1></div><a href="admin/index.php" class="btn btn-outline-dark">Dashboard</a></div>
<p class="admin-page-intro">Assign every category to the shop department used in sales reports.</p>
<nav class="admin-page-switch mb-4" aria-label="Category management views"><a class="<?=$view==='list'?'is-active':''?>" href="categories.php"<?=$view==='list'?' aria-current="page"':''?>>All categories</a><a class="<?=$view==='edit'?'is-active':''?>" href="categories.php?view=edit"<?=$view==='edit'?' aria-current="page"':''?>><?=$edit?'Edit category':'Add category'?></a></nav>
<?php if($view==='edit'):?>
<form method="post" class="card p-3 mb-4 row g-3"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$edit['id']??''?>">
 <div class="col-md-5"><label class="form-label" for="category-name">Name in English</label><input class="form-control" id="category-name" name="name_en" required value="<?=e($edit['name_en']??'')?>"></div>
 <div class="col-md-4"><label class="form-label" for="category-name-rw">Izina mu Kinyarwanda</label><input class="form-control" id="category-name-rw" name="name_rw" value="<?=e($edit['name_rw']??'')?>"></div>
 <div class="col-md-3"><label class="form-label" for="category-department">Report department</label><select class="form-select" id="category-department" name="department" required><option value="clothes_shoes" <?=($edit['department']??'clothes_shoes')==='clothes_shoes'?'selected':''?>>Clothes &amp; Shoes</option><option value="cosmetics" <?=($edit['department']??'')==='cosmetics'?'selected':''?>>Cosmetics</option></select><small class="form-text">Sales for products in this category roll up into this department.</small></div>
 <div class="col-12"><button class="btn btn-dark"><?=$edit?'Save changes':'Add category'?></button> <a class="btn btn-outline-dark" href="categories.php">Cancel</a></div>
</form>
<?php else:?>
<div class="table-responsive"><table class="table bg-white align-middle"><thead><tr><th>Category</th><th>Report department</th><th>Slug</th><th>Products</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($all as $c):?><tr><td><strong><?=e($c['name_en'])?></strong><?php if($c['name_rw']):?><br><small class="text-secondary"><?=e($c['name_rw'])?></small><?php endif?></td><td><span class="admin-department-badge <?=$c['department']==='cosmetics'?'is-cosmetics':'is-clothes'?>"><?=$c['department']==='cosmetics'?'Cosmetics':'Clothes & Shoes'?></span></td><td><code><?=e($c['slug'])?></code></td><td><?=$c['products']?></td><td><span class="admin-status-badge <?=$c['active']?'is-active':'is-inactive'?>"><?=$c['active']?'Visible':'Hidden'?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-dark" href="?edit=<?=$c['id']?>">Edit</a> <form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$c['id']?>"><button class="btn btn-sm btn-outline-secondary"><?=$c['active']?'Hide':'Show'?></button></form></td></tr><?php endforeach?><?php if(!$all):?><tr><td colspan="6" class="text-center text-secondary">No categories yet.</td></tr><?php endif?></tbody></table></div>
<?php endif?>
<?php afoot();
