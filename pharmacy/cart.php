<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$user     = rx_current_user();
$items    = rx_cart_items();
$total    = rx_cart_total($items);
$shipping = $total >= 3000 ? 0 : 299;
$grand    = $total + $shipping;
$pageTitle = 'My Cart';
require __DIR__ . '/includes/header.php';
?>

<div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-8">
  <h1 class="text-2xl font-bold mb-6 text-rx-text">
    Shopping Cart <?php if (!empty($items)): ?><span class="text-base font-normal text-rx-dim">(<?= count($items) ?> item<?= count($items)!==1?'s':'' ?>)</span><?php endif; ?>
  </h1>

  <?php if (empty($items)): ?>
    <div class="rx-card py-28 text-center">
      <div class="flex justify-center mb-5">
        <div class="w-20 h-20 rounded-2xl bg-rx-surface2 flex items-center justify-center">
          <svg class="w-10 h-10 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
          </svg>
        </div>
      </div>
      <h2 class="text-xl font-semibold mb-2 text-rx-text">Your cart is empty</h2>
      <p class="text-sm mb-6 text-rx-muted">Add some medicines or health products to get started.</p>
      <a href="/products" class="rx-btn rx-btn-primary inline-flex">Browse Products</a>
    </div>
  <?php else: ?>
    <div class="flex flex-col lg:flex-row gap-6">

      <!-- Items -->
      <div class="flex-1">
        <div class="rx-card overflow-hidden divide-y divide-rx-border">
          <?php foreach ($items as $item): ?>
            <div class="p-5 flex items-center gap-4">
              <a href="/products/<?= $item['product_id'] ?>/<?= urlencode($item['slug']) ?>"
                class="w-16 h-16 rounded-xl flex items-center justify-center shrink-0 overflow-hidden bg-rx-surface2">
                <?= rx_img_tag($item, 'w-full h-full object-cover') ?>
              </a>
              <div class="flex-1 min-w-0">
                <a href="/products/<?= $item['product_id'] ?>/<?= urlencode($item['slug']) ?>"
                  class="font-semibold text-sm leading-snug line-clamp-2 text-rx-text hover:text-rx-brand transition-colors">
                  <?= htmlspecialchars($item['name']) ?>
                </a>
                <p class="text-sm font-bold mt-1 text-rx-brand"><?= rx_price($item['price_pence']) ?></p>
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <form method="post" action="/cart/update" class="flex items-center rounded-lg overflow-hidden border border-rx-border">
                  <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>"/>
                  <button name="qty" value="<?= $item['qty']-1 ?>" class="px-2.5 py-2 font-bold text-rx-muted hover:bg-rx-surface2 transition-colors">−</button>
                  <span class="px-3 text-sm font-semibold text-rx-text"><?= $item['qty'] ?></span>
                  <button name="qty" value="<?= $item['qty']+1 ?>" class="px-2.5 py-2 font-bold text-rx-muted hover:bg-rx-surface2 transition-colors">+</button>
                </form>
                <form method="post" action="/cart/remove">
                  <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>"/>
                  <button type="submit" class="p-2 rounded-lg text-rx-dim hover:text-rx-red hover:bg-rx-redbg transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                  </button>
                </form>
              </div>
              <div class="text-right shrink-0 w-20">
                <span class="font-bold text-rx-text"><?= rx_price($item['price_pence'] * $item['qty']) ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-3 flex justify-between">
          <a href="/products" class="text-sm text-rx-brand hover:underline">← Continue Shopping</a>
          <form method="post" action="/cart/clear">
            <button class="text-sm text-rx-dim hover:text-rx-red transition-colors">Clear cart</button>
          </form>
        </div>
      </div>

      <!-- Summary -->
      <div class="lg:w-80 shrink-0">
        <div class="rx-card p-6 sticky top-28">
          <h2 class="font-bold mb-4 text-rx-text">Order Summary</h2>
          <div class="space-y-3 text-sm">
            <div class="flex justify-between text-rx-muted"><span>Subtotal</span><span><?= rx_price($total) ?></span></div>
            <div class="flex justify-between text-rx-muted">
              <span>Delivery</span>
              <span><?= $shipping === 0 ? '<span class="text-rx-green font-semibold">Free</span>' : rx_price($shipping) ?></span>
            </div>
            <?php if ($total < 3000): ?>
              <p class="text-xs rounded-lg px-3 py-2 bg-rx-brandbg text-rx-brand">Add <?= rx_price(3000 - $total) ?> more for free delivery</p>
            <?php endif; ?>
            <div class="flex justify-between font-bold text-base pt-3 border-t border-rx-border text-rx-text">
              <span>Total</span><span><?= rx_price($grand) ?></span>
            </div>
          </div>
          <a href="/checkout" class="rx-btn rx-btn-primary w-full mt-5 justify-center">Proceed to Checkout</a>
          <p class="text-xs text-center mt-3 text-rx-dim flex items-center justify-center gap-1">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            Secure checkout
          </p>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
