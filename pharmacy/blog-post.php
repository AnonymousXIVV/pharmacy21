<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

// Extract slug from URI
$slug = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$slug = preg_replace('/[^a-z0-9\-]/', '', strtolower($slug));

$post = rx_one(
    "SELECT p.*, pc.name AS category_name, pc.slug AS category_slug, u.name AS author_name
     FROM rx_posts p
     LEFT JOIN rx_post_categories pc ON pc.id = p.category_id
     LEFT JOIN rx_admin_users u ON u.id = p.author_id
     WHERE p.slug = ? AND p.status = 'published'",
    [$slug]
);

if (!$post) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

// Related products
$relatedProducts = rx_query(
    "SELECT prod.*, (SELECT url FROM rx_product_images WHERE product_id=prod.id ORDER BY sort_order LIMIT 1) AS primary_image
     FROM rx_post_products pp JOIN rx_products prod ON prod.id = pp.product_id
     WHERE pp.post_id = ? ORDER BY pp.sort_order",
    [$post['id']]
);

// Recent posts (sidebar)
$recentPosts = rx_query(
    "SELECT title, slug, published_at, featured_image FROM rx_posts WHERE status='published' AND id != ? ORDER BY published_at DESC LIMIT 4",
    [$post['id']]
);

$pageTitle  = $post['title'];
$metaDesc   = $post['meta_description'] ?: mb_substr(strip_tags($post['excerpt'] ?: $post['content']), 0, 155) . '…';
$canonicalUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'grandrx.co.uk') . '/blog/' . $post['slug'];

require __DIR__ . '/includes/header.php';

// Inject SEO meta
echo '<script>(function(){var m=['.
    '["description",'.json_encode($metaDesc).'],'.
    '["og:title",'.json_encode($post['title'].' — GrandRX Health Blog').'],'.
    '["og:description",'.json_encode($metaDesc).'],'.
    '["og:type","article"],'.
    '["og:url",'.json_encode($canonicalUrl).'],'.
    ($post['featured_image'] ? '["og:image",'.json_encode($post['featured_image']).'],' : '').
    '];m.forEach(function(x){var e=document.createElement("meta");'.
    'if(x[0].startsWith("og:"))e.setAttribute("property",x[0]);else e.setAttribute("name",x[0]);'.
    'e.setAttribute("content",x[1]);document.head.appendChild(e);});'.
    'var l=document.createElement("link");l.rel="canonical";l.href='.json_encode($canonicalUrl).';'.
    'document.head.appendChild(l);})();</script>';

// Article schema (JSON-LD)
$schemaData = [
    '@context'         => 'https://schema.org',
    '@type'            => 'Article',
    'headline'         => $post['title'],
    'description'      => $metaDesc,
    'datePublished'    => $post['published_at'] ?? $post['created_at'],
    'dateModified'     => $post['updated_at'],
    'url'              => $canonicalUrl,
    'author'           => ['@type' => 'Person', 'name' => $post['author_name'] ?: 'GrandRX Pharmacy'],
    'publisher'        => ['@type' => 'Organization', 'name' => 'GrandRX Pharmacy', 'url' => 'https://' . ($_SERVER['HTTP_HOST'] ?? 'grandrx.co.uk')],
];
if ($post['featured_image']) $schemaData['image'] = $post['featured_image'];
echo '<script type="application/ld+json">' . json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
?>

<div class="max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-10">
  <div class="flex flex-col lg:flex-row gap-10 items-start">

    <!-- Article -->
    <article class="flex-1 min-w-0">

      <!-- Breadcrumb -->
      <nav class="flex items-center gap-2 text-xs text-rx-dim mb-6">
        <a href="/" class="hover:text-rx-brand transition-colors">Home</a>
        <span>›</span>
        <a href="/blog" class="hover:text-rx-brand transition-colors">Blog</a>
        <?php if ($post['category_name']): ?>
          <span>›</span>
          <a href="/blog?cat=<?= urlencode($post['category_slug']) ?>" class="hover:text-rx-brand transition-colors"><?= htmlspecialchars($post['category_name']) ?></a>
        <?php endif; ?>
        <span>›</span>
        <span class="text-rx-text truncate max-w-[200px]"><?= htmlspecialchars($post['title']) ?></span>
      </nav>

      <!-- Featured image -->
      <?php if ($post['featured_image']): ?>
        <img src="<?= htmlspecialchars($post['featured_image']) ?>"
             alt="<?= htmlspecialchars($post['title']) ?>"
             class="w-full max-h-80 object-cover rounded-2xl mb-8 border border-rx-border" loading="eager"/>
      <?php endif; ?>

      <!-- Title + meta -->
      <?php if ($post['category_name']): ?>
        <a href="/blog?cat=<?= urlencode($post['category_slug']) ?>"
           class="inline-block text-xs font-bold text-rx-brand uppercase tracking-wider mb-3">
          <?= htmlspecialchars($post['category_name']) ?>
        </a>
      <?php endif; ?>

      <h1 class="text-3xl sm:text-4xl font-extrabold text-rx-text leading-tight mb-4">
        <?= htmlspecialchars($post['title']) ?>
      </h1>

      <div class="flex items-center gap-3 text-sm text-rx-dim mb-8 border-b border-rx-border pb-6">
        <?php if ($post['author_name']): ?>
          <span class="flex items-center gap-1.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            <?= htmlspecialchars($post['author_name']) ?>
          </span>
          <span class="text-rx-border">·</span>
        <?php endif; ?>
        <?php if ($post['published_at']): ?>
          <span><?= date('j F Y', strtotime($post['published_at'])) ?></span>
        <?php endif; ?>
      </div>

      <!-- Content -->
      <div class="prose prose-invert max-w-none text-rx-text text-base leading-relaxed
                  [&_h2]:text-xl [&_h2]:font-bold [&_h2]:mt-8 [&_h2]:mb-3 [&_h2]:text-rx-text
                  [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:text-rx-text
                  [&_p]:mb-4 [&_p]:text-rx-dim
                  [&_ul]:mb-4 [&_ul]:pl-5 [&_ul]:list-disc [&_ul]:text-rx-dim
                  [&_ol]:mb-4 [&_ol]:pl-5 [&_ol]:list-decimal [&_ol]:text-rx-dim
                  [&_li]:mb-1.5
                  [&_strong]:text-rx-text [&_strong]:font-semibold
                  [&_a]:text-rx-brand [&_a]:underline
                  [&_blockquote]:border-l-4 [&_blockquote]:border-rx-brand [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-rx-dim">
        <?= $post['content'] /* Content is admin-controlled, stored as HTML */ ?>
      </div>

      <!-- Related products -->
      <?php if (!empty($relatedProducts)): ?>
        <div class="mt-10 pt-8 border-t border-rx-border">
          <h2 class="text-lg font-bold text-rx-text mb-5">Related Products</h2>
          <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
            <?php foreach ($relatedProducts as $p): ?>
              <?php
                $salePrice = ($p['discount_pence'] > 0) ? $p['price_pence'] - $p['discount_pence'] : null;
                $imgSrc    = $p['primary_image'] ?? $p['image_url'] ?? '';
              ?>
              <a href="/products/<?= $p['id'] ?>/<?= urlencode($p['slug']) ?>"
                 class="group flex flex-col bg-rx-surface rounded-xl border border-rx-border p-3 hover:border-rx-brand transition-all">
                <div class="w-full h-24 rounded-lg overflow-hidden mb-3 bg-rx-surface2 flex items-center justify-center">
                  <?php if ($imgSrc): ?>
                    <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($p['name']) ?>"
                         class="w-full h-full object-cover" loading="lazy"/>
                  <?php else: ?>
                    <span class="text-3xl"><?= htmlspecialchars($p['image_emoji'] ?: '💊') ?></span>
                  <?php endif; ?>
                </div>
                <div class="text-xs font-semibold text-rx-text line-clamp-2 group-hover:text-rx-brand transition-colors mb-1">
                  <?= htmlspecialchars($p['name']) ?>
                </div>
                <div class="text-xs font-bold <?= $salePrice ? 'text-rx-green' : 'text-rx-brand' ?>">
                  <?= rx_price($salePrice ?? $p['price_pence']) ?>
                  <?php if ($salePrice): ?><span class="line-through text-rx-dim font-normal ml-1"><?= rx_price($p['price_pence']) ?></span><?php endif; ?>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

    </article>

    <!-- Sidebar -->
    <aside class="w-full lg:w-64 flex-shrink-0 lg:sticky lg:top-4">

      <?php if (!empty($recentPosts)): ?>
        <div class="bg-rx-surface border border-rx-border rounded-2xl p-5 mb-6">
          <h3 class="font-bold text-rx-text mb-4 text-sm uppercase tracking-wider">More Articles</h3>
          <ul class="space-y-4">
            <?php foreach ($recentPosts as $r): ?>
              <li>
                <a href="/blog/<?= htmlspecialchars($r['slug']) ?>" class="flex gap-3 group">
                  <?php if ($r['featured_image']): ?>
                    <img src="<?= htmlspecialchars($r['featured_image']) ?>" alt=""
                         class="w-14 h-14 rounded-lg object-cover flex-shrink-0" loading="lazy"/>
                  <?php else: ?>
                    <div class="w-14 h-14 rounded-lg bg-rx-brand/10 flex items-center justify-center text-xl flex-shrink-0">💊</div>
                  <?php endif; ?>
                  <div>
                    <p class="text-xs font-semibold text-rx-text group-hover:text-rx-brand transition-colors line-clamp-2"><?= htmlspecialchars($r['title']) ?></p>
                    <p class="text-xs text-rx-dim mt-0.5"><?= $r['published_at'] ? date('j M Y', strtotime($r['published_at'])) : '' ?></p>
                  </div>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <div class="bg-rx-brand/5 border border-rx-brand/20 rounded-2xl p-5 text-center">
        <div class="text-2xl mb-2">💊</div>
        <p class="text-sm font-semibold text-rx-text mb-1">Need a medicine?</p>
        <p class="text-xs text-rx-dim mb-4">Browse our full range of pharmacy products.</p>
        <a href="/products" class="rx-btn rx-btn-primary text-xs px-4 py-2">Shop Now</a>
      </div>

    </aside>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
