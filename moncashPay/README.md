# moncashPay — Bibliyotèk Pèman MonCash (Vèsyon Korije)

## 🐛 Bug yo ki te korije

| Bug | Kòz | Kòreksyon |
|-----|-----|-----------|
| `Undefined array key "idItem"` | `exec.php` te mande `$_POST['idItem']` ki pa t janm nan fòm la | `exec.php` kounye a sèlman bezwen `amount` + `orderId` |
| `Maximum execution time 120s` | Zéro timeout sou curl — boucle san fen si API pa reponn | `CURLOPT_TIMEOUT=15s` + `CURLOPT_CONNECTTIMEOUT=8s` sou tout apèl curl |
| JSON invalide (`"orderId": ORD123abc`) | Heredoc te mete valè string san guillemets | `json_encode()` otomatikman pwoteje tout string |
| `getDetailsOfTransaction` retounen string | Retounen `$resp['payment']['reference']` olye tableau konplè | Retounen `$resp` antye |
| Paj blan si API echwe | Zéro gestion erè — kliyan wè paj blan | Paj erè bèl ak bouton "Tounen Eseye Ankò" |

---

## ⚠️ 504 Gateway Time-out sou Sèvè Online

**Pwoblèm:** Anpil sèvè ospitay (InfinityFree, 000webhost, fantaweb.rf.gd, etc.)
**bloke** koneksyon HTTPS sortant (`curl`) pou pwoteje sèvè a.

MonCash bezwen `curl` pou:
1. `generateToken()` → `moncashbutton.digicelgroup.com/Api/oauth/token`
2. `postPayment()` → `moncashbutton.digicelgroup.com/Api/v1/CreatePayment`

Si sèvè a bloke curl → **504 Time-out** oswa **koneksyon refize**.

### ✅ Solisyon

#### Opsyon A — Chanje Ospitay (pi bon)
Pran yon ospitay ki pèmèt curl sortant:
| Ospitay | Curl | Prix |
|---------|------|------|
| **Hostinger** | ✅ | ~$3/mwa |
| **Namecheap** | ✅ | ~$3/mwa |
| **DigitalOcean** | ✅ | $6/mwa |
| **Render.com** | ✅ | Gratis |
| **Railway.app** | ✅ | Gratis |
| InfinityFree | ❌ bloke | Gratis |
| 000webhost | ❌ bloke | Gratis |
| fantaweb.rf.gd | ❌ bloke | Gratis |

#### Opsyon B — Kontakte Ospitay Ou
Voye yon tikè ba yo:
> "Mwen bezwen pèmèt koneksyon HTTPS sortant (curl) pou API MonCash Digicel:
> `moncashbutton.digicelgroup.com` (port 443).
> Tanpri debloke IP/domèn sa a pou kont mwen."

#### Opsyon C — Verifye Localhost (XAMPP)
Si sèvè ou lokal (XAMPP) bloke curl tou, ouvri `php.ini`:
```ini
; Retire sèg nan liy sa a:
extension=curl
```
Epi asire `openssl` aktif:
```ini
extension=openssl
```
Redémarè Apache apre chanjman.

---

## 📁 Fichye yo

```
moncashPay/
├── config.php            ← Kredentyèl MonCash + URL retou
├── MoncashManager.php    ← Klas prinsipal (curl + API calls)
├── controller.php        ← Fonksyon: configMoncash() + returnUrl()
├── exec.php              ← Pwen antre peman (appelè pa fòm HTML la)
├── customReturnUrl.php   ← URL retou MonCash (konfigire nan Merchant Portal)
└── README.md             ← Sa w ap li a
```

---

## 🔌 Entegrasyon rapid

### 1. Konfigire `config.php`
```php
$clientId     = 'KLIENTID-OU';      // Admin MonCash → API Keys
$clientSecret = 'SEKRÈKLE-OU';
$isLive       = false;              // true pou pwoduksyon
$returnUrlBackHome = 'merci.php';   // Paj apre peman
```

### 2. Fòm HTML ou
```html
<form action="moncashPay/exec.php" method="POST">
  <input type="hidden" name="amount"  value="<?= $montanHTG ?>">
  <input type="hidden" name="orderId" value="<?= $numeroKomand ?>">
  <input type="hidden" name="phone"   value="<?= $telefonKliyan ?>">
  <button type="submit">Peye ak MonCash</button>
</form>
```

### 3. Konfigire Alert URL nan Merchant Portal
Ale nan **https://moncashbutton.digicelgroup.com/merchant** →
Settings → Alert URL:
```
https://DOMÈN-OU.com/moncashPay/customReturnUrl.php
```

### 4. Tès Sandbox
- Kredentyèl sandbox ou nan `config.php` (`isLive = false`)
- Nimewo tès: `509-XXXX-XXXX` (nenpòt nimewo Digicel)
- PIN tès: `1234`

---

## 🔍 Debogaj

Si peman echwe san mesaj: verifye **`error_log` PHP** ou (XAMPP: `xampp/apache/logs/error.log`).
Log yo ap montre:
```
[MonCash] generateToken HTTP 401 — {"error":"Unauthorized"}   ← Cle mal
[MonCash] generateToken cURL error: Connection timed out      ← Sèvè bloke curl
[MonCash] postPayment: token manke. Response: {"errors":[...]} ← Pwoblèm API
```
