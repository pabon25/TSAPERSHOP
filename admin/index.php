<?php
require_once __DIR__.'/../_h.php';
if(isset($_GET['out'])){$_SESSION=[];session_destroy();header('Location: index.php');exit;}
$role=currentRole();
$err='';if($_SERVER['REQUEST_METHOD']==='POST'){$u=trim($_POST['u']??'');$pw=$_POST['p']??'';$count=(int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();if($count===0&&$u!==''&&$pw!=='')$pdo->prepare("INSERT INTO admins(username,password,role) VALUES(?,?,'admin')")->execute([$u,password_hash($pw,PASSWORD_DEFAULT)]);$s=$pdo->prepare('SELECT * FROM admins WHERE username=?');$s->execute([$u]);$a=$s->fetch();if($a&&$a['is_active']&&password_verify($pw,$a['password'])){session_regenerate_id(true);$_SESSION['admin']=$a['id'];$_SESSION['admin_role']=$a['role'];header('Location: index.php');exit;}$err='Wrong username or password';}
ahead('Admin dashboard');
if(!currentRole()):?>
<section class="admin-login-wrap">
 <form method="post" class="card admin-login-card vstack gap-3">
  <span class="admin-login-eyebrow">TSAPER SHOP &middot; ADMIN</span>
  <h1 class="h3 mb-0">Welcome back</h1>
  <p class="text-secondary mb-0">Sign in to manage your products, orders, and shop.</p>
  <?php if($err):?><div class="alert admin-login-error" role="alert"><?=e($err)?></div><?php endif?>
  <label class="form-label mb-0">Username<input class="form-control mt-2" name="u" placeholder="Enter your username" autocomplete="username" required></label>
  <label class="form-label mb-0">Password<input class="form-control mt-2" type="password" name="p" placeholder="Enter your password" autocomplete="current-password" required></label>
  <button class="btn btn-dark" type="submit">Sign in</button>
  <a class="small text-center" href="../forgot-password.php">Forgot password?</a>
  </form>
</section>
<?php else:
$userId=currentUserId();
$userScope=$role==='manager'?' AND (created_by=? OR processed_by=?)':'';
$userParams=$role==='manager'?[$userId,$userId]:[];
$todayQuery=$pdo->prepare("SELECT COUNT(*) orders,COALESCE(SUM(total),0) revenue FROM orders WHERE DATE(created_at,'+2 hours')=DATE('now','+2 hours') AND status<>'cancelled'".$userScope);
$todayQuery->execute($userParams);
$today=$todayQuery->fetch();
$pendingQuery=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE status='pending'".$userScope);
$pendingQuery->execute($userParams);
$pend=$pendingQuery->fetchColumn();
$low=$role==='admin'||hasAdminPermission('products')?$pdo->query('SELECT * FROM products WHERE stock<=5 ORDER BY stock,id')->fetchAll():[];
$recentQuery=$pdo->prepare('SELECT id,customer,total,status,created_at FROM orders'.($role==='manager'?' WHERE created_by=? OR processed_by=?':'').' ORDER BY id DESC LIMIT 6');
$recentQuery->execute($userParams);
$recent=$recentQuery->fetchAll();
?>
<section class="admin-dashboard">
 <div class="admin-dashboard-header">
  <div><span class="admin-login-eyebrow">SHOP OVERVIEW</span><h1 class="h2 mb-0">Dashboard</h1></div>
  <span class="admin-dashboard-date"><?=e(date('l, F j, Y'))?></span>
 </div>
 <div class="admin-stat-grid">
  <div class="card admin-stat admin-stat--orders h-100"><span class="admin-stat-accent" aria-hidden="true"></span><span class="admin-stat-label">Orders today</span><h2 class="admin-stat-value"><?=$today['orders']?></h2></div>
  <div class="card admin-stat admin-stat--revenue h-100"><span class="admin-stat-accent" aria-hidden="true"></span><span class="admin-stat-label">Revenue today</span><h2 class="admin-stat-value"><?=money($today['revenue'])?></h2></div>
  <div class="card admin-stat admin-stat--pending h-100"><span class="admin-stat-accent" aria-hidden="true"></span><span class="admin-stat-label">Pending orders</span><h2 class="admin-stat-value"><?=$pend?></h2></div>
 </div>
 <div class="admin-dashboard-actions">
  <?php if(hasAdminPermission('products')):?><a class="btn btn-dark" href="../products.php?view=stock#stock-in"><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>Record stock in / manage products</a><?php endif?>
  <?php if(hasAdminPermission('categories')):?><a class="btn btn-outline-dark" href="../categories.php"><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 3h16l-4 4-4-4-4 4-4-4z"/><path d="M12 13v8"/><path d="M12 7V3"/></svg>Manage categories</a><?php endif?>
  <?php if(hasAdminPermission('reports')):?><a class="btn btn-outline-dark" href="../reports.php"><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24"><path d="M13 2V14l5-5"/><path d="M4 14h10v5h-4v-3h-2v3H4v-5z"/></svg>Open reports</a><?php endif?>
  <?php if($role==='admin'):?><a class="btn btn-outline-dark" href="../accounts.php"><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13A4 4 0 0 1 20.5 7H21"/></svg>Manage shop managers</a><?php endif?>
 </div>
 <div class="row g-4">
  <?php if($role==='admin'||hasAdminPermission('products')):?><section class="col-12 col-lg-5" aria-labelledby="low-stock-heading">
   <div class="admin-section-header"><h2 class="h5 mb-0" id="low-stock-heading">Low stock</h2><span class="admin-section-sub">(5 or fewer)</span></div>
   <?php if(!$low):?><div class="alert alert-success">Stock levels look good.</div><?php else:?>
    <ul class="list-group"><?php foreach($low as $r):?><li class="list-group-item d-flex justify-content-between align-items-center"><?=e($r['name_en'])?><b class="text-danger"><?=$r['stock']?></b></li><?php endforeach?></ul>
   <?php endif?>
  </section><?php endif?>
  <section class="col-12 col-lg-7" aria-labelledby="recent-orders-heading">
   <div class="admin-section-header"><h2 class="h5 mb-0" id="recent-orders-heading">Recent orders</h2></div>
   <?php if(!$recent):?><div class="card p-4 text-secondary">No orders yet.</div><?php else:?>
    <?php foreach($recent as $o):?><article class="card p-3 mb-2"><div class="d-flex justify-content-between flex-wrap gap-2"><b>#<?=$o['id']?> &middot; <?=e($o['customer'])?></b><strong><?=money($o['total'])?></strong></div><small class="text-secondary mt-1"><?=e($o['status'])?> &middot; <?=e($o['created_at'])?></small></article><?php endforeach?>
   <?php endif?>
  </section>
 </div>
</section>
<?php endif?><?php afoot();
