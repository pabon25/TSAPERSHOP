<?php
require __DIR__.'/inc.php';

$buyer = currentBuyer();
$error = '';
$trackedOrder = null;
$trackedItems = [];
$postedText = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(buyerCsrfToken(), $token)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }

    $action = $postedText('action');
    if ($action === 'sign_out') {
        unset($_SESSION['buyer_id']);
        session_regenerate_id(true);
        header('Location: buyer.php');
        exit;
    }

    if ($action === 'sign_in') {
        $email = strtolower($postedText('email'));
        $passwordInput = $_POST['password'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $statement = $pdo->prepare('SELECT id,password FROM buyer_accounts WHERE email=?');
        $statement->execute([$email]);
        $account = $statement->fetch();
        if ($account && password_verify($password, $account['password'])) {
            session_regenerate_id(true);
            $_SESSION['buyer_id'] = (int)$account['id'];
            header('Location: buyer.php');
            exit;
        }
        $error = t('buyerAccountError');
    } elseif ($action === 'sign_up') {
        $name = $postedText('full_name');
        $email = strtolower($postedText('email'));
        $passwordInput = $_POST['password'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $confirmInput = $_POST['confirm_password'] ?? '';
        $confirm = is_string($confirmInput) ? $confirmInput : '';
        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = t('buyerInvalidDetails');
        } elseif (strlen($password) < 10) {
            $error = t('buyerPasswordShort');
        } elseif ($password !== $confirm) {
            $error = t('buyerPasswordMismatch');
        } else {
            $exists = $pdo->prepare('SELECT id FROM buyer_accounts WHERE email=?');
            $exists->execute([$email]);
            if ($exists->fetch()) {
                $error = t('buyerEmailUsed');
            } else {
                try {
                    $create = $pdo->prepare('INSERT INTO buyer_accounts(full_name,email,password) VALUES(?,?,?)');
                    $create->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000') throw $exception;
                    $error = t('buyerEmailUsed');
                }
                if ($error === '') {
                    session_regenerate_id(true);
                    $_SESSION['buyer_id'] = (int)$pdo->lastInsertId();
                    header('Location: buyer.php');
                    exit;
                }
            }
        }
    } elseif ($action === 'track_order') {
        $orderIdInput = $_POST['order_id'] ?? '';
        $orderId = is_string($orderIdInput)
            ? filter_var($orderIdInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])
            : false;
        $phone = $postedText('phone');
        $phoneDigits = preg_replace('/\D+/', '', $phone);
        if ($orderId !== false && $phoneDigits !== '') {
            $findOrder = $pdo->prepare('SELECT id,customer,phone,address,total,status,created_at FROM orders WHERE id=?');
            $findOrder->execute([(int)$orderId]);
            $order = $findOrder->fetch();
            $orderPhoneDigits = $order ? preg_replace('/\D+/', '', (string)$order['phone']) : '';
            if ($order && $orderPhoneDigits !== '' && hash_equals($orderPhoneDigits, $phoneDigits)) {
                $trackedOrder = $order;
                $getItems = $pdo->prepare('SELECT name,price,qty FROM order_items WHERE order_id=? ORDER BY id');
                $getItems->execute([(int)$order['id']]);
                $trackedItems = $getItems->fetchAll();
            }
        }
        if (!$trackedOrder) $error = t('buyerTrackError');
    }
}

$orders = [];
$orderItemsById = [];
if ($buyer) {
    $getOrders = $pdo->prepare('SELECT id,customer,phone,address,total,status,created_at FROM orders WHERE buyer_id=? ORDER BY id DESC LIMIT 50');
    $getOrders->execute([(int)$buyer['id']]);
    $orders = $getOrders->fetchAll();
    if ($orders) {
        $orderIds = array_map(static fn(array $order): int => (int)$order['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $getItems = $pdo->prepare("SELECT order_id,name,price,qty FROM order_items WHERE order_id IN ($placeholders) ORDER BY id");
        $getItems->execute($orderIds);
        foreach ($getItems->fetchAll() as $item) $orderItemsById[(int)$item['order_id']][] = $item;
    }
}

$renderOrder = static function (array $order, array $items): void {
    $status = (string)$order['status'];
    $steps = ['pending','confirmed','delivered'];
    $stepIndex = array_search($status, $steps, true);
    ?>
    <article class="buyer-order card-p p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <span class="buyer-order-kicker"><?=e(t('buyerOrderNumber'))?> #<?= (int)$order['id']?></span>
                <h3 class="h5 mt-1 mb-1"><?=e($order['customer'])?></h3>
                <span class="small text-secondary"><?=e(date('M j, Y · g:i a', strtotime((string)$order['created_at'])))?></span>
            </div>
            <span class="buyer-status buyer-status-<?=e($status)?>"><?=e(ucfirst($status))?></span>
        </div>
        <?php if ($status === 'cancelled'):?>
            <div class="buyer-order-cancelled mt-3"><?=e(t('buyerCancelled'))?></div>
        <?php else:?>
            <div class="buyer-order-progress mt-4" aria-label="<?=e(t('buyerProgress'))?>">
                <?php foreach ($steps as $index=>$step): $complete = $stepIndex !== false && $index <= $stepIndex;?>
                    <div class="buyer-progress-step<?=$complete?' is-complete':''?>"><span><?=$index+1?></span><small><?=e($step === 'delivered' ? t('buyerCompleted') : ucfirst($step))?></small></div>
                <?php endforeach?>
            </div>
        <?php endif?>
        <div class="buyer-order-items mt-3">
            <?php foreach ($items as $item):?>
                <div class="d-flex justify-content-between gap-3 py-2 border-bottom"><span><?=e($item['name'])?> × <?= (int)$item['qty']?></span><span class="text-nowrap"><?=money((int)$item['price']*(int)$item['qty'])?></span></div>
            <?php endforeach?>
        </div>
        <div class="d-flex justify-content-between fw-bold mt-3"><span><?=e(t('buyerTotal'))?></span><span><?=money($order['total'])?></span></div>
        <p class="small text-secondary mt-3 mb-0"><strong><?=e(t('buyerAddress'))?>:</strong> <?=e($order['address'])?></p>
    </article>
    <?php
};

head($buyer ? t('buyerDashboard') : t('buyerAccount'));
?>
<main class="buyer-page container py-4 py-lg-5">
    <section class="buyer-hero mb-4 mb-lg-5">
        <div>
            <span class="buyer-eyebrow">TSAPER SHOP · CUSTOMER CARE</span>
            <h1 class="section-title mb-2"><?=e($buyer ? t('buyerWelcome') : t('buyerAccount'))?></h1>
            <p class="mb-0"><?=e($buyer ? $buyer['full_name'] : t('buyerDescription'))?></p>
        </div>
        <?php if ($buyer):?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?=e(buyerCsrfToken())?>">
                <input type="hidden" name="action" value="sign_out">
                <button type="submit" class="btn btn-outline-light"><?=e(t('buyerSignOut'))?></button>
            </form>
        <?php endif?>
    </section>

    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif?>

    <?php if ($buyer):?>
        <section class="mb-5" aria-labelledby="buyer-orders-title">
            <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
                <div><span class="buyer-eyebrow"><?=e($buyer['email'])?></span><h2 class="h3 mb-0" id="buyer-orders-title"><?=e(t('buyerOrders'))?></h2></div>
                <a class="btn btn-saf" href="<?=$APP_BASE?>/all-products"><?=e(t('continue'))?></a>
            </div>
            <?php if (!$orders):?>
                <div class="buyer-empty card-p p-4 p-md-5 text-center"><p class="mb-3 text-secondary"><?=e(t('buyerNoOrders'))?></p><a class="btn btn-dark" href="<?=$APP_BASE?>/all-products"><?=e(t('buyerOrders'))?></a></div>
            <?php else:?>
                <div class="vstack gap-3"><?php foreach ($orders as $order) $renderOrder($order, $orderItemsById[(int)$order['id']] ?? []);?></div>
            <?php endif?>
        </section>
    <?php else:?>
        <section class="row g-4 mb-5" aria-label="<?=e(t('buyerAccount'))?>">
            <div class="col-lg-6">
                <form method="post" class="buyer-form card-p p-4 p-md-5 h-100">
                    <input type="hidden" name="csrf_token" value="<?=e(buyerCsrfToken())?>">
                    <input type="hidden" name="action" value="sign_in">
                    <span class="buyer-eyebrow"><?=e(t('buyerExistingAccount'))?></span>
                    <h2 class="h3 mb-4"><?=e(t('buyerSignIn'))?></h2>
                    <label class="form-label"><?=e(t('buyerEmail'))?><input class="form-control mt-2" type="email" name="email" required autocomplete="email" value="<?=e($postedText('email'))?>"></label>
                    <label class="form-label"><?=e(t('buyerPassword'))?><input class="form-control mt-2" type="password" name="password" required autocomplete="current-password"></label>
                    <button class="btn btn-dark w-100 mt-2" type="submit"><?=e(t('buyerSignInButton'))?></button>
                </form>
            </div>
            <div class="col-lg-6">
                <form method="post" class="buyer-form card-p p-4 p-md-5 h-100">
                    <input type="hidden" name="csrf_token" value="<?=e(buyerCsrfToken())?>">
                    <input type="hidden" name="action" value="sign_up">
                    <span class="buyer-eyebrow"><?=e(t('buyerNoAccount'))?></span>
                    <h2 class="h3 mb-4"><?=e(t('buyerSignUp'))?></h2>
                    <label class="form-label"><?=e(t('buyerName'))?><input class="form-control mt-2" name="full_name" maxlength="120" required autocomplete="name" value="<?=e($postedText('full_name'))?>"></label>
                    <label class="form-label"><?=e(t('buyerEmail'))?><input class="form-control mt-2" type="email" name="email" maxlength="254" required autocomplete="email" value="<?=e($postedText('email'))?>"></label>
                    <label class="form-label"><?=e(t('buyerPassword'))?><input class="form-control mt-2" type="password" name="password" minlength="10" required autocomplete="new-password"></label>
                    <label class="form-label"><?=e(t('buyerConfirmPassword'))?><input class="form-control mt-2" type="password" name="confirm_password" minlength="10" required autocomplete="new-password"></label>
                    <button class="btn btn-saf w-100 mt-2" type="submit"><?=e(t('buyerCreateButton'))?></button>
                </form>
            </div>
        </section>
    <?php endif?>

    <section class="buyer-track-section" aria-labelledby="buyer-track-title">
        <div class="buyer-track-heading mb-3">
            <span class="buyer-eyebrow"><?=e(t('buyerTrackLink'))?></span>
            <h2 class="h3 mb-1" id="buyer-track-title"><?=e(t('buyerGuestTitle'))?></h2>
            <p class="text-secondary mb-0"><?=e(t('buyerGuestIntro'))?></p>
        </div>
        <form method="post" class="buyer-track-form card-p p-3 p-md-4 mb-4">
            <input type="hidden" name="csrf_token" value="<?=e(buyerCsrfToken())?>">
            <input type="hidden" name="action" value="track_order">
            <div class="row g-3 align-items-end">
                <div class="col-md-4"><label class="form-label"><?=e(t('buyerOrderNumber'))?><input class="form-control mt-2" type="number" min="1" name="order_id" required value="<?=e($postedText('order_id'))?>"></label></div>
                <div class="col-md-5"><label class="form-label"><?=e(t('buyerPhone'))?><input class="form-control mt-2" type="tel" inputmode="tel" name="phone" required autocomplete="tel" value="<?=e($postedText('phone'))?>"></label></div>
                <div class="col-md-3"><button class="btn btn-dark w-100" type="submit"><?=e(t('buyerTrackButton'))?></button></div>
            </div>
        </form>
        <?php if ($trackedOrder) $renderOrder($trackedOrder, $trackedItems);?>
    </section>
</main>
<?php foot();
