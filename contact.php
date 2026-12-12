<?php
require __DIR__.'/inc.php';

$name = '';
$email = '';
$subject = '';
$message = '';
$error = '';
$sent = !empty($_SESSION['contact_sent']);
$autoReplyFailed = !empty($_SESSION['contact_auto_reply_failed']);
unset($_SESSION['contact_sent']);
unset($_SESSION['contact_auto_reply_failed']);
$localConfig = [];
$localConfigValid = true;
if (is_file(__DIR__.'/.env')) {
    $parsedConfig = parse_ini_file(__DIR__.'/.env', false, INI_SCANNER_RAW);
    if (is_array($parsedConfig)) {
        $localConfig = $parsedConfig;
    } else {
        error_log('TSAPER SHOP contact email configuration could not be read from .env');
        $localConfigValid = false;
    }
}
$configValue = static function (string $name, string $default = '') use (&$localConfig): string {
    $environmentValue = getenv($name);
    if ($environmentValue !== false && $environmentValue !== '') return (string)$environmentValue;
    return (string)($localConfig[$name] ?? $default);
};
$smtpUsername = trim($configValue('SMTP_USERNAME', 'rwandanpd@gmail.com'));
$recipientOverride = trim($configValue('CONTACT_EMAIL_TO'));
$recipients = [];
if ($recipientOverride !== '') {
    if (filter_var($recipientOverride, FILTER_VALIDATE_EMAIL)) $recipients[] = $recipientOverride;
} else {
    $adminEmails = $pdo->query("SELECT email FROM admins WHERE role='admin' AND email IS NOT NULL AND email<>''")
        ->fetchAll(PDO::FETCH_COLUMN);
    foreach ($adminEmails as $adminEmail) {
        $adminEmail = trim((string)$adminEmail);
        if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $recipients[] = $adminEmail;
    }
}
$emailConfigured = is_file(__DIR__.'/vendor/autoload.php')
    && $localConfigValid
    && filter_var($smtpUsername, FILTER_VALIDATE_EMAIL)
    && $configValue('SMTP_PASSWORD') !== ''
    && count($recipients) > 0;

if (empty($_SESSION['contact_csrf'])) $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
$posted = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $posted('name');
    $email = $posted('email');
    $subject = $posted('subject');
    $message = $posted('message');
    $token = $posted('csrf_token');

    if (!hash_equals((string)$_SESSION['contact_csrf'], $token)) {
        http_response_code(400);
        $error = t('contactSendError');
    } elseif ($posted('website') !== '') {
        http_response_code(400);
        $error = t('contactSendError');
    } elseif (isset($_SESSION['contact_last_sent']) && time() - (int)$_SESSION['contact_last_sent'] < 30) {
        $error = t('contactWait');
    } elseif (
        $name === '' || strlen($name) > 300
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
        || $subject === '' || strlen($subject) > 480
        || $message === '' || strlen($message) > 20000
    ) {
        $error = t('contactValidation');
    } elseif (!$emailConfigured) {
        $error = t('contactSendingUnavailable');
    } else {
        require_once __DIR__.'/vendor/autoload.php';

        $smtpPassword = $configValue('SMTP_PASSWORD');
        $configureMailer = static function (PHPMailer\PHPMailer\PHPMailer $outgoingMailer) use ($configValue, $smtpUsername, $smtpPassword): void {
            $outgoingMailer->isSMTP();
            $outgoingMailer->Host = $configValue('SMTP_HOST', 'smtp.gmail.com');
            $outgoingMailer->SMTPAuth = true;
            $outgoingMailer->Username = $smtpUsername;
            $outgoingMailer->Password = $smtpPassword;
            $outgoingMailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $outgoingMailer->Port = (int)$configValue('SMTP_PORT', '587');
            $outgoingMailer->Timeout = 15;
            $outgoingMailer->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
        };
        $mailer = new PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $configureMailer($mailer);
            $mailer->setFrom($smtpUsername, 'TSAPER SHOP');
            foreach ($recipients as $recipient) $mailer->addAddress($recipient);
            $mailer->addReplyTo($email, $name);
            $mailer->Subject = '[TSAPER SHOP contact] '.$subject;
            $mailer->isHTML(true);
            $mailer->Body = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
                .'<body style="margin:0;padding:32px 12px;background-color:#f3f5f1;font-family:Arial,Helvetica,sans-serif;color:#24352d;">'
                .'<div style="display:none;max-height:0;overflow:hidden;opacity:0;">New message received through the TSAPER SHOP contact form.</div>'
                .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:620px;margin:0 auto;background-color:#ffffff;border:1px solid #e4e9e3;border-radius:12px;overflow:hidden;">'
                .'<tr><td align="center" style="padding:28px 24px;background-color:#0F5A54;">'
                .'<div style="font-size:20px;line-height:1.3;font-weight:bold;letter-spacing:2px;color:#ffffff;">TSAPER SHOP<span style="color:#F0784B;">.</span></div>'
                .'<div style="margin-top:6px;font-size:11px;line-height:1.5;letter-spacing:2px;color:#dce8df;">STYLE · BEAUTY · LUXURY</div>'
                .'</td></tr>'
                .'<tr><td style="padding:30px 28px 12px;">'
                .'<div style="font-size:11px;line-height:1.5;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#78877d;">CONTACT FORM MESSAGE</div>'
                .'<h1 style="margin:8px 0 0;font-size:24px;line-height:1.3;color:#0F5A54;">'.e($subject).'</h1>'
                .'<p style="margin:10px 0 0;font-size:14px;line-height:1.7;color:#5c6b62;">A customer has sent a message to your shop.</p>'
                .'</td></tr>'
                .'<tr><td style="padding:12px 28px 30px;">'
                .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">'
                .'<tr><td width="100" style="padding:12px 10px 12px 0;border-bottom:1px solid #e9ede8;font-size:12px;font-weight:bold;color:#78877d;">NAME</td><td style="padding:12px 0;border-bottom:1px solid #e9ede8;font-size:14px;line-height:1.6;color:#24352d;">'.e($name).'</td></tr>'
                .'<tr><td width="100" style="padding:12px 10px 12px 0;border-bottom:1px solid #e9ede8;font-size:12px;font-weight:bold;color:#78877d;">EMAIL</td><td style="padding:12px 0;border-bottom:1px solid #e9ede8;font-size:14px;line-height:1.6;"><a href="mailto:'.e($email).'" style="color:#0F5A54;text-decoration:underline;">'.e($email).'</a></td></tr>'
                .'<tr><td width="100" style="padding:12px 10px 12px 0;border-bottom:1px solid #e9ede8;font-size:12px;font-weight:bold;color:#78877d;">SUBJECT</td><td style="padding:12px 0;border-bottom:1px solid #e9ede8;font-size:14px;line-height:1.6;color:#24352d;">'.e($subject).'</td></tr>'
                .'</table>'
                .'<div style="margin-top:22px;padding:18px 20px;background-color:#f6f8f5;border-left:3px solid #F0784B;border-radius:4px;">'
                .'<div style="margin-bottom:8px;font-size:11px;line-height:1.5;font-weight:bold;letter-spacing:1px;color:#78877d;">MESSAGE</div>'
                .'<div style="font-size:14px;line-height:1.8;color:#24352d;">'.nl2br(e($message)).'</div>'
                .'</div>'
                .'<p style="margin:22px 0 0;font-size:13px;line-height:1.7;color:#5c6b62;">Reply directly to this email to respond to the customer.</p>'
                .'</td></tr>'
                .'<tr><td align="center" style="padding:18px 24px;background-color:#f6f8f5;border-top:1px solid #e9ede8;font-size:11px;line-height:1.7;color:#78877d;">TSAPER SHOP · NYAGATARE NEAR BUS PARK<br>Shop style. Feel confident.</td></tr>'
                .'</table></body></html>';
            $mailer->AltBody = "TSAPER SHOP — CONTACT FORM MESSAGE\n\n"
                ."Subject: $subject\nName: $name\nEmail: $email\n\n$message\n\n"
                .'Reply directly to this email to respond to the customer.';
            $mailer->send();

            $autoReply = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $configureMailer($autoReply);
                $autoReply->setFrom($smtpUsername, 'TSAPER SHOP — No replies');
                $autoReply->addAddress($email, $name);
                $autoReply->Subject = t('contactAutoReplySubject');
                $autoReply->isHTML(true);
                $autoReply->addCustomHeader('Auto-Submitted', 'auto-replied');
                $autoReply->Body = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
                    .'<body style="margin:0;padding:32px 12px;background-color:#f3f5f1;font-family:Arial,Helvetica,sans-serif;color:#24352d;">'
                    .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;margin:0 auto;background-color:#ffffff;border:1px solid #e4e9e3;border-radius:12px;overflow:hidden;">'
                    .'<tr><td align="center" style="padding:26px 24px;background-color:#0F5A54;">'
                    .'<div style="font-size:20px;line-height:1.3;font-weight:bold;letter-spacing:2px;color:#ffffff;">TSAPER SHOP<span style="color:#F0784B;">.</span></div>'
                    .'<div style="margin-top:6px;font-size:11px;line-height:1.5;letter-spacing:2px;color:#dce8df;">STYLE · BEAUTY · LUXURY</div>'
                    .'</td></tr>'
                    .'<tr><td style="padding:32px 30px;">'
                    .'<h1 style="margin:0 0 18px;font-size:23px;line-height:1.35;color:#0F5A54;">'.e(t('contactAutoReplyHeading')).'</h1>'
                    .'<p style="margin:0 0 14px;font-size:15px;line-height:1.8;color:#24352d;">'.e(t('contactAutoReplyGreeting')).' '.e($name).',</p>'
                    .'<p style="margin:0 0 20px;font-size:15px;line-height:1.8;color:#5c6b62;">'.e(t('contactAutoReplyReceived')).'</p>'
                    .'<div style="padding:16px 18px;background-color:#f6f8f5;border-left:3px solid #F0784B;border-radius:4px;font-size:14px;line-height:1.8;color:#45544b;">'
                    .'<strong style="color:#0F5A54;">'.e(t('contactAutoReplyNoReply')).'</strong><br>'.e(t('contactAutoReplyFollowUp'))
                    .'</div>'
                    .'<p style="margin:24px 0 0;font-size:14px;line-height:1.7;color:#5c6b62;">'.e(t('contactAutoReplySignoff')).'<br><strong style="color:#0F5A54;">TSAPER SHOP</strong></p>'
                    .'</td></tr>'
                    .'<tr><td align="center" style="padding:17px 24px;background-color:#f6f8f5;border-top:1px solid #e9ede8;font-size:11px;line-height:1.7;color:#78877d;">NYAGATARE NEAR BUS PARK</td></tr>'
                    .'</table></body></html>';
                $autoReply->AltBody = t('contactAutoReplyHeading')."\n\n"
                    .t('contactAutoReplyGreeting').' '.$name.",\n\n"
                    .t('contactAutoReplyReceived')."\n\n"
                    .t('contactAutoReplyNoReply')."\n"
                    .t('contactAutoReplyFollowUp')."\n\n"
                    .t('contactAutoReplySignoff')."\nTSAPER SHOP";
                $autoReply->send();
            } catch (PHPMailer\PHPMailer\Exception $exception) {
                error_log('TSAPER SHOP contact auto-reply could not be sent: '.$autoReply->ErrorInfo);
                $_SESSION['contact_auto_reply_failed'] = true;
            }

            $_SESSION['contact_last_sent'] = time();
            $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
            $_SESSION['contact_sent'] = true;
            header('Location: '.$APP_BASE.'/contact.php');
            exit;
        } catch (PHPMailer\PHPMailer\Exception $exception) {
            error_log('TSAPER SHOP contact email could not be sent: '.$mailer->ErrorInfo);
            $error = t('contactSendError');
        }
    }
}

$whatsappUrl = 'https://wa.me/'.WA.'?text='.rawurlencode(t('contactWhatsappMessage'));
head(t('contact'), t('contactIntro'));
?>
<main class="contact-page container py-4 py-lg-5">
    <section class="contact-intro" aria-labelledby="contact-title">
        <div>
            <span class="contact-eyebrow"><?=e(t('contactEyebrow'))?></span>
            <h1 class="contact-title" id="contact-title"><?=e(t('contactTitle'))?></h1>
            <p><?=e(t('contactIntro'))?></p>
        </div>
        <a class="contact-back-link" href="<?=$APP_BASE?>/index.php#collection"><span class="contact-back-icon" aria-hidden="true">←</span><?=e(t('contactBack'))?></a>
    </section>

    <div class="contact-layout">
        <aside class="contact-aside">
            <div class="contact-whatsapp-card">
                <span class="contact-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M20.5 11.6a8.45 8.45 0 0 1-12.5 7.45L3 20l1-4.85a8.5 8.5 0 1 1 16.5-3.55Z"/><path d="M8.1 7.7c.25-.48.52-.49.77-.5h.53c.17 0 .4.06.52.42l.7 1.68c.08.2.05.4-.08.57l-.55.68c-.15.17-.31.34-.13.65a6.8 6.8 0 0 0 1.26 1.55 5.7 5.7 0 0 0 1.77 1.07c.33.13.51.11.7-.1l.8-.94c.2-.23.42-.27.68-.17l1.63.78c.27.13.44.2.5.31.06.12.06.69-.16 1.36-.23.67-1.37 1.3-1.9 1.35-.5.05-1.13.07-1.83-.16a14.8 14.8 0 0 1-2.4-1.1c-1.32-.77-2.18-1.72-2.44-2.06-.26-.34-1.08-1.44-1.08-2.74 0-1.3.68-1.94.91-2.2Z"/></svg>
                </span>
                <span class="contact-card-overline">WHATSAPP</span>
                <h2><?=e(t('contactWhatsapp'))?></h2>
                <p><?=e(t('contactWhatsappHint'))?></p>
                <a class="btn contact-whatsapp-button" href="<?=e($whatsappUrl)?>" target="_blank" rel="noopener noreferrer">
                    <?=e(t('contactWhatsapp'))?> <span aria-hidden="true">↗</span>
                </a>
                <span class="contact-phone">+250 792 359 800</span>
            </div>
            <div class="contact-response-note">
                <span aria-hidden="true">⌖</span>
                <p><strong><?=e(t('shopLocationTitle'))?>:</strong><br><?=e(t('shopLocation'))?></p>
            </div>
            <div class="contact-response-note">
                <span aria-hidden="true">✳</span>
                <p><?=e(t('contactSetupNote'))?></p>
            </div>
        </aside>

        <section class="contact-form-card" aria-labelledby="contact-form-title">
            <div class="contact-form-heading">
                <span class="contact-card-icon contact-email-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                </span>
                <div><span class="contact-card-overline"><?=e(t('contact'))?></span><h2 id="contact-form-title"><?=e(t('contactEmailTitle'))?></h2></div>
            </div>
            <p class="contact-form-intro"><?=e(t('contactEmailHint'))?></p>
            <?php if($sent):?><div class="alert alert-success" role="status"><?=e(t('contactSent'))?></div><?php endif?>
            <?php if($sent&&$autoReplyFailed):?><div class="alert alert-warning" role="status"><?=e(t('contactAutoReplyError'))?></div><?php endif?>
            <?php if($error!==''):?><div class="alert <?=$emailConfigured?'alert-danger':'alert-warning'?>" role="alert"><?=e($error)?></div><?php endif?>
            <form class="contact-form" method="post" action="<?=$APP_BASE?>/contact.php">
                <input type="hidden" name="csrf_token" value="<?=e($_SESSION['contact_csrf'])?>">
                <div class="contact-honeypot" aria-hidden="true"><label for="contact-website">Website</label><input id="contact-website" name="website" tabindex="-1" autocomplete="off"></div>
                <div class="contact-form-row">
                    <label><?=e(t('contactName'))?><input class="form-control" name="name" value="<?=e($name)?>" maxlength="100" autocomplete="name" required></label>
                    <label><?=e(t('contactEmail'))?><input class="form-control" type="email" name="email" value="<?=e($email)?>" maxlength="254" autocomplete="email" required></label>
                </div>
                <label><?=e(t('contactSubject'))?><input class="form-control" name="subject" value="<?=e($subject)?>" maxlength="120" placeholder="<?=e(t('contactSubjectPlaceholder'))?>" required></label>
                <label><?=e(t('contactMessage'))?><textarea class="form-control" name="message" rows="6" maxlength="5000" placeholder="<?=e(t('contactMessagePlaceholder'))?>" required><?=e($message)?></textarea></label>
                <button class="btn contact-submit" type="submit"<?=$emailConfigured?'':' disabled'?>><?=e(t('contactSend'))?> <span aria-hidden="true">→</span></button>
            </form>
            <?php if(!$emailConfigured&&$error===''):?><p class="contact-config-note"><?=e(t('contactSendingUnavailable'))?></p><?php endif?>
        </section>
    </div>
</main>
<?php foot();
