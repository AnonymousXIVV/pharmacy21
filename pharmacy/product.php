<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$user = rx_current_user();
$parts = explode('/', trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/'));
$productId = (int)($parts[1] ?? 0);

$product = rx_one('SELECT p.*, c.name AS cat_name, c.slug AS cat_slug FROM rx_products p JOIN rx_categories c ON c.id = p.category_id WHERE p.id = ? AND p.active = 1', [$productId]);

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Not Found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="flex flex-col items-center justify-center py-32 text-center px-4">
        <div class="w-20 h-20 rounded-2xl bg-rx-surface2 flex items-center justify-center mb-6">
            <svg class="w-10 h-10 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        </div>
        <h1 class="text-xl font-bold mb-2 text-rx-text">Product not found</h1>
        <p class="text-rx-muted mb-4">This product may no longer be available.</p>
        <a href="/products" class="rx-btn rx-btn-primary">Back to products</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$productImages = rx_query("SELECT id,url FROM rx_product_images WHERE product_id=? ORDER BY sort_order ASC", [$product['id']]);
$primaryImage  = !empty($productImages) ? $productImages[0]['url'] : ($product['image_url'] ?? '');
$related = rx_query('SELECT p.*,
    (SELECT url FROM rx_product_images WHERE product_id=p.id ORDER BY sort_order ASC LIMIT 1) AS primary_image
    FROM rx_products p WHERE category_id = ? AND id != ? AND active = 1 LIMIT 4', [$product['category_id'], $product['id']]);
$pageTitle   = $product['name'];
$metaDesc    = $product['description']
    ? mb_substr(strip_tags((string)$product['description']), 0, 155) . '…'
    : 'Buy ' . $product['name'] . ' at GrandRX Pharmacy. Fast UK delivery, discreet packaging.';
$canonicalUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'grandrx.co.uk')
    . '/products/' . $product['id'] . '/' . urlencode((string)$product['slug']);
require __DIR__ . '/includes/header.php';
// Inject OG / meta tags via JS (appended to <head> — browsers handle late meta fine)
echo '<script>(function(){var m=['.
    '["description",'.json_encode($metaDesc).'],'.
    '["og:title",'.json_encode($product['name'].' — GrandRX Pharmacy').'],'.
    '["og:description",'.json_encode($metaDesc).'],'.
    '["og:type","product"],'.
    '["og:url",'.json_encode($canonicalUrl).'],'.
    ($primaryImage ? '["og:image",'.json_encode($primaryImage).'],' : '').
    '];m.forEach(function(x){var e=document.createElement("meta");'.
    'if(x[0].startsWith("og:"))e.setAttribute("property",x[0]);else e.setAttribute("name",x[0]);'.
    'e.setAttribute("content",x[1]);document.head.appendChild(e);});'.
    'var l=document.createElement("link");l.rel="canonical";l.href='.json_encode($canonicalUrl).';'.
    'document.head.appendChild(l);})();</script>';
?>

<div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-8">
  <!-- Breadcrumb -->
  <nav class="flex items-center gap-2 text-xs mb-6 text-rx-dim">
    <a href="/" class="hover:text-rx-brand transition-colors">Home</a>
    <span>›</span>
    <a href="/products" class="hover:text-rx-brand transition-colors">Products</a>
    <span>›</span>
    <a href="/products?cat=<?= urlencode($product['cat_slug']) ?>" class="hover:text-rx-brand transition-colors"><?= htmlspecialchars($product['cat_name']) ?></a>
    <span>›</span>
    <span class="text-rx-text truncate max-w-xs"><?= htmlspecialchars($product['name']) ?></span>
  </nav>

  <div class="rx-card overflow-hidden">
    <div class="grid grid-cols-1 md:grid-cols-2">
      <!-- Image Gallery -->
      <div class="flex flex-col bg-rx-surface2">
        <div class="flex items-center justify-center bg-rx-surface2" style="min-height:340px;" id="prod-img-main">
          <?php if ($primaryImage): ?>
            <img src="<?= htmlspecialchars($primaryImage) ?>" alt="<?= htmlspecialchars($product['name']) ?>"
              id="prod-main-img" class="w-full object-cover" style="max-height:400px;" loading="eager"
              onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
            <div style="display:none;align-items:center;justify-content:center;width:100%;height:340px;background:#F1F5FB;">
              <svg style="width:4rem;height:4rem;color:#CBD5E1;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
              </svg>
            </div>
          <?php else: ?>
            <div style="display:flex;align-items:center;justify-content:center;width:100%;height:340px;">
              <svg style="width:4rem;height:4rem;color:#CBD5E1;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
              </svg>
            </div>
          <?php endif; ?>
        </div>
        <?php if (count($productImages) > 1): ?>
        <div class="flex gap-2 p-3 border-t border-rx-border overflow-x-auto bg-white">
          <?php foreach ($productImages as $img): ?>
            <img src="<?= htmlspecialchars($img['url']) ?>"
              alt="<?= htmlspecialchars($product['name']) ?>"
              onclick="var m=document.getElementById('prod-main-img');if(m)m.src='<?= htmlspecialchars($img['url']) ?>'"
              class="w-16 h-16 object-cover rounded-lg border-2 border-rx-border hover:border-rx-brand cursor-pointer shrink-0 transition-all"
              loading="lazy"/>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Info -->
      <div class="p-8 lg:p-10">
        <div class="flex items-center gap-2 mb-3">
          <span class="text-xs font-semibold text-rx-brand"><?= htmlspecialchars($product['cat_name']) ?></span>
          <?php if ($product['requires_rx']): ?>
            <span class="rx-badge-rx">Prescription Required</span>
          <?php endif; ?>
        </div>
        <h1 class="text-2xl font-bold leading-snug mb-4 text-rx-text"><?= htmlspecialchars($product['name']) ?></h1>

        <?php if ($product['requires_rx']): ?>
          <div class="flex items-start gap-3 rounded-xl p-4 mb-5 bg-rx-amberbg border border-yellow-200">
            <svg class="w-5 h-5 mt-0.5 shrink-0 text-rx-amber" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/></svg>
            <p class="text-sm text-rx-amber">This medicine requires a valid prescription. Our pharmacists will verify your prescription before dispensing.</p>
          </div>
        <?php endif; ?>

        <p class="text-sm leading-relaxed mb-6 text-rx-muted"><?= nl2br(htmlspecialchars($product['description'])) ?></p>

        <?php
          $salePrice = ($product['discount_pence'] > 0) ? $product['price_pence'] - $product['discount_pence'] : null;
          $stockNum  = (int)$product['stock'];
        ?>
        <div class="flex items-center gap-4 mb-6 flex-wrap">
          <div>
            <?php if ($salePrice !== null): ?>
              <div class="flex items-baseline gap-2 flex-wrap">
                <span class="text-3xl font-extrabold text-rx-green"><?= rx_price($salePrice) ?></span>
                <span class="text-lg font-semibold line-through text-rx-dim"><?= rx_price($product['price_pence']) ?></span>
                <span class="text-xs font-bold bg-rx-greenbg text-rx-green px-2 py-0.5 rounded-full">Save <?= rx_price($product['discount_pence']) ?></span>
              </div>
            <?php else: ?>
              <span class="text-3xl font-extrabold text-rx-text"><?= rx_price($product['price_pence']) ?></span>
            <?php endif; ?>
          </div>
          <?php if ($stockNum <= 0): ?>
            <span class="flex items-center gap-1.5 text-sm font-semibold text-rx-red bg-rx-redbg px-3 py-1 rounded-full">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
              Out of stock
            </span>
          <?php elseif ($stockNum <= 10): ?>
            <span class="flex items-center gap-1.5 text-sm font-semibold text-rx-amber">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
              Only <?= $stockNum ?> left in stock
            </span>
          <?php else: ?>
            <span class="flex items-center gap-1.5 text-sm font-medium text-rx-green">
              <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
              In stock
            </span>
          <?php endif; ?>
        </div>

        <!-- Add to cart -->
        <?php if ($stockNum <= 0): ?>
          <div class="flex gap-3 mb-6">
            <button disabled class="rx-btn flex-1 cursor-not-allowed" style="background:#E2E8F4;color:#94A3B8;">Out of Stock</button>
          </div>
        <?php else: ?>
          <form method="post" action="/cart/add" class="flex gap-3 mb-6">
            <input type="hidden" name="product_id" value="<?= $product['id'] ?>"/>
            <input type="hidden" name="redirect" value="/cart"/>
            <div class="flex items-center rounded-xl overflow-hidden border border-rx-border">
              <button type="button" onclick="changeQty(-1)" class="px-3 py-3 font-bold text-rx-muted hover:bg-rx-surface2 transition-colors">−</button>
              <input type="number" name="qty" id="qty" value="1" min="1" max="<?= min(20, $stockNum) ?>"
                class="w-14 text-center text-sm font-semibold py-3 outline-none bg-transparent text-rx-text border-none"/>
              <button type="button" onclick="changeQty(1)" class="px-3 py-3 font-bold text-rx-muted hover:bg-rx-surface2 transition-colors">+</button>
            </div>
            <button type="submit" class="rx-btn rx-btn-primary flex-1">Add to Cart</button>
          </form>
        <?php endif; ?>

        <?php
          $shipPence = (int)$product['shipping_pence'];
          $shipTime  = $product['shipping_time'] ?: '2-3 days';
          $shipLabel = $shipPence > 0 ? rx_price($shipPence) . ' shipping' : 'Free shipping';
        ?>
        <div class="grid grid-cols-2 gap-3 text-xs text-rx-muted pt-5 border-t border-rx-border">
          <span class="flex items-center gap-2">
            <svg class="w-4 h-4 text-rx-green" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            <?= htmlspecialchars($shipLabel) ?>
          </span>
          <span class="flex items-center gap-2">
            <svg class="w-4 h-4 text-rx-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Delivered in <?= htmlspecialchars($shipTime) ?>
          </span>
          <span class="flex items-center gap-2">
            <svg class="w-4 h-4 text-rx-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            Discreet packaging
          </span>
          <span class="flex items-center gap-2">
            <svg class="w-4 h-4 text-rx-green" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
            Easy returns
          </span>
        </div>
      </div>
    </div>
  </div>

  <!-- Related -->
  <?php if (!empty($related)): ?>
    <div class="mt-12">
      <h2 class="text-xl font-bold mb-5 text-rx-text">More in <?= htmlspecialchars($product['cat_name']) ?></h2>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <?php foreach ($related as $r): ?>
          <a href="/products/<?= $r['id'] ?>/<?= urlencode($r['slug']) ?>" class="rx-card rx-card-hover overflow-hidden block">
            <div class="h-28 flex items-center justify-center overflow-hidden bg-rx-surface2">
              <?= rx_img_tag($r, 'w-full h-full object-cover') ?>
            </div>
            <div class="p-3">
              <p class="text-sm font-semibold leading-snug mb-1 text-rx-text"><?= htmlspecialchars($r['name']) ?></p>
              <p class="font-bold text-sm text-rx-brand"><?= rx_price($r['price_pence']) ?></p>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
function changeQty(d) { const i=document.getElementById('qty'); i.value=Math.min(20,Math.max(1,parseInt(i.value)+d)); }
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
