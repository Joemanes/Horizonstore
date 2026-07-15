-- ============================================================
-- HorizonShop — Migration v3
-- Preferans Kont Pòtfèy Vandè (HTG / USD)
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- Ajoute kolòn preferans kont nan tablo wallets
ALTER TABLE wallets
  ADD COLUMN IF NOT EXISTS account_htg_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS account_usd_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS accounts_configured  TINYINT(1) DEFAULT 0;

-- Vandè ki deja gen pòtfèy: mak yo kòm konfigire (ak tou de kont aktif)
UPDATE wallets SET accounts_configured = 1 WHERE balance_htg > 0 OR balance_usd > 0;

-- Etap 1: Ajoute 4 kolonn tradiksyon
ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS name_ht VARCHAR(255) DEFAULT NULL COMMENT 'Kreyòl',
    ADD COLUMN IF NOT EXISTS name_en VARCHAR(255) DEFAULT NULL COMMENT 'English',
    ADD COLUMN IF NOT EXISTS name_fr VARCHAR(255) DEFAULT NULL COMMENT 'Français',
    ADD COLUMN IF NOT EXISTS name_es VARCHAR(255) DEFAULT NULL COMMENT 'Español';

-- Etap 2: Sèvi ak non aktyèl la kòm tradiksyon Fransè pa defaut
UPDATE categories SET name_fr = name WHERE name_fr IS NULL;

-- Etap 3: Tradui kategori ki baze sou slug yo
UPDATE categories SET
    name_ht = 'Rad ak Abiman',   name_en = 'Fashion & Clothing',  name_es = 'Moda y Ropa'
WHERE slug = 'mode-vetements';

UPDATE categories SET
    name_ht = 'Elektwonik',      name_en = 'Electronics',          name_es = 'Electrónica'
WHERE slug = 'electronique';

UPDATE categories SET
    name_ht = 'Kay ak Jaden',    name_en = 'Home & Garden',        name_es = 'Hogar y Jardín'
WHERE slug = 'maison-jardin';

UPDATE categories SET
    name_ht = 'Bote ak Sante',   name_en = 'Beauty & Health',      name_es = 'Belleza y Salud'
WHERE slug = 'beaute-sante';

UPDATE categories SET
    name_ht = 'Espò ak Lwasin',  name_en = 'Sports & Leisure',     name_es = 'Deportes y Ocio'
WHERE slug = 'sport-loisirs';

UPDATE categories SET
    name_ht = 'Manje ak Bwason', name_en = 'Food & Grocery',       name_es = 'Alimentación'
WHERE slug = 'alimentation';

UPDATE categories SET
    name_ht = 'Jwèt ak Timoun',  name_en = 'Toys & Kids',          name_es = 'Juguetes y Niños'
WHERE slug = 'jouets-enfants';

UPDATE categories SET
    name_ht = 'Liv ak Kilti',    name_en = 'Books & Culture',      name_es = 'Libros y Cultura'
WHERE slug = 'livres-culture';

UPDATE categories SET
    name_ht = 'Akseswa',         name_en = 'Accessories',          name_es = 'Accesorios'
WHERE slug = 'accessoires';

UPDATE categories SET
    name_ht = 'Soulye',          name_en = 'Shoes',                name_es = 'Zapatos'
WHERE slug = 'chaussures';

UPDATE categories SET
    name_ht = 'Bijou',           name_en = 'Jewelry',              name_es = 'Joyería'
WHERE slug = 'bijoux';

UPDATE categories SET
    name_ht = 'Machin ak Moto',  name_en = 'Cars & Motorcycles',   name_es = 'Autos y Motos'
WHERE slug = 'auto-moto';

-- Etap 4: Pou tout kategori ki pa gen tradiksyon ankò, sèvi ak non fransè a
UPDATE categories SET name_ht = name WHERE name_ht IS NULL;
UPDATE categories SET name_en = name WHERE name_en IS NULL;
UPDATE categories SET name_es = name WHERE name_es IS NULL;



-- 1. Ajoute order_number nan orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS order_number VARCHAR(30) NULL AFTER id,
  ADD COLUMN IF NOT EXISTS subtotal     DECIMAL(10,2) DEFAULT 0 AFTER total;

-- 2. Ajoute size ak color nan order_items
ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS size  VARCHAR(50) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS color VARCHAR(50) DEFAULT NULL AFTER size;

-- 3. Index inik sou order_number
ALTER TABLE orders
  ADD UNIQUE INDEX IF NOT EXISTS idx_order_number (order_number);

CREATE TABLE IF NOT EXISTS order_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id    INT UNSIGNED NOT NULL,
    sender_id   INT UNSIGNED NOT NULL,
    sender_type ENUM('seller','admin') NOT NULL,
    message     TEXT NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id)  REFERENCES orders(id)  ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id)   ON DELETE CASCADE,

    INDEX idx_order   (order_id),
    INDEX idx_unread  (order_id, is_read, sender_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Tab 1: seller_documents
CREATE TABLE IF NOT EXISTS seller_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    doc_type VARCHAR(100),
    file_url VARCHAR(500),
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 2: seller_messages
CREATE TABLE IF NOT EXISTS seller_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    sender_id INT,
    subject VARCHAR(255),
    body TEXT,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 3: pending_registrations
CREATE TABLE IF NOT EXISTS pending_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(100),
    data TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS status ENUM('PENDING','APPROVED','REJECTED')
    DEFAULT 'PENDING'
    NOT NULL
    AFTER comment;

-- 2. Review ki te egziste deja → mete yo APPROVED otomatikman
--    (paske yo te pwobliye avan sistèm modération an)
UPDATE reviews SET status = 'APPROVED' WHERE status = 'PENDING';

-- 3. Ajoute yon kolòn pou kaptire ki admin ki revize review a
ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS reviewed_by VARCHAR(36) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS reviewed_at DATETIME DEFAULT NULL AFTER reviewed_by,
  ADD COLUMN IF NOT EXISTS reject_reason TEXT DEFAULT NULL AFTER reviewed_at;

-- 4. Index pou accélère rechèch pa status
ALTER TABLE reviews
  ADD INDEX IF NOT EXISTS idx_review_status (status),
  ADD INDEX IF NOT EXISTS idx_review_product_status (product_id, status);


-- ============================================================
-- HorizonShop — Migration Konplè v2
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- ── 1. Amelyore tablo users (ban + reaktivasyon) ──────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_banned      TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS ban_reason     TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ban_until      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS banned_at      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL;

-- ── 2. Amelyore tablo sellers ─────────────────────────────────
ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS is_blocked     TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS video_url      VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS city           VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS id_photo_url   VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS receipt_url    VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS doc_status     ENUM('PENDING','APPROVED','REJECTED') DEFAULT 'PENDING',
  ADD COLUMN IF NOT EXISTS commission_rate DECIMAL(5,2) DEFAULT 3.00;

-- Mete komisyon a 3% pou tout vandè
UPDATE sellers SET commission_rate = 3.00;

-- ── 3. Amelyore tablo products ────────────────────────────────
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS is_active      TINYINT(1)   DEFAULT 1,
  ADD COLUMN IF NOT EXISTS admin_blocked  TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS image_positions TEXT        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS views          INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS variants       TEXT         DEFAULT NULL; -- JSON

-- ── 4. Tablo istorik bann itilizatè ──────────────────────────
CREATE TABLE IF NOT EXISTS user_ban_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BAN','UNBAN') NOT NULL,
  reason       TEXT,
  ban_until    DATETIME     DEFAULT NULL,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (admin_id) REFERENCES users(id)  ON DELETE CASCADE
);

-- ── 5. Tablo istorik blokaj pwodui ───────────────────────────
CREATE TABLE IF NOT EXISTS product_block_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)   REFERENCES users(id)    ON DELETE CASCADE
);

-- ── 6. Tablo mesaj admin → vendeur ────────────────────────────
CREATE TABLE IF NOT EXISTS admin_messages (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)  REFERENCES users(id)   ON DELETE CASCADE
);

-- ── 7. Tablo pòtfèy (wallet) ──────────────────────────────────
CREATE TABLE IF NOT EXISTS wallets (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  UNIQUE NOT NULL,
  balance_htg  DECIMAL(12,2) DEFAULT 0.00,
  balance_usd  DECIMAL(12,2) DEFAULT 0.00,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_payment_methods (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  type         ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','OTHER') NOT NULL,
  label        VARCHAR(255) NOT NULL,        -- "MonCash 509-xxxx"
  account_number VARCHAR(255) NOT NULL,
  currency     ENUM('HTG','USD') DEFAULT 'HTG',
  is_active    TINYINT(1)   DEFAULT 1,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_transactions (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id         VARCHAR(36)  NOT NULL,
  type            ENUM('CREDIT','DEBIT','COMMISSION','WITHDRAWAL','DEPOSIT') NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) DEFAULT 0.00,   -- 3% sou retrait
  net_amount      DECIMAL(12,2) NOT NULL,
  description     TEXT,
  reference_id    VARCHAR(255) DEFAULT NULL,     -- order_id oswa retrait_id
  status          ENUM('PENDING','COMPLETED','FAILED','CANCELLED') DEFAULT 'PENDING',
  payment_method_id VARCHAR(36) DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)           REFERENCES users(id)                ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id) ON DELETE SET NULL
);

-- ── 10. Demann retrait ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS withdrawal_requests (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id       VARCHAR(36)  NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) NOT NULL,       -- 3%
  net_amount      DECIMAL(12,2) NOT NULL,
  payment_method_id VARCHAR(36) NOT NULL,
  status          ENUM('PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED') DEFAULT 'PENDING',
  admin_note      TEXT         DEFAULT NULL,
  processed_at    DATETIME     DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id)         REFERENCES sellers(id)              ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id)
);

-- ── 11. Tablo chat admin-vendeur ──────────────────────────────
CREATE TABLE IF NOT EXISTS seller_chat (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  sender_role  ENUM('ADMIN','SELLER') NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- ── 12. Ajoute pòtfèy pou vandè ki deja egziste ──────────────
INSERT IGNORE INTO wallets (id, user_id)
SELECT UUID(), user_id FROM sellers;

-- ── 13. Mete 3% komisyon ─────────────────────────────────────
UPDATE commissions SET rate = 3.00 WHERE rate = 10.00;

-- ── 14. Tablo istorik pwodui bloke (pou admin view) ──────────
CREATE TABLE IF NOT EXISTS blocked_products_log (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  product_title VARCHAR(500),
  seller_id    VARCHAR(36),
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

-- ── 15. Kolòn siplemantè pou product_variants ─────────────────
ALTER TABLE product_variants
  ADD COLUMN IF NOT EXISTS make       VARCHAR(100) DEFAULT NULL,  -- Mak (pou moto)
  ADD COLUMN IF NOT EXISTS year       YEAR         DEFAULT NULL,  -- Ane (pou moto)
  ADD COLUMN IF NOT EXISTS condition_ ENUM('NEW','LIKE_NEW','GOOD','FAIR') DEFAULT NULL;



-- 1. Ajoute fraud_score + fraud_flags nan tablo orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS fraud_score    TINYINT UNSIGNED DEFAULT 0   COMMENT '0=pwòp, 1-39=fèb, 40-69=modere, 70+=wo',
  ADD COLUMN IF NOT EXISTS fraud_flags    JSON DEFAULT NULL             COMMENT 'JSON array: rezon flags yo',
  ADD COLUMN IF NOT EXISTS fraud_reviewed TINYINT(1) DEFAULT 0         COMMENT '1 = admin te revize',
  ADD COLUMN IF NOT EXISTS fraud_action   ENUM('NONE','FLAGGED','CLEARED','BLOCKED') DEFAULT 'NONE';

-- 2. Tablo alèt fwòd otònom
CREATE TABLE IF NOT EXISTS fraud_alerts (
    id          VARCHAR(36) PRIMARY KEY DEFAULT (UUID()),
    alert_type  ENUM(
                  'FAILED_PAYMENTS',     -- Pèman echwe repetitif
                  'RAPID_ORDERS',        -- Plizyè kòmand rapid
                  'HIGH_VALUE_NEW_ACCT', -- Gwo kòmand, kont neuf
                  'EXCESSIVE_CANCELS',   -- Anile twòp
                  'DUPLICATE_ORDER',     -- Doublon kòmand
                  'SUSPICIOUS_SCREENSHOT'-- Menm screenshot pou plizyè kòmand
                ) NOT NULL,
    severity    ENUM('LOW','MEDIUM','HIGH') DEFAULT 'MEDIUM',
    user_id     VARCHAR(36) NOT NULL,
    order_id    VARCHAR(36) DEFAULT NULL,
    details     TEXT,
    status      ENUM('OPEN','REVIEWED','DISMISSED') DEFAULT 'OPEN',
    reviewed_by VARCHAR(36) DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Index pou vitès rechèch
ALTER TABLE fraud_alerts
  ADD INDEX IF NOT EXISTS idx_fa_status   (status),
  ADD INDEX IF NOT EXISTS idx_fa_user     (user_id),
  ADD INDEX IF NOT EXISTS idx_fa_severity (severity, status);

ALTER TABLE orders
  ADD INDEX IF NOT EXISTS idx_ord_fraud (fraud_action);

ALTER TABLE shipping_zones
  ADD COLUMN IF NOT EXISTS department    VARCHAR(100) DEFAULT NULL  COMMENT 'Depatman (ex: Lwès, Nò...)',
  ADD COLUMN IF NOT EXISTS city          VARCHAR(100) DEFAULT NULL  COMMENT 'Vil/Komin prensipal',
  ADD COLUMN IF NOT EXISTS delivery_days VARCHAR(20)  DEFAULT '3-5' COMMENT 'Tan livrezon (ex: 2-3 jou)',
  ADD COLUMN IF NOT EXISTS updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Mete ajou zòn ki deja egziste yo ak depatman + vil + tan livrezon
UPDATE shipping_zones SET department='Lwès',       city='Pòtoprens',   delivery_days='1-2' WHERE name LIKE '%Port-au-Prince%' OR name LIKE '%Pòtoprens%';
UPDATE shipping_zones SET department='Nò',         city='Okap',        delivery_days='2-3' WHERE name LIKE '%Cap-Haï%' OR name LIKE '%Okap%';
UPDATE shipping_zones SET department='Sid',        city='Okay',        delivery_days='3-4' WHERE name LIKE '%Cayes%' OR name LIKE '%Okay%';
UPDATE shipping_zones SET department='Atibonit',   city='Gonayiv',     delivery_days='2-3' WHERE name LIKE '%Gonaï%' OR name LIKE '%Gonayiv%';
UPDATE shipping_zones SET department='Grand-Ans',  city='Jeremi',      delivery_days='4-5' WHERE name LIKE '%Grand-Anse%' OR name LIKE '%Jérémie%';
UPDATE shipping_zones SET department='Nòdès',      city='Fò Libète',   delivery_days='3-4' WHERE name LIKE '%Nord-Est%' OR name LIKE '%Fort-Libert%';
UPDATE shipping_zones SET department='Sidès',      city='Jakmel',      delivery_days='2-3' WHERE name LIKE '%Jacmel%' OR name LIKE '%Jakmel%';

INSERT IGNORE INTO shipping_zones (name, department, city, price, delivery_days, is_active) VALUES
('Nò-Lwès — Pòdepè',         'Nò-Lwès',   'Pòdepè',    480, '3-4', 1),
('Sant — Ench',               'Sant',      'Ench',       460, '3-4', 1),
('Nipès — Miragwàn',          'Nipès',     'Miragwàn',   520, '4-5', 1);


-- ══════════════════════════════════════════════════════════════
-- MIGRATION v2 FIX — Nouvo kolòn pou HorizonStore sellers
-- Kouri nan phpMyAdmin: chwazi baz done "horizonstore" AVAN
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `sellers`
  ADD COLUMN IF NOT EXISTS `phone_whatsapp`     VARCHAR(25)  DEFAULT NULL AFTER `contact_phone`,
  ADD COLUMN IF NOT EXISTS `phone_natcash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_whatsapp`,
  ADD COLUMN IF NOT EXISTS `phone_moncash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_natcash`,
  ADD COLUMN IF NOT EXISTS `address_city`       VARCHAR(100) DEFAULT NULL AFTER `phone_moncash`,
  ADD COLUMN IF NOT EXISTS `address_area`       VARCHAR(150) DEFAULT NULL AFTER `address_city`,
  ADD COLUMN IF NOT EXISTS `social_facebook`    VARCHAR(255) DEFAULT NULL AFTER `address_area`,
  ADD COLUMN IF NOT EXISTS `social_instagram`   VARCHAR(255) DEFAULT NULL AFTER `social_facebook`,
  ADD COLUMN IF NOT EXISTS `product_category`   VARCHAR(50)  DEFAULT NULL AFTER `social_instagram`,
  ADD COLUMN IF NOT EXISTS `nif_number`         VARCHAR(100) DEFAULT NULL AFTER `product_category`,
  ADD COLUMN IF NOT EXISTS `selfie_doc`         VARCHAR(500) DEFAULT NULL AFTER `nif_number`,
  ADD COLUMN IF NOT EXISTS `delivery_methods`   JSON         DEFAULT NULL AFTER `return_policy`,
  ADD COLUMN IF NOT EXISTS `delivery_zones`     TEXT         DEFAULT NULL AFTER `delivery_methods`,
  ADD COLUMN IF NOT EXISTS `return_policy_code` VARCHAR(50)  DEFAULT NULL AFTER `delivery_zones`,
  ADD COLUMN IF NOT EXISTS `seller_pay_natcash` VARCHAR(25)  DEFAULT NULL AFTER `return_policy_code`,
  ADD COLUMN IF NOT EXISTS `seller_pay_moncash` VARCHAR(25)  DEFAULT NULL AFTER `seller_pay_natcash`,
  ADD COLUMN IF NOT EXISTS `work_hours`         VARCHAR(255) DEFAULT NULL AFTER `seller_pay_moncash`;

  -- ══════════════════════════════════════════════════════
--  HorizonStore — Mirgasyon: ajoute moncash_phone
--  Kouri yon sèl fwa nan BD ou a
-- ══════════════════════════════════════════════════════

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS moncash_phone    VARCHAR(20)  DEFAULT NULL
      COMMENT 'Nimewo MonCash kliyan an (ex: 50947619503)',
  ADD COLUMN IF NOT EXISTS moncash_transaction_id VARCHAR(100) DEFAULT NULL
      COMMENT 'ID tranzaksyon MonCash apre peman';

      -- ============================================================
-- HorizonShop — Migration v3
-- Preferans Kont Pòtfèy Vandè (HTG / USD)
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- Ajoute kolòn preferans kont nan tablo wallets
ALTER TABLE wallets
  ADD COLUMN IF NOT EXISTS account_htg_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS account_usd_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS accounts_configured  TINYINT(1) DEFAULT 0;

-- Vandè ki deja gen pòtfèy: mak yo kòm konfigire (ak tou de kont aktif)
UPDATE wallets SET accounts_configured = 1 WHERE balance_htg > 0 OR balance_usd > 0;

-- ============================================================
-- ✅ Migration v3 terminé!
-- ============================================================


-- =============================================
-- Migration: Tradiksyon Kategori yo
-- Ajoute kolonn lang nan tablo categories
-- Kouri sa yon sèl fwa nan phpMyAdmin oswa MySQL
-- =============================================

-- Etap 1: Ajoute 4 kolonn tradiksyon
ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS name_ht VARCHAR(255) DEFAULT NULL COMMENT 'Kreyòl',
    ADD COLUMN IF NOT EXISTS name_en VARCHAR(255) DEFAULT NULL COMMENT 'English',
    ADD COLUMN IF NOT EXISTS name_fr VARCHAR(255) DEFAULT NULL COMMENT 'Français',
    ADD COLUMN IF NOT EXISTS name_es VARCHAR(255) DEFAULT NULL COMMENT 'Español';

-- Etap 2: Sèvi ak non aktyèl la kòm tradiksyon Fransè pa defaut
UPDATE categories SET name_fr = name WHERE name_fr IS NULL;

-- Etap 3: Tradui kategori ki baze sou slug yo
UPDATE categories SET
    name_ht = 'Rad ak Abiman',   name_en = 'Fashion & Clothing',  name_es = 'Moda y Ropa'
WHERE slug = 'mode-vetements';

UPDATE categories SET
    name_ht = 'Elektwonik',      name_en = 'Electronics',          name_es = 'Electrónica'
WHERE slug = 'electronique';

UPDATE categories SET
    name_ht = 'Kay ak Jaden',    name_en = 'Home & Garden',        name_es = 'Hogar y Jardín'
WHERE slug = 'maison-jardin';

UPDATE categories SET
    name_ht = 'Bote ak Sante',   name_en = 'Beauty & Health',      name_es = 'Belleza y Salud'
WHERE slug = 'beaute-sante';

UPDATE categories SET
    name_ht = 'Espò ak Lwasin',  name_en = 'Sports & Leisure',     name_es = 'Deportes y Ocio'
WHERE slug = 'sport-loisirs';

UPDATE categories SET
    name_ht = 'Manje ak Bwason', name_en = 'Food & Grocery',       name_es = 'Alimentación'
WHERE slug = 'alimentation';

UPDATE categories SET
    name_ht = 'Jwèt ak Timoun',  name_en = 'Toys & Kids',          name_es = 'Juguetes y Niños'
WHERE slug = 'jouets-enfants';

UPDATE categories SET
    name_ht = 'Liv ak Kilti',    name_en = 'Books & Culture',      name_es = 'Libros y Cultura'
WHERE slug = 'livres-culture';

UPDATE categories SET
    name_ht = 'Akseswa',         name_en = 'Accessories',          name_es = 'Accesorios'
WHERE slug = 'accessoires';

UPDATE categories SET
    name_ht = 'Soulye',          name_en = 'Shoes',                name_es = 'Zapatos'
WHERE slug = 'chaussures';

UPDATE categories SET
    name_ht = 'Bijou',           name_en = 'Jewelry',              name_es = 'Joyería'
WHERE slug = 'bijoux';

UPDATE categories SET
    name_ht = 'Machin ak Moto',  name_en = 'Cars & Motorcycles',   name_es = 'Autos y Motos'
WHERE slug = 'auto-moto';

-- Etap 4: Pou tout kategori ki pa gen tradiksyon ankò, sèvi ak non fransè a
UPDATE categories SET name_ht = name WHERE name_ht IS NULL;
UPDATE categories SET name_en = name WHERE name_en IS NULL;
UPDATE categories SET name_es = name WHERE name_es IS NULL;



-- 1. Ajoute order_number nan orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS order_number VARCHAR(30) NULL AFTER id,
  ADD COLUMN IF NOT EXISTS subtotal     DECIMAL(10,2) DEFAULT 0 AFTER total;

-- 2. Ajoute size ak color nan order_items
ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS size  VARCHAR(50) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS color VARCHAR(50) DEFAULT NULL AFTER size;

-- 3. Index inik sou order_number
ALTER TABLE orders
  ADD UNIQUE INDEX IF NOT EXISTS idx_order_number (order_number);

CREATE TABLE IF NOT EXISTS order_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id    INT UNSIGNED NOT NULL,
    sender_id   INT UNSIGNED NOT NULL,
    sender_type ENUM('seller','admin') NOT NULL,
    message     TEXT NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id)  REFERENCES orders(id)  ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id)   ON DELETE CASCADE,

    INDEX idx_order   (order_id),
    INDEX idx_unread  (order_id, is_read, sender_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Tab 1: seller_documents
CREATE TABLE IF NOT EXISTS seller_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    doc_type VARCHAR(100),
    file_url VARCHAR(500),
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 2: seller_messages
CREATE TABLE IF NOT EXISTS seller_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    sender_id INT,
    subject VARCHAR(255),
    body TEXT,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 3: pending_registrations
CREATE TABLE IF NOT EXISTS pending_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(100),
    data TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS status ENUM('PENDING','APPROVED','REJECTED')
    DEFAULT 'PENDING'
    NOT NULL
    AFTER comment;

-- 2. Review ki te egziste deja → mete yo APPROVED otomatikman
--    (paske yo te pwobliye avan sistèm modération an)
UPDATE reviews SET status = 'APPROVED' WHERE status = 'PENDING';

-- 3. Ajoute yon kolòn pou kaptire ki admin ki revize review a
ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS reviewed_by VARCHAR(36) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS reviewed_at DATETIME DEFAULT NULL AFTER reviewed_by,
  ADD COLUMN IF NOT EXISTS reject_reason TEXT DEFAULT NULL AFTER reviewed_at;

-- 4. Index pou accélère rechèch pa status
ALTER TABLE reviews
  ADD INDEX IF NOT EXISTS idx_review_status (status),
  ADD INDEX IF NOT EXISTS idx_review_product_status (product_id, status);


-- ============================================================
-- HorizonShop — Migration Konplè v2
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- ── 1. Amelyore tablo users (ban + reaktivasyon) ──────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_banned      TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS ban_reason     TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ban_until      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS banned_at      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL;

-- ── 2. Amelyore tablo sellers ─────────────────────────────────
ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS is_blocked     TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS video_url      VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS city           VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS id_photo_url   VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS receipt_url    VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS doc_status     ENUM('PENDING','APPROVED','REJECTED') DEFAULT 'PENDING',
  ADD COLUMN IF NOT EXISTS commission_rate DECIMAL(5,2) DEFAULT 3.00;

-- Mete komisyon a 3% pou tout vandè
UPDATE sellers SET commission_rate = 3.00;

-- ── 3. Amelyore tablo products ────────────────────────────────
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS is_active      TINYINT(1)   DEFAULT 1,
  ADD COLUMN IF NOT EXISTS admin_blocked  TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS image_positions TEXT        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS views          INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS variants       TEXT         DEFAULT NULL; -- JSON

-- ── 4. Tablo istorik bann itilizatè ──────────────────────────
CREATE TABLE IF NOT EXISTS user_ban_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BAN','UNBAN') NOT NULL,
  reason       TEXT,
  ban_until    DATETIME     DEFAULT NULL,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (admin_id) REFERENCES users(id)  ON DELETE CASCADE
);

-- ── 5. Tablo istorik blokaj pwodui ───────────────────────────
CREATE TABLE IF NOT EXISTS product_block_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)   REFERENCES users(id)    ON DELETE CASCADE
);

-- ── 6. Tablo mesaj admin → vendeur ────────────────────────────
CREATE TABLE IF NOT EXISTS admin_messages (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)  REFERENCES users(id)   ON DELETE CASCADE
);

-- ── 7. Tablo pòtfèy (wallet) ──────────────────────────────────
CREATE TABLE IF NOT EXISTS wallets (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  UNIQUE NOT NULL,
  balance_htg  DECIMAL(12,2) DEFAULT 0.00,
  balance_usd  DECIMAL(12,2) DEFAULT 0.00,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_payment_methods (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  type         ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','OTHER') NOT NULL,
  label        VARCHAR(255) NOT NULL,        -- "MonCash 509-xxxx"
  account_number VARCHAR(255) NOT NULL,
  currency     ENUM('HTG','USD') DEFAULT 'HTG',
  is_active    TINYINT(1)   DEFAULT 1,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_transactions (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id         VARCHAR(36)  NOT NULL,
  type            ENUM('CREDIT','DEBIT','COMMISSION','WITHDRAWAL','DEPOSIT') NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) DEFAULT 0.00,   -- 3% sou retrait
  net_amount      DECIMAL(12,2) NOT NULL,
  description     TEXT,
  reference_id    VARCHAR(255) DEFAULT NULL,     -- order_id oswa retrait_id
  status          ENUM('PENDING','COMPLETED','FAILED','CANCELLED') DEFAULT 'PENDING',
  payment_method_id VARCHAR(36) DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)           REFERENCES users(id)                ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id) ON DELETE SET NULL
);

-- ── 10. Demann retrait ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS withdrawal_requests (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id       VARCHAR(36)  NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) NOT NULL,       -- 3%
  net_amount      DECIMAL(12,2) NOT NULL,
  payment_method_id VARCHAR(36) NOT NULL,
  status          ENUM('PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED') DEFAULT 'PENDING',
  admin_note      TEXT         DEFAULT NULL,
  processed_at    DATETIME     DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id)         REFERENCES sellers(id)              ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id)
);

-- ── 11. Tablo chat admin-vendeur ──────────────────────────────
CREATE TABLE IF NOT EXISTS seller_chat (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  sender_role  ENUM('ADMIN','SELLER') NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- ── 12. Ajoute pòtfèy pou vandè ki deja egziste ──────────────
INSERT IGNORE INTO wallets (id, user_id)
SELECT UUID(), user_id FROM sellers;

-- ── 13. Mete 3% komisyon ─────────────────────────────────────
UPDATE commissions SET rate = 3.00 WHERE rate = 10.00;

-- ── 14. Tablo istorik pwodui bloke (pou admin view) ──────────
CREATE TABLE IF NOT EXISTS blocked_products_log (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  product_title VARCHAR(500),
  seller_id    VARCHAR(36),
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

-- ── 15. Kolòn siplemantè pou product_variants ─────────────────
ALTER TABLE product_variants
  ADD COLUMN IF NOT EXISTS make       VARCHAR(100) DEFAULT NULL,  -- Mak (pou moto)
  ADD COLUMN IF NOT EXISTS year       YEAR         DEFAULT NULL,  -- Ane (pou moto)
  ADD COLUMN IF NOT EXISTS condition_ ENUM('NEW','LIKE_NEW','GOOD','FAIR') DEFAULT NULL;



-- 1. Ajoute fraud_score + fraud_flags nan tablo orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS fraud_score    TINYINT UNSIGNED DEFAULT 0   COMMENT '0=pwòp, 1-39=fèb, 40-69=modere, 70+=wo',
  ADD COLUMN IF NOT EXISTS fraud_flags    JSON DEFAULT NULL             COMMENT 'JSON array: rezon flags yo',
  ADD COLUMN IF NOT EXISTS fraud_reviewed TINYINT(1) DEFAULT 0         COMMENT '1 = admin te revize',
  ADD COLUMN IF NOT EXISTS fraud_action   ENUM('NONE','FLAGGED','CLEARED','BLOCKED') DEFAULT 'NONE';

-- 2. Tablo alèt fwòd otònom
CREATE TABLE IF NOT EXISTS fraud_alerts (
    id          VARCHAR(36) PRIMARY KEY DEFAULT (UUID()),
    alert_type  ENUM(
                  'FAILED_PAYMENTS',     -- Pèman echwe repetitif
                  'RAPID_ORDERS',        -- Plizyè kòmand rapid
                  'HIGH_VALUE_NEW_ACCT', -- Gwo kòmand, kont neuf
                  'EXCESSIVE_CANCELS',   -- Anile twòp
                  'DUPLICATE_ORDER',     -- Doublon kòmand
                  'SUSPICIOUS_SCREENSHOT'-- Menm screenshot pou plizyè kòmand
                ) NOT NULL,
    severity    ENUM('LOW','MEDIUM','HIGH') DEFAULT 'MEDIUM',
    user_id     VARCHAR(36) NOT NULL,
    order_id    VARCHAR(36) DEFAULT NULL,
    details     TEXT,
    status      ENUM('OPEN','REVIEWED','DISMISSED') DEFAULT 'OPEN',
    reviewed_by VARCHAR(36) DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Index pou vitès rechèch
ALTER TABLE fraud_alerts
  ADD INDEX IF NOT EXISTS idx_fa_status   (status),
  ADD INDEX IF NOT EXISTS idx_fa_user     (user_id),
  ADD INDEX IF NOT EXISTS idx_fa_severity (severity, status);

ALTER TABLE orders
  ADD INDEX IF NOT EXISTS idx_ord_fraud (fraud_action);

ALTER TABLE shipping_zones
  ADD COLUMN IF NOT EXISTS department    VARCHAR(100) DEFAULT NULL  COMMENT 'Depatman (ex: Lwès, Nò...)',
  ADD COLUMN IF NOT EXISTS city          VARCHAR(100) DEFAULT NULL  COMMENT 'Vil/Komin prensipal',
  ADD COLUMN IF NOT EXISTS delivery_days VARCHAR(20)  DEFAULT '3-5' COMMENT 'Tan livrezon (ex: 2-3 jou)',
  ADD COLUMN IF NOT EXISTS updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Mete ajou zòn ki deja egziste yo ak depatman + vil + tan livrezon
UPDATE shipping_zones SET department='Lwès',       city='Pòtoprens',   delivery_days='1-2' WHERE name LIKE '%Port-au-Prince%' OR name LIKE '%Pòtoprens%';
UPDATE shipping_zones SET department='Nò',         city='Okap',        delivery_days='2-3' WHERE name LIKE '%Cap-Haï%' OR name LIKE '%Okap%';
UPDATE shipping_zones SET department='Sid',        city='Okay',        delivery_days='3-4' WHERE name LIKE '%Cayes%' OR name LIKE '%Okay%';
UPDATE shipping_zones SET department='Atibonit',   city='Gonayiv',     delivery_days='2-3' WHERE name LIKE '%Gonaï%' OR name LIKE '%Gonayiv%';
UPDATE shipping_zones SET department='Grand-Ans',  city='Jeremi',      delivery_days='4-5' WHERE name LIKE '%Grand-Anse%' OR name LIKE '%Jérémie%';
UPDATE shipping_zones SET department='Nòdès',      city='Fò Libète',   delivery_days='3-4' WHERE name LIKE '%Nord-Est%' OR name LIKE '%Fort-Libert%';
UPDATE shipping_zones SET department='Sidès',      city='Jakmel',      delivery_days='2-3' WHERE name LIKE '%Jacmel%' OR name LIKE '%Jakmel%';

INSERT IGNORE INTO shipping_zones (name, department, city, price, delivery_days, is_active) VALUES
('Nò-Lwès — Pòdepè',         'Nò-Lwès',   'Pòdepè',    480, '3-4', 1),
('Sant — Ench',               'Sant',      'Ench',       460, '3-4', 1),
('Nipès — Miragwàn',          'Nipès',     'Miragwàn',   520, '4-5', 1);


-- ══════════════════════════════════════════════════════════════
-- MIGRATION v2 FIX — Nouvo kolòn pou HorizonStore sellers
-- Kouri nan phpMyAdmin: chwazi baz done "horizonstore" AVAN
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `sellers`
  ADD COLUMN IF NOT EXISTS `phone_whatsapp`     VARCHAR(25)  DEFAULT NULL AFTER `contact_phone`,
  ADD COLUMN IF NOT EXISTS `phone_natcash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_whatsapp`,
  ADD COLUMN IF NOT EXISTS `phone_moncash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_natcash`,
  ADD COLUMN IF NOT EXISTS `address_city`       VARCHAR(100) DEFAULT NULL AFTER `phone_moncash`,
  ADD COLUMN IF NOT EXISTS `address_area`       VARCHAR(150) DEFAULT NULL AFTER `address_city`,
  ADD COLUMN IF NOT EXISTS `social_facebook`    VARCHAR(255) DEFAULT NULL AFTER `address_area`,
  ADD COLUMN IF NOT EXISTS `social_instagram`   VARCHAR(255) DEFAULT NULL AFTER `social_facebook`,
  ADD COLUMN IF NOT EXISTS `product_category`   VARCHAR(50)  DEFAULT NULL AFTER `social_instagram`,
  ADD COLUMN IF NOT EXISTS `nif_number`         VARCHAR(100) DEFAULT NULL AFTER `product_category`,
  ADD COLUMN IF NOT EXISTS `selfie_doc`         VARCHAR(500) DEFAULT NULL AFTER `nif_number`,
  ADD COLUMN IF NOT EXISTS `delivery_methods`   JSON         DEFAULT NULL AFTER `return_policy`,
  ADD COLUMN IF NOT EXISTS `delivery_zones`     TEXT         DEFAULT NULL AFTER `delivery_methods`,
  ADD COLUMN IF NOT EXISTS `return_policy_code` VARCHAR(50)  DEFAULT NULL AFTER `delivery_zones`,
  ADD COLUMN IF NOT EXISTS `seller_pay_natcash` VARCHAR(25)  DEFAULT NULL AFTER `return_policy_code`,
  ADD COLUMN IF NOT EXISTS `seller_pay_moncash` VARCHAR(25)  DEFAULT NULL AFTER `seller_pay_natcash`,
  ADD COLUMN IF NOT EXISTS `work_hours`         VARCHAR(255) DEFAULT NULL AFTER `seller_pay_moncash`;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS moncash_phone    VARCHAR(20)  DEFAULT NULL
      COMMENT 'Nimewo MonCash kliyan an (ex: 50947619503)',
  ADD COLUMN IF NOT EXISTS moncash_transaction_id VARCHAR(100) DEFAULT NULL
      COMMENT 'ID tranzaksyon MonCash apre peman';

-- ============================================================
-- HorizonShop — Migration v3
-- Preferans Kont Pòtfèy Vandè (HTG / USD)
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- Ajoute kolòn preferans kont nan tablo wallets
ALTER TABLE wallets
  ADD COLUMN IF NOT EXISTS account_htg_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS account_usd_enabled  TINYINT(1) DEFAULT 1,
  ADD COLUMN IF NOT EXISTS accounts_configured  TINYINT(1) DEFAULT 0;

-- Vandè ki deja gen pòtfèy: mak yo kòm konfigire (ak tou de kont aktif)
UPDATE wallets SET accounts_configured = 1 WHERE balance_htg > 0 OR balance_usd > 0;

-- ============================================================
-- ✅ Migration v3 terminé!
-- ============================================================


-- =============================================
-- Migration: Tradiksyon Kategori yo
-- Ajoute kolonn lang nan tablo categories
-- Kouri sa yon sèl fwa nan phpMyAdmin oswa MySQL
-- =============================================

-- Etap 1: Ajoute 4 kolonn tradiksyon
ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS name_ht VARCHAR(255) DEFAULT NULL COMMENT 'Kreyòl',
    ADD COLUMN IF NOT EXISTS name_en VARCHAR(255) DEFAULT NULL COMMENT 'English',
    ADD COLUMN IF NOT EXISTS name_fr VARCHAR(255) DEFAULT NULL COMMENT 'Français',
    ADD COLUMN IF NOT EXISTS name_es VARCHAR(255) DEFAULT NULL COMMENT 'Español';

-- Etap 2: Sèvi ak non aktyèl la kòm tradiksyon Fransè pa defaut
UPDATE categories SET name_fr = name WHERE name_fr IS NULL;

-- Etap 3: Tradui kategori ki baze sou slug yo
UPDATE categories SET
    name_ht = 'Rad ak Abiman',   name_en = 'Fashion & Clothing',  name_es = 'Moda y Ropa'
WHERE slug = 'mode-vetements';

UPDATE categories SET
    name_ht = 'Elektwonik',      name_en = 'Electronics',          name_es = 'Electrónica'
WHERE slug = 'electronique';

UPDATE categories SET
    name_ht = 'Kay ak Jaden',    name_en = 'Home & Garden',        name_es = 'Hogar y Jardín'
WHERE slug = 'maison-jardin';

UPDATE categories SET
    name_ht = 'Bote ak Sante',   name_en = 'Beauty & Health',      name_es = 'Belleza y Salud'
WHERE slug = 'beaute-sante';

UPDATE categories SET
    name_ht = 'Espò ak Lwasin',  name_en = 'Sports & Leisure',     name_es = 'Deportes y Ocio'
WHERE slug = 'sport-loisirs';

UPDATE categories SET
    name_ht = 'Manje ak Bwason', name_en = 'Food & Grocery',       name_es = 'Alimentación'
WHERE slug = 'alimentation';

UPDATE categories SET
    name_ht = 'Jwèt ak Timoun',  name_en = 'Toys & Kids',          name_es = 'Juguetes y Niños'
WHERE slug = 'jouets-enfants';

UPDATE categories SET
    name_ht = 'Liv ak Kilti',    name_en = 'Books & Culture',      name_es = 'Libros y Cultura'
WHERE slug = 'livres-culture';

UPDATE categories SET
    name_ht = 'Akseswa',         name_en = 'Accessories',          name_es = 'Accesorios'
WHERE slug = 'accessoires';

UPDATE categories SET
    name_ht = 'Soulye',          name_en = 'Shoes',                name_es = 'Zapatos'
WHERE slug = 'chaussures';

UPDATE categories SET
    name_ht = 'Bijou',           name_en = 'Jewelry',              name_es = 'Joyería'
WHERE slug = 'bijoux';

UPDATE categories SET
    name_ht = 'Machin ak Moto',  name_en = 'Cars & Motorcycles',   name_es = 'Autos y Motos'
WHERE slug = 'auto-moto';

-- Etap 4: Pou tout kategori ki pa gen tradiksyon ankò, sèvi ak non fransè a
UPDATE categories SET name_ht = name WHERE name_ht IS NULL;
UPDATE categories SET name_en = name WHERE name_en IS NULL;
UPDATE categories SET name_es = name WHERE name_es IS NULL;



-- 1. Ajoute order_number nan orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS order_number VARCHAR(30) NULL AFTER id,
  ADD COLUMN IF NOT EXISTS subtotal     DECIMAL(10,2) DEFAULT 0 AFTER total;

-- 2. Ajoute size ak color nan order_items
ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS size  VARCHAR(50) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS color VARCHAR(50) DEFAULT NULL AFTER size;

-- 3. Index inik sou order_number
ALTER TABLE orders
  ADD UNIQUE INDEX IF NOT EXISTS idx_order_number (order_number);

CREATE TABLE IF NOT EXISTS order_messages (
    id          VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    order_id    VARCHAR(36)  NOT NULL,
    sender_id   VARCHAR(36)  NOT NULL,
    sender_type ENUM('seller','admin') NOT NULL,
    message     TEXT NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)  REFERENCES orders(id)  ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id)   ON DELETE CASCADE,
    INDEX idx_order   (order_id),
    INDEX idx_unread  (order_id, is_read, sender_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Tab 1: seller_documents
CREATE TABLE IF NOT EXISTS seller_documents (
    id        VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    seller_id VARCHAR(36)  NOT NULL,
    doc_type  VARCHAR(100),
    file_url  VARCHAR(500),
    status    ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 2: seller_messages
CREATE TABLE IF NOT EXISTS seller_messages (
    id        VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    seller_id VARCHAR(36)  NOT NULL,
    sender_id VARCHAR(36)  DEFAULT NULL,
    subject   VARCHAR(255),
    body      TEXT,
    is_read   TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tab 3: pending_registrations
CREATE TABLE IF NOT EXISTS pending_registrations (
    id         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    email      VARCHAR(255) NOT NULL,
    token      VARCHAR(100),
    data       TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS status ENUM('PENDING','APPROVED','REJECTED')
    DEFAULT 'PENDING'
    NOT NULL
    AFTER comment;

-- 2. Review ki te egziste deja → mete yo APPROVED otomatikman
--    (paske yo te pwobliye avan sistèm modération an)
UPDATE reviews SET status = 'APPROVED' WHERE status = 'PENDING';

-- 3. Ajoute yon kolòn pou kaptire ki admin ki revize review a
ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS reviewed_by VARCHAR(36) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS reviewed_at DATETIME DEFAULT NULL AFTER reviewed_by,
  ADD COLUMN IF NOT EXISTS reject_reason TEXT DEFAULT NULL AFTER reviewed_at;

-- 4. Index pou accélère rechèch pa status
ALTER TABLE reviews
  ADD INDEX IF NOT EXISTS idx_review_status (status),
  ADD INDEX IF NOT EXISTS idx_review_product_status (product_id, status);


-- ============================================================
-- HorizonShop — Migration Konplè v2
-- Ekzekite sa sou phpMyAdmin oswa MySQL
-- ============================================================

-- ── 1. Amelyore tablo users (ban + reaktivasyon) ──────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_banned      TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS ban_reason     TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS ban_until      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS banned_at      DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL;

-- ── 2. Amelyore tablo sellers ─────────────────────────────────
ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS is_blocked     TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS video_url      VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS address        TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS city           VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone          VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS id_photo_url   VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS receipt_url    VARCHAR(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS doc_status     ENUM('PENDING','APPROVED','REJECTED') DEFAULT 'PENDING',
  ADD COLUMN IF NOT EXISTS commission_rate DECIMAL(5,2) DEFAULT 3.00;

-- Mete komisyon a 3% pou tout vandè
UPDATE sellers SET commission_rate = 3.00;

-- ── 3. Amelyore tablo products ────────────────────────────────
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS is_active      TINYINT(1)   DEFAULT 1,
  ADD COLUMN IF NOT EXISTS admin_blocked  TINYINT(1)   DEFAULT 0,
  ADD COLUMN IF NOT EXISTS block_reason   TEXT         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS blocked_at     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS image_positions TEXT        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS views          INT          DEFAULT 0,
  ADD COLUMN IF NOT EXISTS variants       TEXT         DEFAULT NULL; -- JSON

-- ── 4. Tablo istorik bann itilizatè ──────────────────────────
CREATE TABLE IF NOT EXISTS user_ban_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BAN','UNBAN') NOT NULL,
  reason       TEXT,
  ban_until    DATETIME     DEFAULT NULL,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (admin_id) REFERENCES users(id)  ON DELETE CASCADE
);

-- ── 5. Tablo istorik blokaj pwodui ───────────────────────────
CREATE TABLE IF NOT EXISTS product_block_history (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)   REFERENCES users(id)    ON DELETE CASCADE
);

-- ── 6. Tablo mesaj admin → vendeur ────────────────────────────
CREATE TABLE IF NOT EXISTS admin_messages (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  admin_id     VARCHAR(36)  NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
  FOREIGN KEY (admin_id)  REFERENCES users(id)   ON DELETE CASCADE
);

-- ── 7. Tablo pòtfèy (wallet) ──────────────────────────────────
CREATE TABLE IF NOT EXISTS wallets (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  UNIQUE NOT NULL,
  balance_htg  DECIMAL(12,2) DEFAULT 0.00,
  balance_usd  DECIMAL(12,2) DEFAULT 0.00,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_payment_methods (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id      VARCHAR(36)  NOT NULL,
  type         ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','OTHER') NOT NULL,
  label        VARCHAR(255) NOT NULL,        -- "MonCash 509-xxxx"
  account_number VARCHAR(255) NOT NULL,
  currency     ENUM('HTG','USD') DEFAULT 'HTG',
  is_active    TINYINT(1)   DEFAULT 1,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS wallet_transactions (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  user_id         VARCHAR(36)  NOT NULL,
  type            ENUM('CREDIT','DEBIT','COMMISSION','WITHDRAWAL','DEPOSIT') NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) DEFAULT 0.00,   -- 3% sou retrait
  net_amount      DECIMAL(12,2) NOT NULL,
  description     TEXT,
  reference_id    VARCHAR(255) DEFAULT NULL,     -- order_id oswa retrait_id
  status          ENUM('PENDING','COMPLETED','FAILED','CANCELLED') DEFAULT 'PENDING',
  payment_method_id VARCHAR(36) DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)           REFERENCES users(id)                ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id) ON DELETE SET NULL
);

-- ── 10. Demann retrait ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS withdrawal_requests (
  id              VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id       VARCHAR(36)  NOT NULL,
  amount          DECIMAL(12,2) NOT NULL,
  currency        ENUM('HTG','USD') DEFAULT 'HTG',
  fee             DECIMAL(12,2) NOT NULL,       -- 3%
  net_amount      DECIMAL(12,2) NOT NULL,
  payment_method_id VARCHAR(36) NOT NULL,
  status          ENUM('PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED') DEFAULT 'PENDING',
  admin_note      TEXT         DEFAULT NULL,
  processed_at    DATETIME     DEFAULT NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id)         REFERENCES sellers(id)              ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id)
);

-- ── 11. Tablo chat admin-vendeur ──────────────────────────────
CREATE TABLE IF NOT EXISTS seller_chat (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  seller_id    VARCHAR(36)  NOT NULL,
  sender_role  ENUM('ADMIN','SELLER') NOT NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   DEFAULT 0,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- ── 12. Ajoute pòtfèy pou vandè ki deja egziste ──────────────
INSERT IGNORE INTO wallets (id, user_id)
SELECT UUID(), user_id FROM sellers;

-- ── 13. Mete 3% komisyon ─────────────────────────────────────
UPDATE commissions SET rate = 3.00 WHERE rate = 10.00;

-- ── 14. Tablo istorik pwodui bloke (pou admin view) ──────────
CREATE TABLE IF NOT EXISTS blocked_products_log (
  id           VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
  product_id   VARCHAR(36)  NOT NULL,
  product_title VARCHAR(500),
  seller_id    VARCHAR(36),
  admin_id     VARCHAR(36)  NOT NULL,
  action       ENUM('BLOCK','UNBLOCK') NOT NULL,
  reason       TEXT,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

-- ── 15. Kolòn siplemantè pou product_variants ─────────────────
ALTER TABLE product_variants
  ADD COLUMN IF NOT EXISTS make       VARCHAR(100) DEFAULT NULL,  -- Mak (pou moto)
  ADD COLUMN IF NOT EXISTS year       YEAR         DEFAULT NULL,  -- Ane (pou moto)
  ADD COLUMN IF NOT EXISTS condition_ ENUM('NEW','LIKE_NEW','GOOD','FAIR') DEFAULT NULL;



-- 1. Ajoute fraud_score + fraud_flags nan tablo orders
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS fraud_score    TINYINT UNSIGNED DEFAULT 0   COMMENT '0=pwòp, 1-39=fèb, 40-69=modere, 70+=wo',
  ADD COLUMN IF NOT EXISTS fraud_flags    JSON DEFAULT NULL             COMMENT 'JSON array: rezon flags yo',
  ADD COLUMN IF NOT EXISTS fraud_reviewed TINYINT(1) DEFAULT 0         COMMENT '1 = admin te revize',
  ADD COLUMN IF NOT EXISTS fraud_action   ENUM('NONE','FLAGGED','CLEARED','BLOCKED') DEFAULT 'NONE';

-- 2. Tablo alèt fwòd otònom
CREATE TABLE IF NOT EXISTS fraud_alerts (
    id          VARCHAR(36) PRIMARY KEY DEFAULT (UUID()),
    alert_type  ENUM(
                  'FAILED_PAYMENTS',
                  'RAPID_ORDERS',
                  'HIGH_VALUE_NEW_ACCT',
                  'EXCESSIVE_CANCELS',
                  'DUPLICATE_ORDER',
                  'SUSPICIOUS_SCREENSHOT'
                ) NOT NULL,
    severity    ENUM('LOW','MEDIUM','HIGH') DEFAULT 'MEDIUM',
    user_id     VARCHAR(36) NOT NULL,
    order_id    VARCHAR(36) DEFAULT NULL,
    details     TEXT,
    status      ENUM('OPEN','REVIEWED','DISMISSED') DEFAULT 'OPEN',
    reviewed_by VARCHAR(36) DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Index pou vitès rechèch
ALTER TABLE fraud_alerts
  ADD INDEX IF NOT EXISTS idx_fa_status   (status),
  ADD INDEX IF NOT EXISTS idx_fa_user     (user_id),
  ADD INDEX IF NOT EXISTS idx_fa_severity (severity, status);

ALTER TABLE orders
  ADD INDEX IF NOT EXISTS idx_ord_fraud (fraud_action);

ALTER TABLE shipping_zones
  ADD COLUMN IF NOT EXISTS department    VARCHAR(100) DEFAULT NULL  COMMENT 'Depatman (ex: Lwès, Nò...)',
  ADD COLUMN IF NOT EXISTS city          VARCHAR(100) DEFAULT NULL  COMMENT 'Vil/Komin prensipal',
  ADD COLUMN IF NOT EXISTS delivery_days VARCHAR(20)  DEFAULT '3-5' COMMENT 'Tan livrezon (ex: 2-3 jou)',
  ADD COLUMN IF NOT EXISTS updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Mete ajou zòn ki deja egziste yo ak depatman + vil + tan livrezon
UPDATE shipping_zones SET department='Lwès',       city='Pòtoprens',   delivery_days='1-2' WHERE name LIKE '%Port-au-Prince%' OR name LIKE '%Pòtoprens%';
UPDATE shipping_zones SET department='Nò',         city='Okap',        delivery_days='2-3' WHERE name LIKE '%Cap-Haï%' OR name LIKE '%Okap%';
UPDATE shipping_zones SET department='Sid',        city='Okay',        delivery_days='3-4' WHERE name LIKE '%Cayes%' OR name LIKE '%Okay%';
UPDATE shipping_zones SET department='Atibonit',   city='Gonayiv',     delivery_days='2-3' WHERE name LIKE '%Gonaï%' OR name LIKE '%Gonayiv%';
UPDATE shipping_zones SET department='Grand-Ans',  city='Jeremi',      delivery_days='4-5' WHERE name LIKE '%Grand-Anse%' OR name LIKE '%Jérémie%';
UPDATE shipping_zones SET department='Nòdès',      city='Fò Libète',   delivery_days='3-4' WHERE name LIKE '%Nord-Est%' OR name LIKE '%Fort-Libert%';
UPDATE shipping_zones SET department='Sidès',      city='Jakmel',      delivery_days='2-3' WHERE name LIKE '%Jacmel%' OR name LIKE '%Jakmel%';

INSERT IGNORE INTO shipping_zones (name, department, city, price, delivery_days, is_active) VALUES
('Nò-Lwès — Pòdepè',         'Nò-Lwès',   'Pòdepè',    480, '3-4', 1),
('Sant — Ench',               'Sant',      'Ench',       460, '3-4', 1),
('Nipès — Miragwàn',          'Nipès',     'Miragwàn',   520, '4-5', 1);


-- ══════════════════════════════════════════════════════════════
-- MIGRATION v2 FIX — Nouvo kolòn pou HorizonStore sellers
-- Kouri nan phpMyAdmin: chwazi baz done "horizonstore" AVAN
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `sellers`
  ADD COLUMN IF NOT EXISTS `phone_whatsapp`     VARCHAR(25)  DEFAULT NULL AFTER `contact_phone`,
  ADD COLUMN IF NOT EXISTS `phone_natcash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_whatsapp`,
  ADD COLUMN IF NOT EXISTS `phone_moncash`      VARCHAR(25)  DEFAULT NULL AFTER `phone_natcash`,
  ADD COLUMN IF NOT EXISTS `address_city`       VARCHAR(100) DEFAULT NULL AFTER `phone_moncash`,
  ADD COLUMN IF NOT EXISTS `address_area`       VARCHAR(150) DEFAULT NULL AFTER `address_city`,
  ADD COLUMN IF NOT EXISTS `social_facebook`    VARCHAR(255) DEFAULT NULL AFTER `address_area`,
  ADD COLUMN IF NOT EXISTS `social_instagram`   VARCHAR(255) DEFAULT NULL AFTER `social_facebook`,
  ADD COLUMN IF NOT EXISTS `product_category`   VARCHAR(50)  DEFAULT NULL AFTER `social_instagram`,
  ADD COLUMN IF NOT EXISTS `nif_number`         VARCHAR(100) DEFAULT NULL AFTER `product_category`,
  ADD COLUMN IF NOT EXISTS `selfie_doc`         VARCHAR(500) DEFAULT NULL AFTER `nif_number`,
  ADD COLUMN IF NOT EXISTS `delivery_methods`   JSON         DEFAULT NULL AFTER `return_policy`,
  ADD COLUMN IF NOT EXISTS `delivery_zones`     TEXT         DEFAULT NULL AFTER `delivery_methods`,
  ADD COLUMN IF NOT EXISTS `return_policy_code` VARCHAR(50)  DEFAULT NULL AFTER `delivery_zones`,
  ADD COLUMN IF NOT EXISTS `seller_pay_natcash` VARCHAR(25)  DEFAULT NULL AFTER `return_policy_code`,
  ADD COLUMN IF NOT EXISTS `seller_pay_moncash` VARCHAR(25)  DEFAULT NULL AFTER `seller_pay_natcash`,
  ADD COLUMN IF NOT EXISTS `work_hours`         VARCHAR(255) DEFAULT NULL AFTER `seller_pay_moncash`;

  -- ══════════════════════════════════════════════════════
--  HorizonStore — Mirgasyon: ajoute moncash_phone
--  Kouri yon sèl fwa nan BD ou a
-- ══════════════════════════════════════════════════════

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS moncash_phone    VARCHAR(20)  DEFAULT NULL
      COMMENT 'Nimewo MonCash kliyan an (ex: 50947619503)',
  ADD COLUMN IF NOT EXISTS moncash_transaction_id VARCHAR(100) DEFAULT NULL
      COMMENT 'ID tranzaksyon MonCash apre peman';

-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Migration: Adrese livrezon konplè
--  Ajoute champ ki manke nan tablo addresses
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `addresses`
  ADD COLUMN IF NOT EXISTS `street`          VARCHAR(255) DEFAULT NULL COMMENT 'Non lari a' AFTER `address`,
  ADD COLUMN IF NOT EXISTS `house_number`    VARCHAR(50)  DEFAULT NULL COMMENT 'Nimewo kay' AFTER `street`,
  ADD COLUMN IF NOT EXISTS `quarter`         VARCHAR(150) DEFAULT NULL COMMENT 'Katye / Seksyon' AFTER `house_number`,
  ADD COLUMN IF NOT EXISTS `phone_call`      VARCHAR(25)  DEFAULT NULL COMMENT 'Nimewo pou apel normal' AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `phone_whatsapp`  VARCHAR(25)  DEFAULT NULL COMMENT 'Nimewo WhatsApp' AFTER `phone_call`,
  ADD COLUMN IF NOT EXISTS `id_full_name`    VARCHAR(255) DEFAULT NULL COMMENT 'Non konplè sou pyès idantite' AFTER `full_name`,
  ADD COLUMN IF NOT EXISTS `notes`           TEXT         DEFAULT NULL COMMENT 'Nòt livrezon (landmark, enstriksyon)' AFTER `phone_whatsapp`;

-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Wallet Migration
--  Kouri fichye sa yon sèl fwa nan phpMyAdmin oswa terminal
--  Ajoute 4 tablo ki manke pou pòtfèy vandè yo
-- ══════════════════════════════════════════════════════════════

USE horizonstore;

-- ── 1. Pòtfèy (balans chak itilizatè) ────────────────────────
CREATE TABLE IF NOT EXISTS wallets (
    id              VARCHAR(36)    PRIMARY KEY DEFAULT (UUID()),
    user_id         VARCHAR(36)    NOT NULL UNIQUE,
    balance_htg     DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    balance_usd     DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    total_earned_htg DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_earned_usd DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ── 2. Metòd peman vandè (MonCash, NatCash, Bank...) ─────────
CREATE TABLE IF NOT EXISTS wallet_payment_methods (
    id             VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    user_id        VARCHAR(36)  NOT NULL,
    type           VARCHAR(50)  NOT NULL,           -- MONCASH, NATCASH, BANK_HAITI...
    label          VARCHAR(255) NOT NULL,           -- Non pèsonèl (ex: MonCash Brenevil)
    account_number VARCHAR(255) NOT NULL,           -- Nimewo kont / telefòn
    currency       VARCHAR(5)   NOT NULL DEFAULT 'HTG',
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ── 3. Demann retrait ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS withdrawal_requests (
    id                VARCHAR(36)   PRIMARY KEY DEFAULT (UUID()),
    seller_id         VARCHAR(36)   NOT NULL,
    amount            DECIMAL(12,2) NOT NULL,
    currency          VARCHAR(5)    NOT NULL DEFAULT 'HTG',
    fee               DECIMAL(12,2) NOT NULL DEFAULT 0.00,   -- Frè 3%
    net_amount        DECIMAL(12,2) NOT NULL,                -- Montant vandè ap resevwa
    payment_method_id VARCHAR(36)   DEFAULT NULL,
    status            ENUM('PENDING','APPROVED','REJECTED')  NOT NULL DEFAULT 'PENDING',
    admin_note        TEXT          DEFAULT NULL,
    processed_at      DATETIME      DEFAULT NULL,
    created_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (seller_id)         REFERENCES sellers(id) ON DELETE CASCADE,
    FOREIGN KEY (payment_method_id) REFERENCES wallet_payment_methods(id) ON DELETE SET NULL
);

-- ── 4. Istorik tranzaksyon (kredit/debi) ─────────────────────
CREATE TABLE IF NOT EXISTS wallet_transactions (
    id                VARCHAR(36)   PRIMARY KEY DEFAULT (UUID()),
    user_id           VARCHAR(36)   NOT NULL,
    type              ENUM('CREDIT','DEBIT') NOT NULL,
    amount            DECIMAL(12,2) NOT NULL,
    currency          VARCHAR(5)    NOT NULL DEFAULT 'HTG',
    description       VARCHAR(500)  DEFAULT NULL,
    reference_id      VARCHAR(36)   DEFAULT NULL,   -- ID kòmand oswa retrait lye
    payment_method_id VARCHAR(36)   DEFAULT NULL,
    status            ENUM('PENDING','COMPLETED','FAILED') NOT NULL DEFAULT 'COMPLETED',
    created_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ══════════════════════════════════════════════
--  HorizonStore — Table Sous Admins
--  Kouri fichye sa nan phpMyAdmin ou MySQL
-- ══════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS `sub_admins` (
    `id`           VARCHAR(36)  NOT NULL PRIMARY KEY,
    `prenom`       VARCHAR(100) NOT NULL DEFAULT '',
    `name`         VARCHAR(100) NOT NULL,
    `email`        VARCHAR(150) NOT NULL UNIQUE,
    `password`     VARCHAR(255) NOT NULL,
    `permissions`  JSON         NOT NULL DEFAULT ('[]'),
    `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
    `created_by`   VARCHAR(36)  DEFAULT NULL,
    `last_login`   DATETIME     DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- Migration: Ajoute kolòn photo nan sub_admins
-- Kouri sa yon sèl fwa nan phpMyAdmin
-- ============================================================

ALTER TABLE `sub_admins`
  ADD COLUMN IF NOT EXISTS `photo` VARCHAR(500) DEFAULT NULL
    COMMENT 'URL foto profil sous admin'
  AFTER `email`;

-- ══════════════════════════════════════════════════════════════
--  MIGRATION : Ajoute kolòn pou foto livrezon nan tablo orders
--  Kouri sèlman yon fwa sou baz done ou a
-- ══════════════════════════════════════════════════════════════

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS delivery_photo  VARCHAR(255) NULL  COMMENT 'Chemen foto livrezon (nan /uploads/deliveries/)' AFTER tracking_number,
  ADD COLUMN IF NOT EXISTS delivered_at    DATETIME     NULL  COMMENT 'Dat ak lè livrezon konfime' AFTER delivery_photo,
  ADD COLUMN IF NOT EXISTS delivered_by    VARCHAR(36)  NULL  COMMENT 'user_id vandè ki konfime livrezon an' AFTER delivered_at;

CREATE INDEX IF NOT EXISTS idx_orders_delivered_at ON orders (delivered_at);
CREATE INDEX IF NOT EXISTS idx_orders_delivered_by ON orders (delivered_by);
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS delivery_photo VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS delivered_at   DATETIME     NULL,
  ADD COLUMN IF NOT EXISTS delivered_by   VARCHAR(36)  NULL;

  -- ══════════════════════════════════════════════════════════════
--  MIGRATION : Ajoute kolòn pou foto livrezon nan tablo orders
--  Kouri sèlman yon fwa sou baz done ou a
-- ══════════════════════════════════════════════════════════════

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS delivery_photo  VARCHAR(255) NULL  COMMENT 'Chemen foto livrezon (nan /uploads/deliveries/)' AFTER tracking_number,
  ADD COLUMN IF NOT EXISTS delivered_at    DATETIME     NULL  COMMENT 'Dat ak lè livrezon konfime' AFTER delivery_photo,
  ADD COLUMN IF NOT EXISTS delivered_by    VARCHAR(36)  NULL  COMMENT 'user_id vandè ki konfime livrezon an' AFTER delivered_at;

-- Indèks pou rechèch rapid
CREATE INDEX IF NOT EXISTS idx_orders_delivered_at ON orders (delivered_at);
CREATE INDEX IF NOT EXISTS idx_orders_delivered_by ON orders (delivered_by);


-- =============================================
-- HorizonStore — Performance Fix (Vèsyon Sekirize)
-- Chak ALTER TABLE separe — si youn echwe, lòt yo ka kontinye
-- =============================================

-- INDEX obligatwa (kolòn sa yo egziste nan tout vèsyon)
ALTER TABLE products ADD INDEX idx_active_blocked (is_active, admin_blocked);
ALTER TABLE products ADD INDEX idx_category (category_id);
ALTER TABLE products ADD INDEX idx_seller (seller_id);
ALTER TABLE products ADD INDEX idx_created_at (created_at);
ALTER TABLE products ADD INDEX idx_price (price);
ALTER TABLE products ADD INDEX idx_listing (is_active, admin_blocked, created_at);

-- INDEX opsyonèl — ajoute SÈLMAN si kolòn nan egziste nan tablo ou a
-- Retire kòmantè (--) devan liy ki koresponn ak kolòn ou genyen

-- ALTER TABLE products ADD INDEX idx_avg_rating (avg_rating);
-- ALTER TABLE products ADD INDEX idx_rating (rating);
-- ALTER TABLE products ADD INDEX idx_sales_count (sales_count);
-- ALTER TABLE products ADD INDEX idx_flash_sale (is_flash_sale, flash_sale_end);
-- ALTER TABLE products ADD INDEX idx_cat_listing (is_active, admin_blocked, category_id, created_at);

-- INDEX pou categories
ALTER TABLE categories ADD INDEX idx_name (name);

-- ============================================================
-- CHEMEN: phpMyAdmin → horizonstore → SQL tab → Ekzekite
-- Vèsyon sa a pa bay erè si index deja egziste
-- ============================================================

-- Products
DROP INDEX IF EXISTS idx_active_blocked  ON products;
DROP INDEX IF EXISTS idx_category        ON products;
DROP INDEX IF EXISTS idx_seller          ON products;
DROP INDEX IF EXISTS idx_created_at      ON products;
DROP INDEX IF EXISTS idx_price           ON products;
DROP INDEX IF EXISTS idx_listing         ON products;
DROP INDEX IF EXISTS idx_cat_listing     ON products;

ALTER TABLE products
  ADD INDEX idx_active_blocked (is_active, admin_blocked),
  ADD INDEX idx_category       (category_id),
  ADD INDEX idx_seller         (seller_id),
  ADD INDEX idx_created_at     (created_at),
  ADD INDEX idx_price          (price),
  ADD INDEX idx_listing        (is_active, admin_blocked, created_at),
  ADD INDEX idx_cat_listing    (is_active, admin_blocked, category_id, created_at);

-- Categories
DROP INDEX IF EXISTS idx_sort ON categories;
ALTER TABLE categories ADD INDEX idx_sort (sort_order);

-- Notifications
DROP INDEX IF EXISTS idx_user_read    ON notifications;
DROP INDEX IF EXISTS idx_notif_created ON notifications;
ALTER TABLE notifications
  ADD INDEX idx_user_read     (user_id, is_read),
  ADD INDEX idx_notif_created (created_at);

-- Verifye
SHOW INDEX FROM products;

-- ============================================================
-- Migration: Ajoute kolòn avatar nan pending_registrations
-- ============================================================

ALTER TABLE `pending_registrations`
  ADD COLUMN IF NOT EXISTS `avatar` VARCHAR(500) DEFAULT NULL
    COMMENT 'URL foto pwofil pandan enskripsyon'
  AFTER `telephone`;

-- =====================================================
-- HorizonStore — Migration pou add_product.php
-- =====================================================
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS condition_label VARCHAR(100) DEFAULT NULL
  COMMENT 'Eta pwodui ann tèks lib (ex: Neuf, Bon Eta, Reconditionné...)';

  -- ================================================================
-- HorizonStore — Migration: Tablo Spésifikasyon Teknik (v2 - fixed)
-- ================================================================

CREATE TABLE IF NOT EXISTS product_specifications (
  id         VARCHAR(36)  NOT NULL,
  product_id VARCHAR(36)  NOT NULL,
  spec_key   VARCHAR(100) NOT NULL,
  spec_value VARCHAR(255) NOT NULL,
  sort_order TINYINT      UNSIGNED DEFAULT 0,
  PRIMARY KEY (id),
  INDEX idx_spec_product (product_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;