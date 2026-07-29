<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';

header('Content-Type: text/plain; charset=utf-8');

$host = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'grandrx.co.uk');

// Load custom robots.txt from CMS if set
$row = rx_one("SELECT content_json FROM rx_cms_blocks WHERE block_key='robots'");
$custom = $row ? (json_decode($row['content_json'], true)['text'] ?? '') : '';

if ($custom) {
    echo $custom;
} else {
    echo "User-agent: *\n";
    echo "Disallow: /admin\n";
    echo "Disallow: /api/\n";
    echo "Disallow: /cart\n";
    echo "Disallow: /checkout\n";
    echo "Disallow: /account\n";
    echo "Disallow: /payment/\n";
    echo "\n";
    echo "Sitemap: $host/sitemap.xml\n";
}
