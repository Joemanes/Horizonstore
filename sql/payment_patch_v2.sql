-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Payment Patch v2
--  Ajoute NATCASH_API + STRIPE nan payment_settings
--  Kolòn BD nouvo: stripe_charge_id, stripe_customer_id
--
--  Kouri:  mysql -u root -p nom_baz_done < sql/payment_patch_v2.sql
-- ══════════════════════════════════════════════════════════════

-- 1. Kolòn stripe_charge_id nan orders (si pa egziste)
ALTER TABLE `orders`
    ADD COLUMN IF NOT EXISTS `stripe_charge_id`
        VARCHAR(100) NULL DEFAULT NULL
        COMMENT 'Stripe Charge ID (ch_xxx)';

-- 2. Kolòn stripe_customer_id nan users (si pa egziste)
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `stripe_customer_id`
        VARCHAR(100) NULL DEFAULT NULL
        COMMENT 'Stripe Customer ID (cus_xxx)';

-- 3. Insere NATCASH_API
INSERT INTO `payment_settings`
    (`id`,`label`,`description`,`icon`,`type`,`currency`,
     `requires_screenshot`,`is_active`,`sort_order`,
     `api_key`,`api_secret`,`api_mode`,`phone`,`created_at`,`updated_at`)
VALUES (
    'NATCASH_API',
    '🟠 NatCash',
    'Pèman otomatik via pòtal NatCash (Natcom)',
    '🟠','api','HTG', 0, 0, 3,
    '{"partnerCode":"","functionCode":"","username":"","privateKey":""}',
    '','sandbox','',NOW(),NOW()
)
ON DUPLICATE KEY UPDATE
    `label`=VALUES(`label`), `type`=VALUES(`type`),
    `sort_order`=VALUES(`sort_order`), `updated_at`=NOW();

-- 4. Insere STRIPE
INSERT INTO `payment_settings`
    (`id`,`label`,`description`,`icon`,`type`,`currency`,
     `requires_screenshot`,`is_active`,`sort_order`,
     `api_key`,`api_secret`,`api_mode`,`phone`,`created_at`,`updated_at`)
VALUES (
    'STRIPE',
    '💳 Carte Bancaire',
    'Visa / Mastercard / Amex — USD (Stripe)',
    '💳','api','USD', 0, 0, 4,
    '','','sandbox','',NOW(),NOW()
)
ON DUPLICATE KEY UPDATE
    `label`=VALUES(`label`), `type`=VALUES(`type`),
    `sort_order`=VALUES(`sort_order`), `updated_at`=NOW();

-- 5. Mete ajou sort_order
UPDATE `payment_settings` SET `sort_order`=1 WHERE `id`='MONCASH_API';
UPDATE `payment_settings` SET `sort_order`=2 WHERE `id`='MONCASH';
UPDATE `payment_settings` SET `sort_order`=3 WHERE `id`='NATCASH_API';
UPDATE `payment_settings` SET `sort_order`=4 WHERE `id`='NATCASH';
UPDATE `payment_settings` SET `sort_order`=5 WHERE `id`='STRIPE';
UPDATE `payment_settings` SET `sort_order`=6 WHERE `id`='LAJAN_KAY';
UPDATE `payment_settings` SET `sort_order`=7 WHERE `id`='VIREMENT';

-- Verifye
SELECT id, label, type, currency, is_active, api_mode, sort_order
FROM `payment_settings` ORDER BY sort_order;
