<?php
/**
 * PHP built-in server router for GrandRX Pharmacy + Admin panel.
 *
 * /admin  /admin/*    → admin.html  (React SPA — untouched)
 * /static/* etc.      → static files served directly
 * /payment/{id}       → crypto payment page
 * /cart/*             → cart action handler
 * /account/orders/{id}→ order detail
 * Everything else     → GrandRX pharmacy PHP pages
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

// 1. API requests
if (str_starts_with($uri, '/api/') || $uri === '/api') {
    require __DIR__ . '/api/public/index.php';
    return true;
}

// 2. Admin panel (React SPA)
if ($uri === '/admin' || str_starts_with($uri, '/admin/')) {
    readfile(__DIR__ . '/admin.html');
    return true;
}

// 3. XML Sitemap
if ($uri === '/sitemap.xml') {
    require __DIR__ . '/pharmacy/sitemap.php';
    return true;
}

// 4. Robots.txt
if ($uri === '/robots.txt') {
    require __DIR__ . '/pharmacy/robots.php';
    return true;
}

// 5. Real static files
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) {
    return false;
}

// 6. Pharmacy routing
$phDir = __DIR__ . '/pharmacy';

$page = match(true) {
    $uri === '/'
        => 'index.php',

    $uri === '/products'
        => 'products.php',

    (bool)preg_match('#^/products/\d+#', $uri)
        => 'product.php',

    $uri === '/cart'
        => 'cart.php',

    str_starts_with($uri, '/cart/')
        => 'cart_action.php',

    $uri === '/checkout'
        => 'checkout.php',

    (bool)preg_match('#^/payment/\d+$#', $uri)
        => 'payment.php',

    $uri === '/login'
        => 'login.php',

    $uri === '/register'
        => 'register.php',

    $uri === '/logout'
        => 'logout.php',

    $uri === '/account'
        => 'account.php',

    $uri === '/account/orders'
        => 'account.php',

    (bool)preg_match('#^/account/orders/\d+$#', $uri)
        => 'order.php',

    $uri === '/blog'
        => 'blog.php',

    (bool)preg_match('#^/blog/[a-z0-9\-]+$#', $uri)
        => 'blog-post.php',

    default
        => '404.php',
};

// 301/302 redirect lookup — intercept before serving 404
if ($page === '404.php') {
    try {
        $rPdo = new PDO('sqlite:' . __DIR__ . '/pharmacy/storage/pharmacy.db', null, null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $rStmt = $rPdo->prepare("SELECT to_path, status_code FROM rx_redirects WHERE from_path = ? LIMIT 1");
        $rStmt->execute([$uri]);
        $rRow = $rStmt->fetch(PDO::FETCH_ASSOC);
        if ($rRow) {
            $rPdo->prepare("UPDATE rx_redirects SET hits = hits + 1 WHERE from_path = ?")->execute([$uri]);
            header('Location: ' . $rRow['to_path'], true, (int)$rRow['status_code']);
            exit;
        }
    } catch (\Throwable) {}
}

require $phDir . '/' . $page;
exit;
