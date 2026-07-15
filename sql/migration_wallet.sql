-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Migration Wallet / Retrait Vandè
--  Kouri sa nan phpMyAdmin si tablo wallet yo pa egziste nan BD ou a
-- ══════════════════════════════════════════════════════════════

-- ── 1. wallets ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `wallets` (
  `id`                  VARCHAR(36)    NOT NULL,
  `user_id`             VARCHAR(36)    NOT NULL,
  `balance_htg`         DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
  `balance_usd`         DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
  `account_htg_enabled` TINYINT(1)     DEFAULT 1,
  `account_usd_enabled` TINYINT(1)     DEFAULT 1,
  `accounts_configured` TINYINT(1)     DEFAULT 0,
  `created_at`          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wallet_user` (`user_id`),
  CONSTRAINT `fk_wallet_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. wallet_payment_methods ─────────────────────────────────
CREATE TABLE IF NOT EXISTS `wallet_payment_methods` (
  `id`             VARCHAR(36)   NOT NULL DEFAULT (UUID()),
  `user_id`        VARCHAR(36)   NOT NULL,
  `type`           ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','OTHER') NOT NULL,
  `label`          VARCHAR(255)  NOT NULL,
  `account_number` VARCHAR(255)  NOT NULL,
  `currency`       ENUM('HTG','USD') DEFAULT 'HTG',
  `is_active`      TINYINT(1)    DEFAULT 1,
  `created_at`     TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wpm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. wallet_transactions ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `wallet_transactions` (
  `id`                VARCHAR(36)   NOT NULL DEFAULT (UUID()),
  `user_id`           VARCHAR(36)   NOT NULL,
  `type`              ENUM('CREDIT','DEBIT','COMMISSION','WITHDRAWAL','DEPOSIT') NOT NULL,
  `amount`            DECIMAL(12,2) NOT NULL,
  `currency`          ENUM('HTG','USD') DEFAULT 'HTG',
  `fee`               DECIMAL(12,2) DEFAULT 0.00,
  `net_amount`        DECIMAL(12,2) NOT NULL,
  `description`       TEXT          DEFAULT NULL,
  `reference_id`      VARCHAR(255)  DEFAULT NULL,
  `status`            ENUM('PENDING','COMPLETED','FAILED','CANCELLED') DEFAULT 'PENDING',
  `payment_method_id` VARCHAR(36)   DEFAULT NULL,
  `created_at`        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wt_user`   FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wt_method` FOREIGN KEY (`payment_method_id`) REFERENCES `wallet_payment_methods`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. withdrawal_requests ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `withdrawal_requests` (
  `id`                VARCHAR(36)    NOT NULL DEFAULT (UUID()),
  `seller_id`         VARCHAR(36)    NOT NULL,
  `amount`            DECIMAL(12,2)  NOT NULL,
  `currency`          ENUM('HTG','USD') DEFAULT 'HTG',
  `fee`               DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
  `net_amount`        DECIMAL(12,2)  NOT NULL,
  `payment_method_id` VARCHAR(36)    NOT NULL,
  `status`            ENUM('PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED') DEFAULT 'PENDING',
  `admin_note`        TEXT           DEFAULT NULL,
  `processed_at`      DATETIME       DEFAULT NULL,
  `created_at`        TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wr_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wr_method` FOREIGN KEY (`payment_method_id`) REFERENCES `wallet_payment_methods`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ══════════════════════════════════════════════════════════════
--  FIN MIGRATION — Tablo wallet yo prè!
-- ══════════════════════════════════════════════════════════════

-- ══════════════════════════════════════════════════════════════
--  Ajoute kont platfòm HorizonStore nan wallets
--  (Si li pa egziste deja)
-- ══════════════════════════════════════════════════════════════

-- Asire wallets table accepte user_id ki pa FK (HS platform ID)
-- Si gen constraint FK, retire li pou kolòn user_id pou pèmèt HS ID
ALTER TABLE `wallets` 
  MODIFY COLUMN `user_id` VARCHAR(36) NOT NULL;

-- Insert kont HS platfòm (inyore si deja egziste)
INSERT IGNORE INTO `wallets` (`id`, `user_id`, `balance_htg`, `balance_usd`)
VALUES (UUID(), 'hs-platform-horizonstore-2024', 0.00, 0.00);

-- Ajoute kolòn stripe_customer_id si manke
ALTER TABLE `users` 
  ADD COLUMN IF NOT EXISTS `stripe_customer_id` VARCHAR(255) DEFAULT NULL;


-- Konekte demand retrè yo ak Admin ki trete yo
ALTER TABLE withdrawal_requests
  ADD COLUMN IF NOT EXISTS processed_by VARCHAR(36) DEFAULT NULL COMMENT 'ID admin ki apwouve/rejte retrè a';

-- FK (si li poko egziste) — pa itilize IF NOT EXISTS pou CONSTRAINT paske MySQL pa sipòte l byen,
-- se poutèt sa nou tcheke manyèlman anvan.
SET @fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'withdrawal_requests'
      AND CONSTRAINT_NAME = 'fk_wr_admin'
);
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE withdrawal_requests ADD CONSTRAINT fk_wr_admin FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


ALTER TABLE sellers
  ADD COLUMN IF NOT EXISTS registration_fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER registration_fee_paid,
  ADD COLUMN IF NOT EXISTS has_patent TINYINT(1) NOT NULL DEFAULT 0 AFTER registration_fee_amount;