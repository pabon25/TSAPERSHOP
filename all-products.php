<?php
require __DIR__.'/inc.php';
$query = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$sql = 'SELECT p.*,c.name_en category_en,c.name_rw category_rw FROM products p LEFT JOIN categories c ON c.id=p.category_id';
$args = [];
if ($query !== '') {
    $sql .= ' WHERE p.name_en LIKE ? OR p.name_rw LIKE ? OR p.description LIKE ? OR p.description_rw LIKE ?';
    array_push($args, "%$query%", "%$query%", "%$query%", "%$query%");
}
$sql .= ' ORDER BY p.id DESC';
$statement = $pdo->prepare($sql);
$statement->execute($args);
$products = $statement->fetchAll();
head(t('allProducts'), 'Browse all clothing, cosmetics, and beauty products at TSAPER SHOP in NYAGATARE, with delivery across Rwanda.');
?>
<main class="container all-products-page pb-5">
    <section class="all-products-heading" aria-labelledby="all-products-title">
        <div>
            <small><?=e(t('featured'))?></small>
            <h1 class="section-title mb-2" id="all-products-title"><?=e(t('allProducts'))?></h1>
            <p class="text-secondary mb-0"><?=count($products)?> <?=e(t('items'))?></p>
        </div>
        <form class="all-products-search" method="get" role="search">
            <label class="visually-hidden" for="all-products-search"><?=e(t('search'))?></label>
            <input id="all-products-search" class="form-control" type="search" name="q" value="<?=e($query)?>" placeholder="<?=e(t('search'))?>">
            <button class="btn btn-saf" type="submit"><?=e(t('search'))?></button>
        </form>
    </section>
    <?php if(!$products):?><p class="product-empty-state"><?=e(t('none'))?></p><?php endif?>
    <div class="product-grid"><?php foreach($products as $product)productCard($product)?></div>
</main>
<?php foot();
