<?php
$cartCount   = rx_cart_count();
$flash       = rx_flash_html();
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$currentQ    = $_GET['q'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<script>
(function(){try{fetch('/api/track/view',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({path:location.pathname,referrer:document.referrer||''})}).catch(function(){});}catch(e){}})();
</script>
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?= htmlspecialchars($pageTitle ?? 'GrandRX') ?> — GrandRX Pharmacy</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet"/>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { sans: ['Inter', 'sans-serif'] },
          colors: {
            rx: {
              bg:        '#F7F9FC',
              surface:   '#FFFFFF',
              surface2:  '#F1F5FB',
              border:    '#E2E8F4',
              text:      '#0F172A',
              muted:     '#64748B',
              dim:       '#94A3B8',
              brand:     '#4D82F0',
              branddark: '#3A6AD8',
              brandbg:   '#EEF3FE',
              teal:      '#0D9488',
              green:     '#16A34A',
              greenbg:   '#DCFCE7',
              amber:     '#D97706',
              amberbg:   '#FEF3C7',
              red:       '#DC2626',
              redbg:     '#FEE2E2',
            }
          },
          boxShadow: {
            'card':  '0 1px 4px rgba(0,0,0,0.06), 0 4px 16px rgba(0,0,0,0.04)',
            'card-hover': '0 4px 24px rgba(0,0,0,0.10)',
            'glow':  '0 0 20px rgba(77,130,240,0.18)',
          },
          screens: {
            '3xl': '1800px',
          }
        }
      }
    }
  </script>
  <style>
    * { box-sizing: border-box; }
    body { font-family: 'Inter', sans-serif; background: #F7F9FC; color: #0F172A; }
    .rx-card { background: #FFFFFF; border: 1px solid #E2E8F4; border-radius: 16px; box-shadow: 0 1px 4px rgba(0,0,0,0.06); }
    .rx-card-hover { transition: border-color 0.2s, box-shadow 0.2s; }
    .rx-card-hover:hover { border-color: #c7d9fc; box-shadow: 0 4px 24px rgba(77,130,240,0.10); }
    .rx-input { background: #FFFFFF; border: 1.5px solid #D1D9E8; color: #0F172A; border-radius: 10px; padding: 10px 14px; font-size: 14px; transition: border-color 0.2s, box-shadow 0.2s; width: 100%; outline: none; }
    .rx-input:focus { border-color: #4D82F0; box-shadow: 0 0 0 3px rgba(77,130,240,0.12); }
    .rx-input::placeholder { color: #94A3B8; }
    .rx-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; font-weight: 600; font-size: 14px; border-radius: 10px; padding: 10px 20px; transition: all 0.2s; cursor: pointer; border: none; }
    .rx-btn-primary { background: #4D82F0; color: #fff; }
    .rx-btn-primary:hover { background: #3A6AD8; box-shadow: 0 4px 16px rgba(77,130,240,0.30); transform: translateY(-1px); }
    .rx-btn-ghost { background: #FFFFFF; color: #0F172A; border: 1.5px solid #E2E8F4; }
    .rx-btn-ghost:hover { background: #F1F5FB; border-color: #c7d9fc; }
    .rx-btn-green { background: #16A34A; color: #fff; }
    .rx-btn-green:hover { background: #15803D; box-shadow: 0 4px 16px rgba(22,163,74,0.25); transform: translateY(-1px); }
    .rx-badge-rx { background: #FEF3C7; color: #D97706; border: 1px solid #FDE68A; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 6px; }
    img.rx-product-img { object-fit: cover; width: 100%; height: 100%; }
    .nav-blur { backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); }
    .section-divider { border-top: 1px solid #E2E8F4; }
    ::-webkit-scrollbar { width: 6px; } ::-webkit-scrollbar-track { background: #F1F5FB; }
    ::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 3px; }
    ::-webkit-scrollbar-thumb:hover { background: #94A3B8; }
    select.rx-input { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2394A3B8' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; background-size: 16px; padding-right: 36px; }
  </style>
</head>
<body class="min-h-screen flex flex-col">

<!-- Top ribbon -->
<div class="bg-rx-brand text-white text-xs py-2 text-center font-medium tracking-wide">
  <span class="inline-flex items-center gap-1.5">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
    Free delivery on orders over £30
  </span>
  <span class="mx-3 opacity-40">·</span>
  <span class="inline-flex items-center gap-1.5">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    Same-day dispatch before 2pm
  </span>
  <span class="mx-3 opacity-40">·</span>
  <span class="inline-flex items-center gap-1.5">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
    Discreet packaging
  </span>
</div>

<!-- Navigation -->
<nav class="nav-blur sticky top-0 z-50 bg-white border-b border-rx-border" style="background:rgba(255,255,255,0.96);">
  <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14">
    <div class="flex items-center h-16 gap-4">

      <!-- Logo -->
      <a href="/" class="flex items-center gap-2.5 shrink-0">
        <div class="w-8 h-8 rounded-xl flex items-center justify-center" style="background:linear-gradient(135deg,#4D82F0,#0D9488);">
          <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
          </svg>
        </div>
        <span class="text-[18px] font-bold tracking-tight text-rx-text">Grand<span class="text-rx-brand">RX</span></span>
      </a>

      <!-- Search -->
      <form action="/products" method="get" class="hidden md:flex flex-1 max-w-xl">
        <div class="relative w-full">
          <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 pointer-events-none text-rx-dim" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="q" value="<?= htmlspecialchars($currentQ) ?>"
            placeholder="Search medicines, vitamins, devices…"
            class="rx-input pl-10 pr-4"/>
        </div>
      </form>

      <div class="flex-1 hidden md:block"></div>

      <!-- Right nav -->
      <div class="flex items-center gap-2">
        <?php if ($user ?? null): ?>
          <a href="/account" class="hidden sm:flex items-center gap-2 rx-btn rx-btn-ghost text-sm py-2 px-3">
            <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold bg-rx-brandbg text-rx-brand">
              <?= strtoupper(substr($user['name'], 0, 1)) ?>
            </div>
            <span class="hidden lg:inline text-sm text-rx-text"><?= htmlspecialchars(explode(' ', $user['name'])[0]) ?></span>
          </a>
          <a href="/logout" class="hidden sm:inline text-sm text-rx-muted hover:text-rx-red transition-colors">Logout</a>
        <?php else: ?>
          <a href="/login" class="hidden sm:inline text-sm font-medium text-rx-muted hover:text-rx-text transition-colors">Login</a>
          <a href="/register" class="hidden sm:inline rx-btn rx-btn-primary text-sm py-2 px-4">Register</a>
        <?php endif; ?>

        <!-- Cart -->
        <a href="/cart" class="relative flex items-center justify-center w-10 h-10 rounded-xl rx-btn-ghost border border-rx-border">
          <svg class="w-5 h-5 text-rx-text" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
          </svg>
          <?php if ($cartCount > 0): ?>
            <span class="absolute -top-1 -right-1 bg-rx-brand text-white text-[10px] w-4 h-4 rounded-full flex items-center justify-center font-bold">
              <?= $cartCount > 9 ? '9+' : $cartCount ?>
            </span>
          <?php endif; ?>
        </a>
      </div>
    </div>

    <!-- Category bar -->
    <div class="hidden md:flex items-center gap-1 pb-2 overflow-x-auto border-t border-rx-border pt-2">
      <?php
      static $navCats = null;
      if ($navCats === null) $navCats = rx_query(
        'SELECT c.name, c.slug FROM rx_categories c
         WHERE EXISTS (SELECT 1 FROM rx_products p WHERE p.category_id = c.id AND p.active = 1)
         ORDER BY c.sort_order'
      );
      foreach ($navCats as $c):
        $active = ($currentPath === '/products' && ($_GET['cat'] ?? '') === $c['slug']);
      ?>
        <a href="/products?cat=<?= urlencode($c['slug']) ?>"
          class="whitespace-nowrap text-xs px-3 py-1.5 rounded-full font-medium transition-all <?= $active ? 'bg-rx-brand text-white' : 'text-rx-muted hover:bg-rx-surface2 hover:text-rx-text' ?>">
          <?= htmlspecialchars($c['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</nav>

<!-- Flash -->
<?php if ($flash): ?>
<div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 pt-4">
  <?= $flash ?>
</div>
<?php endif; ?>

<main class="flex-1">
