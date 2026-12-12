<?php
require __DIR__.'/_h.php';
$role = currentRole();
$userId = currentUserId();
$viewInput = $_GET['view'] ?? 'online';
$view = is_string($viewInput) && in_array($viewInput, ['online','shop','record'], true) ? $viewInput : 'online';
$error = '';
$postedQuantities = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
$postedPrices = is_array($_POST['price'] ?? null) ? $_POST['price'] : [];
$postedCustomer = $_POST['customer'] ?? '';
$postedCustomer = is_string($postedCustomer) ? $postedCustomer : '';
$postedPhone = $_POST['phone'] ?? '';
$postedPhone = is_string($postedPhone) ? $postedPhone : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrfToken(), $submittedToken)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }

    if (($_POST['action'] ?? '') === 'create_sale') {
        $customer = trim($postedCustomer) ?: 'Walk-in customer';
        $phone = trim($postedPhone);
        $quantities = $postedQuantities;
        $prices = $postedPrices;
        $requested = [];
        foreach ($quantities as $productId => $quantity) {
            if (!is_scalar($quantity)) {
                $error = 'Choose valid product quantities.';
                break;
            }
            $productId = filter_var($productId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $quantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
            if ($productId === false || $quantity === false) {
                $error = 'Choose valid product quantities.';
                break;
            }
            if ($quantity > 0) $requested[(int)$productId] = (int)$quantity;
        }
        if (!$requested && $error === '') $error = 'Select at least one product for the sale.';
        $salePrices = [];
        if ($role === 'manager' && $error === '') {
            foreach ($requested as $productId => $quantity) {
                $priceInput = $prices[$productId] ?? null;
                $price = is_scalar($priceInput)
                    ? filter_var($priceInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]])
                    : false;
                if ($price === false) {
                    $error = 'Enter a valid custom price for every selected product.';
                    break;
                }
                $salePrices[$productId] = (int)$price;
            }
        }

        if ($error === '') {
            try {
                $pdo->beginTransaction();
                $getProduct = $pdo->prepare('SELECT id,name_en,category_id,price,stock FROM products WHERE id=?');
                $reduceStock = $pdo->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
                $insertOrder = $pdo->prepare("INSERT INTO orders(customer,phone,address,total,status,created_by,processed_by) VALUES(?,?, 'In-store sale',?,'delivered',?,?)");
                $insertItem = $pdo->prepare('INSERT INTO order_items(order_id,product_id,category_id,name,price,qty) VALUES(?,?,?,?,?,?)');
                $saleItems = [];
                $total = 0;
                foreach ($requested as $productId => $quantity) {
                    $getProduct->execute([$productId]);
                    $product = $getProduct->fetch();
                    if (!$product || $quantity > (int)$product['stock']) {
                        throw new DomainException('A selected product is unavailable or has insufficient stock. Refresh the page and try again.');
                    }
                    $reduceStock->execute([$quantity, $productId, $quantity]);
                    if ($reduceStock->rowCount() !== 1) {
                        throw new DomainException('Stock changed while recording the sale. Refresh the page and try again.');
                    }
                    $unitPrice = $role === 'manager' ? $salePrices[$productId] : (int)$product['price'];
                    $lineTotal = $unitPrice * $quantity;
                    if ($lineTotal > 2147483647 - $total) {
                        throw new DomainException('The sale total is too large to record.');
                    }
                    $total += $lineTotal;
                    $saleItems[] = [$product, $quantity, $unitPrice];
                }
                $insertOrder->execute([$customer, $phone, $total, $userId, $userId]);
                $orderId = (int)$pdo->lastInsertId();
                foreach ($saleItems as [$product, $quantity, $unitPrice]) {
                    $insertItem->execute([$orderId, $product['id'], $product['category_id'], $product['name_en'], $unitPrice, $quantity]);
                }
                $pdo->commit();
                header('Location: orders.php?view=shop&created='.$orderId);
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'The in-store sale could not be saved. Please try again.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'update_status') {
        $orderIdInput = $_POST['id'] ?? null;
        $orderId = is_scalar($orderIdInput) ? filter_var($orderIdInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        $newStatusInput = $_POST['status'] ?? '';
        $newStatus = is_string($newStatusInput) ? $newStatusInput : '';
        $allowed = $role === 'admin'
            ? ['pending','confirmed','delivered','cancelled']
            : ['confirmed','delivered'];
        if ($orderId === false || !in_array($newStatus, $allowed, true)) {
            $error = 'That order update is not permitted.';
        } else {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare('SELECT status FROM orders WHERE id=?');
                $statement->execute([$orderId]);
                $oldStatus = $statement->fetchColumn();
                if ($oldStatus === false) {
                    throw new DomainException('The selected order no longer exists.');
                }
                if ($role === 'manager') {
                    if ($oldStatus === 'confirmed' && $newStatus !== $oldStatus) {
                        throw new DomainException('Only an administrator can edit a confirmed order.');
                    }
                    $managerTransitions = [
                        'pending'=>['confirmed','delivered'],
                        'confirmed'=>[],
                        'delivered'=>[],
                        'cancelled'=>[],
                    ];
                    if ($newStatus !== $oldStatus && !in_array($newStatus, $managerTransitions[$oldStatus] ?? [], true)) {
                        throw new DomainException('Managers can only move an order forward; cancelled or completed orders cannot be reopened.');
                    }
                }
                if ($newStatus !== $oldStatus) {
                    if ($newStatus === 'cancelled') {
                        $items = $pdo->prepare('SELECT product_id,qty FROM order_items WHERE order_id=?');
                        $items->execute([$orderId]);
                        $restoreStock = $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?');
                        foreach ($items as $item) {
                            if ($item['product_id']) $restoreStock->execute([$item['qty'], $item['product_id']]);
                        }
                    } elseif ($oldStatus === 'cancelled') {
                        $items = $pdo->prepare('SELECT product_id,qty FROM order_items WHERE order_id=?');
                        $items->execute([$orderId]);
                        $takeStock = $pdo->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
                        foreach ($items as $item) {
                            if ($item['product_id']) {
                                $takeStock->execute([$item['qty'], $item['product_id'], $item['qty']]);
                                if (!$takeStock->rowCount()) throw new DomainException('Not enough stock to reopen this order.');
                            }
                        }
                    }
                    $pdo->prepare('UPDATE orders SET status=?,processed_by=? WHERE id=?')->execute([$newStatus, $userId, $orderId]);
                }
                $pdo->commit();
                header('Location: orders.php?view='.rawurlencode($view));
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'The order could not be updated. Please try again.';
            }
        }
    } else {
        $error = 'Unknown order action.';
    }
}

$users = $role === 'admin' ? $pdo->query('SELECT id,username,role FROM admins ORDER BY username')->fetchAll() : [];
$selectedUserInput = $_GET['user'] ?? '';
$selectedUser = is_string($selectedUserInput) ? $selectedUserInput : '';
$processedInput = $_GET['processed'] ?? '';
$processed = is_string($processedInput) && $processedInput === 'mine' ? 'mine' : '';
$orderSql = 'SELECT o.*,a.username created_by_name,b.username processed_by_name FROM orders o LEFT JOIN admins a ON a.id=o.created_by LEFT JOIN admins b ON b.id=o.processed_by';
$orderParams = [];
$orderConditions = [];
if ($role === 'admin' && $selectedUser === 'online') {
    $orderConditions[] = 'o.created_by IS NULL';
} elseif ($role === 'admin' && ctype_digit($selectedUser) && (int)$selectedUser > 0) {
    $orderConditions[] = '(o.created_by=? OR o.processed_by=?)';
    $orderParams[] = (int)$selectedUser;
    $orderParams[] = (int)$selectedUser;
} else {
    $selectedUser = '';
}
if ($processed === 'mine') {
    $orderConditions[] = 'o.processed_by=?';
    $orderParams[] = $userId;
}
if ($view === 'online') $orderConditions[] = "o.address<>'In-store sale'";
elseif ($view === 'shop') $orderConditions[] = "o.address='In-store sale'";
if ($orderConditions) $orderSql .= ' WHERE '.implode(' AND ', $orderConditions);
$orderSql .= ' ORDER BY o.id DESC LIMIT 100';
$ordersStatement = $pdo->prepare($orderSql);
$ordersStatement->execute($orderParams);
$orders = $ordersStatement->fetchAll();
$products = $pdo->query('SELECT id,name_en,price,stock FROM products WHERE stock>0 ORDER BY name_en')->fetchAll();
$line = $pdo->prepare('SELECT name,qty FROM order_items WHERE order_id=?');
ahead('Orders');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
 <h1 class="h3 mb-0">Orders</h1>
 <?php if ($role === 'admin'): ?><a class="btn btn-outline-dark" href="reports.php">View reports</a><?php endif?>
</div>
<p class="admin-page-intro">Website orders are shown first. Use the tabs to review counter sales or record a new in-store sale.</p>
<nav class="admin-page-switch mb-4" aria-label="Order views">
 <a class="<?=$view==='online'?'is-active':''?>" href="orders.php?view=online"<?=$view==='online'?' aria-current="page"':''?>>Website orders</a>
 <a class="<?=$view==='shop'?'is-active':''?>" href="orders.php?view=shop"<?=$view==='shop'?' aria-current="page"':''?>>In-store sales</a>
 <a class="<?=$view==='record'?'is-active':''?>" href="orders.php?view=record"<?=$view==='record'?' aria-current="page"':''?>>Record shop sale</a>
</nav>
<?php if (isset($_GET['created'])): ?><div class="alert alert-success">In-store sale #<?=e($_GET['created'])?> recorded and stock updated.</div><?php endif?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif?>

<?php if ($view === 'record'):?>
<section class="card p-3 mb-4" aria-labelledby="new-sale-heading">
<h2 class="h5" id="new-sale-heading">Record an in-store sale</h2>
<?php if (!$products): ?><div class="alert alert-warning mb-0">There are no products currently in stock.</div><?php else:?>
 <form method="post">
  <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
  <input type="hidden" name="action" value="create_sale">
  <div class="row g-3 mb-3">
   <div class="col-md-6"><label class="form-label" for="sale-customer">Customer name <span class="text-secondary">(optional)</span></label><input class="form-control" id="sale-customer" name="customer" maxlength="120" value="<?=e($postedCustomer)?>"></div>
   <div class="col-md-6"><label class="form-label" for="sale-phone">Phone <span class="text-secondary">(optional)</span></label><input class="form-control" id="sale-phone" name="phone" maxlength="30" value="<?=e($postedPhone)?>"></div>
  </div>
  <div class="mb-3">
   <label class="form-label" for="sale-product-search">Search products</label>
   <input class="form-control" id="sale-product-search" type="search" placeholder="Type a product name" aria-controls="sale-products">
   <p class="small text-secondary mt-2 mb-0" id="sale-product-empty" role="status" hidden>No matching products.</p>
  </div>
  <div class="table-responsive">
   <table class="table align-middle mb-3">
    <thead><tr><th>Product</th><th><?=$role === 'manager' ? 'Unit sale price (RWF)' : 'Price'?></th><th>In stock</th><th style="width:130px">Quantity</th></tr></thead>
    <tbody id="sale-products"><?php foreach ($products as $product):?>
     <tr><td><?=e($product['name_en'])?></td><td>
      <?php if ($role === 'manager'):?>
       <label class="visually-hidden" for="sale-price-<?=$product['id']?>">Unit sale price for <?=e($product['name_en'])?> in RWF</label><input class="form-control" id="sale-price-<?=$product['id']?>" type="number" name="price[<?=$product['id']?>]" min="0" max="2147483647" step="1" value="<?=e($postedPrices[$product['id']] ?? $product['price'])?>">
      <?php else:?><?=money($product['price'])?><?php endif?>
     </td><td><?=$product['stock']?></td>
      <td><label class="visually-hidden" for="sale-qty-<?=$product['id']?>">Quantity for <?=e($product['name_en'])?></label><input class="form-control" id="sale-qty-<?=$product['id']?>" type="number" name="qty[<?=$product['id']?>]" min="0" max="<?=$product['stock']?>" value="<?=e($postedQuantities[$product['id']] ?? '0')?>"></td>
     </tr>
    <?php endforeach?></tbody>
   </table>
  </div>
  <button class="btn btn-dark" type="submit">Record sale</button>
 </form>
 <?php endif?>
</section>
<script>
(() => {
 const search = document.getElementById('sale-product-search');
 if (!search) return;
 const rows = Array.from(document.querySelectorAll('#sale-products tr'));
 const emptyMessage = document.getElementById('sale-product-empty');
 search.addEventListener('input', () => {
  const query = search.value.trim().toLocaleLowerCase();
  let visible = 0;
  rows.forEach(row => {
   const matches = row.cells[0].textContent.toLocaleLowerCase().includes(query);
   row.hidden = !matches;
   if (matches) visible++;
  });
  emptyMessage.hidden = visible > 0;
 });
})();
</script>
<?php else:?>

<form method="get" class="row g-2 align-items-end mb-3">
 <input type="hidden" name="view" value="<?=e($view)?>">
 <?php if ($role === 'admin'):?>
 <div class="col-sm-6 col-md-4">
  <label class="form-label" for="filter-user">Filter orders by user</label>
  <select class="form-select" id="filter-user" name="user">
   <option value="">All orders</option>
   <option value="online" <?=$selectedUser==='online'?'selected':''?>>Online / no staff account</option>
   <?php foreach ($users as $user):?><option value="<?=$user['id']?>" <?=$selectedUser===(string)$user['id']?'selected':''?>><?=e($user['username'])?> (<?=e($user['role'])?>)</option><?php endforeach?>
  </select>
 </div>
 <?php endif?>
 <div class="col-sm-6 col-md-4">
  <label class="form-label" for="filter-processed">Processed orders</label>
  <select class="form-select" id="filter-processed" name="processed">
   <option value="" <?=$processed===''?'selected':''?>>All orders</option>
   <option value="mine" <?=$processed==='mine'?'selected':''?>>Orders I processed</option>
  </select>
 </div>
 <div class="col-auto"><button class="btn btn-outline-dark">Filter</button></div>
</form>

<h2 class="h5 mb-3">Order records</h2>
<?php if (!$orders):?><div class="card p-4 text-secondary">No orders found.</div><?php endif?>
<?php foreach ($orders as $order):
 $line->execute([$order['id']]);
 $items = $line->fetchAll();
 $statuses = $role === 'admin' ? ['pending','confirmed','delivered','cancelled'] : ['pending','confirmed','delivered'];
 $managerLocked = $role === 'manager' && in_array($order['status'], ['confirmed','delivered','cancelled'], true);
?>
<article class="card p-3 mb-2">
 <div class="d-flex justify-content-between flex-wrap gap-2">
  <div><b>#<?=$order['id']?> &middot; <?=e($order['customer'])?></b><?php if ($order['phone'] !== ''):?> &middot; <?=e($order['phone'])?><?php endif?><br>
   <small><?=e($order['address'])?> &middot; <?=e($order['created_at'])?></small><br>
   <small class="text-secondary">Created by: <?=e($order['created_by_name'] ?: 'Online customer')?><?php if ($order['processed_by_name']):?> &middot; Last processed by: <?=e($order['processed_by_name'])?><?php endif?></small>
  </div>
  <div class="text-end"><strong><?=money($order['total'])?></strong><br><small><?=e($order['status'])?></small></div>
 </div>
 <ul class="mb-2 mt-2"><?php foreach ($items as $item):?><li><?=e($item['name'])?> &times; <?=$item['qty']?></li><?php endforeach?></ul>
 <form method="post" class="d-flex gap-2 align-items-center">
  <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
  <input type="hidden" name="action" value="update_status">
  <input type="hidden" name="id" value="<?=$order['id']?>">
  <label class="form-label mb-0" for="status-<?=$order['id']?>">Status</label>
  <select id="status-<?=$order['id']?>" name="status" class="form-select form-select-sm" style="max-width:180px" <?=$managerLocked?'disabled':''?>>
   <?php if ($role === 'manager' && $order['status'] === 'cancelled'):?><option selected>Cancelled</option><?php endif?>
   <?php foreach ($statuses as $status):?><option value="<?=$status?>" <?=$order['status']===$status?'selected':''?>><?=ucfirst($status)?></option><?php endforeach?>
  </select>
  <button class="btn btn-sm btn-outline-dark" type="submit" <?=$managerLocked?'disabled':''?>>Update</button>
 </form>
</article>
<?php endforeach?>
<?php endif?>
<?php afoot();
