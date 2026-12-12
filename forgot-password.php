<?php
require __DIR__.'/_h.php';

$message = '';
$error = '';
$tokenInput = $_GET['token'] ?? '';
$token = is_string($tokenInput) ? $tokenInput : '';
$reset = $token !== '';
$validReset = false;
if ($reset) {
    $check = $pdo->prepare('SELECT id,admin_id FROM admin_password_resets WHERE token_hash=? AND expires_at>CURRENT_TIMESTAMP LIMIT 1');
    $check->execute([hash('sha256', $token)]);
    $resetRow = $check->fetch();
    $validReset = (bool)$resetRow;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrfToken(), $submittedToken)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }
    if (($_POST['action'] ?? '') === 'reset') {
        $postedToken = $_POST['token'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!is_string($postedToken) || !is_string($password) || !is_string($confirm)) {
            $error = 'Enter a new password.';
        } else {
            $check = $pdo->prepare('SELECT id,admin_id FROM admin_password_resets WHERE token_hash=? AND expires_at>CURRENT_TIMESTAMP LIMIT 1');
            $check->execute([hash('sha256', $postedToken)]);
            $resetRow = $check->fetch();
            if (!$resetRow) $error = 'This reset link has expired or was already used. Request a new one.';
            elseif (strlen($password) < 10) $error = 'Use a password with at least 10 characters.';
            elseif ($password !== $confirm) $error = 'The passwords do not match.';
            else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE admins SET password=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $resetRow['admin_id']]);
                $pdo->prepare('DELETE FROM admin_password_resets WHERE admin_id=?')->execute([$resetRow['admin_id']]);
                $pdo->commit();
                $message = 'Your password has been reset. You can now sign in.';
                $reset = false;
                $validReset = false;
            }
        }
    } else {
        $emailInput = $_POST['email'] ?? '';
        $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $find = $pdo->prepare('SELECT id,email FROM admins WHERE email=? AND is_active=1 LIMIT 1');
            $find->execute([$email]);
            $account = $find->fetch();
            if ($account && $account['email']) {
                $rawToken = bin2hex(random_bytes(32));
                $pdo->prepare('DELETE FROM admin_password_resets WHERE admin_id=?')->execute([$account['id']]);
                $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+1 hour')->format('Y-m-d H:i:s');
                $pdo->prepare('INSERT INTO admin_password_resets(admin_id,token_hash,expires_at) VALUES(?,?,?)')->execute([$account['id'],hash('sha256',$rawToken),$expiresAt]);
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $base = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/forgot-password.php')),'/');
                $link = $scheme.'://'.$host.$base.'/forgot-password.php?token='.rawurlencode($rawToken);
                $subject = 'Reset your TSAPER SHOP admin password';
                $body = "A password reset was requested for your shop admin account.\n\nUse this link within one hour:\n$link\n\nIf you did not request this, you can ignore this email.";
                $mailSent = false;
                $mailConfig = is_file(__DIR__.'/.env') ? parse_ini_file(__DIR__.'/.env', false, INI_SCANNER_RAW) : [];
                $mailConfig = is_array($mailConfig) ? $mailConfig : [];
                $configValue = static function(string $key, string $default='') use ($mailConfig): string {
                    $environmentValue = getenv($key);
                    return $environmentValue !== false && $environmentValue !== '' ? (string)$environmentValue : (string)($mailConfig[$key] ?? $default);
                };
                $smtpUsername = trim($configValue('SMTP_USERNAME'));
                if (is_file(__DIR__.'/vendor/autoload.php') && filter_var($smtpUsername,FILTER_VALIDATE_EMAIL) && $configValue('SMTP_PASSWORD') !== '') {
                    require_once __DIR__.'/vendor/autoload.php';
                    try {
                        $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
                        $mailer->isSMTP();
                        $mailer->Host = $configValue('SMTP_HOST','smtp.gmail.com');
                        $mailer->SMTPAuth = true;
                        $mailer->Username = $smtpUsername;
                        $mailer->Password = $configValue('SMTP_PASSWORD');
                        $mailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                        $mailer->Port = (int)$configValue('SMTP_PORT','587');
                        $mailer->Timeout = 15;
                        $mailer->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
                        $mailer->setFrom($smtpUsername,'TSAPER SHOP');
                        $mailer->addAddress($account['email']);
                        $mailer->Subject = $subject;
                        $mailer->Body = $body;
                        $mailer->send();
                        $mailSent = true;
                    } catch (Throwable $exception) {
                        error_log('Admin password reset email could not be sent: '.$exception->getMessage());
                    }
                }
                if (!$mailSent) {
                    $pdo->prepare('DELETE FROM admin_password_resets WHERE admin_id=?')->execute([$account['id']]);
                    error_log('Admin password reset email is not configured or could not be delivered.');
                }
            }
        }
        $message = 'If an active admin account uses that email, a reset link has been sent.';
    }
}

ahead('Reset admin password');
?>
<section class="admin-login-wrap">
 <form method="post" class="card admin-login-card vstack gap-3">
  <span class="admin-login-eyebrow">TSAPER SHOP &middot; ADMIN</span>
  <h1 class="h3 mb-0"><?=$reset?'Choose a new password':'Forgot password?'?></h1>
  <?php if($error):?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif?>
  <?php if($message):?><div class="alert alert-info" role="status"><?=e($message)?></div><?php endif?>
  <?php if($reset && $validReset):?>
   <p class="text-secondary mb-0">Choose a new password for your admin account.</p>
   <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="<?=e($token)?>">
   <label class="form-label mb-0">New password<input class="form-control mt-2" type="password" name="password" minlength="10" autocomplete="new-password" required></label>
   <label class="form-label mb-0">Confirm password<input class="form-control mt-2" type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></label>
   <button class="btn btn-dark" type="submit">Reset password</button>
  <?php elseif($reset):?>
   <p class="text-secondary">This reset link has expired or was already used. Request a new link below.</p>
   <a class="btn btn-outline-dark" href="forgot-password.php">Request a new link</a>
  <?php else:?>
   <p class="text-secondary mb-0">Enter the email address on your admin account. We’ll email a one-hour reset link if it matches.</p>
   <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="request">
   <label class="form-label mb-0">Email address<input class="form-control mt-2" type="email" name="email" autocomplete="email" required></label>
   <button class="btn btn-dark" type="submit">Send reset link</button>
  <?php endif?>
  <a class="small text-center" href="admin/index.php">Back to sign in</a>
 </form>
</section>
<?php afoot();
