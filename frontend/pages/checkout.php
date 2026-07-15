<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../config/payment_methods.php';
requireLogin();
$pageTitle = 'Kòmann — HorizonStore';

$db   = getDB();
$user = currentUser();
$cart = getCart();

// ── Retry peman pou kòmann ki deja kreye (MonCash/NatCash retounen) ──
if (!empty($_GET['retry_order'])) {
    $retryId = trim($_GET['retry_order']);
    $retryStmt = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=? AND payment_status IN ('PENDING','PENDING_MC','PENDING_NC')");
    $retryStmt->execute([$retryId, $user['id']]);
    $retryOrder = $retryStmt->fetch();
    if ($retryOrder) {
        // Kòmann PENDING egziste — montre paj checkout nòmal
        // (paj la ap chaje nòmal, sèlman yo ka chanje metòd pèman)
        // Si yo resoumèt: redirijman dirèk ak menm kòmann an
    }
}

$retryOrderData = null;  // Kòmann PENDING pou retry (replase $cart nan affichage)

if (empty($cart)) {
    // Verifye si gen yon retry_order PENDING — pèmèt aksè menm si panye vid
    $hasRetry = false;
    if (!empty($_GET['retry_order'])) {
        $rStmt = $db->prepare("SELECT o.*, a.full_name, a.phone, a.address, a.city, a.department
                                FROM orders o
                                LEFT JOIN addresses a ON a.id = o.address_id
                                WHERE o.id=? AND o.user_id=?
                                  AND o.payment_status IN ('PENDING','PENDING_MC','PENDING_NC')");
        $rStmt->execute([trim($_GET['retry_order']), $user['id']]);
        $retryOrderData = $rStmt->fetch();
        $hasRetry = (bool)$retryOrderData;

        if ($retryOrderData) {
            // Chaje atik kòmann yo pou sidebar rezime
            $riStmt = $db->prepare("
                SELECT oi.*, p.title, p.price,
                       (SELECT pi.image_url FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.sort_order LIMIT 1) as image
                FROM order_items oi
                JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = ?
            ");
            $riStmt->execute([$retryOrderData['id']]);
            $retryItems = $riStmt->fetchAll();

            // Mete subtotal/discount korrèk pou kòmann eksistan an
            $subtotal = $retryOrderData['subtotal'];
            $discount = $retryOrderData['discount'];
            $shippingFee = $retryOrderData['shipping_cost'];
        }
    }
    if (!$hasRetry) {
        setFlash('error', 'Panye ou vid.');
        header("Location: " . SITE_URL . "/frontend/pages/cart.php"); exit;
    }
}

// ── Verifye stock (tout tan, kèlkeswa aksyon POST la) ─────────
// Sa fè mesaj avètisman an rete afiche pandan pwoblèm nan la,
// menm si moun nan klike "Aplike" koupon oswa nenpòt lòt bouton.
function checkCartStock(array $cart, $db): array {
    $errors = [];
    foreach ($cart as $item) {
        $pStmt = $db->prepare("SELECT id, title, stock FROM products WHERE id=? AND is_active=1 AND admin_blocked=0");
        $pStmt->execute([$item['id']]);
        $prod = $pStmt->fetch();
        if (!$prod) {
            $errors[] = ['msg' => '❌ Pwodui "' . htmlspecialchars($item['title'] ?? 'Enkoni') . '" pa disponib ankò.'];
            continue;
        }
        $stock = (int)$prod['stock'];
        $qty   = (int)($item['qty'] ?? 1);
        if ($stock < 2 && $qty > $stock) {
            if ($stock <= 0) {
                $errors[] = ['msg' => '❌ "' . htmlspecialchars($prod['title']) . '" — Epwize (0 an stock).'];
            } else {
                $errors[] = [
                    'msg'     => '⚠️ "' . htmlspecialchars($prod['title']) . '" — Sèlman ' . $stock . ' rete. Ou pa ka kòmande plis pase sa.',
                    'cartKey' => $item['cart_key'] ?? '',
                    'stock'   => $stock,
                ];
            }
        } elseif ($qty > $stock) {
            $errors[] = [
                'msg'     => '⚠️ "' . htmlspecialchars($prod['title']) . '" — Stock disponib: ' . $stock . '. Ou mande ' . $qty . '. Redwi kantite a.',
                'cartKey' => $item['cart_key'] ?? '',
                'stock'   => $stock,
            ];
        }
    }
    return $errors;
}
$stockErrors = !empty($retryOrderData) ? [] : checkCartStock($cart, $db);

$error = '';

// Chaje adrès yo
$addresses = $db->prepare("SELECT * FROM addresses WHERE user_id=? ORDER BY is_default DESC");
$addresses->execute([$user['id']]);
$addresses = $addresses->fetchAll();

// Chaje zòn livrezon (tout — filtre ap fèt nan JS)
$zones = $db->query("SELECT * FROM shipping_zones WHERE is_active=1 ORDER BY name")->fetchAll();

// Depatman default itilizatè a (pou pre-filtre)
$defaultDept = '';
foreach ($addresses as $a) {
    if ($a['is_default']) { $defaultDept = $a['department']; break; }
}
if (empty($defaultDept) && !empty($addresses)) {
    $defaultDept = $addresses[0]['department'];
}

// Kalkile total
$subtotal    = getCartTotal();
$shippingFee = 0;
$discount    = 0;
$couponMsg   = '';

// Aplike koupon si genyen nan sesyon
if (!empty($_SESSION['checkout_coupon'])) {
    $cp = applyCoupon($_SESSION['checkout_coupon'], $user['id'], $subtotal, array_sum(array_column($cart, 'qty')));
    if ($cp['valid']) { $discount = $cp['discount']; }
}

// ── Fonksyon jenere nimewo kòmand ──────────────────────────
function generateOrderNumber(string $productTitle, string $firstName): string {
    $prod  = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $productTitle), 0, 2));
    if (strlen($prod) < 2) $prod = str_pad($prod, 2, 'X');
    $first = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $firstName), 0, 3));
    if (strlen($first) < 3) $first = str_pad($first, 3, 'X');
    $date = date('dm');
    return 'ORD:' . $date . $prod . $first;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // ── Aplike koupon ──────────────────────────────────────
    if (isset($_POST['apply_coupon'])) {
        $code = strtoupper(trim($_POST['coupon_code'] ?? ''));
        $cp   = applyCoupon($code, $user['id'], $subtotal, array_sum(array_column($cart, 'qty')));
        if ($cp['valid']) {
            $_SESSION['checkout_coupon'] = $code;
            $discount  = $cp['discount'];
            $couponMsg = '✅ Koupon aplike — -HTG ' . number_format($discount, 2);
        } else {
            $couponMsg = '❌ ' . $cp['msg'];
        }
    }

    // ── Soumèt kòmann ─────────────────────────────────────
    elseif (isset($_POST['place_order'])) {
        $addressId = $_POST['address_id']     ?? '';
        $payMethod    = $_POST['payment_method'] ?? '';

        // ── Si retry_order: redirijman dirèk san kreye kòmann nèf ──────
        $retryOrderId = trim($_POST['retry_order_id'] ?? '');
        if ($retryOrderId && $payMethod) {
            $rChk = $db->prepare("SELECT * FROM orders WHERE id=? AND user_id=? AND payment_status IN ('PENDING','PENDING_MC','PENDING_NC')");
            $rChk->execute([$retryOrderId, $user['id']]);
            $rOrder = $rChk->fetch();
            if ($rOrder) {
                // Mete ajou metòd pèman si chanje
                $db->prepare("UPDATE orders SET payment_method=? WHERE id=?")->execute([$payMethod, $retryOrderId]);
                if ($payMethod === 'MONCASH_API') {
                    header("Location: " . SITE_URL . "/backend/payments/moncash_pay.php?order_id=" . $retryOrderId); exit;
                }
                if ($payMethod === 'NATCASH_API') {
                    header("Location: " . SITE_URL . "/backend/payments/natcash_pay.php?order_id=" . $retryOrderId); exit;
                }
                if ($payMethod === 'STRIPE') {
                    header("Location: " . SITE_URL . "/backend/payments/stripe_payment.php?order_id=" . $retryOrderId); exit;
                }
            }
        }
        $moncashPhone = preg_replace('/\D/', '', trim($_POST['moncash_phone'] ?? ''));
        $zone      = $_POST['shipping_zone']  ?? '';
        $newName   = trim($_POST['new_name']  ?? '');
        $newPhone  = trim($_POST['new_phone'] ?? '');
        $newAddr   = trim($_POST['new_addr']  ?? '');
        $newCity   = trim($_POST['new_city']  ?? '');
        $newDept   = $_POST['new_dept']       ?? '';

        if ($addressId === 'new') {
            if (!$newName || !$newPhone || !$newAddr || !$newCity || !$newDept) {
                $error = 'Ranpli tout champ adrès yo.';
            } else {
                $aid = uuid();
                $db->prepare("INSERT INTO addresses (id,user_id,full_name,phone,address,city,department) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$aid, $user['id'], $newName, $newPhone, $newAddr, $newCity, $newDept]);
                $addressId = $aid;
            }
        }

        foreach ($zones as $z) {
            if ($z['id'] == $zone) { $shippingFee = $z['price']; break; }
        }

        if (!$error) {
            if (!$addressId || !$payMethod || !$zone) {
                $error = 'Chwazi adrès, metòd pèman ak zòn livrezon.';
            } else {
                // ── Re-verifye stock la fre (nan ka li chanje depi paj la chaje) ──
                $stockErrors = checkCartStock($cart, $db);
                if (!empty($stockErrors)) {
                    $error = implode('<br>', array_column($stockErrors, 'msg'));
                }
            }
        }

        if (!$error) {
            if (!$addressId || !$payMethod || !$zone) {
                $error = 'Chwazi adrès, metòd pèman ak zòn livrezon.';
            } else {
                $total   = $subtotal + $shippingFee - $discount;
                $orderId = uuid();

                $firstCartItem   = reset($cart);
                $firstProdTitle  = $firstCartItem['title'] ?? 'PR';
                $clientFirstName = $user['prenom'] ?? $user['name'] ?? 'USR';
                $orderNumber     = generateOrderNumber($firstProdTitle, $clientFirstName);

                // Assure unicite du numéro de commande (boucle jusqu'à trouver un libre)
                $existing = $db->prepare("SELECT COUNT(*) FROM orders WHERE order_number=?");
                $baseNumber = $orderNumber;
                $attempt = 0;
                do {
                    $checkNum = $attempt === 0 ? $baseNumber : $baseNumber . $attempt;
                    $existing->execute([$checkNum]);
                    $attempt++;
                } while ($existing->fetchColumn() > 0 && $attempt < 20);
                $orderNumber = $attempt <= 1 ? $baseNumber : $baseNumber . ($attempt - 1);

                // ── Pran yon "snapshot" (kopi fiks) adrès livrezon an ──
                // IMPÒTAN: nou kopye done adrès la DIRÈKTEMAN nan kòmand
                // lan (pa jis kenbe address_id). Konsa, si kliyan an
                // modifye oswa efase adrès li pita, kòmand sa a KENBE
                // enfòmasyon livrezon li yo — Admin ak Vandè ap toujou
                // ka wè yo.
                $addrSnap = $db->prepare("SELECT * FROM addresses WHERE id=?");
                $addrSnap->execute([$addressId]);
                $addrSnap = $addrSnap->fetch() ?: [];

                $db->prepare("
                    INSERT INTO orders
                        (id, order_number, user_id, status, total, subtotal, shipping_cost, discount,
                         coupon_code, payment_method, payment_status, address_id, moncash_phone,
                         ship_full_name, ship_id_name, ship_phone, ship_phone_call, ship_whatsapp,
                         ship_address, ship_street, ship_house_no, ship_quarter, ship_city,
                         ship_department, ship_notes)
                    VALUES (?, ?, ?, 'PENDING', ?, ?, ?, ?, ?, ?, 'PENDING', ?, ?,
                            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $orderId, $orderNumber, $user['id'],
                    $total, $subtotal, $shippingFee, $discount,
                    $_SESSION['checkout_coupon'] ?? null,
                    $payMethod, $addressId,
                    $payMethod === 'MONCASH_API' ? '509' . $moncashPhone : null,
                    $addrSnap['full_name']      ?? null,
                    $addrSnap['id_full_name']   ?? null,
                    $addrSnap['phone']          ?? null,
                    $addrSnap['phone_call']     ?? null,
                    $addrSnap['phone_whatsapp'] ?? null,
                    $addrSnap['address']        ?? null,
                    $addrSnap['street']         ?? null,
                    $addrSnap['house_number']   ?? null,
                    $addrSnap['quarter']        ?? null,
                    $addrSnap['city']           ?? null,
                    $addrSnap['department']     ?? null,
                    $addrSnap['notes']          ?? null,
                ]);

                foreach ($cart as $item) {
                    $prod = $db->prepare("SELECT seller_id FROM products WHERE id=?");
                    $prod->execute([$item['id']]);
                    $p = $prod->fetch();
                    if (!$p) continue;

                    $db->prepare("
                        INSERT INTO order_items
                            (id, order_id, product_id, seller_id, quantity, price, status, size, color)
                        VALUES (?, ?, ?, ?, ?, ?, 'PENDING', ?, ?)
                    ")->execute([
                        uuid(), $orderId, $item['id'], $p['seller_id'],
                        $item['qty'], $item['price'],
                        trim($item['size'] ?? ''), trim($item['color'] ?? ''),
                    ]);

                    $db->prepare("UPDATE products SET stock = stock - ? WHERE id = ?")
                       ->execute([$item['qty'], $item['id']]);
                }

                if (methodRequiresScreenshot($payMethod) && !empty($_FILES['payment_screenshot']['name'])) {
                    $sc = handleImageUpload('payment_screenshot');
                    if ($sc) {
                        $db->prepare("UPDATE orders SET payment_screenshot=? WHERE id=?")
                           ->execute([$sc, $orderId]);
                    }
                }

                if (isset($_SESSION['checkout_coupon'])) {
                    useCoupon($_SESSION['checkout_coupon'], $user['id']);
                    unset($_SESSION['checkout_coupon']);
                }

                checkAndIssueCoupon($user['id'], array_sum(array_column($cart, 'qty')));
                notifyOrderToSellers($orderId, $cart);

                $fraud = calculateFraudScore($user['id'], (float)$total, $addressId ?? '');
                if ($fraud['score'] > 0) {
                    $db->prepare("UPDATE orders SET fraud_score=?, fraud_flags=?, fraud_action=? WHERE id=?")
                       ->execute([
                           $fraud['score'],
                           json_encode($fraud['flags']),
                           $fraud['score'] >= 40 ? 'FLAGGED' : 'NONE',
                           $orderId
                       ]);
                }
                recordFraudAlert($user['id'], $orderId, $fraud);

                // API methods (MonCash, NatCash, Stripe): peman poko fèt, kòmand lan poko "konfime".
                // Notifikasyon reyèl "konfime" a ap voye pita, nan moncash_return.php / natcash_return.php /
                // stripe_process.php, sèlman APRE peman an verifye avèk siksè.
                $apiMethods = ['MONCASH_API', 'NATCASH_API', 'STRIPE'];
                if (in_array($payMethod, $apiMethods)) {
                    sendNotification(
                        'ORDER_PENDING_PAYMENT',
                        '🕒 Kòmann ' . $orderNumber . ' anrejistre',
                        'Kòmann ou a anrejistre. Nimewo: ' . $orderNumber . '. Fini peman an pou n ka konfime li.',
                        $user['id'], null, ['order_id' => $orderId]
                    );
                } else {
                    sendNotification(
                        'ORDER_CONFIRMED',
                        '✅ Kòmann ' . $orderNumber . ' konfime!',
                        'Kòmann ou a resevwa. Nimewo: ' . $orderNumber . '. Nou pral prepare l pou livrezon.',
                        $user['id'], null, ['order_id' => $orderId]
                    );
                }
                if (!in_array($payMethod, $apiMethods)) {
                    $_SESSION['cart'] = [];
                }

                if ($payMethod === 'MONCASH_API') {
                    header("Location: " . SITE_URL . "/backend/payments/moncash_pay.php?order_id=" . $orderId);
                    exit;
                }
                if ($payMethod === 'NATCASH_API') {
                    header("Location: " . SITE_URL . "/backend/payments/natcash_pay.php?order_id=" . $orderId);
                    exit;
                }
                if ($payMethod === 'STRIPE') {
                    header("Location: " . SITE_URL . "/backend/payments/stripe_payment.php?order_id=" . $orderId);
                    exit;
                }
                // Manual methods: cart already cleared above
                $_SESSION['cart'] = [];
                header("Location: " . SITE_URL . "/frontend/pages/order_confirmation.php?id=" . $orderId);
                exit;
            }
        }
    }
}

// ── Chaje metòd pèman aktif yo ────────────────────────────
$allPayMethods   = getActiveCheckoutMethods();
$moncashApiData  = $allPayMethods['MONCASH_API']  ?? null;
$natcashApiData  = $allPayMethods['NATCASH_API']  ?? null;
$stripeData      = $allPayMethods['STRIPE']        ?? null;
$apiKeys         = ['MONCASH_API', 'NATCASH_API', 'STRIPE'];
$otherPayMethods = array_filter($allPayMethods, fn($k) => !in_array($k, $apiKeys), ARRAY_FILTER_USE_KEY);

// Stripe public key pou JS
$stripePubKey = '';
if ($stripeData) {
    $stripeCreds  = getPaymentApiCredentials('STRIPE');
    $stripePubKey = $stripeCreds['api_key'] ?? '';
    // Si malgre tout kle yo toujou vid → kache Stripe nan UI (dènye filet sekirite)
    if (empty($stripePubKey) || empty($stripeCreds['api_secret'] ?? '')) {
        $stripeData   = null;
        $stripePubKey = '';
    }
}

include __DIR__ . '/../../frontend/components/header.php';
?>
<?php /* Stripe.js chaje nan stripe_payment.php sèlman */ ?>
<style>
/* ══════════════════════════════════
   CHECKOUT SHEIN-STYLE
   ══════════════════════════════════ */
.co-wrap {
  max-width: 1080px;
  margin: 0 auto;
  padding: 20px 16px 60px;
  display: grid;
  grid-template-columns: 1fr 340px;
  gap: 24px;
  align-items: start;
}
@media(max-width:860px) {
  .co-wrap { grid-template-columns: 1fr; }
}

.co-steps {
  grid-column: 1/-1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0;
  margin-bottom: 8px;
  font-size: .78rem;
  color: var(--gray);
}
.co-step { display: flex; align-items: center; gap: 5px; font-weight: 600; }
.co-step.active { color: var(--text); }
.co-step.done   { color: var(--gold); }
.co-sep { margin: 0 10px; color: var(--border-lt); font-size: .7rem; }

.co-card {
  background: var(--dark-2);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 20px 22px;
  margin-bottom: 16px;
}
.co-card-title {
  font-size: .95rem; font-weight: 700; color: var(--text);
  margin-bottom: 16px; padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 8px;
}
.co-card-title i { color: var(--gold); }

.co-opt {
  display: flex; align-items: flex-start; gap: 12px;
  padding: 13px 14px;
  border: 1.5px solid var(--border);
  border-radius: 9px; cursor: pointer;
  margin-bottom: 9px; transition: all .18s; position: relative;
}
.co-opt:hover { border-color: var(--border-lt); background: rgba(255,255,255,.02); }
.co-opt.selected, .co-opt:has(input:checked) {
  border-color: var(--gold);
  background: rgba(201,168,76,.05);
}
.co-opt input[type=radio] {
  accent-color: var(--gold); margin-top: 2px;
  flex-shrink: 0; width: 16px; height: 16px;
}
.co-opt-body  { flex: 1; min-width: 0; }
.co-opt-title { font-size: .88rem; font-weight: 600; color: var(--text); }
.co-opt-sub   { font-size: .76rem; color: var(--gray); margin-top: 2px; }
.co-opt-price { font-size: .88rem; font-weight: 700; color: var(--gold); margin-top: 3px; }
.co-opt-badge {
  position: absolute; top: 8px; right: 10px;
  font-size: .62rem; font-weight: 700;
  padding: 2px 7px; border-radius: 20px;
}

.pay-icon {
  width: 36px; height: 24px; border-radius: 4px;
  display: flex; align-items: center; justify-content: center;
  font-size: 1rem; flex-shrink: 0;
}

.co-sum {
  background: var(--dark-2); border: 1px solid var(--border);
  border-radius: 12px; padding: 20px;
  position: sticky; top: 80px;
}
.co-sum-title {
  font-size: .95rem; font-weight: 700; color: var(--text);
  margin-bottom: 14px; padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
}
.co-sum-item {
  display: flex; align-items: center; gap: 10px;
  padding: 8px 0;
  border-bottom: 1px solid rgba(255,255,255,.04);
}
.co-sum-item:last-of-type { border: none; }
.co-sum-item img {
  width: 52px; height: 52px; object-fit: cover;
  border-radius: 7px; flex-shrink: 0; border: 1px solid var(--border);
}
.co-sum-row {
  display: flex; justify-content: space-between; align-items: center;
  padding: 7px 0; font-size: .84rem; color: var(--gray-lt);
}
.co-sum-total {
  display: flex; justify-content: space-between; align-items: center;
  padding: 12px 0 0; margin-top: 6px;
  border-top: 1px solid var(--border);
  font-weight: 700; font-size: 1rem; color: var(--text);
}
.co-sum-total span:last-child { color: var(--gold); font-size: 1.15rem; }

.co-coupon { display: flex; gap: 8px; margin-bottom: 14px; }
.co-coupon input {
  flex: 1; padding: 9px 12px;
  background: var(--dark-3); border: 1.5px solid var(--border);
  color: var(--text); border-radius: 7px; font-size: .82rem; outline: none;
}
.co-coupon input:focus { border-color: var(--gold); }

.co-confirm-btn {
  width: 100%; padding: 14px;
  background: var(--gold); color: var(--dark);
  border: none; border-radius: 9px;
  font-size: .95rem; font-weight: 800;
  cursor: pointer; transition: all .2s; margin-top: 14px;
  display: flex; align-items: center; justify-content: center;
  gap: 8px; letter-spacing: .02em;
}
.co-confirm-btn:hover { background: var(--gold-lt); box-shadow: 0 4px 18px rgba(201,168,76,.35); }
.co-confirm-btn.moncash-btn { background: linear-gradient(135deg,#0057a8,#0096d6); color:#fff; }
.co-confirm-btn.moncash-btn:hover { box-shadow: 0 4px 18px rgba(0,87,168,.4); }
.co-confirm-btn.natcash-btn { background: linear-gradient(135deg,#c84b00,#f97316); color:#fff; }
.co-confirm-btn.natcash-btn:hover { box-shadow: 0 4px 18px rgba(249,115,22,.4); }
.co-confirm-btn.stripe-btn  { background: linear-gradient(135deg,#4338ca,#635bff); color:#fff; }
.co-confirm-btn.stripe-btn:hover  { box-shadow: 0 4px 18px rgba(99,91,255,.4); }

/* ── 3 Bouton pèman ── */
.pay-methods-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
  margin-bottom: 4px;
}
@media(max-width:520px) {
  .pay-methods-grid { grid-template-columns: 1fr; }
}
.pay-method-card {
  cursor: pointer;
  display: block;
}
.pay-method-inner {
  border: 2px solid var(--border);
  border-radius: 14px;
  padding: 18px 12px 14px;
  text-align: center;
  transition: all .2s;
  background: var(--dark-2);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  min-height: 130px;
  justify-content: center;
}
.pay-method-card input[type=radio]:checked ~ .pay-method-inner,
.pay-method-card.selected .pay-method-inner {
  border-color: var(--gold);
  background: rgba(201,168,76,.06);
  box-shadow: 0 0 0 1px var(--gold);
}
.pay-method-card:hover .pay-method-inner {
  border-color: var(--border-lt);
  transform: translateY(-2px);
  box-shadow: 0 4px 16px rgba(0,0,0,.2);
}
.pay-method-logo {
  width: 56px; height: 56px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 4px;
}
.pay-method-name {
  font-size: .9rem; font-weight: 800; color: var(--text);
}
.pay-method-desc {
  font-size: .72rem; color: var(--gray);
}
.pay-method-badge {
  font-size: .65rem; font-weight: 700;
  padding: 2px 8px; border-radius: 20px;
  margin-top: 2px;
}
/* Light mode */
body.theme-light .pay-method-inner { background: #fff; border-color: #e2e8f0; }
body.theme-light .pay-method-card input:checked ~ .pay-method-inner { background: #fef9ec; }
body.theme-light #stripe-card-element { background:#f4f3ff; border-color:rgba(99,91,255,.3); }
body.theme-light #stripe-cardholder   { background:#f4f3ff; color:#1e1b4b; border-color:rgba(99,91,255,.3); }

.mc-logo {
  background: transparent !important;
  padding: 0 !important;
}
@keyframes fadeIn {
  from { opacity:0; transform:translateY(-6px); }
  to   { opacity:1; transform:translateY(0); }
}
body.theme-light #stripe-cardholder { background: #f4f3ff; color: #1e1b4b; border-color: rgba(99,91,255,.3); }
body.theme-light #stripe-card-element { background: #f4f3ff; border-color: rgba(99,91,255,.3); }

.pay-logos { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
.pay-logo-chip {
  padding: 4px 10px; background: var(--dark-3);
  border: 1px solid var(--border); border-radius: 5px;
  font-size: .72rem; color: var(--gray-lt); font-weight: 600;
}

.co-input {
  width: 100%; padding: 11px 14px;
  background: var(--dark-3); border: 1.5px solid var(--border);
  color: var(--text); border-radius: 8px; font-size: .85rem;
  outline: none; transition: border-color .18s;
  box-sizing: border-box; font-family: var(--font-b);
}
.co-input:focus { border-color: var(--gold); }
.co-label {
  display: block; font-size: .73rem; font-weight: 700;
  color: var(--gray); text-transform: uppercase;
  letter-spacing: .05em; margin-bottom: 5px;
}
.co-field  { margin-bottom: 12px; }
.co-grid2  { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media(max-width:480px) { .co-grid2 { grid-template-columns: 1fr; } }

.screenshot-box {
  border: 2px dashed var(--border-lt); border-radius: 9px;
  padding: 18px; text-align: center; cursor: pointer;
  transition: border-color .18s; margin-top: 12px;
}
.screenshot-box:hover { border-color: var(--gold); }
.screenshot-box input { display: none; }

.eta-box {
  display: none; padding: 9px 13px;
  background: rgba(16,185,129,.08);
  border: 1px solid rgba(16,185,129,.2);
  border-radius: 7px; font-size: .82rem; color: #4caf7d; margin-top: 10px;
}

/* Empty state pèman */
.pay-empty {
  text-align: center; padding: 24px 20px;
  color: var(--gray); font-size: .85rem;
}
.pay-empty i { font-size: 2rem; display: block; margin-bottom: 8px; color: var(--border-lt); }

/* Light mode */
body.theme-light .co-card,
body.theme-light .co-sum  { background:#fff; border-color:#e2e8f0; }
body.theme-light .co-opt  { border-color:#e2e8f0; }
body.theme-light .co-opt:has(input:checked) { border-color:#b8920f; background:#fef9ec; }
body.theme-light .co-input { background:#f8fafc; border-color:#e2e8f0; color:#0f172a; }
body.theme-light .co-opt-title { color:#0f172a; }
body.theme-light .co-label { color:#64748b; }
</style>

<div class="co-wrap">

  <?php if (!empty($_GET['retry_order'])): ?>
  <div style="background:rgba(251,191,36,.12);border:1.5px solid rgba(251,191,36,.4);
              border-radius:10px;padding:12px 16px;margin-bottom:16px;
              display:flex;align-items:center;gap:10px;font-size:.82rem;color:#fbbf24">
    <i class="fas fa-redo" style="font-size:.9rem"></i>
    <span>
      <strong>Eseye peman ankò</strong> —
      Chwazi metòd pèman ou epi klike sou bouton an pou kontinye ak kòmann eksistan ou a.
    </span>
  </div>
  <?php endif; ?>

  <!-- Étapes -->
  <div class="co-steps">
    <span class="co-step done"><i class="fas fa-shopping-cart"></i> Panye</span>
    <span class="co-sep">›</span>
    <span class="co-step active"><i class="fas fa-clipboard-list"></i> Kòmann</span>
    <span class="co-sep">›</span>
    <span class="co-step"><i class="fas fa-credit-card"></i> Pèman</span>
    <span class="co-sep">›</span>
    <span class="co-step"><i class="fas fa-check-circle"></i> Konfirmasyon</span>
  </div>

  <!-- KOLÒN GÒCH -->
  <div>
    <?php if (!empty($stockErrors)): ?>
    <div class="flash-msg flash-error" id="stockWarningBox" style="margin-bottom:16px">
      <div style="margin-bottom:8px"><i class="fas fa-exclamation-circle"></i> <strong>Gen pwoblèm stock ak kèk pwodui nan kòmann ou an:</strong></div>
      <?php foreach ($stockErrors as $se): ?>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 0;border-top:1px solid rgba(255,255,255,.08)">
          <span><?= $se['msg'] ?></span>
          <?php if (!empty($se['cartKey'])): ?>
          <button type="button" class="btn btn-outline btn-sm" style="white-space:nowrap;flex-shrink:0"
                  onclick="hsFixQty('<?= htmlspecialchars($se['cartKey']) ?>', <?= (int)$se['stock'] ?>, this)">
            Redwi a <?= (int)$se['stock'] ?>
          </button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <script>
    // Mesaj sa a rete afiche pandan tout tan pwodui yo pa korije —
    // pa gen okenn tan ki fikse pou l disparèt otomatikman.
    async function hsFixQty(cartKey, stock, btn) {
      btn.disabled = true;
      btn.textContent = '...';
      try {
        const res = await fetch('<?= SITE_URL ?>/backend/api/cart.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'action=update&cart_key=' + encodeURIComponent(cartKey) + '&qty=' + stock
        });
        const data = await res.json();
        if (data.success) {
          location.reload();
        } else {
          btn.disabled = false;
          btn.textContent = 'Redwi a ' + stock;
        }
      } catch (e) {
        btn.disabled = false;
        btn.textContent = 'Redwi a ' + stock;
      }
    }
    </script>
    <?php elseif ($error): ?>
    <div class="flash-msg flash-error" style="margin-bottom:16px">
      <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="checkoutForm">
      <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <?php if (!empty($_GET['retry_order'])): ?>
      <input type="hidden" name="retry_order_id" value="<?= htmlspecialchars($_GET['retry_order']) ?>">
      <?php endif; ?>

      <!-- ① ADRÈS LIVREZON -->
      <div class="co-card">
        <div class="co-card-title"><i class="fas fa-map-marker-alt"></i> Adrès Livrezon</div>

        <?php foreach ($addresses as $a): ?>
        <label class="co-opt">
          <input type="radio" name="address_id" value="<?= $a['id'] ?>"
                 data-dept="<?= htmlspecialchars($a['department']) ?>"
                 <?= $a['is_default'] ? 'checked' : '' ?> required>
          <div class="co-opt-body">
            <div class="co-opt-title"><?= htmlspecialchars($a['full_name']) ?> · <?= htmlspecialchars($a['phone']) ?></div>
            <div class="co-opt-sub"><?= htmlspecialchars($a['address']) ?>, <?= htmlspecialchars($a['city']) ?>, <?= htmlspecialchars($a['department']) ?></div>
          </div>
          <?php if ($a['is_default']): ?>
          <span class="co-opt-badge" style="background:rgba(201,168,76,.15);color:var(--gold)">Pa defò</span>
          <?php endif; ?>
        </label>
        <?php endforeach; ?>

        <label class="co-opt<?= empty($addresses) ? ' selected' : '' ?>">
          <input type="radio" name="address_id" value="new" id="addrNew"
                 <?= empty($addresses) ? 'checked' : '' ?>>
          <div class="co-opt-body">
            <div class="co-opt-title">
              <i class="fas fa-plus" style="font-size:.75rem;margin-right:4px"></i> Nouvo adrès
            </div>
          </div>
        </label>

        <!-- Champs nouvo adrès -->
        <div id="newAddrFields"
             style="display:<?= empty($addresses) ? 'block' : 'none' ?>;margin-top:14px;padding-top:14px;border-top:1px solid var(--border)">
          <div class="co-grid2">
            <div class="co-field">
              <label class="co-label">Non konplè</label>
              <input type="text" name="new_name" class="co-input" placeholder="Jan Pòl">
            </div>
            <div class="co-field">
              <label class="co-label">Telefòn</label>
              <input type="text" name="new_phone" class="co-input" placeholder="+509 xxxx-xxxx">
            </div>
          </div>
          <div class="co-field">
            <label class="co-label">Adrès</label>
            <input type="text" name="new_addr" class="co-input" placeholder="Ri, Nimewo Kay">
          </div>
          <div class="co-grid2">
            <div class="co-field">
              <label class="co-label">Vil</label>
              <input type="text" name="new_city" class="co-input" placeholder="Pòtoprens">
            </div>
            <div class="co-field">
              <label class="co-label">Depatman</label>
              <select name="new_dept" class="co-input">
                <option value="">Chwazi depatman</option>
                <?php
                  $depts = ['Artibonite','Centre','Grand\'Anse','Nippes','Nord','Nord-Est','Nord-Ouest','Ouest','Sud','Sud-Est'];
                  // Ajoute depatman ki soti nan zones si genyen
                  if (!empty($zones)) {
                      $zoneDepts = array_unique(array_filter(array_column($zones, 'department')));
                      $depts = array_unique(array_merge($depts, $zoneDepts));
                      sort($depts);
                  }
                  foreach ($depts as $dept): ?>
                <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
      </div>

      <!-- ② ZÒN LIVREZON -->
      <div class="co-card">
        <div class="co-card-title"><i class="fas fa-truck"></i> Metòd Livrezon</div>
        <div id="zonesContainer">
          <!-- Zones ap chaje pa JavaScript selon depatman chwazi -->
          <div class="pay-empty" id="zonesPlaceholder">
            <i class="fas fa-map-marker-alt"></i>
            Chwazi yon adrès oswa yon depatman pou wè zòn livrezon yo.
          </div>
        </div>
        <div class="eta-box" id="delivery-eta">
          📦 Livrezon estimé: <strong id="eta-text"></strong>
        </div>
      </div>

      <!-- ③ METÒD PÈMAN -->
      <!-- ══════════════════════════════════════════
           METÒD PÈMAN — 3 Bouton bèl
           ══════════════════════════════════════════ -->
      <div class="co-card">
        <div class="co-card-title"><i class="fas fa-credit-card"></i> Metòd Pèman</div>

        <!-- 3 metòd pèman — MonCash · NatCash · Stripe -->
        <div class="pay-methods-grid">

          <!-- ── MONCASH API ── -->
          <?php if ($moncashApiData): ?>
          <label class="pay-method-card" id="mc-card">
            <input type="radio" name="payment_method" value="MONCASH_API"
                   data-pay-type="moncash" onchange="onPayChange(this)" hidden>
            <div class="pay-method-inner">
              <div class="pay-method-logo mc-logo">
                <img src="https://sandbox.moncashbutton.digicelgroup.com/Moncash-middleware/resources/assets/images/MC_button_kr.png"
                     alt="MonCash" style="width:52px;height:52px;object-fit:contain;border-radius:10px"
                     onerror="this.outerHTML='<span style=&quot;font-size:2rem&quot;>📱</span>'">
              </div>
              <div class="pay-method-name">MonCash</div>
              <div class="pay-method-desc">Pèman Digicel</div>
              <div class="pay-method-badge" style="background:rgba(0,150,214,.15);color:#0096d6">✓ Rekòmande</div>
            </div>
          </label>
          <?php endif; ?>

          <!-- ── NATCASH API ── -->
          <?php if ($natcashApiData ?? null): ?>
          <label class="pay-method-card" id="nc-card">
            <input type="radio" name="payment_method" value="NATCASH_API"
                   data-pay-type="natcash" onchange="onPayChange(this)" hidden>
            <div class="pay-method-inner">
              <div class="pay-method-logo" style="background:linear-gradient(135deg,#ff5e00,#ff9100)">
                <svg width="36" height="36" viewBox="0 0 36 36" fill="none">
                  <circle cx="18" cy="18" r="16" fill="rgba(255,255,255,0.15)"/>
                  <text x="18" y="25" text-anchor="middle" font-size="22" fill="white">N</text>
                </svg>
              </div>
              <div class="pay-method-name">NatCash</div>
              <div class="pay-method-desc">Pèman Natcom</div>
              <div class="pay-method-badge" style="background:rgba(255,94,0,.15);color:#ff9100">Natcom</div>
            </div>
          </label>
          <?php endif; ?>

          <!-- ── STRIPE / KART BANCAIRE ── -->
          <?php if ($stripeData ?? null): ?>
          <label class="pay-method-card" id="stripe-pay-card">
            <input type="radio" name="payment_method" value="STRIPE"
                   data-pay-type="stripe" onchange="onPayChange(this)" hidden>
            <div class="pay-method-inner">
              <div class="pay-method-logo" style="background:linear-gradient(135deg,#0d0d1a,#1a1a3e);padding:8px">
                <div style="display:flex;gap:4px;justify-content:center;align-items:center;flex-wrap:wrap">
                  <span style="background:#1a6ce8;color:#fff;font-size:.58rem;font-weight:900;padding:3px 5px;border-radius:3px;letter-spacing:.02em">VISA</span>
                  <span style="background:#eb001b;color:#fff;font-size:.58rem;font-weight:900;padding:3px 5px;border-radius:3px">MC</span>
                  <span style="background:#2e77bc;color:#fff;font-size:.58rem;font-weight:900;padding:3px 5px;border-radius:3px">AMEX</span>
                  <span style="background:#f60;color:#fff;font-size:.55rem;font-weight:900;padding:3px 5px;border-radius:3px">DISC</span>
                </div>
              </div>
              <div class="pay-method-name">Carte Bancaire</div>
              <div class="pay-method-desc">Visa · MC · Amex</div>
              <div class="pay-method-badge" style="background:rgba(99,91,255,.15);color:#8b8fff">🔒 Stripe USD</div>
            </div>
          </label>
          <?php endif; ?>

          <!-- ── LÒT METÒD (manyèl) — Lajan Kach, Virement, MonCash/NatCash manyèl, elatriye ── -->
          <?php foreach ($otherPayMethods as $mid => $m): ?>
          <label class="pay-method-card" id="pm-card-<?= htmlspecialchars($mid) ?>">
            <input type="radio" name="payment_method" value="<?= htmlspecialchars($mid) ?>"
                   data-pay-type="manual"
                   data-requires-screenshot="<?= !empty($m['requires_screenshot']) ? '1' : '0' ?>"
                   onchange="onPayChange(this)" hidden>
            <div class="pay-method-inner">
              <div class="pay-method-logo" style="background:rgba(255,255,255,.06);font-size:1.9rem">
                <?= htmlspecialchars($m['icon'] ?: '💰') ?>
              </div>
              <div class="pay-method-name"><?= htmlspecialchars($m['label']) ?></div>
              <div class="pay-method-desc"><?= htmlspecialchars($m['description'] ?: '') ?></div>
              <?php if (!empty($m['phone'])): ?>
              <div class="pay-method-badge" style="background:rgba(255,255,255,.08);color:var(--gray)">📞 <?= htmlspecialchars($m['phone']) ?></div>
              <?php endif; ?>
            </div>
          </label>
          <?php endforeach; ?>

        </div><!-- /.pay-methods-grid -->

        <!-- ── Stripe: kart ranpli nan paj peman Stripe ── -->
        <div id="stripeFormWrap" style="display:none;margin-top:14px;padding:14px 16px;
             background:rgba(99,91,255,.06);border:1.5px solid rgba(99,91,255,.3);
             border-radius:12px;animation:fadeIn .25s ease">
          <div style="display:flex;align-items:center;gap:8px">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8b8fff" stroke-width="2">
              <rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>
            </svg>
            <span style="font-size:.82rem;font-weight:700;color:#8b8fff">Pèman Kart Bancaire</span>
            <span style="margin-left:auto;font-size:.68rem;color:#475569;display:flex;align-items:center;gap:3px">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="#635bff"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
              Stripe PCI-DSS
            </span>
          </div>
          <div style="font-size:.78rem;color:#94a3b8;margin-top:8px;display:flex;align-items:center;gap:5px">
            <i class="fas fa-lock" style="color:#635bff;font-size:.7rem"></i>
            Ou ap rantre enfòmasyon kart ou nan paj peman sekirize Stripe.
          </div>
        </div>

        <!-- ── Metòd manyèl: voye prèv pèman (screenshot) ── -->
        <div id="manualPayWrap" style="display:none;margin-top:14px;padding:14px 16px;
             background:rgba(201,168,76,.06);border:1.5px solid rgba(201,168,76,.3);
             border-radius:12px;animation:fadeIn .25s ease">
          <div style="font-size:.82rem;font-weight:700;color:var(--gold);display:flex;align-items:center;gap:6px">
            <i class="fas fa-camera"></i> Voye prèv pèman (screenshot) — opsyonèl men rekòmande
          </div>
          <input type="file" name="payment_screenshot" id="screenshotInput" accept="image/*"
                 onchange="previewSS(this)" class="co-input" style="margin-top:8px;padding:8px">
          <div id="ssPrev"></div>
        </div>

      </div><!-- /.co-card pèman -->

      <!-- BOUTON SOUMÈT -->
      <button type="submit" name="place_order" class="co-confirm-btn" id="confirmBtn">
        <i class="fas fa-lock" style="font-size:.8rem"></i> Konfime Kòmann
      </button>
      <div style="text-align:center;font-size:.72rem;color:var(--gray);margin-top:8px">
        <i class="fas fa-shield-alt"></i> Enfòmasyon ou pwoteje — Pèman sécurisé
      </div>

    </form>
  </div>

  <!-- KOLÒN DWAT: Rezime -->
  <div>
    <div class="co-sum">
      <div class="co-sum-title">
        <i class="fas fa-receipt" style="color:var(--gold);margin-right:6px"></i> Rezime Kòmann
      </div>

      <?php
      // Sou retry_order: afiche atik kòmann eksistan an
      $displayItems = !empty($retryItems) ? $retryItems : $cart;
      foreach ($displayItems as $item):
      ?>
      <div class="co-sum-item">
        <img src="<?= htmlspecialchars($item['image'] ?: SITE_URL . '/assets/img/no-img.png') ?>" alt="">
        <div style="flex:1;min-width:0">
          <div style="font-size:.80rem;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($item['title']) ?>
          </div>
          <div style="display:flex;gap:5px;margin:3px 0;flex-wrap:wrap">
            <?php if (!empty($item['size'])): ?>
              <span style="font-size:.66rem;background:rgba(59,130,246,.12);color:#93c5fd;padding:1px 6px;border-radius:10px">📐 <?= htmlspecialchars($item['size']) ?></span>
            <?php endif; ?>
            <?php if (!empty($item['color'])): ?>
              <span style="font-size:.66rem;background:rgba(236,72,153,.12);color:#f9a8d4;padding:1px 6px;border-radius:10px">🎨 <?= htmlspecialchars($item['color']) ?></span>
            <?php endif; ?>
            <span style="font-size:.66rem;color:var(--gray)">×<?= intval($item['qty'] ?? $item['quantity'] ?? 1) ?></span>
          </div>
          <div style="font-size:.82rem;color:var(--gold);font-weight:700"><?= formatPrice(($item['price'] ?? 0) * intval($item['qty'] ?? $item['quantity'] ?? 1)) ?></div>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Koupon -->
      <form method="POST" style="margin:14px 0 10px">
        <input type="hidden" name="_csrf" value="<?= csrfToken() ?>">
      <?php if (!empty($_GET['retry_order'])): ?>
      <input type="hidden" name="retry_order_id" value="<?= htmlspecialchars($_GET['retry_order']) ?>">
      <?php endif; ?>
        <label class="co-label" style="margin-bottom:6px">Kòd Koupon</label>
        <div class="co-coupon">
          <input type="text" name="coupon_code" class="co-input" placeholder="HSXXX..."
                 value="<?= htmlspecialchars($_SESSION['checkout_coupon'] ?? '') ?>">
          <button type="submit" name="apply_coupon"
                  class="btn btn-outline btn-sm" style="flex-shrink:0;padding:9px 14px">
            Aplike
          </button>
        </div>
        <?php if ($couponMsg): ?>
        <div style="font-size:.78rem;margin-top:4px;color:<?= str_starts_with($couponMsg, '✅') ? '#4caf7d' : '#e05252' ?>">
          <?= $couponMsg ?>
        </div>
        <?php endif; ?>
      </form>

      <!-- Totaux -->
      <div class="co-sum-row"><span>Sou-total</span><span><?= formatPrice($subtotal) ?></span></div>
      <div class="co-sum-row">
        <span>Livrezon</span>
        <span id="shippingFeeDisplay" style="color:var(--gray)">—</span>
      </div>
      <?php if ($discount > 0): ?>
      <div class="co-sum-row" style="color:#4caf7d">
        <span>✂️ Koupon</span><span>-<?= formatPrice($discount) ?></span>
      </div>
      <?php endif; ?>
      <div class="co-sum-total">
        <span>TOTAL</span>
        <span id="totalDisplay"><?= formatPrice($subtotal - $discount) ?></span>
      </div>

      <!-- Metòd aksepte -->
      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border)">
        <div style="font-size:.72rem;color:var(--gray);margin-bottom:8px;font-weight:600">NOU AKSEPTE</div>
        <div class="pay-logos">
          <span class="pay-logo-chip">📱 MonCash</span>
          <span class="pay-logo-chip">🟠 NatCash</span>
          <span class="pay-logo-chip">💵 Lajan Kach</span>
        </div>
      </div>
    </div>
  </div>

</div>

<script>
var baseTotal   = <?= $subtotal - $discount ?>;
var defaultDept = <?= json_encode($defaultDept) ?>;

// ── Tout zòn livrezon (JSON) ──────────────────────────────
var ALL_ZONES = <?= json_encode(array_map(function($z) {
    return [
        'id'            => $z['id'],
        'department'    => $z['department'] ?? '',
        'city'          => $z['city']       ?? '',
        'name'          => $z['name']       ?? '',
        'price'         => (float)$z['price'],
        'delivery_days' => $z['delivery_days'] ?? '3-5',
    ];
}, $zones)) ?>;

// ── Filtre ak afiche zòn selon depatman ──────────────────
function filterZones(dept) {
  var container   = document.getElementById('zonesContainer');
  var placeholder = document.getElementById('zonesPlaceholder');
  var eta         = document.getElementById('delivery-eta');

  // Reset ETA
  if (eta) eta.style.display = 'none';
  document.getElementById('shippingFeeDisplay').textContent = '—';
  document.getElementById('totalDisplay').textContent =
    'HTG ' + baseTotal.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');

  if (!dept) {
    container.innerHTML =
      '<div class="pay-empty" id="zonesPlaceholder">' +
      '<i class="fas fa-map-marker-alt"></i>' +
      'Chwazi yon adrès oswa yon depatman pou wè zòn livrezon yo.</div>';
    return;
  }

  // Filtre zòn ki matche depatman an (case-insensitive)
  var matched = ALL_ZONES.filter(function(z) {
    return z.department.toLowerCase() === dept.toLowerCase();
  });

  if (matched.length === 0) {
    container.innerHTML =
      '<div class="pay-empty" id="zonesPlaceholder">' +
      '<i class="fas fa-truck"></i>' +
      'Pa gen zòn livrezon disponib pou <strong>' + dept + '</strong>. Kontakte nou.</div>';
    return;
  }

  var html = '';
  matched.forEach(function(z, i) {
    var label = z.department;
    if (z.city)  label += ' — ' + z.city;
    else if (z.name) label += ' — ' + z.name;

    html +=
      '<label class="co-opt">' +
        '<input type="radio" name="shipping_zone" value="' + z.id + '"' +
               (i === 0 ? ' checked' : '') +
               ' onchange="updateShipping(' + z.price + ', \'' + z.delivery_days + '\')">' +
        '<div class="co-opt-body">' +
          '<div class="co-opt-title">📦 ' + label + '</div>' +
          '<div class="co-opt-sub">📅 ' + z.delivery_days + ' jou ouvrèb apre konfirmasyon</div>' +
          '<div class="co-opt-price">HTG ' + z.price.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '</div>' +
        '</div>' +
      '</label>';
  });
  container.innerHTML = html;

  // Auto-select premye zone + update total
  updateShipping(matched[0].price, matched[0].delivery_days);

  // Re-bind highlight
  bindOptHighlight();
}

// ── Update total lè zone chanje ──────────────────────────
function updateShipping(fee, days) {
  document.getElementById('shippingFeeDisplay').textContent =
    'HTG ' + fee.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  var total = baseTotal + fee;
  document.getElementById('totalDisplay').textContent =
    'HTG ' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  var eta = document.getElementById('delivery-eta');
  if (eta && days) {
    document.getElementById('eta-text').textContent = days + ' jou ouvrèb apre konfirmasyon';
    eta.style.display = 'block';
  }
}

// ── Adrès existant: lè yo chanje ─────────────────────────
document.querySelectorAll('input[name="address_id"]').forEach(function(r) {
  r.addEventListener('change', function() {
    var newFields = document.getElementById('newAddrFields');
    if (this.value === 'new') {
      newFields.style.display = 'block';
      // Filtre selon depatman select a
      var sel = document.querySelector('select[name="new_dept"]');
      filterZones(sel ? sel.value : '');
    } else {
      newFields.style.display = 'none';
      var dept = this.dataset.dept || '';
      filterZones(dept);
    }
  });
});

// ── Nouvo adrès: lè depatman chanje ──────────────────────
var deptSelect = document.querySelector('select[name="new_dept"]');
if (deptSelect) {
  deptSelect.addEventListener('change', function() {
    filterZones(this.value);
  });
}

// ── Pèman ────────────────────────────────────────────────
function onPayChange(el) {
  var stripeWrap = document.getElementById('stripeFormWrap');
  var manualWrap = document.getElementById('manualPayWrap');
  var btn        = document.getElementById('confirmBtn');
  var payType    = el.dataset.payType || 'moncash';

  // Highlight kart chwazi
  document.querySelectorAll('.pay-method-card').forEach(function(card) {
    card.classList.remove('selected');
  });
  var parentCard = el.closest ? el.closest('.pay-method-card') : null;
  if (parentCard) parentCard.classList.add('selected');

  // Reset
  if (stripeWrap) stripeWrap.style.display = 'none';
  if (manualWrap) manualWrap.style.display = 'none';
  btn.classList.remove('moncash-btn', 'natcash-btn', 'stripe-btn');

  if (payType === 'moncash') {
    btn.classList.add('moncash-btn');
    btn.innerHTML = '<i class="fas fa-mobile-alt" style="font-size:.9rem"></i>&nbsp; Peye ak MonCash';
  } else if (payType === 'natcash') {
    btn.classList.add('natcash-btn');
    btn.innerHTML = '<span style="font-size:.9rem">🟠</span>&nbsp; Peye ak NatCash';
  } else if (payType === 'stripe') {
    btn.classList.add('stripe-btn');
    btn.innerHTML = '<i class="fas fa-credit-card" style="font-size:.9rem"></i>&nbsp; Peye pa Kart';
    if (stripeWrap) stripeWrap.style.display = 'block';
  } else {
    // Metòd manyèl (Lajan Kach, Virement, MonCash/NatCash manyèl, elatriye)
    btn.innerHTML = '<i class="fas fa-lock" style="font-size:.8rem"></i>&nbsp; Konfime Kòmann';
    if (manualWrap && el.dataset.requiresScreenshot === '1') {
      manualWrap.style.display = 'block';
    }
  }
}

// ── Stripe: fòm kart la ap traite nan stripe_payment.php ─────
// (Pa bezwen init Stripe Elements isit — stripe_payment.php fè tout sa)

// ── Auto-trigger bouton apre paj chaje ───────────────────
document.addEventListener('DOMContentLoaded', function() {
  // Trouve ki metòd ki deja chwazi (oswa chwazi premye a pa defò)
  var checked = document.querySelector('input[name="payment_method"]:checked');
  if (!checked) {
    var firstPay = document.querySelector('input[name="payment_method"]');
    if (firstPay) {
      firstPay.checked = true;
      checked = firstPay;
    }
  }
  if (checked) {
    // Ajoute klas 'selected' sou kart la
    var card = checked.closest('.pay-method-card') || checked.parentElement;
    if (card) {
      document.querySelectorAll('.pay-method-card').forEach(function(c) {
        c.classList.remove('selected');
      });
      card.classList.add('selected');
    }
    onPayChange(checked);
  }
});

function previewSS(input) {
  if (input.files && input.files[0]) {
    var reader = new FileReader();
    reader.onload = function(e) {
      document.getElementById('ssPrev').innerHTML =
        '<img src="' + e.target.result +
        '" style="max-height:120px;border-radius:7px;margin:0 auto;display:block">' +
        '<div style="font-size:.72rem;color:var(--gray);text-align:center;margin-top:6px">' +
        input.files[0].name + '</div>';
    };
    reader.readAsDataURL(input.files[0]);
  }
}

// ── Highlight ko-opt ─────────────────────────────────────
function bindOptHighlight() {
  document.querySelectorAll('.co-opt input[type=radio]').forEach(function(r) {
    r.addEventListener('change', function() {
      // Sèlman nan menm group (name)
      document.querySelectorAll('.co-opt input[name="' + r.name + '"]').forEach(function(x) {
        x.closest('.co-opt').classList.remove('selected');
      });
      this.closest('.co-opt').classList.add('selected');
    });
    if (r.checked && r.closest('.co-opt')) {
      r.closest('.co-opt').classList.add('selected');
    }
  });
}

// ── Init: pre-filtre selon adrès default ─────────────────
(function init() {
  bindOptHighlight();

  // Verifye si "new" ki checked
  var newRadio = document.getElementById('addrNew');
  if (newRadio && newRadio.checked) {
    var sel = document.querySelector('select[name="new_dept"]');
    filterZones(sel ? sel.value : '');
  } else {
    // Jwenn adrès ki checked
    var checkedAddr = document.querySelector('input[name="address_id"]:checked');
    if (checkedAddr && checkedAddr.dataset.dept) {
      filterZones(checkedAddr.dataset.dept);
    } else if (defaultDept) {
      filterZones(defaultDept);
    }
  }
})();
</script>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>