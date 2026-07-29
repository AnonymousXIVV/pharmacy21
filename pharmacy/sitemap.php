<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';

$host = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'grandrx.co.uk');

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// Static pages
$static = ['/', '/products', '/blog', '/login', '/register'];
foreach ($static as $p) {
    echo "  <url><loc>$host$p</loc><changefreq>weekly</changefreq><priority>" . ($p === '/' ? '1.0' : '0.8') . "</priority></url>\n";
}

// Categories
$cats = rx_query("SELECT slug FROM rx_categories WHERE EXISTS (SELECT 1 FROM rx_products WHERE category_id=rx_categories.id AND active=1)");
foreach ($cats as $c) {
    $u = $host . '/products?cat=' . urlencode($c['slug']);
    echo "  <url><loc>$u</loc><changefreq>weekly</changefreq><priority>0.7</priority></url>\n";
}

// Products
$prods = rx_query("SELECT id, slug, updated_at FROM rx_products WHERE active=1 ORDER BY id");
foreach ($prods as $p) {
    $u = $host . '/products/' . $p['id'] . '/' . urlencode($p['slug']);
    $mod = $p['updated_at'] ? substr($p['updated_at'], 0, 10) : date('Y-m-d');
    echo "  <url><loc>$u</loc><lastmod>$mod</lastmod><changefreq>monthly</changefreq><priority>0.6</priority></url>\n";
}

// Blog posts
$posts = rx_query("SELECT slug, updated_at FROM rx_posts WHERE status='published' ORDER BY published_at DESC");
foreach ($posts as $p) {
    $u = $host . '/blog/' . $p['slug'];
    $mod = $p['updated_at'] ? substr($p['updated_at'], 0, 10) : date('Y-m-d');
    echo "  <url><loc>$u</loc><lastmod>$mod</lastmod><changefreq>monthly</changefreq><priority>0.5</priority></url>\n";
}

echo '</urlset>';
