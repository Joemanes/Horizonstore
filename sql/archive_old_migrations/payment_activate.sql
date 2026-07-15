-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Aktive 3 Metòd Pèman API
--  Kouri: mysql -u root -p horizonstore < sql/payment_activate.sql
-- ══════════════════════════════════════════════════════════════

-- Aktive MONCASH_API ak credentials tès
UPDATE payment_settings
SET is_active  = 1,
    api_key    = 'f5f7f7d57e3ea2b83d0fd45261823406',
    api_secret = 'oHrr4tbnB1PH0uz6VQNUvTeydty8B7VQuyTERaLfENbesxsoW0tsX_m1ptsmC4IE',
    api_mode   = 'sandbox'
WHERE id = 'MONCASH_API';

-- Aktive NATCASH_API
INSERT INTO payment_settings (id, label, description, icon, type, currency,
     requires_screenshot, is_active, sort_order, api_key, api_secret, api_mode)
VALUES ('NATCASH_API','🟠 NatCash','Pèman via pòtal NatCash','🟠','api','HTG',0,1,3,
    '{"partnerCode":"","functionCode":"","username":"","privateKey":""}','','sandbox')
ON DUPLICATE KEY UPDATE is_active=1, sort_order=3;

-- Aktive STRIPE — ranpli STRIPE_PUBLIC_KEY ak STRIPE_SECRET_KEY ou yo nan panèl admin la
INSERT INTO payment_settings (id, label, description, icon, type, currency,
     requires_screenshot, is_active, sort_order, api_key, api_secret, api_mode)
VALUES ('STRIPE','💳 Carte Bancaire','Visa / Mastercard / Amex','💳','api','USD',0,1,4,
    '','','sandbox')
ON DUPLICATE KEY UPDATE
    is_active  = 1,
    api_key    = IF(api_key='' OR api_key IS NULL, '', api_key),
    api_secret = IF(api_secret='' OR api_secret IS NULL, '', api_secret);

-- Mete lòd bon
UPDATE payment_settings SET sort_order=1 WHERE id='MONCASH_API';
UPDATE payment_settings SET sort_order=2 WHERE id='MONCASH';
UPDATE payment_settings SET sort_order=3 WHERE id='NATCASH_API';
UPDATE payment_settings SET sort_order=4 WHERE id='NATCASH';
UPDATE payment_settings SET sort_order=5 WHERE id='STRIPE';
UPDATE payment_settings SET sort_order=6 WHERE id='LAJAN_KAY';
UPDATE payment_settings SET sort_order=7 WHERE id='VIREMENT';

-- Verifye
SELECT id, label, type, is_active, api_mode,
       IF(api_key != '', 'OUI ✓', 'VID ✗') as has_key,
       IF(api_secret != '', 'OUI ✓', 'VID ✗') as has_secret
FROM payment_settings ORDER BY sort_order;

-- ── Ajoute PENDING_MC, PENDING_NC, PENDING_STR, FAILED si pa nan ENUM ──
-- (Kouri sa si ou gen erè "Data truncated" pou payment_status)
ALTER TABLE `orders`
  MODIFY COLUMN `payment_status`
    ENUM('PENDING','PENDING_MC','PENDING_NC','PENDING_STR','PAID','FAILED','REFUNDED','CANCELLED')
    NOT NULL DEFAULT 'PENDING';
