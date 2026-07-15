-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Migration: Sistèm Dépôt Vandè
--  Kouri yon sèl fwa sou baz de done ou a
-- ══════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS `deposit_requests` (
  `id`              VARCHAR(36)    NOT NULL DEFAULT (UUID()),
  `seller_id`       VARCHAR(36)    NOT NULL,
  `amount`          DECIMAL(12,2)  NOT NULL,
  `currency`        ENUM('HTG','USD') DEFAULT 'HTG',
  `payment_method`  VARCHAR(50)    NOT NULL COMMENT 'MONCASH, NATCASH, BANK, etc.',
  `reference`       VARCHAR(255)   NOT NULL COMMENT 'Nimewo tranzaksyon / screenshot ref',
  `screenshot_url`  VARCHAR(500)   DEFAULT NULL COMMENT 'Wout imaj prèv pèman',
  `note`            TEXT           DEFAULT NULL COMMENT 'Nòt vandè',
  `status`          ENUM('PENDING','APPROVED','REJECTED') DEFAULT 'PENDING',
  `admin_note`      TEXT           DEFAULT NULL,
  `processed_by`    VARCHAR(36)    DEFAULT NULL COMMENT 'ID admin ki trete',
  `processed_at`    DATETIME       DEFAULT NULL,
  `created_at`      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dr_seller`  (`seller_id`),
  KEY `idx_dr_status`  (`status`),
  CONSTRAINT `fk_dr_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
