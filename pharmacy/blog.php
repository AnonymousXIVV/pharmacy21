<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

$q       = trim((string)($_GET['q']   ?? ''));
$catSlug = trim((string)($_GET['cat'] ?? ''));

$sql    = "SELECT p.*, pc.name AS category_name, pc.slug AS category_slug, u.name AS author_name
           FROM rx_posts p
           LEFT JOIN rx_post_categories pc ON pc.id = p.category_id
           LEFT JOIN rx_admin_users u ON u.id = p.author_id
           WHERE p.status = 'published'";
$params = [];
if ($catSlug) { $sql .= " AND pc.slug = ?"; $params[] = $catSlug; }
if ($q)       { $sql .= " AND (p.title LIKE ? OR p.excerpt LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
$sql .= " ORDER BY p.published_at DESC LIMIT 24";

$posts      = rx_query($sql, $params);
$categories = rx_query("SELECT pc.* FROM rx_post_categories pc WHERE EXISTS (SELECT 1 FROM rx_posts WHERE category_id=pc.id AND status='published') ORDER BY name");
$pageTitle  = 'Health Blog';

require __DIR__ . '/includes/header.php';
?>

<div class="max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-10">

  <!-- Header -->
  <div class="mb-8">
    <h1 class="text-3xl font-extrabold text-rx-text mb-2">Health &amp; Wellness Blog</h1>
    <p class="text-rx-dim">Expert advice, medicine guides, and healthy living tips from our pharmacists.</p>
  </div>

  <div class="flex flex-col lg:flex-row gap-8">

    <!-- Main posts grid -->
    <div class="flex-1 min-w-0">

      <!-- Search + filter bar -->
      <form method="get" action="/blog" class="flex gap-3 mb-6 flex-wrap">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search articles…"
          class="flex-1 min-w-[200px] px-4 py-2.5 rounded-xl border border-rx-border bg-rx-surface2 text-rx-text text-sm outline-none focus:border-rx-brand"/>
        <select name="cat" onchange="this.form.submit()"
          class="px-3 py-2.5 rounded-xl border border-rx-border bg-rx-surface2 text-rx-text text-sm outline-none cursor-pointer">
          <option value="">All Categories</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= htmlspecialchars($c['slug']) ?>" <?= $c['slug']===$catSlug?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="rx-btn rx-btn-primary text-sm px-5">Search</button>
        <?php if ($q || $catSlug): ?>
          <a href="/blog" class="rx-btn text-sm px-4">Clear</a>
        <?php endif; ?>
      </form>

      <?php if (empty($posts)): ?>
        <div class="text-center py-16 text-rx-dim">
          <div class="text-5xl mb-4">📰</div>
          <p class="font-semibold text-rx-text mb-1">No articles yet</p>
          <p class="text-sm">Check back soon for health tips and guides.</p>
        </div>
      <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
          <?php foreach ($posts as $post): ?>
            <a href="/blog/<?= htmlspecialchars($post['slug']) ?>"
               class="group flex flex-col bg-rx-surface rounded-2xl border border-rx-border overflow-hidden hover:border-rx-brand transition-all hover:shadow-lg">
              <?php if ($post['featured_image']): ?>
                <img src="<?= htmlspecialchars($post['featured_image']) ?>"
                     alt="<?= htmlspecialchars($post['title']) ?>"
                     class="w-full h-44 object-cover group-hover:opacity-95 transition-opacity" loading="lazy"/>
              <?php else: ?>
                <div class="w-full h-44 bg-gradient-to-br from-rx-brand/10 to-rx-brand/5 flex items-center justify-center text-5xl">
                  💊
                </div>
              <?php endif; ?>
              <div class="flex-1 flex flex-col p-5">
                <?php if ($post['category_name']): ?>
                  <span class="text-xs font-bold text-rx-brand uppercase tracking-wider mb-2"><?= htmlspecialchars($post['category_name']) ?></span>
                <?php endif; ?>
                <h2 class="text-base font-bold text-rx-text mb-2 line-clamp-2 group-hover:text-rx-brand transition-colors">
                  <?= htmlspecialchars($post['title']) ?>
                </h2>
                <?php if ($post['excerpt']): ?>
                  <p class="text-sm text-rx-dim line-clamp-3 flex-1"><?= htmlspecialchars($post['excerpt']) ?></p>
                <?php endif; ?>
                <div class="mt-4 flex items-center gap-2 text-xs text-rx-dim">
                  <?php if ($post['author_name']): ?>
                    <span>By <?= htmlspecialchars($post['author_name']) ?></span>
                    <span>·</span>
                  <?php endif; ?>
                  <span><?= $post['published_at'] ? date('j M Y', strtotime($post['published_at'])) : '' ?></span>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Sidebar -->
    <aside class="w-full lg:w-64 flex-shrink-0">
      <?php if (!empty($categories)): ?>
        <div class="bg-rx-surface border border-rx-border rounded-2xl p-5 mb-6">
          <h3 class="font-bold text-rx-text mb-3 text-sm uppercase tracking-wider">Categories</h3>
          <ul class="space-y-1">
            <li><a href="/blog" class="text-sm <?= !$catSlug?'font-bold text-rx-brand':'text-rx-dim hover:text-rx-text' ?> transition-colors">All Articles</a></li>
            <?php foreach ($categories as $c): ?>
              <li><a href="/blog?cat=<?= urlencode($c['slug']) ?>"
                     class="text-sm <?= $c['slug']===$catSlug?'font-bold text-rx-brand':'text-rx-dim hover:text-rx-text' ?> transition-colors">
                <?= htmlspecialchars($c['name']) ?>
              </a></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <!-- Recent posts -->
      <?php $recent = rx_query("SELECT title, slug, published_at FROM rx_posts WHERE status='published' ORDER BY published_at DESC LIMIT 5"); ?>
      <?php if (!empty($recent)): ?>
        <div class="bg-rx-surface border border-rx-border rounded-2xl p-5">
          <h3 class="font-bold text-rx-text mb-3 text-sm uppercase tracking-wider">Recent Articles</h3>
          <ul class="space-y-3">
            <?php foreach ($recent as $r): ?>
              <li>
                <a href="/blog/<?= htmlspecialchars($r['slug']) ?>" class="text-sm text-rx-dim hover:text-rx-brand transition-colors line-clamp-2">
                  <?= htmlspecialchars($r['title']) ?>
                </a>
                <p class="text-xs text-rx-dim mt-0.5"><?= $r['published_at'] ? date('j M Y', strtotime($r['published_at'])) : '' ?></p>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
    </aside>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
