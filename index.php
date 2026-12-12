<?php
require __DIR__.'/inc.php';
$cat=(int)($_GET['c']??0);$q=trim($_GET['q']??'');$slug=trim($_GET['slug']??'');
$categories=categories($pdo);$activeCategory=null;if($slug!==''){foreach($categories as $c)if($c['slug']===$slug){$cat=(int)$c['id'];$activeCategory=$c;break;}}elseif($cat){foreach($categories as $c)if((int)$c['id']===$cat){$activeCategory=$c;break;}}
$categoryName=$activeCategory?($L==='rw'&&!empty($activeCategory['name_rw'])?$activeCategory['name_rw']:$activeCategory['name_en']):'';
$categoryDescription=$activeCategory?('Shop '.$activeCategory['name_en'].' at TSAPER SHOP in NYAGATARE. Browse '.$activeCategory['name_en'].' products with delivery across Rwanda.'):null;
$categoryCanonical=$activeCategory?'/category/'.rawurlencode($activeCategory['slug']):null;
$where=[];$args=[];if($cat){$where[]='p.category_id=?';$args[]=$cat;}if($q!==''){$where[]='(p.name_en LIKE ? OR p.name_rw LIKE ? OR p.description LIKE ? OR p.description_rw LIKE ?)';array_push($args,"%$q%","%$q%","%$q%","%$q%");}
$sql='SELECT p.*,c.name_en category_en,c.name_rw category_rw FROM products p LEFT JOIN categories c ON c.id=p.category_id';if($where)$sql.=' WHERE '.implode(' AND ',$where);$sql.=' ORDER BY p.id DESC';$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();
$categoryCards=$pdo->query("SELECT c.id,c.name_en,c.name_rw,c.slug,
    (SELECT p.image FROM products p WHERE p.category_id=c.id AND p.image IS NOT NULL AND p.image<>'' ORDER BY p.id DESC LIMIT 1) image
    FROM categories c WHERE c.active=1 ORDER BY c.sort_order,c.name_en")->fetchAll();
$popular=$pdo->query("SELECT p.*,c.name_en category_en,c.name_rw category_rw,COALESCE(SUM(CASE WHEN o.status<>'cancelled' THEN i.qty ELSE 0 END),0) sold FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN order_items i ON i.product_id=p.id LEFT JOIN orders o ON o.id=i.order_id GROUP BY p.id ORDER BY sold DESC,p.id DESC LIMIT 10")->fetchAll();
head($activeCategory?$categoryName:t('shop'),$categoryDescription,$categoryCanonical);?>
<header class="hero mb-4">
    <div class="container hero-inner">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6">
                <div class="hero-kicker mb-2">TSAPER SHOP · NYAGATARE</div>
                <h1 class="mb-2"><?=e(t('hero'))?></h1>
                <p class="lead opacity-75 mt-2 mb-4"><?=e(t('sub'))?></p>
                <a class="btn btn-saf px-4 mb-4" href="#collection"><?=e(t('browse'))?> <span aria-hidden="true">→</span></a>
                <form class="hero-search hero-search--modern" method="get" role="search">
                    <label for="product-search"><?=e(t('search'))?></label>
                    <input type="hidden" name="c" value="<?=$cat?>">
                    <div class="hero-search-field">
                        <svg class="hero-search-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 4.2 4.2"></path></svg>
                        <input id="product-search" class="form-control" type="search" name="q" value="<?=e($q)?>" placeholder="<?=e(t('search'))?>" aria-label="<?=e(t('search'))?>">
                        <button class="btn btn-saf hero-search-submit" type="submit"><span><?=e(t('search'))?></span><span aria-hidden="true">→</span></button>
                    </div>
                </form>
            </div>
            <div class="col-lg-6">
                <div class="hero-showcase" aria-label="<?=e(t('popular'))?>">
                    <span class="hero-showcase-orbit hero-showcase-orbit-one" aria-hidden="true"></span>
                    <span class="hero-showcase-orbit hero-showcase-orbit-two" aria-hidden="true"></span>
                    <span class="hero-floating-accent hero-floating-accent-one" aria-hidden="true">✦</span>
                    <span class="hero-floating-accent hero-floating-accent-two" aria-hidden="true">✧</span>
                    <?php foreach(array_slice($popular,0,2) as $i=>$r):?>
                        <a class="hero-product hero-product-<?=$i+1?>" href="<?=e(productUrl($r))?>" aria-label="<?=e(t('details'))?>: <?=e(pname($r))?>">
                            <img src="<?=!empty($r['image'])?$APP_BASE.'/uploads/'.e($r['image']):'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"><rect width="4" height="4" fill="#e8ece6"/></svg>')?>" alt="" loading="eager">
                            <span class="hero-product-info"><span><?=e(pname($r))?></span><strong><?=money($r['price'])?></strong></span>
                        </a>
                    <?php endforeach?>
                    <span class="hero-showcase-note" aria-hidden="true">RWANDA · STYLE</span>
                </div>
            </div>
        </div>
    </div>
</header>
<main class="container pb-5">
    <section class="category-showcase-section mb-5" aria-labelledby="category-showcase-heading">
        <div class="collection-heading">
            <div><small><?=e(t('categories'))?></small><h2 class="section-title mb-0" id="category-showcase-heading"><?=e(t('shopByCategory'))?></h2></div>
        </div>
        <div class="category-showcase-grid">
            <?php foreach($categoryCards as $category):?>
                <a class="category-showcase-card reveal" href="<?=$APP_BASE?>/category/<?=rawurlencode($category['slug'])?>#collection">
                    <img src="<?=!empty($category['image'])?$APP_BASE.'/uploads/'.e($category['image']):'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 3"><rect width="4" height="3" fill="#e8ece6"/></svg>')?>" alt="" loading="lazy">
                    <span class="category-showcase-overlay">
                        <strong><?=e($L==='rw'&&!empty($category['name_rw'])?$category['name_rw']:$category['name_en'])?></strong>
                        <span><?=e(t('exploreCategory'))?> <span aria-hidden="true">→</span></span>
                    </span>
                </a>
            <?php endforeach?>
        </div>
    </section>
    <section class="popular-section mb-5" aria-labelledby="popular-heading">
        <div class="popular-section-heading">
            <div><small><?=e(t('discover'))?></small><h2 class="section-title mb-0" id="popular-heading"><?=e(t('popular'))?></h2></div>
        </div>
        <div class="popular-grid">
            <?php foreach($popular as $r)productCard($r,true)?>
        </div>
    </section>
    <script>
        (function () {
            const grid = document.querySelector(".popular-grid");
            if (!grid) return;

            const items = Array.from(grid.children);
            const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
            let timer;

            function updateAutoplay() {
                window.clearInterval(timer);
                if (reducedMotion.matches || items.length < 2) return;

                timer = window.setInterval(function () {
                    const bounds = grid.getBoundingClientRect();
                    if (document.hidden || bounds.bottom <= 0 || bounds.top >= window.innerHeight) return;

                    let currentIndex = 0;
                    let closestDistance = Infinity;
                    items.forEach(function (item, index) {
                        const distance = Math.abs(item.getBoundingClientRect().left - bounds.left);
                        if (distance < closestDistance) {
                            closestDistance = distance;
                            currentIndex = index;
                        }
                    });

                    const next = items[(currentIndex + 1) % items.length];
                    const left = next.getBoundingClientRect().left - bounds.left + grid.scrollLeft;
                    grid.scrollTo({ left: left, behavior: "smooth" });
                }, 3500);
            }

            reducedMotion.addEventListener("change", updateAutoplay);
            updateAutoplay();
        })();
    </script>
    <section id="collection" aria-labelledby="collection-heading">
        <div class="collection-heading">
            <div><small><?=e(t('categories'))?></small><h2 class="section-title mb-0" id="collection-heading"><?=e($activeCategory?$categoryName:t('featured'))?></h2></div>
            <a class="collection-view-all" href="<?=$APP_BASE?>/all-products"><?=e(t('viewAllProducts'))?> <span aria-hidden="true">→</span></a>
        </div>
        <?php if(!$rows):?><p class="product-empty-state"><?=e(t('none'))?></p><?php endif?>
        <div class="product-grid"><?php foreach($rows as $r)productCard($r)?></div>
    </section>
</main>
<?php foot();
