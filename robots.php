<?php
require __DIR__.'/inc.php';

try {
    $baseUrl = siteBaseUrl();
} catch (RuntimeException $exception) {
    error_log('Unable to generate robots.txt: '.$exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Robots URL configuration is invalid.');
}

header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
echo "User-agent: *\n";
echo "Allow: /\n";
echo 'Disallow: '.$APP_BASE."/admin/\n";
echo 'Disallow: '.$APP_BASE."/cart.php\n";
echo 'Disallow: '.$APP_BASE."/checkout.php\n";
echo 'Sitemap: '.$baseUrl."/sitemap.xml\n";
