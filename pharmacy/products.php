<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$user = rx_current_user();
$q    = trim($_GET['q']   ?? '');
$cat  = trim($_GET['cat'] ?? '');
$sort = $_GET['sort'] ?? 'popular';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$params = []; $where = ['p.active = 1'];
if ($q !== '') {
    $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$q%"; $params[] = "%$q%";
}
$category = null;
if ($cat !== '') {
    $category = rx_one('SELECT * FROM rx_categories WHERE slug = ?', [$cat]);
    if ($category) { $where[] = 'p.category_id = ?'; $params[] = $category['id']; }
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);
$orderSQL = match($sort) {
    'price_asc'  => 'p.price_pence ASC', 'price_desc' => 'p.price_pence DESC',
    'name'       => 'p.name ASC', default => 'p.id ASC',
};
$total   = (int)(rx_one("SELECT COUNT(*) AS n FROM rx_products p $whereSQL", $params)['n'] ?? 0);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($page, $pages);
$offset  = ($page - 1) * $perPage;
$products = rx_query("SELECT p.*, c.name AS cat_name,
    (SELECT url FROM rx_product_images WHERE product_id=p.id ORDER BY sort_order ASC LIMIT 1) AS primary_image
    FROM rx_products p JOIN rx_categories c ON c.id = p.category_id $whereSQL ORDER BY $orderSQL LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $offset]));
$categories = rx_query(
    'SELECT c.* FROM rx_categories c
     WHERE EXISTS (SELECT 1 FROM rx_products p WHERE p.category_id = c.id AND p.active = 1)
     ORDER BY c.sort_order'
);
$pageTitle  = $category ? htmlspecialchars($category['name']) : ($q ? "Search: $q" : 'All Products');

// Log search query for analytics
if ($q !== '') {
    try {
        rx_exec("INSERT INTO rx_searches (query, results) VALUES (?, ?)", [$q, $total]);
    } catch (\Throwable) {}
}

require __DIR__ . '/includes/header.php';
?>

<div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-8">
  <div class="flex flex-col lg:flex-row gap-8">

    <!-- Sidebar -->
    <aside class="lg:w-56 shrink-0">
      <div class="rx-card p-4 sticky top-28">
        <p class="text-xs font-semibold uppercase tracking-widest mb-3 text-rx-dim">Categories</p>
        <ul class="space-y-0.5">
          <li>
            <a href="/products" class="flex items-center gap-2 text-sm px-3 py-2 rounded-lg transition-all
              <?= $cat==='' ? 'bg-rx-brandbg text-rx-brand font-semibold' : 'text-rx-muted hover:bg-rx-surface2 hover:text-rx-text' ?>">
              All Products
            </a>
          </li>
          <?php foreach ($categories as $c): $active = $cat === $c['slug']; ?>
            <li>
              <a href="/products?cat=<?= urlencode($c['slug']) ?><?= $q ? '&q='.urlencode($q) : '' ?>"
                class="flex items-center gap-2 text-sm px-3 py-2 rounded-lg transition-all
                <?= $active ? 'bg-rx-brandbg text-rx-brand font-semibold' : 'text-rx-muted hover:bg-rx-surface2 hover:text-rx-text' ?>">
                <span class="shrink-0"><?= rx_category_icon($c['slug'], $active ? '#4D82F0' : '#94A3B8', '16') ?></span>
                <span><?= htmlspecialchars($c['name']) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </aside>

    <!-- Main -->
    <div class="flex-1 min-w-0">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
          <h1 class="text-xl font-bold text-rx-text"><?= $pageTitle ?></h1>
          <p class="text-sm mt-0.5 text-rx-dim"><?= $total ?> product<?= $total !== 1 ? 's' : '' ?></p>
        </div>
        <select onchange="window.location=this.value" class="rx-input" style="width:auto;min-width:160px;">
          <?php foreach (['popular'=>'Popular','name'=>'Name A–Z','price_asc'=>'Price: Low–High','price_desc'=>'Price: High–Low'] as $v=>$l): ?>
            <option value="?<?= http_build_query(array_merge($_GET,['sort'=>$v,'page'=>1])) ?>" <?= $sort===$v?'selected':'' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if (empty($products)): ?>
        <div class="rx-card py-24 text-center">
          <div class="flex justify-center mb-4">
            <div class="w-16 h-16 rounded-2xl bg-rx-surface2 flex items-center justify-center">
              <svg class="w-8 h-8 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
          </div>
          <p class="font-semibold mb-1 text-rx-text">No products found</p>
          <p class="text-sm text-rx-muted mb-4">Try adjusting your search or filters.</p>
          <a href="/products" class="text-sm text-rx-brand font-medium hover:underline">Clear filters →</a>
        </div>
      <?php else: ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
          <?php foreach ($products as $p): ?>
            <div class="rx-card rx-card-hover flex flex-col overflow-hidden">
              <a href="/products/<?= $p['id'] ?>/<?= urlencode($p['slug']) ?>">
                <div class="h-40 flex items-center justify-center overflow-hidden bg-rx-surface2">
                  <?= rx_img_tag($p, 'w-full h-full object-cover') ?>
                </div>
              </a>
              <div class="p-4 flex flex-col flex-1">
                <p class="text-xs font-medium mb-1 text-rx-brand"><?= htmlspecialchars($p['cat_name']) ?></p>
                <a href="/products/<?= $p['id'] ?>/<?= urlencode($p['slug']) ?>"
                  class="text-sm font-semibold leading-snug mb-2 flex-1 text-rx-text hover:text-rx-brand transition-colors">
                  <?= htmlspecialchars($p['name']) ?>
                </a>
                <?php if ($p['requires_rx']): ?><span class="rx-badge-rx mb-2 self-start">Prescription</span><?php endif; ?>
                <?php if ($p['stock'] > 0 && $p['stock'] <= 10): ?>
                  <span class="text-xs font-semibold text-rx-amber mb-1 self-start">Only <?= (int)$p['stock'] ?> left</span>
                <?php endif; ?>
                <div class="flex items-center justify-between pt-3 border-t border-rx-border">
                  <div>
                    <?php if ($p['discount_pence'] > 0): ?>
                      <span class="text-xs line-through text-rx-dim"><?= rx_price($p['price_pence']) ?></span>
                      <span class="font-bold text-rx-green block"><?= rx_price($p['price_pence'] - $p['discount_pence']) ?></span>
                    <?php else: ?>
                      <span class="font-bold text-rx-text"><?= rx_price($p['price_pence']) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if ((int)$p['stock'] <= 0): ?>
                    <span class="text-xs font-semibold text-rx-red bg-rx-redbg px-3 py-1.5 rounded-lg">Out of Stock</span>
                  <?php else: ?>
                    <form method="post" action="/cart/add">
                      <input type="hidden" name="product_id" value="<?= $p['id'] ?>"/>
                      <input type="hidden" name="qty" value="1"/>
                      <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>"/>
                      <button class="rx-btn rx-btn-primary text-xs py-1.5 px-3 rounded-lg">Add to Cart</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
          <div class="flex justify-center gap-2 mt-10">
            <?php for ($i=1; $i<=$pages; $i++): ?>
              <a href="?<?= http_build_query(array_merge($_GET,['page'=>$i])) ?>"
                class="w-9 h-9 flex items-center justify-center rounded-lg text-sm font-medium transition-all
                <?= $i===$page ? 'bg-rx-brand text-white' : 'bg-white border border-rx-border text-rx-muted hover:border-rx-brand hover:text-rx-brand' ?>">
                <?= $i ?>
              </a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
