-- ============================================================
-- HorizonStore — upgrade_patch.sql
-- Kouri fichye SA A YON SÈL FWA sou baz done ki deja ap fonksyone
-- (li ranplase migration_cancel_stock, migration_cartecredit,
--  migration_depot, migration_order_delivery_snapshot,
--  migration_subadmin_connect, appearance/migration_appearance,
--  payment_activate, payment_patch_v2, ak pati "registration_fee"
--  ki te nan migration_wallet.sql men ki pa t rive nan baz done a)
-- Tout deklarasyon idempotan (san danje si ou kouri l 2 fwa)
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ── 1. orders: anilasyon + snapshot livrezon ────────────────
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `cancelled_at`     DATETIME     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `cancel_reason`    VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_full_name`   VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_id_name`     VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_phone`       VARCHAR(30)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_phone_call`  VARCHAR(25)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_whatsapp`    VARCHAR(25)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_address`     VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_street`      VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_house_no`    VARCHAR(50)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_quarter`     VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_city`        VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_department`  VARCHAR(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ship_notes`       TEXT         DEFAULT NULL;

-- Backfill snapshot pou kòmand ki deja gen yon address_id valid
UPDATE `orders` o
JOIN `addresses` a ON a.id = o.address_id
SET
  o.ship_full_name  = a.full_name,
  o.ship_id_name    = a.id_full_name,
  o.ship_phone      = a.phone,
  o.ship_phone_call = a.phone_call,
  o.ship_whatsapp   = a.phone_whatsapp,
  o.ship_address    = a.address,
  o.ship_street     = a.street,
  o.ship_house_no   = a.house_number,
  o.ship_quarter    = a.quarter,
  o.ship_city       = a.city,
  o.ship_department = a.department,
  o.ship_notes      = a.notes
WHERE o.ship_full_name IS NULL;

-- Ajoute statu CANCELLED nan payment_status (si li poko la)
ALTER TABLE `orders`
  MODIFY COLUMN `payment_status`
  ENUM('PENDING','PAID','PENDING_MC','PENDING_NC','PENDING_STR','FAILED','REFUNDED','CANCELLED')
  NOT NULL DEFAULT 'PENDING';

-- ── 2. sellers: Stripe Connect + frè enskripsyon ────────────
ALTER TABLE `sellers`
  ADD COLUMN IF NOT EXISTS `stripe_connect_id`       VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `stripe_connect_status`   ENUM('NONE','ONBOARDING','ACTIVE','RESTRICTED') NOT NULL DEFAULT 'NONE',
  ADD COLUMN IF NOT EXISTS `registration_fee_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `has_patent`              TINYINT(1) NOT NULL DEFAULT 0;

-- ── 3. wallet_payment_methods: ajoute STRIPE_CONNECT nan enum type ──
ALTER TABLE `wallet_payment_methods`
  MODIFY COLUMN `type`
  ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','STRIPE_CONNECT','OTHER')
  NOT NULL;

-- ── 4. withdrawal_requests: référans transfè Stripe ─────────
ALTER TABLE `withdrawal_requests`
  ADD COLUMN IF NOT EXISTS `stripe_transfer_id` VARCHAR(255) DEFAULT NULL;

-- ── 5. deposit_requests (tab antye, si li poko egziste) ─────
CREATE TABLE IF NOT EXISTS `deposit_requests` (
  `id`              VARCHAR(36)    NOT NULL DEFAULT (UUID()),
  `seller_id`       VARCHAR(36)    NOT NULL,
  `amount`          DECIMAL(12,2)  NOT NULL,
  `currency`        ENUM('HTG','USD') DEFAULT 'HTG',
  `payment_method`  VARCHAR(50)    NOT NULL COMMENT 'MONCASH, NATCASH, BANK, etc.',
  `reference`       VARCHAR(255)   NOT NULL COMMENT 'Nimewo tranzaksyon / screenshot ref',
  `screenshot_url`  VARCHAR(500)   DEFAULT NULL,
  `note`            TEXT           DEFAULT NULL,
  `status`          ENUM('PENDING','APPROVED','REJECTED') DEFAULT 'PENDING',
  `admin_note`      TEXT           DEFAULT NULL,
  `processed_by`    VARCHAR(36)    DEFAULT NULL,
  `processed_at`    DATETIME       DEFAULT NULL,
  `created_at`      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dr_seller`  (`seller_id`),
  KEY `idx_dr_status`  (`status`),
  CONSTRAINT `fk_dr_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6. admin_logs: idantifye si aksyon soti nan sub-admin ───
ALTER TABLE `admin_logs`
  ADD COLUMN IF NOT EXISTS `actor_type` ENUM('ADMIN','SUB_ADMIN') NOT NULL DEFAULT 'ADMIN',
  ADD COLUMN IF NOT EXISTS `actor_name` VARCHAR(150) DEFAULT NULL;

-- ── 7. support_tickets: kolòn + endèks (si yo poko la) ──────
ALTER TABLE `support_tickets`
  ADD COLUMN IF NOT EXISTS `phone`        VARCHAR(50)  DEFAULT NULL AFTER `email`,
  ADD COLUMN IF NOT EXISTS `user_id`      VARCHAR(36)  DEFAULT NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `is_read`      TINYINT(1)   NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `admin_reply`  TEXT         DEFAULT NULL AFTER `is_read`,
  ADD COLUMN IF NOT EXISTS `replied_at`   DATETIME     DEFAULT NULL AFTER `admin_reply`;

ALTER TABLE `support_tickets`
  ADD INDEX IF NOT EXISTS `idx_st_status` (`status`),
  ADD INDEX IF NOT EXISTS `idx_st_isread` (`is_read`),
  ADD INDEX IF NOT EXISTS `idx_st_userid` (`user_id`);

-- ── 8. site_appearance (tab antye, si li poko egziste) ──────
CREATE TABLE IF NOT EXISTS `site_appearance` (
  `id` INT NOT NULL,
  `brand_dark` VARCHAR(7) NOT NULL DEFAULT '#0f172a',
  `brand_light` VARCHAR(7) NOT NULL DEFAULT '#2563eb',
  `updated_by` VARCHAR(64) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `site_appearance` (`id`, `brand_dark`, `brand_light`)
VALUES (1, '#0f172a', '#2563eb')
ON DUPLICATE KEY UPDATE id = id;

-- ── 9. payment_settings: aktive/korije done ──────────────────
INSERT INTO `payment_settings`
    (`id`,`label`,`description`,`icon`,`type`,`currency`,
     `requires_screenshot`,`is_active`,`sort_order`,`api_key`,`api_secret`,`api_mode`)
VALUES (
    'NATCASH_API','🟠 NatCash','Pèman otomatik via pòtal NatCash (Natcom)','🟠','api','HTG',
    0, 1, 3,
    '{"partnerCode":"","functionCode":"","username":"","privateKey":""}','','sandbox'
)
ON DUPLICATE KEY UPDATE `is_active` = 1;

UPDATE `payment_settings` SET `sort_order`=1 WHERE `id`='MONCASH_API';
UPDATE `payment_settings` SET `sort_order`=2 WHERE `id`='MONCASH';
UPDATE `payment_settings` SET `sort_order`=3 WHERE `id`='NATCASH_API';
UPDATE `payment_settings` SET `sort_order`=4 WHERE `id`='NATCASH';
UPDATE `payment_settings` SET `sort_order`=6 WHERE `id`='LAJAN_KAY';
UPDATE `payment_settings` SET `sort_order`=7 WHERE `id`='VIREMENT';
-- NB: STRIPE pa aktive otomatikman isit — aktive l apa lè kle API Stripe yo pare.

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- FINI — Baz done ou kounye a gen tout dènye chanjman yo.
-- ============================================================
