<?php
declare(strict_types=1);

// ── Bootstrap ────────────────────────────────────────────────────────────────
define('RX_ROOT',    dirname(__DIR__, 2));
define('RX_DB_PATH', RX_ROOT . '/pharmacy/storage/pharmacy.db');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ── DB ───────────────────────────────────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . RX_DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rx_admin_users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            name          TEXT    NOT NULL,
            email         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
            role          TEXT    NOT NULL DEFAULT 'super_admin'
                          CHECK (role IN ('super_admin','office_manager','team_leader','agent','admin')),
            password_hash TEXT    NOT NULL,
            active        INTEGER NOT NULL DEFAULT 1,
            created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
        );
        CREATE TABLE IF NOT EXISTS rx_admin_sessions (
            token      TEXT    PRIMARY KEY,
            admin_id   INTEGER NOT NULL REFERENCES rx_admin_users(id) ON DELETE CASCADE,
            expires_at TEXT    NOT NULL,
            created_at TEXT    NOT NULL DEFAULT (datetime('now'))
        );
        CREATE TABLE IF NOT EXISTS rx_admin_settings (
            key        TEXT PRIMARY KEY,
            value      TEXT NOT NULL DEFAULT '{}',
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
    ");

    // Seed default super-admin if none exists
    $count = (int)$pdo->query('SELECT COUNT(*) FROM rx_admin_users')->fetchColumn();
    if ($count === 0) {
        $hash = password_hash('Admin123!', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO rx_admin_users (name,email,role,password_hash) VALUES (?,?,?,?)")
            ->execute(['Super Admin', 'admin@grandrx.local', 'super_admin', $hash]);
    }
    // Also ensure the legacy email works
    $legacy = $pdo->prepare("SELECT COUNT(*) FROM rx_admin_users WHERE email='admin@chain-iq.local'");
    $legacy->execute();
    if ((int)$legacy->fetchColumn() === 0) {
        $hash = password_hash('Admin123!', PASSWORD_BCRYPT);
        try {
            $pdo->prepare("INSERT INTO rx_admin_users (name,email,role,password_hash) VALUES (?,?,?,?)")
               ->execute(['Super Admin', 'admin@chain-iq.local', 'super_admin', $hash]);
        } catch (\Throwable) {}
    }

    // New product columns (idempotent)
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN discount_pence INTEGER NOT NULL DEFAULT 0"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN shipping_pence INTEGER NOT NULL DEFAULT 0"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN shipping_time  TEXT    NOT NULL DEFAULT '2-3 days'"); } catch(\Throwable) {}

    // Product images table
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_product_images (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER NOT NULL REFERENCES rx_products(id) ON DELETE CASCADE,
        url        TEXT    NOT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_product_images_pid ON rx_product_images(product_id)"); } catch(\Throwable) {}

    // updated_at column on products (idempotent)
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN updated_at TEXT"); } catch(\Throwable) {}

    // tracking_number on orders (idempotent)
    try { $pdo->exec("ALTER TABLE rx_orders ADD COLUMN tracking_number TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("UPDATE rx_products SET updated_at = created_at WHERE updated_at IS NULL"); } catch(\Throwable) {}

    // Performance & integrity indexes (idempotent)
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_products_category ON rx_products(category_id)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_products_active   ON rx_products(active)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_products_slug     ON rx_products(slug)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uidx_rx_products_slug         ON rx_products(slug)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uidx_rx_product_images_url    ON rx_product_images(product_id, url)"); } catch(\Throwable) {}

    // ── SEO columns on products ──────────────────────────────────────────────
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN meta_title TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN meta_description TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN focus_keyword TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN og_image_url TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN noindex INTEGER NOT NULL DEFAULT 0"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN canonical_url TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN sale_price_pence INTEGER NOT NULL DEFAULT 0"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN sale_start TEXT"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_products ADD COLUMN sale_end TEXT"); } catch(\Throwable) {}

    // ── 301/302 redirects ─────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_redirects (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        from_path   TEXT    NOT NULL UNIQUE,
        to_path     TEXT    NOT NULL,
        status_code INTEGER NOT NULL DEFAULT 301,
        hits        INTEGER NOT NULL DEFAULT 0,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    )");

    // ── Blog ──────────────────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_post_categories (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        name        TEXT    NOT NULL UNIQUE,
        slug        TEXT    NOT NULL UNIQUE,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_posts (
        id               INTEGER PRIMARY KEY AUTOINCREMENT,
        title            TEXT    NOT NULL,
        slug             TEXT    NOT NULL UNIQUE,
        excerpt          TEXT    NOT NULL DEFAULT '',
        content          TEXT    NOT NULL DEFAULT '',
        status           TEXT    NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published')),
        author_id        INTEGER REFERENCES rx_admin_users(id),
        category_id      INTEGER REFERENCES rx_post_categories(id),
        featured_image   TEXT,
        meta_title       TEXT,
        meta_description TEXT,
        focus_keyword    TEXT,
        noindex          INTEGER NOT NULL DEFAULT 0,
        created_at       TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at       TEXT    NOT NULL DEFAULT (datetime('now')),
        published_at     TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_post_tags (
        id   INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        slug TEXT NOT NULL UNIQUE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_post_tag_map (
        post_id INTEGER NOT NULL REFERENCES rx_posts(id) ON DELETE CASCADE,
        tag_id  INTEGER NOT NULL REFERENCES rx_post_tags(id) ON DELETE CASCADE,
        PRIMARY KEY(post_id, tag_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_post_products (
        post_id    INTEGER NOT NULL REFERENCES rx_posts(id) ON DELETE CASCADE,
        product_id INTEGER NOT NULL REFERENCES rx_products(id) ON DELETE CASCADE,
        sort_order INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(post_id, product_id)
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_posts_status ON rx_posts(status)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_posts_slug   ON rx_posts(slug)"); } catch(\Throwable) {}

    // ── Analytics ─────────────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_pageviews (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        path       TEXT    NOT NULL,
        referrer   TEXT,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_searches (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        query        TEXT    NOT NULL,
        results      INTEGER NOT NULL DEFAULT 0,
        created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_pageviews_path ON rx_pageviews(path)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rx_pageviews_date ON rx_pageviews(created_at)"); } catch(\Throwable) {}

    // ── CMS blocks ────────────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_cms_blocks (
        block_key    TEXT PRIMARY KEY,
        content_json TEXT NOT NULL DEFAULT '{}',
        updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
    )");
    // Seed default CMS blocks
    $defaultBlocks = [
        'hero'         => json_encode(['headline'=>'Your health, delivered.','subtext'=>'Trusted medicines, vitamins and prescription treatments — ordered online, dispensed safely, delivered fast.','cta_label'=>'Shop Now','cta_url'=>'/products','image'=>'https://images.unsplash.com/photo-1576602976047-174e57a47881?w=1800&auto=format&fit=crop&q=80']),
        'announcement' => json_encode(['text'=>'Free delivery on orders over £30 · Same-day dispatch before 2pm · Discreet packaging','active'=>true,'bg_color'=>'#3B82F6']),
        'about'        => json_encode(['content'=>'GrandRX is a GPhC-registered online pharmacy. We provide safe, affordable medicines with fast UK delivery.']),
        'faq'          => json_encode(['items'=>[]]),
        'terms'        => json_encode(['content'=>'<h2>Terms &amp; Conditions</h2><p>Please contact us for full terms.</p>']),
        'privacy'      => json_encode(['content'=>'<h2>Privacy Policy</h2><p>We respect your privacy.</p>']),
    ];
    foreach ($defaultBlocks as $key => $json) {
        try { $pdo->prepare("INSERT OR IGNORE INTO rx_cms_blocks (block_key,content_json) VALUES (?,?)")->execute([$key, $json]); } catch(\Throwable) {}
    }

    // Seed default settings if not present
    $s = $pdo->query("SELECT value FROM rx_admin_settings WHERE key='main'")->fetch();
    if (!$s) {
        $defaults = json_encode([
            'platformName'         => 'GrandRX',
            'platformAbbreviation' => 'GRX',
            'cardBrandName'        => 'GrandRX',
            'primaryColor'         => '#2563eb',
            'accentColor'          => '#2563eb',
            'heroTitle'            => 'Your health, delivered.',
            'heroSubtitle'         => 'Trusted medicines, vitamins and prescription treatments — ordered online.',
            'storeName'            => 'GrandRX Pharmacy',
            'storeEmail'           => 'support@grandrx.co.uk',
            'storePhone'           => '+44 20 1234 5678',
        ]);
        $pdo->prepare("INSERT INTO rx_admin_settings (key,value) VALUES ('main',?)")->execute([$defaults]);
    }

    // ── CRM hierarchy tables ──────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_offices (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        name       TEXT    NOT NULL UNIQUE,
        country    TEXT    NOT NULL DEFAULT '',
        manager_id INTEGER REFERENCES rx_admin_users(id) ON DELETE SET NULL,
        active     INTEGER NOT NULL DEFAULT 1,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_teams (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        name       TEXT    NOT NULL,
        office_id  INTEGER NOT NULL REFERENCES crm_offices(id) ON DELETE CASCADE,
        leader_id  INTEGER REFERENCES rx_admin_users(id) ON DELETE SET NULL,
        active     INTEGER NOT NULL DEFAULT 1,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("ALTER TABLE rx_admin_users ADD COLUMN office_id INTEGER"); } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE rx_admin_users ADD COLUMN team_id   INTEGER"); } catch(\Throwable) {}

    // ── CRM leads + pipeline tables ───────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_leads (
        id                INTEGER PRIMARY KEY AUTOINCREMENT,
        first_name        TEXT    NOT NULL DEFAULT '',
        last_name         TEXT    NOT NULL DEFAULT '',
        email             TEXT    NOT NULL UNIQUE COLLATE NOCASE,
        phone             TEXT    NOT NULL DEFAULT '',
        country           TEXT    NOT NULL DEFAULT '',
        language          TEXT    NOT NULL DEFAULT 'en',
        source            TEXT    NOT NULL DEFAULT 'organic',
        affiliate         TEXT    NOT NULL DEFAULT '',
        funnel            TEXT    NOT NULL DEFAULT 'Crypto',
        stage             TEXT    NOT NULL DEFAULT 'New',
        status            TEXT    NOT NULL DEFAULT 'active',
        office_id         INTEGER REFERENCES crm_offices(id) ON DELETE SET NULL,
        team_id           INTEGER REFERENCES crm_teams(id) ON DELETE SET NULL,
        agent_id          INTEGER REFERENCES rx_admin_users(id) ON DELETE SET NULL,
        balance_cents     INTEGER NOT NULL DEFAULT 0,
        ftd_amount_cents  INTEGER NOT NULL DEFAULT 0,
        ftd_date          TEXT,
        ip_address        TEXT    NOT NULL DEFAULT '',
        grandrx_user_id   INTEGER,
        created_at        TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at        TEXT    NOT NULL DEFAULT (datetime('now')),
        last_contacted_at TEXT
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_leads_agent  ON crm_leads(agent_id)");  } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_leads_office ON crm_leads(office_id)"); } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_leads_team   ON crm_leads(team_id)");   } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_leads_stage  ON crm_leads(stage)");     } catch(\Throwable) {}
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_leads_email  ON crm_leads(email)");     } catch(\Throwable) {}
    try { $pdo->exec("ALTER TABLE crm_leads ADD COLUMN last_seen_at TEXT"); } catch(\Throwable) {}

    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_lead_assignments (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id       INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        agent_id      INTEGER NOT NULL REFERENCES rx_admin_users(id) ON DELETE CASCADE,
        assigned_at   TEXT    NOT NULL DEFAULT (datetime('now')),
        assigned_by   INTEGER REFERENCES rx_admin_users(id),
        unassigned_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_lead_notes (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id    INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        admin_id   INTEGER NOT NULL REFERENCES rx_admin_users(id),
        note       TEXT    NOT NULL,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_lead_status_history (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id    INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        old_stage  TEXT,
        new_stage  TEXT,
        changed_by INTEGER REFERENCES rx_admin_users(id),
        note       TEXT    NOT NULL DEFAULT '',
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_transactions (
        id                  INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id             INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        type                TEXT    NOT NULL DEFAULT 'credit',
        amount_cents        INTEGER NOT NULL DEFAULT 0,
        balance_after_cents INTEGER NOT NULL DEFAULT 0,
        description         TEXT    NOT NULL DEFAULT '',
        status              TEXT    NOT NULL DEFAULT 'completed',
        admin_id            INTEGER REFERENCES rx_admin_users(id),
        ref_id              TEXT,
        created_at          TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_tx_lead ON crm_transactions(lead_id)"); } catch(\Throwable) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_deposit_requests (
        id             INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id        INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        amount_cents   INTEGER NOT NULL DEFAULT 0,
        crypto_type    TEXT    NOT NULL DEFAULT 'BTC',
        wallet_address TEXT    NOT NULL DEFAULT '',
        tx_hash        TEXT    NOT NULL DEFAULT '',
        status         TEXT    NOT NULL DEFAULT 'pending',
        admin_id       INTEGER REFERENCES rx_admin_users(id),
        processed_at   TEXT,
        created_at     TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_dep_lead ON crm_deposit_requests(lead_id)"); } catch(\Throwable) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_kyc (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id     INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        doc_type    TEXT    NOT NULL DEFAULT 'passport',
        doc_url     TEXT    NOT NULL DEFAULT '',
        status      TEXT    NOT NULL DEFAULT 'pending',
        reviewer_id INTEGER REFERENCES rx_admin_users(id),
        reviewed_at TEXT,
        notes       TEXT    NOT NULL DEFAULT '',
        created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_kyc_lead ON crm_kyc(lead_id)"); } catch(\Throwable) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_cards (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id            INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        card_type          TEXT    NOT NULL DEFAULT 'virtual',
        last4              TEXT    NOT NULL DEFAULT '0000',
        status             TEXT    NOT NULL DEFAULT 'active',
        credit_limit_cents INTEGER NOT NULL DEFAULT 0,
        balance_cents      INTEGER NOT NULL DEFAULT 0,
        created_at         TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_card_requests (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id    INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        card_type  TEXT    NOT NULL DEFAULT 'virtual',
        status     TEXT    NOT NULL DEFAULT 'pending',
        admin_id   INTEGER REFERENCES rx_admin_users(id),
        notes      TEXT    NOT NULL DEFAULT '',
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_crypto_addresses (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id     INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        crypto_type TEXT    NOT NULL DEFAULT 'BTC',
        address     TEXT    NOT NULL,
        active      INTEGER NOT NULL DEFAULT 1,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_notifications (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id    INTEGER REFERENCES crm_leads(id) ON DELETE SET NULL,
        admin_id   INTEGER REFERENCES rx_admin_users(id),
        type       TEXT    NOT NULL DEFAULT 'info',
        title      TEXT    NOT NULL DEFAULT '',
        message    TEXT    NOT NULL DEFAULT '',
        read_at    TEXT,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_notif_admin ON crm_notifications(admin_id)"); } catch(\Throwable) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_messages (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id    INTEGER NOT NULL REFERENCES crm_leads(id) ON DELETE CASCADE,
        admin_id   INTEGER REFERENCES rx_admin_users(id),
        direction  TEXT    NOT NULL DEFAULT 'outbound',
        message    TEXT    NOT NULL DEFAULT '',
        read_at    TEXT,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    )");
    try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_crm_msg_lead ON crm_messages(lead_id)"); } catch(\Throwable) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS rx_admin_heartbeats (
        admin_id  INTEGER PRIMARY KEY REFERENCES rx_admin_users(id) ON DELETE CASCADE,
        last_seen TEXT    NOT NULL DEFAULT (datetime('now'))
    )");

    // ── Seed demo CRM data (runs once) ────────────────────────────────────────
    if ((int)$pdo->query("SELECT COUNT(*) FROM crm_offices")->fetchColumn() === 0) {
        $staffPw = password_hash('ChainIQ!2026', PASSWORD_BCRYPT);

        // Insert 3 offices
        $pdo->prepare("INSERT INTO crm_offices (name,country) VALUES (?,?)")->execute(['London', 'GB']);
        $londonId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO crm_offices (name,country) VALUES (?,?)")->execute(['New York', 'US']);
        $nyId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO crm_offices (name,country) VALUES (?,?)")->execute(['Singapore', 'SG']);
        $sgId = (int)$pdo->lastInsertId();

        // Insert staff
        $staffRows = [
            ['Alex Morgan',      'alex.morgan@chain-iq.local',      'office_manager', $londonId],
            ['James Wilson',     'james.wilson@chain-iq.local',      'team_leader',    $londonId],
            ['Sophie Turner',    'sophie.turner@chain-iq.local',     'agent',          $londonId],
            ['Liam Davies',      'liam.davies@chain-iq.local',       'agent',          $londonId],
            ['Emma Clarke',      'emma.clarke@chain-iq.local',       'agent',          $londonId],
            ['Maria Santos',     'maria.santos@chain-iq.local',      'office_manager', $nyId],
            ['David Johnson',    'david.johnson@chain-iq.local',     'team_leader',    $nyId],
            ['Tyler Brooks',     'tyler.brooks@chain-iq.local',      'agent',          $nyId],
            ['Aisha Williams',   'aisha.williams@chain-iq.local',    'agent',          $nyId],
            ['Noah Garcia',      'noah.garcia@chain-iq.local',       'agent',          $nyId],
            ['Priya Sharma',     'priya.sharma@chain-iq.local',      'office_manager', $sgId],
            ['Wei Zhang',        'wei.zhang@chain-iq.local',         'team_leader',    $sgId],
            ['Raj Patel',        'raj.patel@chain-iq.local',         'agent',          $sgId],
            ['Yuki Tanaka',      'yuki.tanaka@chain-iq.local',       'agent',          $sgId],
            ['Carlos Mendez',    'carlos.mendez@chain-iq.local',     'agent',          $sgId],
        ];
        $ins = $pdo->prepare("INSERT OR IGNORE INTO rx_admin_users (name,email,role,password_hash,office_id) VALUES (?,?,?,?,?)");
        foreach ($staffRows as $sr) {
            $ins->execute([$sr[0], $sr[1], $sr[2], $staffPw, $sr[3]]);
        }

        // Create teams
        $pdo->prepare("INSERT INTO crm_teams (name,office_id) VALUES (?,?)")->execute(['London Team A', $londonId]);
        $londonTeam = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO crm_teams (name,office_id) VALUES (?,?)")->execute(['New York Team A', $nyId]);
        $nyTeam = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO crm_teams (name,office_id) VALUES (?,?)")->execute(['Singapore Team A', $sgId]);
        $sgTeam = (int)$pdo->lastInsertId();

        // Helper to get staff id by email
        $sid = function(string $email) use ($pdo): int {
            $s = $pdo->prepare("SELECT id FROM rx_admin_users WHERE email=? LIMIT 1");
            $s->execute([$email]); return (int)$s->fetchColumn();
        };

        // Assign leaders/managers and team membership
        $pdo->prepare("UPDATE crm_offices SET manager_id=? WHERE id=?")->execute([$sid('alex.morgan@chain-iq.local'),  $londonId]);
        $pdo->prepare("UPDATE crm_offices SET manager_id=? WHERE id=?")->execute([$sid('maria.santos@chain-iq.local'), $nyId]);
        $pdo->prepare("UPDATE crm_offices SET manager_id=? WHERE id=?")->execute([$sid('priya.sharma@chain-iq.local'), $sgId]);

        $pdo->prepare("UPDATE crm_teams SET leader_id=? WHERE id=?")->execute([$sid('james.wilson@chain-iq.local'),  $londonTeam]);
        $pdo->prepare("UPDATE crm_teams SET leader_id=? WHERE id=?")->execute([$sid('david.johnson@chain-iq.local'), $nyTeam]);
        $pdo->prepare("UPDATE crm_teams SET leader_id=? WHERE id=?")->execute([$sid('wei.zhang@chain-iq.local'),     $sgTeam]);

        $teamMap = [
            'james.wilson@chain-iq.local'   => $londonTeam,
            'sophie.turner@chain-iq.local'  => $londonTeam,
            'liam.davies@chain-iq.local'    => $londonTeam,
            'emma.clarke@chain-iq.local'    => $londonTeam,
            'david.johnson@chain-iq.local'  => $nyTeam,
            'tyler.brooks@chain-iq.local'   => $nyTeam,
            'aisha.williams@chain-iq.local' => $nyTeam,
            'noah.garcia@chain-iq.local'    => $nyTeam,
            'wei.zhang@chain-iq.local'      => $sgTeam,
            'raj.patel@chain-iq.local'      => $sgTeam,
            'yuki.tanaka@chain-iq.local'    => $sgTeam,
            'carlos.mendez@chain-iq.local'  => $sgTeam,
        ];
        foreach ($teamMap as $email => $tid) {
            $pdo->prepare("UPDATE rx_admin_users SET team_id=? WHERE email=?")->execute([$tid, $email]);
        }

        // Build agent list: [id => [office_id, team_id]]
        $agentEmails = [
            'sophie.turner@chain-iq.local'  => [$londonId, $londonTeam],
            'liam.davies@chain-iq.local'    => [$londonId, $londonTeam],
            'emma.clarke@chain-iq.local'    => [$londonId, $londonTeam],
            'tyler.brooks@chain-iq.local'   => [$nyId, $nyTeam],
            'aisha.williams@chain-iq.local' => [$nyId, $nyTeam],
            'noah.garcia@chain-iq.local'    => [$nyId, $nyTeam],
            'raj.patel@chain-iq.local'      => [$sgId, $sgTeam],
            'yuki.tanaka@chain-iq.local'    => [$sgId, $sgTeam],
            'carlos.mendez@chain-iq.local'  => [$sgId, $sgTeam],
        ];
        $agents = [];
        foreach ($agentEmails as $email => $ids) {
            $agents[$sid($email)] = $ids;
        }
        $agentIds   = array_keys($agents);
        $agentCount = count($agentIds);

        $firstNames = ['James','Emma','Oliver','Sophia','William','Isabella','Henry','Charlotte','George','Amelia','Jack','Mia','Harry','Luna','Noah','Emily','Ethan','Aria','Lucas','Grace','Mason','Ella','Logan','Scarlett','Alexander','Victoria','Sebastian','Chloe','Theodore','Riley','Liam','Zoey','Aiden','Nora','Jackson','Lily','Benjamin','Hannah','Elijah','Layla','Carter','Avery','Michael','Stella','Daniel','Hazel','Matthew','Violet','Owen','Aurora','Ryan','Savannah','Nathan','Brooklyn','Isaiah','Bella','Joshua','Claire','Andrew','Skylar','Marcus','Elena'];
        $lastNames  = ['Smith','Johnson','Williams','Brown','Jones','Garcia','Miller','Davis','Martinez','Anderson','Taylor','Thomas','Hernandez','Moore','Martin','Jackson','Thompson','White','Lopez','Lee','Gonzalez','Harris','Clark','Lewis','Robinson','Walker','Perez','Hall','Young','Allen','Sanchez','Wright','King','Scott','Green','Baker','Adams','Nelson','Hill','Ramirez','Campbell','Mitchell','Roberts','Carter','Phillips','Evans','Turner','Torres','Parker','Collins','Edwards','Stewart','Flores','Morris','Nguyen','Murphy','Rivera','Cook','Rogers','Morgan','Cooper','Reed'];
        $countries  = ['GB','GB','GB','US','US','US','DE','FR','CA','AU','SG','AE','CH','NL','IT','ES','SE','NO','DK','NZ'];
        $funnels    = ['Crypto','Crypto','Crypto','Forex','Forex','Stocks','Options'];
        $sources    = ['organic','organic','affiliate','paid','referral'];
        // Distribute 60 leads across stages in a realistic ratio
        $stagePool  = array_merge(
            array_fill(0, 12, 'New'),
            array_fill(0, 9,  'Contacted'),
            array_fill(0, 6,  'No Answer'),
            array_fill(0, 3,  'Busy'),
            array_fill(0, 8,  'Qualified'),
            array_fill(0, 3,  'Not Interested'),
            array_fill(0, 2,  'Wrong Number'),
            array_fill(0, 4,  'Call Back'),
            array_fill(0, 3,  'In Progress'),
            array_fill(0, 6,  'Deposit'),
            array_fill(0, 2,  'Failed Deposit'),
            array_fill(0, 2,  'Churned')
        );

        $insLead = $pdo->prepare(
            "INSERT INTO crm_leads (first_name,last_name,email,phone,country,source,funnel,stage,office_id,team_id,agent_id,balance_cents,ftd_amount_cents,ftd_date,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,datetime('now',?),datetime('now',?))"
        );
        $insNote   = $pdo->prepare("INSERT INTO crm_lead_notes (lead_id,admin_id,note) VALUES (?,?,?)");
        $insKyc    = $pdo->prepare("INSERT INTO crm_kyc (lead_id,doc_type,status) VALUES (?,?,?)");
        $insTx     = $pdo->prepare("INSERT INTO crm_transactions (lead_id,type,amount_cents,balance_after_cents,description,status) VALUES (?,?,?,?,?,?)");
        $insAddr   = $pdo->prepare("INSERT INTO crm_crypto_addresses (lead_id,crypto_type,address) VALUES (?,?,?)");

        $noteTexts = ['Initial contact — interested in trading.','Requested a callback for Thursday.','Very enthusiastic — ready to start.','Sent account opening docs.','Follow up next week.','Discussed crypto portfolio options.','Demo completed successfully.','Awaiting identity documents.','Declined for now — try again in 30 days.','Confirmed deposit, onboarding in progress.'];
        $cryptoTypes = ['BTC','ETH','USDT'];

        foreach ($stagePool as $i => $stage) {
            $fn      = $firstNames[$i % count($firstNames)];
            $ln      = $lastNames[($i * 3) % count($lastNames)];
            $email   = strtolower($fn) . '.' . strtolower($ln) . $i . '@example.com';
            $phone   = '+1' . str_pad((string)(2000000000 + $i * 7919), 10, '0', STR_PAD_LEFT);
            $country = $countries[$i % count($countries)];
            $funnel  = $funnels[$i % count($funnels)];
            $source  = $sources[$i % count($sources)];
            $agId    = $agentIds[$i % $agentCount];
            $offId   = $agents[$agId][0];
            $tmId    = $agents[$agId][1];
            $daysAgo = '-' . ($i * 2 + 1) . ' days';

            $balance = 0; $ftdAmt = 0; $ftdDate = null;
            if ($stage === 'Deposit') {
                $ftdAmt  = (5000 + ($i * 1234) % 45000) * 100;
                $balance = (int)($ftdAmt * (0.4 + ($i % 5) * 0.12));
                $ftdDate = date('Y-m-d', strtotime('-' . ($i * 3 + 5) . ' days'));
            } elseif (in_array($stage, ['In Progress', 'Qualified'])) {
                $balance = (1000 + ($i * 567) % 4000) * 100;
            }

            $insLead->execute([$fn, $ln, $email, $phone, $country, $source, $funnel, $stage, $offId, $tmId, $agId, $balance, $ftdAmt, $ftdDate, $daysAgo, $daysAgo]);
            $lid = (int)$pdo->lastInsertId();

            if ($i % 3 === 0) {
                $insNote->execute([$lid, $agId, $noteTexts[$i % count($noteTexts)]]);
            }
            if ($stage === 'Deposit') {
                $insKyc->execute([$lid, 'passport', 'approved']);
                $insTx->execute([$lid, 'deposit', $ftdAmt, $balance, 'Initial deposit', 'completed']);
                $insAddr->execute([$lid, $cryptoTypes[$i % 3], '0x' . substr(hash('sha256', "addr_{$lid}_{$i}"), 0, 40)]);
            }
        }
        // Pending KYC for Qualified/Call Back leads
        $kycLeads = $pdo->query("SELECT id FROM crm_leads WHERE stage IN ('Qualified','Call Back') LIMIT 6")->fetchAll();
        foreach ($kycLeads as $kl) {
            try { $insKyc->execute([$kl['id'], 'national_id', 'pending']); } catch(\Throwable) {}
        }
        // Some pending deposit requests
        $depLeads = $pdo->query("SELECT id FROM crm_leads WHERE stage IN ('In Progress','Qualified') LIMIT 4")->fetchAll();
        $insDep = $pdo->prepare("INSERT INTO crm_deposit_requests (lead_id,amount_cents,crypto_type,wallet_address,status) VALUES (?,?,?,?,?)");
        foreach ($depLeads as $dl) {
            try { $insDep->execute([$dl['id'], 500000, 'BTC', '1A1z' . substr(hash('sha256', "dep_{$dl['id']}"), 0, 30), 'pending']); } catch(\Throwable) {}
        }
    }
}

// ── Helpers ──────────────────────────────────────────────────────────────────
function json_out(mixed $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $code = 400, string $err_code = 'error'): never {
    json_out(['ok' => false, 'error' => $message, 'code' => $err_code], $code);
}

function bearer_token(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (str_starts_with($h, 'Bearer ')) return substr($h, 7);
    return null;
}

function auth_admin(): array {
    $token = bearer_token();
    if (!$token) json_error('Not signed in.', 401, 'unauthorized');
    $row = db()->prepare(
        "SELECT u.* FROM rx_admin_users u
         JOIN rx_admin_sessions s ON s.admin_id = u.id
         WHERE s.token = ? AND s.expires_at > datetime('now') AND u.active = 1"
    );
    $row->execute([$token]);
    $admin = $row->fetch();
    if (!$admin) json_error('Session expired. Please sign in again.', 401, 'unauthorized');
    return $admin;
}

function body(): array {
    $raw = file_get_contents('php://input');
    return $raw ? (json_decode($raw, true) ?? []) : [];
}

function role_display(string $role): string {
    return match($role) {
        'super_admin', 'admin' => 'Super Admin',
        'office_manager'       => 'Office Manager',
        'team_leader'          => 'Team Leader',
        default                => 'Agent',
    };
}

function admin_out(array $admin): array {
    unset($admin['password_hash']);
    $admin['id']        = (string)$admin['id'];
    $admin['office_id'] = $admin['office_id'] ? (int)$admin['office_id'] : null;
    $admin['team_id']   = $admin['team_id']   ? (int)$admin['team_id']   : null;
    $admin['role']      = role_display($admin['role']);
    return $admin;
}

/** Returns a normalised role-scope object for the given admin row. */
function rs(array $admin): array {
    return [
        'id'        => (int)$admin['id'],
        'role'      => $admin['role'],
        'office_id' => $admin['office_id'] ? (int)$admin['office_id'] : null,
        'team_id'   => $admin['team_id']   ? (int)$admin['team_id']   : null,
        'is_super'  => in_array($admin['role'], ['super_admin', 'admin']),
        'is_om'     => $admin['role'] === 'office_manager',
        'is_tl'     => $admin['role'] === 'team_leader',
        'is_agent'  => $admin['role'] === 'agent',
    ];
}

/** Builds " AND <alias>.xxx = ?" clauses to scope leads to the caller's role. Returns [sql, params]. */
function leads_scope(array $r, string $alias = 'l'): array {
    if ($r['is_super'])                          return ['', []];
    if ($r['is_om']    && $r['office_id'])       return [" AND $alias.office_id = ?", [$r['office_id']]];
    if ($r['is_tl']    && $r['team_id'])         return [" AND $alias.team_id = ?",   [$r['team_id']]];
    if ($r['is_agent'])                          return [" AND $alias.agent_id = ?",   [$r['id']]];
    return [' AND 1=0', []];
}

function settings_get(): array {
    $row = db()->query("SELECT value FROM rx_admin_settings WHERE key='main'")->fetch();
    return $row ? (json_decode($row['value'], true) ?? []) : [];
}

/** Format a lead row for API output. */
function lead_out(array $l): array {
    $l['id']              = (string)$l['id'];
    $l['name']            = trim(($l['first_name'] ?? '') . ' ' . ($l['last_name'] ?? ''));
    $l['office_id']       = $l['office_id']  ? (int)$l['office_id']  : null;
    $l['team_id']         = $l['team_id']    ? (int)$l['team_id']    : null;
    $l['agent_id']        = $l['agent_id']   ? (int)$l['agent_id']   : null;
    $l['grandrx_user_id'] = $l['grandrx_user_id'] ? (int)$l['grandrx_user_id'] : null;
    unset($l['balance_cents'], $l['ftd_amount_cents'], $l['ftd_date'], $l['trades_enabled'], $l['cards_enabled']);
    return $l;
}

// ── Router ───────────────────────────────────────────────────────────────────
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri    = preg_replace('#^/api#', '', $uri);
$method = $_SERVER['REQUEST_METHOD'];

// Strip trailing slash for matching (keep root as-is)
$path = rtrim($uri ?: '/', '/') ?: '/';

// ── Public endpoints ─────────────────────────────────────────────────────────

// Health / heartbeat
if ($path === '/health' || $path === '/heartbeat' || $path === '/public/heartbeat') {
    json_out(['ok' => true, 'status' => 'healthy']);
}

// Visitor tracking (fire-and-forget stub)
if ($path === '/visitor' || $path === '/public/visitor_track') {
    json_out(['ok' => true]);
}

// Platform settings (public — used for branding before login)
if ($path === '/platform/settings' && $method === 'GET') {
    json_out(['ok' => true, 'settings' => settings_get()]);
}

// ── Admin auth ───────────────────────────────────────────────────────────────

if ($path === '/admin/login' && $method === 'POST') {
    $b = body();
    $email    = trim((string)($b['email'] ?? ''));
    $password = (string)($b['password'] ?? '');
    if (!$email || !$password) json_error('Email and password are required.');

    $stmt = db()->prepare("SELECT * FROM rx_admin_users WHERE email = ? AND active = 1");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();
    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        json_error('Invalid email or password.', 401, 'invalid_credentials');
    }

    $token = bin2hex(random_bytes(32));
    $exp   = date('Y-m-d H:i:s', strtotime('+24 hours'));
    db()->prepare("INSERT INTO rx_admin_sessions (token,admin_id,expires_at) VALUES (?,?,?)")
       ->execute([$token, $admin['id'], $exp]);

    json_out(['ok' => true, 'token' => $token, 'admin' => admin_out($admin)]);
}

if ($path === '/admin/logout' && $method === 'POST') {
    $token = bearer_token();
    if ($token) db()->prepare("DELETE FROM rx_admin_sessions WHERE token=?")->execute([$token]);
    json_out(['ok' => true]);
}

if ($path === '/admin/me') {
    json_out(['ok' => true, 'admin' => admin_out(auth_admin())]);
}

// ── Admin settings ───────────────────────────────────────────────────────────

if ($path === '/admin/settings') {
    auth_admin();
    if ($method === 'GET') {
        json_out(['ok' => true, 'settings' => settings_get()]);
    }
    if ($method === 'PUT') {
        $new = array_merge(settings_get(), body());
        db()->prepare("UPDATE rx_admin_settings SET value=?, updated_at=datetime('now') WHERE key='main'")
           ->execute([json_encode($new)]);
        json_out(['ok' => true, 'settings' => $new]);
    }
}

if ($path === '/admin/settings/history') {
    auth_admin();
    json_out(['ok' => true, 'history' => [], 'total' => 0]);
}

// ── Heartbeat (keeps admin "online") ─────────────────────────────────────────

if (($path === '/admin/heartbeat' || $path === '/admin/sessions/track') && $method === 'POST') {
    $admin = auth_admin();
    db()->prepare(
        "INSERT INTO rx_admin_heartbeats (admin_id,last_seen) VALUES (?,datetime('now'))
         ON CONFLICT(admin_id) DO UPDATE SET last_seen=datetime('now')"
    )->execute([(int)$admin['id']]);
    json_out(['ok' => true]);
}

// ── Admin status ─────────────────────────────────────────────────────────────

if ($path === '/admin/status') {
    auth_admin();
    $online = db()->query(
        "SELECT u.id, u.name, u.role FROM rx_admin_heartbeats h
         JOIN rx_admin_users u ON u.id = h.admin_id
         WHERE h.last_seen >= datetime('now','-5 minutes') AND u.active = 1"
    )->fetchAll();
    json_out(['ok' => true, 'online_count' => count($online), 'admins_online' => $online, 'clients_online' => []]);
}

// ── Admin live visitors ───────────────────────────────────────────────────────

if ($path === '/admin/live-visitors') {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);
    $sql = "SELECT l.id, l.first_name, l.last_name, l.email, l.country,
                   l.stage, l.last_seen_at, l.agent_id,
                   u.name AS agent_name
            FROM crm_leads l
            LEFT JOIN rx_admin_users u ON u.id = l.agent_id
            WHERE l.last_seen_at IS NOT NULL
              AND l.last_seen_at >= datetime('now','-5 minutes')" . $scope . "
            ORDER BY l.last_seen_at DESC LIMIT 100";
    $stmt = db()->prepare($sql); $stmt->execute($sparams);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) { $row['id'] = (string)$row['id']; }
    unset($row);
    json_out(['ok' => true, 'visitors' => $rows]);
}

// ── Admin pending-counts ──────────────────────────────────────────────────────

if ($path === '/admin/pending-counts') {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    $kycQ = "SELECT COUNT(*) FROM crm_kyc k
             JOIN crm_leads l ON l.id = k.lead_id WHERE k.status='pending'" . $scope;
    $stmt = db()->prepare($kycQ); $stmt->execute($sparams); $kyc = (int)$stmt->fetchColumn();

    $uvQ = "SELECT COUNT(*) FROM crm_leads l
            WHERE l.last_seen_at IS NOT NULL
              AND l.last_seen_at >= datetime('now','-5 minutes')
              AND l.stage NOT IN ('In Call','In Chat')" . $scope;
    $stmt = db()->prepare($uvQ); $stmt->execute($sparams); $uv = (int)$stmt->fetchColumn();

    json_out(['ok' => true,
        'withdrawals'         => 0,
        'deposits'            => 0,
        'kyc'                 => $kyc,
        'card_requests'       => 0,
        'signups'             => 0,
        'password_resets'     => 0,
        'unattended_visitors' => $uv,
    ]);
}

// ── Admin staff ──────────────────────────────────────────────────────────────

if ($path === '/admin/staff' || str_starts_with($path, '/admin/staff/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if ($method === 'GET' && $path === '/admin/staff') {
        // Role-scoped: agents see only themselves; TL sees their team; OM sees their office; SA sees all
        $sql    = "SELECT u.id,u.name,u.email,u.role,u.active,u.office_id,u.team_id,u.created_at,
                          o.name AS office_name, t.name AS team_name
                   FROM rx_admin_users u
                   LEFT JOIN crm_offices o ON o.id = u.office_id
                   LEFT JOIN crm_teams   t ON t.id = u.team_id";
        $params = [];
        if ($r['is_agent']) {
            $sql .= " WHERE u.id = ?"; $params[] = $r['id'];
        } elseif ($r['is_tl'] && $r['team_id']) {
            $sql .= " WHERE u.team_id = ?"; $params[] = $r['team_id'];
        } elseif ($r['is_om'] && $r['office_id']) {
            $sql .= " WHERE u.office_id = ?"; $params[] = $r['office_id'];
        }
        $sql .= " ORDER BY u.created_at ASC";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id']   = (string)$row['id'];
            $row['role'] = role_display($row['role']);
        }
        unset($row);
        json_out(['ok' => true, 'staff' => $rows, 'total' => count($rows)]);
    }

    if ($method === 'POST' && $path === '/admin/staff') {
        // Only super_admin or office_manager can create staff
        if ($r['is_agent'] || $r['is_tl']) json_error('Insufficient permissions.', 403, 'forbidden');
        $b = body();
        $email    = trim((string)($b['email']     ?? ''));
        $name     = trim((string)($b['name']      ?? ''));
        $role     = $b['role']     ?? 'agent';
        $pass     = $b['password'] ?? 'ChainIQ!2026';
        $officeId = $b['office_id'] ? (int)$b['office_id'] : null;
        $teamId   = $b['team_id']   ? (int)$b['team_id']   : null;
        if (!$email || !$name) json_error('Name and email are required.');
        // Office managers can only create roles within their office
        if ($r['is_om']) { $officeId = $r['office_id']; }
        $hash = password_hash($pass, PASSWORD_BCRYPT);
        try {
            db()->prepare("INSERT INTO rx_admin_users (name,email,role,password_hash,office_id,team_id) VALUES (?,?,?,?,?,?)")
               ->execute([$name, $email, $role, $hash, $officeId, $teamId]);
            $id = (int)db()->lastInsertId();
            json_out(['ok' => true, 'id' => $id], 201);
        } catch (\Exception) {
            json_error('Email already in use.', 409, 'duplicate');
        }
    }

    if (preg_match('#^/admin/staff/(\d+)$#', $path, $sm)) {
        $sid = (int)$sm[1];
        // Role-scoped access: super_admin can edit anyone; OM only within their office; others only themselves
        if (!$r['is_super']) {
            if ($r['is_om'] && $r['office_id'] && $r['id'] !== $sid) {
                $tgt = db()->prepare("SELECT office_id FROM rx_admin_users WHERE id=?");
                $tgt->execute([$sid]); $tgtRow = $tgt->fetch();
                if (!$tgtRow || (int)$tgtRow['office_id'] !== $r['office_id']) {
                    json_error('Insufficient permissions.', 403, 'forbidden');
                }
            } elseif (!$r['is_om'] && $r['id'] !== $sid) {
                json_error('Insufficient permissions.', 403, 'forbidden');
            }
        }
        if ($method === 'PATCH') {
            $b = body();
            $sets = []; $vals = [];
            foreach (['name' => 'TEXT', 'email' => 'TEXT', 'role' => 'TEXT', 'active' => 'BOOL',
                      'office_id' => 'INTNULL', 'team_id' => 'INTNULL'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                if ($type === 'BOOL')    $vals[] = (int)(bool)$b[$col];
                elseif ($type === 'INTNULL') $vals[] = ($b[$col] !== null && $b[$col] !== '') ? (int)$b[$col] : null;
                else $vals[] = (string)$b[$col];
            }
            if (!empty($b['password']) && strlen((string)$b['password']) >= 6) {
                $sets[] = "password_hash = ?";
                $vals[] = password_hash((string)$b['password'], PASSWORD_BCRYPT);
            }
            if ($sets) { $vals[] = $sid; db()->prepare("UPDATE rx_admin_users SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            if (!$r['is_super']) json_error('Insufficient permissions.', 403, 'forbidden');
            if ($r['id'] === $sid) json_error('Cannot delete your own account.', 400);
            db()->prepare("DELETE FROM rx_admin_users WHERE id=?")->execute([$sid]);
            json_out(['ok' => true]);
        }
    }

    json_out(['ok' => false, 'error' => 'Not found.'], 404);
}

// ── Admin offices ─────────────────────────────────────────────────────────────

if ($path === '/admin/offices' || str_starts_with($path, '/admin/offices/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if ($method === 'GET' && $path === '/admin/offices') {
        $sql = "SELECT o.*, u.name AS manager_name,
                (SELECT COUNT(*) FROM crm_teams  t WHERE t.office_id=o.id) AS team_count,
                (SELECT COUNT(*) FROM rx_admin_users u2 WHERE u2.office_id=o.id) AS staff_count,
                (SELECT COUNT(*) FROM crm_leads  l WHERE l.office_id=o.id) AS lead_count
                FROM crm_offices o LEFT JOIN rx_admin_users u ON u.id=o.manager_id";
        $params = [];
        if (!$r['is_super'] && $r['office_id']) {
            $sql .= " WHERE o.id = ?"; $params[] = $r['office_id'];
        }
        $sql .= " ORDER BY o.name ASC";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id']          = (string)$row['id'];
            $row['team_count']  = (int)$row['team_count'];
            $row['staff_count'] = (int)$row['staff_count'];
            $row['lead_count']  = (int)$row['lead_count'];
            $row['active']      = (bool)$row['active'];
        }
        unset($row);
        json_out(['ok' => true, 'offices' => $rows, 'total' => count($rows)]);
    }

    if ($method === 'POST' && $path === '/admin/offices') {
        if (!$r['is_super']) json_error('Insufficient permissions.', 403, 'forbidden');
        $b = body();
        $name = trim((string)($b['name'] ?? ''));
        if (!$name) json_error('Office name is required.');
        $country   = (string)($b['country']    ?? '');
        $managerId = $b['manager_id'] ? (int)$b['manager_id'] : null;
        try {
            db()->prepare("INSERT INTO crm_offices (name,country,manager_id) VALUES (?,?,?)")->execute([$name, $country, $managerId]);
            $id = (int)db()->lastInsertId();
            if ($managerId) {
                db()->prepare("UPDATE rx_admin_users SET office_id=? WHERE id=?")->execute([$id, $managerId]);
            }
            json_out(['ok' => true, 'id' => $id], 201);
        } catch (\Exception) { json_error('Office name already exists.', 409, 'duplicate'); }
    }

    if (preg_match('#^/admin/offices/(\d+)$#', $path, $m)) {
        $oid = (int)$m[1];
        if (!$r['is_super'] && $r['office_id'] !== $oid) json_error('Insufficient permissions.', 403, 'forbidden');

        if ($method === 'GET') {
            $stmt = db()->prepare("SELECT o.*, u.name AS manager_name FROM crm_offices o LEFT JOIN rx_admin_users u ON u.id=o.manager_id WHERE o.id=?");
            $stmt->execute([$oid]);
            $office = $stmt->fetch();
            if (!$office) json_error('Office not found.', 404, 'not_found');
            json_out(['ok' => true, 'office' => $office]);
        }
        if ($method === 'PATCH') {
            if (!$r['is_super']) json_error('Insufficient permissions.', 403, 'forbidden');
            $b = body();
            $sets = []; $vals = [];
            foreach (['name' => 'TEXT', 'country' => 'TEXT', 'active' => 'BOOL', 'manager_id' => 'INTNULL'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                if ($type === 'BOOL')    $vals[] = (int)(bool)$b[$col];
                elseif ($type === 'INTNULL') $vals[] = $b[$col] ? (int)$b[$col] : null;
                else $vals[] = (string)$b[$col];
            }
            if ($sets) { $vals[] = $oid; db()->prepare("UPDATE crm_offices SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            // If manager changed, update their office_id
            if (isset($b['manager_id']) && $b['manager_id']) {
                db()->prepare("UPDATE rx_admin_users SET office_id=? WHERE id=?")->execute([$oid, (int)$b['manager_id']]);
            }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            if (!$r['is_super']) json_error('Insufficient permissions.', 403, 'forbidden');
            db()->prepare("DELETE FROM crm_offices WHERE id=?")->execute([$oid]);
            json_out(['ok' => true]);
        }
    }

    json_error('Not found.', 404, 'not_found');
}

// ── Admin teams ───────────────────────────────────────────────────────────────

if ($path === '/admin/teams' || str_starts_with($path, '/admin/teams/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if ($method === 'GET' && $path === '/admin/teams') {
        $sql = "SELECT t.*, o.name AS office_name, u.name AS leader_name,
                (SELECT COUNT(*) FROM rx_admin_users u2 WHERE u2.team_id=t.id) AS agent_count,
                (SELECT COUNT(*) FROM crm_leads l WHERE l.team_id=t.id) AS lead_count
                FROM crm_teams t
                LEFT JOIN crm_offices o ON o.id=t.office_id
                LEFT JOIN rx_admin_users u ON u.id=t.leader_id";
        $params = [];
        if ($r['is_agent'] && $r['team_id']) {
            $sql .= " WHERE t.id = ?"; $params[] = $r['team_id'];
        } elseif ($r['is_tl'] && $r['team_id']) {
            $sql .= " WHERE t.id = ?"; $params[] = $r['team_id'];
        } elseif ($r['is_om'] && $r['office_id']) {
            $sql .= " WHERE t.office_id = ?"; $params[] = $r['office_id'];
        }
        $sql .= " ORDER BY t.name ASC";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id']          = (string)$row['id'];
            $row['agent_count'] = (int)$row['agent_count'];
            $row['lead_count']  = (int)$row['lead_count'];
            $row['active']      = (bool)$row['active'];
        }
        unset($row);
        json_out(['ok' => true, 'teams' => $rows, 'total' => count($rows)]);
    }

    if ($method === 'POST' && $path === '/admin/teams') {
        if ($r['is_agent'] || $r['is_tl']) json_error('Insufficient permissions.', 403, 'forbidden');
        $b = body();
        $name     = trim((string)($b['name'] ?? ''));
        $officeId = (int)($b['office_id'] ?? 0);
        if (!$name)     json_error('Team name is required.');
        if (!$officeId) json_error('office_id is required.');
        if ($r['is_om'] && $officeId !== $r['office_id']) json_error('Cannot create team in another office.', 403, 'forbidden');
        $leaderId = $b['leader_id'] ? (int)$b['leader_id'] : null;
        db()->prepare("INSERT INTO crm_teams (name,office_id,leader_id) VALUES (?,?,?)")->execute([$name, $officeId, $leaderId]);
        $tid = (int)db()->lastInsertId();
        if ($leaderId) db()->prepare("UPDATE rx_admin_users SET team_id=? WHERE id=?")->execute([$tid, $leaderId]);
        json_out(['ok' => true, 'id' => $tid], 201);
    }

    if (preg_match('#^/admin/teams/(\d+)$#', $path, $m)) {
        $tid = (int)$m[1];
        if ($method === 'GET') {
            $stmt = db()->prepare("SELECT t.*, o.name AS office_name, u.name AS leader_name FROM crm_teams t LEFT JOIN crm_offices o ON o.id=t.office_id LEFT JOIN rx_admin_users u ON u.id=t.leader_id WHERE t.id=?");
            $stmt->execute([$tid]);
            $team = $stmt->fetch();
            if (!$team) json_error('Team not found.', 404, 'not_found');
            json_out(['ok' => true, 'team' => $team]);
        }
        if ($method === 'PATCH') {
            if ($r['is_agent']) json_error('Insufficient permissions.', 403, 'forbidden');
            $b = body();
            $sets = []; $vals = [];
            foreach (['name' => 'TEXT', 'office_id' => 'INT', 'leader_id' => 'INTNULL', 'active' => 'BOOL'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                if ($type === 'INT')     $vals[] = (int)$b[$col];
                elseif ($type === 'BOOL')    $vals[] = (int)(bool)$b[$col];
                elseif ($type === 'INTNULL') $vals[] = $b[$col] ? (int)$b[$col] : null;
                else $vals[] = (string)$b[$col];
            }
            if ($sets) { $vals[] = $tid; db()->prepare("UPDATE crm_teams SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            if (isset($b['leader_id']) && $b['leader_id']) {
                db()->prepare("UPDATE rx_admin_users SET team_id=? WHERE id=?")->execute([$tid, (int)$b['leader_id']]);
            }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            if (!$r['is_super'] && !$r['is_om']) json_error('Insufficient permissions.', 403, 'forbidden');
            db()->prepare("DELETE FROM crm_teams WHERE id=?")->execute([$tid]);
            json_out(['ok' => true]);
        }
    }

    json_error('Not found.', 404, 'not_found');
}

// ── Admin leads ───────────────────────────────────────────────────────────────

if ($path === '/admin/leads' || str_starts_with($path, '/admin/leads/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    // ── Bulk assign ──────────────────────────────────────────────────────────
    if ($path === '/admin/leads/assign-bulk' && $method === 'POST') {
        if ($r['is_agent']) json_error('Insufficient permissions.', 403, 'forbidden');
        $b        = body();
        $leadIds  = array_map('intval', (array)($b['lead_ids'] ?? []));
        $agentId  = !empty($b['assigned_agent_id'])  ? (int)$b['assigned_agent_id']  : null;
        $officeId = !empty($b['assigned_office_id']) ? (int)$b['assigned_office_id'] : null;
        $teamId   = !empty($b['assigned_team_id'])   ? (int)$b['assigned_team_id']   : null;

        if (empty($leadIds)) json_error('lead_ids is required.');

        // Scope: TL can only distribute within their own team; OM within their own office
        if ($r['is_tl'] && $r['team_id']) {
            if ($agentId) {
                $chk = db()->prepare("SELECT COUNT(*) FROM rx_admin_users WHERE id=? AND team_id=?");
                $chk->execute([$agentId, $r['team_id']]);
                if (!(int)$chk->fetchColumn()) json_error('Agent is not in your team.', 403, 'forbidden');
            } else {
                $teamId = $r['team_id'];
            }
        } elseif ($r['is_om'] && $r['office_id']) {
            if ($agentId) {
                $chk = db()->prepare("SELECT COUNT(*) FROM rx_admin_users WHERE id=? AND office_id=?");
                $chk->execute([$agentId, $r['office_id']]);
                if (!(int)$chk->fetchColumn()) json_error('Agent is not in your office.', 403, 'forbidden');
            }
            if ($officeId && $officeId !== $r['office_id']) {
                json_error('Cannot assign leads to a different office.', 403, 'forbidden');
            }
            $officeId = $officeId ?? $r['office_id'];
        }

        // If agent given, assign all to that agent
        if ($agentId) {
            $agRow = db()->prepare("SELECT office_id,team_id FROM rx_admin_users WHERE id=? LIMIT 1");
            $agRow->execute([$agentId]); $ag = $agRow->fetch();
            $upd = db()->prepare("UPDATE crm_leads SET agent_id=?,office_id=COALESCE(?,office_id),team_id=COALESCE(?,team_id),updated_at=datetime('now') WHERE id=?");
            foreach ($leadIds as $lid) {
                $upd->execute([$agentId, $ag['office_id'] ?? $officeId, $ag['team_id'] ?? $teamId, $lid]);
                // Log assignment
                db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")
                    ->execute([$lid, $agentId, $r['id']]);
            }
        } elseif ($teamId) {
            // Round-robin across team's agents
            $agRows = db()->prepare("SELECT id FROM rx_admin_users WHERE team_id=? AND role='agent' AND active=1");
            $agRows->execute([$teamId]); $teamAgents = array_column($agRows->fetchAll(), 'id');
            if (empty($teamAgents)) json_error('No active agents in that team.');
            $upd = db()->prepare("UPDATE crm_leads SET agent_id=?,team_id=?,office_id=COALESCE(?,office_id),updated_at=datetime('now') WHERE id=?");
            foreach ($leadIds as $i => $lid) {
                $ag = $teamAgents[$i % count($teamAgents)];
                $upd->execute([$ag, $teamId, $officeId, $lid]);
                db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")->execute([$lid, $ag, $r['id']]);
            }
        } elseif ($officeId) {
            // Distribute across office's agents (round-robin)
            $agRows = db()->prepare("SELECT id FROM rx_admin_users WHERE office_id=? AND role='agent' AND active=1");
            $agRows->execute([$officeId]); $offAgents = array_column($agRows->fetchAll(), 'id');
            if (empty($offAgents)) json_error('No active agents in that office.');
            $upd = db()->prepare("UPDATE crm_leads SET agent_id=?,office_id=?,updated_at=datetime('now') WHERE id=?");
            foreach ($leadIds as $i => $lid) {
                $ag = $offAgents[$i % count($offAgents)];
                $upd->execute([$ag, $officeId, $lid]);
                db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")->execute([$lid, $ag, $r['id']]);
            }
        } else {
            json_error('Provide assigned_agent_id, assigned_team_id or assigned_office_id.');
        }
        json_out(['ok' => true, 'assigned' => count($leadIds)]);
    }

    // ── Search ───────────────────────────────────────────────────────────────
    if ($path === '/admin/leads/search') {
        $q      = trim((string)($_GET['q'] ?? ''));
        $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
        $offset = (int)($_GET['offset'] ?? 0);
        [$scope, $sparams] = leads_scope($r);
        $params = [];
        $sql = "SELECT l.*,
                       a.name AS agent_name, o.name AS office_name, t.name AS team_name
                FROM crm_leads l
                LEFT JOIN rx_admin_users a ON a.id = l.agent_id
                LEFT JOIN crm_offices o ON o.id = l.office_id
                LEFT JOIN crm_teams   t ON t.id = l.team_id
                WHERE 1=1" . $scope;
        $params = $sparams;
        if ($q) {
            $sql .= " AND (l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.phone LIKE ?)";
            $like = "%$q%"; $params = array_merge($params, [$like, $like, $like, $like]);
        }
        $sql .= " ORDER BY l.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset;
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $leads = array_map('lead_out', $stmt->fetchAll());
        json_out(['ok' => true, 'leads' => $leads, 'total' => count($leads), 'has_more' => count($leads) === $limit]);
    }

    // ── List / create ────────────────────────────────────────────────────────
    if ($path === '/admin/leads') {
        if ($method === 'GET') {
            $limit  = min(500, max(1, (int)($_GET['limit'] ?? 200)));
            $page   = max(1, (int)($_GET['page']  ?? 1));
            $offset = ($page - 1) * $limit;

            [$scope, $sparams] = leads_scope($r);
            $params = $sparams;
            $where  = "WHERE 1=1" . $scope;

            foreach (['stage','status','funnel','country','source'] as $f) {
                if (!empty($_GET[$f])) { $where .= " AND l.$f = ?"; $params[] = $_GET[$f]; }
            }
            if (!$r['is_super'] && !$r['is_om'] && !empty($_GET['office_id'])) {
                // non-privileged users can't override scope
            } elseif (!empty($_GET['office_id'])) {
                $where .= " AND l.office_id = ?"; $params[] = (int)$_GET['office_id'];
            }
            if (!empty($_GET['team_id']))  { $where .= " AND l.team_id = ?";  $params[] = (int)$_GET['team_id']; }
            if (!empty($_GET['agent_id'])) { $where .= " AND l.agent_id = ?"; $params[] = (int)$_GET['agent_id']; }
            if (!empty($_GET['q'])) {
                $q = "%{$_GET['q']}%";
                $where .= " AND (l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.phone LIKE ?)";
                array_push($params, $q, $q, $q, $q);
            }

            $countStmt = db()->prepare("SELECT COUNT(*) FROM crm_leads l $where");
            $countStmt->execute($params); $total = (int)$countStmt->fetchColumn();

            $sql = "SELECT l.*, a.name AS agent_name, o.name AS office_name, t.name AS team_name
                    FROM crm_leads l
                    LEFT JOIN rx_admin_users a ON a.id = l.agent_id
                    LEFT JOIN crm_offices o ON o.id = l.office_id
                    LEFT JOIN crm_teams   t ON t.id = l.team_id
                    $where ORDER BY l.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit; $params[] = $offset;
            $stmt = db()->prepare($sql); $stmt->execute($params);
            $leads = array_map('lead_out', $stmt->fetchAll());
            json_out(['ok' => true, 'leads' => $leads, 'total' => $total, 'has_more' => ($offset + count($leads)) < $total]);
        }

        if ($method === 'POST') {
            $b  = body();
            $fn = trim((string)($b['first_name'] ?? $b['name'] ?? ''));
            $ln = trim((string)($b['last_name']  ?? ''));
            // Support "name" field split
            if ($fn && !$ln && str_contains($fn, ' ')) {
                $parts = explode(' ', $fn, 2); $fn = $parts[0]; $ln = $parts[1];
            }
            $email = trim(strtolower((string)($b['email'] ?? '')));
            if (!$email) json_error('Email is required.');

            $agentId  = $b['agent_id']  ? (int)$b['agent_id']  : ($r['is_agent'] ? $r['id'] : null);
            $officeId = $b['office_id'] ? (int)$b['office_id'] : $r['office_id'];
            $teamId   = $b['team_id']   ? (int)$b['team_id']   : $r['team_id'];

            try {
                db()->prepare(
                    "INSERT INTO crm_leads (first_name,last_name,email,phone,country,language,source,affiliate,funnel,stage,status,office_id,team_id,agent_id,ip_address)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                )->execute([
                    $fn, $ln, $email,
                    (string)($b['phone']     ?? ''),
                    (string)($b['country']   ?? ''),
                    (string)($b['language']  ?? 'en'),
                    (string)($b['source']    ?? 'organic'),
                    (string)($b['affiliate'] ?? ''),
                    (string)($b['funnel']    ?? 'Crypto'),
                    (string)($b['stage']     ?? 'New'),
                    (string)($b['status']    ?? 'active'),
                    $officeId, $teamId, $agentId,
                    $_SERVER['REMOTE_ADDR'] ?? '',
                ]);
                $lid = (int)db()->lastInsertId();
                if ($agentId) {
                    db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")->execute([$lid, $agentId, $r['id']]);
                }
                json_out(['ok' => true, 'id' => $lid], 201);
            } catch (\Exception) {
                json_error('A lead with that email already exists.', 409, 'duplicate');
            }
        }
    }

    // ── Single lead ──────────────────────────────────────────────────────────
    if (preg_match('#^/admin/leads/(\d+)$#', $path, $m)) {
        $lid = (int)$m[1];
        [$scope, $sparams] = leads_scope($r);
        $chk = db()->prepare("SELECT COUNT(*) FROM crm_leads l WHERE l.id=?" . $scope);
        $chk->execute(array_merge([$lid], $sparams));
        if (!(int)$chk->fetchColumn()) json_error('Lead not found.', 404, 'not_found');

        if ($method === 'GET') {
            $stmt = db()->prepare(
                "SELECT l.*, a.name AS agent_name, o.name AS office_name, t.name AS team_name
                 FROM crm_leads l
                 LEFT JOIN rx_admin_users a ON a.id = l.agent_id
                 LEFT JOIN crm_offices o ON o.id = l.office_id
                 LEFT JOIN crm_teams   t ON t.id = l.team_id
                 WHERE l.id=?"
            );
            $stmt->execute([$lid]); $lead = $stmt->fetch();
            json_out(['ok' => true, 'lead' => lead_out($lead)]);
        }
        if ($method === 'PATCH') {
            $b = body();
            $sets = []; $vals = [];
            $trackStage = null;
            $cols = ['first_name'=>'TEXT','last_name'=>'TEXT','email'=>'TEXT','phone'=>'TEXT',
                     'country'=>'TEXT','language'=>'TEXT','source'=>'TEXT','affiliate'=>'TEXT',
                     'funnel'=>'TEXT','stage'=>'TEXT','status'=>'TEXT',
                     'office_id'=>'INTNULL','team_id'=>'INTNULL','agent_id'=>'INTNULL',
                     'last_contacted_at'=>'TEXTNULL'];
            foreach ($cols as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                if ($col === 'stage') {
                    $curRow = db()->prepare("SELECT stage FROM crm_leads WHERE id=?"); $curRow->execute([$lid]);
                    $cur = $curRow->fetchColumn();
                    if ($cur !== $b['stage']) $trackStage = ['old' => $cur, 'new' => $b['stage']];
                }
                $sets[] = "$col = ?";
                if ($type === 'INT')      $vals[] = (int)$b[$col];
                elseif ($type === 'BOOL')     $vals[] = (int)(bool)$b[$col];
                elseif ($type === 'INTNULL')  $vals[] = $b[$col] ? (int)$b[$col] : null;
                elseif ($type === 'TEXTNULL') $vals[] = ($b[$col] !== '' && $b[$col] !== null) ? (string)$b[$col] : null;
                else $vals[] = (string)$b[$col];
            }
            if ($sets) {
                $sets[] = "updated_at = datetime('now')";
                $vals[] = $lid;
                db()->prepare("UPDATE crm_leads SET ".implode(',', $sets)." WHERE id=?")->execute($vals);
            }
            if ($trackStage) {
                db()->prepare("INSERT INTO crm_lead_status_history (lead_id,old_stage,new_stage,changed_by,note) VALUES (?,?,?,?,?)")
                    ->execute([$lid, $trackStage['old'], $trackStage['new'], $r['id'], $b['note'] ?? '']);
            }
            // Re-assign if agent changed
            if (isset($b['agent_id']) && $b['agent_id']) {
                db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")
                    ->execute([$lid, (int)$b['agent_id'], $r['id']]);
            }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            if (!$r['is_super']) json_error('Insufficient permissions.', 403, 'forbidden');
            db()->prepare("DELETE FROM crm_leads WHERE id=?")->execute([$lid]);
            json_out(['ok' => true]);
        }
    }

    // ── Assign a single lead ──────────────────────────────────────────────────
    if (preg_match('#^/admin/leads/(\d+)/assign$#', $path, $m) && $method === 'POST') {
        if ($r['is_agent']) json_error('Insufficient permissions.', 403, 'forbidden');
        $lid = (int)$m[1];
        $b   = body();
        $agentId  = !empty($b['agent_id'])  ? (int)$b['agent_id']  : null;
        $officeId = !empty($b['office_id']) ? (int)$b['office_id'] : null;
        $teamId   = !empty($b['team_id'])   ? (int)$b['team_id']   : null;
        if (!$agentId) json_error('agent_id is required.');
        // Scope: TL/OM can only assign to agents within their scope
        if ($r['is_tl'] && $r['team_id']) {
            $chk = db()->prepare("SELECT COUNT(*) FROM rx_admin_users WHERE id=? AND team_id=?");
            $chk->execute([$agentId, $r['team_id']]);
            if (!(int)$chk->fetchColumn()) json_error('Agent is not in your team.', 403, 'forbidden');
        } elseif ($r['is_om'] && $r['office_id']) {
            $chk = db()->prepare("SELECT COUNT(*) FROM rx_admin_users WHERE id=? AND office_id=?");
            $chk->execute([$agentId, $r['office_id']]);
            if (!(int)$chk->fetchColumn()) json_error('Agent is not in your office.', 403, 'forbidden');
        }
        db()->prepare("UPDATE crm_leads SET agent_id=?,office_id=COALESCE(?,office_id),team_id=COALESCE(?,team_id),updated_at=datetime('now') WHERE id=?")
            ->execute([$agentId, $officeId, $teamId, $lid]);
        db()->prepare("INSERT INTO crm_lead_assignments (lead_id,agent_id,assigned_by) VALUES (?,?,?)")->execute([$lid, $agentId, $r['id']]);
        json_out(['ok' => true]);
    }

    // ── Lead notes ────────────────────────────────────────────────────────────
    if (preg_match('#^/admin/leads/(\d+)/notes$#', $path, $m)) {
        $lid = (int)$m[1];
        if ($method === 'GET') {
            $stmt = db()->prepare(
                "SELECT n.*, u.name AS author_name FROM crm_lead_notes n
                 JOIN rx_admin_users u ON u.id=n.admin_id WHERE n.lead_id=? ORDER BY n.created_at DESC"
            ); $stmt->execute([$lid]);
            json_out(['ok' => true, 'notes' => $stmt->fetchAll()]);
        }
        if ($method === 'POST') {
            $b = body();
            $note = trim((string)($b['note'] ?? ''));
            if (!$note) json_error('Note text is required.');
            db()->prepare("INSERT INTO crm_lead_notes (lead_id,admin_id,note) VALUES (?,?,?)")->execute([$lid, $r['id'], $note]);
            db()->prepare("UPDATE crm_leads SET updated_at=datetime('now'),last_contacted_at=datetime('now') WHERE id=?")->execute([$lid]);
            json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
        }
    }

    // ── Lead history ──────────────────────────────────────────────────────────
    if (preg_match('#^/admin/leads/(\d+)/history$#', $path, $m) && $method === 'GET') {
        $lid = (int)$m[1];
        $stmt = db()->prepare(
            "SELECT h.*, u.name AS changed_by_name FROM crm_lead_status_history h
             LEFT JOIN rx_admin_users u ON u.id=h.changed_by WHERE h.lead_id=? ORDER BY h.created_at DESC"
        ); $stmt->execute([$lid]);
        json_out(['ok' => true, 'history' => $stmt->fetchAll()]);
    }

    // ── Impersonate (grandrx_impersonate_lead) ────────────────────────────────
    if (preg_match('#^/admin/leads/(\d+)/impersonate$#', $path, $m) && $method === 'POST') {
        if (!$r['is_super'] && !$r['is_om']) json_error('Insufficient permissions.', 403, 'forbidden');
        $lid  = (int)$m[1];
        $stmt = db()->prepare("SELECT * FROM crm_leads WHERE id=?"); $stmt->execute([$lid]);
        $lead = $stmt->fetch();
        if (!$lead) json_error('Lead not found.', 404, 'not_found');
        json_out(['ok' => true, 'lead_id' => $lid, 'lead' => lead_out($lead)]);
    }

    json_error('Not found.', 404, 'not_found');
}

// ── Admin users (CRM clients — same pool as leads) ────────────────────────────

if ($path === '/admin/users' || str_starts_with($path, '/admin/users/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if (preg_match('#^/admin/users/(\d+)$#', $path, $m)) {
        $uid = (int)$m[1];
        if ($method === 'GET') {
            $stmt = db()->prepare("SELECT l.*, a.name AS agent_name, o.name AS office_name FROM crm_leads l LEFT JOIN rx_admin_users a ON a.id=l.agent_id LEFT JOIN crm_offices o ON o.id=l.office_id WHERE l.id=?");
            $stmt->execute([$uid]);
            $lead = $stmt->fetch();
            if (!$lead) json_error('User not found.', 404, 'not_found');
            json_out(['ok' => true, 'user' => lead_out($lead)]);
        }
        if ($method === 'PATCH') {
            $b = body(); $sets = []; $vals = [];
            foreach (['first_name'=>'TEXT','last_name'=>'TEXT','email'=>'TEXT','phone'=>'TEXT','country'=>'TEXT','status'=>'TEXT'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?"; $vals[] = $type === 'INT' ? (int)$b[$col] : (string)$b[$col];
            }
            if ($sets) { $sets[] = "updated_at=datetime('now')"; $vals[] = $uid; db()->prepare("UPDATE crm_leads SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
    }

    if ($method === 'GET') {
        $q      = trim((string)($_GET['q']      ?? $_GET['search'] ?? ''));
        $limit  = min(500, max(1, (int)($_GET['limit'] ?? 100)));
        $offset = (int)($_GET['offset'] ?? 0);
        [$scope, $sparams] = leads_scope($r);
        $params = $sparams;
        $where  = "WHERE 1=1" . $scope;
        if ($q) {
            $like = "%$q%";
            $where .= " AND (l.first_name LIKE ? OR l.last_name LIKE ? OR l.email LIKE ? OR l.phone LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }
        $sql = "SELECT l.*, a.name AS agent_name, o.name AS office_name
                FROM crm_leads l
                LEFT JOIN rx_admin_users a ON a.id=l.agent_id
                LEFT JOIN crm_offices o ON o.id=l.office_id
                $where ORDER BY l.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset;
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $users = array_map('lead_out', $stmt->fetchAll());
        json_out(['ok' => true, 'users' => $users, 'total' => count($users)]);
    }
    json_out(['ok' => true, 'users' => [], 'total' => 0]);
}

// ── Admin transactions ─────────────────────────────────────────────────────────

if ($path === '/admin/transactions' || str_starts_with($path, '/admin/transactions/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/transactions') {
        $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
        $offset = (int)($_GET['offset'] ?? 0);
        $params = $sparams;
        $where  = "WHERE 1=1" . str_replace('l.', 'l.', $scope);
        if (!empty($_GET['lead_id'])) { $where .= " AND tx.lead_id=?"; $params[] = (int)$_GET['lead_id']; }
        if (!empty($_GET['type']))    { $where .= " AND tx.type=?";    $params[] = $_GET['type']; }
        $sql = "SELECT tx.*, l.email AS lead_email, (l.first_name||' '||l.last_name) AS lead_name,
                       a.name AS admin_name
                FROM crm_transactions tx
                JOIN crm_leads l ON l.id = tx.lead_id
                LEFT JOIN rx_admin_users a ON a.id = tx.admin_id
                $where ORDER BY tx.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset;
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $txs = $stmt->fetchAll();
        foreach ($txs as &$tx) { $tx['amount'] = round($tx['amount_cents']/100, 2); $tx['balance_after'] = round($tx['balance_after_cents']/100, 2); }
        unset($tx);
        json_out(['ok' => true, 'transactions' => $txs, 'total' => count($txs)]);
    }

    if ($method === 'POST' && $path === '/admin/transactions') {
        $b = body();
        $lid    = (int)($b['lead_id'] ?? 0);
        $amt    = (int)($b['amount_cents'] ?? (int)(floatval($b['amount'] ?? 0) * 100));
        $type   = (string)($b['type'] ?? 'credit');
        $desc   = (string)($b['description'] ?? '');
        if (!$lid) json_error('lead_id is required.');
        // Get current balance
        $bal = (int)db()->prepare("SELECT balance_cents FROM crm_leads WHERE id=?")->execute([$lid]) ? 0 : 0;
        $bStmt = db()->prepare("SELECT balance_cents FROM crm_leads WHERE id=?"); $bStmt->execute([$lid]); $bal = (int)$bStmt->fetchColumn();
        $newBal = in_array($type, ['debit','withdrawal','fee']) ? $bal - $amt : $bal + $amt;
        db()->prepare("UPDATE crm_leads SET balance_cents=?,updated_at=datetime('now') WHERE id=?")->execute([$newBal, $lid]);
        db()->prepare("INSERT INTO crm_transactions (lead_id,type,amount_cents,balance_after_cents,description,admin_id) VALUES (?,?,?,?,?,?)")
            ->execute([$lid, $type, $amt, $newBal, $desc, $r['id']]);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/transactions/(\d+)$#', $path, $m)) {
        $txid = (int)$m[1];
        if ($method === 'GET') {
            $stmt = db()->prepare("SELECT tx.*, l.email AS lead_email FROM crm_transactions tx JOIN crm_leads l ON l.id=tx.lead_id WHERE tx.id=?");
            $stmt->execute([$txid]);
            $tx = $stmt->fetch();
            if (!$tx) json_error('Transaction not found.', 404, 'not_found');
            $tx['amount'] = round($tx['amount_cents']/100, 2);
            json_out(['ok' => true, 'transaction' => $tx]);
        }
    }

    json_out(['ok' => true, 'transactions' => [], 'total' => 0]);
}

// ── Admin deposit requests ─────────────────────────────────────────────────────

if ($path === '/admin/deposit-requests' || str_starts_with($path, '/admin/deposit-requests/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/deposit-requests') {
        $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
        $offset = (int)($_GET['offset'] ?? 0);
        $params = $sparams;
        $where  = "WHERE 1=1" . $scope;
        if (!empty($_GET['status'])) { $where .= " AND d.status=?"; $params[] = $_GET['status']; }
        $sql = "SELECT d.*, (l.first_name||' '||l.last_name) AS lead_name, l.email AS lead_email
                FROM crm_deposit_requests d JOIN crm_leads l ON l.id = d.lead_id
                $where ORDER BY d.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset;
        $stmt = db()->prepare($sql); $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) { $row['amount'] = round($row['amount_cents']/100, 2); }
        unset($row);
        json_out(['ok' => true, 'requests' => $rows, 'total' => count($rows)]);
    }

    if ($method === 'POST' && $path === '/admin/deposit-requests') {
        $b = body();
        $lid = (int)($b['lead_id'] ?? 0);
        $amt = (int)($b['amount_cents'] ?? (int)(floatval($b['amount'] ?? 0) * 100));
        if (!$lid) json_error('lead_id is required.');
        db()->prepare("INSERT INTO crm_deposit_requests (lead_id,amount_cents,crypto_type,wallet_address,tx_hash,status,admin_id) VALUES (?,?,?,?,?,?,?)")
            ->execute([$lid, $amt, $b['crypto_type'] ?? 'BTC', $b['wallet_address'] ?? '', $b['tx_hash'] ?? '', 'pending', $r['id']]);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/deposit-requests/(\d+)$#', $path, $m)) {
        $did = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $status = $b['status'] ?? 'completed';
            db()->prepare("UPDATE crm_deposit_requests SET status=?,admin_id=?,processed_at=datetime('now') WHERE id=?")->execute([$status, $r['id'], $did]);
            if ($status === 'completed') {
                $dRow = db()->prepare("SELECT lead_id,amount_cents FROM crm_deposit_requests WHERE id=?"); $dRow->execute([$did]);
                $dep = $dRow->fetch();
                if ($dep) {
                    db()->prepare("UPDATE crm_leads SET balance_cents=balance_cents+?,ftd_amount_cents=CASE WHEN ftd_amount_cents=0 THEN ? ELSE ftd_amount_cents END,ftd_date=CASE WHEN ftd_date IS NULL THEN date('now') ELSE ftd_date END,updated_at=datetime('now') WHERE id=?")
                        ->execute([$dep['amount_cents'], $dep['amount_cents'], $dep['lead_id']]);
                    db()->prepare("INSERT INTO crm_transactions (lead_id,type,amount_cents,balance_after_cents,description,status,admin_id) SELECT lead_id,amount_cents,amount_cents+COALESCE((SELECT balance_cents FROM crm_leads WHERE id=d.lead_id),0),amount_cents,'Deposit confirmed','completed',? FROM crm_deposit_requests d WHERE d.id=?")
                        ->execute([$r['id'], $did]);
                }
            }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            db()->prepare("DELETE FROM crm_deposit_requests WHERE id=?")->execute([$did]);
            json_out(['ok' => true]);
        }
    }

    json_out(['ok' => true, 'requests' => [], 'total' => 0]);
}

// ── Admin KYC ─────────────────────────────────────────────────────────────────

if ($path === '/admin/kyc' || str_starts_with($path, '/admin/kyc/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/kyc') {
        $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
        $offset = (int)($_GET['offset'] ?? 0);
        $params = $sparams;
        $where  = "WHERE 1=1" . $scope;
        if (!empty($_GET['status'])) { $where .= " AND k.status=?"; $params[] = $_GET['status']; }
        $sql = "SELECT k.*, (l.first_name||' '||l.last_name) AS lead_name, l.email AS lead_email,
                       rv.name AS reviewer_name
                FROM crm_kyc k JOIN crm_leads l ON l.id=k.lead_id
                LEFT JOIN rx_admin_users rv ON rv.id=k.reviewer_id
                $where ORDER BY k.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit; $params[] = $offset;
        $stmt = db()->prepare($sql); $stmt->execute($params);
        json_out(['ok' => true, 'submissions' => $stmt->fetchAll(), 'total' => 0]);
    }

    if ($method === 'POST' && $path === '/admin/kyc') {
        $b = body();
        $lid = (int)($b['lead_id'] ?? 0);
        if (!$lid) json_error('lead_id is required.');
        db()->prepare("INSERT INTO crm_kyc (lead_id,doc_type,doc_url,status) VALUES (?,?,?,?)")
            ->execute([$lid, $b['doc_type'] ?? 'passport', $b['doc_url'] ?? '', 'pending']);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/kyc/(\d+)$#', $path, $m)) {
        $kid = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $status = $b['status'] ?? 'approved';
            if (!in_array($status, ['approved','rejected','pending'])) json_error('Invalid status.');
            db()->prepare("UPDATE crm_kyc SET status=?,reviewer_id=?,reviewed_at=datetime('now'),notes=? WHERE id=?")
                ->execute([$status, $r['id'], $b['notes'] ?? '', $kid]);
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            db()->prepare("DELETE FROM crm_kyc WHERE id=?")->execute([$kid]);
            json_out(['ok' => true]);
        }
    }

    json_out(['ok' => true, 'submissions' => [], 'total' => 0]);
}

// ── Admin notifications ────────────────────────────────────────────────────────

if ($path === '/admin/notifications' || str_starts_with($path, '/admin/notifications/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if ($method === 'GET' && $path === '/admin/notifications') {
        $limit  = min(100, max(1, (int)($_GET['limit'] ?? 30)));
        $stmt   = db()->prepare(
            "SELECT n.*, (l.first_name||' '||l.last_name) AS lead_name
             FROM crm_notifications n LEFT JOIN crm_leads l ON l.id=n.lead_id
             WHERE n.admin_id=? OR n.admin_id IS NULL ORDER BY n.created_at DESC LIMIT ?"
        );
        $stmt->execute([$r['id'], $limit]);
        $notifs = $stmt->fetchAll();
        $unread = count(array_filter($notifs, fn($n) => !$n['read_at']));
        json_out(['ok' => true, 'notifications' => $notifs, 'total' => count($notifs), 'unread' => $unread]);
    }

    if ($method === 'POST' && $path === '/admin/notifications') {
        $b = body();
        db()->prepare("INSERT INTO crm_notifications (lead_id,admin_id,type,title,message) VALUES (?,?,?,?,?)")
            ->execute([$b['lead_id'] ?? null, $b['admin_id'] ?? $r['id'], $b['type'] ?? 'info', $b['title'] ?? '', $b['message'] ?? '']);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/notifications/(\d+)/read$#', $path, $m) && $method === 'PATCH') {
        db()->prepare("UPDATE crm_notifications SET read_at=datetime('now') WHERE id=?")->execute([(int)$m[1]]);
        json_out(['ok' => true]);
    }

    if (preg_match('#^/admin/notifications/(\d+)$#', $path, $m) && $method === 'DELETE') {
        db()->prepare("DELETE FROM crm_notifications WHERE id=?")->execute([(int)$m[1]]);
        json_out(['ok' => true]);
    }

    json_out(['ok' => true, 'notifications' => [], 'total' => 0, 'unread' => 0]);
}

if ($path === '/admin/notifications/sent-log') {
    auth_admin();
    $stmt = db()->query("SELECT n.*, (l.first_name||' '||l.last_name) AS lead_name FROM crm_notifications n LEFT JOIN crm_leads l ON l.id=n.lead_id ORDER BY n.created_at DESC LIMIT 100");
    json_out(['ok' => true, 'log' => $stmt->fetchAll(), 'total' => 0]);
}

// ── Admin cards ────────────────────────────────────────────────────────────────

if ($path === '/admin/cards' || str_starts_with($path, '/admin/cards/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/cards') {
        $params = $sparams;
        $sql    = "SELECT c.*, (l.first_name||' '||l.last_name) AS lead_name, l.email AS lead_email
                   FROM crm_cards c JOIN crm_leads l ON l.id=c.lead_id WHERE 1=1" . $scope . " ORDER BY c.created_at DESC LIMIT 200";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        json_out(['ok' => true, 'cards' => $stmt->fetchAll(), 'total' => 0]);
    }

    if ($method === 'POST' && $path === '/admin/cards') {
        $b = body();
        $lid = (int)($b['lead_id'] ?? 0);
        if (!$lid) json_error('lead_id is required.');
        $last4 = str_pad((string)rand(1000,9999), 4, '0', STR_PAD_LEFT);
        db()->prepare("INSERT INTO crm_cards (lead_id,card_type,last4,status,credit_limit_cents,balance_cents) VALUES (?,?,?,?,?,?)")
            ->execute([$lid, $b['card_type'] ?? 'virtual', $last4, 'active', (int)($b['credit_limit_cents'] ?? 0), 0]);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/cards/(\d+)$#', $path, $m)) {
        $cid = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body(); $sets = []; $vals = [];
            foreach (['status' => 'TEXT', 'credit_limit_cents' => 'INT', 'balance_cents' => 'INT'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col=?"; $vals[] = $type === 'INT' ? (int)$b[$col] : (string)$b[$col];
            }
            if ($sets) { $vals[] = $cid; db()->prepare("UPDATE crm_cards SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            db()->prepare("UPDATE crm_cards SET status='cancelled' WHERE id=?")->execute([$cid]);
            json_out(['ok' => true]);
        }
    }

    json_out(['ok' => true, 'cards' => [], 'total' => 0]);
}

// ── Admin card requests ────────────────────────────────────────────────────────

if ($path === '/admin/card-requests' || str_starts_with($path, '/admin/card-requests/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/card-requests') {
        $params = $sparams;
        $sql    = "SELECT cr.*, (l.first_name||' '||l.last_name) AS lead_name, l.email AS lead_email
                   FROM crm_card_requests cr JOIN crm_leads l ON l.id=cr.lead_id WHERE 1=1" . $scope . " ORDER BY cr.created_at DESC LIMIT 100";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        json_out(['ok' => true, 'requests' => $stmt->fetchAll(), 'total' => 0]);
    }

    if (preg_match('#^/admin/card-requests/(\d+)$#', $path, $m)) {
        $crid = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body(); $status = $b['status'] ?? 'approved';
            db()->prepare("UPDATE crm_card_requests SET status=?,admin_id=?,notes=? WHERE id=?")->execute([$status, $r['id'], $b['notes'] ?? '', $crid]);
            if ($status === 'approved') {
                $crRow = db()->prepare("SELECT lead_id,card_type FROM crm_card_requests WHERE id=?"); $crRow->execute([$crid]);
                $cr = $crRow->fetch();
                if ($cr) {
                    $last4 = str_pad((string)rand(1000,9999), 4, '0', STR_PAD_LEFT);
                    db()->prepare("INSERT INTO crm_cards (lead_id,card_type,last4,status) VALUES (?,?,?,?)")->execute([$cr['lead_id'], $cr['card_type'], $last4, 'active']);
                }
            }
            json_out(['ok' => true]);
        }
    }
    json_out(['ok' => true, 'requests' => [], 'total' => 0]);
}

// ── Admin crypto addresses ─────────────────────────────────────────────────────

if ($path === '/admin/crypto/addresses' || str_starts_with($path, '/admin/crypto/addresses/')) {
    $admin = auth_admin();
    $r     = rs($admin);
    [$scope, $sparams] = leads_scope($r);

    if ($method === 'GET' && $path === '/admin/crypto/addresses') {
        $params = $sparams;
        $sql    = "SELECT ca.*, (l.first_name||' '||l.last_name) AS lead_name, l.email AS lead_email
                   FROM crm_crypto_addresses ca JOIN crm_leads l ON l.id=ca.lead_id WHERE 1=1" . $scope . " ORDER BY ca.created_at DESC LIMIT 200";
        $stmt = db()->prepare($sql); $stmt->execute($params);
        json_out(['ok' => true, 'addresses' => $stmt->fetchAll(), 'total' => 0]);
    }

    if ($method === 'POST' && $path === '/admin/crypto/addresses') {
        $b   = body();
        $lid = (int)($b['lead_id'] ?? 0);
        if (!$lid) json_error('lead_id is required.');
        $addr = $b['address'] ?? ('0x' . bin2hex(random_bytes(20)));
        db()->prepare("INSERT INTO crm_crypto_addresses (lead_id,crypto_type,address,active) VALUES (?,?,?,1)")
            ->execute([$lid, $b['crypto_type'] ?? 'BTC', $addr]);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/crypto/addresses/(\d+)$#', $path, $m)) {
        $aid = (int)$m[1];
        if ($method === 'DELETE') {
            db()->prepare("UPDATE crm_crypto_addresses SET active=0 WHERE id=?")->execute([$aid]);
            json_out(['ok' => true]);
        }
    }

    json_out(['ok' => true, 'addresses' => [], 'total' => 0]);
}

// ── Admin messages ─────────────────────────────────────────────────────────────

if ($path === '/admin/messages' || str_starts_with($path, '/admin/messages/')) {
    $admin = auth_admin();
    $r     = rs($admin);

    if ($method === 'GET' && $path === '/admin/messages') {
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 30)));
        $stmt  = db()->prepare(
            "SELECT m.*, (l.first_name||' '||l.last_name) AS lead_name
             FROM crm_messages m JOIN crm_leads l ON l.id=m.lead_id
             WHERE m.admin_id=? ORDER BY m.created_at DESC LIMIT ?"
        ); $stmt->execute([$r['id'], $limit]);
        $msgs = $stmt->fetchAll();
        $unread = count(array_filter($msgs, fn($msg) => !$msg['read_at'] && $msg['direction'] === 'inbound'));
        json_out(['ok' => true, 'messages' => $msgs, 'unread_count' => $unread]);
    }

    if ($method === 'POST' && $path === '/admin/messages') {
        $b = body();
        $lid = (int)($b['lead_id'] ?? 0);
        if (!$lid) json_error('lead_id is required.');
        db()->prepare("INSERT INTO crm_messages (lead_id,admin_id,direction,message) VALUES (?,?,?,?)")
            ->execute([$lid, $r['id'], $b['direction'] ?? 'outbound', $b['message'] ?? '']);
        json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
    }

    if (preg_match('#^/admin/messages/(\d+)$#', $path, $m) && is_numeric($m[1])) {
        $lid = (int)$m[1];
        $stmt = db()->prepare("SELECT m.*, u.name AS admin_name FROM crm_messages m LEFT JOIN rx_admin_users u ON u.id=m.admin_id WHERE m.lead_id=? ORDER BY m.created_at ASC");
        $stmt->execute([$lid]);
        json_out(['ok' => true, 'messages' => $stmt->fetchAll()]);
    }

    json_out(['ok' => true, 'messages' => [], 'unread_count' => 0]);
}

if ($path === '/admin/messages/unread_counts') {
    auth_admin();
    json_out(['ok' => true, 'counts' => []]);
}

if ($path === '/admin/messages/presence') {
    auth_admin();
    json_out(['ok' => true, 'online' => []]);
}

// ── Admin signup / password reset requests ─────────────────────────────────────

if ($path === '/admin/signup-requests') {
    auth_admin();
    json_out(['ok' => true, 'requests' => [], 'total' => 0]);
}

if ($path === '/admin/password-reset-requests') {
    auth_admin();
    json_out(['ok' => true, 'requests' => [], 'total' => 0]);
}

// ── Client APIs (admin acting as a CRM lead) ───────────────────────────────────

if (str_starts_with($path, '/client/')) {
    $admin  = auth_admin();
    $leadId = (int)($_GET['lead_id'] ?? $_SERVER['HTTP_X_LEAD_ID'] ?? 0);

    // Track last-seen timestamp on every authenticated client API call
    if ($leadId) {
        try { db()->prepare("UPDATE crm_leads SET last_seen_at=datetime('now') WHERE id=?")->execute([$leadId]); } catch(\Throwable) {}
    }

    if ($path === '/client/presence' && $method === 'POST') {
        json_out(['ok' => true]);
    }

    if (!$leadId) {
        // Return empty client data when no lead_id provided
        $empty = match(true) {
            $path === '/client/me'                => ['ok' => true, 'user' => null],
            $path === '/client/transactions'      => ['ok' => true, 'transactions' => [], 'total' => 0],
            $path === '/client/kyc'               => ['ok' => true, 'kyc' => null],
            $path === '/client/cards'             => ['ok' => true, 'cards' => []],
            $path === '/client/crypto/addresses'  => ['ok' => true, 'addresses' => []],
            $path === '/client/notifications'     => ['ok' => true, 'notifications' => [], 'total' => 0, 'unread' => 0],
            $path === '/client/messages'          => ['ok' => true, 'messages' => [], 'unread_count' => 0],
            default                               => ['ok' => true],
        };
        json_out($empty);
    }

    if ($path === '/client/me') {
        $stmt = db()->prepare("SELECT * FROM crm_leads WHERE id=?"); $stmt->execute([$leadId]);
        $lead = $stmt->fetch();
        json_out(['ok' => true, 'user' => $lead ? lead_out($lead) : null]);
    }

    if ($path === '/client/transactions') {
        $limit  = min(100, max(1, (int)($_GET['limit'] ?? 30)));
        $offset = (int)($_GET['offset'] ?? 0);
        $stmt   = db()->prepare("SELECT * FROM crm_transactions WHERE lead_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $stmt->execute([$leadId, $limit, $offset]);
        $txs = $stmt->fetchAll();
        foreach ($txs as &$tx) { $tx['amount'] = round($tx['amount_cents']/100, 2); }
        json_out(['ok' => true, 'transactions' => $txs, 'total' => count($txs)]);
    }

    if ($path === '/client/kyc') {
        $stmt = db()->prepare("SELECT * FROM crm_kyc WHERE lead_id=? ORDER BY created_at DESC LIMIT 1"); $stmt->execute([$leadId]);
        json_out(['ok' => true, 'kyc' => $stmt->fetch() ?: null]);
    }

    if ($path === '/client/cards') {
        $stmt = db()->prepare("SELECT * FROM crm_cards WHERE lead_id=? AND status != 'cancelled' ORDER BY created_at DESC"); $stmt->execute([$leadId]);
        json_out(['ok' => true, 'cards' => $stmt->fetchAll()]);
    }

    if ($path === '/client/crypto/addresses') {
        $stmt = db()->prepare("SELECT * FROM crm_crypto_addresses WHERE lead_id=? AND active=1 ORDER BY created_at DESC"); $stmt->execute([$leadId]);
        json_out(['ok' => true, 'addresses' => $stmt->fetchAll()]);
    }

    if ($path === '/client/notifications') {
        $stmt = db()->prepare("SELECT * FROM crm_notifications WHERE lead_id=? ORDER BY created_at DESC LIMIT 30"); $stmt->execute([$leadId]);
        $notifs = $stmt->fetchAll();
        $unread = count(array_filter($notifs, fn($n) => !$n['read_at']));
        json_out(['ok' => true, 'notifications' => $notifs, 'total' => count($notifs), 'unread' => $unread]);
    }

    if ($path === '/client/messages') {
        $stmt = db()->prepare("SELECT m.*, u.name AS admin_name FROM crm_messages m LEFT JOIN rx_admin_users u ON u.id=m.admin_id WHERE m.lead_id=? ORDER BY m.created_at ASC"); $stmt->execute([$leadId]);
        $msgs = $stmt->fetchAll();
        json_out(['ok' => true, 'messages' => $msgs, 'unread_count' => 0]);
    }

    json_out(['ok' => true]);
}

// ── Admin pharmacy: Products, Categories, Discounts, Settings ────────────────

if (str_starts_with($path, '/admin/pharmacy')) {
    auth_admin();

    /* ── Products list / create ── */
    if ($path === '/admin/pharmacy/products') {
        if ($method === 'GET') {
            $rows = db()->query(
                "SELECT p.*, c.name AS category_name
                 FROM rx_products p
                 JOIN rx_categories c ON c.id = p.category_id
                 ORDER BY p.name ASC"
            )->fetchAll();
            // Bulk-load all product images in one query
            $imgMap = [];
            foreach (db()->query("SELECT id,product_id,url,sort_order FROM rx_product_images ORDER BY product_id,sort_order ASC")->fetchAll() as $img) {
                $imgMap[$img['product_id']][] = ['id' => (int)$img['id'], 'url' => $img['url'], 'sort_order' => (int)$img['sort_order']];
            }
            foreach ($rows as &$r) {
                $r['active']           = (bool)$r['active'];
                $r['requires_rx']      = (bool)$r['requires_rx'];
                $r['price_pence']      = (int)$r['price_pence'];
                $r['stock']            = (int)$r['stock'];
                $r['discount_pence']   = (int)($r['discount_pence'] ?? 0);
                $r['shipping_pence']   = (int)($r['shipping_pence'] ?? 0);
                $r['shipping_time']    = $r['shipping_time'] ?? '2-3 days';
                $r['sale_price_pence'] = (int)($r['sale_price_pence'] ?? 0);
                $r['noindex']          = (bool)($r['noindex'] ?? false);
                $r['images']           = $imgMap[$r['id']] ?? [];
            }
            unset($r);
            json_out(['ok' => true, 'products' => $rows]);
        }
        if ($method === 'POST') {
            $b    = body();
            $name = trim((string)($b['name'] ?? ''));
            $cat  = (int)($b['category_id'] ?? 0);
            if (!$name) json_error('Name is required.');
            if (!$cat)  json_error('Category is required.');
            $base  = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            $slug  = $base; $suf = 1;
            $chk   = db()->prepare("SELECT COUNT(*) FROM rx_products WHERE slug=?");
            $chk->execute([$slug]);
            while ((int)$chk->fetchColumn() > 0) { $slug = $base.'-'.(++$suf); $chk->execute([$slug]); }
            // Validate category exists
            $catChk = db()->prepare("SELECT COUNT(*) FROM rx_categories WHERE id=?");
            $catChk->execute([$cat]);
            if ((int)$catChk->fetchColumn() === 0) json_error('Invalid category.', 400);

            $price  = max(0, (int)($b['price_pence']    ?? 0));
            $stock  = max(0, (int)($b['stock']           ?? 999));
            $rx     = (int)(bool)($b['requires_rx'] ?? false);
            $active = isset($b['active']) ? (int)(bool)$b['active'] : 1;
            $emoji  = (string)($b['image_emoji']  ?? '💊');
            $desc   = (string)($b['description']  ?? '');
            $img    = (string)($b['image_url']    ?? '');
            $disc   = max(0, min((int)($b['discount_pence'] ?? 0), $price));
            $shipP  = max(0, (int)($b['shipping_pence']  ?? 0));
            $shipT  = (string)($b['shipping_time'] ?? '2-3 days');
            db()->prepare(
                "INSERT INTO rx_products
                   (category_id,name,slug,description,price_pence,stock,requires_rx,
                    image_emoji,image_url,active,discount_pence,shipping_pence,shipping_time,updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,datetime('now'))"
            )->execute([$cat,$name,$slug,$desc,$price,$stock,$rx,$emoji,$img,$active,$disc,$shipP,$shipT]);
            json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
        }
    }

    /* ── Product image upload (multipart) ── */
    if (preg_match('#^/admin/pharmacy/products/(\d+)/images$#', $path, $m) && $method === 'POST') {
        $pid = (int)$m[1];
        $f   = $_FILES['images'] ?? (empty($_FILES) ? null : array_values($_FILES)[0]);
        if (!$f) json_error('No files received.', 400);
        $dir = RX_ROOT . '/static/uploads/pharmacy/' . $pid . '/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $cntStmt = db()->prepare("SELECT COUNT(*) FROM rx_product_images WHERE product_id=?");
        $cntStmt->execute([$pid]);
        $existing = (int)$cntStmt->fetchColumn();
        if ($existing >= 10) json_error('Maximum 10 images per product.', 400);

        $names  = is_array($f['name'])     ? $f['name']     : [$f['name']];
        $tmps   = is_array($f['tmp_name']) ? $f['tmp_name'] : [$f['tmp_name']];
        $errors = is_array($f['error'])    ? $f['error']    : [$f['error']];
        $sizes  = is_array($f['size'])     ? $f['size']     : [$f['size']];
        $saved  = [];
        $allowedMime = ['image/jpeg','image/png','image/webp','image/gif'];
        foreach ($names as $i => $origName) {
            if (($errors[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
            if (($sizes[$i] ?? 0) > 10 * 1024 * 1024) continue;
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg','jpeg','png','webp','gif'])) continue;
            if (function_exists('finfo_open')) {
                $fi   = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($fi, $tmps[$i]);
                finfo_close($fi);
                if (!in_array($mime, $allowedMime)) continue;
            }
            if ($existing + count($saved) >= 10) break;
            $fname = bin2hex(random_bytes(8)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
            if (!move_uploaded_file($tmps[$i], $dir . $fname)) continue;
            $url = '/static/uploads/pharmacy/' . $pid . '/' . $fname;
            db()->prepare("INSERT OR IGNORE INTO rx_product_images (product_id,url,sort_order) VALUES (?,?,?)")
                ->execute([$pid, $url, $existing + count($saved)]);
            $saved[] = ['id' => (int)db()->lastInsertId(), 'url' => $url];
        }
        json_out(['ok' => true, 'images' => $saved]);
    }

    /* ── Product image delete ── */
    if (preg_match('#^/admin/pharmacy/products/(\d+)/images/(\d+)$#', $path, $m) && $method === 'DELETE') {
        $pid = (int)$m[1]; $iid = (int)$m[2];
        $stmt = db()->prepare("SELECT url FROM rx_product_images WHERE id=? AND product_id=?");
        $stmt->execute([$iid, $pid]);
        $img = $stmt->fetch();
        if ($img) {
            $file = RX_ROOT . $img['url'];
            if (is_file($file)) unlink($file);
            db()->prepare("DELETE FROM rx_product_images WHERE id=?")->execute([$iid]);
        }
        json_out(['ok' => true]);
    }

    /* ── Single product update / deactivate ── */
    if (preg_match('#^/admin/pharmacy/products/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $map = ['name'=>'TEXT','slug'=>'TEXT','category_id'=>'INT','description'=>'TEXT',
                    'price_pence'=>'INT','stock'=>'INT','requires_rx'=>'BOOL',
                    'active'=>'BOOL','image_emoji'=>'TEXT','image_url'=>'TEXT',
                    'discount_pence'=>'INT','shipping_pence'=>'INT','shipping_time'=>'TEXT',
                    'meta_title'=>'TEXT','meta_description'=>'TEXT','focus_keyword'=>'TEXT',
                    'og_image_url'=>'TEXT','noindex'=>'BOOL','canonical_url'=>'TEXT',
                    'sale_price_pence'=>'INT','sale_start'=>'TEXTNULL','sale_end'=>'TEXTNULL'];
            $sets = []; $vals = [];
            foreach ($map as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $v = $b[$col];
                if (in_array($col, ['price_pence','stock','shipping_pence'])) $v = max(0, (int)$v);
                elseif ($col === 'discount_pence') $v = max(0, (int)$v);
                elseif ($col === 'category_id') {
                    $v = (int)$v;
                    if ($v > 0) {
                        $cc = db()->prepare("SELECT COUNT(*) FROM rx_categories WHERE id=?");
                        $cc->execute([$v]);
                        if ((int)$cc->fetchColumn() === 0) json_error('Invalid category.', 400);
                    }
                }
                $sets[] = "$col = ?";
                if ($type === 'INT')      $vals[] = (int)$v;
                elseif ($type === 'BOOL')     $vals[] = (int)(bool)$v;
                elseif ($type === 'TEXTNULL') $vals[] = ($v !== '' && $v !== null) ? (string)$v : null;
                else $vals[] = (string)$v;
            }
            if ($sets) {
                $sets[] = "updated_at = datetime('now')";
                $vals[] = $id;
                db()->prepare("UPDATE rx_products SET ".implode(',',$sets)." WHERE id=?")->execute($vals);
            }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            db()->prepare("UPDATE rx_products SET active=0 WHERE id=?")->execute([$id]);
            json_out(['ok' => true]);
        }
    }

    /* ── Categories list / create ── */
    if ($path === '/admin/pharmacy/categories') {
        if ($method === 'GET') {
            $rows = db()->query(
                "SELECT c.*,
                   (SELECT COUNT(*) FROM rx_products p WHERE p.category_id=c.id) AS product_count
                 FROM rx_categories c ORDER BY c.sort_order ASC, c.name ASC"
            )->fetchAll();
            foreach ($rows as &$r) {
                $r['product_count'] = (int)$r['product_count'];
                $r['sort_order']    = (int)$r['sort_order'];
            }
            unset($r);
            json_out(['ok' => true, 'categories' => $rows]);
        }
        if ($method === 'POST') {
            $b    = body();
            $name = trim((string)($b['name'] ?? ''));
            if (!$name) json_error('Name is required.');
            $slug = $b['slug'] ?? '';
            if (!$slug) $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            $icon = (string)($b['icon'] ?? '💊');
            $sort = (int)($b['sort_order'] ?? 0);
            try {
                db()->prepare("INSERT INTO rx_categories (name,slug,icon,sort_order) VALUES (?,?,?,?)")
                   ->execute([$name,$slug,$icon,$sort]);
                json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
            } catch (\Exception) {
                json_error('Name or slug already exists.', 409, 'duplicate');
            }
        }
    }

    /* ── Single category update / delete ── */
    if (preg_match('#^/admin/pharmacy/categories/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $sets = []; $vals = [];
            foreach (['name'=>'TEXT','slug'=>'TEXT','icon'=>'TEXT','sort_order'=>'INT'] as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                $vals[] = $type === 'INT' ? (int)$b[$col] : (string)$b[$col];
            }
            if ($sets) { $vals[] = $id; db()->prepare("UPDATE rx_categories SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            $cnt = (int)db()->query("SELECT COUNT(*) FROM rx_products WHERE category_id=$id")->fetchColumn();
            if ($cnt > 0) json_error('Move all products out of this category first.', 409);
            db()->prepare("DELETE FROM rx_categories WHERE id=?")->execute([$id]);
            json_out(['ok' => true]);
        }
    }

    /* ── Discounts list / create ── */
    if ($path === '/admin/pharmacy/discounts') {
        if ($method === 'GET') {
            $rows = db()->query("SELECT * FROM rx_discounts ORDER BY created_at DESC")->fetchAll();
            foreach ($rows as &$r) {
                $r['active']          = (bool)$r['active'];
                $r['value']           = (int)$r['value'];
                $r['min_order_pence'] = (int)$r['min_order_pence'];
                $r['uses']            = (int)$r['uses'];
                $r['max_uses']        = $r['max_uses'] !== null ? (int)$r['max_uses'] : null;
            }
            unset($r);
            json_out(['ok' => true, 'discounts' => $rows]);
        }
        if ($method === 'POST') {
            $b    = body();
            $code = strtoupper(trim((string)($b['code'] ?? '')));
            if (!$code) json_error('Code is required.');
            $type  = in_array($b['type'] ?? '', ['percentage','fixed']) ? $b['type'] : 'percentage';
            $value = (int)($b['value'] ?? 0);
            if (isset($b['discountPercent'])) { $type = 'percentage'; $value = (int)$b['discountPercent']; }
            $min    = (int)($b['min_order_pence'] ?? $b['minOrderPence'] ?? 0);
            $max    = (isset($b['max_uses']) && $b['max_uses'] !== null && $b['max_uses'] !== '') ? (int)$b['max_uses'] : null;
            $exp    = ($b['expires_at'] ?? null) ?: null;
            $desc   = (string)($b['description'] ?? '');
            $active = isset($b['active']) ? (int)(bool)$b['active'] : 1;
            try {
                db()->prepare(
                    "INSERT INTO rx_discounts (code,description,type,value,min_order_pence,max_uses,active,expires_at)
                     VALUES (?,?,?,?,?,?,?,?)"
                )->execute([$code,$desc,$type,$value,$min,$max,$active,$exp]);
                json_out(['ok' => true, 'id' => (int)db()->lastInsertId()], 201);
            } catch (\Exception) {
                json_error('Code already exists.', 409, 'duplicate');
            }
        }
    }

    /* ── Single discount update / delete ── */
    if (preg_match('#^/admin/pharmacy/discounts/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $map  = ['code'=>'UC','type'=>'TEXT','value'=>'INT','min_order_pence'=>'INT',
                     'max_uses'=>'INTNULL','expires_at'=>'TEXTNULL','description'=>'TEXT','active'=>'BOOL'];
            $sets = []; $vals = [];
            foreach ($map as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                if ($type === 'INT')     $vals[] = (int)$b[$col];
                elseif ($type === 'BOOL')    $vals[] = (int)(bool)$b[$col];
                elseif ($type === 'INTNULL') $vals[] = ($b[$col] !== null && $b[$col] !== '') ? (int)$b[$col] : null;
                elseif ($type === 'TEXTNULL')$vals[] = ($b[$col] ?: null);
                elseif ($type === 'UC')      $vals[] = strtoupper((string)$b[$col]);
                else                         $vals[] = (string)$b[$col];
            }
            if ($sets) { $vals[] = $id; db()->prepare("UPDATE rx_discounts SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            db()->prepare("DELETE FROM rx_discounts WHERE id=?")->execute([$id]);
            json_out(['ok' => true]);
        }
    }

    /* ── Pharmacy store settings ── */
    if ($path === '/admin/pharmacy/settings') {
        $defaults = ['currencyCode'=>'GBP','currencySymbol'=>'£',
                     'deliveryFeePence'=>299,'freeDeliveryThresholdPence'=>2000,
                     'sameDispatchCutoffHour'=>14,'storeName'=>'GrandRX Pharmacy',
                     'tagline'=>'Your health, delivered.',
                     'storeEmail'=>'support@grandrx.co.uk','storePhone'=>'+44 20 1234 5678',
                     'storeAddress'=>'','rxReviewEmail'=>''];
        $row     = db()->query("SELECT value FROM rx_admin_settings WHERE key='pharmacy'")->fetch();
        $current = $row ? (json_decode($row['value'], true) ?? []) : [];
        $settings = array_merge($defaults, $current);
        if ($method === 'GET') {
            json_out(['ok' => true, 'settings' => $settings]);
        }
        if ($method === 'PUT') {
            $merged = array_merge($settings, body());
            if (!$row) {
                db()->prepare("INSERT INTO rx_admin_settings (key,value) VALUES ('pharmacy',?)")->execute([json_encode($merged)]);
            } else {
                db()->prepare("UPDATE rx_admin_settings SET value=?,updated_at=datetime('now') WHERE key='pharmacy'")->execute([json_encode($merged)]);
            }
            json_out(['ok' => true, 'settings' => $merged]);
        }
    }

    /* ── SEO fields per product ── */
    if (preg_match('#^/admin/pharmacy/seo/product/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'GET') {
            $stmt = db()->prepare("SELECT meta_title,meta_description,focus_keyword,og_image_url,noindex,canonical_url FROM rx_products WHERE id=?");
            $stmt->execute([$id]);
            json_out(['ok' => true, 'seo' => $stmt->fetch() ?: []]);
        }
        if ($method === 'PUT') {
            $b = body();
            $seoMap = ['meta_title'=>'TEXT','meta_description'=>'TEXT','focus_keyword'=>'TEXT','og_image_url'=>'TEXT','noindex'=>'BOOL','canonical_url'=>'TEXT'];
            $sets=[]; $vals=[];
            foreach ($seoMap as $col => $type) {
                if (!array_key_exists($col, $b)) continue;
                $sets[] = "$col = ?";
                $vals[] = $type === 'BOOL' ? (int)(bool)$b[$col] : (string)($b[$col] ?? '');
            }
            if ($sets) { $sets[] = "updated_at = datetime('now')"; $vals[] = $id; db()->prepare("UPDATE rx_products SET ".implode(',', $sets)." WHERE id=?")->execute($vals); }
            json_out(['ok' => true]);
        }
    }

    /* ── Redirects ── */
    if ($path === '/admin/pharmacy/redirects') {
        if ($method === 'GET') {
            json_out(['ok' => true, 'redirects' => db()->query("SELECT * FROM rx_redirects ORDER BY created_at DESC")->fetchAll()]);
        }
        if ($method === 'POST') {
            $b = body();
            $from = trim((string)($b['from_path'] ?? ''));
            $to   = trim((string)($b['to_path']   ?? ''));
            $code = in_array((int)($b['status_code'] ?? 301), [301,302]) ? (int)$b['status_code'] : 301;
            if (!$from || !$to) json_error('from_path and to_path required.');
            try {
                db()->prepare("INSERT INTO rx_redirects (from_path,to_path,status_code) VALUES (?,?,?)")->execute([$from,$to,$code]);
                json_out(['ok'=>true,'id'=>(int)db()->lastInsertId()],201);
            } catch (\Exception) { json_error('from_path already exists.',409,'duplicate'); }
        }
    }
    if (preg_match('#^/admin/pharmacy/redirects/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'DELETE') { db()->prepare("DELETE FROM rx_redirects WHERE id=?")->execute([$id]); json_out(['ok'=>true]); }
        if ($method === 'PATCH') {
            $b=$body=body();
            $sets=[]; $vals=[];
            foreach (['from_path'=>'TEXT','to_path'=>'TEXT','status_code'=>'INT'] as $col=>$type) {
                if (!array_key_exists($col,$b)) continue;
                $sets[]="$col=?"; $vals[]=$type==='INT'?(int)$b[$col]:(string)$b[$col];
            }
            if($sets){$vals[]=$id;db()->prepare("UPDATE rx_redirects SET ".implode(',',$sets)." WHERE id=?")->execute($vals);}
            json_out(['ok'=>true]);
        }
    }

    /* ── Analytics overview ── */
    if ($path === '/admin/pharmacy/analytics' && $method === 'GET') {
        $days = max(1, min(90, (int)($_GET['days'] ?? 30)));
        $since = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        $s = db()->prepare("SELECT COUNT(*) FROM rx_pageviews WHERE created_at >= ?"); $s->execute([$since]); $views=(int)$s->fetchColumn();
        $s = db()->prepare("SELECT COUNT(*) FROM rx_searches WHERE created_at >= ?"); $s->execute([$since]); $searches=(int)$s->fetchColumn();

        $s = db()->prepare("SELECT path, COUNT(*) AS hits FROM rx_pageviews WHERE created_at >= ? GROUP BY path ORDER BY hits DESC LIMIT 10"); $s->execute([$since]);
        $topPages = $s->fetchAll();

        $s = db()->prepare("SELECT query, COUNT(*) AS hits FROM rx_searches WHERE created_at >= ? GROUP BY query ORDER BY hits DESC LIMIT 10"); $s->execute([$since]);
        $topSearches = $s->fetchAll();

        $s = db()->prepare("SELECT date(created_at) AS day, COUNT(*) AS hits FROM rx_pageviews WHERE created_at >= ? GROUP BY day ORDER BY day ASC"); $s->execute([$since]);
        $dailyViews = $s->fetchAll();

        $s = db()->prepare("SELECT COUNT(*) FROM rx_orders WHERE created_at >= ?"); $s->execute([$since]); $orderCount=(int)$s->fetchColumn();
        $s = db()->prepare("SELECT COALESCE(SUM(total_pence),0) FROM rx_orders WHERE created_at >= ?"); $s->execute([$since]); $revenue=(int)$s->fetchColumn();
        $s = db()->query("SELECT COUNT(*) FROM rx_products WHERE active=1 AND stock<=10"); $lowStock=(int)$s->fetchColumn();

        json_out(['ok'=>true,'views'=>$views,'searches'=>$searches,'orders'=>$orderCount,'revenue'=>$revenue,'low_stock'=>$lowStock,'top_pages'=>$topPages,'top_searches'=>$topSearches,'daily_views'=>$dailyViews,'days'=>$days]);
    }

    /* ── CMS blocks ── */
    if ($path === '/admin/pharmacy/cms') {
        if ($method === 'GET') {
            $rows = db()->query("SELECT block_key, content_json FROM rx_cms_blocks")->fetchAll();
            $blocks = [];
            foreach ($rows as $r) $blocks[$r['block_key']] = json_decode($r['content_json'], true) ?? [];
            json_out(['ok'=>true,'blocks'=>$blocks]);
        }
        if ($method === 'PUT') {
            $b = body();
            foreach ($b as $key => $data) {
                $key = preg_replace('/[^a-z0-9_]/', '', $key);
                if (!$key) continue;
                $json = json_encode($data);
                $s=db()->prepare("SELECT COUNT(*) FROM rx_cms_blocks WHERE block_key=?"); $s->execute([$key]); $exists=(int)$s->fetchColumn();
                if ($exists) { db()->prepare("UPDATE rx_cms_blocks SET content_json=?,updated_at=datetime('now') WHERE block_key=?")->execute([$json,$key]); }
                else { db()->prepare("INSERT INTO rx_cms_blocks (block_key,content_json) VALUES (?,?)")->execute([$key,$json]); }
            }
            json_out(['ok'=>true]);
        }
    }

    /* ── Orders list + status update ── */
    if ($path === '/admin/pharmacy/orders') {
        if ($method === 'GET') {
            $status = $_GET['status'] ?? '';
            $limit  = min(200, max(1, (int)($_GET['limit'] ?? 50)));
            $sql = "SELECT o.*, u.email AS customer_email, u.name AS customer_name FROM rx_orders o LEFT JOIN rx_users u ON u.id=o.user_id";
            $params = [];
            if ($status) { $sql .= " WHERE o.status=?"; $params[] = $status; }
            $sql .= " ORDER BY o.created_at DESC LIMIT $limit";
            $stmt = db()->prepare($sql); $stmt->execute($params);
            $orders = $stmt->fetchAll();
            foreach ($orders as &$o) {
                $items = db()->prepare("SELECT oi.*, p.name AS product_name FROM rx_order_items oi JOIN rx_products p ON p.id=oi.product_id WHERE oi.order_id=?");
                $items->execute([$o['id']]);
                $o['items'] = $items->fetchAll();
                $o['total_pence'] = (int)$o['total_pence'];
            }
            unset($o);
            json_out(['ok'=>true,'orders'=>$orders,'total'=>count($orders)]);
        }
    }
    if (preg_match('#^/admin/pharmacy/orders/(\d+)$#', $path, $m)) {
        $id = (int)$m[1];
        if ($method === 'PATCH') {
            $b = body();
            $sets=[]; $vals=[];
            foreach (['status'=>'TEXT','tracking_number'=>'TEXT','notes'=>'TEXT'] as $col=>$type) {
                if (!array_key_exists($col,$b)) continue;
                $sets[]="$col=?"; $vals[]=(string)$b[$col];
            }
            if ($sets) { $vals[]=$id; db()->prepare("UPDATE rx_orders SET ".implode(',',$sets).",updated_at=datetime('now') WHERE id=?")->execute($vals); }
            json_out(['ok'=>true]);
        }
    }

    /* ── Orders CSV Export ── */
    if ($path === '/admin/pharmacy/orders/export' && $method === 'GET') {
        $sql = "SELECT o.id, o.status, o.total_pence, o.tracking_number, o.payment_method, o.created_at,
                       u.name AS customer_name, u.email AS customer_email,
                       o.address_line1, o.address_line2, o.city, o.postcode, o.country
                FROM rx_orders o LEFT JOIN rx_users u ON u.id=o.user_id ORDER BY o.created_at DESC";
        $orders = db()->query($sql)->fetchAll();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="orders-'.date('Y-m-d').'.csv"');
        $out = fopen('php://output','w');
        fputcsv($out,['order_id','status','total_gbp','customer_name','customer_email','tracking_number','payment_method','address','city','postcode','country','created_at']);
        foreach ($orders as $o) {
            fputcsv($out,[
                $o['id'], $o['status'],
                number_format(($o['total_pence']??0)/100, 2),
                $o['customer_name']??'', $o['customer_email']??'',
                $o['tracking_number']??'', $o['payment_method']??'',
                trim(($o['address_line1']??'').' '.($o['address_line2']??'')),
                $o['city']??'', $o['postcode']??'', $o['country']??'',
                $o['created_at']??'',
            ]);
        }
        fclose($out);
        exit;
    }

    /* ── Products CSV Export ── */
    if ($path === '/admin/pharmacy/products/export' && $method === 'GET') {
        $rows = db()->query("SELECT p.*,c.name AS category_name FROM rx_products p JOIN rx_categories c ON c.id=p.category_id ORDER BY p.name")->fetchAll();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="products-'.date('Y-m-d').'.csv"');
        $out = fopen('php://output','w');
        fputcsv($out,['id','name','slug','category','description','price_gbp','stock','discount_gbp','shipping_gbp','shipping_time','requires_rx','active','meta_title','meta_description','focus_keyword']);
        foreach ($rows as $r) {
            fputcsv($out,[
                $r['id'], $r['name'], $r['slug'], $r['category_name'], $r['description'],
                number_format($r['price_pence']/100,2),
                $r['stock'],
                number_format(($r['discount_pence']??0)/100,2),
                number_format(($r['shipping_pence']??0)/100,2),
                $r['shipping_time']??'2-3 days',
                $r['requires_rx']?'yes':'no',
                $r['active']?'yes':'no',
                $r['meta_title']??'', $r['meta_description']??'', $r['focus_keyword']??'',
            ]);
        }
        fclose($out);
        exit;
    }

    /* ── CSV Import ── */
    if ($path === '/admin/pharmacy/products/import' && $method === 'POST') {
        $f = $_FILES['csv'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) json_error('No CSV file received.',400);
        $handle = fopen($f['tmp_name'],'r');
        $header = fgetcsv($handle);
        if (!$header) json_error('Empty CSV.',400);
        $header = array_map('trim', $header);
        $imported = 0; $errors = [];
        while (($row = fgetcsv($handle)) !== false) {
            $row = array_map('trim', $row);
            $data = array_combine(array_slice($header,0,count($row)), $row);
            $name = $data['name'] ?? '';
            $catName = $data['category'] ?? '';
            if (!$name || !$catName) { $errors[] = "Row $imported: name/category missing"; continue; }
            $cat = db()->prepare("SELECT id FROM rx_categories WHERE name=? COLLATE NOCASE LIMIT 1"); $cat->execute([$catName]); $catRow=$cat->fetch();
            if (!$catRow) { $errors[] = "Row $imported: category '$catName' not found"; continue; }
            $price = (int)round(floatval($data['price_gbp']??0)*100);
            $stock = max(0,(int)($data['stock']??999));
            $disc  = (int)round(floatval($data['discount_gbp']??0)*100);
            $ship  = (int)round(floatval($data['shipping_gbp']??0)*100);
            $base  = trim(preg_replace('/[^a-z0-9]+/','-',strtolower($name)),'-');
            $slug  = $base; $suf=1;
            $ck = db()->prepare("SELECT COUNT(*) FROM rx_products WHERE slug=?");
            $ck->execute([$slug]);
            while ((int)$ck->fetchColumn()>0) { $slug=$base.'-'.(++$suf); $ck->execute([$slug]); }
            try {
                db()->prepare("INSERT INTO rx_products (category_id,name,slug,description,price_pence,stock,discount_pence,shipping_pence,shipping_time,requires_rx,active,meta_title,meta_description,focus_keyword,image_emoji,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,datetime('now'))")
                    ->execute([$catRow['id'],$name,$slug,$data['description']??'',$price,$stock,$disc,$ship,$data['shipping_time']??'2-3 days',(($data['requires_rx']??'')=='yes'?1:0),(($data['active']??'yes')=='yes'?1:0),$data['meta_title']??'',$data['meta_description']??'',$data['focus_keyword']??'','💊']);
                $imported++;
            } catch (\Exception $e) { $errors[] = "Row $imported: ".$e->getMessage(); }
        }
        fclose($handle);
        json_out(['ok'=>true,'imported'=>$imported,'errors'=>$errors]);
    }

    /* ── Image manager ── */
    if ($path === '/admin/pharmacy/images' && $method === 'GET') {
        $images = db()->query("SELECT i.*,p.name AS product_name FROM rx_product_images i LEFT JOIN rx_products p ON p.id=i.product_id ORDER BY i.created_at DESC LIMIT 200")->fetchAll();
        json_out(['ok'=>true,'images'=>$images]);
    }

    /* ── Staff management (pharmacy alias) ── */
    if ($path === '/admin/pharmacy/staff' && $method === 'GET') {
        $rows = db()->query("SELECT id,name,email,role,active,office_id,team_id,created_at FROM rx_admin_users ORDER BY created_at ASC")->fetchAll();
        json_out(['ok'=>true,'staff'=>$rows]);
    }

    // Catch-all for any other /admin/pharmacy/* paths
    json_out(['ok' => true]);
}

// ── Blog API (admin + public) ─────────────────────────────────────────────────

/* Public: list published posts */
if ($path === '/blog/posts' && $method === 'GET') {
    $cat  = $_GET['cat'] ?? '';
    $q    = $_GET['q']   ?? '';
    $limit= min(50, max(1,(int)($_GET['limit']??12)));
    $sql  = "SELECT p.*, pc.name AS category_name, u.name AS author_name FROM rx_posts p LEFT JOIN rx_post_categories pc ON pc.id=p.category_id LEFT JOIN rx_admin_users u ON u.id=p.author_id WHERE p.status='published'";
    $params=[];
    if ($cat) { $sql.=" AND pc.slug=?"; $params[]=$cat; }
    if ($q)   { $sql.=" AND (p.title LIKE ? OR p.excerpt LIKE ?)"; $params[]="%$q%"; $params[]="%$q%"; }
    $sql.=" ORDER BY p.published_at DESC LIMIT $limit";
    $stmt=db()->prepare($sql); $stmt->execute($params);
    json_out(['ok'=>true,'posts'=>$stmt->fetchAll()]);
}

if (preg_match('#^/blog/posts/([a-z0-9\-]+)$#', $path, $m)) {
    $slug = $m[1];
    $stmt = db()->prepare("SELECT p.*,pc.name AS category_name,u.name AS author_name FROM rx_posts p LEFT JOIN rx_post_categories pc ON pc.id=p.category_id LEFT JOIN rx_admin_users u ON u.id=p.author_id WHERE p.slug=? AND p.status='published'");
    $stmt->execute([$slug]);
    $post = $stmt->fetch();
    if (!$post) json_error('Not found.',404,'not_found');
    $prods = db()->prepare("SELECT prod.id,prod.name,prod.price_pence,prod.image_emoji,prod.slug FROM rx_post_products pp JOIN rx_products prod ON prod.id=pp.product_id WHERE pp.post_id=? ORDER BY pp.sort_order");
    $prods->execute([$post['id']]);
    $post['related_products'] = $prods->fetchAll();
    json_out(['ok'=>true,'post'=>$post]);
}

/* Admin blog routes */
if (str_starts_with($path, '/admin/blog')) {
    auth_admin();

    if ($path === '/admin/blog/categories') {
        if ($method === 'GET') { json_out(['ok'=>true,'categories'=>db()->query("SELECT * FROM rx_post_categories ORDER BY name")->fetchAll()]); }
        if ($method === 'POST') {
            $b=body(); $name=trim((string)($b['name']??''));
            if (!$name) json_error('Name required.');
            $slug = trim(preg_replace('/[^a-z0-9]+/','-',strtolower($name)),'-');
            try { db()->prepare("INSERT INTO rx_post_categories (name,slug) VALUES (?,?)")->execute([$name,$slug]); json_out(['ok'=>true,'id'=>(int)db()->lastInsertId()],201); }
            catch (\Exception) { json_error('Category already exists.',409,'duplicate'); }
        }
    }
    if (preg_match('#^/admin/blog/categories/(\d+)$#', $path, $m)) {
        $id=(int)$m[1];
        if ($method==='PATCH') { $b=body(); $sets=[]; $vals=[]; foreach(['name'=>'TEXT','slug'=>'TEXT'] as $c=>$t){if(!array_key_exists($c,$b))continue;$sets[]="$c=?";$vals[]=(string)$b[$c];} if($sets){$vals[]=$id;db()->prepare("UPDATE rx_post_categories SET ".implode(',',$sets)." WHERE id=?")->execute($vals);} json_out(['ok'=>true]); }
        if ($method==='DELETE') { db()->prepare("DELETE FROM rx_post_categories WHERE id=?")->execute([$id]); json_out(['ok'=>true]); }
    }

    if ($path === '/admin/blog/posts') {
        if ($method === 'GET') {
            $status=$_GET['status']??'';
            $sql="SELECT p.*,pc.name AS category_name,u.name AS author_name FROM rx_posts p LEFT JOIN rx_post_categories pc ON pc.id=p.category_id LEFT JOIN rx_admin_users u ON u.id=p.author_id";
            $params=[];
            if($status){$sql.=" WHERE p.status=?";$params[]=$status;}
            $sql.=" ORDER BY p.created_at DESC";
            $stmt=db()->prepare($sql);$stmt->execute($params);
            json_out(['ok'=>true,'posts'=>$stmt->fetchAll()]);
        }
        if ($method === 'POST') {
            $b=body(); $admin=auth_admin();
            $title=trim((string)($b['title']??'')); if(!$title)json_error('Title required.');
            $base=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($title)),'-'); $slug=$base; $suf=1;
            $ck=db()->prepare("SELECT COUNT(*) FROM rx_posts WHERE slug=?"); $ck->execute([$slug]);
            while((int)$ck->fetchColumn()>0){$slug=$base.'-'.(++$suf);$ck->execute([$slug]);}
            $status=(string)($b['status']??'draft');
            $pubAt = $status==='published' ? date('Y-m-d H:i:s') : null;
            db()->prepare("INSERT INTO rx_posts (title,slug,excerpt,content,status,author_id,category_id,featured_image,meta_title,meta_description,focus_keyword,published_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$title,$slug,(string)($b['excerpt']??''),(string)($b['content']??''),$status,$admin['id'],(int)($b['category_id']??0)?:(null),($b['featured_image']??null)?:(null),(string)($b['meta_title']??''),(string)($b['meta_description']??''),(string)($b['focus_keyword']??''),$pubAt]);
            $id=(int)db()->lastInsertId();
            if (!empty($b['product_ids']) && is_array($b['product_ids'])) {
                foreach (array_values($b['product_ids']) as $i=>$pid) {
                    try { db()->prepare("INSERT INTO rx_post_products (post_id,product_id,sort_order) VALUES (?,?,?)")->execute([$id,(int)$pid,$i]); } catch(\Throwable){}
                }
            }
            if (!empty($b['tag_names']) && is_array($b['tag_names'])) {
                foreach ($b['tag_names'] as $tn) {
                    $tn=trim((string)$tn); if(!$tn)continue;
                    $ts=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($tn)),'-'); if(!$ts)continue;
                    try{db()->prepare("INSERT OR IGNORE INTO rx_post_tags (name,slug) VALUES (?,?)")->execute([$tn,$ts]);}catch(\Throwable){}
                    $tr=db()->prepare("SELECT id FROM rx_post_tags WHERE slug=? LIMIT 1"); $tr->execute([$ts]); $tid=$tr->fetchColumn();
                    if($tid){try{db()->prepare("INSERT OR IGNORE INTO rx_post_tag_map (post_id,tag_id) VALUES (?,?)")->execute([$id,(int)$tid]);}catch(\Throwable){}}
                }
            }
            json_out(['ok'=>true,'id'=>$id],201);
        }
    }

    if (preg_match('#^/admin/blog/posts/(\d+)$#', $path, $m)) {
        $id=(int)$m[1];
        if ($method==='GET') {
            $stmt=db()->prepare("SELECT p.*,pc.name AS category_name FROM rx_posts p LEFT JOIN rx_post_categories pc ON pc.id=p.category_id WHERE p.id=?"); $stmt->execute([$id]);
            $post=$stmt->fetch(); if(!$post)json_error('Not found.',404,'not_found');
            $prods=db()->prepare("SELECT prod.id,prod.name FROM rx_post_products pp JOIN rx_products prod ON prod.id=pp.product_id WHERE pp.post_id=? ORDER BY pp.sort_order"); $prods->execute([$id]);
            $post['related_products']=$prods->fetchAll();
            $tags=db()->prepare("SELECT t.id,t.name,t.slug FROM rx_post_tag_map pm JOIN rx_post_tags t ON t.id=pm.tag_id WHERE pm.post_id=?"); $tags->execute([$id]);
            $post['tags']=$tags->fetchAll();
            json_out(['ok'=>true,'post'=>$post]);
        }
        if ($method==='PATCH') {
            $b=body();
            $map=['title'=>'TEXT','slug'=>'TEXT','excerpt'=>'TEXT','content'=>'TEXT','status'=>'TEXT','category_id'=>'INTNULL','featured_image'=>'TEXTNULL','meta_title'=>'TEXT','meta_description'=>'TEXT','focus_keyword'=>'TEXT','noindex'=>'BOOL'];
            $sets=[]; $vals=[];
            foreach($map as $col=>$type){
                if(!array_key_exists($col,$b))continue;
                $sets[]="$col=?";
                if($type==='INT')$vals[]=(int)$b[$col];
                elseif($type==='INTNULL')$vals[]=$b[$col]?(int)$b[$col]:null;
                elseif($type==='TEXTNULL')$vals[]=$b[$col]?:(null);
                elseif($type==='BOOL')$vals[]=(int)(bool)$b[$col];
                else$vals[]=(string)$b[$col];
            }
            if(isset($b['status'])&&$b['status']==='published'){
                $chk=db()->prepare("SELECT published_at FROM rx_posts WHERE id=?");$chk->execute([$id]);$cur=$chk->fetch();
                if(!($cur['published_at']??null)){$sets[]="published_at=datetime('now')";}
            }
            if($sets){$sets[]="updated_at=datetime('now')";$vals[]=$id;db()->prepare("UPDATE rx_posts SET ".implode(',',$sets)." WHERE id=?")->execute($vals);}
            if(array_key_exists('product_ids',$b)&&is_array($b['product_ids'])){
                db()->prepare("DELETE FROM rx_post_products WHERE post_id=?")->execute([$id]);
                foreach(array_values($b['product_ids']) as $i=>$pid){
                    try{db()->prepare("INSERT INTO rx_post_products (post_id,product_id,sort_order) VALUES (?,?,?)")->execute([$id,(int)$pid,$i]);}catch(\Throwable){}
                }
            }
            if(array_key_exists('tag_names',$b)&&is_array($b['tag_names'])){
                db()->prepare("DELETE FROM rx_post_tag_map WHERE post_id=?")->execute([$id]);
                foreach($b['tag_names'] as $tn){
                    $tn=trim((string)$tn); if(!$tn)continue;
                    $ts=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($tn)),'-'); if(!$ts)continue;
                    try{db()->prepare("INSERT OR IGNORE INTO rx_post_tags (name,slug) VALUES (?,?)")->execute([$tn,$ts]);}catch(\Throwable){}
                    $tr=db()->prepare("SELECT id FROM rx_post_tags WHERE slug=? LIMIT 1"); $tr->execute([$ts]); $tid=$tr->fetchColumn();
                    if($tid){try{db()->prepare("INSERT OR IGNORE INTO rx_post_tag_map (post_id,tag_id) VALUES (?,?)")->execute([$id,(int)$tid]);}catch(\Throwable){}}
                }
            }
            json_out(['ok'=>true]);
        }
        if ($method==='DELETE'){db()->prepare("DELETE FROM rx_posts WHERE id=?")->execute([$id]);json_out(['ok'=>true]);}
    }

    json_out(['ok'=>true]);
}

// ── Public tracking ───────────────────────────────────────────────────────────
if ($path === '/track/view' && $method === 'POST') {
    $b=body();
    $p=preg_replace('/[^\x20-\x7E]/','',substr((string)($b['path']??$_SERVER['HTTP_REFERER']??'/'),0,500));
    $r=substr((string)($b['referrer']??$_SERVER['HTTP_REFERER']??''),0,500);
    db()->prepare("INSERT INTO rx_pageviews (path,referrer) VALUES (?,?)")->execute([$p,$r]);
    json_out(['ok'=>true]);
}
if ($path === '/track/search' && $method === 'POST') {
    $b=body();
    $q=substr(trim((string)($b['query']??'')),0,200);
    if($q) db()->prepare("INSERT INTO rx_searches (query,results) VALUES (?,?)")->execute([$q,(int)($b['results']??0)]);
    json_out(['ok'=>true]);
}

// ── Remaining stubs (market data, audit, sessions, visitors) ──────────────────

if ($path === '/admin/audit' || str_starts_with($path, '/admin/audit/')) {
    auth_admin();
    json_out(['ok' => true, 'entries' => [], 'total' => 0]);
}

if ($path === '/admin/sessions' || str_starts_with($path, '/admin/sessions/')) {
    auth_admin();
    json_out(['ok' => true, 'sessions' => []]);
}

if ($path === '/admin/visitors') {
    auth_admin();
    json_out(['ok' => true, 'visitors' => [], 'total' => 0]);
}

// Market data (stubs — no external feed configured)
if (str_starts_with($path, '/market/')) {
    $stubs = [
        '/market/crypto'            => ['data' => []],
        '/market/tradfi'            => ['data' => []],
        '/market/crypto-sparklines' => ['data' => []],
        '/market/fx-rates'          => ['rates' => []],
        '/market/orderbook'         => ['bids' => [], 'asks' => []],
        '/market/recent-trades'     => ['trades' => []],
    ];
    foreach ($stubs as $sp => $sd) {
        if ($path === $sp || str_starts_with($path, $sp . '/')) {
            json_out(array_merge(['ok' => true], $sd));
        }
    }
}

// ── 404 ──────────────────────────────────────────────────────────────────────
json_error('Endpoint not found: ' . $method . ' /api' . $path, 404, 'not_found');
