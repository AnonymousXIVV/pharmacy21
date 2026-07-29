<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$user    = rx_require_auth('/login');
$parts   = explode('/', trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/'));
$orderId = (int)end($parts);

$order = rx_one('SELECT * FROM rx_orders WHERE id = ? AND user_id = ?', [$orderId, $user['id']]);
if (!$order) { header('Location: /account'); exit; }

$items = rx_query('SELECT * FROM rx_order_items WHERE order_id = ?', [$orderId]);

$statusColors = [
    'pending'    => ['#FEF3C7','#D97706','#FDE68A'],
    'confirmed'  => ['#EEF3FE','#4D82F0','#BFDBFE'],
    'processing' => ['#EDE9FE','#7C3AED','#DDD6FE'],
    'dispatched' => ['#F5F3FF','#8B5CF6','#E9D5FF'],
    'delivered'  => ['#DCFCE7','#16A34A','#86EFAC'],
    'cancelled'  => ['#FEE2E2','#DC2626','#FCA5A5'],
];
[$sbg, $scol, $sborder] = $statusColors[$order['status']] ?? ['#F1F5FB', '#64748B', '#E2E8F4'];

$steps   = ['pending','confirmed','processing','dispatched','delivered'];
$curStep = array_search($order['status'], $steps);

$itemsTotal   = array_sum(array_map(fn($i) => $i['price_pence'] * $i['qty'], $items));
$shippingCost = $order['total_pence'] - $itemsTotal;

$pageTitle = 'Order #' . $orderId;
require __DIR__ . '/includes/header.php';
?>

<div class="w-full max-w-[900px] mx-auto px-4 sm:px-6 lg:px-8 py-8">
  <a href="/account" class="inline-flex items-center gap-2 text-sm mb-6 text-rx-brand hover:text-rx-branddark transition-colors">
    ← Back to my orders
  </a>

  <!-- Header card -->
  <div class="rx-card p-6 mb-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
      <div>
        <h1 class="text-xl font-bold text-rx-text">Order #<?= $orderId ?></h1>
        <p class="text-sm mt-0.5 text-rx-dim">Placed <?= date('j F Y, g:ia', strtotime($order['created_at'])) ?></p>
      </div>
      <span class="inline-flex items-center px-3 py-1.5 rounded-full text-sm font-semibold"
        style="background:<?= $sbg ?>;color:<?= $scol ?>;border:1px solid <?= $sborder ?>;">
        <?= ucfirst($order['status']) ?>
      </span>
    </div>

    <!-- Progress -->
    <?php if ($order['status'] !== 'cancelled'): ?>
      <div class="flex items-center">
        <?php foreach ($steps as $i => $step):
          $done   = $curStep !== false && $i <= $curStep;
          $active = $curStep !== false && $i === $curStep;
        ?>
          <div class="flex items-center <?= $i < count($steps)-1 ? 'flex-1' : '' ?>">
            <div class="flex flex-col items-center">
              <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold transition-all"
                style="<?= $done ? 'background:#4D82F0;color:#fff;' : 'background:#F1F5FB;color:#94A3B8;border:1.5px solid #E2E8F4;' ?>">
                <?= ($done && !$active) ? '✓' : ($i+1) ?>
              </div>
              <p class="text-xs mt-1 hidden sm:block" style="color:<?= $done ? '#4D82F0' : '#94A3B8' ?>;"><?= ucfirst($step) ?></p>
            </div>
            <?php if ($i < count($steps)-1): ?>
              <div class="flex-1 h-0.5 mx-2" style="background:<?= ($curStep!==false && $i < $curStep) ? '#4D82F0' : '#E2E8F4' ?>;"></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Payment info -->
  <?php if ($order['payment_asset']): ?>
    <div class="rx-card p-5 mb-5">
      <h3 class="font-semibold mb-3 text-rx-text">Payment Submitted</h3>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
        <div>
          <p class="text-xs mb-1 text-rx-dim">Cryptocurrency</p>
          <p class="font-semibold text-rx-text"><?= htmlspecialchars($order['payment_asset']) ?></p>
        </div>
        <?php if ($order['payment_network']): ?>
          <div>
            <p class="text-xs mb-1 text-rx-dim">Network</p>
            <p class="font-semibold text-rx-text"><?= htmlspecialchars($order['payment_network']) ?></p>
          </div>
        <?php endif; ?>
        <div class="<?= !$order['payment_network'] ? 'col-span-2' : '' ?> sm:col-span-1">
          <p class="text-xs mb-1 text-rx-dim">Payment sent</p>
          <p class="font-semibold text-rx-green"><?= date('j M Y', strtotime($order['paid_at'])) ?></p>
        </div>
        <?php if ($order['payment_address']): ?>
          <div class="col-span-2 sm:col-span-3">
            <p class="text-xs mb-1 text-rx-dim">Address</p>
            <code class="text-xs break-all font-mono text-rx-muted"><?= htmlspecialchars($order['payment_address']) ?></code>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php elseif ($order['status'] === 'pending'): ?>
    <div class="rx-card p-5 mb-5 flex items-center gap-4 bg-rx-amberbg border-yellow-200">
      <div class="w-10 h-10 rounded-xl bg-yellow-100 flex items-center justify-center shrink-0">
        <svg class="w-5 h-5 text-rx-amber" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
      <div class="flex-1">
        <p class="font-semibold mb-1 text-rx-amber">Payment Pending</p>
        <p class="text-sm text-rx-muted">Your order is awaiting payment. Complete payment to confirm your order.</p>
      </div>
      <a href="/payment/<?= $orderId ?>" class="rx-btn rx-btn-primary shrink-0">Pay Now</a>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-5">
    <!-- Delivery -->
    <div class="rx-card p-5">
      <p class="text-xs font-semibold uppercase tracking-widest mb-3 text-rx-dim">Delivery Address</p>
      <p class="font-semibold text-rx-text"><?= htmlspecialchars($user['name']) ?></p>
      <p class="text-sm mt-1 text-rx-muted"><?= htmlspecialchars($order['address_line1']) ?></p>
      <?php if ($order['address_line2']): ?><p class="text-sm text-rx-muted"><?= htmlspecialchars($order['address_line2']) ?></p><?php endif; ?>
      <p class="text-sm text-rx-muted"><?= htmlspecialchars($order['city']) ?>, <?= htmlspecialchars($order['postcode']) ?></p>
    </div>
    <!-- Summary -->
    <div class="rx-card p-5">
      <p class="text-xs font-semibold uppercase tracking-widest mb-3 text-rx-dim">Payment Summary</p>
      <div class="space-y-2 text-sm">
        <div class="flex justify-between text-rx-muted"><span>Items</span><span><?= rx_price($itemsTotal) ?></span></div>
        <div class="flex justify-between text-rx-muted"><span>Delivery</span><span><?= $shippingCost<=0 ? '<span class="text-rx-green font-medium">Free</span>' : rx_price($shippingCost) ?></span></div>
        <div class="flex justify-between font-bold pt-2 border-t border-rx-border text-rx-text"><span>Total</span><span><?= rx_price($order['total_pence']) ?></span></div>
      </div>
    </div>
  </div>

  <!-- Items -->
  <div class="rx-card overflow-hidden">
    <div class="px-5 py-4 border-b border-rx-border">
      <h3 class="font-semibold text-rx-text">Items Ordered (<?= count($items) ?>)</h3>
    </div>
    <div>
      <?php foreach ($items as $item): ?>
        <div class="px-5 py-4 flex items-center gap-4 border-b border-rx-border last:border-0">
          <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 bg-rx-surface2">
            <svg class="w-6 h-6 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
            </svg>
          </div>
          <div class="flex-1 min-w-0">
            <p class="font-medium text-sm text-rx-text"><?= htmlspecialchars($item['name']) ?></p>
            <p class="text-xs mt-0.5 text-rx-dim">Qty: <?= $item['qty'] ?> × <?= rx_price($item['price_pence']) ?></p>
          </div>
          <span class="font-bold text-sm shrink-0 text-rx-text"><?= rx_price($item['price_pence'] * $item['qty']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($order['notes']): ?>
    <div class="mt-4 rounded-xl p-4 text-sm bg-rx-amberbg border border-yellow-200 text-rx-amber">
      <span class="font-semibold">Delivery note:</span> <?= htmlspecialchars($order['notes']) ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
