<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/flash.php';

http_response_code(404);
$user = rx_current_user();
$pageTitle = 'Page Not Found';
require __DIR__ . '/includes/header.php';
?>

<div class="flex flex-col items-center justify-center px-4 py-32 text-center">
  <div class="w-24 h-24 rounded-3xl bg-rx-surface2 flex items-center justify-center mb-6">
    <svg class="w-12 h-12 text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
    </svg>
  </div>
  <h1 class="text-6xl font-extrabold mb-3 text-rx-text">404</h1>
  <p class="text-lg mb-6 text-rx-muted">Sorry, that page couldn't be found.</p>
  <div class="flex gap-3">
    <a href="/" class="rx-btn rx-btn-primary">Go Home</a>
    <a href="/products" class="rx-btn rx-btn-ghost">Browse Products</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
