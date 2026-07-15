<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../../backend/helpers/functions.php';
require_once __DIR__ . '/../../../config/payment_methods.php';
requireSeller();
$pageTitle = 'Dashboard Vandè — HorizonStore';
$db = getDB();
$user = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id = ?");
$seller->execute([$user['id']]);
$seller = $seller->fetch();

if (!$seller) {
    header("Location: " . SITE_URL . "/seller/frontend/pages/application.php");
    exit;
}

if ($seller['is_blocked']) {
    include __DIR__ . '/../../../frontend/components/header.php';
    ?>
    <div class="container" style="padding:60px 20px;text-align:center;max-width:640px;margin:0 auto">
        <div style="font-size:5rem;margin-bottom:20px">⛔</div>
        <h1 style="color:var(--danger);font-size:2rem;margin-bottom:12px">Kont Vandè Bloke</h1>
        <div style="background:#fee2e2;border-radius:12px;padding:24px;margin-bottom:24px">
            <p style="font-weight:600;margin-bottom:8px">Rezon Blokaj:</p>
            <p style="color:var(--danger)"><?= htmlspecialchars($seller['block_reason'] ?? 'Vyolasyon règleman') ?></p>
        </div>
        <a href="<?= SITE_URL ?>/frontend/pages/messages.php" class="btn btn-primary">Kontakte Administrasyon</a>
    </div>
    <?php
    include __DIR__ . '/../../../frontend/components/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'setup_wallet_accounts') {
        $htg = isset($_POST['account_htg']) ? 1 : 0;
        $usd = isset($_POST['account_usd']) ? 1 : 0;
        if (!$htg && !$usd) $htg = 1;
        $db->prepare("INSERT IGNORE INTO wallets (id, user_id) VALUES (?,?)")->execute([uuid(), $user['id']]);
        try {
            $db->prepare("UPDATE wallets SET account_htg_enabled=?, account_usd_enabled=?, accounts_configured=1 WHERE user_id=?")
               ->execute([$htg, $usd, $user['id']]);
        } catch (\Exception $e) {
            $db->exec("ALTER TABLE wallets ADD COLUMN IF NOT EXISTS account_htg_enabled TINYINT(1) DEFAULT 1, ADD COLUMN IF NOT EXISTS account_usd_enabled TINYINT(1) DEFAULT 1, ADD COLUMN IF NOT EXISTS accounts_configured TINYINT(1) DEFAULT 0");
            $db->prepare("UPDATE wallets SET account_htg_enabled=?, account_usd_enabled=?, accounts_configured=1 WHERE user_id=?")
               ->execute([$htg, $usd, $user['id']]);
        }
        setFlash('success', 'Kont pòtfèy ou konfigire!');
        header("Location: dashboard.php?tab=wallet"); exit;
    }

    if ($action === 'request_withdrawal') {
        $amount  = (float)($_POST['amount'] ?? 0);
        $pmId    = $_POST['payment_method_id'] ?? '';
        $currency = $_POST['currency'] ?? 'HTG';
        $memo    = trim($_POST['memo'] ?? '');
        $fromTab = in_array($_POST['from_tab'] ?? '', ['balance','wallet']) ? ($_POST['from_tab'] ?? 'wallet') : 'wallet';
        $db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(), $user['id']]);
        $wRow = $db->prepare("SELECT * FROM wallets WHERE user_id=?");
        $wRow->execute([$user['id']]);
        $wRow = $wRow->fetch();
        $balance = $currency === 'USD' ? ($wRow['balance_usd'] ?? 0) : ($wRow['balance_htg'] ?? 0);
        if ($amount <= 0) setFlash('error', 'Montant dwe pozitif.');
        elseif ($amount > $balance) setFlash('error', 'Balans ensifizan.');
        elseif (!$pmId) setFlash('error', 'Chwazi yon metòd peman.');
        else {
            $fee = round($amount * (COMMISSION_RATE / 100), 2); $net = $amount - $fee;
            try {
                $db->prepare("INSERT INTO withdrawal_requests (id,seller_id,amount,currency,fee,net_amount,payment_method_id,memo,status) VALUES (?,?,?,?,?,?,?,?,'PENDING')")
                   ->execute([uuid(), $seller['id'], $amount, $currency, $fee, $net, $pmId, $memo]);
            } catch (\Exception $e) {
                // Fallback si kolòn memo pa egziste — kouri sql/migration_balance.sql
                $db->prepare("INSERT INTO withdrawal_requests (id,seller_id,amount,currency,fee,net_amount,payment_method_id,status) VALUES (?,?,?,?,?,?,?,'PENDING')")
                   ->execute([uuid(), $seller['id'], $amount, $currency, $fee, $net, $pmId]);
            }
            $col = $currency === 'USD' ? 'balance_usd' : 'balance_htg';
            $db->prepare("UPDATE wallets SET {$col}={$col}-? WHERE user_id=?")->execute([$amount, $user['id']]);
            setFlash('success', "Demann retrait voye! Net: " . number_format($net, 2) . " {$currency}");
        }
        header("Location: dashboard.php?tab={$fromTab}"); exit;
    }

    if ($action === 'request_deposit') {
        $amount = (float)($_POST['amount'] ?? 0);
        $method = trim($_POST['payment_method'] ?? '');
        $allowedApiMethods = ['MONCASH_API', 'NATCASH_API'];

        if ($amount <= 0) {
            setFlash('error', 'Montant dwe pozitif.');
            header("Location: dashboard.php?tab=wallet"); exit;
        }
        if (!in_array($method, $allowedApiMethods, true)) {
            setFlash('error', 'Chwazi yon metòd peman valid.');
            header("Location: dashboard.php?tab=wallet"); exit;
        }

        $depId = uuid();
        try {
            $db->prepare(
                "INSERT INTO deposit_requests
                   (id, seller_id, amount, currency, payment_method, reference, status)
                 VALUES (?, ?, ?, 'HTG', ?, ?, 'PENDING')"
            )->execute([$depId, $seller['id'], $amount, $method, 'EN-ATANN-' . substr($depId, 0, 8)]);
        } catch (\Exception $e) {
            setFlash('error', '⚠️ Tab depo a poko egziste sou baz done a. Kouri sql/migration_depot.sql.');
            header("Location: dashboard.php?tab=wallet"); exit;
        }

        if ($method === 'MONCASH_API') {
            header("Location: " . SITE_URL . "/backend/payments/moncash_deposit_pay.php?deposit_id=" . $depId); exit;
        }
        if ($method === 'NATCASH_API') {
            header("Location: " . SITE_URL . "/backend/payments/natcash_deposit_pay.php?deposit_id=" . $depId); exit;
        }
        header("Location: dashboard.php?tab=wallet"); exit;
    }

    if ($action === 'add_payment_method') {
        $type = $_POST['type'] ?? ''; $label = trim($_POST['label'] ?? '');
        $account = trim($_POST['account_number'] ?? ''); $curr = $_POST['currency'] ?? 'HTG';
        $allowed = getActiveSellerPaymentTypes();
        if ($type && $label && $account && in_array($type, $allowed)) {
            $db->prepare("INSERT INTO wallet_payment_methods (id,user_id,type,label,account_number,currency) VALUES (?,?,?,?,?,?)")
               ->execute([uuid(), $user['id'], $type, $label, $account, $curr]);
            setFlash('success', 'Metòd peman ajoute!');
        }
        header("Location: dashboard.php?tab=wallet"); exit;
    }

    if ($action === 'delete_payment_method') {
        $pmId = $_POST['pm_id'] ?? '';
        if ($pmId) {
            $db->prepare("UPDATE wallet_payment_methods SET is_active=0 WHERE id=? AND user_id=?")
               ->execute([$pmId, $user['id']]);
            setFlash('success', 'Metòd peman retire.');
        }
        header("Location: dashboard.php?tab=wallet"); exit;
    }

    // ── Mak yon kòmann DELIVERED (san foto) ──────────────────────────────
    if ($action === 'mark_delivered') {
        $orderId = trim($_POST['order_id'] ?? '');
        if ($orderId) {
            // Verifye kòmann nan pou vandè sa a
            $chk = $db->prepare("SELECT oi.id FROM order_items oi WHERE oi.order_id=? AND oi.seller_id=? AND oi.status NOT IN ('DELIVERED','CANCELLED') LIMIT 1");
            $chk->execute([$orderId, $seller['id']]);
            if ($chk->fetch()) {
                try {
                    $db->beginTransaction();
                    // Mete ajou item_status vandè sa a
                    $db->prepare("UPDATE order_items SET status='DELIVERED' WHERE order_id=? AND seller_id=? AND status NOT IN ('CANCELLED','RETURNED')")
                       ->execute([$orderId, $seller['id']]);
                    // Mete ajou orders si tout item yo livre
                    $remain = $db->prepare("SELECT COUNT(*) FROM order_items WHERE order_id=? AND status NOT IN ('DELIVERED','CANCELLED','RETURNED')");
                    $remain->execute([$orderId]); $remaining = (int)$remain->fetchColumn();
                    if ($remaining === 0) {
                        $db->prepare("UPDATE orders SET status='DELIVERED', delivered_at=NOW(), delivered_by=?, updated_at=NOW() WHERE id=?")
                           ->execute([$seller['id'], $orderId]);
                    }
                    $db->commit();
                    setFlash('success', '✅ Kòmann make kòm DELIVERED.');
                } catch (\Exception $e) {
                    $db->rollBack();
                    setFlash('error', 'Erè: ' . $e->getMessage());
                }
            } else {
                setFlash('error', 'Kòmann sa a deja livre oswa li pa pou ou.');
            }
        }
        header("Location: dashboard.php?tab=orders"); exit;
    }

    // ── Mak yon kòmann RETURNED ───────────────────────────────────────────
    if ($action === 'mark_returned') {
        $orderId = trim($_POST['order_id'] ?? '');
        $reason  = trim($_POST['return_reason'] ?? '');
        if ($orderId) {
            $chk = $db->prepare("SELECT oi.id FROM order_items oi WHERE oi.order_id=? AND oi.seller_id=? AND oi.status NOT IN ('CANCELLED','RETURNED') LIMIT 1");
            $chk->execute([$orderId, $seller['id']]);
            if ($chk->fetch()) {
                try {
                    $db->beginTransaction();
                    $db->prepare("UPDATE order_items SET status='RETURNED', return_requested=1 WHERE order_id=? AND seller_id=? AND status NOT IN ('CANCELLED')")
                       ->execute([$orderId, $seller['id']]);
                    // Note nan orders pou admin wè
                    $note = 'Vandè rapòte retounen' . ($reason ? ': ' . substr($reason, 0, 200) : '.');
                    $db->prepare("UPDATE orders SET notes=CONCAT(IFNULL(notes,''),' | [RETURNED] ',?), updated_at=NOW() WHERE id=?")
                       ->execute([$note, $orderId]);
                    $db->commit();
                    setFlash('success', '↩️ Kòmann make kòm RETURNED. Admin yo pral notifye.');
                } catch (\Exception $e) {
                    $db->rollBack();
                    setFlash('error', 'Erè: ' . $e->getMessage());
                }
            } else {
                setFlash('error', 'Kòmann sa a pa ka mete kòm retounen (deja CANCELLED oswa RETURNED).');
            }
        }
        header("Location: dashboard.php?tab=orders"); exit;
    }

    if ($action === 'add_product' || $action === 'edit_product') {
        $title = trim($_POST['title'] ?? ''); $description = trim($_POST['description'] ?? '');
        // Auto-tradiksyon tit la nan 4 lang
        $srcLang = $_POST['title_lang'] ?? ($_SESSION['lang'] ?? 'ht');
        $translations = autoTranslateTitle($title, $srcLang);
        $titleHt = $translations['ht'];
        $titleEn = $translations['en'];
        $titleFr = $translations['fr'];
        $titleEs = $translations['es'];
        // Auto-tradiksyon deskripsyon an nan 4 lang (menm mekanis ak tit la)
        $descTranslations = $description !== '' ? autoTranslateTitle($description, $srcLang) : ['ht'=>'','en'=>'','fr'=>'','es'=>''];
        $descHt = $descTranslations['ht'];
        $descEn = $descTranslations['en'];
        $descFr = $descTranslations['fr'];
        $descEs = $descTranslations['es'];
        $price = floatval($_POST['price'] ?? 0); $comparePrice = !empty($_POST['compare_price']) ? floatval($_POST['compare_price']) : null;
        $stock = intval($_POST['stock'] ?? 0); $categoryId = intval($_POST['category_id'] ?? 1);
        $tags = trim($_POST['tags'] ?? '');
        $conditionLabel = trim($_POST['condition_label'] ?? ''); // Ajoute pa add_product.php
        $isFlash = isset($_POST['is_flash_sale']) ? 1 : 0;
        $flashEnd = !empty($_POST['flash_sale_end']) ? $_POST['flash_sale_end'] : null;
        $imageUrls = []; $imagePositions = [];
        $imageMode = $_POST['image_mode'] ?? 'upload';
        // Foto lokal (upload oswa both)
        if (in_array($imageMode, ['upload', 'both'])) {
            if (!empty($_FILES['product_images']['name'][0])) $imageUrls = handleMultipleImageUpload('product_images');
        }
        if (in_array($imageMode, ['url', 'both'])) {
            $urlInput = trim($_POST['image_url'] ?? '');
            if ($urlInput) {
                foreach (array_map('trim', explode(',', $urlInput)) as $url) {
                    if (!filter_var($url, FILTER_VALIDATE_URL)) continue;
                    // Telechaje imaj URL la epi sove lokal pou evite CORS + kenbe kalite
                    try {
                        $ctx = stream_context_create(['http' => [
                            'timeout'       => 10,
                            'follow_location'=> 1,
                            'user_agent'    => 'Mozilla/5.0 (compatible; HorizonStore/1.0)',
                            'header'        => "Accept: image/*\r\n"
                        ]]);
                        $imgData = @file_get_contents($url, false, $ctx);
                        if ($imgData && strlen($imgData) > 100) {
                            // Detekte ekstansyon reyèl la
                            $finfo = new finfo(FILEINFO_MIME_TYPE);
                            $mime  = $finfo->buffer($imgData);
                            $extMap = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
                            $ext = $extMap[$mime] ?? null;
                            if ($ext && strlen($imgData) <= 5*1024*1024) {
                                $filename = uniqid('img_') . '.' . $ext;
                                if (!is_dir(UPLOAD_PATH)) mkdir(UPLOAD_PATH, 0777, true);
                                if (file_put_contents(UPLOAD_PATH . $filename, $imgData)) {
                                    $imageUrls[] = UPLOAD_URL . $filename;
                                    continue;
                                }
                            }
                        }
                    } catch (Exception $e) {}
                    // Si download echwe, sove URL orijinal la kòm fallback
                    $imageUrls[] = $url;
                }
            }
        }
        $positions = $_POST['image_positions'] ?? [];
        foreach ($imageUrls as $i => $url) $imagePositions[] = ['url'=>$url,'position'=>$positions[$i]??'front','label'=>''];
        if ($action === 'edit_product') {
            $pid = $_POST['product_id'];
            $existing = json_decode($_POST['existing_images']??'[]',true) ?: [];
            $existingPos = json_decode($_POST['existing_positions']??'[]',true) ?: [];
            if (empty($imageUrls)) { $imageUrls = $existing; $imagePositions = $existingPos; }
            else { $imageUrls = array_merge($existing,$imageUrls); $imagePositions = array_merge($existingPos,$imagePositions); }
        }
        $imagesJson = json_encode($imageUrls); $positionsJson = json_encode($imagePositions);
        if ($action === 'add_product') {
            $pid = uuid();
            $db->prepare("INSERT INTO products (id,title,title_ht,title_en,title_fr,title_es,description,desc_ht,desc_en,desc_fr,desc_es,price,compare_price,stock,category_id,seller_id,images,image_positions,is_flash_sale,flash_sale_end,tags,condition_label,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
               ->execute([$pid,$title,$titleHt,$titleEn,$titleFr,$titleEs,$description,$descHt,$descEn,$descFr,$descEs,$price,$comparePrice,$stock,$categoryId,$seller['id'],$imagesJson,$positionsJson,$isFlash,$flashEnd,$tags,$conditionLabel,1]);
            setFlash('success','Pwodui ajoute!');
        } else {
            $db->prepare("UPDATE products SET title=?,title_ht=?,title_en=?,title_fr=?,title_es=?,description=?,desc_ht=?,desc_en=?,desc_fr=?,desc_es=?,price=?,compare_price=?,stock=?,category_id=?,images=?,image_positions=?,is_flash_sale=?,flash_sale_end=?,tags=?,condition_label=?,updated_at=NOW() WHERE id=? AND seller_id=?")
               ->execute([$title,$titleHt,$titleEn,$titleFr,$titleEs,$description,$descHt,$descEn,$descFr,$descEs,$price,$comparePrice,$stock,$categoryId,$imagesJson,$positionsJson,$isFlash,$flashEnd,$tags,$conditionLabel,$pid,$seller['id']]);
            setFlash('success','Pwodui modifye!');
        }
        if (!empty($_POST['variants_json'])) {
            $db->prepare("DELETE FROM product_variants WHERE product_id=?")->execute([$pid]);
            $variants = json_decode($_POST['variants_json'],true) ?: [];
            foreach ($variants as $v) {
                $db->prepare("INSERT INTO product_variants (id,product_id,size,color,color_image,make,year,condition_,price,stock,sku) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                   ->execute([uuid(),$pid,$v['size']??null,$v['color']??null,$v['color_image']??null,$v['make']??null,!empty($v['year'])?(int)$v['year']:null,$v['condition_']??null,!empty($v['price'])?(float)$v['price']:$price,!empty($v['stock'])?(int)$v['stock']:$stock,'SKU-'.uniqid()]);
            }
        }
        // ── Sove Spésifikasyon Teknik ─────────────────────────────────────
        if (!empty($_POST['specs_json'])) {
            try {
                $db->prepare("DELETE FROM product_specifications WHERE product_id=?")->execute([$pid]);
                $specs = json_decode($_POST['specs_json'], true) ?: [];
                $sort  = 0;
                foreach ($specs as $sp) {
                    $k = trim($sp['key'] ?? '');
                    $v = trim($sp['value'] ?? '');
                    if ($k === '' || $v === '') continue;
                    $db->prepare("INSERT INTO product_specifications (id, product_id, spec_key, spec_value, sort_order) VALUES (?,?,?,?,?)")
                       ->execute([uuid(), $pid, $k, $v, $sort++]);
                }
            } catch (Exception $e) { /* tablo pa kreye ankò — itilize migration.sql */ }
        }
        header("Location: dashboard.php?tab=products"); exit;
    }

    if ($action === 'delete_product') {
        $pid_del = $_POST['product_id'];
        // Verifye si pwodui a gen komand
        $checkOrders = $db->prepare("SELECT COUNT(*) FROM order_items WHERE product_id=?");
        $checkOrders->execute([$pid_del]);
        $orderCount = $checkOrders->fetchColumn();
        if ($orderCount > 0) {
            // Pwodui gen komand - dezaktive li olye efase li
            $db->prepare("UPDATE products SET stock=0, is_active=0 WHERE id=? AND seller_id=?")->execute([$pid_del, $seller['id']]);
            setFlash('success','Pwodui dezaktive (li gen komand, li pa ka efase net).');
        } else {
            // Pa gen komand - efase net
            $db->prepare("DELETE FROM product_variants WHERE product_id=?")->execute([$pid_del]);
            $db->prepare("DELETE FROM products WHERE id=? AND seller_id=?")->execute([$pid_del, $seller['id']]);
            setFlash('success','Pwodui efase!');
        }
        header("Location: dashboard.php?tab=products"); exit;
    }
    if ($action === 'update_store') {
        $profileErrors = [];

        $storeName        = trim($_POST['store_name']         ?? '');
        $description      = trim($_POST['description']        ?? '');
        $contactEmail     = trim($_POST['contact_email']      ?? '');
        $productCategory  = trim($_POST['product_category']   ?? '');
        $nifNumber        = trim($_POST['nif_number']         ?? '');
        $deliveryMethods  = $_POST['delivery_methods']        ?? [];
        $deliveryZones    = trim($_POST['delivery_zones']     ?? '');
        $returnPolicyCode = trim($_POST['return_policy_code'] ?? '');
        $sellerPayNatcash = trim($_POST['seller_pay_natcash'] ?? '');
        $sellerPayMoncash = trim($_POST['seller_pay_moncash'] ?? '');
        $workHours        = trim($_POST['work_hours']         ?? '');

        if (empty($storeName))        $profileErrors[] = 'Non magazen obligatwa.';
        if (empty($productCategory))  $profileErrors[] = 'Kategori pwodui prensipal obligatwa.';
        if (empty($nifNumber))        $profileErrors[] = 'Nimewo Patant / NIF obligatwa.';
        if (empty($deliveryMethods))  $profileErrors[] = 'Chwazi omwen yon metòd livrezon.';
        if (empty($deliveryZones))    $profileErrors[] = 'Zòn livrezon obligatwa.';
        if (empty($returnPolicyCode)) $profileErrors[] = 'Politik retou obligatwa.';
        if (empty($sellerPayNatcash) && empty($sellerPayMoncash))
                                      $profileErrors[] = 'Nimewo NatCash oswa MonCash pou resevwa peman obligatwa.';
        if (empty($workHours))        $profileErrors[] = 'Ore travay obligatwa.';

        $storeLogo   = $seller['store_logo']   ?? '';
        $storeBanner = $seller['store_banner']  ?? '';
        $selfieDoc   = $seller['selfie_doc']    ?? '';

        if (!empty($_FILES['store_logo']['name']) && $_FILES['store_logo']['error'] === UPLOAD_ERR_OK) {
            $url = handleImageUpload('store_logo');
            if ($url) $storeLogo = $url;
        } elseif (empty($storeLogo)) {
            $profileErrors[] = 'Logo magazen obligatwa.';
        }

        if (!empty($_FILES['store_banner']['name']) && $_FILES['store_banner']['error'] === UPLOAD_ERR_OK) {
            $url = handleImageUpload('store_banner');
            if ($url) $storeBanner = $url;
        } elseif (empty($storeBanner)) {
            $profileErrors[] = 'Banyè magazen obligatwa.';
        }

        if (!empty($_FILES['selfie_doc']['name']) && $_FILES['selfie_doc']['error'] === UPLOAD_ERR_OK) {
            $url = handleImageUpload('selfie_doc');
            if ($url) $selfieDoc = $url;
        } elseif (empty($selfieDoc)) {
            $profileErrors[] = 'Selfie avèk dokiman idantite obligatwa.';
        }

        $docRow = $db->prepare("SELECT * FROM seller_documents WHERE seller_id=? ORDER BY created_at DESC LIMIT 1");
        $docRow->execute([$seller['id']]); $docRow = $docRow->fetch();
        $docBack = $docRow['doc_back'] ?? '';
        if (!empty($_FILES['doc_back']['name']) && $_FILES['doc_back']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['doc_back']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp','pdf'])) {
                $dir = UPLOAD_PATH . 'documents/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $fn = 'docback_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['doc_back']['tmp_name'], $dir . $fn))
                    $docBack = UPLOAD_URL . 'documents/' . $fn;
            }
        } elseif (empty($docBack)) {
            $profileErrors[] = 'Foto deyè dokiman idantite (recto-verso) obligatwa.';
        }

        if (empty($profileErrors)) {
            $deliveryMethodsJson = json_encode(array_values($deliveryMethods));
            $db->prepare("UPDATE sellers SET
                store_name=?, description=?, contact_email=?,
                product_category=?, nif_number=?, store_logo=?, store_banner=?,
                selfie_doc=?, delivery_methods=?, delivery_zones=?,
                return_policy_code=?, seller_pay_natcash=?, seller_pay_moncash=?,
                work_hours=? WHERE id=?")
               ->execute([
                   $storeName, $description, $contactEmail,
                   $productCategory, $nifNumber, $storeLogo, $storeBanner,
                   $selfieDoc, $deliveryMethodsJson, $deliveryZones,
                   $returnPolicyCode, $sellerPayNatcash, $sellerPayMoncash,
                   $workHours, $seller['id']
               ]);
            if (!empty($docBack) && $docRow) {
                $db->prepare("UPDATE seller_documents SET doc_back=? WHERE seller_id=? ORDER BY created_at DESC LIMIT 1")
                   ->execute([$docBack, $seller['id']]);
            }
            setFlash('success', '\u2705 Pofil magazen mizajou konpletman!');
        } else {
            setFlash('error', '\u274c ' . implode(' | ', $profileErrors));
        }
        header("Location: dashboard.php?tab=settings"); exit;
    }
    if ($action === 'mark_notifications_read') {
        markNotificationsRead($user['id']); echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'mark_notif_one') {
        $nid = $_POST['notif_id'] ?? '';
        if ($nid) $db->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([$nid, $user['id']]);
        echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'delete_notif_one') {
        $nid = $_POST['notif_id'] ?? '';
        if ($nid) $db->prepare("DELETE FROM notifications WHERE id=? AND user_id=?")->execute([$nid, $user['id']]);
        echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'delete_notif_all') {
        $db->prepare("DELETE FROM notifications WHERE user_id=?")->execute([$user['id']]);
        echo json_encode(['ok'=>true]); exit;
    }

    // ── Upload imaj pou koulè variant (AJAX) ──
    if ($action === 'upload_variant_image') {
        $url = handleImageUpload('variant_image');
        if ($url) {
            echo json_encode(['ok' => true, 'url' => $url]);
        } else {
            echo json_encode(['ok' => false, 'error' => 'Upload echwe — verifye format (jpg/png/webp) ak gwosè (<5MB)']);
        }
        exit;
    }
}

// ── DATA ─────────────────────────────────────────────────────
$products = $db->prepare("SELECT p.*, c.name as cat_name FROM products p JOIN categories c ON p.category_id=c.id WHERE p.seller_id=? ORDER BY p.created_at DESC");
$products->execute([$seller['id']]); $products = $products->fetchAll();

// Kòmann — chèche size ak color nan order_items
// Kolòn size ak color ta dwe nan tablo order_items ou a.
// Si yo pa egziste ankò, yo retounen NULL san erè gras a COALESCE.
$orders = $db->prepare("
    SELECT
        o.*,
        u.name      AS user_name,
        u.email     AS user_email,
        u.telephone AS user_phone,
        COALESCE(o.ship_full_name,  a.full_name)  AS delivery_name,
        COALESCE(o.ship_phone,      a.phone)      AS delivery_phone,
        COALESCE(o.ship_address,    a.address)    AS delivery_address,
        COALESCE(o.ship_city,       a.city)       AS delivery_city,
        COALESCE(o.ship_department, a.department) AS delivery_department,
        oi.id       AS item_id,
        oi.quantity,
        oi.price    AS item_price,
        oi.status   AS item_status,
        o.status    AS order_status,
        p.title     AS product_title,
        p.images    AS product_images,
        COALESCE(oi.size,  '')  AS item_size,
        COALESCE(oi.color, '')  AS item_color,
        COALESCE(o.delivery_photo, '') AS delivery_photo,
        o.delivered_at
    FROM order_items oi
    JOIN orders  o ON oi.order_id  = o.id
    JOIN users   u ON o.user_id    = u.id
    JOIN products p ON oi.product_id = p.id
    LEFT JOIN addresses a ON a.id = o.address_id
    WHERE oi.seller_id = ?
    ORDER BY o.created_at DESC
    LIMIT 50
");
$orders->execute([$seller['id']]); $orders = $orders->fetchAll();

$revenue = $db->prepare("SELECT SUM(oi.price * oi.quantity) as total FROM order_items oi WHERE oi.seller_id=?");
$revenue->execute([$seller['id']]); $revenue = $revenue->fetch()['total'] ?? 0;

$notifications = getAllNotifications($user['id']);
$unread        = array_filter($notifications, fn($n) => !$n['is_read']);
$categories    = $db->query("SELECT * FROM categories")->fetchAll();
$activeTab     = $_GET['tab'] ?? 'overview';
$orderFilter   = $_GET['filter'] ?? 'all'; // all | delivered | returned

// Konte pou badge sidebar yo
$countDelivered = count(array_filter($orders, fn($o) => $o['item_status'] === 'DELIVERED'));
$countReturned  = count(array_filter($orders, fn($o) => $o['item_status'] === 'RETURNED'));

// Aplika filtre si nesesè
$ordersFiltered = match($orderFilter) {
    'delivered'  => array_values(array_filter($orders, fn($o) => $o['item_status'] === 'DELIVERED')),
    'returned'   => array_values(array_filter($orders, fn($o) => $o['item_status'] === 'RETURNED')),
    default      => $orders,
};

$db->prepare("INSERT IGNORE INTO wallets (id,user_id) VALUES (?,?)")->execute([uuid(),$user['id']]);
$wallet = $db->prepare("SELECT * FROM wallets WHERE user_id=?");
$wallet->execute([$user['id']]); $wallet = $wallet->fetch();
$walletConfigured = false; $walletHtgEnabled = true; $walletUsdEnabled = true;
try {
    $walletConfigured = (bool)($wallet['accounts_configured'] ?? false);
    $walletHtgEnabled = (bool)($wallet['account_htg_enabled'] ?? true);
    $walletUsdEnabled = (bool)($wallet['account_usd_enabled'] ?? true);
} catch (\Exception $e) {}

$payMethods = $db->prepare("SELECT * FROM wallet_payment_methods WHERE user_id=? AND is_active=1 ORDER BY created_at DESC");
$payMethods->execute([$user['id']]); $payMethods = $payMethods->fetchAll();

$withdrawals = $db->prepare("SELECT wr.*, wpm.label as pm_label, wpm.type as pm_type FROM withdrawal_requests wr LEFT JOIN wallet_payment_methods wpm ON wpm.id=wr.payment_method_id WHERE wr.seller_id=? ORDER BY wr.created_at DESC LIMIT 20");
$withdrawals->execute([$seller['id']]); $withdrawals = $withdrawals->fetchAll();

$transactions = $db->prepare("SELECT * FROM wallet_transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 30");
$transactions->execute([$user['id']]); $transactions = $transactions->fetchAll();

try {
    $deposits = $db->prepare("SELECT * FROM deposit_requests WHERE seller_id=? ORDER BY created_at DESC LIMIT 20");
    $deposits->execute([$seller['id']]);
    $deposits = $deposits->fetchAll();
} catch (\Exception $e) { $deposits = []; }
$depMoncashApi = getPaymentMethod('MONCASH_API');
$depMoncashOk  = (bool)($depMoncashApi['is_active'] ?? false);
$depNatcashApi = getPaymentMethod('NATCASH_API');
$depNatcashOk  = (bool)($depNatcashApi['is_active'] ?? false);

$flash = getFlash();
$categoriesJson = json_encode(array_map(fn($c) => ['id' => (string)$c['id'], 'name' => $c['name']], $categories));

include __DIR__ . '/../../../frontend/components/header.php';
?>
<style>
.sd-wrap{display:flex;min-height:calc(100vh - 60px);background:#f1f5f9}
.sd-sidebar{width:240px;min-width:240px;background:var(--hs-brand-dark,#0f172a);color:#fff;display:flex;flex-direction:column;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:50}
.sd-sidebar-brand{padding:20px 20px 16px;border-bottom:1px solid rgba(255,255,255,.08);display:flex;align-items:center;gap:10px}
.sd-brand-icon{width:38px;height:38px;background:var(--hs-brand-grad,linear-gradient(135deg,#3b82f6,#1d4ed8));border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.2rem}
.sd-brand-text{font-size:.88rem;font-weight:800;color:#fff}
.sd-brand-sub{font-size:.68rem;color:#64748b;font-weight:500;text-transform:uppercase;letter-spacing:.5px}
.sd-store-info{padding:14px 20px;border-bottom:1px solid rgba(255,255,255,.06);background:rgba(255,255,255,.03)}
.sd-store-name{font-size:.9rem;font-weight:700;color:#e2e8f0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sd-store-status{font-size:.7rem;color:#22c55e;font-weight:600;display:flex;align-items:center;gap:4px;margin-top:2px}
.sd-store-status::before{content:'';width:6px;height:6px;background:#22c55e;border-radius:50%}
.sd-nav{flex:1;padding:12px 0}
.sd-nav-section{padding:8px 20px 4px;font-size:.65rem;font-weight:700;color:#475569;letter-spacing:1px;text-transform:uppercase}
.sd-nav-item{display:flex;align-items:center;gap:12px;padding:11px 20px;color:#94a3b8;text-decoration:none;font-size:.88rem;font-weight:500;transition:all .15s;margin:1px 8px;border-radius:8px}
.sd-nav-item:hover{color:#e2e8f0;background:rgba(255,255,255,.06)}
.sd-nav-item.active{color:#fff;background:var(--hs-brand-light,#2563eb);box-shadow:0 2px 12px rgba(0,0,0,.3)}
.sd-nav-icon{width:20px;text-align:center;font-size:1rem;opacity:.8}
.sd-nav-item.active .sd-nav-icon{opacity:1}
.sd-nav-badge{margin-left:auto;background:#ef4444;color:#fff;font-size:.65rem;font-weight:700;padding:2px 7px;border-radius:50px;min-width:20px;text-align:center}
.sd-subnav{display:flex;flex-direction:column;gap:1px;padding:2px 8px 6px 16px}
.sd-subnav-item{display:flex;align-items:center;gap:8px;padding:7px 12px;color:#94a3b8;text-decoration:none;font-size:.78rem;font-weight:600;border-radius:7px;transition:all .15s;border-left:2px solid transparent}
.sd-subnav-item:hover{color:#e2e8f0;background:rgba(255,255,255,.07);border-left-color:rgba(255,255,255,.2)}
.sd-subnav-item.active{color:#fff;background:rgba(255,255,255,.1);border-left-color:var(--hs-brand-light,#3b82f6)}
.sd-subnav-badge{margin-left:auto;font-size:.6rem;font-weight:700;padding:1px 6px;border-radius:50px;min-width:16px;text-align:center}
.sd-sidebar-footer{padding:14px 16px;border-top:1px solid rgba(255,255,255,.06)}
.sd-sidebar-footer a{display:flex;align-items:center;gap:8px;color:#64748b;text-decoration:none;font-size:.82rem;padding:8px 10px;border-radius:8px;transition:all .15s}
.sd-sidebar-footer a:hover{color:#94a3b8;background:rgba(255,255,255,.04)}
.sd-main{flex:1;min-width:0;display:flex;flex-direction:column}
.sd-topbar{background:#fff;border-bottom:1px solid #e2e8f0;padding:0 28px;height:62px;display:flex;align-items:center;justify-content:space-between;gap:16px;position:sticky;top:0;z-index:30}
.sd-topbar-title{font-size:1.15rem;font-weight:800;color:#0f172a}
.sd-topbar-date{font-size:.8rem;color:#94a3b8}
.sd-topbar-right{display:flex;align-items:center;gap:10px}
.sd-content{flex:1;padding:28px;overflow-x:hidden}
.sd-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:28px}
.sd-stat{border-radius:16px;padding:22px;color:#fff;position:relative;overflow:hidden}
.sd-stat::after{content:'';position:absolute;top:-20px;right:-20px;width:80px;height:80px;background:rgba(255,255,255,.08);border-radius:50%}
.sd-stat-icon{font-size:1.8rem;margin-bottom:10px;display:block}
.sd-stat-val{font-size:1.7rem;font-weight:800;line-height:1;margin-bottom:4px}
.sd-stat-lbl{font-size:.78rem;opacity:.8;font-weight:500}
.sc-blue{background:linear-gradient(135deg,#3b82f6,#1d4ed8)}
.sc-green{background:linear-gradient(135deg,#22c55e,#16a34a)}
.sc-amber{background:linear-gradient(135deg,#f59e0b,#d97706)}
.sc-purple{background:linear-gradient(135deg,#a855f7,#7c3aed)}
.sd-card{background:#fff;border-radius:14px;border:1px solid #e2e8f0;overflow:hidden;margin-bottom:20px}
/* ── Seller Order Detail Modal styles ── */
.sd-modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:1000;align-items:center;justify-content:center}
.sd-modal-overlay.open{display:flex}
.sd-modal-box{background:#fff;border-radius:16px;width:94%;max-width:520px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.4)}
.sd-modal-header{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid #e2e8f0}
.sd-modal-body{padding:20px}
.sd-modal-close{background:none;border:1px solid #e2e8f0;border-radius:8px;width:28px;height:28px;cursor:pointer;font-size:.9rem;display:flex;align-items:center;justify-content:center}
.sd-od-imgs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.sd-od-img{width:72px;height:72px;object-fit:cover;border-radius:10px;border:2px solid #e2e8f0}
.sd-od-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.sd-od-field{background:#f8fafc;border-radius:10px;padding:10px 14px}
.sd-od-label{font-size:.68rem;font-weight:700;text-transform:uppercase;color:#94a3b8;margin-bottom:3px}
.sd-od-val{font-size:.9rem;font-weight:600;color:#0f172a}

.sd-card-header{padding:18px 22px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between}
.sd-card-title{font-size:1rem;font-weight:700;color:#0f172a}
.sd-card-body{padding:22px}
.sd-table{width:100%;border-collapse:collapse}
.sd-table th{padding:10px 14px;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#64748b;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left}
.sd-table td{padding:12px 14px;font-size:.875rem;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:middle}
.sd-table tr:last-child td{border-bottom:none}
.sd-table tr:hover td{background:#fafbfc}
.sd-badge{display:inline-flex;align-items:center;padding:3px 10px;border-radius:50px;font-size:.72rem;font-weight:700;letter-spacing:.3px}
.badge-success{background:#dcfce7;color:#166534}.badge-warning{background:#fef3c7;color:#92400e}.badge-danger{background:#fee2e2;color:#991b1b}.badge-info{background:#dbeafe;color:#1e40af}.badge-gray{background:#f1f5f9;color:#475569}
/* Pill pou variyan */
.var-pill{display:inline-flex;align-items:center;gap:4px;background:#f1f5f9;color:#475569;font-size:.7rem;font-weight:600;padding:2px 8px;border-radius:20px;white-space:nowrap}
.var-pill.size{background:#dbeafe;color:#1e40af}
.var-pill.color{background:#fce7f3;color:#9d174d}
.var-pill.qty{background:#dcfce7;color:#166534}
.sd-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;font-size:.875rem;font-weight:600;cursor:pointer;border:none;text-decoration:none;transition:all .15s}
.sd-btn-primary{background:var(--hs-brand-light,#3b82f6);color:#fff}.sd-btn-primary:hover{filter:brightness(.88)}
.sd-btn-success{background:#22c55e;color:#fff}.sd-btn-success:hover{background:#16a34a}
.sd-btn-outline{background:#fff;color:#374151;border:1.5px solid #e2e8f0}.sd-btn-outline:hover{border-color:#94a3b8;background:#f8fafc}
.sd-btn-danger{background:#ef4444;color:#fff}.sd-btn-danger:hover{background:#dc2626}
.sd-btn-sm{padding:6px 12px;font-size:.8rem}
.sd-flash{padding:13px 18px;border-radius:10px;font-size:.88rem;font-weight:600;margin-bottom:20px;display:flex;align-items:center;gap:10px;border-left:4px solid}
.sd-flash.success{background:#f0fdf4;border-color:#22c55e;color:#166534}
.sd-flash.error{background:#fef2f2;border-color:#ef4444;color:#991b1b}
.sd-pgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px}
.sd-pcard{border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff;transition:box-shadow .2s,transform .2s}
.sd-pcard:hover{box-shadow:0 8px 24px rgba(0,0,0,.1);transform:translateY(-2px)}
.sd-pthumb{width:100%;height:140px;object-fit:cover;display:block;background:#f8fafc}
.sd-pthumb-ph{width:100%;height:140px;display:flex;align-items:center;justify-content:center;background:#f8fafc;font-size:3rem}
.sd-pinfo{padding:12px}
.sd-pname{font-size:.88rem;font-weight:700;color:#0f172a;margin-bottom:6px;line-height:1.3}
.sd-pprice{font-size:1rem;font-weight:800;color:#3b82f6}
.sd-pactions{padding:10px 12px;border-top:1px solid #f1f5f9;display:flex;gap:6px}
.sd-walgrid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px}
.sd-walcard{border-radius:16px;padding:24px;color:#fff;position:relative;overflow:hidden}
.sd-walcard::before{content:'';position:absolute;bottom:-30px;right:-30px;width:120px;height:120px;background:rgba(255,255,255,.06);border-radius:50%}
.sd-walcard .wlbl{font-size:.82rem;opacity:.8;margin-bottom:10px}
.sd-walcard .wamt{font-size:2rem;font-weight:800;line-height:1}
.sd-walcard .wcur{font-size:.9rem;opacity:.6;margin-left:4px}
.sd-walcard .wsub{font-size:.72rem;opacity:.6;margin-top:8px}
.wal-setup{background:#f8fafc;border:2px dashed #cbd5e1;border-radius:16px;padding:40px;text-align:center}
.wal-choice{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:24px auto;max-width:480px}
.wal-opt{border:2px solid #e2e8f0;border-radius:14px;padding:24px 16px;cursor:pointer;transition:all .2s;background:#fff;position:relative}
.wal-opt input[type=checkbox]{position:absolute;top:12px;right:12px;width:18px;height:18px;cursor:pointer;accent-color:#3b82f6}
.wal-opt:has(input:checked){border-color:#3b82f6;background:#eff6ff;box-shadow:0 0 0 4px rgba(59,130,246,.1)}
.wal-opt .woi{font-size:2.5rem;margin-bottom:10px}
.wal-opt .won{font-size:1rem;font-weight:700;color:#0f172a}
.wal-opt .wod{font-size:.78rem;color:#64748b;margin-top:4px}
.sd-fgroup{margin-bottom:16px}
.sd-flabel{display:block;font-size:.78rem;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px}
.sd-fcontrol{width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:8px;font-size:.9rem;color:#0f172a;background:#fff;outline:none;transition:border-color .2s;box-sizing:border-box}
.sd-fcontrol:focus{border-color:#3b82f6}
select.sd-fcontrol{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:36px}
.sd-bell-wrap{position:relative}
.sd-bell{width:40px;height:40px;border-radius:10px;border:1.5px solid #e2e8f0;background:#fff;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;position:relative}
.sd-bell-dot{position:absolute;top:-3px;right:-3px;background:#ef4444;color:#fff;border-radius:50%;width:18px;height:18px;font-size:.6rem;display:flex;align-items:center;justify-content:center;font-weight:700}
.sd-notif-panel{display:none;position:absolute;top:48px;right:0;background:#fff;border:1px solid #e2e8f0;border-radius:14px;box-shadow:0 8px 32px rgba(0,0,0,.12);width:320px;z-index:300;max-height:380px;overflow-y:auto}
.sd-empty{text-align:center;padding:48px 20px;color:#94a3b8}
.sd-empty-icon{font-size:4rem;margin-bottom:14px}
.variant-section{border:1.5px solid #e2e8f0;border-radius:12px;padding:16px;background:#f8fafc}
.color-select-wrap{position:relative;display:flex;align-items:center}
.color-select-wrap select{padding-left:34px!important}
.color-swatch-preview{position:absolute;left:10px;width:16px;height:16px;border-radius:50%;background:#e2e8f0;border:1.5px solid rgba(0,0,0,.12);pointer-events:none;z-index:1;transition:background .2s}
.variant-hint{font-size:.78rem;color:#1d4ed8;margin-bottom:10px;padding:8px 12px;background:#eff6ff;border-radius:8px;border-left:3px solid #3b82f6}
.variant-btns{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
.vbtn{padding:7px 14px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;font-size:.82rem;font-weight:600;cursor:pointer;transition:all .15s}
.vbtn:hover{border-color:#3b82f6;color:#3b82f6;background:#eff6ff}
.variant-row{display:flex;flex-wrap:wrap;gap:8px;background:#fff;border-radius:10px;padding:12px;border:1.5px solid #e2e8f0;margin-bottom:8px;align-items:center;box-shadow:0 1px 4px rgba(0,0,0,.04)}
.variant-row .sd-fcontrol{padding:8px 10px;font-size:.83rem;flex:1;min-width:90px}
.variant-row .vdel{background:#ef4444;color:#fff;border:none;border-radius:8px;width:32px;height:32px;cursor:pointer;font-size:.9rem;flex-shrink:0}
@media(max-width:900px){.sd-stats{grid-template-columns:1fr 1fr}}
@media(max-width:900px){.sd-topbar{padding:0 16px}.sd-content{padding:16px}}
@media(max-width:600px){.sd-stats{grid-template-columns:1fr}.sd-walgrid{grid-template-columns:1fr}.wal-choice{grid-template-columns:1fr}}
</style>

<div class="sd-wrap">
<aside class="sd-sidebar">
    <div class="sd-sidebar-brand">
        <?php
        $logoExts = ['png','jpg','jpeg','webp','svg','gif'];
        $siteLogoUrl = '';
        foreach ($logoExts as $_ext) {
            $_p = __DIR__ . '/../../../images/hs_logo.' . $_ext;
            if (file_exists($_p)) { $siteLogoUrl = SITE_URL . '/images/hs_logo.' . $_ext . '?v=' . filemtime($_p); break; }
        }
        ?>
        <?php if ($siteLogoUrl): ?>
        <div class="sd-brand-icon" style="background:transparent;padding:0;cursor:pointer;overflow:hidden" onclick="openLogoLightbox('<?= htmlspecialchars($siteLogoUrl) ?>')" title="Klike pou wè nan plen ekran">
            <img src="<?= htmlspecialchars($siteLogoUrl) ?>" alt="Logo HorizonStore"
                 style="width:38px;height:38px;object-fit:contain;border-radius:8px;display:block"
                 onerror="this.parentElement.innerHTML='🏪';this.parentElement.style.background='linear-gradient(135deg,#3b82f6,#1d4ed8)';this.parentElement.style.cursor='default';this.parentElement.onclick=null">
        </div>
        <?php else: ?>
        <div class="sd-brand-icon">🏪</div>
        <?php endif; ?>
        <div><div class="sd-brand-text">HorizonStore</div><div class="sd-brand-sub">Panneau Vandè</div></div>
    </div>

    <!-- Lightbox pou logo -->
    <div id="logo-lightbox" onclick="this.style.display='none'"
         style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.88);z-index:99999;align-items:center;justify-content:center;cursor:zoom-out;backdrop-filter:blur(6px)">
        <div style="position:relative;max-width:90vw;max-height:90vh;display:flex;flex-direction:column;align-items:center;gap:14px">
            <img id="logo-lightbox-img" src="" alt="Logo"
                 style="max-width:90vw;max-height:80vh;object-fit:contain;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.6)">
            <div style="color:rgba(255,255,255,.5);font-size:.78rem;font-weight:600">Klike nenpòt kote pou fèmen</div>
        </div>
    </div>
    <div class="sd-store-info">
        <div class="sd-store-name"><?= htmlspecialchars($seller['store_name']) ?></div>
        <div class="sd-store-status">Vandè Aktif</div>
    </div>
    <nav class="sd-nav">
        <div class="sd-nav-section">Jeneral</div>
        <a href="?tab=overview" class="sd-nav-item <?= $activeTab==='overview'?'active':'' ?>"><span class="sd-nav-icon">📊</span> <?= t('sd_nav_overview') ?></a>
        <a href="?tab=products" class="sd-nav-item <?= $activeTab==='products'?'active':'' ?>"><span class="sd-nav-icon">📦</span> <?= t('sd_nav_products') ?><?php if(count($products)>0): ?><span class="sd-nav-badge"><?= count($products) ?></span><?php endif; ?></a>
        <a href="?tab=orders" class="sd-nav-item <?= $activeTab==='orders'?'active':'' ?>"><span class="sd-nav-icon">🛒</span> <?= t('sd_nav_orders') ?><?php $pen=array_filter($orders,fn($o)=>$o['item_status']==='PENDING');if(count($pen)>0): ?><span class="sd-nav-badge"><?= count($pen) ?></span><?php endif; ?></a>

        <?php /* ── Sous-navigasyon Kòmann ── */ ?>
        <div class="sd-subnav">
            <a href="?tab=orders&filter=delivered" class="sd-subnav-item <?= ($activeTab==='orders'&&$orderFilter==='delivered')?'active':'' ?>">
                <span>📦</span> <?= t('sd_nav_delivery') ?>
                <?php if($countDelivered > 0): ?>
                <span class="sd-subnav-badge" style="background:rgba(34,197,94,.25);color:#4ade80"><?= $countDelivered ?></span>
                <?php endif; ?>
            </a>
            <a href="?tab=orders&filter=returned" class="sd-subnav-item <?= ($activeTab==='orders'&&$orderFilter==='returned')?'active':'' ?>">
                <span>↩️</span> <?= t('sd_nav_returns') ?>
                <?php if($countReturned > 0): ?>
                <span class="sd-subnav-badge" style="background:rgba(239,68,68,.2);color:#f87171"><?= $countReturned ?></span>
                <?php endif; ?>
            </a>
        </div>
        <div class="sd-nav-section">Finansye</div>
        <a href="?tab=wallet" class="sd-nav-item <?= $activeTab==='wallet'?'active':'' ?>"><span class="sd-nav-icon">💰</span> <?= t('sd_nav_wallet') ?></a>
        <a href="?tab=balance" class="sd-nav-item <?= $activeTab==='balance'?'active':'' ?>"><span class="sd-nav-icon">⚖️</span> <?= t('sd_tab_balance') ?></a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/analytics.php" class="sd-nav-item"><span class="sd-nav-icon">📊</span> Analytics</a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/delivery.php" class="sd-nav-item"><span class="sd-nav-icon">🚚</span> <?= t('sd_nav_delivery') ?></a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/import_products.php" class="sd-nav-item"><span class="sd-nav-icon">📥</span> <?= t('sd_nav_import_products') ?></a>
        <div class="sd-nav-section">Kont</div>
        <a href="?tab=settings" class="sd-nav-item <?= $activeTab==='settings'?'active':'' ?>"><span class="sd-nav-icon">⚙️</span> Paramèt</a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/finance_report.php" class="sd-nav-item"><span class="sd-nav-icon">🏦</span> Relve Bank</a>
        <a href="<?= SITE_URL ?>/frontend/pages/messages.php" class="sd-nav-item"><span class="sd-nav-icon">💬</span> Mesaj</a>
    </nav>
    <div class="sd-sidebar-footer">
        <a href="<?= SITE_URL ?>/" target="_blank"><span>🌐</span> Vizite Boutik</a>
        <a href="<?= SITE_URL ?>/backend/auth/logout.php"><span>🚪</span> Dekonekte</a>
    </div>
</aside>
<div class="sd-overlay" id="sdSidebarOverlay"></div>

<div class="sd-main">
    <div class="sd-topbar">
        <div>
            <div class="sd-topbar-title"><?php $tn=['overview'=>t('sd_tab_overview'),'products'=>t('sd_tab_products'),'orders'=>t('sd_tab_orders'),'wallet'=>t('sd_tab_wallet'),'balance'=>t('sd_tab_balance'),'settings'=>t('sd_tab_settings')];echo $tn[$activeTab]??t('sd_tab_default')?></div>
            <div class="sd-topbar-date"><?= date('d/m/Y') ?></div>
        </div>
        <div class="sd-topbar-right">
            <div class="sd-bell-wrap">
                <button class="sd-bell" onclick="toggleNotif()">🔔<?php if(count($unread)>0): ?><span class="sd-bell-dot"><?= count($unread) ?></span><?php endif; ?></button>
                <div id="notifPanel" class="sd-notif-panel">
                    <div style="padding:10px 14px;border-bottom:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center">
                        <strong style="font-size:.88rem">🔔 Notifikasyon</strong>
                        <div style="display:flex;gap:8px">
                            <?php if(!empty($unread)): ?><button onclick="markAllRead()" style="font-size:.74rem;color:#3b82f6;background:none;border:none;cursor:pointer;font-weight:600">✅ Tout li</button><?php endif; ?>
                            <?php if(!empty($notifications)): ?><button onclick="deleteAllNotif()" style="font-size:.74rem;color:#e05252;background:none;border:none;cursor:pointer;font-weight:600">🗑 Efase tout</button><?php endif; ?>
                        </div>
                    </div>
                    <?php foreach(array_slice($notifications,0,10) as $n):
                        $nData = json_decode($n['data']??'{}',true)??[];
                        $nLink = '#';
                        if(!empty($nData['order_id'])) $nLink = SITE_URL.'/seller/frontend/pages/orders.php?id='.$nData['order_id'];
                    ?>
                    <div style="border-bottom:1px solid #f8fafc;<?= !$n['is_read']?'background:#eff6ff':'' ?>">
                        <div style="padding:11px 14px;cursor:pointer" onclick="notifClick('<?= $n['id'] ?>','<?= addslashes($nLink) ?>')">
                            <div style="font-size:.84rem;font-weight:<?= !$n['is_read']?'700':'400' ?>;color:#0f172a;margin-bottom:2px"><?= htmlspecialchars($n['title']) ?></div>
                            <div style="font-size:.77rem;color:#64748b;margin-bottom:3px"><?= htmlspecialchars($n['body']??'') ?></div>
                            <div style="font-size:.71rem;color:#94a3b8"><?= date('d/m H:i',strtotime($n['created_at'])) ?></div>
                        </div>
                        <div style="display:flex;border-top:1px solid #f1f5f9">
                            <?php if(!$n['is_read']): ?>
                            <button onclick="markOneNotif('<?= $n['id'] ?>')" style="flex:1;padding:6px;font-size:.73rem;color:#3b82f6;background:none;border:none;cursor:pointer;font-weight:600;border-right:1px solid #f1f5f9">✅ Mak li</button>
                            <?php endif; ?>
                            <button onclick="deleteOneNotif('<?= $n['id'] ?>')" style="flex:1;padding:6px;font-size:.73rem;color:#e05252;background:none;border:none;cursor:pointer;font-weight:600">🗑 Efase</button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if(empty($notifications)): ?><p style="text-align:center;padding:20px;color:#94a3b8;font-size:.85rem">Pa gen notifikasyon</p><?php endif; ?>
                </div>
            </div>
            <button onclick="showAddProduct()" class="sd-btn sd-btn-primary"><i class="fas fa-plus"></i> Nouvo Pwodui</button>
        </div>
    </div>

    <div class="sd-content">
        <?php if($flash): ?><div class="sd-flash <?= $flash['type'] ?>"><?= $flash['type']==='success'?'✅':'❌' ?> <?= htmlspecialchars($flash['msg']) ?></div><?php endif; ?>

<?php if($activeTab==='overview'): ?>
        <div class="sd-stats">
            <div class="sd-stat sc-blue"><span class="sd-stat-icon">📦</span><div class="sd-stat-val"><?= count($products) ?></div><div class="sd-stat-lbl">Pwodui Total</div></div>
            <div class="sd-stat sc-green"><span class="sd-stat-icon">🛒</span><div class="sd-stat-val"><?= count($orders) ?></div><div class="sd-stat-lbl">Kòmann Total</div></div>
            <div class="sd-stat sc-amber"><span class="sd-stat-icon">💵</span><div class="sd-stat-val" style="font-size:1.2rem">HTG <?= number_format($revenue,0) ?></div><div class="sd-stat-lbl">Revni Total</div></div>
            <div class="sd-stat sc-purple"><span class="sd-stat-icon">💰</span><div class="sd-stat-val" style="font-size:1.2rem"><?= number_format($wallet['balance_htg']??0,0) ?></div><div class="sd-stat-lbl">Balans HTG</div></div>
        </div>

        <!-- Kòmann resan (apèsi) -->
        <div class="sd-card">
            <div class="sd-card-header"><div class="sd-card-title">🕒 Kòmann Resan</div><a href="?tab=orders" class="sd-btn sd-btn-outline sd-btn-sm">Wè Tout</a></div>
            <?php if(empty($orders)): ?>
                <div class="sd-empty"><div class="sd-empty-icon">🛒</div><p>Pa gen kòmann encore</p></div>
            <?php else: ?>
            <div style="overflow-x:auto"><table class="sd-table">
                <thead><tr><th>#Kòmann</th><th>Pwodui</th><th>Variyan</th><th>Kliyan</th><th>Montan</th><th>Eta</th><th></th></tr></thead>
                <tbody>
                <?php foreach(array_slice($orders,0,6) as $o):
                  $oimgs=json_decode($o['product_images']??'[]',true);
                  if(!is_array($oimgs))$oimgs=[];
                  if(empty($oimgs)&&!empty($o['product_images']))$oimgs=[$o['product_images']];
                  $oimg0=$oimgs[0]??'';
                  $oimg0=($oimg0&&!str_starts_with($oimg0,'http'))?SITE_URL.'/uploads/'.$oimg0:$oimg0;
                ?>
                <tr>
                    <td><code style="font-size:.78rem;background:#f1f5f9;padding:3px 7px;border-radius:4px"><?= htmlspecialchars($o['order_number']??'#'.substr($o['id'],0,8)) ?></code></td>
                    <td style="max-width:140px">
                      <div style="display:flex;align-items:center;gap:8px">
                        <?php if($oimg0): ?><img src="<?= htmlspecialchars($oimg0) ?>" style="width:36px;height:36px;object-fit:cover;border-radius:6px;flex-shrink:0" onerror="this.style.display='none'"><?php endif; ?>
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($o['product_title']) ?></span>
                      </div>
                    </td>
                    <td>
                        <div style="display:flex;flex-wrap:wrap;gap:4px">
                            <?php if(!empty($o['item_size'])): ?>
                                <span class="var-pill size">📐 <?= htmlspecialchars($o['item_size']) ?></span>
                            <?php endif; ?>
                            <?php if(!empty($o['item_color'])): ?>
                                <span class="var-pill color">🎨 <?= htmlspecialchars($o['item_color']) ?></span>
                            <?php endif; ?>
                            <span class="var-pill qty">×<?= $o['quantity'] ?></span>
                        </div>
                    </td>
                    <td><?= htmlspecialchars($o['user_name']) ?></td>
                    <td style="font-weight:700">HTG <?= number_format($o['item_price']*$o['quantity'],2) ?></td>
                    <td><span class="sd-badge <?= $o['item_status']==='DELIVERED'?'badge-success':($o['item_status']==='CANCELLED'?'badge-danger':'badge-warning') ?>"><?= $o['item_status'] ?></span></td>
                    <td>
                      <div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center">
                        <button onclick="oSD(<?= htmlspecialchars(json_encode(['id'=>$o['id'],'order_number'=>$o['order_number']??'','product_title'=>$o['product_title'],'product_images'=>$o['product_images']??'[]','item_size'=>$o['item_size'],'item_color'=>$o['item_color'],'quantity'=>$o['quantity'],'item_price'=>$o['item_price'],'item_status'=>$o['item_status'],'order_status'=>$o['order_status'],'delivery_photo'=>$o['delivery_photo'],'delivered_at'=>$o['delivered_at']??'','user_name'=>$o['user_name'],'created_at'=>$o['created_at']]),ENT_QUOTES) ?>)" style="background:#3b82f6;color:#fff;border:none;border-radius:6px;padding:4px 10px;font-size:.72rem;cursor:pointer">👁 Detay</button>
                        <?php if(!in_array($o['order_status'],['DELIVERED','CANCELLED'])): ?>
                        <button onclick="openCamModal('<?= $o['id'] ?>','<?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?>')" style="background:rgba(76,175,125,.2);color:#4caf7d;border:none;border-radius:6px;padding:4px 10px;font-size:.72rem;cursor:pointer;font-weight:700">📷 Livrezon</button>
                        <?php endif; ?>
                        <?php if($o['order_status']==='DELIVERED'): ?>
                        <button onclick="openPhotoHistory('<?= $o['id'] ?>','<?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?>','<?= htmlspecialchars($o['delivery_photo']) ?>','<?= $o['delivered_at'] ? date('d/m/Y H:i',strtotime($o['delivered_at'])) : '' ?>')" style="background:rgba(156,39,176,.18);color:#ce93d8;border:none;border-radius:6px;padding:4px 10px;font-size:.72rem;cursor:pointer;font-weight:700">🗂️ Foto</button>
                        <?php endif; ?>
                      </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>

        <!-- Pwodui resan -->
        <div class="sd-card">
            <div class="sd-card-header"><div class="sd-card-title">📦 Pwodui Resan</div><div style="display:flex;gap:8px;align-items:center"><a href="add_product.php" class="sd-btn sd-btn-primary sd-btn-sm" style="text-decoration:none"><i class="fas fa-bolt"></i> Rapid</a><a href="?tab=products" class="sd-btn sd-btn-outline sd-btn-sm">Wè Tout</a></div></div>
            <?php if(empty($products)): ?>
                <div class="sd-empty"><div class="sd-empty-icon">📦</div><p>Pa gen pwodui encore</p><div style="display:flex;gap:8px;justify-content:center;margin-top:14px"><a href="add_product.php" class="sd-btn sd-btn-primary" style="text-decoration:none">⚡ Ajoute Rapid</a><button onclick="showAddProduct()" class="sd-btn sd-btn-outline">+ Klasik</button></div></div>
            <?php else: ?>
            <div class="sd-pgrid" style="padding:16px">
                <?php foreach(array_slice($products,0,4) as $p): $imgs=json_decode($p['images']??'[]',true); ?>
                <div class="sd-pcard">
                    <?php if($imgs&&$imgs[0]): ?><img src="<?= htmlspecialchars($imgs[0]) ?>" class="sd-pthumb" alt=""><?php else: ?><div class="sd-pthumb-ph">🖼️</div><?php endif; ?>
                    <div class="sd-pinfo"><div class="sd-pname"><?= htmlspecialchars(substr($p['title'],0,32)) ?></div><div style="display:flex;justify-content:space-between;margin-top:4px"><span class="sd-pprice">HTG <?= number_format($p['price'],0) ?></span><span style="font-size:.78rem;color:#64748b">📦 <?= $p['stock'] ?></span></div></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

<?php elseif($activeTab==='products'): ?>
        <div class="sd-card">
            <div class="sd-card-header"><div class="sd-card-title">📦 Pwodui Ou (<?= count($products) ?>)</div><div style="display:flex;gap:8px;align-items:center"><a href="add_product.php" class="sd-btn sd-btn-primary sd-btn-sm" style="text-decoration:none"><i class="fas fa-bolt"></i> Rapid</a><button onclick="showAddProduct()" class="sd-btn sd-btn-outline sd-btn-sm"><i class="fas fa-plus"></i> Klasik</button></div></div>
            <?php if(empty($products)): ?>
                <div class="sd-empty"><div class="sd-empty-icon">📦</div><p style="font-weight:600;color:#475569">Pa gen pwodui encore</p><div style="display:flex;gap:8px;justify-content:center;margin-top:14px"><a href="add_product.php" class="sd-btn sd-btn-primary" style="text-decoration:none">⚡ Ajoute Rapid</a><button onclick="showAddProduct()" class="sd-btn sd-btn-outline">+ Klasik</button></div></div>
            <?php else: ?>
            <div class="sd-pgrid" style="padding:20px">
                <?php foreach($products as $p): $imgs=json_decode($p['images']??'[]',true); ?>
                <div class="sd-pcard">
                    <div style="position:relative">
                        <?php if($imgs&&$imgs[0]): ?><img src="<?= htmlspecialchars($imgs[0]) ?>" class="sd-pthumb" alt=""><?php else: ?><div class="sd-pthumb-ph">🖼️</div><?php endif; ?>
                        <?php if($p['is_flash_sale']): ?><span style="position:absolute;top:8px;left:8px;background:#ef4444;color:#fff;font-size:.65rem;font-weight:700;padding:2px 8px;border-radius:50px">🔥 FLASH</span><?php endif; ?>
                    </div>
                    <div class="sd-pinfo">
                        <div class="sd-pname"><?= htmlspecialchars(substr($p['title'],0,36)) ?></div>
                        <div style="font-size:.75rem;color:#64748b;margin-bottom:6px"><?= htmlspecialchars($p['cat_name']) ?></div>
                        <div style="display:flex;justify-content:space-between"><span class="sd-pprice">HTG <?= number_format($p['price'],0) ?></span><span style="font-size:.78rem;color:#64748b">📦 <?= $p['stock'] ?></span></div>
                    </div>
                    <div class="sd-pactions">
                        <button onclick="editProduct(<?= htmlspecialchars(json_encode($p)) ?>)" class="sd-btn sd-btn-outline sd-btn-sm" style="flex:1"><i class="fas fa-edit"></i> Edit</button>
                        <a href="<?= SITE_URL ?>/seller/backend/xlsx_template.php?id=<?= urlencode($p['id']) ?>" class="sd-btn sd-btn-outline sd-btn-sm" title="Telechaje fòm pou modifye via Excel"><i class="fas fa-file-excel"></i></a>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Efase pwodui sa?')">
                            <input type="hidden" name="action" value="delete_product">
                            <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="sd-btn sd-btn-danger sd-btn-sm"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

<?php elseif($activeTab==='orders'): ?>
        <div class="sd-card">
            <div class="sd-card-header">
                <?php
                $filterLabel = match($orderFilter) {
                    'delivered'  => '📦 Livraison',
                    'returned'   => '↩️ Retounen',
                    default      => '🛒 Tout Kòmann',
                };
                ?>
                <div class="sd-card-title"><?= $filterLabel ?> (<?= count($ordersFiltered) ?>)</div>
                <div style="display:flex;gap:8px;align-items:center">
                    <?php if($orderFilter !== 'all'): ?>
                    <a href="?tab=orders&filter=all" style="font-size:.75rem;color:#64748b;text-decoration:none;background:#f1f5f9;padding:4px 10px;border-radius:6px">✕ Efase filtre</a>
                    <?php endif; ?>
                    <div style="font-size:.75rem;color:#64748b">Size · Koule · Qte chwazi kliyan yo montre isit</div>
                </div>
            </div>
            <?php if(empty($ordersFiltered)): ?>
                <div class="sd-empty"><div class="sd-empty-icon"><?= $orderFilter==='returned'?'↩️':($orderFilter==='delivered'?'📦':'🛒') ?></div><p><?= $orderFilter==='returned'?'Pa gen kòmann retounen':($orderFilter==='delivered'?'Pa gen pwodui livre ankò':'Pa gen kòmann encore') ?></p></div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="sd-table">
                <thead>
                    <tr>
                        <th>#Kòmann</th>
                        <th>Pwodui</th>
                        <th>Variyan Chwazi</th>
                        <th>Kliyan</th>
                        <th>Montan</th>
                        <th>Eta</th>
                        <th>Dat</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($ordersFiltered as $o):
                  $foimgs=json_decode($o['product_images']??'[]',true);
                  if(!is_array($foimgs))$foimgs=[];
                  if(empty($foimgs)&&!empty($o['product_images']))$foimgs=[$o['product_images']];
                  $foimg=$foimgs[0]??'';
                  $foimg=($foimg&&!str_starts_with($foimg,'http'))?SITE_URL.'/uploads/'.$foimg:$foimg;
                ?>
                <tr>
                    <td><code style="font-size:.75rem;background:#f1f5f9;padding:3px 7px;border-radius:4px"><?= htmlspecialchars($o['order_number']??'#'.substr($o['id'],0,8)) ?></code></td>

                    <td style="max-width:180px">
                      <div style="display:flex;align-items:center;gap:8px">
                        <?php if($foimg): ?><img src="<?= htmlspecialchars($foimg) ?>" style="width:40px;height:40px;object-fit:cover;border-radius:7px;flex-shrink:0;border:1px solid #e2e8f0" onerror="this.style.display='none'"><?php else: ?><div style="width:40px;height:40px;background:#f1f5f9;border-radius:7px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:1.2rem">🛒</div><?php endif; ?>
                        <div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($o['product_title']) ?></div>
                      </div>
                    </td>

                    <!-- ══ KOLÒN VARIYAN ══ -->
                    <td>
                        <div style="display:flex;flex-wrap:wrap;gap:4px;align-items:center">
                            <?php if(!empty($o['item_size'])): ?>
                                <span class="var-pill size" title="Tay / Size">
                                    📐 <?= htmlspecialchars($o['item_size']) ?>
                                </span>
                            <?php endif; ?>
                            <?php if(!empty($o['item_color'])): ?>
                                <span class="var-pill color" title="Koule">
                                    🎨 <?= htmlspecialchars($o['item_color']) ?>
                                </span>
                            <?php endif; ?>
                            <span class="var-pill qty" title="Kantite">
                                ×<?= intval($o['quantity']) ?>
                            </span>
                            <?php if(empty($o['item_size']) && empty($o['item_color'])): ?>
                                <span style="font-size:.72rem;color:#94a3b8;font-style:italic">—</span>
                            <?php endif; ?>
                        </div>
                    </td>

                    <td><?= htmlspecialchars($o['user_name']) ?></td>
                    <td style="font-weight:700;color:#3b82f6;white-space:nowrap">HTG <?= number_format($o['item_price']*$o['quantity'],2) ?></td>
                    <td><span class="sd-badge <?= $o['item_status']==='DELIVERED'?'badge-success':($o['item_status']==='CANCELLED'?'badge-danger':'badge-warning') ?>"><?= $o['item_status'] ?></span></td>
                    <td style="font-size:.8rem;color:#64748b;white-space:nowrap"><?= date('d/m/Y',strtotime($o['created_at'])) ?></td>
                    <td>
                      <div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center">
                        <button onclick="oSD(<?= htmlspecialchars(json_encode(['id'=>$o['id'],'order_number'=>$o['order_number']??'','product_title'=>$o['product_title'],'product_images'=>$o['product_images']??'[]','item_size'=>$o['item_size'],'item_color'=>$o['item_color'],'quantity'=>$o['quantity'],'item_price'=>$o['item_price'],'item_status'=>$o['item_status'],'order_status'=>$o['order_status'],'delivery_photo'=>$o['delivery_photo'],'delivered_at'=>$o['delivered_at']??'','user_name'=>$o['user_name'],'user_email'=>$o['user_email']??'','user_phone'=>$o['user_phone']??'','delivery_name'=>$o['delivery_name']??'','delivery_phone'=>$o['delivery_phone']??'','delivery_address'=>$o['delivery_address']??'','delivery_city'=>$o['delivery_city']??'','delivery_department'=>$o['delivery_department']??'','created_at'=>$o['created_at']]),ENT_QUOTES) ?>)" style="background:#3b82f6;color:#fff;border:none;border-radius:6px;padding:5px 12px;font-size:.75rem;cursor:pointer;font-weight:600">👁 Detay</button>

                        <?php if(!in_array($o['item_status'],['DELIVERED','CANCELLED','RETURNED'])): ?>

                          <?php /* Bouton foto livrezon (kamera) */ ?>
                          <button onclick="openCamModal('<?= $o['id'] ?>','<?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?>')" style="background:rgba(76,175,125,.18);color:#4caf7d;border:1px solid rgba(76,175,125,.35);border-radius:6px;padding:5px 10px;font-size:.72rem;cursor:pointer;font-weight:700" title="Pran foto livrezon">📷 Foto</button>

                          <?php /* Bouton Marke DELIVERED san foto */ ?>
                          <form method="POST" style="display:inline" onsubmit="return confirm('Konfime livrezon kòmann <?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?> san foto?')">
                            <input type="hidden" name="action" value="mark_delivered">
                            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                            <button type="submit" style="background:rgba(34,197,94,.18);color:#16a34a;border:1px solid rgba(34,197,94,.35);border-radius:6px;padding:5px 10px;font-size:.72rem;cursor:pointer;font-weight:700" title="Make kòm livre san foto">✅ Livre</button>
                          </form>

                          <?php /* Bouton RETURNED */ ?>
                          <button onclick="openReturnModal('<?= $o['id'] ?>','<?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?>')" style="background:rgba(239,68,68,.12);color:#dc2626;border:1px solid rgba(239,68,68,.3);border-radius:6px;padding:5px 10px;font-size:.72rem;cursor:pointer;font-weight:700" title="Make kòm retounen">↩️ Retounen</button>

                        <?php endif; ?>

                        <?php if($o['order_status']==='DELIVERED'): ?>
                        <button onclick="openPhotoHistory('<?= $o['id'] ?>','<?= htmlspecialchars($o['order_number']??substr($o['id'],0,8)) ?>','<?= htmlspecialchars($o['delivery_photo']) ?>','<?= $o['delivered_at'] ? date('d/m/Y H:i',strtotime($o['delivered_at'])) : '' ?>')" style="background:rgba(156,39,176,.18);color:#ce93d8;border:none;border-radius:6px;padding:5px 10px;font-size:.72rem;cursor:pointer;font-weight:700">🗂️ Foto</button>
                        <?php endif; ?>
                      </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>

<?php elseif($activeTab==='wallet'): ?>
        <?php if(!$walletConfigured): ?>
        <div class="sd-card"><div class="sd-card-header"><div class="sd-card-title">💳 Konfigire Pòtfèy Ou</div></div><div class="sd-card-body">
            <div class="wal-setup"><div style="font-size:3.5rem;margin-bottom:14px">💰</div>
            <h2 style="font-size:1.3rem;font-weight:800;color:#0f172a;margin-bottom:8px">Chwazi Kont Pòtfèy Ou</h2>
            <p style="color:#64748b;font-size:.9rem;max-width:420px;margin:0 auto 8px">Ou ka ouvri youn oswa tou de kont yo. Ou ka toujou modifye sa nan Paramèt pita.</p>
            <form method="POST" style="max-width:520px;margin:0 auto">
                <input type="hidden" name="action" value="setup_wallet_accounts">
                <div class="wal-choice">
                    <label class="wal-opt"><input type="checkbox" name="account_htg" value="1" checked><div class="woi">🇭🇹</div><div class="won">Kont Goud</div><div class="wod">HTG — Goud Ayisyen<br>MonCash, NatCash, Bank</div></label>
                    <label class="wal-opt"><input type="checkbox" name="account_usd" value="1"><div class="woi">🇺🇸</div><div class="won">Kont Dola</div><div class="wod">USD — Dola Ameriken<br>Wise, MasterCard, UniCarte</div></label>
                </div>
                <button type="submit" class="sd-btn sd-btn-success" style="width:100%;justify-content:center;padding:14px">✅ Konfigire Pòtfèy Mwen</button>
            </form></div></div></div>
        <?php else: ?>
        <div class="sd-walgrid">
            <?php if($walletHtgEnabled): ?><div class="sd-walcard" style="background:var(--hs-brand-grad,linear-gradient(135deg,#1e3a5f,#2563eb))"><div class="wamt"><?= number_format($wallet['balance_htg']??0,2) ?><span class="wcur">HTG</span></div><div class="wsub">Disponib pou retrait</div></div><?php endif; ?>
            <?php if($walletUsdEnabled): ?><div class="sd-walcard" style="background:linear-gradient(135deg,#065f46,#16a34a)"><div class="wlbl">🇺🇸 Kont Dola (USD)</div><div class="wamt"><?= number_format($wallet['balance_usd']??0,2) ?><span class="wcur">USD</span></div><div class="wsub">Disponib pou retrait</div></div><?php endif; ?>
        </div>
        <div style="display:flex;justify-content:flex-end;margin-bottom:18px">
            <button type="button" class="sd-btn sd-btn-success" onclick="document.getElementById('sd-depot-modal').classList.add('open')"><i class="fas fa-plus-circle"></i> ➕ Fè yon Depo</button>
        </div>

        <!-- ══ MODAL DEPO ══ -->
        <div class="sd-modal-overlay" id="sd-depot-modal" onclick="if(event.target===this)this.classList.remove('open')">
          <div class="sd-modal-box">
            <div class="sd-modal-header">
              <strong>➕ Fè yon Depo</strong>
              <button class="sd-modal-close" onclick="document.getElementById('sd-depot-modal').classList.remove('open')">✕</button>
            </div>
            <div class="sd-modal-body">
              <div style="background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:12px;margin-bottom:16px;font-size:.82rem;color:#166534;line-height:1.6">
                <strong>⚡ Otomatik:</strong> Ou pral redirije sou platfòm peman an. Kont ou ap kredite <strong>otomatikman</strong> apre ou fin peye — pa gen verifikasyon manyèl, pa gen tan datant.
              </div>
              <?php if (!$depMoncashOk && !$depNatcashOk): ?>
              <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px;color:#991b1b;font-size:.85rem">
                ⚠️ Pa gen metòd peman aktif kounye a. Kontakte admin pou konfigire MonCash oswa NatCash.
              </div>
              <?php else: ?>
              <form method="POST" id="sd-depo-form">
                <input type="hidden" name="action" value="request_deposit">
                <input type="hidden" name="payment_method" id="sd-depo-method" value="">

                <div class="sd-fgroup"><label class="sd-flabel">Montan (HTG) *</label><input type="number" name="amount" class="sd-fcontrol" min="100" step="1" placeholder="5000" required></div>

                <label class="sd-flabel" style="display:block;margin-bottom:8px">Chwazi Metòd Peman *</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:16px">
                  <?php if ($depMoncashOk): ?>
                  <div class="sd-paycard" data-method="MONCASH_API" onclick="sdSelectDepoMethod(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:12px;padding:14px 10px;text-align:center;transition:all .15s">
                    <div style="font-size:1.8rem;margin-bottom:6px">📱</div>
                    <div style="font-weight:800;font-size:.85rem">MonCash</div>
                    <div style="font-size:.7rem;color:#64748b">Pèman Digicel</div>
                  </div>
                  <?php endif; ?>
                  <?php if ($depNatcashOk): ?>
                  <div class="sd-paycard" data-method="NATCASH_API" onclick="sdSelectDepoMethod(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:12px;padding:14px 10px;text-align:center;transition:all .15s">
                    <div style="font-size:1.8rem;margin-bottom:6px">🟠</div>
                    <div style="font-weight:800;font-size:.85rem">NatCash</div>
                    <div style="font-size:.7rem;color:#64748b">Pèman Natcom</div>
                  </div>
                  <?php endif; ?>
                </div>

                <button type="submit" class="sd-btn sd-btn-success" style="width:100%;justify-content:center" id="sd-depo-submit" disabled><i class="fas fa-lock"></i> Kontinye Peye</button>
              </form>
              <script>
              function sdSelectDepoMethod(el){
                  document.querySelectorAll('.sd-paycard').forEach(function(c){c.style.borderColor='#e2e8f0';c.style.background='';});
                  el.style.borderColor='#3b82f6'; el.style.background='#eff6ff';
                  document.getElementById('sd-depo-method').value = el.getAttribute('data-method');
                  document.getElementById('sd-depo-submit').disabled = false;
              }
              </script>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <?php
        // Koulè/icon mak pou chak tip metòd peman mobil — itilize pou
        // "Demann Retrait" ak kat "Metòd pou Resevwa Lajan" pi ba a.
        $brandColors = [
            'MONCASH' => ['bg' => 'linear-gradient(135deg,#dc2626,#991b1b)', 'ic' => '📱', 'name' => 'MonCash'],
            'NATCASH' => ['bg' => 'linear-gradient(135deg,#f97316,#c2410c)', 'ic' => '🟠', 'name' => 'NatCash'],
        ];
        ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">
            <div class="sd-card" style="margin-bottom:0"><div class="sd-card-header"><div class="sd-card-title">📤 Demann Retrait</div></div><div class="sd-card-body">
                <?php if(!$payMethods): ?>
                <div style="text-align:center;padding:14px 6px 4px">
                    <div style="font-size:2.2rem;margin-bottom:8px">🔒</div>
                    <p style="color:#64748b;font-size:.85rem;line-height:1.5">Ou poko gen yon metòd pou resevwa lajan. Ajoute MonCash oswa NatCash adwat la pou ka fè yon demann retrait.</p>
                </div>
                <?php else: ?>
                <form method="POST" id="sd-retrait-form"><input type="hidden" name="action" value="request_withdrawal">
                    <div class="sd-fgroup"><label class="sd-flabel">Deviz</label><select name="currency" class="sd-fcontrol"><?php if($walletHtgEnabled): ?><option value="HTG">🇭🇹 HTG — Goud</option><?php endif; ?><?php if($walletUsdEnabled): ?><option value="USD">🇺🇸 USD — Dola</option><?php endif; ?></select></div>
                    <div class="sd-fgroup"><label class="sd-flabel">Montant</label><input type="number" name="amount" class="sd-fcontrol" step="0.01" min="100" placeholder="Ex: 5000" required></div>
                    <label class="sd-flabel" style="display:block;margin-bottom:8px">Voye nan</label>
                    <div style="display:grid;gap:8px;margin-bottom:14px">
                        <?php foreach($payMethods as $pm): $bc = $brandColors[$pm['type']] ?? null; ?>
                        <div class="sd-pmcard" data-pmid="<?= $pm['id'] ?>" onclick="sdSelectRetraitPM(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:10px;padding:9px 12px;display:flex;align-items:center;gap:10px;transition:all .15s">
                            <div style="width:32px;height:32px;border-radius:8px;background:<?= $bc['bg'] ?? '#3b82f6' ?>;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;color:#fff"><?= $bc['ic'] ?? getSellerPaymentIcon($pm['type']) ?></div>
                            <div style="flex:1;min-width:0"><div style="font-weight:700;font-size:.84rem"><?= htmlspecialchars($bc['name'] ?? $pm['label']) ?></div><div style="font-size:.73rem;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($pm['account_number']) ?></div></div>
                            <div class="sd-pmcheck" style="width:17px;height:17px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0"></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="payment_method_id" id="sd-retrait-pmid" value="<?= count($payMethods)===1 ? htmlspecialchars($payMethods[0]['id']) : '' ?>" required>
                    <div style="background:#f8fafc;border-radius:8px;padding:10px;font-size:.8rem;color:#64748b;margin-bottom:14px">Frè retrait: <strong><?= COMMISSION_RATE ?>%</strong> — Ou ap resevwa <strong><?= 100 - COMMISSION_RATE ?>%</strong>. Trete nan 30 min.</div>
                    <button type="submit" class="sd-btn sd-btn-primary" style="width:100%;justify-content:center">📤 Voye Demann</button>
                </form>
                <script>
                function sdSelectRetraitPM(el){
                    document.querySelectorAll('#sd-retrait-form .sd-pmcard').forEach(function(c){
                        c.style.borderColor='#e2e8f0'; c.style.background='';
                        var chk=c.querySelector('.sd-pmcheck'); chk.style.background=''; chk.style.borderColor='#cbd5e1';
                    });
                    el.style.borderColor='#3b82f6'; el.style.background='#eff6ff';
                    var chk=el.querySelector('.sd-pmcheck'); chk.style.background='#3b82f6'; chk.style.borderColor='#3b82f6';
                    document.getElementById('sd-retrait-pmid').value = el.getAttribute('data-pmid');
                }
                <?php if(count($payMethods)===1): ?>
                document.addEventListener('DOMContentLoaded', function(){
                    var c = document.querySelector('#sd-retrait-form .sd-pmcard');
                    if (c) sdSelectRetraitPM(c);
                });
                <?php endif; ?>
                </script>
                <?php endif; ?>
            </div></div>

            <div class="sd-card" style="margin-bottom:0"><div class="sd-card-header"><div class="sd-card-title">💳 Metòd pou Resevwa Lajan</div></div><div class="sd-card-body">
                <?php if($payMethods): ?>
                <div style="margin-bottom:12px">
                    <?php foreach($payMethods as $pm): $bc = $brandColors[$pm['type']] ?? null; ?>
                    <div style="display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;margin-bottom:8px;<?= $bc ? 'background:'.$bc['bg'].';color:#fff' : 'background:#f8fafc' ?>">
                        <span style="font-size:1.25rem"><?= $bc['ic'] ?? getSellerPaymentIcon($pm['type']) ?></span>
                        <div style="flex:1;min-width:0"><div style="font-weight:700;font-size:.85rem"><?= htmlspecialchars($bc['name'] ?? $pm['label']) ?></div><div style="font-size:.75rem;<?= $bc ? 'opacity:.85' : 'color:#64748b' ?>;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($pm['account_number']) ?></div></div>
                        <form method="POST" onsubmit="return confirm('Wete metòd sa a?')" style="margin:0">
                            <input type="hidden" name="action" value="delete_payment_method">
                            <input type="hidden" name="pm_id" value="<?= htmlspecialchars($pm['id']) ?>">
                            <button type="submit" style="background:rgba(0,0,0,.12);border:none;color:inherit;width:24px;height:24px;border-radius:50%;cursor:pointer;font-size:.72rem;flex-shrink:0" title="Wete">✕</button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="sd-btn sd-btn-outline" onclick="document.getElementById('sd-addpm-panel').style.display='block';this.style.display='none'" style="width:100%;justify-content:center;background:#fff;border:1.5px solid #e2e8f0;color:#475569">+ Ajoute yon lòt metòd</button>
                <?php else: ?>
                <p style="color:#64748b;font-size:.85rem;margin-bottom:4px">Chwazi ki jan ou vle resevwa lajan ou lè ou fè yon retrait.</p>
                <?php endif; ?>

                <div id="sd-addpm-panel" style="<?= $payMethods ? 'display:none;margin-top:14px;border-top:1px solid #f1f5f9;padding-top:14px' : '' ?>">
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:14px">
                        <?php if($walletHtgEnabled): ?>
                        <div class="sd-pmtype" data-type="MONCASH" onclick="sdShowPmForm(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:10px;padding:10px 4px;text-align:center;background:#fff">
                            <div style="font-size:1.4rem;margin-bottom:3px">📱</div><div style="font-weight:700;font-size:.74rem">MonCash</div>
                        </div>
                        <div class="sd-pmtype" data-type="NATCASH" onclick="sdShowPmForm(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:10px;padding:10px 4px;text-align:center;background:#fff">
                            <div style="font-size:1.4rem;margin-bottom:3px">🟠</div><div style="font-weight:700;font-size:.74rem">NatCash</div>
                        </div>
                        <?php endif; ?>
                        <div class="sd-pmtype" data-type="OTHER" onclick="sdShowPmForm(this)" style="cursor:pointer;border:2px solid #e2e8f0;border-radius:10px;padding:10px 4px;text-align:center;background:#fff">
                            <div style="font-size:1.4rem;margin-bottom:3px">🏦</div><div style="font-weight:700;font-size:.74rem">Lòt</div>
                        </div>
                    </div>
                    <form method="POST" id="sd-addpm-form" style="display:none" onsubmit="return sdPrepPmSubmit()">
                        <input type="hidden" name="action" value="add_payment_method">
                        <input type="hidden" name="type" id="sd-pm-type" value="">
                        <input type="hidden" name="label" id="sd-pm-label" value="">
                        <input type="hidden" name="account_number" id="sd-pm-account" value="">
                        <div id="sd-pm-cashfields">
                            <div class="sd-fgroup"><label class="sd-flabel">Nimewo Telefòn</label>
                                <div style="display:flex;gap:8px"><span class="sd-fcontrol" style="width:54px;flex:0 0 54px;text-align:center;background:#f1f5f9;color:#64748b">509</span><input type="text" id="sd-pm-phone" class="sd-fcontrol" placeholder="xxxx-xxxx" maxlength="10"></div>
                            </div>
                        </div>
                        <div id="sd-pm-otherfields" style="display:none">
                            <div class="sd-fgroup"><label class="sd-flabel">Tip Metòd</label>
                                <select id="sd-pm-othertype" class="sd-fcontrol" onchange="document.getElementById('sd-pm-type').value=this.value">
                                    <option value="">-- Chwazi --</option>
                                    <?php foreach(SELLER_PAYMENT_TYPES as $k=>$t):
                                        if(!$t['active'] || in_array($k,['MONCASH','NATCASH'])) continue;
                                        if($t['currency']==='HTG' && !$walletHtgEnabled) continue;
                                        if($t['currency']==='USD' && !$walletUsdEnabled) continue;
                                    ?><option value="<?= $k ?>"><?= $t['label'] ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="sd-fgroup"><label class="sd-flabel">Label</label><input type="text" id="sd-pm-otherlabel" class="sd-fcontrol" placeholder="Egz: Bank Ayiti Brenevil"></div>
                            <div class="sd-fgroup"><label class="sd-flabel">Nimewo / Kont</label><input type="text" id="sd-pm-otheraccount" class="sd-fcontrol" placeholder="Egz: 0012-345-678"></div>
                        </div>
                        <div class="sd-fgroup" id="sd-pm-currgroup"><label class="sd-flabel">Deviz</label><select name="currency" id="sd-pm-currency" class="sd-fcontrol"><?php if($walletHtgEnabled): ?><option value="HTG">HTG</option><?php endif; ?><?php if($walletUsdEnabled): ?><option value="USD">USD</option><?php endif; ?></select></div>
                        <button type="submit" class="sd-btn sd-btn-success" style="width:100%;justify-content:center">✅ Ajoute</button>
                    </form>
                </div>
                <script>
                function sdShowPmForm(el){
                    document.querySelectorAll('.sd-pmtype').forEach(function(c){c.style.borderColor='#e2e8f0';c.style.background='#fff';});
                    el.style.borderColor='#3b82f6'; el.style.background='#eff6ff';
                    var type = el.getAttribute('data-type');
                    var isCash = (type==='MONCASH' || type==='NATCASH');
                    document.getElementById('sd-addpm-form').style.display='block';
                    document.getElementById('sd-pm-cashfields').style.display = isCash?'block':'none';
                    document.getElementById('sd-pm-otherfields').style.display = isCash?'none':'block';
                    document.getElementById('sd-pm-type').value = isCash ? type : '';
                    var currGroup = document.getElementById('sd-pm-currgroup');
                    var currSel = document.getElementById('sd-pm-currency');
                    if (isCash) {
                        currGroup.style.display = 'none';
                        for (var i=0;i<currSel.options.length;i++){ if(currSel.options[i].value==='HTG'){currSel.selectedIndex=i;} }
                    } else {
                        currGroup.style.display = 'block';
                    }
                }
                function sdPrepPmSubmit(){
                    var type = document.getElementById('sd-pm-type').value;
                    if (!type) { alert('Chwazi yon tip metòd.'); return false; }
                    if (type==='MONCASH' || type==='NATCASH') {
                        var phone = document.getElementById('sd-pm-phone').value.replace(/[^0-9]/g,'');
                        if (phone.length < 7) { alert('Antre nimewo telefòn ou.'); return false; }
                        document.getElementById('sd-pm-label').value = (type==='MONCASH' ? 'MonCash' : 'NatCash');
                        document.getElementById('sd-pm-account').value = '509-' + phone;
                    } else {
                        var lbl = document.getElementById('sd-pm-otherlabel').value.trim();
                        var acc = document.getElementById('sd-pm-otheraccount').value.trim();
                        if (!type || !lbl || !acc) { alert('Ranpli tout chan yo.'); return false; }
                        document.getElementById('sd-pm-label').value = lbl;
                        document.getElementById('sd-pm-account').value = acc;
                    }
                    return true;
                }
                </script>
            </div></div>
        </div>

        <?php $sc=['PENDING'=>'badge-warning','APPROVED'=>'badge-info','PROCESSING'=>'badge-info','COMPLETED'=>'badge-success','REJECTED'=>'badge-danger']; ?>
        <?php if($withdrawals): ?><div class="sd-card"><div class="sd-card-header"><div class="sd-card-title">📋 Istorik Retrait</div></div><div style="overflow-x:auto"><table class="sd-table"><thead><tr><th>Dat</th><th>Montant</th><th>Frè <?= COMMISSION_RATE ?>%</th><th>Net</th><th>Metòd</th><th>Estati</th><th>Nòt Admin</th></tr></thead><tbody>
        <?php foreach($withdrawals as $w): ?><tr><td><?= date('d/m/Y H:i',strtotime($w['created_at'])) ?></td><td style="font-weight:700"><?= number_format($w['amount'],2) ?> <?= $w['currency'] ?></td><td style="color:#ef4444">-<?= number_format($w['fee'],2) ?></td><td style="color:#22c55e;font-weight:700"><?= number_format($w['net_amount'],2) ?></td><td><?= htmlspecialchars($w['pm_label']??'—') ?></td><td><span class="sd-badge <?= $sc[$w['status']]??'badge-gray' ?>"><?= $w['status'] ?></span></td><td style="font-size:.8rem;color:#64748b"><?= htmlspecialchars($w['admin_note']??'—') ?></td></tr>
        <?php endforeach; ?></tbody></table></div></div><?php endif; ?>
        <?php
        $depotColors = ['PENDING'=>'badge-warning','APPROVED'=>'badge-success','REJECTED'=>'badge-danger'];
        $depotLabels = ['PENDING'=>'⏳ Ap tann','APPROVED'=>'✅ Apwouve','REJECTED'=>'❌ Refize'];
        $depotMethods = ['MONCASH_API'=>'📱 MonCash','NATCASH_API'=>'🟠 NatCash'];
        ?>
        <?php if($deposits): ?><div class="sd-card"><div class="sd-card-header"><div class="sd-card-title">➕ Istorik Depo</div></div><div style="overflow-x:auto"><table class="sd-table"><thead><tr><th>Dat</th><th>Montant</th><th>Metòd</th><th>Referans</th><th>Estati</th><th>Nòt Admin</th></tr></thead><tbody>
        <?php foreach($deposits as $d): ?><tr><td><?= date('d/m/Y H:i',strtotime($d['created_at'])) ?></td><td style="font-weight:700;color:#22c55e">+<?= number_format($d['amount'],2) ?> <?= htmlspecialchars($d['currency']) ?></td><td><?= $depotMethods[$d['payment_method']] ?? htmlspecialchars($d['payment_method']) ?></td><td style="font-size:.8rem;font-family:monospace"><?= htmlspecialchars(mb_substr($d['reference'],0,30)) ?><?= strlen($d['reference'])>30?'…':'' ?></td><td><span class="sd-badge <?= $depotColors[$d['status']]??'badge-gray' ?>"><?= $depotLabels[$d['status']]??$d['status'] ?></span></td><td style="font-size:.8rem;color:#64748b"><?= htmlspecialchars($d['admin_note']??'—') ?></td></tr>
        <?php endforeach; ?></tbody></table></div></div><?php endif; ?>
        <?php if($transactions): ?><div class="sd-card"><div class="sd-card-header"><div class="sd-card-title">📈 Istorik Tranzaksyon</div></div><div style="overflow-x:auto"><table class="sd-table"><thead><tr><th>Dat</th><th>Tip</th><th>Montant</th><th>Deskripsyon</th><th>Estati</th></tr></thead><tbody>
        <?php foreach($transactions as $t): ?><tr><td><?= date('d/m/Y H:i',strtotime($t['created_at'])) ?></td><td><span class="sd-badge <?= $t['type']==='CREDIT'?'badge-success':'badge-danger' ?>"><?= $t['type'] ?></span></td><td style="font-weight:700;color:<?= $t['type']==='CREDIT'?'#22c55e':'#ef4444' ?>"><?= $t['type']==='CREDIT'?'+':'-' ?><?= number_format($t['amount'],2) ?> <?= $t['currency'] ?></td><td style="font-size:.84rem"><?= htmlspecialchars($t['description']??'—') ?></td><td><span class="sd-badge <?= $sc[$t['status']]??'badge-gray' ?>"><?= $t['status'] ?></span></td></tr>
        <?php endforeach; ?></tbody></table></div></div><?php endif; ?>
        <?php endif; ?>

<?php elseif($activeTab==='balance'): ?>
<?php if(!$walletConfigured): ?>
<div class="sd-card">
  <div class="sd-card-header"><div class="sd-card-title">💳 Konfigire Pòtfèy Ou Anvan</div></div>
  <div class="sd-card-body" style="text-align:center;padding:32px 20px">
    <div style="font-size:3rem;margin-bottom:12px">💰</div>
    <p style="color:#64748b;margin-bottom:16px;font-size:.9rem">Konfigire pòtfèy ou nan seksyon Pòtfèy pou ka wè balans ou.</p>
    <a href="?tab=wallet" class="sd-btn sd-btn-primary" style="justify-content:center">⚙️ Ale nan Pòtfèy</a>
  </div>
</div>
<?php else: ?>

<!-- ══════════════════════════════════════
     BALANCE CARD — Chif + Bouton
════════════════════════════════════════ -->
<div style="background:linear-gradient(135deg,#166534,#16a34a);border-radius:16px;padding:22px 26px;margin-bottom:22px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;box-shadow:0 4px 24px rgba(22,163,74,.25)">
  <div style="flex:1;min-width:200px">
    <div style="display:flex;gap:28px;flex-wrap:wrap">
      <?php if($walletHtgEnabled): ?>
      <div>
        <div style="font-size:2.4rem;font-weight:900;color:#fff;line-height:1"><?= number_format($wallet['balance_htg']??0,2) ?><span style="font-size:.95rem;font-weight:600;margin-left:5px;opacity:.75">G</span></div>
        <div style="font-size:.7rem;color:rgba(255,255,255,.6);margin-top:4px">Dépôt de congélation 0 G</div>
      </div>
      <?php endif; ?>
      <?php if($walletUsdEnabled): ?>
      <div style="border-left:1px solid rgba(255,255,255,.2);padding-left:24px">
        <div style="font-size:2.4rem;font-weight:900;color:#fff;line-height:1"><?= number_format($wallet['balance_usd']??0,2) ?><span style="font-size:.95rem;font-weight:600;margin-left:5px;opacity:.75">$</span></div>
        <div style="font-size:.7rem;color:rgba(255,255,255,.6);margin-top:4px">Balans USD disponib</div>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div style="display:flex;gap:10px;flex-shrink:0;align-items:center">
    <button type="button"
      onclick="document.getElementById('bal-depot-modal').classList.add('open')"
      style="background:rgba(255,255,255,.2);color:#fff;border:2px solid rgba(255,255,255,.45);padding:10px 20px;border-radius:10px;font-weight:800;font-size:.87rem;cursor:pointer;display:flex;align-items:center;gap:7px;transition:all .15s"
      onmouseover="this.style.background='rgba(255,255,255,.32)'" onmouseout="this.style.background='rgba(255,255,255,.2)'">
      + DÉPÔT
    </button>
    <button type="button"
      onclick="document.getElementById('bal-retrait-modal').classList.add('open')"
      style="background:rgba(255,255,255,.1);color:#fff;border:2px solid rgba(255,255,255,.28);padding:10px 20px;border-radius:10px;font-weight:800;font-size:.87rem;cursor:pointer;display:flex;align-items:center;gap:7px;transition:all .15s"
      onmouseover="this.style.background='rgba(255,255,255,.2)'" onmouseout="this.style.background='rgba(255,255,255,.1)'">
      → RETRAIT
    </button>
  </div>
</div>

<!-- ══ MODAL DÉPÔT ══ -->
<div class="sd-modal-overlay" id="bal-depot-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="sd-modal-box">
    <div class="sd-modal-header">
      <strong>➕ Fè yon Dépôt</strong>
      <button class="sd-modal-close" onclick="document.getElementById('bal-depot-modal').classList.remove('open')">✕</button>
    </div>
    <div class="sd-modal-body">
      <div style="background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:12px;margin-bottom:16px;font-size:.82rem;color:#166534;line-height:1.6">
        <strong>⚡ Otomatik:</strong> Ou pral redirije sou platfòm peman an. Kont ou ap kredite <strong>otomatikman</strong> apre ou fin peye — pa gen verifikasyon manyèl.
      </div>
      <?php if (!$depMoncashOk && !$depNatcashOk): ?>
      <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px;color:#991b1b;font-size:.85rem">
        ⚠️ Pa gen metòd peman aktif. Kontakte admin pou konfigire MonCash oswa NatCash.
      </div>
      <?php else: ?>
      <form method="POST">
        <input type="hidden" name="action" value="request_deposit">
        <input type="hidden" name="from_tab" value="balance">
        <input type="hidden" name="payment_method" id="bal-depo-method" value="">
        <div class="sd-fgroup">
          <label class="sd-flabel">Montan (HTG) *</label>
          <input type="number" name="amount" class="sd-fcontrol" min="100" step="1" placeholder="5000" required>
        </div>
        <label class="sd-flabel" style="display:block;margin-bottom:8px">Chwazi Metòd Peman *</label>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:16px">
          <?php if ($depMoncashOk): ?>
          <div class="bal-paycard" data-method="MONCASH_API" onclick="balSelDepo(this)"
               style="cursor:pointer;border:2px solid #e2e8f0;border-radius:12px;padding:14px 10px;text-align:center;transition:all .15s">
            <div style="font-size:1.8rem;margin-bottom:6px">📱</div>
            <div style="font-weight:800;font-size:.85rem">MonCash</div>
            <div style="font-size:.7rem;color:#64748b">Pèman Digicel</div>
          </div>
          <?php endif; ?>
          <?php if ($depNatcashOk): ?>
          <div class="bal-paycard" data-method="NATCASH_API" onclick="balSelDepo(this)"
               style="cursor:pointer;border:2px solid #e2e8f0;border-radius:12px;padding:14px 10px;text-align:center;transition:all .15s">
            <div style="font-size:1.8rem;margin-bottom:6px">🟠</div>
            <div style="font-weight:800;font-size:.85rem">NatCash</div>
            <div style="font-size:.7rem;color:#64748b">Pèman Natcom</div>
          </div>
          <?php endif; ?>
        </div>
        <button type="submit" class="sd-btn sd-btn-success" style="width:100%;justify-content:center"
                id="bal-depo-submit" disabled>🔒 Kontinye Peye</button>
      </form>
      <script>
      function balSelDepo(el){
        document.querySelectorAll('#bal-depot-modal .bal-paycard').forEach(function(c){c.style.borderColor='#e2e8f0';c.style.background='';});
        el.style.borderColor='#16a34a'; el.style.background='#f0fdf4';
        document.getElementById('bal-depo-method').value=el.getAttribute('data-method');
        document.getElementById('bal-depo-submit').disabled=false;
      }
      </script>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ══ MODAL RETRAIT ══ -->
<div class="sd-modal-overlay" id="bal-retrait-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="sd-modal-box">
    <div class="sd-modal-header">
      <strong>→ Demann Retrait</strong>
      <button class="sd-modal-close" onclick="document.getElementById('bal-retrait-modal').classList.remove('open')">✕</button>
    </div>
    <div class="sd-modal-body">
      <?php if(!$payMethods): ?>
      <div style="background:#fef3c7;padding:14px;border-radius:10px;font-size:.85rem;color:#92400e;margin-bottom:4px">
        ⚠️ Ou pa gen metòd peman. <a href="?tab=wallet" style="color:#92400e;font-weight:700;text-decoration:underline">Ajoute yon metòd nan Pòtfèy →</a>
      </div>
      <?php else: ?>
      <form method="POST">
        <input type="hidden" name="action" value="request_withdrawal">
        <input type="hidden" name="from_tab" value="balance">
        <div class="sd-fgroup">
          <label class="sd-flabel">Deviz</label>
          <select name="currency" class="sd-fcontrol">
            <?php if($walletHtgEnabled): ?><option value="HTG">🇭🇹 HTG (<?= number_format($wallet['balance_htg']??0,2) ?> G disponib)</option><?php endif; ?>
            <?php if($walletUsdEnabled): ?><option value="USD">🇺🇸 USD  ($<?= number_format($wallet['balance_usd']??0,2) ?> disponib)</option><?php endif; ?>
          </select>
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">Montant</label>
          <input type="number" name="amount" class="sd-fcontrol" step="0.01" min="100" placeholder="Egz: 1000" required>
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">Voye nan</label>
          <select name="payment_method_id" class="sd-fcontrol" required>
            <option value="">  Chwazi metòd </option>
            <?php foreach($payMethods as $pm): ?>
            <option value="<?= $pm['id'] ?>"><?= htmlspecialchars($pm['label']) ?> — <?= htmlspecialchars($pm['account_number']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">Motif Retrait <span style="color:#94a3b8;font-size:.78rem;font-weight:400">(opsyonèl)</span></label>
          <input type="text" name="memo" class="sd-fcontrol" placeholder="Egz: Achte materyèl, Peye loye, Depans biznis..." maxlength="255">
        </div>
        <div style="background:#f8fafc;border-radius:8px;padding:10px;font-size:.8rem;color:#64748b;margin-bottom:14px">
          Frè retrait: <strong><?= COMMISSION_RATE ?>%</strong> Ou ap resevwa <strong><?= 100 - COMMISSION_RATE ?>%</strong>. Trete nan 30 min.
        </div>
        <button type="submit" class="sd-btn sd-btn-primary" style="width:100%;justify-content:center">📤 Voye Demann Retrait</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════
     HISTORIK TRANZAKSYON INIFYE
════════════════════════════════════════ -->
<div class="sd-card">
  <div class="sd-card-header">
    <div class="sd-card-title">📊 Istorik Tranzaksyon</div>
  </div>
  <div style="overflow-x:auto">
    <table class="sd-table">
      <thead>
        <tr>
          <th>Dat</th>
          <th>Tip</th>
          <th>Montant</th>
          <th>Motif Retrait / Referans Dépôt</th>
          <th>Metòd</th>
          <th>Estati</th>
        </tr>
      </thead>
      <tbody>
<?php
$balTimeline = [];
foreach ($withdrawals as $w) {
    $balTimeline[] = [
        'type'     => 'RETRAIT',
        'date'     => $w['created_at'],
        'amount'   => $w['amount'],
        'currency' => $w['currency'],
        'memo'     => $w['memo'] ?? '',
        'method'   => $w['pm_label'] ?? '—',
        'status'   => $w['status'],
        'fee'      => $w['fee'],
        'net'      => $w['net_amount'],
    ];
}
foreach ($deposits as $d) {
    $depMethodLabel = ['MONCASH_API'=>'📱 MonCash','NATCASH_API'=>'🟠 NatCash'];
    $balTimeline[] = [
        'type'     => 'DEPO',
        'date'     => $d['created_at'],
        'amount'   => $d['amount'],
        'currency' => $d['currency'] ?? 'HTG',
        'memo'     => $d['reference'] ?? '',
        'method'   => $depMethodLabel[$d['payment_method']] ?? htmlspecialchars($d['payment_method']),
        'status'   => $d['status'],
        'fee'      => 0,
        'net'      => $d['amount'],
    ];
}
usort($balTimeline, fn($a,$b) => strtotime($b['date']) - strtotime($a['date']));
$balStatus = [
    'PENDING'    => ['cls'=>'badge-warning', 'lbl'=>'⏳ Ap tann'],
    'APPROVED'   => ['cls'=>'badge-success', 'lbl'=>'✅ Apwouve'],
    'PROCESSING' => ['cls'=>'badge-info',    'lbl'=>'🔄 Ap trete'],
    'COMPLETED'  => ['cls'=>'badge-success', 'lbl'=>'✅ Fini'],
    'REJECTED'   => ['cls'=>'badge-danger',  'lbl'=>'❌ Refize'],
];
if (empty($balTimeline)): ?>
        <tr>
          <td colspan="6" style="text-align:center;padding:36px;color:#94a3b8;font-size:.88rem">
            Pa gen tranzaksyon pou kounye a. Kòmanse pa fè yon dépôt!
          </td>
        </tr>
<?php else: foreach ($balTimeline as $row):
    $isDepo  = $row['type'] === 'DEPO';
    $statusI = $balStatus[$row['status']] ?? ['cls'=>'badge-gray','lbl'=>$row['status']];
?>
        <tr>
          <td style="font-size:.82rem;white-space:nowrap;color:#475569">
            <?= date('d/m/Y', strtotime($row['date'])) ?><br>
            <span style="font-size:.72rem;color:#94a3b8"><?= date('H:i', strtotime($row['date'])) ?></span>
          </td>
          <td>
            <span class="sd-badge <?= $isDepo ? 'badge-success' : 'badge-danger' ?>">
              <?= $isDepo ? '➕ Dépôt' : '📤 Retrait' ?>
            </span>
          </td>
          <td style="font-weight:800;color:<?= $isDepo ? '#16a34a' : '#ef4444' ?>">
            <?= $isDepo ? '+' : '-' ?><?= number_format($row['amount'],2) ?> <?= htmlspecialchars($row['currency']) ?>
            <?php if(!$isDepo && $row['fee'] > 0): ?>
            <div style="font-size:.72rem;color:#94a3b8;font-weight:400;margin-top:2px">
              Frè: -<?= number_format($row['fee'],2) ?> | Net: <?= number_format($row['net'],2) ?>
            </div>
            <?php endif; ?>
          </td>
          <td style="font-size:.83rem;max-width:220px">
            <?php if(!$isDepo): ?>
              <?php if(!empty($row['memo'])): ?>
                <span style="color:#0f172a;font-weight:500"><?= htmlspecialchars($row['memo']) ?></span>
              <?php else: ?>
                <em style="color:#cbd5e1">—</em>
              <?php endif; ?>
            <?php else: ?>
              <span style="font-family:monospace;font-size:.75rem;color:#64748b">
                <?= htmlspecialchars(mb_substr($row['memo'],0,28)) ?><?= mb_strlen($row['memo'])>28?'…':'' ?>
              </span>
            <?php endif; ?>
          </td>
          <td style="font-size:.83rem"><?= $row['method'] ?></td>
          <td>
            <span class="sd-badge <?= $statusI['cls'] ?>">
              <?= $statusI['lbl'] ?>
            </span>
          </td>
        </tr>
<?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php endif; // end walletConfigured ?>
<?php elseif($activeTab==='settings'): ?>
<?php
// ── Kalkile eleman obligatwa ki manke ──
$docRowS = $db->prepare("SELECT * FROM seller_documents WHERE seller_id=? ORDER BY created_at DESC LIMIT 1");
$docRowS->execute([$seller['id']]); $docRowS = $docRowS->fetch();
$deliveryMethodsArr = !empty($seller['delivery_methods']) ? (json_decode($seller['delivery_methods'],true) ?? []) : [];
$profileChecks = [
    'product_category' => ['lbl'=>'Kategori pwodui prensipal', 'ok'=>!empty($seller['product_category'])],
    'store_logo'       => ['lbl'=>'Logo magazen',              'ok'=>!empty($seller['store_logo'])],
    'store_banner'     => ['lbl'=>'Banyè magazen',             'ok'=>!empty($seller['store_banner'])],
    'nif_number'       => ['lbl'=>'Nimewo Patant / NIF',       'ok'=>!empty($seller['nif_number'])],
    'doc_back'         => ['lbl'=>'Foto do dokiman idantite',  'ok'=>!empty($docRowS['doc_back'])],
    'selfie_doc'       => ['lbl'=>'Selfie avèk dokiman',       'ok'=>!empty($seller['selfie_doc'])],
    'delivery_methods' => ['lbl'=>'Metòd livrezon ofri',       'ok'=>!empty($deliveryMethodsArr)],
    'delivery_zones'   => ['lbl'=>'Zon livrezon',              'ok'=>!empty($seller['delivery_zones'])],
    'return_policy'    => ['lbl'=>'Politik retou / remen lajan','ok'=>!empty($seller['return_policy_code'])],
    'pay_receive'      => ['lbl'=>'Nimewo NatCash / MonCash pou resevwa peman','ok'=>(!empty($seller['seller_pay_natcash'])||!empty($seller['seller_pay_moncash']))],
    'work_hours'       => ['lbl'=>'Ore travay / ore magazen',  'ok'=>!empty($seller['work_hours'])],
];
$doneCount = count(array_filter($profileChecks, fn($c)=>$c['ok']));
$totalCount = count($profileChecks);
$pct = intval($doneCount / $totalCount * 100);
?>

<!-- ── Profile Completion Checklist ── -->
<div class="sd-card" style="margin-bottom:18px">
  <div class="sd-card-header" style="background:var(--hs-brand-grad,linear-gradient(135deg,#1e3a5f,#0f2340))">
    <div class="sd-card-title" style="color:#fff">📋 Konpletid Pofil Boutik</div>
    <div style="margin-left:auto;font-size:.82rem;font-weight:700;color:<?= $pct>=100?'#06d6a0':'#fbbf24' ?>"><?= $doneCount ?>/<?= $totalCount ?> konplete (<?= $pct ?>%)</div>
  </div>
  <div style="height:4px;background:#1e293b"><div style="height:4px;background:<?= $pct>=100?'#06d6a0':'#fbbf24' ?>;width:<?= $pct ?>%;transition:width .4s"></div></div>
  <div class="sd-card-body" style="padding:14px 18px">
    <?php
    $sections = [
      'IDANTITE BIZNIS'   => ['product_category','store_logo','store_banner'],
      'DOKIMAN LEGAL'     => ['nif_number','doc_back','selfie_doc'],
      'LOJISTIK LIVREZON' => ['delivery_methods','delivery_zones','return_policy'],
      'PEMAN POU VANDE'   => ['pay_receive','work_hours'],
    ];
    foreach ($sections as $secTitle => $keys): ?>
    <div style="margin-bottom:14px">
      <div style="font-size:.65rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#4a5568;margin-bottom:8px"><?= $secTitle ?></div>
      <?php foreach ($keys as $k):
        $chk = $profileChecks[$k] ?? null; if (!$chk) continue; ?>
      <div style="display:flex;align-items:center;gap:10px;padding:7px 0;border-bottom:1px solid rgba(255,255,255,.04)">
        <?php if ($chk['ok']): ?>
          <span style="background:rgba(6,214,160,.15);color:#06d6a0;border:1px solid rgba(6,214,160,.3);border-radius:20px;font-size:.65rem;font-weight:800;padding:2px 8px;flex-shrink:0">✓ konplete</span>
        <?php else: ?>
          <span style="background:rgba(239,71,111,.15);color:#ef476f;border:1px solid rgba(239,71,111,.3);border-radius:20px;font-size:.65rem;font-weight:800;padding:2px 8px;flex-shrink:0">⚠ obligatwa</span>
        <?php endif; ?>
        <span style="font-size:.83rem;color:<?= $chk['ok']?'#94a3b8':'#e2e8f0' ?>"><?= $chk['lbl'] ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <?php if ($pct < 100): ?>
    <div style="background:rgba(239,71,111,.08);border:1px solid rgba(239,71,111,.2);border-radius:9px;padding:10px 13px;font-size:.82rem;color:#ef476f;margin-top:6px">
      <i class="fas fa-exclamation-triangle"></i> Ranpli <strong>tout champ obligatwa</strong> yo anba a pou aktive pofil konplè ou a.
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ── Relve Bank (Retrè/Depo) ── -->
<div class="sd-card" style="margin-bottom:18px">
  <div class="sd-card-header"><div class="sd-card-title">🏦 Relve Bank — Retrè / Depo</div></div>
  <div class="sd-card-body" style="padding:16px 18px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
    <p style="font-size:.85rem;color:#94a3b8;margin:0;max-width:520px">
      Jenere yon deklarasyon finansye ofisyèl (PDF, Word, oswa Excel) pou retrè ou, depo ou, oswa tou de, ak balans douvèti/femti ak yon siyati elektwonik.
    </p>
    <a href="<?= SITE_URL ?>/seller/frontend/pages/finance_report.php" class="sd-btn sd-btn-primary" style="white-space:nowrap;text-decoration:none">
      <i class="fas fa-file-invoice-dollar"></i> Jenere Relve Bank
    </a>
  </div>
</div>

<!-- ── Fom Pofil Konplete ── -->
<div class="sd-card">
  <div class="sd-card-header"><div class="sd-card-title">⚙️ Paramèt Store Tout Champ Obligatwa</div></div>
  <div class="sd-card-body">
  <form method="POST" enctype="multipart/form-data" style="max-width:700px">
    <input type="hidden" name="action" value="update_store">


    <!-- SEKSYON 1: IDANTITE BIZNIS -->
    <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:16px;margin-bottom:18px">
      <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#fbbf24;margin-bottom:14px">🏪 IDANTITE BIZNIS</div>

      <div class="sd-fgroup">
        <label class="sd-flabel">Non Magazen <span style="color:#ef476f">*</span></label>
        <input type="text" name="store_name" class="sd-fcontrol" value="<?= htmlspecialchars($seller['store_name']??'') ?>" required>
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Deskripsyon Boutik</label>
        <textarea name="description" class="sd-fcontrol" rows="3"><?= htmlspecialchars($seller['description']??'') ?></textarea>
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Imèl Kontak</label>
        <input type="email" name="contact_email" class="sd-fcontrol" value="<?= htmlspecialchars($seller['contact_email']??'') ?>">
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Kategori Pwodui Prensipal <span style="color:#ef476f">*</span></label>
        <select name="product_category" class="sd-fcontrol" required>
          <option value="">  Chwazi kategori </option>
          <?php foreach(['rad'=>'👗 Rad ak Akseswa','elektwonik'=>' Elektwonik','manje'=>' Manje ak Bwason','beaute'=>' Bote ak Swen','kay'=>'🏠 Kay ak Dekorasyon','jwet'=>'🧸 Jwèt ak Anfan','espò'=>'⚽ Espò ak Aktivite','sante'=>'💊 Sante','oto'=>'🚗 Oto ak Pièces','lib'=>'📚 Liv ak Edikasyon','brico'=>'🔧 Brikola','lot'=>'📦 Lot'] as $v=>$lbl): ?>
          <option value="<?= $v ?>" <?= ($seller['product_category']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="sd-fgroup">
          <label class="sd-flabel">Logo Store <span style="color:#ef476f">*</span></label>
          <?php if (!empty($seller['store_logo'])): ?>
            <div style="margin-bottom:8px"><img src="<?= htmlspecialchars($seller['store_logo']) ?>" style="width:70px;height:70px;object-fit:cover;border-radius:10px;border:2px solid #fbbf24"></div>
          <?php endif; ?>
          <input type="file" name="store_logo" class="sd-fcontrol" accept="image/jpeg,image/png,image/webp" <?= empty($seller['store_logo'])?'required':'' ?>>
          <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">JPG/PNG/WEBP · Max 5MB</div>
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">Banyè Store <span style="color:#ef476f">*</span></label>
          <?php if (!empty($seller['store_banner'])): ?>
            <div style="margin-bottom:8px"><img src="<?= htmlspecialchars($seller['store_banner']) ?>" style="width:120px;height:50px;object-fit:cover;border-radius:7px;border:2px solid #fbbf24"></div>
          <?php endif; ?>
          <input type="file" name="store_banner" class="sd-fcontrol" accept="image/jpeg,image/png,image/webp" <?= empty($seller['store_banner'])?'required':'' ?>>
          <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">JPG/PNG/WEBP · Max 5MB</div>
        </div>
      </div>
    </div>

    <!-- SEKSYON 2: DOKIMAN LEGAL -->
    <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:16px;margin-bottom:18px">
      <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#fbbf24;margin-bottom:14px">📄 DOKIMAN LEGAL</div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Nimewo Patant / NIF <span style="color:#ef476f">*</span></label>
        <input type="text" name="nif_number" class="sd-fcontrol" value="<?= htmlspecialchars($seller['nif_number']??'') ?>" placeholder="Ex: NIF-123456789" required>
        <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">Pou biznis ofisyèl. Sèlman chif idantifikasyon fiskal ou.</div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="sd-fgroup">
          <label class="sd-flabel">Foto Dèyè Dokiman (recto-verso) <span style="color:#ef476f">*</span></label>
          <?php if (!empty($docRowS['doc_back'])): ?>
            <div style="margin-bottom:8px"><img src="<?= htmlspecialchars($docRowS['doc_back']) ?>" style="width:100px;height:65px;object-fit:cover;border-radius:7px;border:2px solid #06d6a0"></div>
          <?php endif; ?>
          <input type="file" name="doc_back" class="sd-fcontrol" accept="image/jpeg,image/png,image/webp,application/pdf" <?= empty($docRowS['doc_back'])?'required':'' ?>>
          <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">Foto dèyè CIN ou</div>
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">Selfie avèk Dokiman (anti-fraude) <span style="color:#ef476f">*</span></label>
          <?php if (!empty($seller['selfie_doc'])): ?>
            <div style="margin-bottom:8px"><img src="<?= htmlspecialchars($seller['selfie_doc']) ?>" style="width:70px;height:70px;object-fit:cover;border-radius:50%;border:2px solid #06d6a0"></div>
          <?php endif; ?>
          <input type="file" name="selfie_doc" class="sd-fcontrol" accept="image/jpeg,image/png,image/webp" <?= empty($seller['selfie_doc'])?'required':'' ?>>
          <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">Foto ou kenbe dokiman idantite w</div>
        </div>
      </div>
    </div>

    <!-- SEKSYON 3: LOJISTIK LIVREZON -->
    <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:16px;margin-bottom:18px">
      <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#fbbf24;margin-bottom:14px">🚚 LOJISTIK LIVREZON</div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Metòd Livrezon Ofri <span style="color:#ef476f">*</span> <span style="font-size:.7rem;font-weight:400;text-transform:none;color:#6b7a8d">(Chwazi tout ki aplike)</span></label>
        <?php
        $DLABELS=['vandè'=>['ico'=>'🏪','lbl'=>'Livrezon pa vandè menm'],'retrait'=>['ico'=>'📍','lbl'=>'Retrait sou plas'],'sos'=>['ico'=>'🚲','lbl'=>'SOS Coursier'],'national'=>['ico'=>'🚚','lbl'=>'Livrezon nasyonal'],'moto'=>['ico'=>'🏍️','lbl'=>'Moto lokal']];
        foreach ($DLABELS as $dv=>$di): ?>
        <label style="display:flex;align-items:center;gap:10px;padding:8px 12px;border:1.5px solid rgba(255,255,255,.1);border-radius:8px;cursor:pointer;margin-bottom:6px;transition:.2s" onmouseover="this.style.borderColor='#fbbf24'" onmouseout="this.style.borderColor='rgba(255,255,255,.1)'">
          <input type="checkbox" name="delivery_methods[]" value="<?= $dv ?>" <?= in_array($dv,$deliveryMethodsArr)?'checked':'' ?> style="accent-color:#fbbf24;width:16px;height:16px">
          <span style="font-size:1.1rem"><?= $di['ico'] ?></span>
          <span style="font-size:.85rem;color:#e2e8f0;font-weight:600"><?= $di['lbl'] ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Zon Livrezon <span style="color:#ef476f">*</span></label>
        <input type="text" name="delivery_zones" class="sd-fcontrol" value="<?= htmlspecialchars($seller['delivery_zones']??'') ?>" placeholder="Ex: Port-au-Prince, Petion-Ville, Delmas, nasyonal..." required>
        <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">Endike zòn oswa depatman ou livre.</div>
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Politik Retou / Remèt Lajan <span style="color:#ef476f">*</span></label>
        <select name="return_policy_code" class="sd-fcontrol" required>
          <option value=""> Chwazi politik </option>
          <option value="no_return" <?= ($seller['return_policy_code']??'')==='no_return'?'selected':'' ?>>❌ Pa gen retou</option>
          <option value="24h" <?= ($seller['return_policy_code']??'')==='24h'?'selected':'' ?>>🕐 24è apre livrezon</option>
          <option value="3days" <?= ($seller['return_policy_code']??'')==='3days'?'selected':'' ?>>📅 2 jou apre livrezon</option>
          <option value="7days" <?= ($seller['return_policy_code']??'')==='7days'?'selected':'' ?>>📅 2 jou apre livrezon</option>
          <option value="exchange_only" <?= ($seller['return_policy_code']??'')==='exchange_only'?'selected':'' ?>>🔄 Echanj sèlman</option>
        </select>
      </div>
    </div>

    <!-- SEKSYON 4: PEMAN POU VANDE -->
    <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:16px;margin-bottom:18px">
      <div style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#fbbf24;margin-bottom:14px">💰 PEMAN POU VANDE</div>
      <div style="background:rgba(251,191,36,.08);border:1px solid rgba(251,191,36,.2);border-radius:8px;padding:10px 13px;font-size:.8rem;color:#fbbf24;margin-bottom:14px">
        <i class="fas fa-info-circle"></i> Sa se nimewo pou <strong>resevwa peman kliyan</strong> — diferan ak nimewo pou frè enskripsyon an.
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
        <div class="sd-fgroup">
          <label class="sd-flabel">📱 Nimewo NatCash <span style="color:#ef476f">*</span> <span style="font-size:.7rem;font-weight:400;text-transform:none;color:#6b7a8d">(oswa MonCash)</span></label>
          <input type="text" name="seller_pay_natcash" class="sd-fcontrol" value="<?= htmlspecialchars($seller['seller_pay_natcash']??'') ?>" placeholder="Ex: 509-XXXX-XXXX" style="font-family:monospace">
        </div>
        <div class="sd-fgroup">
          <label class="sd-flabel">📲 Nimewo MonCash</label>
          <input type="text" name="seller_pay_moncash" class="sd-fcontrol" value="<?= htmlspecialchars($seller['seller_pay_moncash']??'') ?>" placeholder="Ex: 509-XXXX-XXXX" style="font-family:monospace">
        </div>
      </div>
      <div class="sd-fgroup">
        <label class="sd-flabel">Orè Travay / Orè Magazen <span style="color:#ef476f">*</span></label>
        <input type="text" name="work_hours" class="sd-fcontrol" value="<?= htmlspecialchars($seller['work_hours']??'') ?>" placeholder="Ex: Lendi-Vandredi 8h-18h, Samdi 8h-13h" required>
        <div style="font-size:.72rem;color:#6b7a8d;margin-top:3px">Lè ou disponib pou resevwa kòmand ak reponn kliyan.</div>
      </div>
    </div>

    <div style="background:rgba(239,71,111,.06);border:1px solid rgba(239,71,111,.2);border-radius:8px;padding:10px 13px;font-size:.8rem;color:#ef476f;margin-bottom:16px">
      <i class="fas fa-exclamation-triangle"></i> Tout champ ki gen <strong>*</strong> yo <strong>obligatwa</strong> — pofil ou pa ka konplete san yo.
    </div>

    <button type="submit" class="sd-btn sd-btn-primary" style="width:100%;justify-content:center;padding:13px">
      <i class="fas fa-save"></i> Sovgade Pofil Konplè
    </button>
  </form>
  </div>
</div>

        <?php if($walletConfigured): ?>
        <div class="sd-card"><div class="sd-card-header"><div class="sd-card-title">💳 Kont Pòtfèy Aktif</div></div><div class="sd-card-body">
            <form method="POST"><input type="hidden" name="action" value="setup_wallet_accounts">
                <div class="wal-choice" style="max-width:400px;margin:0 0 20px 0">
                    <label class="wal-opt"><input type="checkbox" name="account_htg" value="1" <?= $walletHtgEnabled?'checked':'' ?>><div class="woi">🇭🇹</div><div class="won">Kont Goud (HTG)</div></label>
                    <label class="wal-opt"><input type="checkbox" name="account_usd" value="1" <?= $walletUsdEnabled?'checked':'' ?>><div class="woi">🇺🇸</div><div class="won">Kont Dola (USD)</div></label>
                </div>
                <button type="submit" class="sd-btn sd-btn-outline"><i class="fas fa-save"></i> Mizajou Kont</button>
            </form></div></div>
        <?php endif; ?>
<?php endif; ?>
    </div>
</div>
</div>

<!-- ===================== MODAL PWODUI ===================== -->
<div id="productModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;overflow-y:auto;padding:20px">
<div style="background:#fff;border-radius:16px;max-width:740px;margin:0 auto;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.2)">
    <div style="background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#fff;padding:20px 24px;display:flex;justify-content:space-between;align-items:center">
        <h3 id="modalTitle" style="font-size:1.15rem;font-weight:700">➕ Ajoute Pwodui</h3>
        <button onclick="closeModal()" style="background:rgba(255,255,255,.2);border:none;color:#fff;border-radius:8px;width:34px;height:34px;cursor:pointer;font-size:1rem">✕</button>
    </div>
    <form method="POST" enctype="multipart/form-data" style="padding:24px">
        <input type="hidden" name="action" id="productAction" value="add_product">
        <input type="hidden" name="product_id" id="productId">
        <input type="hidden" name="existing_images" id="existingImages">
        <input type="hidden" name="existing_positions" id="existingPositions">
        <input type="hidden" name="image_mode" id="imageModeInput" value="upload">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
            <div class="sd-fgroup" style="grid-column:1/-1">
              <label class="sd-flabel">Tit Pwodui *</label>
              <input type="text" name="title" id="pTitle" class="sd-fcontrol" required placeholder="Non pwodui...">
              <div style="display:flex;align-items:center;gap:10px;margin-top:8px;background:#f0fdf4;border-radius:8px;padding:8px 12px;border:1px solid #bbf7d0">
                <span style="font-size:.82rem;color:#16a34a;font-weight:600">🌐 Lang tit la:</span>
                <select name="title_lang" id="pTitleLang" style="border:1px solid #bbf7d0;border-radius:6px;padding:3px 8px;font-size:.82rem;background:#fff;color:#15803d;font-weight:600">
                  <option value="ht">🇭🇹 Kreyòl</option>
                  <option value="fr">🇫🇷 Fransè</option>
                  <option value="en">🇺🇸 Anglè</option>
                  <option value="es">🇪🇸 Espanyòl</option>
                </select>
                <span style="font-size:.78rem;color:#6b7280">← Sistèm ap tradui otomatikman nan 4 lang</span>
              </div>
            </div>
            <div class="sd-fgroup" style="grid-column:1/-1"><label class="sd-flabel">Deskripsyon *</label><textarea name="description" id="pDesc" class="sd-fcontrol" rows="3" required placeholder="Dekri pwodui ou..."></textarea></div>
            <div class="sd-fgroup"><label class="sd-flabel">Pri (HTG) *</label><input type="number" name="price" id="pPrice" class="sd-fcontrol" step="0.01" required min="0" placeholder="0.00"></div>
            <div class="sd-fgroup"><label class="sd-flabel">Pri Konpare (HTG)</label><input type="number" name="compare_price" id="pCompare" class="sd-fcontrol" step="0.01" min="0"></div>
            <div class="sd-fgroup"><label class="sd-flabel">Stock *</label><input type="number" name="stock" id="pStock" class="sd-fcontrol" required min="0"></div>
            <div class="sd-fgroup"><label class="sd-flabel">Kategori *</label>
                <select name="category_id" id="pCategory" class="sd-fcontrol" required onchange="onCategoryChange(this.value)">
                    <?php foreach($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="sd-fgroup" style="grid-column:1/-1"><label class="sd-flabel">Tags</label><input type="text" name="tags" id="pTags" class="sd-fcontrol" placeholder="chemiz,mode,nwa..."></div>
            <div class="sd-fgroup" style="grid-column:1/-1;background:#fef3c7;border-radius:10px;padding:14px">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;color:#92400e"><input type="checkbox" name="is_flash_sale" id="pFlash" onchange="document.getElementById('flashEndDiv').style.display=this.checked?'block':'none'" style="width:16px;height:16px">🔥 Flash Sale</label>
                <div id="flashEndDiv" style="display:none;margin-top:10px"><input type="datetime-local" name="flash_sale_end" id="pFlashEnd" class="sd-fcontrol"></div>
            </div>
            <!-- IMAJ -->
            <div class="sd-fgroup" style="grid-column:1/-1">
                <label class="sd-flabel">📸 Imaj Pwodui</label>
                <div style="display:flex;gap:8px;margin-bottom:10px">
                    <button type="button" onclick="setImageMode('upload')" id="modeUpload" class="sd-btn sd-btn-primary sd-btn-sm">⬆️ Televerse</button>
                    <button type="button" onclick="setImageMode('url')" id="modeUrl" class="sd-btn sd-btn-outline sd-btn-sm">🔗 URL</button>
                </div>
                <div id="uploadMode">
                    <div style="display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap">
                        <button type="button" onclick="document.getElementById('imageFileInput').click()" style="flex:1;min-width:140px;padding:14px;border:2px dashed #3b82f6;border-radius:12px;background:#eff6ff;color:#1d4ed8;cursor:pointer;font-size:.9rem;font-weight:600;display:flex;align-items:center;justify-content:center;gap:8px">📁 Chwazi Imaj</button>
                        <button type="button" onclick="document.getElementById('imageCameraInput').click()" style="flex:1;min-width:140px;padding:14px;border:2px dashed #22c55e;border-radius:12px;background:#f0fdf4;color:#16a34a;cursor:pointer;font-size:.9rem;font-weight:600;display:flex;align-items:center;justify-content:center;gap:8px">📷 Pran Foto</button>
                    </div>
                    <div style="font-size:.78rem;color:#94a3b8;margin-bottom:8px;text-align:center">Minimum <strong>1</strong> foto, maksimòm <strong>6</strong> foto</div>
                    <input type="file" id="imageFileInput" multiple accept="image/*" style="display:none">
                    <input type="file" id="imageCameraInput" accept="image/*" capture="environment" style="display:none">
                    <div id="imagePreviewGrid" style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:12px"></div>
                    <p id="imgCount" style="font-size:.78rem;color:#64748b;margin-top:8px;font-weight:600;text-align:center"></p>
                    <p id="imgWarning" style="font-size:.78rem;color:#ef4444;margin-top:4px;text-align:center;display:none"></p>
                </div>
                <div id="urlMode" style="display:none"><input type="text" name="image_url" id="pImageUrl" class="sd-fcontrol" placeholder="https://... (separe avèk vigil)"></div>
                <div id="existingImagesPreview" style="display:none;margin-top:12px">
                    <p style="font-size:.84rem;color:#64748b;margin-bottom:8px">📌 Imaj existant:</p>
                    <div id="existingImagesGrid" style="display:flex;flex-wrap:wrap;gap:8px"></div>
                </div>
            </div>
            <!-- VARIYAN SMART -->
            <div class="sd-fgroup variant-section" style="grid-column:1/-1">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;flex-wrap:wrap;gap:8px">
                    <label class="sd-flabel" style="margin:0">🎨 Variyan Pwodui</label>
                    <span id="variantCatBadge" style="font-size:.72rem;background:#eff6ff;color:#1d4ed8;padding:3px 10px;border-radius:50px;font-weight:700"></span>
                </div>
                <div id="variantHint" class="variant-hint" style="display:none"></div>
                <div id="variantBtns" class="variant-btns"></div>
                <div id="variantsContainer"></div>
                <input type="hidden" name="variants_json" id="variantsJson">
            </div>
        </div>
        <div style="display:flex;gap:10px;margin-top:24px;justify-content:flex-end">
            <button type="button" onclick="closeModal()" class="sd-btn sd-btn-outline">Anile</button>
            <button type="button" onclick="submitProductForm()" class="sd-btn sd-btn-primary" id="submitProductBtn"><i class="fas fa-save"></i> Sovgade</button>
        </div>
    </form>
</div>
</div>

<script>
// =============================================
// DASHBOARD SELLER — JS (prefiks dash pou imaj)
// =============================================
const ALL_CATEGORIES = <?= $categoriesJson ?>;

const CAT_KEYWORDS = {
    clothing:['mode','vêtement','vetement','chemise','robe','pantalon','jeans','t-shirt','pull','veste','manteau','lingerie','pyjama','costume','tenue','uniforme'],
    shoes:['chaussure','soulye','botte','sandale','sneaker','mocassin','talon','espadrille','pantoufle'],
    electronics:['téléphone','telephone','smartphone','laptop','ordinateur','tablette','informatique','électronique','electronique','camera','appareil photo','imprimante','écran','moniteur','clavier','souris','disque','usb','casque','enceinte','tv','television','télévision'],
    appliance:['électroménager','electromenager','réfrigérateur','refrigerateur','congélateur','congelateur','machine à laver','lave-linge','four','micro-onde','mixeur','blender','cafetière','cafetiere','grille-pain','ventilateur','climatiseur','climatisation','chauffe-eau','chaudière','chaudiere','versel','bouilloire','robot','aspirateur','fer à repasser','sèche-linge','seche-linge','cuisinière','cuisiniere'],
    furniture:['meuble','mobilier','bureau','chaise','table','canapé','canape','lit','armoire','étagère','etagere','commode','tiroir','bibliothèque','bibliotheque','dressing','buffet','banc'],
    machine:['machine','équipement','equipement','outil','générateur','generateur','groupe électrogène','groupe electrogene','pompe','compresseur','scie','perceuse','tondeuse','moteur','pièce','piece détachée','piece detachee'],
    moto:['moto','automobile','voiture','véhicule','vehicule','scooter','camion','taxi','pick-up','jeep','4x4','pneu','auto'],
    color:[]
};

// ── Map koulè → hex pou swatch afichaj ──
const COLOR_HEX = {
    'Nwa':'#111111','Blan':'#f5f5f0','Wouj':'#e05252','Ble':'#4a90d9',
    'Vèt':'#4caf7d','Lò':'#c9a84c','Woz':'#e8799c','Gri':'#6b7280',
    'Mawon':'#7c4f2a','Jòn':'#e8c730','Violèt':'#7c3aed','Oraj':'#e07020',
    'Bèj':'#d4b896','Marin':'#1e3a5f','Tirkwaz':'#0ea5e9','Ajan':'#94a3b8',
    'Inox':'#cbd5e1','Transparann':'rgba(200,200,200,.3)',
    'Chenn':'#b45309','Nwa Mat':'#1a1a1a','Krem':'#f0e6d3',
    'Wouj Fonse':'#991b1b','Ble Klè':'#bfdbfe','Vèt Klè':'#bbf7d0',
};
function colorSwatch(val){
    const hex=COLOR_HEX[val]||null;
    if(!hex)return '';
    return `<span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:${hex};border:1.5px solid rgba(0,0,0,.15);vertical-align:middle;margin-right:4px;flex-shrink:0"></span>`;
}

const VARIANT_CONFIG = {
    clothing:{label:'👕 Rad',hint:'Pou rad: chwazi tay (XS–XXXL) ak koule',fields:[{key:'size',type:'select',ph:'Tay...',opts:['XS','S','M','L','XL','XXL','XXXL','Unique']},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Wouj','Ble','Vèt','Lò','Woz','Gri','Mawon','Jòn','Violèt','Oraj','Bèj','Marin','Tirkwaz','Ajan']},{key:'price',type:'number',ph:'Pri',w:'80px'},{key:'stock',type:'number',ph:'Stock',w:'70px'}]},
    shoes:{label:'👟 Chaussures',hint:'Pou chaussures: ponyèt 35–46',fields:[{key:'size',type:'select',ph:'Ponyèt...',opts:['35','36','37','38','39','40','41','42','43','44','45','46']},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Mawon','Gri','Bèj','Wouj','Ble','Vèt','Lò','Ajan','Marin']},{key:'price',type:'number',ph:'Pri',w:'80px'},{key:'stock',type:'number',ph:'Stock',w:'70px'}]},
    electronics:{label:'📱 Électronique',hint:'Laptop, telefòn, tablèt, TV...',fields:[{key:'make',type:'text',ph:'Mak (Samsung, Apple, HP...)'},{key:'size',type:'text',ph:'Modèl / Kapasité (128GB, 43"...)'},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Gri','Lò','Ajan','Ble','Wouj','Vèt','Woz']},{key:'condition_',type:'select',ph:'Eta...',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Pou Pyes']},{key:'price',type:'number',ph:'Pri',w:'85px'},{key:'stock',type:'number',ph:'Stock',w:'65px'}]},
    appliance:{label:'🏠 Aparèy Mènaj',hint:'Frigo, TV, ventilateur, chodyè, versel...',fields:[{key:'make',type:'text',ph:'Mak (LG, Samsung, Beko...)'},{key:'size',type:'text',ph:'Modèl / Tay (43 pous, 200L...)'},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Gri','Ajan','Inox','Wouj','Ble']},{key:'condition_',type:'select',ph:'Eta...',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Defektye']},{key:'price',type:'number',ph:'Pri',w:'85px'},{key:'stock',type:'number',ph:'Stock',w:'65px'}]},
    furniture:{label:'🪑 Mèb',hint:'Biwo, chèz, tab, kanape, lit...',fields:[{key:'make',type:'text',ph:'Materyèl (Bwa, Metal, Plastik...)'},{key:'size',type:'text',ph:'Dimansyon (120x60cm...)'},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Gri','Mawon','Bèj','Chenn','Nwa Mat','Wouj','Ble']},{key:'condition_',type:'select',ph:'Eta...',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon']},{key:'price',type:'number',ph:'Pri',w:'85px'},{key:'stock',type:'number',ph:'Stock',w:'65px'}]},
    machine:{label:'⚙️ Machin/Ekipman',hint:'Machin, zouti, group, pompe...',fields:[{key:'make',type:'text',ph:'Mak / Tip (Honda, Bosch...)'},{key:'size',type:'text',ph:'Modèl / Puisans (220V, 5KVA...)'},{key:'condition_',type:'select',ph:'Eta...',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Defektye']},{key:'price',type:'number',ph:'Pri',w:'85px'},{key:'stock',type:'number',ph:'Stock',w:'65px'}]},
    moto:{label:'🏍️ Machin/Moto',hint:'Moto, machin, pick-up, kamyon...',fields:[{key:'make',type:'text',ph:'Mak (Honda, Toyota, Nissan...)'},{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Gri','Wouj','Ble','Jòn','Vèt','Oraj','Ajan']},{key:'year',type:'number',ph:'Ane',w:'75px',min:1990,max:2030},{key:'condition_',type:'select',ph:'Eta...',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon']},{key:'price',type:'number',ph:'Pri',w:'85px'},{key:'stock',type:'number',ph:'Stock',w:'65px'}]},
    color:{label:'🎨 Koule',hint:'Variyan pa koule sèlman',fields:[{key:'color',type:'select',ph:'Koule...',opts:['Nwa','Blan','Wouj','Ble','Vèt','Lò','Woz','Gri','Mawon','Jòn','Violèt','Oraj','Bèj','Marin','Tirkwaz','Ajan','Inox','Transparann']},{key:'price',type:'number',ph:'Pri',w:'90px'},{key:'stock',type:'number',ph:'Stock',w:'80px'}]}
};

function getVariantsForCategory(catName){
    if(!catName) return Object.keys(VARIANT_CONFIG);
    const n=catName.toLowerCase();const result=new Set();
    for(const[vtype,keywords]of Object.entries(CAT_KEYWORDS)){if(keywords.some(kw=>n.includes(kw)))result.add(vtype);}
    if(result.size===0)return Object.keys(VARIANT_CONFIG);
    result.add('color');return[...result];
}
function getCatNameById(id){const c=ALL_CATEGORIES.find(x=>x.id===String(id));return c?c.name:'';}

function onCategoryChange(catId){
    const catName=getCatNameById(catId);const types=getVariantsForCategory(catName);
    document.getElementById('variantsContainer').innerHTML='';document.getElementById('variantsJson').value='';
    document.getElementById('variantCatBadge').textContent=catName;
    const hint=document.getElementById('variantHint');
    const hintTexts=types.map(t=>VARIANT_CONFIG[t]?.hint).filter(Boolean);
    if(hintTexts.length){hint.textContent='💡 '+hintTexts.join(' · ');hint.style.display='block';}else hint.style.display='none';
    const btns=document.getElementById('variantBtns');btns.innerHTML='';
    types.forEach(vtype=>{const cfg=VARIANT_CONFIG[vtype];if(!cfg)return;const btn=document.createElement('button');btn.type='button';btn.className='vbtn';btn.textContent=cfg.label;btn.onclick=()=>addVariant(vtype);btns.appendChild(btn);});
}

function addVariant(type){
    const cfg=VARIANT_CONFIG[type];if(!cfg)return;
    const uid='v'+(Date.now()+Math.random()).toString(36).replace('.','');
    const row=document.createElement('div');
    row.className='variant-row';row.dataset.id=uid;row.dataset.type=type;

    // Badge tip nan kòmansman ranje a
    const badge=document.createElement('span');
    const badgeColors={clothing:'#dbeafe|#1e40af',shoes:'#fce7f3|#9d174d',
        electronics:'#f0fdf4|#166534',appliance:'#fef9c3|#854d0e',
        furniture:'#f5f3ff|#5b21b6',machine:'#fff7ed|#9a3412',
        moto:'#fef2f2|#991b1b',color:'#fdf4ff|#7e22ce'};
    const [bg,tc]=(badgeColors[type]||'#f1f5f9|#374151').split('|');
    badge.style.cssText=`display:inline-flex;align-items:center;justify-content:center;min-width:28px;height:28px;background:${bg};color:${tc};border-radius:6px;font-size:.7rem;font-weight:800;flex-shrink:0;padding:0 6px;`;
    badge.textContent=cfg.label.replace(/^[^\s]+\s/,'').substring(0,3).toUpperCase();
    row.appendChild(badge);

    cfg.fields.forEach(f=>{
        if(f.key==='color'){
            // ── Koulè: bouton grid pou chwazi ──────────────────────────────
            const wrapper=document.createElement('div');
            wrapper.style.cssText='flex:1;min-width:200px';
            wrapper.dataset.key='color';

            const hidden=document.createElement('input');
            hidden.type='hidden';hidden.dataset.key='color';hidden.name='color_'+uid;
            wrapper.appendChild(hidden);

            const preview=document.createElement('div');
            preview.style.cssText='display:flex;align-items:center;gap:8px;padding:6px 10px;border:1.5px solid #e2e8f0;border-radius:8px;cursor:pointer;background:#fff;min-height:38px;transition:border-color .2s';
            preview.innerHTML=`<span id="csw_${uid}" style="width:18px;height:18px;border-radius:50%;background:#e2e8f0;border:1.5px solid rgba(0,0,0,.12);flex-shrink:0;transition:background .2s"></span><span id="clbl_${uid}" style="font-size:.83rem;color:#94a3b8;font-weight:500">Chwazi koulè...</span><span style="margin-left:auto;font-size:.7rem;color:#94a3b8">▼</span>`;
            preview.onclick=()=>toggleColorGrid(uid);
            wrapper.appendChild(preview);

            const grid=document.createElement('div');
            grid.id='cgrid_'+uid;
            grid.style.cssText='display:none;flex-wrap:wrap;gap:6px;margin-top:8px;padding:10px;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0';
            const colorOpts=f.opts||Object.keys(COLOR_HEX);
            colorOpts.forEach(clr=>{
                const hex=COLOR_HEX[clr]||'#888';
                const cb=document.createElement('button');
                cb.type='button';
                cb.title=clr;
                cb.style.cssText=`display:inline-flex;align-items:center;gap:5px;padding:5px 10px 5px 6px;border-radius:20px;border:2px solid #e2e8f0;background:#fff;cursor:pointer;font-size:.75rem;font-weight:600;color:#374151;transition:all .15s;white-space:nowrap`;
                cb.innerHTML=`<span style="width:14px;height:14px;border-radius:50%;background:${hex};flex-shrink:0;border:1px solid rgba(0,0,0,.1)"></span>${clr}`;
                cb.onclick=()=>{
                    hidden.value=clr;
                    document.getElementById('csw_'+uid).style.background=hex;
                    document.getElementById('clbl_'+uid).textContent=clr;
                    document.getElementById('clbl_'+uid).style.color='#0f172a';
                    document.getElementById('cgrid_'+uid).style.display='none';
                    preview.style.borderColor='#3b82f6';
                    // Reset selection style
                    grid.querySelectorAll('button').forEach(b=>b.style.borderColor='#e2e8f0');
                    cb.style.borderColor=hex||'#3b82f6';
                    cb.style.background='#f0f9ff';
                };
                grid.appendChild(cb);
            });
            wrapper.appendChild(grid);

            // ── Imaj pou koulè sa a — Upload oswa URL ──────────────────
            const imgWrap = document.createElement('div');
            imgWrap.style.cssText = 'margin-top:10px;';

            // Hidden input ki kenbe URL final la (sa ki ale nan variants_json)
            const imgUrlHidden = document.createElement('input');
            imgUrlHidden.type = 'hidden';
            imgUrlHidden.dataset.key = 'color_image';

            // ── Aperçu imaj + bouton efase ──
            const prevWrap = document.createElement('div');
            prevWrap.style.cssText = 'display:none;align-items:center;gap:8px;margin-bottom:8px;padding:8px;background:#f0fdf4;border:1.5px solid #86efac;border-radius:8px;';
            prevWrap.id = 'prev_' + uid;
            prevWrap.innerHTML = `
                <img id="prevImg_${uid}" style="width:48px;height:48px;border-radius:6px;object-fit:cover;border:1.5px solid #bbf7d0;" src="" alt="">
                <span id="prevName_${uid}" style="flex:1;font-size:.75rem;color:#166534;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                <button type="button" onclick="clearVariantImg('${uid}')" style="background:#fee2e2;color:#dc2626;border:none;border-radius:6px;padding:4px 8px;font-size:.72rem;font-weight:700;cursor:pointer;">✕ Retire</button>
            `;

            // ── Bouton upload + URL ──
            const uploadZone = document.createElement('div');
            uploadZone.id = 'uploadZone_' + uid;
            uploadZone.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;align-items:center;';
            uploadZone.innerHTML = `
                <input type="file" id="fileInp_${uid}" accept="image/*" style="display:none">
                <input type="file" id="camInp_${uid}"  accept="image/*" capture="environment" style="display:none">
                <button type="button" onclick="document.getElementById('fileInp_${uid}').click()"
                    style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#eff6ff;color:#1d4ed8;border:1.5px solid #bfdbfe;border-radius:8px;font-size:.78rem;font-weight:700;cursor:pointer;">
                    📁 Laptop
                </button>
                <button type="button" onclick="document.getElementById('camInp_${uid}').click()"
                    style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#f0fdf4;color:#166534;border:1.5px solid #86efac;border-radius:8px;font-size:.78rem;font-weight:700;cursor:pointer;">
                    📷 Telefòn
                </button>
                <span style="font-size:.72rem;color:#94a3b8;font-weight:500;">oswa</span>
                <input type="text" id="urlInp_${uid}" placeholder="🔗 Kole URL imaj..." 
                    style="flex:1;min-width:160px;padding:6px 10px;border:1.5px solid #e2e8f0;border-radius:8px;font-size:.78rem;color:#374151;background:#fff;outline:none;"
                    oninput="applyVariantImgUrl('${uid}', this.value)"
                    onfocus="this.style.borderColor='#3b82f6'" onblur="this.style.borderColor='#e2e8f0'">
                <span id="uploadStatus_${uid}" style="font-size:.72rem;color:#64748b;"></span>
            `;

            imgWrap.appendChild(imgUrlHidden);
            imgWrap.appendChild(prevWrap);
            imgWrap.appendChild(uploadZone);
            wrapper.appendChild(imgWrap);
            row.appendChild(wrapper);

            // ── Event: chwazi fichye (laptop oswa telefòn) ──
            ['fileInp_'+uid, 'camInp_'+uid].forEach(inpId => {
                setTimeout(() => {
                    const inp = document.getElementById(inpId);
                    if (!inp) return;
                    inp.addEventListener('change', async function() {
                        const file = this.files[0];
                        if (!file) return;
                        uploadVariantImg(uid, file);
                        this.value = '';
                    });
                }, 0);
            });

        } else if(f.type==='select'){
            const sel=document.createElement('select');sel.className='sd-fcontrol';sel.dataset.key=f.key;
            if(f.w){sel.style.flex=`0 0 ${f.w}`;sel.style.minWidth='80px';}
            sel.innerHTML=`<option value="">${f.ph}`+(f.opts||[]).map(o=>`<option value="${o}">${o}</option>`).join('');
            row.appendChild(sel);
        } else {
            const inp=document.createElement('input');inp.type=f.type;inp.className='sd-fcontrol';
            inp.dataset.key=f.key;inp.placeholder=f.ph;
            if(f.w){inp.style.flex=`0 0 ${f.w}`;inp.style.minWidth='0';}
            if(f.min!==undefined)inp.min=f.min;if(f.max!==undefined)inp.max=f.max;
            row.appendChild(inp);
        }
    });

    const del=document.createElement('button');del.type='button';del.className='vdel';
    del.innerHTML='✕';del.onclick=()=>row.remove();row.appendChild(del);
    document.getElementById('variantsContainer').appendChild(row);
}

// ── Variant image upload helpers ──────────────────────────────────────────────
async function uploadVariantImg(uid, file) {
    const statusEl = document.getElementById('uploadStatus_' + uid);
    if (statusEl) { statusEl.textContent = '⏳ Upload...'; statusEl.style.color = '#3b82f6'; }

    const fd = new FormData();
    fd.append('action', 'upload_variant_image');
    fd.append('variant_image', file);

    try {
        const res  = await fetch('', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok && data.url) {
            applyVariantImgUrl(uid, data.url, file.name);
            if (statusEl) { statusEl.textContent = '✅ Upload reyisi!'; statusEl.style.color = '#166534'; setTimeout(() => statusEl.textContent = '', 3000); }
        } else {
            if (statusEl) { statusEl.textContent = '❌ ' + (data.error || 'Erè upload'); statusEl.style.color = '#dc2626'; }
        }
    } catch(e) {
        if (statusEl) { statusEl.textContent = '❌ Erè rezo'; statusEl.style.color = '#dc2626'; }
    }
}

function applyVariantImgUrl(uid, url, filename) {
    url = (url || '').trim();
    // Mete URL nan hidden input
    const hidden = document.querySelector(`#variantsContainer [data-id="${uid}"] input[data-key="color_image"]`);
    if (hidden) hidden.value = url;
    // Mete URL nan champ texte si disponib
    const urlInp = document.getElementById('urlInp_' + uid);
    if (urlInp && urlInp.value !== url) urlInp.value = url;

    if (url) {
        // Afiche aperçu
        const prev = document.getElementById('prev_' + uid);
        const img  = document.getElementById('prevImg_' + uid);
        const nm   = document.getElementById('prevName_' + uid);
        if (prev) prev.style.display = 'flex';
        if (img)  { img.src = url; img.onerror = () => { if(prev) prev.style.display='none'; }; }
        if (nm)   nm.textContent = filename || url.split('/').pop();
        // Kache zone upload
        const zone = document.getElementById('uploadZone_' + uid);
        if (zone) zone.style.display = 'none';
    } else {
        clearVariantImg(uid);
    }
}

function clearVariantImg(uid) {
    const hidden = document.querySelector(`#variantsContainer [data-id="${uid}"] input[data-key="color_image"]`);
    if (hidden) hidden.value = '';
    const prev = document.getElementById('prev_' + uid);
    if (prev) prev.style.display = 'none';
    const zone = document.getElementById('uploadZone_' + uid);
    if (zone) zone.style.display = 'flex';
    const urlInp = document.getElementById('urlInp_' + uid);
    if (urlInp) urlInp.value = '';
    const status = document.getElementById('uploadStatus_' + uid);
    if (status) status.textContent = '';
}
// ──────────────────────────────────────────────────────────────────────────────

function toggleColorGrid(uid){
    const g=document.getElementById('cgrid_'+uid);
    if(!g)return;
    g.style.display=g.style.display==='none'?'flex':'none';
}
function saveVariants(){
    const rows=document.querySelectorAll('#variantsContainer .variant-row');
    const variants=[];
    rows.forEach(row=>{
        const v={type:row.dataset.type};

        // 1. Li tout input/select ki gen data-key (size, make, condition_, price, stock, year)
        row.querySelectorAll('input[data-key], select[data-key]').forEach(el=>{
            v[el.dataset.key]=el.value;
        });

        // 2. Koulè: li hidden input ki kòmanse ak "color_"
        const colorHidden = row.querySelector('input[type=hidden][name^="color_"]');
        if(colorHidden) v['color'] = colorHidden.value;

        // Imaj pou koulè sa a
        const colorImgInput = row.querySelector('input[data-key="color_image"]');
        if(colorImgInput) v['color_image'] = colorImgInput.value.trim();

        if(!v.size)  v.size='';
        if(!v.color) v.color='';
        variants.push(v);
    });
    document.getElementById('variantsJson').value=JSON.stringify(variants);
    console.log('variants saved:', JSON.stringify(variants)); // debug
}

function toggleNotif(){const p=document.getElementById('notifPanel');p.style.display=p.style.display==='none'||p.style.display===''?'block':'none';}
document.addEventListener('click',e=>{const w=document.querySelector('.sd-bell-wrap');if(w&&!w.contains(e.target))document.getElementById('notifPanel').style.display='none';});
function markAllRead(){const f=new FormData();f.append('action','mark_notifications_read');fetch('',{method:'POST',body:f}).then(()=>window.location.reload());}
function markOneNotif(id){const f=new FormData();f.append('action','mark_notif_one');f.append('notif_id',id);fetch('',{method:'POST',body:f}).then(()=>window.location.reload());}
function deleteOneNotif(id){if(!confirm('Efase notifikasyon sa a?'))return;const f=new FormData();f.append('action','delete_notif_one');f.append('notif_id',id);fetch('',{method:'POST',body:f}).then(()=>window.location.reload());}
function deleteAllNotif(){if(!confirm('Efase tout notifikasyon yo?'))return;const f=new FormData();f.append('action','delete_notif_all');fetch('',{method:'POST',body:f}).then(()=>window.location.reload());}
function notifClick(id,link){const f=new FormData();f.append('action','mark_notif_one');f.append('notif_id',id);fetch('',{method:'POST',body:f}).then(()=>{if(link&&link!=='#')window.location.href=link;else window.location.reload();});}

function showAddProduct(){
    document.getElementById('modalTitle').textContent='➕ Ajoute Pwodui';
    document.getElementById('productAction').value='add_product';
    document.getElementById('productId').value='';
    document.getElementById('existingImages').value='[]';
    document.getElementById('existingPositions').value='[]';
    ['pTitle','pDesc','pPrice','pCompare','pStock','pTags'].forEach(id=>document.getElementById(id).value=''); document.getElementById('pTitleLang').value='ht';
    document.getElementById('pFlash').checked=false;document.getElementById('flashEndDiv').style.display='none';
    document.getElementById('imagePreviewGrid').innerHTML='';document.getElementById('imgCount').textContent='';
    document.getElementById('imgWarning').style.display='none';document.getElementById('existingImagesPreview').style.display='none';
    document.getElementById('imageFileInput').value='';document.getElementById('imageCameraInput').value='';
    dashFiles=[];setImageMode('upload');
    const cat=document.getElementById('pCategory');if(cat)onCategoryChange(cat.value);
    document.getElementById('productModal').style.display='block';
}

function editProduct(p){
    document.getElementById('modalTitle').textContent='✏️ Modifye Pwodui';
    document.getElementById('productAction').value='edit_product';
    document.getElementById('productId').value=p.id;
    document.getElementById('pTitle').value=p.title;document.getElementById('pDesc').value=p.description;
    document.getElementById('pTitleLang').value='ht';
    document.getElementById('pPrice').value=p.price;document.getElementById('pCompare').value=p.compare_price||'';
    document.getElementById('pStock').value=p.stock;document.getElementById('pTags').value=p.tags||'';
    document.getElementById('pFlash').checked=p.is_flash_sale==1;
    document.getElementById('flashEndDiv').style.display=p.is_flash_sale==1?'block':'none';
    document.getElementById('imagePreviewGrid').innerHTML='';document.getElementById('imgCount').textContent='';
    document.getElementById('imgWarning').style.display='none';
    document.getElementById('imageFileInput').value='';document.getElementById('imageCameraInput').value='';
    dashFiles=[];
    const catSel=document.getElementById('pCategory');
    if(catSel&&p.category_id){catSel.value=p.category_id;onCategoryChange(p.category_id);}
    const imgs=JSON.parse(p.images||'[]');
    document.getElementById('existingImages').value=p.images||'[]';
    document.getElementById('existingPositions').value=p.image_positions||'[]';
    if(imgs.length>0){
        const grid=document.getElementById('existingImagesGrid');grid.innerHTML='';
        imgs.forEach((url,i)=>{const wrap=document.createElement('div');wrap.style.cssText='position:relative;width:80px;height:80px;flex-shrink:0';wrap.dataset.url=url;
        wrap.innerHTML=`<img src="${url}" style="width:80px;height:80px;object-fit:cover;border-radius:8px;border:2px solid #e2e8f0"><button type="button" onclick="removeExistingImg(this,'${url}')" style="position:absolute;top:-6px;right:-6px;background:#ef4444;color:#fff;border:none;border-radius:50%;width:20px;height:20px;cursor:pointer;font-size:.7rem">✕</button>${i===0?'<span style="position:absolute;bottom:0;left:0;right:0;background:#3b82f6;color:#fff;font-size:.6rem;text-align:center;border-radius:0 0 6px 6px">Main</span>':''}`;
        grid.appendChild(wrap);});
        document.getElementById('existingImagesPreview').style.display='block';
    } else document.getElementById('existingImagesPreview').style.display='none';
    setImageMode('upload');document.getElementById('productModal').style.display='block';
}

function removeExistingImg(btn,url){
    const h=document.getElementById('existingImages');let imgs=JSON.parse(h.value||'[]');
    imgs=imgs.filter(u=>u!==url);h.value=JSON.stringify(imgs);btn.closest('div[data-url]').remove();
    if(imgs.length===0)document.getElementById('existingImagesPreview').style.display='none';
}
function closeModal(){document.getElementById('productModal').style.display='none';}

function setImageMode(mode){
    document.getElementById('uploadMode').style.display=mode==='upload'?'block':'none';
    document.getElementById('urlMode').style.display=mode==='url'?'block':'none';
    document.getElementById('modeUpload').className=mode==='upload'?'sd-btn sd-btn-primary sd-btn-sm':'sd-btn sd-btn-outline sd-btn-sm';
    document.getElementById('modeUrl').className=mode==='url'?'sd-btn sd-btn-primary sd-btn-sm':'sd-btn sd-btn-outline sd-btn-sm';
    document.getElementById('imageModeInput').value=mode;
}

const POSITIONS=['front','back','side_left','side_right','top','detail','worn','packaging'];
const POS_LABELS={front:'Devan',back:'Dèyè',side_left:'Goch',side_right:'Dwat',top:'Anlè',detail:'Detay',worn:'Mete',packaging:'Embalaj'};
let dashFiles=[];

function dashHandleFileChange(files){
    if(!files||!files.length)return;
    const combined=[...dashFiles,...Array.from(files)];
    const warn=document.getElementById('imgWarning');
    if(combined.length>6){warn.textContent='⚠️ Maksimòm 6 foto.';warn.style.display='block';dashFiles=combined.slice(0,6);}
    else{warn.style.display='none';dashFiles=combined;}
    dashRenderPreviews();
}
function dashRenderPreviews(){
    const grid=document.getElementById('imagePreviewGrid');grid.innerHTML='';
    const countEl=document.getElementById('imgCount');
    if(!dashFiles.length){if(countEl)countEl.textContent='';return;}
    if(countEl){countEl.textContent=dashFiles.length+' foto chwazi ✅';countEl.style.color='#22c55e';}
    dashFiles.forEach((file,i)=>{
        const reader=new FileReader();
        reader.onload=ev=>{
            const div=document.createElement('div');div.style.cssText='border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff;position:relative;aspect-ratio:1/1';
            div.innerHTML=`<img src="${ev.target.result}" style="width:100%;height:100%;object-fit:cover;display:block">`
                +(i===0?`<div style="position:absolute;top:5px;left:5px;background:#3b82f6;color:#fff;font-size:.6rem;padding:2px 8px;border-radius:10px;font-weight:700">⭐ PRENSIPAL</div>`:'')
                +`<button type="button" onclick="dashRemoveFile(${i})" style="position:absolute;top:4px;right:4px;background:rgba(239,68,68,.9);color:#fff;border:none;border-radius:50%;width:26px;height:26px;cursor:pointer;font-size:.8rem;font-weight:700">✕</button>`
                +`<div style="position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.55);padding:4px 5px"><select name="image_positions[]" style="width:100%;font-size:.65rem;padding:2px;border:none;border-radius:3px;background:#fff">${POSITIONS.map(pos=>`<option value="${pos}">${POS_LABELS[pos]||pos}</option>`).join('')}</select></div>`;
            grid.appendChild(div);
        };reader.readAsDataURL(file);
    });
}
function dashRemoveFile(idx){dashFiles.splice(idx,1);document.getElementById('imgWarning').style.display='none';dashRenderPreviews();}

document.addEventListener('DOMContentLoaded',()=>{
    document.getElementById('imageFileInput').addEventListener('change',function(){dashHandleFileChange(this.files);this.value='';});
    document.getElementById('imageCameraInput').addEventListener('change',function(){dashHandleFileChange(this.files);this.value='';});
    const cat=document.getElementById('pCategory');if(cat)onCategoryChange(cat.value);
});

function submitProductForm(){
    saveVariants();
    // Debug: montre variants_json anvan soumèt
    const vJson=document.getElementById('variantsJson').value;
    console.log('variants_json before submit:', vJson);
    const form=document.querySelector('#productModal form');
    if(document.getElementById('imageModeInput').value==='url'){form.submit();return;}
    const fd2=new FormData();
    for(const[k,v]of new FormData(form).entries()){if(k!=='product_images[]')fd2.append(k,v);}
    fd2.set('image_mode','upload');dashFiles.forEach(f=>fd2.append('product_images[]',f));
    document.querySelectorAll('#imagePreviewGrid select[name="image_positions[]"]').forEach(s=>fd2.append('image_positions[]',s.value));
    const btn=document.getElementById('submitProductBtn');const orig=btn.innerHTML;
    btn.disabled=true;btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> Ap voye...';
    fetch('',{method:'POST',body:fd2})
        .then(r=>r.text().then(html=>({url:r.url,redirected:r.redirected,html})))
        .then(({url,redirected,html})=>{
            // Detekte erè imaj nan repons la
            if(html.includes('error') || html.includes('erè')){
                const tmp=document.createElement('div');tmp.innerHTML=html;
                const errEl=tmp.querySelector('.flash-error,.alert-danger');
                if(errEl)alert('Erè: '+errEl.textContent.trim());
            }
            window.location.href=redirected?url:'dashboard.php?tab=products';
        })
        .catch(()=>{btn.disabled=false;btn.innerHTML=orig;form.submit();});
}

// ── Ouvri Modal Detay Kòmann ─────────────────────────────────
function oSD(o) {
  const SITEURL = '<?= SITE_URL ?>';
  const NOIMG   = SITEURL + '/assets/img/no-img.png';

  // ── Parse imaj yo ──
  let imgs = [];
  try { imgs = JSON.parse(o.product_images || '[]'); if (!Array.isArray(imgs)) imgs = []; } catch(e){}
  if (!imgs.length && o.product_images) imgs = [o.product_images];

  // ── Constri HTML imaj yo ──
  let imgsHtml = '';
  if (imgs.length) {
    imgsHtml = '<div class="sd-od-imgs">';
    imgs.slice(0, 5).forEach(function(raw) {
      const src = raw ? (raw.startsWith('http') ? raw : SITEURL + '/uploads/' + raw) : NOIMG;
      imgsHtml += `<img class="sd-od-img" src="${src}" onerror="this.src='${NOIMG}'" alt="">`;
    });
    imgsHtml += '</div>';
  } else {
    imgsHtml = `<div class="sd-od-imgs"><img class="sd-od-img" src="${NOIMG}" alt=""></div>`;
  }

  // ── Status badge ──
  const sColors = {PENDING:'#c9a84c',PROCESSING:'#4285f4',SHIPPED:'#9c27b0',DELIVERED:'#4caf7d',CANCELLED:'#e05252'};
  const sLabels = {PENDING:'Annatant',PROCESSING:'Ap trete',SHIPPED:'Ekspedye',DELIVERED:'Livre',CANCELLED:'Anile'};
  const sc = sColors[o.item_status] || '#888';
  const sl = sLabels[o.item_status] || o.item_status;

  // ── Variyan ──
  let varHtml = '';
  if (o.item_size)  varHtml += `<span style="display:inline-flex;align-items:center;gap:4px;background:#dbeafe;color:#1e40af;border-radius:20px;padding:3px 10px;font-size:.78rem;font-weight:700;margin-right:4px">📐 ${o.item_size}</span>`;
  if (o.item_color) varHtml += `<span style="display:inline-flex;align-items:center;gap:4px;background:#fce7f3;color:#9d174d;border-radius:20px;padding:3px 10px;font-size:.78rem;font-weight:700;margin-right:4px">🎨 ${o.item_color}</span>`;
  if (!varHtml)     varHtml = '<span style="color:#94a3b8;font-size:.82rem;font-style:italic">Pa gen variyan</span>';

  // ── Dat ──
  let dateStr = '—';
  try { const d = new Date(o.created_at.replace(' ','T')); dateStr = d.toLocaleDateString('fr-FR') + ' ' + d.toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}); } catch(e){}

  // ── Total ──
  const total = (parseFloat(o.item_price) * parseInt(o.quantity)).toFixed(2);

  // ── Kontak & Adrès Livrezon ──
  const contactName  = o.delivery_name  || o.user_name || '—';
  const contactPhone = o.delivery_phone || o.user_phone || '—';
  const contactEmail = o.user_email || '—';
  let addrParts = [o.delivery_address, o.delivery_city, o.delivery_department].filter(Boolean);
  const fullAddress = addrParts.length ? addrParts.join(', ') : 'Pa gen adrès anrejistre';

  // ── HTML konplè ──
  const html = `
    ${imgsHtml}
    <div style="margin-bottom:14px">
      <div style="font-size:1.05rem;font-weight:800;color:#0f172a;margin-bottom:4px">${o.product_title}</div>
      <code style="font-size:.78rem;background:#f1f5f9;padding:3px 8px;border-radius:5px;color:#475569">${o.order_number || '#'+o.id.substring(0,8)}</code>
    </div>
    <div style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:6px;align-items:center">
      <span style="font-size:.78rem;color:#64748b;font-weight:600">Variyan:</span>
      ${varHtml}
      <span style="background:#dcfce7;color:#166534;border-radius:20px;padding:3px 10px;font-size:.78rem;font-weight:700">×${parseInt(o.quantity)}</span>
    </div>
    <div class="sd-od-grid">
      <div class="sd-od-field">
        <div class="sd-od-label">👤 Kliyan</div>
        <div class="sd-od-val">${o.user_name || '—'}</div>
      </div>
      <div class="sd-od-field">
        <div class="sd-od-label">📅 Dat Kòmann</div>
        <div class="sd-od-val" style="font-size:.82rem">${dateStr}</div>
      </div>
      <div class="sd-od-field">
        <div class="sd-od-label">📞 Kontak</div>
        <div class="sd-od-val" style="font-size:.86rem">${contactPhone}</div>
      </div>
      <div class="sd-od-field">
        <div class="sd-od-label">✉️ Imèl</div>
        <div class="sd-od-val" style="font-size:.8rem;word-break:break-all">${contactEmail}</div>
      </div>
      <div class="sd-od-field" style="grid-column:1/-1">
        <div class="sd-od-label">📍 Adrès Livrezon</div>
        <div class="sd-od-val" style="font-size:.86rem">${contactName !== (o.user_name||'—') ? contactName + ' — ' : ''}${fullAddress}</div>
      </div>
      <div class="sd-od-field">
        <div class="sd-od-label">💵 Pri Inité</div>
        <div class="sd-od-val" style="color:#3b82f6">HTG ${parseFloat(o.item_price).toLocaleString('fr-FR',{minimumFractionDigits:2})}</div>
      </div>
      <div class="sd-od-field">
        <div class="sd-od-label">🧮 Kantite</div>
        <div class="sd-od-val">×${parseInt(o.quantity)}</div>
      </div>
      <div class="sd-od-field" style="grid-column:1/-1;background:#fef9ec;border:1px solid #fde68a">
        <div class="sd-od-label">💰 Total Kòmann</div>
        <div class="sd-od-val" style="font-size:1.2rem;color:#d97706">HTG ${parseFloat(total).toLocaleString('fr-FR',{minimumFractionDigits:2})}</div>
      </div>
      <div class="sd-od-field" style="grid-column:1/-1">
        <div class="sd-od-label">📦 Estati</div>
        <div style="margin-top:4px">
          <span style="display:inline-flex;align-items:center;gap:6px;background:${sc}22;color:${sc};border-radius:20px;padding:5px 14px;font-size:.85rem;font-weight:800">
            ${sl}
          </span>
        </div>
      </div>
    </div>`;

  document.getElementById('sd-order-body').innerHTML = html;
  document.getElementById('sd-order-modal').classList.add('open');
}

// ══════════════════════════════════════════════════════════
//  MODAL KAMERA — Konfime Livrezon
// ══════════════════════════════════════════════════════════
let _camOrderId = null, _camStream = null, _camPhoto = null;
const SITEURL_CAM = '<?= SITE_URL ?>';

function openCamModal(orderId, ref) {
  _camOrderId = orderId; _camPhoto = null;
  document.getElementById('cam-modal-title').textContent = '📷 Livrezon — #' + ref;
  document.getElementById('cam-btn-wrap').style.display    = 'block';
  document.getElementById('cam-video-wrap').style.display  = 'none';
  document.getElementById('cam-preview-wrap').style.display= 'none';
  document.getElementById('cam-confirm-btn').style.display = 'none';
  document.getElementById('cam-file-input').value = '';
  document.getElementById('sd-cam-modal').classList.add('open');
}
function closeCamModal() {
  stopCamStream();
  document.getElementById('sd-cam-modal').classList.remove('open');
}
function stopCamStream() {
  if (_camStream) { _camStream.getTracks().forEach(t=>t.stop()); _camStream=null; }
}
async function startCam() {
  try {
    _camStream = await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'},audio:false});
    document.getElementById('cam-video').srcObject = _camStream;
    document.getElementById('cam-btn-wrap').style.display   = 'none';
    document.getElementById('cam-video-wrap').style.display = 'block';
  } catch(e) { alert('Pa kapab louvri kamera: '+e.message); }
}
function snapCam() {
  const v=document.getElementById('cam-video'), c=document.getElementById('cam-canvas');
  c.width=v.videoWidth||1280; c.height=v.videoHeight||720;
  c.getContext('2d').drawImage(v,0,0);
  _camPhoto=c.toDataURL('image/jpeg',0.85);
  stopCamStream();
  showCamPreview(_camPhoto);
}
function onCamFile(inp) {
  const f=inp.files[0]; if(!f) return;
  const r=new FileReader(); r.onload=e=>{_camPhoto=e.target.result;showCamPreview(_camPhoto);}; r.readAsDataURL(f);
}
function showCamPreview(src) {
  document.getElementById('cam-btn-wrap').style.display    = 'none';
  document.getElementById('cam-video-wrap').style.display  = 'none';
  document.getElementById('cam-preview-img').src           = src;
  document.getElementById('cam-preview-wrap').style.display= 'block';
  document.getElementById('cam-confirm-btn').style.display = 'block';
}
function retakeCam() { _camPhoto=null; stopCamStream(); openCamModal(_camOrderId,''); document.getElementById('sd-cam-modal').classList.add('open'); }

async function submitCamDelivery() {
  if (!_camPhoto || !_camOrderId) return;
  const btn=document.getElementById('cam-confirm-btn');
  btn.disabled=true; btn.textContent='⏳ Ap voye…';
  try {
    const fd=new FormData(); fd.append('order_id',_camOrderId); fd.append('photo',_camPhoto);
    const r=await fetch(SITEURL_CAM+'/seller/order.php?ajax=confirm_delivery',{method:'POST',body:fd});
    const d=await r.json();
    if (d.success) {
      closeCamModal();
      // Toast
      const t=document.createElement('div');
      t.style.cssText='position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#4caf7d;color:#fff;border-radius:10px;padding:12px 24px;font-weight:700;z-index:9999;box-shadow:0 4px 20px rgba(0,0,0,.4)';
      t.textContent='✅ Livrezon konfime avèk foto!'; document.body.appendChild(t); setTimeout(()=>t.remove(),3500);
      // Rechaje paj pou mete ajou bouton yo
      setTimeout(()=>location.reload(),1200);
    } else { alert('Erè: '+(d.error||'Pa kapab konfime.')); btn.disabled=false; btn.textContent='✅ Konfime Livrezon'; }
  } catch(e) { alert('Erè: '+e.message); btn.disabled=false; btn.textContent='✅ Konfime Livrezon'; }
}

// ══════════════════════════════════════════════════════════
//  MODAL RETOUNEN — Demann Retou
// ══════════════════════════════════════════════════════════
function openReturnModal(orderId, ref) {
  document.getElementById('ret-order-id').value  = orderId;
  document.getElementById('ret-modal-title').textContent = '↩️ Retounen — #' + ref;
  document.getElementById('ret-reason').value    = '';
  document.getElementById('sd-ret-modal').classList.add('open');
}
function closeReturnModal() {
  document.getElementById('sd-ret-modal').classList.remove('open');
}
function openPhotoHistory(orderId, ref, photoPath, deliveredAt) {
  document.getElementById('hist-modal-title').textContent = '🗂️ Istwa — #'+ref;
  const body = document.getElementById('hist-modal-body');
  if (!photoPath) {
    body.innerHTML = '<div style="text-align:center;padding:30px;color:#64748b">📷 Pa gen foto livrezon anrejistre.</div>';
  } else {
    const src = SITEURL_CAM+'/uploads/'+photoPath;
    body.innerHTML = `
      <img src="${src}" style="width:100%;max-height:340px;object-fit:cover;border-radius:10px;margin-bottom:14px" onerror="this.style.display='none'">
      <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-bottom:10px">
        ${deliveredAt?`<span style="background:#f1f5f9;border-radius:20px;padding:4px 12px;font-size:.8rem">📅 ${deliveredAt}</span>`:''}
        <span style="background:#dcfce7;color:#166534;border-radius:20px;padding:4px 12px;font-size:.8rem;font-weight:700">✅ Livre</span>
      </div>
      <div style="text-align:center"><a href="${src}" target="_blank" style="color:#3b82f6;font-size:.82rem">🔍 Wè foto an plen grandè →</a></div>`;
  }
  document.getElementById('sd-hist-modal').classList.add('open');
}

function openLogoLightbox(url) {
  const lb = document.getElementById('logo-lightbox');
  document.getElementById('logo-lightbox-img').src = url;
  lb.style.display = 'flex';
  // Fèmen ak Escape
  document.addEventListener('keydown', function escClose(e) {
    if (e.key === 'Escape') { lb.style.display = 'none'; document.removeEventListener('keydown', escClose); }
  });
}
</script>

<!-- ── Seller Order Detail Modal ── -->
<div class="sd-modal-overlay" id="sd-order-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="sd-modal-box">
    <div class="sd-modal-header">
      <div style="font-size:1rem;font-weight:800;color:#0f172a">📦 Detay Kòmand</div>
      <button class="sd-modal-close" onclick="document.getElementById('sd-order-modal').classList.remove('open')">✕</button>
    </div>
    <div class="sd-modal-body" id="sd-order-body"></div>
  </div>
</div>

<!-- ── Modal Kamera Livrezon ── -->
<div class="sd-modal-overlay" id="sd-cam-modal" onclick="if(event.target===this)closeCamModal()">
  <div class="sd-modal-box" style="max-width:500px">
    <div class="sd-modal-header">
      <div id="cam-modal-title" style="font-size:1rem;font-weight:800;color:#0f172a">📷 Konfime Livrezon</div>
      <button class="sd-modal-close" onclick="closeCamModal()">✕</button>
    </div>
    <div class="sd-modal-body">
      <p style="font-size:.84rem;color:#64748b;margin-bottom:16px">Pran yon foto kòmand lan nan men moun ki resevwa l pou konfime livrezon an.</p>

      <div id="cam-btn-wrap">
        <button onclick="startCam()" style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;border:2px dashed rgba(76,175,125,.5);border-radius:12px;background:rgba(76,175,125,.07);color:#4caf7d;font-size:.9rem;font-weight:700;cursor:pointer;margin-bottom:10px">
          <span style="font-size:1.4rem">📷</span> Louvri Kamera
        </button>
        <label style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;border:2px dashed #e2e8f0;border-radius:12px;background:#f8fafc;color:#64748b;font-size:.9rem;font-weight:700;cursor:pointer">
          <span style="font-size:1.3rem">🖼️</span> Chwazi Foto nan Galri
          <input type="file" accept="image/*" id="cam-file-input" style="display:none" onchange="onCamFile(this)">
        </label>
      </div>

      <div id="cam-video-wrap" style="display:none;border-radius:12px;overflow:hidden;margin-bottom:12px;position:relative">
        <video id="cam-video" autoplay playsinline muted style="width:100%;max-height:280px;object-fit:cover;display:block"></video>
        <button onclick="snapCam()" style="position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:#4caf7d;border:none;border-radius:50%;width:52px;height:52px;font-size:1.4rem;cursor:pointer;box-shadow:0 4px 16px rgba(0,0,0,.4)">📸</button>
      </div>

      <div id="cam-preview-wrap" style="display:none;border-radius:12px;overflow:hidden;margin-bottom:12px;position:relative">
        <img id="cam-preview-img" src="" style="width:100%;max-height:280px;object-fit:cover;display:block">
        <button onclick="retakeCam()" style="position:absolute;top:8px;right:8px;background:rgba(0,0,0,.65);color:#fff;border:none;border-radius:8px;padding:6px 12px;font-size:.78rem;cursor:pointer">🔄 Repran</button>
      </div>

      <button id="cam-confirm-btn" onclick="submitCamDelivery()" style="display:none;width:100%;padding:13px;background:#4caf7d;color:#fff;border:none;border-radius:10px;font-weight:800;font-size:.95rem;cursor:pointer">
        ✅ Konfime Livrezon Lan
      </button>
      <canvas id="cam-canvas" style="display:none"></canvas>
    </div>
  </div>
</div>

<!-- ── Modal Istwa Foto Livrezon ── -->
<div class="sd-modal-overlay" id="sd-hist-modal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="sd-modal-box" style="max-width:520px">
    <div class="sd-modal-header">
      <div id="hist-modal-title" style="font-size:1rem;font-weight:800;color:#0f172a">🗂️ Istwa Livrezon</div>
      <button class="sd-modal-close" onclick="document.getElementById('sd-hist-modal').classList.remove('open')">✕</button>
    </div>
    <div class="sd-modal-body" id="hist-modal-body"></div>
  </div>
</div>

<!-- ══ MODAL RETOUNEN ══ -->
<div class="sd-modal-overlay" id="sd-ret-modal" onclick="if(event.target===this)closeReturnModal()">
  <div class="sd-modal-box" style="max-width:460px">
    <div class="sd-modal-header">
      <div id="ret-modal-title" style="font-size:1rem;font-weight:800;color:#dc2626">↩️ Demann Retounen</div>
      <button class="sd-modal-close" onclick="closeReturnModal()">✕</button>
    </div>
    <div class="sd-modal-body">
      <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px;margin-bottom:16px;font-size:.82rem;color:#991b1b;line-height:1.6">
        ⚠️ Aksyon sa a ap make kòmann nan kòm <strong>RETURNED</strong>. Admin yo pral wè l epi kontakte ou si nesesè.
      </div>
      <form method="POST" onsubmit="return confirm('Konfime retou kòmann sa a?')">
        <input type="hidden" name="action" value="mark_returned">
        <input type="hidden" name="order_id" id="ret-order-id" value="">
        <div class="sd-fgroup">
          <label class="sd-flabel">Rezon Retou (opsyonèl)</label>
          <textarea id="ret-reason" name="return_reason" class="sd-fcontrol" rows="3" placeholder="Egz: Kliyan pa t la, pwodui domaje, mauvais adres…" style="resize:vertical"></textarea>
        </div>
        <div style="display:flex;gap:10px">
          <button type="button" onclick="closeReturnModal()" class="sd-btn sd-btn-outline" style="flex:1;justify-content:center">Anile</button>
          <button type="submit" style="flex:1;justify-content:center;background:#dc2626;color:#fff;border:none;border-radius:8px;padding:10px;font-weight:700;cursor:pointer;font-size:.85rem">↩️ Konfime Retou</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// ── Meni vandè (sidebar) an mòd tiwa sou mobil ──
(function(){
    function initSellerSidebar(){
        var hb      = document.getElementById('hamburgerBtn');
        var sidebar = document.querySelector('.sd-sidebar');
        var overlay = document.getElementById('sdSidebarOverlay');
        if(!hb || !sidebar) return;

        function openDrawer(){
            sidebar.classList.add('open');
            hb.classList.add('open');
            hb.setAttribute('aria-expanded','true');
            if(overlay) overlay.classList.add('open');
        }
        function closeDrawer(){
            sidebar.classList.remove('open');
            hb.classList.remove('open');
            hb.setAttribute('aria-expanded','false');
            if(overlay) overlay.classList.remove('open');
        }

        // Ranplase konpòtman ikòn 3-bar la sou paj sa a: louvri meni vandè a
        hb.onclick = function(e){
            e.preventDefault(); e.stopPropagation();
            if(sidebar.classList.contains('open')) closeDrawer();
            else openDrawer();
        };

        if(overlay) overlay.addEventListener('click', closeDrawer);
        // Fèmen tiwa a lè yo klike sou yon lyen nan meni an (mobil)
        sidebar.querySelectorAll('a').forEach(function(a){
            a.addEventListener('click', closeDrawer);
        });
        document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeDrawer(); });
    }
    if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSellerSidebar);
    else initSellerSidebar();
})();
</script>

<?php include __DIR__ . '/../../../frontend/components/footer.php'; ?>