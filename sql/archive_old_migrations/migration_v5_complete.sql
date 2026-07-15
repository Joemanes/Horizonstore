-- ============================================================
-- HorizonStore — Migration FINAL v5 — 100% KONPLÈ
-- Ajoute sou migration_final.sql (v4)
-- ============================================================

-- ── 1. Pwen fidèlite ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS loyalty_points (
    id          VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    user_id     VARCHAR(36)  NOT NULL,
    type        ENUM('EARN','REDEEM','EXPIRE','BONUS') NOT NULL DEFAULT 'EARN',
    points      INT          NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    reference_id VARCHAR(36) DEFAULT NULL COMMENT 'order_id, review_id, etc.',
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_lp_user   (user_id, created_at),
    INDEX idx_lp_type   (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. Demann retou ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS return_requests (
    id            VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    user_id       VARCHAR(36)  NOT NULL,
    order_id      VARCHAR(36)  NOT NULL,
    order_item_id VARCHAR(36)  DEFAULT NULL,
    reason        VARCHAR(50)  NOT NULL,
    description   TEXT         DEFAULT NULL,
    return_type   ENUM('REFUND','EXCHANGE') DEFAULT 'REFUND',
    status        ENUM('PENDING','REVIEWING','APPROVED','REJECTED','COMPLETED') DEFAULT 'PENDING',
    admin_note    TEXT         DEFAULT NULL,
    resolved_at   DATETIME     DEFAULT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (order_id)  REFERENCES orders(id)  ON DELETE CASCADE,
    INDEX idx_rr_order  (order_id),
    INDEX idx_rr_user   (user_id),
    INDEX idx_rr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. Alèt stock fèb ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS stock_alerts (
    id         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    product_id VARCHAR(36)  NOT NULL,
    seller_id  VARCHAR(36)  NOT NULL,
    threshold  INT          DEFAULT 5,
    is_active  TINYINT(1)   DEFAULT 1,
    last_sent  DATETIME     DEFAULT NULL,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_sa (product_id),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_sa_seller (seller_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. Abònman boutik vandè ──────────────────────────────────
CREATE TABLE IF NOT EXISTS seller_subscriptions (
    id        VARCHAR(36) PRIMARY KEY DEFAULT (UUID()),
    user_id   VARCHAR(36) NOT NULL,
    seller_id VARCHAR(36) NOT NULL,
    created_at TIMESTAMP  DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_ss (user_id, seller_id),
    FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
    INDEX idx_ss_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. Nivo fidèlite sou users ───────────────────────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS loyalty_points_balance INT DEFAULT 0,
  ADD COLUMN IF NOT EXISTS loyalty_level ENUM('BRONZE','SILVER','GOLD','PLATINUM') DEFAULT 'BRONZE',
  ADD COLUMN IF NOT EXISTS whatsapp_number VARCHAR(25) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS referral_code VARCHAR(12) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS referred_by VARCHAR(36) DEFAULT NULL;

-- Kode referans inik pou chak itilizatè
UPDATE users SET referral_code = UPPER(SUBSTRING(MD5(id),1,8)) WHERE referral_code IS NULL;

-- ── 6. Ajoute champ nou bezwen sou order_items ───────────────
ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS status ENUM('PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED','RETURNED') DEFAULT 'PENDING',
  ADD COLUMN IF NOT EXISTS return_requested TINYINT(1) DEFAULT 0;

-- ── 7. Champ pou alèt stock vandè ───────────────────────────
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS low_stock_alert   INT         DEFAULT 5 COMMENT 'Alèt si stock < valè sa a',
  ADD COLUMN IF NOT EXISTS track_inventory   TINYINT(1)  DEFAULT 1,
  ADD COLUMN IF NOT EXISTS weight_grams      INT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS sku              VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS barcode          VARCHAR(100) DEFAULT NULL;

-- ── 8. Tablo PWA push subscriptions ─────────────────────────
CREATE TABLE IF NOT EXISTS push_subscriptions (
    id         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    user_id    VARCHAR(36)  DEFAULT NULL,
    endpoint   TEXT         NOT NULL,
    p256dh     TEXT         DEFAULT NULL,
    auth_key   VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ps_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 9. Paj legal CMS — insere kontni defaut ──────────────────
INSERT IGNORE INTO cms_pages (id,slug,title_ht,title_fr,title_en,content_ht,is_active) VALUES
(UUID(),'terms','Tèm ak Kondisyon','Conditions Générales','Terms & Conditions','Tèm ak kondisyon HorizonStore...',1),
(UUID(),'privacy','Politik Konfidansyalite','Politique de Confidentialité','Privacy Policy','Politik konfidansyalite HorizonStore...',1),
(UUID(),'shipping','Politik Livrezon','Politique de Livraison','Shipping Policy','Tout kòmand livré nan 1-5 jou travay...',1),
(UUID(),'returns','Politik Retou','Politique de Retour','Return Policy','Ou gen 7 jou pou retounen yon pwodui...',1);

-- ── 10. Enregistreman pwen pou achte yo deja fèt ─────────────
-- (A ekzekite manyèlman si ou vle fèt retroactiveman)
-- INSERT INTO loyalty_points (id,user_id,type,points,description,reference_id)
-- SELECT UUID(),o.user_id,'EARN',FLOOR(o.total),'Achte kòmann #'+o.order_number,o.id
-- FROM orders o WHERE o.status='DELIVERED' AND o.payment_status='PAID';

-- ── 11. Index adisyonèl pou pèfòmans ────────────────────────
ALTER TABLE products ADD INDEX IF NOT EXISTS idx_prod_sku (sku);
ALTER TABLE users    ADD INDEX IF NOT EXISTS idx_user_ref (referral_code);

-- ── 12. Champ missing sou sellers pour abònman ───────────────
ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS subscribers_count INT DEFAULT 0,
  ADD COLUMN IF NOT EXISTS whatsapp_number VARCHAR(25) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS whatsapp_for_orders TINYINT(1) DEFAULT 0;

-- ============================================================
-- ✅ Migration v5 — Konplè! Tout fonksyonalite aktif.
-- ============================================================
