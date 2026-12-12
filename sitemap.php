<?php
require __DIR__.'/inc.php';

try {
    $baseUrl = siteBaseUrl();
} catch (RuntimeException $exception) {
    error_log('Unable to generate sitemap: '.$exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Sitemap URL configuration is invalid.');
}

$urls = [
    $baseUrl.'/',
    $baseUrl.'/all-products',
    $baseUrl.'/buying-guide.php',
    $baseUrl.'/contact.php',
];

foreach (categories($pdo) as $category) {
    $urls[] = $baseUrl.'/category/'.rawurlencode($category['slug']);
}

$products = $pdo->query('SELECT id,name_en FROM products ORDER BY id')->fetchAll();
foreach ($products as $product) {
    $urls[] = $baseUrl.substr(productUrl($product), strlen($APP_BASE));
}

header('Content-Type: application/xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
foreach ($urls as $url) {
    echo '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
}
echo "</urlset>\n";
