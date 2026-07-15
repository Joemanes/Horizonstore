-- ════════════════════════════════════════════════════════════
-- HorizonStore — Migrasyon Stripe Connect (Retrait Otomatik)
-- Kouri sa YON SÈL FWA nan phpMyAdmin → onglet SQL → Exécuter
-- ════════════════════════════════════════════════════════════

-- 1) Swiv estati kont Stripe Connect chak vandè
ALTER TABLE sellers
  ADD COLUMN stripe_connect_id VARCHAR(255) DEFAULT NULL,
  ADD COLUMN stripe_connect_status ENUM('NONE','ONBOARDING','ACTIVE','RESTRICTED') NOT NULL DEFAULT 'NONE';

-- 2) Ajoute STRIPE_CONNECT kòm yon tip metòd peman valab
ALTER TABLE wallet_payment_methods
  MODIFY type ENUM('MONCASH','NATCASH','BANK_HAITI','MASTERCARD','WISE','UNICARTE','BUH','STRIPE_CONNECT','OTHER') NOT NULL;

-- 3) Konsève referans transfè Stripe la sou chak demann retrait
ALTER TABLE withdrawal_requests
  ADD COLUMN stripe_transfer_id VARCHAR(255) DEFAULT NULL;