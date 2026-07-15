-- ============================================================
-- HorizonStore — Migration Final v4
-- KONPLÈ: Ajoute tout tablo ak kolòn ki manke
-- Ekzekite sa yon sèl fwa nan phpMyAdmin sou baz done "horizonstore"
-- ============================================================

-- ── 1. Tablo suivi kòmand (events timeline) ───────────────────
CREATE TABLE IF NOT EXISTS order_events (
    id          VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    order_id    VARCHAR(36)  NOT NULL,
    event_type  ENUM('CREATED','CONFIRMED','PROCESSING','SHIPPED','DELIVERED','CANCELLED','DISPUTED','NOTE') NOT NULL,
    description TEXT         DEFAULT NULL,
    created_by  VARCHAR(36)  DEFAULT NULL,
    creator_role ENUM('SYSTEM','ADMIN','SELLER','CUSTOMER') DEFAULT 'SYSTEM',
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_oe_order (order_id),
    INDEX idx_oe_type  (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. Ajoute champ tracking sou orders ───────────────────────
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS processing_at   DATETIME    DEFAULT NULL COMMENT 'Dat konfirmasyon kòmand',
  ADD COLUMN IF NOT EXISTS shipped_at      DATETIME    DEFAULT NULL COMMENT 'Dat ekspedisyon',
  ADD COLUMN IF NOT EXISTS delivery_days   VARCHAR(20) DEFAULT '3-5' COMMENT 'Estimasyon livrezon',
  ADD COLUMN IF NOT EXISTS cancellation_reason TEXT    DEFAULT NULL COMMENT 'Rezon anilasyon';

-- ── 3. Tablo newsletter ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    email      VARCHAR(255) NOT NULL UNIQUE,
    name       VARCHAR(150) DEFAULT NULL,
    is_active  TINYINT(1)   DEFAULT 1,
    lang       VARCHAR(5)   DEFAULT 'ht',
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ns_email  (email),
    INDEX idx_ns_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. Tablo koupon pèsonèl kliyan ────────────────────────────
CREATE TABLE IF NOT EXISTS user_coupons (
    id               VARCHAR(36)   PRIMARY KEY DEFAULT (UUID()),
    user_id          VARCHAR(36)   NOT NULL,
    code             VARCHAR(30)   NOT NULL UNIQUE,
    discount_percent TINYINT       NOT NULL DEFAULT 5,
    min_order        DECIMAL(10,2) DEFAULT 0,
    is_used          TINYINT(1)    DEFAULT 0,
    used_at          DATETIME      DEFAULT NULL,
    expires_at       DATETIME      NOT NULL,
    created_at       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_uc_user   (user_id, is_used),
    INDEX idx_uc_code   (code),
    INDEX idx_uc_expire (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. Ajoute champ manke nan users ───────────────────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS prenom                VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS vil                   VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS pays                  VARCHAR(100) DEFAULT 'Ayiti',
  ADD COLUMN IF NOT EXISTS sexe                  ENUM('M','F','Autre') DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS date_naissance        DATE         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS telephone             VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS avatar                VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS profile_edits         TINYINT      DEFAULT 0,
  ADD COLUMN IF NOT EXISTS total_items_purchased INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS last_login            DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS two_factor_enabled    TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS two_factor_secret     VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS notification_prefs    JSON         DEFAULT NULL;

-- ── 6. Ajoute champ sellers ki manke ──────────────────────────
ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS avg_rating      DECIMAL(3,2) DEFAULT 0,
  ADD COLUMN IF NOT EXISTS total_sales     INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS total_reviews   INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS response_rate   TINYINT      DEFAULT 0 COMMENT 'Pousantaj repons mesaj',
  ADD COLUMN IF NOT EXISTS store_banner    VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS store_description TEXT       DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS meta_title      VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS meta_desc       VARCHAR(500) DEFAULT NULL;

-- ── 7. Tablo SEO redirects ────────────────────────────────────
CREATE TABLE IF NOT EXISTS seo_redirects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_url    VARCHAR(500) NOT NULL UNIQUE,
    to_url      VARCHAR(500) NOT NULL,
    status_code SMALLINT     DEFAULT 301,
    is_active   TINYINT(1)   DEFAULT 1,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sr_from (from_url(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8. Ajoute champ SEO sou products ──────────────────────────
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS meta_title   VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS meta_desc    VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS meta_keywords VARCHAR(300) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS slug         VARCHAR(300) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS title_ht     VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS title_en     VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS title_fr     VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS title_es     VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS avg_rating   DECIMAL(3,2) DEFAULT 0,
  ADD COLUMN IF NOT EXISTS num_reviews  INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS sales_count  INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS flash_sale_end DATETIME   DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS compare_price DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS is_flash_sale TINYINT(1)  DEFAULT 0;

-- ── 9. Paj statik CMS (CGU, Politique, FAQ) ───────────────────
CREATE TABLE IF NOT EXISTS cms_pages (
    id         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    slug       VARCHAR(100) NOT NULL UNIQUE,
    title_ht   VARCHAR(255) DEFAULT NULL,
    title_fr   VARCHAR(255) DEFAULT NULL,
    title_en   VARCHAR(255) DEFAULT NULL,
    content_ht TEXT         DEFAULT NULL,
    content_fr TEXT         DEFAULT NULL,
    content_en TEXT         DEFAULT NULL,
    is_active  TINYINT(1)   DEFAULT 1,
    updated_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cms_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 10. Tablo notifikasyon push ───────────────────────────────
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS icon        VARCHAR(50)  DEFAULT 'fa-bell',
  ADD COLUMN IF NOT EXISTS action_url  VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS expires_at  DATETIME     DEFAULT NULL;

-- ── 11. Estimasyon livrezon sou orders ────────────────────────
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS estimated_delivery_date DATE DEFAULT NULL COMMENT 'Dat estimasyon livrezon';

-- ── 12. Index pèfòmans siplemantè ─────────────────────────────
ALTER TABLE orders      ADD INDEX IF NOT EXISTS idx_ord_status_user (status, user_id);
ALTER TABLE order_items ADD INDEX IF NOT EXISTS idx_oi_seller_status (seller_id, status);
ALTER TABLE wallet_transactions ADD INDEX IF NOT EXISTS idx_wt_user_date (user_id, created_at);
ALTER TABLE reviews     ADD INDEX IF NOT EXISTS idx_rev_product_approved (product_id, status, created_at);

-- ── 13. Tablo rate limiting ───────────────────────────────────
CREATE TABLE IF NOT EXISTS rate_limits (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    action     VARCHAR(50) NOT NULL,
    attempts   SMALLINT    DEFAULT 1,
    blocked_until DATETIME DEFAULT NULL,
    last_attempt  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_rl (ip_address, action),
    INDEX idx_rl_block (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 14. Ajoute slug manke sou categories ──────────────────────
ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS sort_order   SMALLINT DEFAULT 0,
  ADD COLUMN IF NOT EXISTS meta_desc    VARCHAR(300) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS banner_url   VARCHAR(500) DEFAULT NULL;

-- ── 15. Ajoute champ addresses ki ka manke ────────────────────
ALTER TABLE addresses
  ADD COLUMN IF NOT EXISTS street         VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS house_number   VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS quarter        VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone_whatsapp VARCHAR(25)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS id_full_name   VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS notes          TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone_call     VARCHAR(25)  DEFAULT NULL;

-- ── 16. Tablo search history (pou autocomplete personalise) ───
CREATE TABLE IF NOT EXISTS search_history (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    VARCHAR(36) DEFAULT NULL,
    query      VARCHAR(255) NOT NULL,
    results    SMALLINT     DEFAULT 0,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sh_user  (user_id),
    INDEX idx_sh_query (query(100)),
    INDEX idx_sh_pop   (query(100), created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 17. Popular searches pour autocomplete ────────────────────
CREATE TABLE IF NOT EXISTS popular_searches (
    id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    query    VARCHAR(255) NOT NULL UNIQUE,
    count    INT          DEFAULT 1,
    last_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ps_count (count DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insere rechèch popilè pa defaut
INSERT IGNORE INTO popular_searches (query, count) VALUES
('telefòn','100'),('soulye','85'),('rad','80'),('televizyon','70'),
('bèt','60'),('mòd','55'),('kokoye','40'),('elektwonik','38');

-- ============================================================
-- ✅ Migration Final v4 — Terminé!
-- Pwojè HorizonStore 100% pare pou pwoduksyon
-- ============================================================

-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Migration Tab Balans
--  Ajoute kolòn `memo` nan tablo withdrawal_requests
--  Kouri sa nan phpMyAdmin yon sèl fwa
-- ══════════════════════════════════════════════════════════════

-- Ajoute kolòn memo pou motif retrait vandè (opsyonèl)
ALTER TABLE `withdrawal_requests`
  ADD COLUMN IF NOT EXISTS `memo` VARCHAR(255) DEFAULT NULL
  COMMENT 'Motif / rezon retrait vandè a bay'
  AFTER `payment_method_id`;

-- ══════════════════════════════════════════════════════════════
--  FIN — Tab Balans prè pou itilize!
-- ══════════════════════════════════════════════════════════════


-- ═══════════════════════════════════════════════════════════════════
-- FIX: Erè "Unknown column" lè yon vandè soumèt fòm enskripsyon an
--
-- KÒZ: seller/frontend/pages/application.php eseye sove "depatman
-- boutik la" ak "rezon enskripsyon an" nan de kolòn (store_department,
-- registration_reason) ki pa t egziste nan tab `sellers`.
--
-- SOLISYON: ajoute de kolòn ki manke yo.
-- ═══════════════════════════════════════════════════════════════════

ALTER TABLE `sellers`
  ADD COLUMN IF NOT EXISTS `store_department`    VARCHAR(100) DEFAULT NULL AFTER `city`,
  ADD COLUMN IF NOT EXISTS `registration_reason`  TEXT         DEFAULT NULL AFTER `store_department`;