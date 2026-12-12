<?php
require_once __DIR__.'/inc.php';
if (!in_array(basename($_SERVER['PHP_SELF']), ['index.php','forgot-password.php'], true)) {
    $role = currentRole();
    if (!$role) { header('Location: admin/index.php'); exit; }
    $pagePermissions = ['products.php'=>'products','categories.php'=>'categories','reports.php'=>'reports'];
    $page = basename($_SERVER['PHP_SELF']);
    if ($role === 'manager' && isset($pagePermissions[$page]) && !hasAdminPermission($pagePermissions[$page])) {
        header('Location: orders.php');
        exit;
    }
}
function currentRole(): ?string {
    if (empty($_SESSION['admin'])) return null;
    $s = $GLOBALS['pdo']->prepare('SELECT role,is_active FROM admins WHERE id=?');
    $s->execute([(int)$_SESSION['admin']]);
    $account = $s->fetch(PDO::FETCH_ASSOC);
    if (!$account || !in_array($account['role'], ['admin', 'manager'], true) || !(int)$account['is_active']) {
        unset($_SESSION['admin'], $_SESSION['admin_role']);
        return null;
    }
    $role = $account['role'];
    $_SESSION['admin_role'] = $role;
    return $role;
}
function requireAdmin(): void {
    if (currentRole() !== 'admin') { http_response_code(403); exit('Administrator access required.'); }
}
function managerPermissionLabels(): array {
    return [
        'products' => 'Manage products & stock',
        'categories' => 'Manage categories',
        'reports' => 'View sales reports',
    ];
}
function managerPermissions(?int $userId = null): array {
    static $cachedPermissions = [];
    $userId = $userId ?? currentUserId();
    if ($userId === null || currentRole() !== 'manager') return [];
    if (!array_key_exists($userId, $cachedPermissions)) {
        $statement = $GLOBALS['pdo']->prepare('SELECT permission FROM admin_permissions WHERE admin_id=?');
        $statement->execute([$userId]);
        $cachedPermissions[$userId] = array_values(array_intersect(
            $statement->fetchAll(PDO::FETCH_COLUMN),
            array_keys(managerPermissionLabels())
        ));
    }
    return $cachedPermissions[$userId];
}
function hasAdminPermission(string $permission): bool {
    $role = currentRole();
    if ($role === 'admin') return true;
    return $role === 'manager' && in_array($permission, managerPermissions(), true);
}
function requirePermission(string $permission): void {
    if (!hasAdminPermission($permission)) { http_response_code(403); exit('Permission required.'); }
}
function currentUserId(): ?int {
    return currentRole() === null ? null : (int)$_SESSION['admin'];
}
function ahead(string $title): void {
    $role = currentRole();
    if (!$role && !in_array(basename($_SERVER['PHP_SELF']), ['index.php','forgot-password.php'], true)) { header('Location: admin/index.php'); exit; }
    $pagePermissions = ['products.php'=>'products','categories.php'=>'categories','reports.php'=>'reports'];
    $page = basename($_SERVER['PHP_SELF']);
    if ($role === 'manager' && isset($pagePermissions[$page]) && !hasAdminPermission($pagePermissions[$page])) {
        header('Location: orders.php'); exit;
    }
    $root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (basename($root) === 'admin') $root = dirname($root);
    if ($root === '/' || $root === '.' || $root === '\\') $root = '';
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $isDashboard = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'admin' && $currentPage === 'index.php';
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0F5A54"><meta name="description" content="TSAPER SHOP shop management dashboard for products, orders, stock, and sales reports."><meta name="keywords" content="TSAPER SHOP, Rwanda shop management, order management, stock management, sales reports"><title><?=e($title)?> | TSAPER SHOP Admin</title><link rel="icon" type="image/svg+xml" href="<?=$root?>/logo.svg"><link rel="apple-touch-icon" href="<?=$root?>/logo.png"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet"><link href="<?=$root?>/admin.css?v=7" rel="stylesheet"></head><body class="admin-body">
    <header class="admin-header">
     <nav class="admin-navbar" aria-label="Admin navigation">
      <div class="container admin-navbar-inner">
       <a href="<?=$root?>/admin/index.php" class="admin-brand"><img src="<?=$root?>/logo.svg" alt="" width="44" height="44"><span>TSAPER SHOP<b>.</b><small>SHOP MANAGEMENT</small></span></a>
       <?php if($role):?>
        <div class="admin-nav-links">
         <a class="<?=$isDashboard?'is-active':''?>" href="<?=$root?>/admin/index.php"<?=$isDashboard?' aria-current="page"':''?>>Dashboard</a>
         <?php if(hasAdminPermission('products')):?><a class="<?=$currentPage==='products.php'?'is-active':''?>" href="<?=$root?>/products.php?view=products"<?=$currentPage==='products.php'?' aria-current="page"':''?>>Products &amp; Stock</a><?php endif?>
         <?php if(hasAdminPermission('categories')):?><a class="<?=$currentPage==='categories.php'?'is-active':''?>" href="<?=$root?>/categories.php"<?=$currentPage==='categories.php'?' aria-current="page"':''?>>Categories</a><?php endif?>
         <?php if(hasAdminPermission('reports')):?><a class="<?=$currentPage==='reports.php'?'is-active':''?>" href="<?=$root?>/reports.php"<?=$currentPage==='reports.php'?' aria-current="page"':''?>>Reports</a><?php endif?>
         <?php if($role === 'admin'):?>
          <a class="<?=$currentPage==='accounts.php'?'is-active':''?>" href="<?=$root?>/accounts.php"<?=$currentPage==='accounts.php'?' aria-current="page"':''?>>Managers</a>
         <?php endif?>
         <a class="<?=$currentPage==='orders.php'?'is-active':''?>" href="<?=$root?>/orders.php"<?=$currentPage==='orders.php'?' aria-current="page"':''?>>Orders</a>
         <a class="<?=$currentPage==='profile.php'?'is-active':''?>" href="<?=$root?>/profile.php"<?=$currentPage==='profile.php'?' aria-current="page"':''?>>Profile</a>
        </div>
        <div class="admin-nav-actions"><a class="admin-store-link" href="<?=$root?>/index.php">View shop <span aria-hidden="true">↗</span></a><a class="admin-logout-link" href="<?=$root?>/admin/index.php?out=1">Log out</a></div>
       <?php else:?>
        <a class="admin-store-link" href="<?=$root?>/index.php">Back to shop <span aria-hidden="true">↗</span></a>
       <?php endif?>
      </div>
     </nav>
    </header><main class="container admin-main"><?php
}
function afoot(): void { ?></main><footer class="admin-footer">© <?=date('Y')?> TSAPER SHOP <span aria-hidden="true">·</span> Admin &amp; shop management <span aria-hidden="true">·</span> Developed by <a href="https://cypadi.com" target="_blank" rel="noopener noreferrer">Cypadi Ltd</a></footer></body></html><?php }
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
