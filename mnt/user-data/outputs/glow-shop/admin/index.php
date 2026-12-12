<?php require '_h.php';
if(isset($_GET['out'])){session_destroy();header('Location: index.php');exit;}
$err='';if($_SERVER['REQUEST_METHOD']=='POST'){$u=$_POST['u'];$p=$_POST['p'];
 if(!$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn())$pdo->prepare('INSERT INTO admins(username,password) VALUES(?,?)')->execute([$u,password_hash($p,PASSWORD_DEFAULT)]);
 $s=$pdo->prepare('SELECT * FROM admins WHERE username=?');$s->execute([$u]);$a=$s->fetch();
 if($a&&password_verify($p,$a['password'])){$_SESSION['admin']=$a['id'];header('Location: index.php');exit;}$err='Wrong username or password';}
ahead('Admin');
if(!isset($_SESSION['admin'])):?><form method="post" class="card p-4 mx-auto vstack gap-2" style="max-width:360px"><h4>Admin login</h4><small class="text-muted">First login creates the admin account.</small><?php if($err):?><div class="text-danger"><?=$err?></div><?php endif?>
<input class="form-control" name="u" placeholder="Username" required><input class="form-control" type="password" name="p" placeholder="Password" required><button class="btn btn-dark">Sign in</button></form>
<?php else:
$d=$pdo->query("SELECT COUNT(*) n,COALESCE(SUM(total),0) s FROM orders WHERE DATE(created_at)=CURDATE() AND status<>'cancelled'")->fetch();
$pend=$pdo->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();
$low=$pdo->query('SELECT * FROM products WHERE stock<=5 ORDER BY stock')->fetchAll();?>
<h3 class="mb-3">Dashboard</h3><div class="row g-3 mb-4"><div class="col-md-4"><div class="card p-3">Orders today<h2><?=$d['n']?></h2></div></div><div class="col-md-4"><div class="card p-3">Revenue today<h2><?=money($d['s'])?></h2></div></div><div class="col-md-4"><div class="card p-3">Pending orders<h2><?=$pend?></h2></div></div></div>
<h5>Low stock (5 or fewer)</h5><ul class="list-group"><?php foreach($low as $r):?><li class="list-group-item d-flex justify-content-between"><?=e($r['name_en'])?><b class="text-danger"><?=$r['stock']?></b></li><?php endforeach?></ul><?php endif?></div></body></html>
