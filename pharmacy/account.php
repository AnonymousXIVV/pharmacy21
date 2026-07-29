<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

$user   = rx_require_auth('/login');
$orders = rx_query('SELECT * FROM rx_orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 30', [$user['id']]);

$statusColors = [
    'pending'    => ['#FEF3C7','#D97706','#FDE68A'],
    'confirmed'  => ['#EEF3FE','#4D82F0','#BFDBFE'],
    'processing' => ['#EDE9FE','#7C3AED','#DDD6FE'],
    'dispatched' => ['#F5F3FF','#8B5CF6','#E9D5FF'],
    'delivered'  => ['#DCFCE7','#16A34A','#86EFAC'],
    'cancelled'  => ['#FEE2E2','#DC2626','#FCA5A5'],
];

$delivered  = array_filter($orders, fn($o) => $o['status'] === 'delivered');
$totalSpent = array_sum(array_column($orders, 'total_pence'));
$pageTitle  = 'My Account';
require __DIR__ . '/includes/header.php';
?>

<div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-8">
  <!-- Header -->
  <div class="flex items-center gap-4 mb-8">
    <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-xl font-bold shrink-0 bg-rx-brandbg text-rx-brand">
      <?= strtoupper(substr($user['name'], 0, 1)) ?>
    </div>
    <div class="flex-1">
      <h1 class="text-2xl font-bold text-rx-text"><?= htmlspecialchars($user['name']) ?></h1>
      <p class="text-sm text-rx-dim"><?= htmlspecialchars($user['email']) ?></p>
    </div>
    <a href="/logout" class="rx-btn rx-btn-ghost text-sm py-2 px-4 text-rx-red border-red-200 hover:bg-rx-redbg">Logout</a>
  </div>

  <!-- Stats -->
  <div class="grid grid-cols-3 gap-4 mb-8">
    <?php foreach ([
      [count($orders), 'Total Orders', 'text-rx-brand'],
      [count($delivered), 'Delivered', 'text-rx-green'],
      [rx_price($totalSpent), 'Total Spent', 'text-rx-text'],
    ] as [$val, $label, $cls]): ?>
      <div class="rx-card p-5 text-center">
        <p class="text-3xl font-extrabold mb-1 <?= $cls ?>"><?= $val ?></p>
        <p class="text-xs text-rx-dim"><?= $label ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Orders -->
  <h2 class="text-xl font-bold mb-4 text-rx-text">Order History</h2>

  <?php if (empty($orders)): ?>
    <div class="rx-card py-20 text-center">
      <div class="flex justify-center mb-4">
        <div class="w-16 h-16 rounded-2xl bg-rx-surface2 flex items-center justify-center">
          <svg class="w-8 h-8 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
        </div>
      </div>
      <p class="font-semibold mb-1 text-rx-text">No orders yet</p>
      <p class="text-sm mb-5 text-rx-dim">Start shopping to place your first order.</p>
      <a href="/products" class="rx-btn rx-btn-primary inline-flex">Browse Products</a>
    </div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($orders as $o):
        [$sbg, $scol, $sborder] = $statusColors[$o['status']] ?? ['#F1F5FB', '#64748B', '#E2E8F4'];
        $itemCount = (int)(rx_one('SELECT COUNT(*) AS n FROM rx_order_items WHERE order_id = ?', [$o['id']])['n'] ?? 0);
      ?>
        <a href="/account/orders/<?= $o['id'] ?>"
          class="rx-card rx-card-hover flex items-center gap-4 p-5 block transition-all">
          <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 font-bold text-sm bg-rx-brandbg text-rx-brand">
            #<?= $o['id'] ?>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-1 flex-wrap">
              <span class="text-sm font-semibold text-rx-text">Order #<?= $o['id'] ?></span>
              <span class="text-xs px-2.5 py-0.5 rounded-full font-semibold" style="background:<?= $sbg ?>;color:<?= $scol ?>;border:1px solid <?= $sborder ?>;">
                <?= ucfirst($o['status']) ?>
              </span>
              <?php if ($o['payment_asset']): ?>
                <span class="text-xs px-2 py-0.5 rounded-full bg-rx-greenbg text-rx-green border border-green-200">
                  <?= htmlspecialchars($o['payment_asset']) ?> sent
                </span>
              <?php endif; ?>
            </div>
            <p class="text-xs text-rx-dim">
              <?= date('j M Y', strtotime($o['created_at'])) ?> ·
              <?= $itemCount ?> item<?= $itemCount!==1?'s':'' ?> ·
              <?= htmlspecialchars($o['city']) ?>
            </p>
          </div>
          <div class="text-right shrink-0">
            <p class="font-bold text-rx-text"><?= rx_price($o['total_pence']) ?></p>
            <p class="text-xs mt-1 text-rx-brand">View →</p>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
