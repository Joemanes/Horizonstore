-- ═══════════════════════════════════════════════════════════════════
-- FIX: Enfòmasyon livrezon (adrès) ki disparèt nan Detay Kòmand
--
-- KÒZ PWOBLÈM:
-- Admin ak Vandè yo t'ap li adrès livrezon an DIRÈKTEMAN nan tab
-- `addresses` via `orders.address_id` (LEFT JOIN). Men `addresses.id`
-- gen yon Foreign Key `ON DELETE SET NULL` sou `orders.address_id`.
-- Kidonk, si yon kliyan efase oswa ranplase adrès li a apre li fin
-- pase yon kòmand, `orders.address_id` vin NULL — e tout enfòmasyon
-- livrezon (non, telefòn, vil, depatman, adrès) disparèt pou TOUT
-- moun ki gade kòmand lan: Admin, Vandè, e menm kliyan an.
--
-- SOLISYON:
-- Nou ajoute yon "snapshot" (kopi fiks) nan tab `orders` ki sove
-- enfòmasyon livrezon an jan li te ye NAN MOMAN kòmand lan te fèt.
-- Konsa, menm si kliyan an efase/modifye adrès li apre, kòmand lan
-- toujou gen enfòmasyon livrezon li yo, san yo pa depann de tab
-- `addresses` ankò.
-- ═══════════════════════════════════════════════════════════════════

ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `ship_full_name`  VARCHAR(150) DEFAULT NULL AFTER `address_id`,
  ADD COLUMN IF NOT EXISTS `ship_id_name`    VARCHAR(255) DEFAULT NULL AFTER `ship_full_name`,
  ADD COLUMN IF NOT EXISTS `ship_phone`      VARCHAR(30)  DEFAULT NULL AFTER `ship_id_name`,
  ADD COLUMN IF NOT EXISTS `ship_phone_call` VARCHAR(25)  DEFAULT NULL AFTER `ship_phone`,
  ADD COLUMN IF NOT EXISTS `ship_whatsapp`   VARCHAR(25)  DEFAULT NULL AFTER `ship_phone_call`,
  ADD COLUMN IF NOT EXISTS `ship_address`    VARCHAR(255) DEFAULT NULL AFTER `ship_whatsapp`,
  ADD COLUMN IF NOT EXISTS `ship_street`     VARCHAR(255) DEFAULT NULL AFTER `ship_address`,
  ADD COLUMN IF NOT EXISTS `ship_house_no`   VARCHAR(50)  DEFAULT NULL AFTER `ship_street`,
  ADD COLUMN IF NOT EXISTS `ship_quarter`    VARCHAR(150) DEFAULT NULL AFTER `ship_house_no`,
  ADD COLUMN IF NOT EXISTS `ship_city`       VARCHAR(100) DEFAULT NULL AFTER `ship_quarter`,
  ADD COLUMN IF NOT EXISTS `ship_department` VARCHAR(100) DEFAULT NULL AFTER `ship_city`,
  ADD COLUMN IF NOT EXISTS `ship_notes`      TEXT         DEFAULT NULL AFTER `ship_department`;

-- Backfill: pou kòmand ki DEJA gen yon address_id valid kounye a,
-- kopye done ki egziste yo kounye a nan snapshot la (poutèt pa pèdi
-- sa nou toujou gen aksè a). Kòmand ki address_id te ALREADY NULL
-- (done ki deja pèdi) pa ka rekipere — pa gen fason pou konnen adrès
-- yo te ye anvan.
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