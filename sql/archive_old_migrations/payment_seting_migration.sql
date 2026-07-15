-- ══════════════════════════════════════════════════════
--  HorizonStore — Payment Settings Migration
--  Kouri yon sèl fwa nan BD ou a
-- ══════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS payment_settings (
    id          VARCHAR(50)  PRIMARY KEY,
    label       VARCHAR(100) NOT NULL,
    icon        VARCHAR(10)  NOT NULL DEFAULT '💳',
    type        VARCHAR(20)  NOT NULL DEFAULT 'manual',
    currency    VARCHAR(5)   NOT NULL DEFAULT 'HTG',
    is_active   TINYINT(1)   NOT NULL DEFAULT 0,
    phone       VARCHAR(30)  DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    requires_screenshot TINYINT(1) NOT NULL DEFAULT 1,
    api_key     VARCHAR(255) DEFAULT NULL,
    api_secret  VARCHAR(255) DEFAULT NULL,
    api_mode    VARCHAR(10)  DEFAULT 'sandbox',
    webhook_url VARCHAR(255) DEFAULT NULL,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO payment_settings
    (id, label, icon, type, currency, is_active, phone, description, requires_screenshot, api_key, api_secret, api_mode, sort_order)
VALUES
('MONCASH_API', 'MonCash',             '📱', 'api',    'HTG', 0, NULL, 'Pèman dirèk via API MonCash Digicel', 0, '', '', 'sandbox', 1),
('MONCASH',     'MonCash (Manyèl)',    '📱', 'manual', 'HTG', 1, '',   'Voye screenshot konfirmasyon',        1, NULL, NULL, NULL, 2),
('NATCASH',     'NatCash',             '🟠', 'manual', 'HTG', 1, '',   'Voye screenshot konfirmasyon',        1, NULL, NULL, NULL, 3),
('LAJAN_KAY',   'Lajan Kach',          '💵', 'manual', 'HTG', 1, NULL, 'Pèman alò livrezon',                  0, NULL, NULL, NULL, 4),
('VIREMENT',    'Virement Bancaire',   '🏦', 'manual', 'HTG', 0, NULL, 'Vire nan kont bank magazen an',       1, NULL, NULL, NULL, 5),
('STRIPE',      'Carte Bancaire',      '💳', 'api',    'USD', 0, NULL, 'Visa, Mastercard, Amex via Stripe',   0, '', '', 'sandbox', 6)
ON DUPLICATE KEY UPDATE id=id;