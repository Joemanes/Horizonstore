-- =============================================
-- HorizonStore — Migration: Cancel + Stock
-- Kouri sa yon sèl fwa nan phpMyAdmin
-- =============================================

-- Ajoute kolòn annulasyon nan tablo orders
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `cancelled_at`   DATETIME     DEFAULT NULL AFTER `delivered_at`,
  ADD COLUMN IF NOT EXISTS `cancel_reason`  VARCHAR(255) DEFAULT NULL AFTER `cancelled_at`;

