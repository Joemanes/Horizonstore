# Dosye SQL — HorizonStore

## Kisa ki chanje

Ansyen 16 fichye SQL yo te gaye e gen duplika ladan yo. Yo tout kounye a nan
`archive_old_migrations/` (gade istwa a si ou bezwen l), ranplase pa **2 fichye**:

### 1. `master_schema.sql`
Schema + done konplè pou yon **enstalasyon fre**. Sèvi ak li si w ap monte
HorizonStore sou yon sèvè/machin ki gen yon baz done vid.

⚠️ **PA kouri l sou yon baz done ki gen done ladan deja** — li gen `INSERT`
ak Primary Key ki fikse, l ap kraze sou duplika.

### 2. `upgrade_patch.sql`
Sèl fichye pou kouri **yon sèl fwa** sou baz done ki **deja ap fonksyone**
(sa a se ka ou a). Li idempotan (`IF NOT EXISTS` toupatou) — san danje si w
kouri l 2 fwa pa erè. Li ranmase tout chanjman ki te disperse nan ansyen
fichye yo:

- `orders`: `cancelled_at`, `cancel_reason`, 12 kolòn `ship_*` (snapshot
  livrezon), statu `CANCELLED` nan `payment_status`
- `sellers`: `stripe_connect_id`, `stripe_connect_status`,
  **`registration_fee_amount`, `has_patent`** (obligatwa pou nouvo etap
  frè enskripsyon nan `application.php`)
- `wallet_payment_methods`: `STRIPE_CONNECT` nan enum `type`
- `withdrawal_requests`: `stripe_transfer_id`
- Tab `deposit_requests` (antye)
- `admin_logs`: `actor_type`, `actor_name`
- `support_tickets`: kolòn + endèks manke
- Tab `site_appearance` (antye)
- `payment_settings`: ligne `NATCASH_API`, `sort_order` korije

## Kisa pou fè

1. Fè yon **backup** baz done w la anvan.
2. Kouri `upgrade_patch.sql` sou baz done ki deja egziste a (phpMyAdmin oswa
   `mysql -u... -p... horizonstore < upgrade_patch.sql`).
3. Si gen erè, voye mesaj erè a — chak `ALTER`/`CREATE` idempotan, kidonk yon
   erè vle di gen yon lòt bagay ki pa matche (non tab/kolòn diferan).

## Nòt sou `database.sql` (nan archive)

Fichye sa a se aktyèlman yon **konfigirasyon PHP**, pa yon fichye SQL — li te
antre nan dosye `sql/` pa erè. Vrè fichye konfigirasyon baz done a se
`config/database.php`. Li san danje pou efase l nèt si w vle.
