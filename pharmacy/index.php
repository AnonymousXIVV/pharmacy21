<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$pageTitle  = 'Home';
$user       = rx_current_user();
$categories = rx_query('SELECT * FROM rx_categories ORDER BY sort_order');
$featured   = rx_query('SELECT p.*, c.name AS cat_name,
    (SELECT url FROM rx_product_images WHERE product_id=p.id ORDER BY sort_order ASC LIMIT 1) AS primary_image
    FROM rx_products p JOIN rx_categories c ON c.id = p.category_id WHERE p.active = 1 ORDER BY p.id LIMIT 10');
$rxCats     = rx_query("SELECT * FROM rx_categories WHERE slug IN ('pain','anxiety','sleep','weight','muscle','cardiovascular','diabetes','respiratory') ORDER BY sort_order");

require __DIR__ . '/includes/header.php';
?>

<!-- Hero -->
<section class="w-full relative overflow-hidden border-b border-rx-border" style="min-height:480px;">
  <!-- Pharmacy interior background -->
  <img
    src="https://images.unsplash.com/photo-1576602976047-174e57a47881?w=1800&auto=format&fit=crop&q=80"
    alt="Pharmacy interior"
    class="absolute inset-0 w-full h-full object-cover"
    loading="eager"
  />
  <!-- Gradient overlay: solid dark on left, fades to transparent on right -->
  <div class="absolute inset-0" style="background:linear-gradient(to right,rgba(15,23,42,0.88) 0%,rgba(15,23,42,0.72) 45%,rgba(15,23,42,0.30) 75%,rgba(15,23,42,0.10) 100%);"></div>
  <!-- Content -->
  <div class="relative w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-20 md:py-28 flex items-center">
    <div class="max-w-2xl w-full">
      <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold mb-6 bg-white/10 text-white border border-white/20 backdrop-blur-sm">
        <span class="w-1.5 h-1.5 rounded-full bg-green-400 inline-block"></span>
        GPhC Registered Online Pharmacy
      </div>
      <h1 class="text-4xl sm:text-5xl xl:text-6xl font-extrabold leading-tight tracking-tight mb-5 text-white">
        Your health,<br><span class="text-blue-300">delivered.</span>
      </h1>
      <p class="text-lg leading-relaxed mb-8 text-white/75 max-w-lg">
        Trusted medicines, vitamins and prescription treatments — ordered online, dispensed safely, delivered fast.
      </p>
      <form action="/products" method="get" class="flex max-w-lg mb-6">
        <div class="flex w-full rounded-xl overflow-hidden shadow-lg border border-white/20">
          <input type="text" name="q" placeholder="Search medicines, vitamins, conditions…"
            class="flex-1 px-4 py-3.5 text-sm outline-none text-rx-text bg-white placeholder-rx-dim"/>
          <button type="submit" class="rx-btn rx-btn-primary rounded-none px-6 shrink-0">Search</button>
        </div>
      </form>
      <div class="flex flex-wrap gap-2">
        <?php foreach (array_slice($categories, 0, 6) as $c): ?>
          <a href="/products?cat=<?= urlencode($c['slug']) ?>"
            class="text-xs px-3 py-1.5 rounded-full font-medium transition-all bg-white/10 text-white/80 border border-white/20 hover:bg-white/20 hover:text-white backdrop-blur-sm">
            <?= htmlspecialchars($c['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <!-- Floating trust badge -->
  <div class="absolute bottom-6 right-6 hidden lg:flex bg-white rounded-2xl shadow-xl px-4 py-3 items-center gap-3 border border-rx-border">
    <div class="w-9 h-9 rounded-xl bg-rx-greenbg flex items-center justify-center shrink-0">
      <svg class="w-5 h-5 text-rx-green" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    </div>
    <div>
      <p class="text-xs font-bold text-rx-text">GPhC Registered</p>
      <p class="text-xs text-rx-muted">Fully regulated pharmacy</p>
    </div>
  </div>
</section>

<!-- Trust bar -->
<div class="w-full bg-rx-surface2 border-b border-rx-border">
  <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-5">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <?php
      $trustItems = [
        ['path' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z', 'title' => 'GPhC Registered', 'sub' => 'Fully regulated pharmacy', 'color' => '#16A34A', 'bg' => '#DCFCE7'],
        ['path' => 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4', 'title' => 'Free Delivery', 'sub' => 'On orders over £30', 'color' => '#4D82F0', 'bg' => '#EEF3FE'],
        ['path' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'title' => 'Same-Day Dispatch', 'sub' => 'Order before 2pm', 'color' => '#D97706', 'bg' => '#FEF3C7'],
        ['path' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 'title' => 'Discreet Packaging', 'sub' => 'Plain sealed boxes', 'color' => '#7C3AED', 'bg' => '#EDE9FE'],
      ];
      foreach ($trustItems as $item): ?>
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:<?= $item['bg'] ?>;">
            <svg class="w-5 h-5" fill="none" stroke="<?= $item['color'] ?>" viewBox="0 0 24 24" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['path'] ?>"/>
            </svg>
          </div>
          <div>
            <p class="text-sm font-semibold text-rx-text"><?= $item['title'] ?></p>
            <p class="text-xs text-rx-dim"><?= $item['sub'] ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Featured Products -->
<section class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-14">
  <div class="flex items-center justify-between mb-8">
    <div>
      <h2 class="text-2xl font-bold text-rx-text">Popular Products</h2>
      <p class="text-sm mt-1 text-rx-muted">Best-selling medicines and health essentials</p>
    </div>
    <a href="/products" class="text-sm font-medium text-rx-brand hover:text-rx-branddark transition-colors">View all →</a>
  </div>
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
    <?php foreach ($featured as $p): ?>
      <div class="rx-card rx-card-hover flex flex-col overflow-hidden">
        <a href="/products/<?= $p['id'] ?>/<?= urlencode($p['slug']) ?>" class="block">
          <div class="h-44 flex items-center justify-center overflow-hidden bg-rx-surface2">
            <?= rx_img_tag($p, 'w-full h-full object-cover') ?>
          </div>
        </a>
        <div class="p-4 flex flex-col flex-1">
          <p class="text-xs font-medium mb-1.5 text-rx-brand"><?= htmlspecialchars($p['cat_name']) ?></p>
          <a href="/products/<?= $p['id'] ?>/<?= urlencode($p['slug']) ?>"
            class="text-sm font-semibold leading-snug mb-3 flex-1 text-rx-text hover:text-rx-brand transition-colors">
            <?= htmlspecialchars($p['name']) ?>
          </a>
          <?php if ($p['requires_rx']): ?><span class="rx-badge-rx mb-2 self-start">Prescription</span><?php endif; ?>
          <div class="flex items-center justify-between mt-auto pt-3 border-t border-rx-border">
            <span class="font-bold text-rx-text"><?= rx_price($p['price_pence']) ?></span>
            <form method="post" action="/cart/add">
              <input type="hidden" name="product_id" value="<?= $p['id'] ?>"/>
              <input type="hidden" name="qty" value="1"/>
              <input type="hidden" name="redirect" value="/"/>
              <button type="submit" class="rx-btn rx-btn-primary text-xs py-1.5 px-3 rounded-lg">Add to Cart</button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Specialist Treatments -->
<section class="w-full bg-white border-t border-b border-rx-border">
  <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-14">
    <div class="flex items-center gap-3 mb-2">
      <span class="rx-badge-rx">Prescription Only</span>
    </div>
    <h2 class="text-2xl font-bold mb-2 text-rx-text">Specialist Treatments</h2>
    <p class="text-sm mb-8 max-w-lg text-rx-muted">Prescription medicines across key therapeutic areas, dispensed safely with a valid prescription.</p>
    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-8 gap-4">
      <?php foreach ($rxCats as $c): ?>
        <a href="/products?cat=<?= urlencode($c['slug']) ?>"
          class="rx-card rx-card-hover p-5 flex flex-col gap-3 transition-all group"
          style="text-decoration:none;">
          <div class="w-11 h-11 rounded-xl flex items-center justify-center bg-rx-brandbg group-hover:bg-rx-brand transition-colors">
            <div class="group-hover:hidden">
              <?= rx_category_icon($c['slug'], '#4D82F0', '22') ?>
            </div>
            <div class="hidden group-hover:block">
              <?= rx_category_icon($c['slug'], '#ffffff', '22') ?>
            </div>
          </div>
          <span class="font-semibold text-sm text-rx-text"><?= htmlspecialchars($c['name']) ?></span>
          <span class="text-xs text-rx-brand font-medium">Browse →</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- How it works -->
<section class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-14">
  <h2 class="text-2xl font-bold mb-10 text-center text-rx-text">How GrandRX Works</h2>
  <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <?php
    $steps = [
      ['1','Browse &amp; Select','Search our range of OTC medicines, vitamins and prescription products.','#4D82F0','#EEF3FE'],
      ['2','Checkout Securely','Create an account, add your delivery address and complete payment.','#7C3AED','#EDE9FE'],
      ['3','Fast Delivery','Same-day dispatch on orders placed before 2pm. Track anytime.','#16A34A','#DCFCE7'],
    ];
    foreach ($steps as [$n,$t,$d,$c,$bg]): ?>
      <div class="rx-card p-6">
        <div class="w-10 h-10 rounded-xl flex items-center justify-center text-sm font-bold mb-4" style="background:<?= $bg ?>;color:<?= $c ?>;"><?= $n ?></div>
        <h3 class="font-semibold mb-2 text-rx-text"><?= $t ?></h3>
        <p class="text-sm leading-relaxed text-rx-muted"><?= $d ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- CTA Banner -->
<section class="w-full bg-rx-brand">
  <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-12 text-center">
    <h2 class="text-2xl sm:text-3xl font-bold text-white mb-3">Ready to start?</h2>
    <p class="text-blue-100 mb-6 max-w-lg mx-auto">Create a free account and get your first order delivered in as little as 24 hours.</p>
    <div class="flex flex-col sm:flex-row gap-3 justify-center">
      <a href="/register" class="rx-btn bg-white text-rx-brand hover:bg-blue-50 font-bold px-6 py-3">Create Free Account</a>
      <a href="/products" class="rx-btn bg-transparent text-white border-2 border-white/40 hover:border-white font-semibold px-6 py-3">Browse Products</a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
