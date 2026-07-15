-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Migration: Konekte Sub-Admin (Sipò/Retrait/Depo)
--  Kouri yon sèl fwa sou baz de done ou a (phpMyAdmin > Import,
--  oswa SQL tab > kole tout fichye a > Go).
--
--  Sa li fè:
--   1. Ajoute koloum sou admin_logs pou byen idantifye SI se yon
--      Admin konplè OSWA yon Sous-Admin ki fè chak aksyon (epi
--      anrejistre non Sous-Admin an menm si li pa nan tab `users`).
--   2. Garanti tab support_tickets gen tout koloum sistèm sipò a
--      bezwen (si yo pa la deja — sa pa kraze anyen si yo la deja).
--
--  ⚠️ Sa mande MySQL 8.0.29+ oswa MariaDB 10.0+ (pou "IF NOT EXISTS"
--  sou ADD COLUMN). Si w gen yon vèsyon pi ansyen e li bay erè,
--  retire mo "IF NOT EXISTS" yo epi kouri sèlman liy ki manke yo.
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `admin_logs`
  ADD COLUMN IF NOT EXISTS `actor_type` ENUM('ADMIN','SUB_ADMIN') NOT NULL DEFAULT 'ADMIN' AFTER `admin_id`,
  ADD COLUMN IF NOT EXISTS `actor_name` VARCHAR(150) NULL AFTER `actor_type`;

ALTER TABLE `support_tickets`
  ADD COLUMN IF NOT EXISTS `phone`       VARCHAR(30)  NULL AFTER `email`,
  ADD COLUMN IF NOT EXISTS `user_id`     VARCHAR(36)  NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `is_read`     TINYINT(1)   NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `admin_reply` TEXT         NULL AFTER `is_read`,
  ADD COLUMN IF NOT EXISTS `replied_at`  DATETIME     NULL AFTER `admin_reply`;

-- Endèks pou pi vit pou rechèch/filtraj nan paj support.php la
ALTER TABLE `support_tickets`
  ADD INDEX IF NOT EXISTS `idx_st_status` (`status`),
  ADD INDEX IF NOT EXISTS `idx_st_isread` (`is_read`),
  ADD INDEX IF NOT EXISTS `idx_st_userid` (`user_id`);
