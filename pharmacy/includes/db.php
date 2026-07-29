<?php
declare(strict_types=1);

define('RX_ROOT',    dirname(__DIR__, 2));
define('RX_DB_PATH', RX_ROOT . '/pharmacy/storage/pharmacy.db');

function rx_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $pdo = new PDO('sqlite:' . RX_DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 10000;');

    rx_maybe_migrate($pdo);
    return $pdo;
}

function rx_maybe_migrate(PDO $pdo): void {
    // Schema is pre-applied; nothing to migrate at runtime.
}

function rx_query(string $sql, array $params = []): array {
    $stmt = rx_db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function rx_one(string $sql, array $params = []): ?array {
    $stmt = rx_db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

function rx_exec(string $sql, array $params = []): int {
    $stmt = rx_db()->prepare($sql);
    $stmt->execute($params);
    return (int)rx_db()->lastInsertId();
}

function rx_price(int $pence): string {
    return '£' . number_format($pence / 100, 2);
}

function rx_product_placeholder(string $size = '2.5rem'): string {
    return '<div style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;background:#F1F5FB;">
        <svg style="width:' . $size . ';height:' . $size . ';color:#CBD5E1;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
        </svg>
    </div>';
}

function rx_img_tag(array $p, string $classes = 'rx-product-img'): string {
    // Priority: uploaded image (primary_image from subquery) → legacy image_url → placeholder
    $src = $p['primary_image'] ?? $p['image_url'] ?? '';
    if ($src) {
        return '<img src="' . htmlspecialchars($src) . '" alt="' . htmlspecialchars($p['name'] ?? '') . '" class="' . $classes . '" loading="lazy" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'">'
             . '<div style="display:none;align-items:center;justify-content:center;width:100%;height:100%;background:#F1F5FB;">
                 <svg style="width:2.5rem;height:2.5rem;color:#CBD5E1;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                     <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
                 </svg>
             </div>';
    }
    return rx_product_placeholder();
}

/**
 * Returns an SVG icon for a category slug, or a default health icon.
 */
function rx_category_icon(string $slug, string $color = '#4D82F0', string $size = '28'): string {
    $icons = [
        'pain'           => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>',
        'anxiety'        => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>',
        'sleep'          => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>',
        'weight'         => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>',
        'muscle'         => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 10V3L4 14h7v7l9-11h-7z"/>',
        'cardiovascular' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>',
        'diabetes'       => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>',
        'respiratory'    => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'vitamins'       => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>',
        'otc'            => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>',
        'personal-care'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'devices'        => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>',
        'baby'           => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'prescription'   => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>',
    ];
    // fuzzy match slug
    $path = $icons[$slug] ?? null;
    if (!$path) {
        foreach ($icons as $k => $v) {
            if (str_contains($slug, $k) || str_contains($k, $slug)) { $path = $v; break; }
        }
    }
    $path ??= $icons['vitamins'];
    return '<svg width="' . $size . '" height="' . $size . '" fill="none" stroke="' . $color . '" viewBox="0 0 24 24">' . $path . '</svg>';
}

/**
 * Fetches active global crypto addresses from the admin-managed address book.
 */
function rx_crypto_options(): array {
    $rows = rx_query(
        "SELECT asset, asset_name, network, addresses_json
           FROM crypto_addresses
          WHERE scope = 'global' AND status = 'Active'
          ORDER BY asset, created_at ASC"
    );
    $seen    = [];
    $options = [];
    foreach ($rows as $r) {
        $addrs = json_decode((string)$r['addresses_json'], true);
        if (!is_array($addrs) || empty($addrs)) continue;
        $key = $r['asset'] . '|' . ($r['network'] ?? '');
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $options[]  = [
            'asset'   => $r['asset'],
            'name'    => $r['asset_name'] ?: $r['asset'],
            'network' => $r['network'],
            'address' => $addrs[0],
        ];
    }
    return $options;
}
