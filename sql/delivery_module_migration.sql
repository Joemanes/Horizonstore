-- =====================================================================
-- MIGRATION: Modil Livrezon (Delivery Agents + Zones + Prèv Livrezon)
-- Egzekite fichye sa a apre master_schema.sql
-- =====================================================================

-- ── 1. Zòn kote yon vandè ka fè livrezon ──────────────────────────────
CREATE TABLE IF NOT EXISTS `seller_delivery_zones` (
  `id` VARCHAR(36) NOT NULL,
  `seller_id` VARCHAR(36) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `delivery_fee` DECIMAL(10,2) DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sdz_seller` (`seller_id`),
  CONSTRAINT `fk_sdz_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. Ajan Livrezon (Agent Livraison_HS) ─────────────────────────────
CREATE TABLE IF NOT EXISTS `delivery_agents` (
  `id` VARCHAR(36) NOT NULL,
  `seller_id` VARCHAR(36) NOT NULL,
  `first_name` VARCHAR(100) NOT NULL,
  `last_name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `whatsapp` VARCHAR(30) DEFAULT NULL,
  `vehicle_type` VARCHAR(50) DEFAULT NULL,
  `vehicle_plate` VARCHAR(50) DEFAULT NULL,
  `id_card_photo` VARCHAR(255) DEFAULT NULL,
  `agent_code` VARCHAR(20) DEFAULT NULL,
  `password` VARCHAR(255) DEFAULT NULL,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
  `zone_ids` TEXT DEFAULT NULL COMMENT 'JSON array — id zòn seller_delivery_zones ajan an kouvri',
  `status` ENUM('PENDING','APPROVED','REJECTED','SUSPENDED') NOT NULL DEFAULT 'PENDING',
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `approved_by` VARCHAR(36) DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_da_code` (`agent_code`),
  KEY `idx_da_seller` (`seller_id`),
  KEY `idx_da_status` (`status`),
  CONSTRAINT `fk_da_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. Asiyasyon Livrezon + Prèv Livrezon (pou chak (kòmand, vandè)) ──
CREATE TABLE IF NOT EXISTS `order_deliveries` (
  `id` VARCHAR(36) NOT NULL,
  `order_id` VARCHAR(36) NOT NULL,
  `seller_id` VARCHAR(36) NOT NULL,
  `agent_id` VARCHAR(36) DEFAULT NULL,
  `zone_id` VARCHAR(36) DEFAULT NULL,
  `status` ENUM('UNASSIGNED','ASSIGNED','IN_TRANSIT','DELIVERED','FAILED') NOT NULL DEFAULT 'UNASSIGNED',
  `vehicle_plate` VARCHAR(50) DEFAULT NULL,
  `agent_id_card_photo` VARCHAR(255) DEFAULT NULL COMMENT 'Foto kat idantite ajan an nan moman livrezon an',
  `product_in_hand_photo` VARCHAR(255) DEFAULT NULL COMMENT 'Foto pwodui a nan men ajan an',
  `client_id_card_photo` VARCHAR(255) DEFAULT NULL COMMENT 'Foto kat idantite kliyan an',
  `client_signature` MEDIUMTEXT DEFAULT NULL COMMENT 'Siyati elektwonik kliyan an (base64 PNG)',
  `client_name_confirmed` VARCHAR(150) DEFAULT NULL,
  `failure_reason` VARCHAR(255) DEFAULT NULL,
  `assigned_at` DATETIME DEFAULT NULL,
  `delivered_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_od_order_seller` (`order_id`,`seller_id`),
  KEY `idx_od_agent` (`agent_id`),
  KEY `idx_od_seller` (`seller_id`),
  KEY `idx_od_status` (`status`),
  CONSTRAINT `fk_od_order`  FOREIGN KEY (`order_id`)  REFERENCES `orders`(`id`)  ON DELETE CASCADE,
  CONSTRAINT `fk_od_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_od_agent`  FOREIGN KEY (`agent_id`)  REFERENCES `delivery_agents`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_od_zone`   FOREIGN KEY (`zone_id`)   REFERENCES `seller_delivery_zones`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
