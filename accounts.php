<?php
require __DIR__.'/_h.php';
requireAdmin();
$error = '';
$success = '';
$permissionLabels = managerPermissionLabels();
$createPermissions = [];
$readPermissions = static function ($input) use ($permissionLabels): ?array {
    if (!is_array($input)) return null;
    $selected = [];
    foreach ($input as $permission) {
        if (!is_string($permission) || !array_key_exists($permission, $permissionLabels)) return null;
        $selected[$permission] = $permission;
    }
    return array_values($selected);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrfToken(), $submittedToken)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }

    $action = $_POST['action'] ?? '';
    $permissions = $readPermissions($_POST['permissions'] ?? []);
    if ($action === 'create_manager') {
        $usernameInput = $_POST['username'] ?? '';
        $username = is_string($usernameInput) ? trim($usernameInput) : '';
        $emailInput = $_POST['email'] ?? '';
        $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        $passwordInput = $_POST['password'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $createPermissions = $permissions ?? [];

        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            $error = 'Use 3-50 letters, numbers, dots, underscores, or hyphens for the username.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = 'Enter a valid email address (up to 254 characters).';
        } elseif (strlen($password) < 10) {
            $error = 'The manager password must be at least 10 characters.';
        } elseif ($permissions === null) {
            $error = 'Choose only the listed manager permissions.';
        } else {
            $exists = $pdo->prepare('SELECT COUNT(*) FROM admins WHERE username=? OR email=?');
            $exists->execute([$username, $email]);
            if ($exists->fetchColumn()) {
                $error = 'That username or email address is already in use.';
            } else {
                $pdo->beginTransaction();
                try {
                    $insert = $pdo->prepare("INSERT INTO admins(username,email,password,role) VALUES(?,?,?,'manager')");
                    $insert->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                    $managerId = (int)$pdo->lastInsertId();
                    $grant = $pdo->prepare('INSERT INTO admin_permissions(admin_id,permission) VALUES(?,?)');
                    foreach ($permissions as $permission) $grant->execute([$managerId, $permission]);
                    $pdo->commit();
                    $success = 'Shop manager account created.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    } elseif ($action === 'save_permissions') {
        $managerIdInput = $_POST['manager_id'] ?? '';
        $managerId = is_scalar($managerIdInput) ? filter_var($managerIdInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        if ($managerId === false || $permissions === null) {
            $error = 'Choose a valid manager and only the listed permissions.';
        } else {
            $managerExists = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE id=? AND role='manager'");
            $managerExists->execute([$managerId]);
            if (!$managerExists->fetchColumn()) {
                $error = 'That manager account could not be found.';
            } else {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM admin_permissions WHERE admin_id=?')->execute([$managerId]);
                    $grant = $pdo->prepare('INSERT INTO admin_permissions(admin_id,permission) VALUES(?,?)');
                    foreach ($permissions as $permission) $grant->execute([$managerId, $permission]);
                    $pdo->commit();
                    $success = 'Manager permissions updated.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    } elseif ($action === 'set_manager_status') {
        $managerIdInput = $_POST['manager_id'] ?? '';
        $managerId = is_scalar($managerIdInput) ? filter_var($managerIdInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        $activeInput = $_POST['is_active'] ?? '';
        $active = is_string($activeInput) && in_array($activeInput, ['0', '1'], true) ? (int)$activeInput : null;
        if ($managerId === false || $active === null) {
            $error = 'Choose a valid manager account status.';
        } else {
            $managerExists = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE id=? AND role='manager'");
            $managerExists->execute([$managerId]);
            if (!$managerExists->fetchColumn()) {
                $error = 'That manager account could not be found.';
            } else {
                $pdo->prepare("UPDATE admins SET is_active=? WHERE id=? AND role='manager'")->execute([$active, $managerId]);
                $success = $active ? 'Manager account enabled.' : 'Manager account disabled. They can no longer sign in.';
            }
        }
    } else {
        $error = 'Unknown manager action.';
    }
}

$managers = $pdo->query("SELECT id,username,email,is_active FROM admins WHERE role='manager' ORDER BY username")->fetchAll();
$grantedByManager = [];
$grants = $pdo->query('SELECT admin_id,permission FROM admin_permissions')->fetchAll();
foreach ($grants as $grant) {
    $grantedByManager[(int)$grant['admin_id']][] = $grant['permission'];
}
ahead('Shop managers');
?><h1 class="h3 mb-3">Shop managers</h1>
<!-- <p class="text-secondary">Managers can always process orders and record in-store sales.</p> -->
<?php if ($error): ?><div class="alert alert-danger"><?=e($error)?></div><?php endif?>
<?php if ($success): ?><div class="alert alert-success"><?=e($success)?></div><?php endif?>
<form method="post" class="card p-3 mb-4 row g-2">
    <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
    <input type="hidden" name="action" value="create_manager">
    <div class="row g-2">
        <div class="col-md-3"><label class="form-label" for="username">Username</label><input id="username" class="form-control" name="username" required minlength="3" maxlength="50" autocomplete="off" value="<?=e($username ?? '')?>"></div>
        <div class="col-md-3"><label class="form-label" for="email">Email</label><input id="email" class="form-control" type="email" name="email" required maxlength="254" autocomplete="email" value="<?=e($email ?? '')?>"></div>
        <div class="col-md-4"><label class="form-label" for="password">Temporary password (at least 10 characters)</label><input id="password" class="form-control" type="password" name="password" required minlength="10" autocomplete="new-password"></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-dark w-100">Add manager</button></div>
    </div>
    <fieldset class="mt-2">
        <legend class="form-label">Additional access for this manager</legend>
        <div class="d-flex flex-wrap gap-3"><?php foreach ($permissionLabels as $permission => $label):?>
            <label class="form-check-label"><input class="form-check-input me-1" type="checkbox" name="permissions[]" value="<?=e($permission)?>" <?=in_array($permission, $createPermissions, true)?'checked':''?>><?=e($label)?></label>
        <?php endforeach?></div>
    </fieldset>
</form>
<h2 class="h5">Current managers</h2>
<?php if (!$managers): ?><div class="admin-empty"><span class="admin-stat-accent admin-stat--orders" aria-hidden="true"></span><p class="mb-0">No shop managers have been added.</p></div><?php else: ?>
<div class="table-responsive"><table class="table align-middle">
    <thead><tr><th scope="col">Username</th><th scope="col">Email</th><th scope="col">Status</th><th scope="col">Additional access</th><th scope="col">Account</th></tr></thead>
    <tbody><?php foreach ($managers as $manager): $managerPermissions = $grantedByManager[(int)$manager['id']] ?? [];?>
        <tr>
            <td><?=e($manager['username'])?></td>
            <td><?=e($manager['email'] ?: 'Not set')?></td>
            <td><span class="badge <?=$manager['is_active'] ? 'text-bg-success' : 'text-bg-secondary'?>"><?=$manager['is_active'] ? 'Active' : 'Disabled'?></span></td>
            <td><form method="post">
                <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
                <input type="hidden" name="action" value="save_permissions">
                <input type="hidden" name="manager_id" value="<?=$manager['id']?>">
                <div class="d-flex flex-wrap gap-3 mb-2"><?php foreach ($permissionLabels as $permission => $label):?>
                    <label class="form-check-label"><input class="form-check-input me-1" type="checkbox" name="permissions[]" value="<?=e($permission)?>" <?=in_array($permission, $managerPermissions, true)?'checked':''?>><?=e($label)?></label>
                <?php endforeach?></div>
                <button class="btn btn-sm btn-outline-dark">Save access</button>
            </form></td>
            <td><form method="post">
                <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
                <input type="hidden" name="action" value="set_manager_status">
                <input type="hidden" name="manager_id" value="<?=$manager['id']?>">
                <input type="hidden" name="is_active" value="<?=$manager['is_active'] ? '0' : '1'?>">
                <button class="btn btn-sm <?=$manager['is_active'] ? 'btn-outline-danger' : 'btn-outline-success'?>" type="submit"><?=$manager['is_active'] ? 'Disable account' : 'Enable account'?></button>
            </form></td>
        </tr>
    <?php endforeach?></tbody>
</table></div>
<?php endif?>
<?php afoot();
