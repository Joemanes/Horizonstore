# 🛒 HorizonStore — Platfòm E-Commerce Ayiti

Platfòm multi-vandè ki sipòte Kreyòl Ayisyen, Fransè, Anglè, ak Panyòl.

---

## ✅ Sa ki nan Pwojè a

| Zona | Statut |
|------|--------|
| Auth (Login, Register, Google, Facebook, OTP) | ✅ Konplè |
| Pèman MonCash (manyèl + API) | ✅ Konplè |
| Pèman NatCash | ✅ Konplè |
| Pèman Stripe | ✅ Konplè (kle LIVE obligatwa pou pwodiksyon) |
| Espas Vandè (dashboard, pwodui, kòmand, wallet) | ✅ Konplè |
| Admin Dashboard (users, produi, kòmand, retrè, koupon, newsletter) | ✅ Konplè |
| Paj Edit Pwodui (vandè) | ✅ Konplè |
| Paj Review Kliyan | ✅ Konplè |
| Notifikasyon WhatsApp + SMS | ✅ Prèt (kle .env obligatwa) |
| PWA Icons | ✅ Kreye |
| 4 Lang (ht/fr/en/es) | ✅ Konplè |

---

## 🚀 Entalasyon Rapid (Localhost/XAMPP)

### 1. Kopi Fichye yo
```bash
# Mete dosye horizonstore/ nan htdocs/ (XAMPP) oswa www/ (WAMP)
```

### 2. Kreye Baz Done
```sql
-- Ouvri phpMyAdmin → Kreye BD "horizonstore"
-- Enpòte: sql/full.sql
```

### 3. Konfigire .env
```bash
cp .env.example .env
# Ouvri .env epi ranpli valè yo (wè seksyon pi ba a)
```

### 4. Verifye Konfigirasyon
```
http://localhost:8080/horizonstore/setup_check.php
```

---

## 🔑 Konfigirasyon .env

```env
# Baz Done
DB_HOST=localhost
DB_NAME=horizonstore
DB_USER=root
DB_PASS=

# URL (CHANJE pou domèn reyèl ou!)
SITE_URL=http://localhost:8080/horizonstore

# Google OAuth — https://console.cloud.google.com
GOOGLE_CLIENT_ID=...
GOOGLE_CLIENT_SECRET=...

# Facebook OAuth — https://developers.facebook.com
FB_APP_ID=...
FB_APP_SECRET=...

# Stripe — https://dashboard.stripe.com/apikeys
# Test: sk_test_... | Live: sk_live_...
STRIPE_SECRET_KEY=sk_live_...
STRIPE_PUBLIC_KEY=pk_live_...

# WhatsApp Cloud API — https://developers.facebook.com/apps
WA_TOKEN=...
WA_PHONE_ID=...

# Twilio SMS — https://www.twilio.com
TWILIO_SID=...
TWILIO_TOKEN=...
TWILIO_FROM=+1xxxxxxxxxx

# MonCash
MONCASH_CLIENT_ID=...
MONCASH_CLIENT_SECRET=...
MONCASH_IS_LIVE=false   # → true pou pwodiksyon

# Rezo Sosyal
FACEBOOK_URL=https://facebook.com/votrepaj
INSTAGRAM_URL=https://instagram.com/votrepaj
WHATSAPP_URL=https://wa.me/50912345678
```

---

## 🌐 Pwodiksyon (Hosting Reyèl)

1. **Chanje SITE_URL** pou domèn ou a (`https://votresite.com`)
2. **Stripe kle LIVE** (`sk_live_...` / `pk_live_...`)
3. **MonCash MONCASH_IS_LIVE=true**
4. **Efase** `setup_check.php` ak `moncash_diagnostic.php`
5. Aktive **HTTPS** (SSL obligatwa pou pèman)
6. Mete `APP_ENV=production` nan `.env`

---

## 📁 Estrikti Pwojè

```
horizonstore/
├── admin/          # Dashboard Admin
├── seller/         # Espas Vandè
├── customer/       # Espas Kliyan
├── frontend/       # Paj Piblik (pwodui, checkout...)
├── backend/        # API, auth, helpers
├── config/         # database.php, mail.php
├── lang/           # ht.php, fr.php, en.php, es.php
├── sql/            # full.sql (schéma konplè)
├── assets/         # CSS, JS, imaj, icons PWA
├── moncashPay/     # Entegrasyon MonCash
├── php_natcash/    # Entegrasyon NatCash
├── .env            # Sekrè (PA push nan Git!)
└── setup_check.php # Verifikasyon (efase apre setup)
```

---

## 👤 Kont Admin Default

Apre enpòtasyon SQL a, kreye kont admin manyèlman:
```sql
INSERT INTO users (id, name, email, password, role, is_verified)
VALUES (UUID(), 'Admin', 'votre@email.com', '$2y$10$...', 'ADMIN', 1);
```
Oswa itilize `backend/create_admin.php` si li egziste.
