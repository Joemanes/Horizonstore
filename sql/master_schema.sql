-- ============================================================
-- HorizonStore — Schema konplè + done reyèl (rebati pa Claude)
-- Sòti nan analiz kòd PHP la + export JSON phpMyAdmin done reyèl
-- Ekzekite NAN TAB 'SQL' phpMyAdmin sou yon baz done VID
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

-- ── 1. users ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id` VARCHAR(36) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `prenom` VARCHAR(100) DEFAULT NULL,
  `sexe` VARCHAR(20) DEFAULT NULL,
  `date_naissance` DATE DEFAULT NULL,
  `pays` VARCHAR(100) DEFAULT NULL,
  `vil` VARCHAR(100) DEFAULT NULL,
  `telephone` VARCHAR(30) DEFAULT NULL,
  `role` ENUM('CUSTOMER','SELLER','ADMIN','USER') NOT NULL DEFAULT 'CUSTOMER',
  `avatar` VARCHAR(500) DEFAULT NULL,
  `avatar_changed` TINYINT(1) NOT NULL DEFAULT 0,
  `profile_edits` INT NOT NULL DEFAULT 0,
  `oauth_provider` VARCHAR(20) DEFAULT 'local',
  `oauth_id` VARCHAR(190) DEFAULT NULL,
  `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `verify_code` VARCHAR(10) DEFAULT NULL,
  `verify_code_expires` DATETIME DEFAULT NULL,
  `is_banned` TINYINT(1) NOT NULL DEFAULT 0,
  `ban_reason` VARCHAR(255) DEFAULT NULL,
  `ban_until` DATETIME DEFAULT NULL,
  `banned_at` DATETIME DEFAULT NULL,
  `total_items_purchased` INT NOT NULL DEFAULT 0,
  `coupon_earned` INT NOT NULL DEFAULT 0,
  `created_by` VARCHAR(36) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `loyalty_points_balance` INT DEFAULT 0,
  `loyalty_level` ENUM('BRONZE','SILVER','GOLD','PLATINUM') DEFAULT 'BRONZE',
  `whatsapp_number` VARCHAR(25) DEFAULT NULL,
  `referral_code` VARCHAR(12) DEFAULT NULL,
  `referred_by` VARCHAR(36) DEFAULT NULL,
  `last_login` DATETIME DEFAULT NULL,
  `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `two_factor_secret` VARCHAR(64) DEFAULT NULL,
  `notification_prefs` TEXT DEFAULT NULL,
  `stripe_customer_id` VARCHAR(64) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_email` (`email`),
  KEY `idx_user_ref` (`referral_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `users` (4 liy)
INSERT INTO `users` (`id`, `email`, `password`, `name`, `prenom`, `sexe`, `date_naissance`, `pays`, `vil`, `telephone`, `role`, `avatar`, `avatar_changed`, `profile_edits`, `oauth_provider`, `oauth_id`, `email_verified`, `verify_code`, `verify_code_expires`, `is_banned`, `ban_reason`, `total_items_purchased`, `coupon_earned`, `created_by`, `created_at`, `updated_at`, `ban_until`, `banned_at`, `phone`, `address`) VALUES
('864c7646-fd35-4a37-9734-cef99b7ff6a1', 'limanes@gmail.com', '$2y$10$NIhjTeHotOSx36grGn0hFuC.4fUX6xcsvQsWHVD14z5/LRiI3vVG2', 'Joemanes', 'joseph', NULL, '2001-06-04', 'Ayiti', 'port au prince', '+50955295371', 'CUSTOMER', 'http://localhost/horizonstore/uploads/img_6a17ba81b57ff.jpeg', '0', '1', 'local', NULL, '1', '934552', '2026-05-25 00:42:17', '0', NULL, '5', '0', NULL, '2026-05-23 14:01:35', '2026-05-27 23:46:09', NULL, NULL, NULL, NULL),
('admin-limanes-001', 'Joemaneshoriz@gmail.com', '$2b$12$qM1Uwh2egkwviuXEnSzhVe3vJUpO3PIihe1SfApzGdK2mTa9BUB1K', 'Brenevil', 'Limanes', NULL, NULL, 'Ayiti', NULL, NULL, 'ADMIN', 'http://localhost/horizonstore/uploads/avatars/avatar_6a1611713e474.png', '0', '0', 'local', NULL, '1', NULL, NULL, '0', NULL, '1', '0', NULL, '2026-05-19 19:26:20', '2026-05-26 17:32:43', NULL, NULL, NULL, NULL),
('eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'nehemie@gmail.com', '$2y$10$mYXwyWuR2Q1W0f9htNQ/PO4nGh3LDeVRAHG6C9ZrNQLPjcb2UasQ2', 'Rodemirelyne', 'Nehemie', NULL, NULL, 'Ayiti', 'port au prince', '50937670689', 'SELLER', 'http://localhost/horizonstore/uploads/img_6a164e3376b55.jpeg', '0', '3', 'local', NULL, '1', '6aee49', '2026-05-25 09:19:35', '0', NULL, '2', '0', 'admin-limanes-001', '2026-05-19 21:28:37', '2026-05-26 22:00:15', NULL, NULL, NULL, NULL),
('f31d3441-ee3c-4419-b551-83ea715fc410', 'brenevilmanou@gmail.com', '$2y$10$DYmqR92G/LZN5LuYL3dBQerXpPO.fZE/Hzv4l.8Gr2CG9n6z.L1wu', 'Antoine', 'Rubens', 'Gason', '2003-01-01', 'Haiti', 'Hinche', '+50948619505', 'CUSTOMER', NULL, '0', '0', 'local', NULL, '1', NULL, NULL, '0', NULL, '0', '0', NULL, '2026-05-26 23:37:33', '2026-05-26 23:37:33', NULL, NULL, NULL, NULL);

-- ── 2. categories ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `icon` VARCHAR(20) DEFAULT NULL,
  `parent_id` INT DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `sort_order` SMALLINT DEFAULT 0,
  `name_ht` VARCHAR(100) DEFAULT NULL,
  `name_en` VARCHAR(100) DEFAULT NULL,
  `name_fr` VARCHAR(100) DEFAULT NULL,
  `name_es` VARCHAR(100) DEFAULT NULL,
  `meta_desc` VARCHAR(300) DEFAULT NULL,
  `banner_url` VARCHAR(500) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_slug` (`slug`),
  KEY `idx_name` (`name`),
  KEY `idx_parent` (`parent_id`),
  CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `categories` (13 liy)
INSERT INTO `categories` (`id`, `name`, `slug`, `icon`, `parent_id`, `image`, `sort_order`, `name_ht`, `name_en`, `name_fr`, `name_es`) VALUES
('1', 'Mode & Vêtements', 'mode-vetements', '👗', NULL, NULL, '1', 'Rad ak Abiman', 'Fashion & Clothing', 'Mode & Vêtements', 'Moda y Ropa'),
('2', 'Électronique', 'electronique', '📱', NULL, NULL, '2', 'Elektwonik', 'Electronics', 'Électronique', 'Electrónica'),
('3', 'Maison & Jardin', 'maison-jardin', '🏡', NULL, NULL, '3', 'Kay ak Jaden', 'Home & Garden', 'Maison & Jardin', 'Hogar y Jardín'),
('4', 'Beauté & Santé', 'beaute-sante', '💄', NULL, NULL, '4', 'Bote ak Sante', 'Beauty & Health', 'Beauté & Santé', 'Belleza y Salud'),
('5', 'Sport & Loisirs', 'sport-loisirs', '⚽', NULL, NULL, '5', 'Espò ak Lwasin', 'Sports & Leisure', 'Sport & Loisirs', 'Deportes y Ocio'),
('6', 'Alimentation', 'alimentation', '🍎', NULL, NULL, '6', 'Manje ak Bwason', 'Food & Grocery', 'Alimentation', 'Alimentación'),
('7', 'Jouets & Enfants', 'jouets-enfants', '🧸', NULL, NULL, '7', 'Jwèt ak Timoun', 'Toys & Kids', 'Jouets & Enfants', 'Juguetes y Niños'),
('8', 'Livres & Culture', 'livres-culture', '📚', NULL, NULL, '8', 'Liv ak Kilti', 'Books & Culture', 'Livres & Culture', 'Libros y Cultura'),
('9', 'Accessoires', 'accessoires', '👜', NULL, NULL, '9', 'Akseswa', 'Accessories', 'Accessoires', 'Accesorios'),
('10', 'Soulye & Chaussures', 'chaussures', '👟', NULL, NULL, '10', 'Soulye', 'Shoes', 'Soulye & Chaussures', 'Zapatos'),
('11', 'Bijoux', 'bijoux', '💍', NULL, NULL, '11', 'Bijou', 'Jewelry', 'Bijoux', 'Joyería'),
('12', 'Auto & Moto', 'auto-moto', '🚗', NULL, NULL, '12', 'Machin ak Moto', 'Cars & Motorcycles', 'Auto & Moto', 'Autos y Motos'),
('13', 'enfants vettement', 'enfants-vettement', '👗', NULL, NULL, '2', NULL, NULL, NULL, NULL);

ALTER TABLE `categories` AUTO_INCREMENT = 14;

-- ── 3. sellers ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `sellers` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `store_name` VARCHAR(150) NOT NULL,
  `store_logo` VARCHAR(255) DEFAULT NULL,
  `store_banner` VARCHAR(255) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `business_video` VARCHAR(255) DEFAULT NULL,
  `return_policy` TEXT DEFAULT NULL,
  `delivery_methods` VARCHAR(255) DEFAULT NULL,
  `delivery_zones` TEXT DEFAULT NULL,
  `return_policy_code` VARCHAR(50) DEFAULT NULL,
  `seller_pay_natcash` VARCHAR(30) DEFAULT NULL,
  `seller_pay_moncash` VARCHAR(30) DEFAULT NULL,
  `work_hours` VARCHAR(100) DEFAULT NULL,
  `contact_email` VARCHAR(190) DEFAULT NULL,
  `contact_phone` VARCHAR(30) DEFAULT NULL,
  `phone_whatsapp` VARCHAR(30) DEFAULT NULL,
  `phone_natcash` VARCHAR(30) DEFAULT NULL,
  `phone_moncash` VARCHAR(30) DEFAULT NULL,
  `address_city` VARCHAR(100) DEFAULT NULL,
  `address_area` VARCHAR(100) DEFAULT NULL,
  `social_facebook` VARCHAR(255) DEFAULT NULL,
  `social_instagram` VARCHAR(255) DEFAULT NULL,
  `product_category` VARCHAR(100) DEFAULT NULL,
  `nif_number` VARCHAR(50) DEFAULT NULL,
  `selfie_doc` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED','BLOCKED') NOT NULL DEFAULT 'PENDING',
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `block_reason` VARCHAR(255) DEFAULT NULL,
  `blocked_at` DATETIME DEFAULT NULL,
  `doc_status` ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `doc_rejection_reason` VARCHAR(255) DEFAULT NULL,
  `registration_fee_paid` TINYINT(1) NOT NULL DEFAULT 0,
  `registration_fee_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `has_patent` TINYINT(1) NOT NULL DEFAULT 0,
  `registration_fee_screenshot` VARCHAR(255) DEFAULT NULL,
  `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_earned` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_sold` INT NOT NULL DEFAULT 0,
  `commission_rate` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
  `approved_by` VARCHAR(36) DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `verified` TINYINT(1) NOT NULL DEFAULT 0,
  `stripe_connect_id` VARCHAR(255) DEFAULT NULL,
  `stripe_connect_status` ENUM('NONE','ONBOARDING','ACTIVE','RESTRICTED') NOT NULL DEFAULT 'NONE',
  `transaction_id` VARCHAR(100) DEFAULT NULL,
  `is_blocked` TINYINT(1) NOT NULL DEFAULT 0,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `id_photo_url` VARCHAR(255) DEFAULT NULL,
  `receipt_url` VARCHAR(255) DEFAULT NULL,
  `video_url` VARCHAR(255) DEFAULT NULL,
  `profile_complete` TINYINT(1) NOT NULL DEFAULT 0,
  `subscribers_count` INT DEFAULT 0,
  `whatsapp_number` VARCHAR(25) DEFAULT NULL,
  `whatsapp_for_orders` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_seller_user` (`user_id`),
  CONSTRAINT `fk_sellers_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `sellers` (1 liy)
INSERT INTO `sellers` (`id`, `user_id`, `store_name`, `store_logo`, `store_banner`, `description`, `business_video`, `return_policy`, `delivery_methods`, `delivery_zones`, `return_policy_code`, `seller_pay_natcash`, `seller_pay_moncash`, `work_hours`, `contact_email`, `contact_phone`, `phone_whatsapp`, `phone_natcash`, `phone_moncash`, `address_city`, `address_area`, `social_facebook`, `social_instagram`, `product_category`, `nif_number`, `selfie_doc`, `status`, `rejection_reason`, `block_reason`, `blocked_at`, `doc_status`, `doc_rejection_reason`, `registration_fee_paid`, `registration_fee_screenshot`, `balance`, `total_earned`, `total_sold`, `commission_rate`, `approved_by`, `approved_at`, `verified`, `created_at`, `transaction_id`, `is_blocked`, `phone`, `address`, `city`, `id_photo_url`, `receipt_url`, `video_url`, `profile_complete`) VALUES
('ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'Topbuseniss', NULL, NULL, 'trop ,smkns,vnm kdsknfq n aiiqa de ajkahfrq.k  ALS/.,LDKBGFK', 'http://localhost/horizonstore/uploads/sellers/videos/biz_6a0d2566d2795.webm', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'nehemie@gmail.com', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'APPROVED', NULL, NULL, NULL, 'PENDING', NULL, '0', 'http://localhost/horizonstore/uploads/payments/fee_6a0d2566cfd38.jpeg', '0.00', '0.00', '0', '3.00', 'admin-limanes-001', '2026-05-20 19:48:48', '0', '2026-05-19 23:07:18', 'txID:26041649501004', '0', NULL, NULL, NULL, NULL, NULL, NULL, '0');

-- ── 4. addresses ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `addresses` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `full_name` VARCHAR(150) DEFAULT NULL,
  `id_full_name` VARCHAR(255) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `phone_call` VARCHAR(25) DEFAULT NULL,
  `phone_whatsapp` VARCHAR(25) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `street` VARCHAR(255) DEFAULT NULL,
  `house_number` VARCHAR(50) DEFAULT NULL,
  `quarter` VARCHAR(150) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addr_user` (`user_id`),
  CONSTRAINT `fk_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `addresses` (6 liy)
INSERT INTO `addresses` (`id`, `user_id`, `full_name`, `id_full_name`, `phone`, `phone_call`, `phone_whatsapp`, `notes`, `address`, `street`, `house_number`, `quarter`, `city`, `department`, `is_default`, `created_at`) VALUES
('23584af2-5ccd-4917-93b3-97ba5beda718', 'admin-limanes-001', 'Joemanes', NULL, '+50948619505', NULL, NULL, NULL, 'dumas #12', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-21 18:45:48'),
('36761db6-f6b4-49c7-97b4-03a00feca346', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'Limanes  joseph', NULL, '47619504', NULL, NULL, NULL, 'christ Roi rue mayard #7', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-23 14:08:48'),
('4a06f8a6-03db-45b0-85c3-b55f01785852', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'Joemanes', NULL, '+50948619505', NULL, NULL, NULL, 'dumas #12', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-21 18:21:42'),
('6d5aa031-8af0-4d53-af2f-4b539f60393c', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'Limanes  joseph', NULL, '47619504', NULL, NULL, NULL, 'christ Roi rue mayard #7', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-23 14:20:17'),
('e730f061-c115-4182-b21f-fc9afcdf5001', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'delmas 32,en fae de la TNH', NULL, '+50948619505', NULL, NULL, NULL, 'dumas #12', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-25 03:31:08'),
('ee5a6e26-2fe2-4549-9735-a04c01fee188', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'Limanes  joseph', NULL, '47619504', NULL, NULL, NULL, 'christ Roi rue mayard #7', NULL, NULL, NULL, 'port au prince', 'Ouest', '0', '2026-05-23 14:04:14');

-- ── 5. products ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `products` (
  `id` VARCHAR(36) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `compare_price` DECIMAL(12,2) DEFAULT NULL,
  `stock` INT NOT NULL DEFAULT 0,
  `category_id` INT DEFAULT NULL,
  `seller_id` VARCHAR(36) NOT NULL,
  `images` TEXT DEFAULT NULL COMMENT 'JSON array',
  `video_url` VARCHAR(255) DEFAULT NULL,
  `is_flash_sale` TINYINT(1) NOT NULL DEFAULT 0,
  `flash_sale_end` DATETIME DEFAULT NULL,
  `tags` VARCHAR(255) DEFAULT NULL,
  `rating` DECIMAL(3,2) NOT NULL DEFAULT 0.00,
  `num_reviews` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `admin_blocked` TINYINT(1) NOT NULL DEFAULT 0,
  `admin_block_reason` VARCHAR(255) DEFAULT NULL,
  `admin_price_override` DECIMAL(12,2) DEFAULT NULL,
  `views` INT NOT NULL DEFAULT 0,
  `block_reason` VARCHAR(255) DEFAULT NULL,
  `blocked_at` DATETIME DEFAULT NULL,
  `image_positions` TEXT DEFAULT NULL COMMENT 'JSON array',
  `variants` TEXT DEFAULT NULL COMMENT 'JSON (eritaj)',
  `title_ht` VARCHAR(500) DEFAULT NULL,
  `title_en` VARCHAR(500) DEFAULT NULL,
  `title_fr` VARCHAR(500) DEFAULT NULL,
  `title_es` VARCHAR(500) DEFAULT NULL,
  `desc_ht` TEXT DEFAULT NULL,
  `desc_en` TEXT DEFAULT NULL,
  `desc_fr` TEXT DEFAULT NULL,
  `desc_es` TEXT DEFAULT NULL,
  `avg_rating` DECIMAL(3,2) NOT NULL DEFAULT 0.00,
  `reviews_count` INT NOT NULL DEFAULT 0,
  `sales_count` INT NOT NULL DEFAULT 0,
  `condition_label` VARCHAR(50) DEFAULT NULL,
  `meta_title` VARCHAR(255) DEFAULT NULL,
  `meta_desc` VARCHAR(500) DEFAULT NULL,
  `meta_keywords` VARCHAR(300) DEFAULT NULL,
  `slug` VARCHAR(300) DEFAULT NULL,
  `low_stock_alert` INT DEFAULT 5,
  `track_inventory` TINYINT(1) DEFAULT 1,
  `weight_grams` INT DEFAULT NULL,
  `sku` VARCHAR(100) DEFAULT NULL,
  `barcode` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_active_blocked` (`is_active`,`admin_blocked`),
  KEY `idx_category` (`category_id`),
  KEY `idx_seller` (`seller_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_price` (`price`),
  KEY `idx_listing` (`is_active`,`admin_blocked`,`created_at`),
  KEY `idx_prod_sku` (`sku`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `products` (10 liy)
INSERT INTO `products` (`id`, `title`, `description`, `price`, `compare_price`, `stock`, `category_id`, `seller_id`, `images`, `video_url`, `is_flash_sale`, `flash_sale_end`, `tags`, `rating`, `num_reviews`, `is_active`, `admin_blocked`, `admin_block_reason`, `admin_price_override`, `views`, `created_at`, `updated_at`, `block_reason`, `blocked_at`, `image_positions`, `variants`, `title_ht`, `title_en`, `title_fr`, `title_es`, `desc_ht`, `desc_en`, `desc_fr`, `desc_es`, `avg_rating`, `reviews_count`, `sales_count`, `condition_label`) VALUES
('1e8d63e1-1fb5-41dc-9982-7ce49d8c89e6', 'maillot', 'maillot des enfants', '101.00', '101.00', '1', '13', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17bdc9ae7fb.png"]', NULL, '0', NULL, 'horizonstore', '0.00', '0', '1', '0', NULL, NULL, '6', '2026-05-28 00:00:09', '2026-06-02 12:09:22', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17bdc9ae7fb.png","position":"devan","label":""}]', NULL, 'chemiz/jersey', 'Jersey', 'maillot', 'el jersey', NULL, NULL, NULL, NULL, '0.00', '0', '0', 'Neuf'),
('2961ec01-6a02-49a1-9f7b-7b587d1f6479', 'Casque', 'un nouveau casque,tres interessant', '1000.00', '1000.00', '1', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17bc59b6aa9.jpeg"]', NULL, '0', NULL, 'noir', '0.00', '0', '1', '0', NULL, NULL, '2', '2026-05-27 23:54:01', '2026-05-27 23:54:50', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17bc59b6aa9.jpeg","position":"front","label":""}]', NULL, 'Casque', 'Casque', 'Casque', 'Casque', NULL, NULL, NULL, NULL, '0.00', '0', '0', ''),
('30252c39-edf9-45a0-b004-db8ea00f40b2', 'RObe de summer time', 'une nouvelle  robe  pour zone tropicale', '1500.00', '1500.00', '13', '1', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["https:\\/\\/th.bing.com\\/th\\/id\\/OIP.BGaCYymhLdpgFpNd_j7fvwHaLH?o=7rm=3&rs=1&pid=ImgDetMain&o=7&rm=3"]', NULL, '0', NULL, 'robe femme', '0.00', '0', '1', '0', NULL, NULL, '12', '2026-05-19 23:23:04', '2026-05-24 00:08:03', NULL, NULL, '[{"url":"https:\\/\\/th.bing.com\\/th\\/id\\/OIP.BGaCYymhLdpgFpNd_j7fvwHaLH?o=7rm=3&rs=1&pid=ImgDetMain&o=7&rm=3","position":"front","label":""},{"url":"https:\\/\\/th.bing.com\\/th\\/id\\/OIP.BGaCYymhLdpgFpNd_j7fvwHaLH?o=7rm=3&rs=1&pid=ImgDetMain&o=7&rm=3","position":"front","label":""}]', NULL, 'RObe de summer time', 'The ruins of summer time', 'Les ruines de l\'heure d\'été', 'Las ruinas del verano', NULL, NULL, NULL, NULL, '0.00', '0', '0', NULL),
('4b6e82fc-3a94-415f-8221-34e12f39d555', 'Techno', 'oiskksvmsnvnnxcm hfdddiajjksjiprf;lQKMWDNkwdjQJWS', '20000.00', '20000.00', '15', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17882452651.png","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178824534af.png","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17882453b4e.png","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178824542a5.png"]', NULL, '0', NULL, 'OR', '0.00', '0', '1', '0', NULL, NULL, '4', '2026-05-27 20:03:00', '2026-06-02 11:47:01', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17882452651.png","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178824534af.png","position":"side_left","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a17882453b4e.png","position":"detail","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178824542a5.png","position":"back","label":""}]', NULL, 'Techno', 'Techno', 'Techno', 'Techno', NULL, NULL, NULL, NULL, '0.00', '0', '0', ''),
('6493d437-e66c-495f-9eb0-ca7d45e691a3', 'iphones', 'Quelques produits apple', '60000.00', '60000.00', '147', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcQ7nRaVpvU-4x8lb3BFO7QghWWf_R3b-tDEDg&s"]', NULL, '0', NULL, 'iphone 13 pro', '0.00', '0', '1', '0', NULL, NULL, '23', '2026-05-20 21:04:23', '2026-05-26 21:11:50', NULL, NULL, '[{"url":"https:\\/\\/th.bing.com\\/th\\/id\\/OIP.BGaCYymhLdpgFpNd_j7fvwHaLH?o=7rm=3&rs=1&pid=ImgDetMain&o=7&rm=3","position":"front","label":""},{"url":"https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcQ7nRaVpvU-4x8lb3BFO7QghWWf_R3b-tDEDg&s","position":"front","label":""}]', NULL, 'iphones', 'iPhones', 'iPhone', 'iPhones', NULL, NULL, NULL, NULL, '0.00', '0', '0', NULL),
('6a31eb4b-9051-4a02-9ec5-a6035ff1e0e0', 'Soulier', 'Soulier,de bon qualite', '3000.00', '4000.00', '0', '10', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a0d36355d5e6.jpeg","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a0d36355f3a6.jpeg"]', NULL, '0', NULL, '', '0.00', '0', '0', '0', NULL, NULL, '10', '2026-05-20 00:19:01', '2026-05-23 21:44:21', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a0d36355d5e6.jpeg","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a0d36355f3a6.jpeg","position":"front","label":""}]', NULL, 'Soulier', 'Soothing', 'Apaisant', 'Calmante', NULL, NULL, NULL, NULL, '0.00', '0', '0', NULL),
('8178ef50-2fe2-4f89-8fb2-aa6dccf67c57', 'laptop HP', 'Laptop HP 15 ,Rapid, lejè, e pèfòman. Ekran 15.6 pous Full HD ki ba ou yon vizyon klè e konfo. Pwosesè Intel Core i5 ak RAM 8 GB pou ekzekite tout travay ou yo san pèdi tan. Stokaj SSD 256 GB ba ou vitès lamarye nan ouvèti fichye ak aplikasyon. Batri londirasyon pou travay ou pandan tout jounen an. Ideyal pou etidyan, pwofesyonèl, ak tout moun ki bezwen yon zouti fyab chak jou.
Karakteristik prensipal

Intel Core i5 (11e jen.)
RAM 8 GB DDR4
SSD 256 GB
Ekran 15.6" Full HD
Batri 41 Wh
Windows 11 Hom', '47250.00', '47250.00', '4', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178f9a5eceb.jpg","https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcQQZYPxVZ7o5h4fJI5RnKfZPUFJgRBMtwfNGg&s","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178ffb0f53d.jpg"]', NULL, '0', NULL, 'GRIS,neuf', '0.00', '0', '1', '0', NULL, NULL, '3', '2026-05-27 20:39:11', '2026-05-27 23:24:52', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178f9a5eceb.jpg","position":"front","label":""},{"url":"https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcQQZYPxVZ7o5h4fJI5RnKfZPUFJgRBMtwfNGg&s","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178ffb0f53d.jpg","position":"front","label":""}]', NULL, 'laptop HP', 'hP laptop', 'ordinateur portable HP', 'portátil HP', NULL, NULL, NULL, NULL, '0.00', '0', '0', ''),
('ca4df9a6-7364-4619-97a4-c35c01f80615', 'chemise', 'Détail de la Chemise d\'équipe manches courtes pour homme Can-Am', '1750.00', '1750.00', '26', '1', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["https:\\/\\/www.cdiscount.com\\/pdt2\\/1\\/9\\/7\\/1\\/700x700\\/mp134490197\\/rw\\/chemise-homme-chemise-a-manches-longues-imprime-le.jpg","https:\\/\\/www.accessoires-canam.fr\\/5683-large_default\\/chemise-d-equipe-manches-courtes-pour-homme-can-am.jpg","https:\\/\\/www.accessoires-canam.fr\\/5684-home_default\\/chemise-d-equipe-manches-courtes-pour-homme-can-am.jpg"]', NULL, '0', NULL, '97% coton, Grise', '0.00', '0', '1', '0', NULL, NULL, '2', '2026-05-27 18:52:34', '2026-05-27 19:11:22', NULL, NULL, '[{"url":"https:\\/\\/www.cdiscount.com\\/pdt2\\/1\\/9\\/7\\/1\\/700x700\\/mp134490197\\/rw\\/chemise-homme-chemise-a-manches-longues-imprime-le.jpg","position":"front","label":""},{"url":"https:\\/\\/www.accessoires-canam.fr\\/5683-large_default\\/chemise-d-equipe-manches-courtes-pour-homme-can-am.jpg","position":"front","label":""},{"url":"https:\\/\\/www.accessoires-canam.fr\\/5684-home_default\\/chemise-d-equipe-manches-courtes-pour-homme-can-am.jpg","position":"front","label":""}]', NULL, 'chemiz/chemi', 'shirt', 'chemise', 'camisa', NULL, NULL, NULL, NULL, '0.00', '0', '0', NULL),
('ee936f7a-24fe-4042-9a4e-26e68270228b', 'Ipad', 'Apple IPad (6th Gen) 9.7,Tablet 32GB WiFi, Space Gray', '11700.00', '11792.00', '117', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0969d.png","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0a02f.png","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0b183.png"]', NULL, '0', NULL, 'gris', '0.00', '0', '1', '0', NULL, NULL, '13', '2026-05-23 19:34:54', '2026-05-27 18:45:14', NULL, NULL, '[{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0969d.png","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0a02f.png","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a12399e0b183.png","position":"front","label":""}]', NULL, 'IPad', 'Ipad', 'Ipad', 'IPad', NULL, NULL, NULL, NULL, '0.00', '0', '0', NULL),
('f8d89a57-7dc8-4074-9d43-9ee1352f848c', 'Tephone', 'Tecno Spark 20 Pro
Processeur : G85, Octa-core 2.0 GHz]
RAM :8 GB, Stockage : 128 GB
Écran : 6.7 pouces, HD+ 90Hz
Batterie :5000 mAh, charge rapide 18W
Caméra :  50MP + 2MP + AI / Selfie 32MP
OS : Android 13 — Réseau : 4G LTE / Dual SIM
Couleur : Noir Phantom , Bleu / Or', '20000.00', '20000.00', '15', '2', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '["https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcTJYE7c613NH2auBYIpTmt8oai1DCMiaWa5CQ&s","http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178f1160c52.jpg"]', NULL, '0', NULL, 'horizonstore', '0.00', '0', '1', '0', NULL, NULL, '9', '2026-05-27 19:41:53', '2026-06-02 11:47:12', NULL, NULL, '[{"url":"https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcRPk-vA1CmrWs8JBfgCfOFimAPjBY1iXRmkLMulpH5KNw&s","position":"front","label":""},{"url":"https:\\/\\/encrypted-tbn0.gstatic.com\\/images?q=tbn:ANd9GcTJYE7c613NH2auBYIpTmt8oai1DCMiaWa5CQ&s","position":"front","label":""},{"url":"http:\\/\\/localhost\\/horizonstore\\/uploads\\/img_6a178f1160c52.jpg","position":"front","label":""}]', NULL, 'Tephone', 'Tephone', 'Tephone', 'Tephone', NULL, NULL, NULL, NULL, '0.00', '0', '0', '');

-- ── 6. product_variants ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `product_variants` (
  `id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) NOT NULL,
  `type` VARCHAR(20) DEFAULT 'size',
  `value` VARCHAR(100) DEFAULT NULL,
  `label` VARCHAR(100) DEFAULT NULL,
  `hex_color` VARCHAR(10) DEFAULT NULL,
  `stock` INT NOT NULL DEFAULT 0,
  `price_modifier` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `sort_order` INT NOT NULL DEFAULT 0,
  `make` VARCHAR(50) DEFAULT NULL,
  `year` VARCHAR(10) DEFAULT NULL,
  `condition_` VARCHAR(50) DEFAULT NULL,
  `size` VARCHAR(50) DEFAULT NULL,
  `color` VARCHAR(50) DEFAULT NULL,
  `color_image` MEDIUMTEXT DEFAULT NULL,
  `sku` VARCHAR(60) DEFAULT NULL,
  `price` DECIMAL(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pv_product` (`product_id`),
  CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `product_variants` (11 liy)
INSERT INTO `product_variants` (`id`, `product_id`, `type`, `value`, `label`, `hex_color`, `stock`, `price_modifier`, `sort_order`, `make`, `year`, `condition_`, `size`, `color`, `color_image`, `sku`, `price`) VALUES
('00609dd1-17f9-418d-a6b0-99c0a646f3ba', '30252c39-edf9-45a0-b004-db8ea00f40b2', 'size', '', '', NULL, '2', '0.00', '0', NULL, NULL, NULL, '', 'Blan', 'https://tse2.mm.bing.net/th/id/OIP.jC40hK-D5XUJ2Q5Yw9v4QQHaLH?pid=ImgDet&w=194&h=291&c=7&o=7&rm=3', 'SKU-6a0d2e81ad5b2', '1500.00'),
('06b0ff01-34db-4d71-934f-09615e8ccb49', 'ee936f7a-24fe-4042-9a4e-26e68270228b', 'size', '', '', NULL, '120', '0.00', '0', 'apple', NULL, '', 'ipad 32GB', '', '', 'SKU-6a12399e1467a', '11700.00'),
('2e53b8d5-6bae-44e9-bba6-e78eaf24a21a', '6493d437-e66c-495f-9eb0-ca7d45e691a3', 'size', '', '', NULL, '150', '0.00', '0', 'Iphone ', NULL, '', '13pro 512GB', 'Gri', NULL, 'SKU-6a0e5d73ae359', '70000.00'),
('9a16369d-3c90-493c-a18b-677074b62baa', '6493d437-e66c-495f-9eb0-ca7d45e691a3', 'size', '', '', NULL, '150', '0.00', '0', 'Iphone ', NULL, '', '13pro 256GB', 'Ble', NULL, 'SKU-6a0e5d73ad77a', '67000.00'),
('ade42e63-f779-4558-99e6-0b6afd2530cc', '6a31eb4b-9051-4a02-9ec5-a6035ff1e0e0', 'size', '', '', NULL, '22', '0.00', '0', NULL, NULL, NULL, '40', 'Nwa', 'http://localhost/horizonstore/uploads/img_6a0d361b6a43d.jpeg', 'SKU-6a0d363566b5d', '400.00'),
('af7cb231-852c-4dde-b985-c6954b71f93c', '30252c39-edf9-45a0-b004-db8ea00f40b2', 'size', '', '', NULL, '12', '0.00', '0', NULL, NULL, NULL, 'S', 'Ble', 'https://th.bing.com/th/id/OIP.Dgpt1DZ8TGkMgAKYfg7DBwHaH_?w=184&h=199&c=7&r=0&o=7&pid=1.7&rm=3', 'SKU-6a0d2e81a91ce', '1600.00'),
('b72461b8-c3ee-41b5-b7e8-4054972f5195', '30252c39-edf9-45a0-b004-db8ea00f40b2', 'size', '', '', NULL, '1', '0.00', '0', NULL, NULL, NULL, 'S', 'Lò', 'https://tse2.mm.bing.net/th/id/OIP.BtnwgBiz4MGmy5_TgtFZAwHaEK?pid=ImgDet&w=194&h=109&c=7&o=7&rm=3', 'SKU-6a0d2e81ab6ce', '1500.00'),
('c2e14ad4-71e6-45f3-83c2-3a66f642f545', 'ee936f7a-24fe-4042-9a4e-26e68270228b', 'size', '', '', NULL, '120', '0.00', '0', NULL, NULL, NULL, '', 'Gri', 'http://localhost/horizonstore/uploads/img_6a12391bd4f4a.png', 'SKU-6a12399e1220b', '11700.00'),
('e0f18e30-526b-4de9-8bf3-7229e54aa5f3', '1e8d63e1-1fb5-41dc-9982-7ce49d8c89e6', 'size', '', '', NULL, '1', '0.00', '0', NULL, NULL, NULL, '', 'Tirkwaz', NULL, 'SKU-6a17bdc9b4c0f', '101.00'),
('ed41eb71-754a-4d22-a02e-8cfd9264cdbd', '2961ec01-6a02-49a1-9f7b-7b587d1f6479', 'size', '', '', NULL, '1', '0.00', '0', NULL, NULL, NULL, '', 'Oraj', 'http://localhost/horizonstore/uploads/img_6a17bc4a27b60.jpeg', 'SKU-6a17bc59bb6ae', '1000.00'),
('f660194f-705f-4e5d-87f1-5e8abb2f29c6', 'ee936f7a-24fe-4042-9a4e-26e68270228b', 'size', '', '', NULL, '120', '0.00', '0', NULL, NULL, NULL, '', 'Gri', 'http://localhost/horizonstore/uploads/img_6a12393dc99b5.png', 'SKU-6a12399e13706', '11700.00');

-- ── 7. product_specifications ─────────────────────────────
CREATE TABLE IF NOT EXISTS `product_specifications` (
  `id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) NOT NULL,
  `spec_key` VARCHAR(100) NOT NULL,
  `spec_value` VARCHAR(255) NOT NULL,
  `sort_order` TINYINT UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_spec_product` (`product_id`),
  CONSTRAINT `fk_specs_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8. orders ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `orders` (
  `id` VARCHAR(36) NOT NULL,
  `order_number` VARCHAR(30) DEFAULT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `address_id` VARCHAR(36) DEFAULT NULL,
  `ship_full_name` VARCHAR(150) DEFAULT NULL,
  `ship_id_name` VARCHAR(255) DEFAULT NULL,
  `ship_phone` VARCHAR(30) DEFAULT NULL,
  `ship_phone_call` VARCHAR(25) DEFAULT NULL,
  `ship_whatsapp` VARCHAR(25) DEFAULT NULL,
  `ship_address` VARCHAR(255) DEFAULT NULL,
  `ship_street` VARCHAR(255) DEFAULT NULL,
  `ship_house_no` VARCHAR(50) DEFAULT NULL,
  `ship_quarter` VARCHAR(150) DEFAULT NULL,
  `ship_city` VARCHAR(100) DEFAULT NULL,
  `ship_department` VARCHAR(100) DEFAULT NULL,
  `ship_notes` TEXT DEFAULT NULL,
  `subtotal` DECIMAL(10,2) DEFAULT 0.00,
  `shipping_cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `discount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `coupon_code` VARCHAR(50) DEFAULT NULL,
  `payment_method` VARCHAR(30) DEFAULT NULL,
  `payment_status` ENUM('PENDING','PAID','PENDING_MC','PENDING_NC','PENDING_STR','FAILED','REFUNDED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `payment_screenshot` VARCHAR(255) DEFAULT NULL,
  `moncash_phone` VARCHAR(20) DEFAULT NULL,
  `moncash_transaction_id` VARCHAR(100) DEFAULT NULL,
  `stripe_charge_id` VARCHAR(100) DEFAULT NULL,
  `status` ENUM('PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `tracking_number` VARCHAR(100) DEFAULT NULL,
  `delivery_photo` VARCHAR(255) DEFAULT NULL,
  `delivered_at` DATETIME DEFAULT NULL,
  `delivered_by` VARCHAR(36) DEFAULT NULL,
  `cancelled_at` DATETIME DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `processing_at` DATETIME DEFAULT NULL,
  `shipped_at` DATETIME DEFAULT NULL,
  `cancellation_reason` VARCHAR(255) DEFAULT NULL,
  `estimated_delivery_date` DATE DEFAULT NULL,
  `delivery_days` VARCHAR(20) DEFAULT NULL,
  `dispute_status` ENUM('NONE','OPEN','RESOLVED') NOT NULL DEFAULT 'NONE',
  `fraud_score` TINYINT UNSIGNED DEFAULT 0,
  `fraud_flags` JSON DEFAULT NULL,
  `fraud_reviewed` TINYINT(1) DEFAULT 0,
  `fraud_action` ENUM('NONE','FLAGGED','CLEARED','BLOCKED') DEFAULT 'NONE',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_order_number` (`order_number`),
  KEY `idx_ord_status_user` (`status`,`user_id`),
  KEY `idx_ord_fraud` (`fraud_action`),
  KEY `idx_orders_delivered_at` (`delivered_at`),
  KEY `idx_orders_delivered_by` (`delivered_by`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_orders_address` FOREIGN KEY (`address_id`) REFERENCES `addresses`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 9. order_items ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` VARCHAR(36) NOT NULL,
  `order_id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) DEFAULT NULL,
  `seller_id` VARCHAR(36) DEFAULT NULL,
  `product_title` VARCHAR(200) DEFAULT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `quantity` INT NOT NULL DEFAULT 1,
  `variant_id` VARCHAR(36) DEFAULT NULL,
  `commission_amount` DECIMAL(12,2) DEFAULT 0.00,
  `status` ENUM('PENDING','PROCESSING','SHIPPED','DELIVERED','CANCELLED','RETURNED') DEFAULT 'PENDING',
  `size` VARCHAR(50) DEFAULT NULL,
  `color` VARCHAR(50) DEFAULT NULL,
  `return_requested` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oi_order` (`order_id`),
  KEY `idx_oi_product` (`product_id`),
  KEY `idx_oi_seller` (`seller_id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oi_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_oi_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 10. order_events ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `order_events` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `order_id` VARCHAR(36) NOT NULL,
  `event_type` ENUM('CREATED','CONFIRMED','PROCESSING','SHIPPED','DELIVERED','CANCELLED','DISPUTED','NOTE') NOT NULL,
  `description` TEXT DEFAULT NULL,
  `created_by` VARCHAR(36) DEFAULT NULL,
  `creator_role` ENUM('SYSTEM','ADMIN','SELLER','CUSTOMER') DEFAULT 'SYSTEM',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oe_order` (`order_id`),
  KEY `idx_oe_type` (`event_type`),
  CONSTRAINT `fk_oe_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 11. order_messages ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `order_messages` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `order_id` VARCHAR(36) NOT NULL,
  `sender_id` VARCHAR(36) NOT NULL,
  `sender_type` ENUM('seller','admin') NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_om_order` (`order_id`),
  CONSTRAINT `fk_om_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_om_sender` FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 12. reviews ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `reviews` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) NOT NULL,
  `order_id` VARCHAR(36) DEFAULT NULL,
  `rating` TINYINT NOT NULL DEFAULT 5,
  `comment` TEXT DEFAULT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `verified` TINYINT(1) NOT NULL DEFAULT 0,
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `reviewed_by` VARCHAR(36) DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rev_product` (`product_id`),
  KEY `idx_rev_user` (`user_id`),
  CONSTRAINT `fk_rev_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 13. wishlist ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `wishlist` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wish` (`user_id`,`product_id`),
  CONSTRAINT `fk_wish_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wish_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `wishlist` (4 liy)
INSERT INTO `wishlist` (`id`, `user_id`, `product_id`, `created_at`) VALUES
('10590345-5974-11f1-b5fa-0a002700000c', 'admin-limanes-001', '6493d437-e66c-495f-9eb0-ca7d45e691a3', '2026-05-26 22:30:45'),
('151029fe-5a4a-11f1-b102-0a002700000c', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', '1e8d63e1-1fb5-41dc-9982-7ce49d8c89e6', '2026-05-28 00:02:47'),
('5d6ee8f8-5728-11f1-8622-0a002700000c', 'admin-limanes-001', '30252c39-edf9-45a0-b004-db8ea00f40b2', '2026-05-24 00:23:45'),
('77cbdab6-572d-11f1-8622-0a002700000c', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'ee936f7a-24fe-4042-9a4e-26e68270228b', '2026-05-24 01:00:17');

-- ── 14. coupons ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `code` VARCHAR(50) NOT NULL,
  `type` ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  `discount_percent` DECIMAL(5,2) DEFAULT NULL,
  `discount_value` DECIMAL(12,2) DEFAULT NULL,
  `min_purchase` DECIMAL(12,2) DEFAULT 0.00,
  `valid_from` DATETIME DEFAULT NULL,
  `valid_until` DATETIME DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `used_count` INT NOT NULL DEFAULT 0,
  `usage_limit` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_coupon_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 14b. user_coupons (koupon pèsonèl kliyan) ─────────────
CREATE TABLE IF NOT EXISTS `user_coupons` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `user_id` VARCHAR(36) NOT NULL,
  `code` VARCHAR(30) NOT NULL,
  `discount_percent` TINYINT NOT NULL DEFAULT 5,
  `min_order` DECIMAL(10,2) DEFAULT 0.00,
  `is_used` TINYINT(1) DEFAULT 0,
  `used_at` DATETIME DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_uc_code` (`code`),
  KEY `idx_uc_user` (`user_id`),
  CONSTRAINT `fk_uc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 15. commissions (opsyonèl — app la sipòte si li manke) ─
CREATE TABLE IF NOT EXISTS `commissions` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `seller_id` VARCHAR(36) DEFAULT NULL,
  `order_id` VARCHAR(36) DEFAULT NULL,
  `order_item_id` VARCHAR(36) DEFAULT NULL,
  `rate` DECIMAL(5,2) DEFAULT 10.00,
  `amount` DECIMAL(12,2) DEFAULT 0.00,
  `status` ENUM('PENDING','PAID') DEFAULT 'PENDING',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_comm_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 15b. commission_payments ───────────────────────────────
CREATE TABLE IF NOT EXISTS `commission_payments` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `seller_id` VARCHAR(36) DEFAULT NULL,
  `period_month` VARCHAR(7) DEFAULT NULL COMMENT 'YYYY-MM',
  `total_sales` DECIMAL(12,2) DEFAULT 0.00,
  `commission_amount` DECIMAL(12,2) DEFAULT 0.00,
  `status` ENUM('PENDING','PAID') DEFAULT 'PENDING',
  `paid_at` DATETIME DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cp_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 16. banners ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `banners` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) DEFAULT NULL,
  `image_url` VARCHAR(255) NOT NULL,
  `media_type` VARCHAR(20) NOT NULL DEFAULT 'image',
  `link_url` VARCHAR(255) DEFAULT NULL,
  `position` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `banners` (2 liy)
INSERT INTO `banners` (`id`, `title`, `image_url`, `media_type`, `link_url`, `position`, `is_active`, `created_at`) VALUES
('1', NULL, 'http://localhost/horizonstore/uploads/banners/banner_6a0d04ba86b44.jpeg', 'image', NULL, '0', '1', '2026-05-19 20:47:54'),
('3', NULL, 'http://localhost/horizonstore/uploads/banners/banner_6a1619cecf9b8.png', 'image', NULL, '2', '1', '2026-05-26 18:08:14');

ALTER TABLE `banners` AUTO_INCREMENT = 4;

-- ── 17. notifications ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `seller_id` VARCHAR(36) DEFAULT NULL,
  `type` VARCHAR(40) DEFAULT NULL,
  `title` VARCHAR(255) DEFAULT NULL,
  `body` TEXT DEFAULT NULL,
  `message` TEXT DEFAULT NULL,
  `icon` VARCHAR(50) DEFAULT 'fa-bell',
  `action_url` VARCHAR(500) DEFAULT NULL,
  `data` TEXT DEFAULT NULL COMMENT 'JSON',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`user_id`),
  KEY `idx_notif_seller` (`seller_id`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `notifications` (15 liy)
INSERT INTO `notifications` (`id`, `user_id`, `seller_id`, `type`, `title`, `body`, `is_read`, `data`, `created_at`) VALUES
('1347b42f-f36b-4496-b2c8-72289f914093', 'admin-limanes-001', NULL, 'ORDER_STATUS', '📦 Kòmann #fb80af8d', 'Estatè kòmann ou: ✅ Livre', '1', '{"order_id":"fb80af8d-9744-404b-910a-21bd2af4e351"}', '2026-05-26 18:37:25'),
('27d09d27-ac3e-403a-8f15-0d184c09cae8', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', 'LOW_STOCK', '⚠️ Alèt Stock', 'Pwodui « laptop HP » gen sèlman 4 atik ki rete. Tanpri reyalize stòk ou.', '0', NULL, '2026-06-02 11:53:29'),
('4c7afc43-a20c-4e08-b7ae-3db40fcc4b7b', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ORDER_STATUS', '📦 Kòmann #67ffd6c3', 'Estatè kòmann ou: ✅ Livre', '0', '{"order_id":"67ffd6c3-8f6b-4a35-9017-380f1b5c8405"}', '2026-05-26 18:37:43'),
('55fac12c-0057-4227-a27d-68233499b130', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ADMIN_MSG', 'ok', 'mwen ap jere sa', '0', NULL, '2026-05-27 23:48:48'),
('63a795aa-dac1-43ab-a023-e517cc6e6fe7', 'admin-limanes-001', NULL, 'ORDER_CONFIRMED', '✅ Kòmann ORD:2205ROLIM konfime!', 'Kòmann ou a resevwa. Nimewo: ORD:2205ROLIM. Nou pral prepare l pou livrezon.', '1', '{"order_id":"fb80af8d-9744-404b-910a-21bd2af4e351"}', '2026-05-21 18:45:49'),
('8bf2246d-80d7-4781-9cc4-acd1dcd84e18', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ORDER_CONFIRMED', '✅ Kòmann ORD:2505IPJOS konfime!', 'Kòmann ou a resevwa. Nimewo: ORD:2505IPJOS. Nou pral prepare l pou livrezon.', '0', '{"order_id":"67ffd6c3-8f6b-4a35-9017-380f1b5c8405"}', '2026-05-25 03:31:08'),
('9f8ef9a1-eaa8-4621-9a0f-0fcef0a9d9fa', 'admin-limanes-001', NULL, 'ORDER_STATUS', '📦 Kòmann #fb80af8d', 'Estatè kòmann ou: 📦 Ap prepare', '1', '{"order_id":"fb80af8d-9744-404b-910a-21bd2af4e351"}', '2026-05-21 18:57:07'),
('a4fcb095-10bc-4724-84d4-345e135cebfd', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ORDER_STATUS', '📦 Kòmann #67ffd6c3', 'Estatè kòmann ou: 📦 Ap prepare', '0', '{"order_id":"67ffd6c3-8f6b-4a35-9017-380f1b5c8405"}', '2026-05-26 17:09:51'),
('bd22da42-6d64-4c06-bd7c-d150d37a2bf1', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ORDER_STATUS', '📦 Kòmann #33738846', 'Estatè kòmann ou: ✅ Livre', '0', '{"order_id":"33738846-3bfb-4601-9747-41103c6e37bf"}', '2026-05-26 18:37:11'),
('d1f8368c-3901-43e4-aaf8-0c94425a9552', 'admin-limanes-001', NULL, 'new_message', '✉️ Nouvo mesaj: order', 'Rodemirelyne voye ou: "numero comand
2305SOJOS"', '1', '{"message_id":"38d0b761-2fd2-4342-97c7-b867a50743e4","from_id":"eb49a6ef-9521-4a06-8b54-79ae0d650cb9","from_name":"Rodemirelyne"}', '2026-05-23 19:19:21'),
('d4625e33-a3b7-4e6f-a00a-ce3b47428b90', 'admin-limanes-001', NULL, 'new_message', '✉️ Nouvo mesaj: problem', 'Joemanes voye ou: "mwen gen yon problem ak komand"', '1', '{"message_id":"3342a4a9-5e5d-4610-b50a-7529cb2deefa","from_id":"864c7646-fd35-4a37-9734-cef99b7ff6a1","from_name":"Joemanes"}', '2026-05-27 23:47:17'),
('e00b9b04-ec50-45d2-bb76-79141bc004e5', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', 'LOW_STOCK', '⚠️ Alèt Stock', 'Pwodui « maillot » gen sèlman 1 atik ki rete. Tanpri reyalize stòk ou.', '0', NULL, '2026-06-02 11:53:29'),
('e2d5d5d0-5da0-4948-b364-06b6bf3672e3', '864c7646-fd35-4a37-9734-cef99b7ff6a1', NULL, 'ORDER_STATUS', '📦 Kòmann #f20400ba', 'Estatè kòmann ou: ✅ Livre', '0', '{"order_id":"f20400ba-0bea-4816-890f-3293974b9c3b"}', '2026-05-26 18:37:15'),
('f6c585d4-17b0-45e8-879f-84a3fa0cf8aa', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', 'LOW_STOCK', '⚠️ Alèt Stock', 'Pwodui « Casque » gen sèlman 1 atik ki rete. Tanpri reyalize stòk ou.', '0', NULL, '2026-06-02 11:53:29'),
('f7e02f9f-b694-4d09-80ed-a65bdb4691c9', 'admin-limanes-001', NULL, 'new_message', '💬 Nouvo repons: Re: order', 'Rodemirelyne voye ou: "bonjou ok"', '0', '{"message_id":"79007b58-9833-44ea-a542-1aecf542776f","from_id":"eb49a6ef-9521-4a06-8b54-79ae0d650cb9","from_name":"Rodemirelyne"}', '2026-05-28 00:02:25');

-- ── 18. messages ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `messages` (
  `id` VARCHAR(36) NOT NULL,
  `from_user_id` VARCHAR(36) NOT NULL,
  `to_user_id` VARCHAR(36) NOT NULL,
  `is_broadcast` TINYINT(1) NOT NULL DEFAULT 0,
  `broadcast_target` VARCHAR(30) DEFAULT NULL,
  `subject` VARCHAR(255) DEFAULT NULL,
  `body` TEXT DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `parent_id` VARCHAR(36) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_msg_from` (`from_user_id`),
  KEY `idx_msg_to` (`to_user_id`),
  CONSTRAINT `fk_msg_from` FOREIGN KEY (`from_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_to` FOREIGN KEY (`to_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `messages` (3 liy)
INSERT INTO `messages` (`id`, `from_user_id`, `to_user_id`, `is_broadcast`, `broadcast_target`, `subject`, `body`, `is_read`, `parent_id`, `created_at`) VALUES
('3342a4a9-5e5d-4610-b50a-7529cb2deefa', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'admin-limanes-001', '0', NULL, 'problem', 'mwen gen yon problem ak komand', '0', NULL, '2026-05-27 23:47:17'),
('38d0b761-2fd2-4342-97c7-b867a50743e4', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'admin-limanes-001', '0', NULL, 'order', 'numero comand
2305SOJOS', '1', NULL, '2026-05-23 19:19:21'),
('79007b58-9833-44ea-a542-1aecf542776f', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'admin-limanes-001', '0', NULL, 'Re: order', 'bonjou ok', '0', '38d0b761-2fd2-4342-97c7-b867a50743e4', '2026-05-28 00:02:25');

-- ── 19. admin_logs ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `admin_logs` (
  `id` VARCHAR(36) NOT NULL,
  `admin_id` VARCHAR(36) DEFAULT NULL,
  `actor_type` ENUM('ADMIN','SUB_ADMIN') NOT NULL DEFAULT 'ADMIN',
  `actor_name` VARCHAR(150) DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `target_type` VARCHAR(40) DEFAULT NULL,
  `target_id` VARCHAR(60) DEFAULT NULL,
  `details` VARCHAR(255) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `admin_logs` (36 liy)
INSERT INTO `admin_logs` (`id`, `admin_id`, `action`, `target_type`, `target_id`, `details`, `ip_address`, `created_at`) VALUES
('0295d4c4-d929-4bbd-aab9-26f789f5a420', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '6', 'Zòn efase', '::1', '2026-05-19 21:25:37'),
('08bb689d-4b29-4c59-a0e2-d49ad82023f6', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '1', 'Zòn efase', '::1', '2026-05-19 21:25:19'),
('0a2686b2-71b5-47f0-8e6a-4eb6113d5578', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '4', 'Zòn efase', '::1', '2026-05-19 21:25:26'),
('0d08ee7d-e6ef-43ca-b1e7-6c87c4dbe258', 'admin-limanes-001', 'UPDATE_ORDER', 'order', 'f20400ba-0bea-4816-890f-3293974b9c3b', 'Status: DELIVERED', '::1', '2026-05-26 18:37:15'),
('3255f28c-9edc-4402-9237-9ff31c482716', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '9', 'Zòn efase', '::1', '2026-05-19 21:25:58'),
('37207957-560c-496a-8da6-6c1ee824619d', 'admin-limanes-001', 'DELETE_ORDER', 'order', 'f20400ba-0bea-4816-890f-3293974b9c3b', 'Efase pa admin', '::1', '2026-05-26 18:37:36'),
('3a2a54fd-3bff-4114-9704-05530216ff65', 'admin-limanes-001', 'UPDATE_ORDER', 'order', 'fb80af8d-9744-404b-910a-21bd2af4e351', 'Status: PROCESSING', '::1', '2026-05-21 18:57:07'),
('3a996386-e130-4681-bd18-3c9526ae36b7', 'admin-limanes-001', 'DELETE_ORDER', 'order', 'e3880605-a977-4ada-bab7-9352afa4e938', 'Efase pa admin', '::1', '2026-05-26 18:36:56'),
('40ea32cd-27a2-407d-80f3-5bf9c1018c75', 'admin-limanes-001', 'NOTIFY_LOW_STOCK', 'product', '6a31eb4b-9051-4a02-9ec5-a6035ff1e0e0', 'Stock: 20', '::1', '2026-05-23 17:25:09'),
('49b6098d-138c-43d4-a5c0-b806512a27be', 'admin-limanes-001', 'DELETE_ORDER', 'order', '36d0bfe3-d045-44e2-99fa-7827f41f6ba7', 'Efase pa admin', '::1', '2026-05-26 18:37:36'),
('4efbc0da-ef9f-4199-92b8-a10d6afdef2a', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '36d0bfe3-d045-44e2-99fa-7827f41f6ba7', 'Status: PROCESSING', '::1', '2026-05-21 18:24:19'),
('55829b7d-919d-4662-853c-96fc6b081c7d', 'admin-limanes-001', 'ADD_SHIPPING_ZONE', 'shipping_zone', 'new', 'Lwès — potoprens — HTG 250', '::1', '2026-05-19 21:00:14'),
('5bcebba9-ab1c-4666-9fcb-8709abc00ea5', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '36d0bfe3-d045-44e2-99fa-7827f41f6ba7', 'Status: DELIVERED', '::1', '2026-05-26 18:37:29'),
('672383a1-2e8d-453f-9dad-b51d866125ee', 'admin-limanes-001', 'CREATE_USER', 'user', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'Email: nehemie@gmail.com Role: SELLER', '::1', '2026-05-19 21:28:37'),
('68d5d4d1-1596-41de-8364-01f7ac97b637', 'admin-limanes-001', 'DELETE_ORDER', 'order', '67ffd6c3-8f6b-4a35-9017-380f1b5c8405', 'Efase pa admin', '::1', '2026-05-26 18:37:51'),
('71615547-3bae-40bf-bc4e-4f578761fbab', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '67ffd6c3-8f6b-4a35-9017-380f1b5c8405', 'Status: DELIVERED', '::1', '2026-05-26 18:37:43'),
('7efa311c-b5df-473a-94a3-cd06c366ecf9', 'admin-limanes-001', 'NOTIFY_LOW_STOCK', 'product', '30252c39-edf9-45a0-b004-db8ea00f40b2', 'Stock: 13', '::1', '2026-05-23 17:25:00'),
('82ffd884-361a-4496-8736-3dea1375abd1', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '5', 'Zòn efase', '::1', '2026-05-19 21:25:30'),
('83cf07b8-dfc0-41c5-9026-1af197f00ada', 'admin-limanes-001', 'APPROVE_SELLER', 'seller', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', '', '::1', '2026-05-20 19:48:48'),
('92dfb186-693f-4c9b-a5d6-9b77de492c2c', 'admin-limanes-001', 'NOTIFY_ALL_LOW_STOCK', 'system', 'all', 'Sèy: 5 — 3 notifikasyon', '::1', '2026-06-02 11:53:29'),
('9f4af1b0-dc30-4734-82bf-53e8150e7405', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '33738846-3bfb-4601-9747-41103c6e37bf', 'Status: SHIPPED', '::1', '2026-05-23 16:58:20'),
('a4af0aea-d988-45fc-a374-2f036c278917', 'admin-limanes-001', 'SEND_NOTIF', 'user', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'ok', '::1', '2026-05-27 23:48:48'),
('aefda990-d2cc-4515-81a3-690b2d284f73', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '7', 'Zòn efase', '::1', '2026-05-19 21:25:53'),
('af49e3ab-7321-44e8-9b5b-0ba7fb4d4978', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '33738846-3bfb-4601-9747-41103c6e37bf', 'Status: DELIVERED', '::1', '2026-05-26 18:37:11'),
('b9c4a96b-ab5f-461c-b1b2-aa4ee0c31f96', 'admin-limanes-001', 'SEND_NOTIF', 'user', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'Hello', '::1', '2026-05-20 20:54:36'),
('bc11c8bd-0596-4ff7-b272-d51d0800d36c', 'admin-limanes-001', 'DELETE_ORDER', 'order', 'fb80af8d-9744-404b-910a-21bd2af4e351', 'Efase pa admin', '::1', '2026-05-26 18:37:36'),
('bcb685a2-5b66-4538-9435-f542eff516a6', 'admin-limanes-001', 'UPDATE_ORDER', 'order', '67ffd6c3-8f6b-4a35-9017-380f1b5c8405', 'Status: PROCESSING', '::1', '2026-05-26 17:09:51'),
('c31ef11d-2224-460a-b686-4d1955dc8510', 'admin-limanes-001', 'SEND_NOTIF', 'user', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'Hello', '::1', '2026-05-20 20:24:23'),
('cfc276be-2d6e-42f5-8915-6c0f81eb477e', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '3', 'Zòn efase', '::1', '2026-05-19 21:25:11'),
('e1763c81-e72e-480b-a882-ded2b9633122', 'admin-limanes-001', 'DELETE_SHIPPING_ZONE', 'shipping_zone', '2', 'Zòn efase', '::1', '2026-05-19 21:25:09'),
('e5a842af-857c-45fe-9bec-0146ddbad856', 'admin-limanes-001', 'UPDATE_ORDER', 'order', 'e3880605-a977-4ada-bab7-9352afa4e938', 'Status: DELIVERED', '::1', '2026-05-23 17:00:28'),
('e959fd6e-80c2-40f1-b7c2-6664d247bf19', 'admin-limanes-001', 'DELETE_ORDER', 'order', '33738846-3bfb-4601-9747-41103c6e37bf', 'Efase pa admin', '::1', '2026-05-26 18:37:36'),
('f3453b42-e725-4bea-8c1e-eb77de24928c', 'admin-limanes-001', 'UPDATE_ORDER', 'order', 'fb80af8d-9744-404b-910a-21bd2af4e351', 'Status: DELIVERED', '::1', '2026-05-26 18:37:25'),
('f9eabd25-00eb-4f01-9832-d01cdde68078', 'admin-limanes-001', 'NOTIFY_LOW_STOCK', 'product', '6a31eb4b-9051-4a02-9ec5-a6035ff1e0e0', 'Stock: 20', '::1', '2026-05-23 17:24:48'),
('fda8f8e9-29a2-47e6-b0fe-bfc2f958e513', 'admin-limanes-001', 'TEMP_CODE_GENERATED', 'user', '864c7646-fd35-4a37-9734-cef99b7ff6a1', 'Code: 934552', '::1', '2026-05-23 18:42:17'),
('ff4b6759-0d7b-46ec-87cf-10674b8e5015', 'admin-limanes-001', 'SEND_NOTIF', 'user', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', 'mise ajour', '::1', '2026-05-20 20:11:37');

-- ── 20. shipping_zones ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `shipping_zones` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `department` VARCHAR(100) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `delivery_days` VARCHAR(20) DEFAULT '3-5',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `shipping_zones` (15 liy)
INSERT INTO `shipping_zones` (`id`, `name`, `price`, `is_active`, `created_at`, `department`, `city`, `delivery_days`, `updated_at`) VALUES
('1', 'Potoprens', '250.00', '1', '2026-05-21 07:44:40', 'Lwès', 'Pòtoprens', '1-2', '2026-05-23 19:15:07'),
('2', 'Petion-Ville', '300.00', '1', '2026-05-21 07:44:40', 'Ouest', 'Petion-Ville', '1-2', '2026-05-21 07:44:40'),
('3', 'Tabarre', '350.00', '1', '2026-05-21 07:44:40', 'Ouest', 'Tabarre', '2-3', '2026-05-21 07:44:40'),
('4', 'Delmas', '300.00', '1', '2026-05-21 07:44:40', 'Ouest', 'Delmas', '1-2', '2026-05-21 07:44:40'),
('5', 'Carrefour', '350.00', '1', '2026-05-21 07:44:40', 'Ouest', 'Carrefour', '2-3', '2026-05-21 07:44:40'),
('6', 'Cap-Haitien', '600.00', '1', '2026-05-21 07:44:40', 'Nò', 'Okap', '2-3', '2026-05-23 19:15:07'),
('7', 'Gonaives', '650.00', '1', '2026-05-21 07:44:40', 'Atibonit', 'Gonayiv', '2-3', '2026-05-23 19:15:07'),
('8', 'Les Cayes', '700.00', '1', '2026-05-21 07:44:40', 'Sid', 'Okay', '3-4', '2026-05-23 19:15:07'),
('9', 'Jacmel', '650.00', '1', '2026-05-21 07:44:40', 'Sidès', 'Jakmel', '2-3', '2026-05-23 19:15:07'),
('10', 'Saint-Marc', '600.00', '1', '2026-05-21 07:44:40', 'Artibonite', 'Saint-Marc', '3-5', '2026-05-21 07:44:40'),
('11', 'Hinche', '700.00', '1', '2026-05-21 07:44:40', 'Centre', 'Hinche', '4-6', '2026-05-21 07:44:40'),
('12', 'Jeremie', '800.00', '1', '2026-05-21 07:44:40', 'Grand-Ans', 'Jeremi', '4-5', '2026-05-23 19:15:07'),
('13', 'Port-de-Paix', '750.00', '1', '2026-05-21 07:44:40', 'Nord-Ouest', 'Port-de-Paix', '4-6', '2026-05-21 07:44:40'),
('14', 'Fort-Liberte', '700.00', '1', '2026-05-21 07:44:40', 'Nòdès', 'Fò Libète', '3-4', '2026-05-23 19:15:07'),
('15', 'Miragoane', '700.00', '1', '2026-05-21 07:44:40', 'Nippes', 'Miragoane', '4-6', '2026-05-21 07:44:40');

ALTER TABLE `shipping_zones` AUTO_INCREMENT = 16;

-- ── 21. support_tickets ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `support_tickets` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `name` VARCHAR(150) DEFAULT NULL,
  `email` VARCHAR(190) DEFAULT NULL,
  `subject` VARCHAR(255) DEFAULT NULL,
  `message` TEXT DEFAULT NULL,
  `status` ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 22. seller_documents ──────────────────────────────────
CREATE TABLE IF NOT EXISTS `seller_documents` (
  `id` VARCHAR(36) NOT NULL,
  `seller_id` VARCHAR(36) NOT NULL,
  `doc_type` VARCHAR(40) DEFAULT NULL,
  `doc_front` VARCHAR(255) DEFAULT NULL,
  `doc_back` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `reviewed_by` VARCHAR(36) DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sd_seller` (`seller_id`),
  CONSTRAINT `fk_sd_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `seller_documents` (1 liy)
INSERT INTO `seller_documents` (`id`, `seller_id`, `doc_type`, `doc_front`, `doc_back`, `status`, `rejection_reason`, `reviewed_by`, `reviewed_at`, `submitted_at`) VALUES
('94483554-91d9-4934-a259-1175297c8ceb', 'ea0a7f17-adfb-4456-9a69-e8d5827fa3fa', 'CARTE_IDENTITE', '', NULL, 'PENDING', NULL, NULL, NULL, '2026-05-19 23:07:18');

-- ── 23. seller_chat ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `seller_chat` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `seller_id` VARCHAR(36) NOT NULL,
  `sender_role` ENUM('ADMIN','SELLER') NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_sc_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 23b. admin_messages ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `admin_messages` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `seller_id` VARCHAR(36) NOT NULL,
  `admin_id` VARCHAR(36) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_am_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_am_admin` FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 24. wallets ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `wallets` (
  `id` VARCHAR(36) NOT NULL,
  `user_id` VARCHAR(36) NOT NULL,
  `balance_htg` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance_usd` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `account_htg_enabled` TINYINT(1) DEFAULT 1,
  `account_usd_enabled` TINYINT(1) DEFAULT 1,
  `accounts_configured` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wallet_user` (`user_id`),
  CONSTRAINT `fk_wallet_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `wallets` (1 liy)
INSERT INTO `wallets` (`id`, `user_id`, `balance_htg`, `balance_usd`, `created_at`, `updated_at`, `account_htg_enabled`, `account_usd_enabled`, `accounts_configured`) VALUES
('e0080cdd-6e56-4f24-9fb2-9070cb8f2293', 'eb49a6ef-9521-4a06-8b54-79ae0d650cb9', '0.00', '0.00', '2026-05-19 23:07:31', '2026-05-19 23:07:31', '1', '1', '0');

-- ── 24b. wallet_payment_methods ────────────────────────────
CREATE TABLE IF NOT EXISTS `wallet_payment_methods` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `user_id` VARCHAR(36) NOT NULL,
  `type` ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','STRIPE_CONNECT','OTHER') NOT NULL,
  `label` VARCHAR(255) NOT NULL,
  `account_number` VARCHAR(255) NOT NULL,
  `currency` ENUM('HTG','USD') DEFAULT 'HTG',
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wpm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 24c. wallet_transactions ───────────────────────────────
CREATE TABLE IF NOT EXISTS `wallet_transactions` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `user_id` VARCHAR(36) NOT NULL,
  `type` ENUM('CREDIT','DEBIT','COMMISSION','WITHDRAWAL','DEPOSIT') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `currency` ENUM('HTG','USD') DEFAULT 'HTG',
  `fee` DECIMAL(12,2) DEFAULT 0.00,
  `net_amount` DECIMAL(12,2) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `reference_id` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('PENDING','COMPLETED','FAILED','CANCELLED') DEFAULT 'PENDING',
  `payment_method_id` VARCHAR(36) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wt_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wt_method` FOREIGN KEY (`payment_method_id`) REFERENCES `wallet_payment_methods`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 24d. withdrawal_requests ───────────────────────────────
CREATE TABLE IF NOT EXISTS `withdrawal_requests` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `seller_id` VARCHAR(36) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `currency` ENUM('HTG','USD') DEFAULT 'HTG',
  `fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `net_amount` DECIMAL(12,2) NOT NULL,
  `payment_method_id` VARCHAR(36) NOT NULL,
  `stripe_transfer_id` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('PENDING','APPROVED','PROCESSING','COMPLETED','REJECTED') DEFAULT 'PENDING',
  `admin_note` TEXT DEFAULT NULL,
  `processed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_wr_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wr_method` FOREIGN KEY (`payment_method_id`) REFERENCES `wallet_payment_methods`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 25. fraud_alerts ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `fraud_alerts` (
  `id` VARCHAR(36) NOT NULL,
  `alert_type` ENUM('FAILED_PAYMENTS','RAPID_ORDERS','HIGH_VALUE_NEW_ACCT','EXCESSIVE_CANCELS','DUPLICATE_ORDER','SUSPICIOUS_SCREENSHOT') NOT NULL,
  `severity` ENUM('LOW','MEDIUM','HIGH') NOT NULL DEFAULT 'LOW',
  `user_id` VARCHAR(36) DEFAULT NULL,
  `order_id` VARCHAR(36) DEFAULT NULL,
  `details` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('OPEN','REVIEWED','DISMISSED') NOT NULL DEFAULT 'OPEN',
  `reviewed_by` VARCHAR(36) DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fa_severity` (`severity`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `fraud_alerts` (2 liy)
INSERT INTO `fraud_alerts` (`id`, `alert_type`, `severity`, `user_id`, `order_id`, `details`, `status`, `reviewed_by`, `reviewed_at`, `created_at`) VALUES
('02b204ae-c583-4069-9d10-ec6ec0aa9c73', 'DUPLICATE_ORDER', 'MEDIUM', '864c7646-fd35-4a37-9734-cef99b7ff6a1', '67ffd6c3-8f6b-4a35-9017-380f1b5c8405', 'DUPLICATE_ORDER: menm adrès nan 10 minit', 'OPEN', NULL, NULL, '2026-05-25 03:31:08'),
('39ebe816-d820-4425-a49b-2a6c3ece3c30', 'HIGH_VALUE_NEW_ACCT', 'HIGH', '864c7646-fd35-4a37-9734-cef99b7ff6a1', '67ffd6c3-8f6b-4a35-9017-380f1b5c8405', 'HIGH_VALUE_NEW_ACCT:HTG 72,000 — kont 1.8 jou', 'OPEN', NULL, NULL, '2026-05-25 03:31:08');

-- ── 26. pending_registrations ─────────────────────────────
CREATE TABLE IF NOT EXISTS `pending_registrations` (
  `id` VARCHAR(36) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `nom` VARCHAR(100) DEFAULT NULL,
  `prenom` VARCHAR(100) DEFAULT NULL,
  `sexe` VARCHAR(20) DEFAULT NULL,
  `date_naissance` DATE DEFAULT NULL,
  `pays` VARCHAR(100) DEFAULT NULL,
  `vil` VARCHAR(100) DEFAULT NULL,
  `telephone` VARCHAR(30) DEFAULT NULL,
  `avatar` VARCHAR(255) DEFAULT NULL,
  `verify_code` VARCHAR(10) DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pr_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 27. sub_admins ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `sub_admins` (
    `id`           VARCHAR(36)  NOT NULL PRIMARY KEY,
    `prenom`       VARCHAR(100) NOT NULL DEFAULT '',
    `name`         VARCHAR(100) NOT NULL,
    `email`        VARCHAR(150) NOT NULL UNIQUE,
    `photo`        VARCHAR(500) DEFAULT NULL,
    `password`     VARCHAR(255) NOT NULL,
    `permissions`  JSON         NOT NULL,
    `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
    `created_by`   VARCHAR(36)  DEFAULT NULL,
    `last_login`   DATETIME     DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 28. user_ban_history ──────────────────────────────────
CREATE TABLE IF NOT EXISTS `user_ban_history` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `user_id` VARCHAR(36) NOT NULL,
  `banned_by` VARCHAR(36) DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `banned_at` DATETIME DEFAULT NULL,
  `unbanned_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_ubh_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 28b. product_block_history ─────────────────────────────
CREATE TABLE IF NOT EXISTS `product_block_history` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `product_id` VARCHAR(36) DEFAULT NULL,
  `admin_id` VARCHAR(36) DEFAULT NULL,
  `action` VARCHAR(20) DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 28c. blocked_products_log ──────────────────────────────
CREATE TABLE IF NOT EXISTS `blocked_products_log` (
  `id` VARCHAR(36) NOT NULL DEFAULT (UUID()),
  `product_id` VARCHAR(36) DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `blocked_by` VARCHAR(36) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 29. newsletter_subscribers ─────────────────────────────
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
    `id`         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `email`      VARCHAR(255) NOT NULL UNIQUE,
    `name`       VARCHAR(150) DEFAULT NULL,
    `is_active`  TINYINT(1)   DEFAULT 1,
    `lang`       VARCHAR(5)   DEFAULT 'ht',
    `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 29b. cms_pages ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `cms_pages` (
    `id`         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `slug`       VARCHAR(100) NOT NULL UNIQUE,
    `title_ht`   VARCHAR(255) DEFAULT NULL,
    `title_fr`   VARCHAR(255) DEFAULT NULL,
    `title_en`   VARCHAR(255) DEFAULT NULL,
    `content_ht` TEXT         DEFAULT NULL,
    `content_fr` TEXT         DEFAULT NULL,
    `content_en` TEXT         DEFAULT NULL,
    `is_active`  TINYINT(1)   DEFAULT 1,
    `updated_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `cms_pages` (id,slug,title_ht,title_fr,title_en,content_ht,is_active) VALUES
(UUID(),'terms','T\xc3\xa8m ak Kondisyon','Conditions G\xc3\xa9n\xc3\xa9rales','Terms & Conditions','T\xc3\xa8m ak kondisyon HorizonStore...',1),
(UUID(),'privacy','Politik Konfidansyalite','Politique de Confidentialit\xc3\xa9','Privacy Policy','Politik konfidansyalite HorizonStore...',1),
(UUID(),'shipping','Politik Livrezon','Politique de Livraison','Shipping Policy','Tout k\xc3\xb2mand livr\xc3\xa9 nan 1-5 jou travay...',1),
(UUID(),'returns','Politik Retou','Politique de Retour','Return Policy','Ou gen 7 jou pou retounen yon pwodui...',1);

-- ── 29c. seo_redirects ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `seo_redirects` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `from_url`    VARCHAR(500) NOT NULL UNIQUE,
    `to_url`      VARCHAR(500) NOT NULL,
    `status_code` SMALLINT     DEFAULT 301,
    `is_active`   TINYINT(1)   DEFAULT 1,
    `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sr_from (from_url(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 29d. rate_limits ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(45) NOT NULL,
    `action`     VARCHAR(50) NOT NULL,
    `attempts`   SMALLINT    DEFAULT 1,
    `blocked_until` DATETIME DEFAULT NULL,
    `last_attempt`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_rl (ip_address, action),
    INDEX idx_rl_block (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 29e. search_history ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `search_history` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`    VARCHAR(36) DEFAULT NULL,
    `query`      VARCHAR(255) NOT NULL,
    `results`    SMALLINT     DEFAULT 0,
    `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sh_user  (user_id),
    INDEX idx_sh_query (query(100)),
    INDEX idx_sh_pop   (query(100), created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 29f. popular_searches ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS `popular_searches` (
    `id`      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `query`   VARCHAR(255) NOT NULL UNIQUE,
    `count`   INT          DEFAULT 1,
    `last_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ps_count (count DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `popular_searches` (query, count) VALUES
('telef\xc3\xb2n','100'),('soulye','85'),('rad','80'),('televizyon','70'),
('b\xc3\xa8t','60'),('m\xc3\xb2d','55'),('kokoye','40'),('elektwonik','38');

-- ── 30. loyalty_points ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `loyalty_points` (
    `id`          VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `user_id`     VARCHAR(36)  NOT NULL,
    `type`        ENUM('EARN','REDEEM','EXPIRE','BONUS') NOT NULL DEFAULT 'EARN',
    `points`      INT          NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `reference_id` VARCHAR(36) DEFAULT NULL,
    `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_lp_user (user_id, created_at),
    INDEX idx_lp_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 30b. return_requests ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `return_requests` (
    `id`            VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `user_id`       VARCHAR(36)  NOT NULL,
    `order_id`      VARCHAR(36)  NOT NULL,
    `order_item_id` VARCHAR(36)  DEFAULT NULL,
    `reason`        VARCHAR(50)  NOT NULL,
    `description`   TEXT         DEFAULT NULL,
    `return_type`   ENUM('REFUND','EXCHANGE') DEFAULT 'REFUND',
    `status`        ENUM('PENDING','REVIEWING','APPROVED','REJECTED','COMPLETED') DEFAULT 'PENDING',
    `admin_note`    TEXT         DEFAULT NULL,
    `resolved_at`   DATETIME     DEFAULT NULL,
    `created_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_rr_order  (order_id),
    INDEX idx_rr_user   (user_id),
    INDEX idx_rr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 30c. stock_alerts ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `stock_alerts` (
    `id`         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `product_id` VARCHAR(36)  NOT NULL,
    `seller_id`  VARCHAR(36)  NOT NULL,
    `threshold`  INT          DEFAULT 5,
    `is_active`  TINYINT(1)   DEFAULT 1,
    `last_sent`  DATETIME     DEFAULT NULL,
    `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_sa (product_id),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_sa_seller (seller_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 30d. seller_subscriptions ─────────────────────────────────
CREATE TABLE IF NOT EXISTS `seller_subscriptions` (
    `id`        VARCHAR(36) PRIMARY KEY DEFAULT (UUID()),
    `user_id`   VARCHAR(36) NOT NULL,
    `seller_id` VARCHAR(36) NOT NULL,
    `created_at` TIMESTAMP  DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_ss (user_id, seller_id),
    FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
    INDEX idx_ss_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 30e. push_subscriptions ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id`         VARCHAR(36)  PRIMARY KEY DEFAULT (UUID()),
    `user_id`    VARCHAR(36)  DEFAULT NULL,
    `endpoint`   TEXT         NOT NULL,
    `p256dh`     TEXT         DEFAULT NULL,
    `auth_key`   VARCHAR(100) DEFAULT NULL,
    `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ps_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 31. payment_settings ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payment_settings` (
  `id` VARCHAR(20) NOT NULL,
  `label` VARCHAR(100) NOT NULL,
  `icon` VARCHAR(10) DEFAULT NULL,
  `type` ENUM('manual','api') NOT NULL DEFAULT 'manual',
  `currency` VARCHAR(5) NOT NULL DEFAULT 'HTG',
  `is_active` TINYINT(1) NOT NULL DEFAULT 0,
  `phone` VARCHAR(30) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `requires_screenshot` TINYINT(1) NOT NULL DEFAULT 0,
  `api_key` VARCHAR(255) DEFAULT NULL,
  `api_secret` VARCHAR(255) DEFAULT NULL,
  `api_mode` VARCHAR(20) DEFAULT NULL,
  `webhook_url` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Done pou tab `payment_settings` (6 liy)
INSERT INTO `payment_settings` (`id`, `label`, `icon`, `type`, `currency`, `is_active`, `phone`, `description`, `requires_screenshot`, `api_key`, `api_secret`, `api_mode`, `webhook_url`, `sort_order`, `created_at`, `updated_at`) VALUES
('LAJAN_KAY', 'Lajan Kach', '💵', 'manual', 'HTG', '1', NULL, 'Pèman alò livrezon', '0', NULL, NULL, NULL, NULL, '3', '2026-05-21 07:26:51', '2026-05-21 08:22:14'),
('MONCASH', 'MonCash (Manyèl)', '📱', 'manual', 'HTG', '1', '', 'Voye screenshot konfirmasyon', '1', NULL, NULL, NULL, NULL, '1', '2026-05-21 07:26:51', '2026-05-21 08:22:14'),
('MONCASH_API', 'MonCash', '📱', 'api', 'HTG', '1', NULL, 'Pèman dirèk via API MonCash Digicel', '0', '', '', 'sandbox', NULL, '1', '2026-05-21 07:26:51', '2026-05-21 08:26:32'),
('NATCASH', 'NatCash', '🟠', 'manual', 'HTG', '1', '', 'Voye screenshot konfirmasyon', '1', NULL, NULL, NULL, NULL, '2', '2026-05-21 07:26:51', '2026-05-21 08:22:14'),
('STRIPE', 'Carte Bancaire', '💳', 'api', 'USD', '0', NULL, 'Visa, Mastercard, Amex via Stripe', '0', '', '', 'sandbox', NULL, '6', '2026-05-21 07:26:51', '2026-05-21 07:26:51'),
('VIREMENT', 'Virement Bancaire', '🏦', 'manual', 'HTG', '0', NULL, 'Vire nan kont bank magazen an', '1', NULL, NULL, NULL, NULL, '5', '2026-05-21 07:26:51', '2026-05-21 07:26:51');

SET FOREIGN_KEY_CHECKS = 1;


-- =============================================
-- HorizonStore — support_tickets v2 migration
-- Ajoute kolòn pou sipò konplè ak reyèl
-- Kouri sa yon sèl fwa nan phpMyAdmin
-- =============================================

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

-- ── 48. deposit_requests (soti nan migration_depot.sql) ────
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

-- ── 49. site_appearance (soti nan appearance.sql / migration_appearance.sql — te gen 2 kopi idantik) ──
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

-- ── 50. Korije done payment_settings (soti nan payment_activate.sql + payment_patch_v2.sql) ──
INSERT INTO `payment_settings`
    (`id`,`label`,`description`,`icon`,`type`,`currency`,
     `requires_screenshot`,`is_active`,`sort_order`,`api_key`,`api_secret`,`api_mode`)
VALUES (
    'NATCASH_API','🟠 NatCash','Pèman otomatik via pòtal NatCash (Natcom)','🟠','api','HTG',
    0, 1, 3,
    '{"partnerCode":"","functionCode":"","username":"","privateKey":""}','','sandbox'
)
ON DUPLICATE KEY UPDATE `is_active` = 1, `sort_order` = 3;

UPDATE `payment_settings` SET `is_active` = 1 WHERE `id` = 'STRIPE';

UPDATE `payment_settings` SET `sort_order`=1 WHERE `id`='MONCASH_API';
UPDATE `payment_settings` SET `sort_order`=2 WHERE `id`='MONCASH';
UPDATE `payment_settings` SET `sort_order`=3 WHERE `id`='NATCASH_API';
UPDATE `payment_settings` SET `sort_order`=4 WHERE `id`='NATCASH';
UPDATE `payment_settings` SET `sort_order`=5 WHERE `id`='STRIPE';
UPDATE `payment_settings` SET `sort_order`=6 WHERE `id`='LAJAN_KAY';
UPDATE `payment_settings` SET `sort_order`=7 WHERE `id`='VIREMENT';

-- ── 51. Backfill snapshot livrezon pou kòmand ki deja gen yon address_id valid ──
-- (soti nan migration_order_delivery_snapshot.sql — san danje si `addresses` vid nan yon enstalasyon fre)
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

-- ============================================================
-- FINI — Baz done HorizonStore rebati ak tout done reyèl yo,
-- ak tout migrasyon ki te disperse yo kounye a entegre.
-- ============================================================