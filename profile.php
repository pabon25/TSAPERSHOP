<?php
require __DIR__.'/_h.php';

$userId = currentUserId();
$statement = $pdo->prepare('SELECT id,username,email,password,role FROM admins WHERE id=?');
$statement->execute([$userId]);
$account = $statement->fetch();
if (!$account) {
    http_response_code(401);
    exit('Your account could not be found. Please sign in again.');
}

$error = '';
$success = isset($_GET['updated']) ? 'Your profile has been updated.' : '';
$displayEmail = $account['email'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrfToken(), $submittedToken)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }

    $emailInput = $_POST['email'] ?? '';
    $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
    $displayEmail = $email;
    $currentPasswordInput = $_POST['current_password'] ?? '';
    $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : '';
    $newPasswordInput = $_POST['new_password'] ?? '';
    $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
    $confirmPasswordInput = $_POST['confirm_password'] ?? '';
    $confirmPassword = is_string($confirmPasswordInput) ? $confirmPasswordInput : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $error = 'Enter a valid email address (up to 254 characters).';
    } elseif (!password_verify($currentPassword, $account['password'])) {
        $error = 'Your current password is incorrect.';
    } elseif ($newPassword !== '' && strlen($newPassword) < 10) {
        $error = 'The new password must be at least 10 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'The new password and confirmation do not match.';
    } else {
        $emailInUse = $pdo->prepare('SELECT COUNT(*) FROM admins WHERE email=? AND id<>?');
        $emailInUse->execute([$email, $userId]);
        if ($emailInUse->fetchColumn()) {
            $error = 'That email address is already in use.';
        } elseif ($newPassword !== '') {
            $update = $pdo->prepare('UPDATE admins SET email=?,password=? WHERE id=?');
            $update->execute([$email, password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        } else {
            $update = $pdo->prepare('UPDATE admins SET email=? WHERE id=?');
            $update->execute([$email, $userId]);
        }

        if ($error === '') {
            header('Location: profile.php?updated=1');
            exit;
        }
    }
}

ahead('My profile');
?>
<section class="row justify-content-center">
    <div class="col-lg-8">
<h1 class="h3 mb-3">My profile</h1>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif?>
        <?php if ($success): ?><div class="alert alert-success" role="status"><?=e($success)?></div><?php endif?>
        <form method="post" class="card p-4 vstack gap-3">
            <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
            <div>
                <label class="form-label" for="profile-username">Username</label>
                <input id="profile-username" class="form-control" value="<?=e($account['username'])?>" readonly>
            </div>
            <div>
                <label class="form-label" for="profile-email">Email</label>
                <input id="profile-email" class="form-control" type="email" name="email" maxlength="254" autocomplete="email" required value="<?=e($displayEmail)?>">
            </div>
            <hr class="my-1">
<h2 class="h5 mb-0">Change password</h2>
<div>
                <label class="form-label" for="current-password">Current password</label>
                <input id="current-password" class="form-control" type="password" name="current_password" autocomplete="current-password" required>
            </div>
            <div>
                <label class="form-label" for="new-password">New password (at least 10 characters)</label>
                <input id="new-password" class="form-control" type="password" name="new_password" minlength="10" autocomplete="new-password">
            </div>
            <div>
                <label class="form-label" for="confirm-password">Confirm new password</label>
                <input id="confirm-password" class="form-control" type="password" name="confirm_password" minlength="10" autocomplete="new-password">
            </div>
            <div><button class="btn btn-dark" type="submit">Save profile</button></div>
        </form>
    </div>
</section>
<?php afoot();
