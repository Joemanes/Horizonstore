<?php
/**
 * HorizonStore — Schema pataje pou Template Pwodui (vètikal, 1 pwodui pa fichye)
 *
 * Sèvi pa: xlsx_template.php, csv_template.php, import_products.php
 * Objektif: gen YON SÈL definisyon pou chan yo (label, egzanp, obligatwa?)
 * pou jenerasyon template ak lekti enpòtasyon pa janm "dekale" youn ak lòt.
 */

// ── Chan "core" yo (kolòn reyèl nan tab `products`) ──────────────
function pt_core_field_defs(): array {
    return [
        ['key' => 'title',          'example' => 'Telefòn Samsung Galaxy A54', 'required' => true],
        ['key' => 'price',          'example' => '25000',                      'required' => true],
        ['key' => 'compare_price',  'example' => '30000',                      'required' => false],
        ['key' => 'stock',          'example' => '10',                         'required' => true],
        ['key' => 'category_id',   'example' => 'CAT_ID_ICI',                 'required' => true],
        ['key' => 'description',    'example' => 'Bèl telefòn ak kamera 64MP', 'required' => false],
        ['key' => 'is_flash_sale',  'example' => '0',                          'required' => false],
    ];
}

// Chan ki kalkile — pa janm enpòte, se enfòmasyon sèlman
function pt_computed_keys(): array { return ['reduction', 'montant']; }

function pt_core_keys(): array {
    return array_map(fn($f) => $f['key'], pt_core_field_defs());
}

/**
 * Klasifye yon etikèt (kolòn A) pou konnen kisa li ye lè n ap LI yon fichye enpòte.
 * Retounen: 'id' | 'core' | 'computed' | 'spec'
 */
function pt_classify(string $rawLabel): string {
    $l = mb_strtolower(trim($rawLabel));
    if ($l === 'id') return 'id';
    if (in_array($l, pt_core_keys(), true)) return 'core';
    if (in_array($l, pt_computed_keys(), true)) return 'computed';
    return 'spec';
}

/**
 * Konstwi lis liy (label/value/type) pou yon pwodui — swa pwodui reyèl
 * (si $productId bay e li aponanyen seller a), swa yon egzanp vid pou yon
 * nouvo pwodui (si $productId vid).
 *
 * Retounen: [
 *   'rows'        => [['label'=>.., 'value'=>.., 'type'=>'id|core|spec|computed'], ...],
 *   'is_existing' => bool,
 *   'banner'      => 'Rapport HorizonStore',
 *   'file_tag'    => string itilize pou non fichye a,
 * ]
 */
function pt_build_template_rows(PDO $db, array $seller, ?string $productId): array {
    $rows = [];
    $isExisting = false;
    $fileTag = 'nouvo';

    $product = null;
    if ($productId) {
        $stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND seller_id = ? LIMIT 1");
        $stmt->execute([$productId, $seller['id']]);
        $product = $stmt->fetch();
    }

    if ($product) {
        $isExisting = true;
        $fileTag = $product['id'];

        // Liy id — kache lè li nan Excel, men li rete nan fichye a pou re-enpòtasyon
        $rows[] = ['label' => 'id', 'value' => $product['id'], 'type' => 'id'];

        foreach (pt_core_field_defs() as $f) {
            $rows[] = ['label' => $f['key'], 'value' => (string)($product[$f['key']] ?? ''), 'type' => 'core'];
        }

        // Spésifikasyon fleksib (koulè, mak, capacite, elatriye) — soti nan product_specifications
        try {
            $sp = $db->prepare("SELECT spec_key, spec_value FROM product_specifications WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            $sp->execute([$product['id']]);
            foreach ($sp->fetchAll() as $s) {
                $rows[] = ['label' => $s['spec_key'], 'value' => $s['spec_value'], 'type' => 'spec'];
            }
        } catch (Exception $e) { /* tablo pa kreye ankò — pa gen spec */ }

        // Chan kalkile — enfòmasyon sèlman
        $price   = (float)($product['price'] ?? 0);
        $compare = (float)($product['compare_price'] ?? 0);
        $reduction = ($compare > $price) ? ($compare - $price) : 0;
        $rows[] = ['label' => 'reduction', 'value' => (string)$reduction, 'type' => 'computed'];
        $rows[] = ['label' => 'montant',   'value' => (string)$price,     'type' => 'computed'];

    } else {
        // Pa gen pwodui — bay yon egzanp vid pou montre fòma a
        $rows[] = ['label' => 'id', 'value' => '', 'type' => 'id'];
        foreach (pt_core_field_defs() as $f) {
            $rows[] = ['label' => $f['key'], 'value' => $f['example'], 'type' => 'core'];
        }
        $rows[] = ['label' => 'couleur',  'value' => 'Nwa',     'type' => 'spec'];
        $rows[] = ['label' => 'mak',      'value' => 'Samsung', 'type' => 'spec'];
        $rows[] = ['label' => 'capacite', 'value' => '128GB',   'type' => 'spec'];
        $rows[] = ['label' => 'reduction', 'value' => '5000',  'type' => 'computed'];
        $rows[] = ['label' => 'montant',   'value' => '25000', 'type' => 'computed'];
    }

    return [
        'rows'        => $rows,
        'is_existing' => $isExisting,
        'banner'      => 'Rapport HorizonStore',
        'file_tag'    => $fileTag,
    ];
}

/**
 * Detekte ankòdaj (UTF-8, UTF-16LE, UTF-16BE) atravè BOM la epi konvèti
 * kontni an UTF-8 si sa nesesè. Excel souvan ekspòte "Text (Tab delimited)"
 * an UTF-16 — san konvèsyon sa a, fgetcsv() kraze konplètman.
 */
function pt_normalize_text_encoding(string $content): string {
    if (substr($content, 0, 2) === "\xFF\xFE") {
        return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
    }
    if (substr($content, 0, 2) === "\xFE\xFF") {
        return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
    }
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        return substr($content, 3);
    }
    return $content;
}

/** Detekte separatè ki pi pwobab nan yon liy (vigil, pwenvigil, oswa tab). */
function pt_detect_delimiter(string $firstLine): string {
    $counts = [
        ',' => substr_count($firstLine, ','),
        ';' => substr_count($firstLine, ';'),
        "\t" => substr_count($firstLine, "\t"),
    ];
    arsort($counts);
    $sep = array_key_first($counts);
    return ($counts[$sep] > 0) ? $sep : ',';
}

/**
 * Konvèti kòd erè PHP upload ($_FILES[...]['error']) an mesaj Kreyòl konprensib.
 */
function pt_upload_error_message(int $code): string {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            $max = ini_get('upload_max_filesize');
            return "Fichye a twò gwo pou sèvè a aksepte l (limit sèvè a: $max). Redwi gwosè fichye a oswa mande administratè sèvè a ogmante 'upload_max_filesize' ak 'post_max_size' nan php.ini.";
        case UPLOAD_ERR_PARTIAL:
            return "Fichye a te telechaje an pati sèlman — koneksyon an ka te koupe. Eseye ankò.";
        case UPLOAD_ERR_NO_FILE:
            return "Ou pa chwazi okenn fichye. Klike sou kaz la epi chwazi yon fichye CSV oswa Excel.";
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            return "Sèvè a pa t kapab sove fichye a (pwoblèm konfigirasyon sèvè). Kontakte administratè sèvè a.";
        default:
            return "Yon erè enkoni rive pandan telechajman fichye a (kòd $code).";
    }
}


function pt_read_csv_rows(string $path): array {
    $content = file_get_contents($path);
    if ($content === false) return [];

    $content = pt_normalize_text_encoding($content);

    $firstLine = strtok($content, "\n");
    $sep = pt_detect_delimiter((string)$firstLine);

    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $content);
    rewind($fh);

    $rows = [];
    while (($r = fgetcsv($fh, 0, $sep)) !== false) {
        if ($r === [null]) continue;
        $label = (string)($r[0] ?? '');
        $value = (string)($r[1] ?? '');
        if (trim($label) === '' && trim($value) === '') continue;
        $rows[] = [$label, $value];
    }
    fclose($fh);
    return $rows;
}


/**
 * Li yon fichye .xlsx (kolòn A/B) via PHP ZipArchive (pur PHP, pa bezwen Python).
 * Si ZipArchive pa disponib, eseye Python kòm dènye resous.
 *
 * @param string      $path   Chemen fichye .xlsx la sou disk
 * @param string|null $error  Ranpli ak yon mesaj si echwa konplè
 * @return array  lis de [ [label, value], ... ] — liy vid inyore
 */
function pt_read_xlsx_rows(string $path, ?string &$error = null): array {

    // ── Metòd 1: PHP natif via ZipArchive + SimpleXML ────────────────────
    if (class_exists('ZipArchive') && function_exists('simplexml_load_string')) {
        $result = _pt_xlsx_via_zip($path, $err1);
        if ($err1 === null) return $result;
        // ZipArchive echwe — eseye Python anba a
    }

    // ── Metòd 2: Python (python oswa python3) ────────────────────────────
    if (function_exists('shell_exec')) {
        $result = _pt_xlsx_via_python($path, $err2);
        if ($err2 === null) return $result;
    }

    $error = 'Sèvè a pa ka li fichye Excel (.xlsx). '
           . 'Tanpri itilize bouton "CSV (.csv)" pou telechaje template a, '
           . 'ranpli l epi enpòte l nan fòma CSV.';
    return [];
}

/**
 * @internal  Li XLSX via ZipArchive + SimpleXML (100 % PHP, pa bezwen Python).
 */
function _pt_xlsx_via_zip(string $path, ?string &$error = null): array {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        $error = 'ZipArchive pa ka ouvri fichye a.'; return [];
    }

    // ── 1. Shared strings (valè tèks soti nan sSelonèdString.xml) ────────
    $sharedStrings = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $ns = simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NONET);
        if ($ns) {
            foreach ($ns->si as $si) {
                // Pafwa gen <t>, pafwa gen <r><t> anbo
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } else {
                    $txt = '';
                    foreach ($si->r ?? [] as $r) $txt .= (string)($r->t ?? '');
                    $sharedStrings[] = $txt;
                }
            }
        }
    }

    // ── 2. Sheet1 ─────────────────────────────────────────────────────────
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    if ($sheetXml === false) {
        $error = 'Fichye sheet1.xml pa jwenn nan .xlsx la.'; return [];
    }

    $xml = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NONET);
    if (!$xml) { $error = 'XML sheet1 pa valid.'; return []; }

    $rows = [];
    foreach ($xml->sheetData->row ?? [] as $row) {
        $a = ''; $b = '';
        foreach ($row->c as $cell) {
            $col = preg_replace('/[0-9]/', '', (string)$cell['r']); // A, B, C…
            $t   = (string)($cell['t'] ?? '');  // type: s=sharedString, n=number, (vide=number)
            $rawV = isset($cell->v) ? (string)$cell->v : '';

            if ($t === 's') {
                // Shared string — itilize endèks la
                $val = $sharedStrings[(int)$rawV] ?? '';
            } elseif ($t === 'str' || $t === 'inlineStr') {
                $val = isset($cell->is->t) ? (string)$cell->is->t : $rawV;
            } else {
                $val = $rawV; // nimewo, date, boolean...
            }

            if ($col === 'A') $a = $val;
            elseif ($col === 'B') { $b = $val; break; } // kolòn C+ pa itilize
        }
        if (trim($a) === '' && trim($b) === '') continue; // Liy konplètman vid
        $rows[] = [$a, $b];
    }

    $error = null;
    return $rows;
}

/**
 * @internal  Dènye resous: li XLSX via Python openpyxl (eseye `python` ak `python3`).
 */
function _pt_xlsx_via_python(string $path, ?string &$error = null): array {
    $py = <<<'PY'
import sys, json
try:
    from openpyxl import load_workbook
except ImportError:
    print(json.dumps({"__error__": "no_openpyxl"}))
    sys.exit(0)
try:
    wb = load_workbook(sys.argv[1], data_only=True)
    ws = wb.active
    rows = []
    for r in ws.iter_rows(min_col=1, max_col=2):
        a = r[0].value
        b = r[1].value if len(r) > 1 else None
        if a is None and b is None:
            continue
        rows.append([str(a) if a is not None else "", str(b) if b is not None else ""])
    print(json.dumps(rows))
except Exception as e:
    print(json.dumps({"__error__": str(e)}))
PY;

    $pyFile = tempnam(sys_get_temp_dir(), 'hs_rd_') . '.py';
    file_put_contents($pyFile, $py);

    // Eseye `python` anvan, apre `python3` (pou Windows ak Linux/Mac)
    $out = null;
    foreach (['python', 'python3'] as $cmd) {
        $test = @shell_exec($cmd . ' --version 2>&1');
        if ($test && stripos($test, 'python') !== false) {
            $out = @shell_exec($cmd . ' ' . escapeshellarg($pyFile) . ' ' . escapeshellarg($path) . ' 2>&1');
            if (trim((string)$out) !== '') break;
        }
    }
    @unlink($pyFile);

    $parsed = json_decode(trim((string)$out), true);
    if (!is_array($parsed) || isset($parsed['__error__'])) {
        $error = 'Python echwe tou.';
        return [];
    }
    $error = null;
    return $parsed;
}

// ══════════════════════════════════════════════════════════════════
// ── ENPÒTASYON AN MAS (BULK) — tablo orizontal, plizyè pwodui/fichye ──
// ══════════════════════════════════════════════════════════════════

/**
 * Kolòn "core" pou template an mas la, nan lòd yo dwe parèt.
 * (id an premye pou pèmèt modifikasyon; li ka rete vid pou nouvo pwodui.)
 */
function pt_bulk_core_headers(): array {
    return array_merge(['id'], pt_core_keys());
}

/** Egzanp kolòn spec ki parèt nan template la (seller ka ajoute/efase kèlkeswa). */
function pt_bulk_example_specs(): array {
    return ['couleur' => 'Nwa', 'mak' => 'Samsung'];
}

/** Konvèti yon lèt kolòn Excel (A, B, ..., Z, AA, AB...) an endèks 0-based. */
function pt_colLetterToIndex(string $col): int {
    $col = strtoupper($col);
    $idx = 0;
    for ($i = 0; $i < strlen($col); $i++) {
        $idx = $idx * 26 + (ord($col[$i]) - 64);
    }
    return $idx - 1;
}

/**
 * Li yon fichye CSV/TXT an mòd TABLO (premye liy = antèt, chak lòt liy = yon pwodui).
 * Retounen ['headers'=>[...], 'rows'=>[ [header=>value,...], ... ]]
 */
function pt_read_csv_table(string $path): array {
    $content = file_get_contents($path);
    if ($content === false) return ['headers' => [], 'rows' => []];

    $content = pt_normalize_text_encoding($content);

    $firstLine = strtok($content, "\n");
    $sep = pt_detect_delimiter((string)$firstLine);

    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $content);
    rewind($fh);

    $headers = null;
    $rows = [];
    while (($r = fgetcsv($fh, 0, $sep)) !== false) {
        if ($r === [null]) continue;
        $isEmpty = true;
        foreach ($r as $v) { if (trim((string)$v) !== '') { $isEmpty = false; break; } }
        if ($isEmpty) continue;

        if ($headers === null) {
            $headers = array_map(fn($h) => mb_strtolower(trim((string)$h)), $r);
            continue;
        }
        $row = [];
        foreach ($headers as $i => $h) {
            if ($h === '') continue;
            $row[$h] = trim((string)($r[$i] ?? ''));
        }
        $rows[] = $row;
    }
    fclose($fh);
    return ['headers' => $headers ?? [], 'rows' => $rows];
}

/**
 * Li yon fichye .xlsx an mòd TABLO (tout kolòn, premye liy = antèt).
 * Retounen ['headers'=>[...], 'rows'=>[ [header=>value,...], ... ]]
 */
function pt_read_xlsx_table(string $path, ?string &$error = null): array {
    if (class_exists('ZipArchive') && function_exists('simplexml_load_string')) {
        $result = _pt_xlsx_table_via_zip($path, $err1);
        if ($err1 === null) return $result;
    }
    if (function_exists('shell_exec')) {
        $result = _pt_xlsx_table_via_python($path, $err2);
        if ($err2 === null) return $result;
    }
    $error = 'Sèvè a pa ka li fichye Excel (.xlsx) an mòd tablo. '
           . 'Tanpri itilize bouton "CSV (.csv)" pou telechaje template an mas la.';
    return ['headers' => [], 'rows' => []];
}

function _pt_xlsx_table_via_zip(string $path, ?string &$error = null): array {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        $error = 'ZipArchive pa ka ouvri fichye a.'; return ['headers' => [], 'rows' => []];
    }

    $sharedStrings = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $ns = simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NONET);
        if ($ns) {
            foreach ($ns->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } else {
                    $txt = '';
                    foreach ($si->r ?? [] as $r) $txt .= (string)($r->t ?? '');
                    $sharedStrings[] = $txt;
                }
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        $error = 'Fichye sheet1.xml pa jwenn nan .xlsx la.'; return ['headers' => [], 'rows' => []];
    }

    $xml = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NONET);
    if (!$xml) { $error = 'XML sheet1 pa valid.'; return ['headers' => [], 'rows' => []]; }

    $headers = null;
    $rows = [];
    foreach ($xml->sheetData->row ?? [] as $row) {
        $cells = [];
        $maxIdx = -1;
        foreach ($row->c as $cell) {
            $colLetter = preg_replace('/[0-9]/', '', (string)$cell['r']);
            $idx = pt_colLetterToIndex($colLetter);
            $t   = (string)($cell['t'] ?? '');
            $rawV = isset($cell->v) ? (string)$cell->v : '';

            if ($t === 's') {
                $val = $sharedStrings[(int)$rawV] ?? '';
            } elseif ($t === 'str' || $t === 'inlineStr') {
                $val = isset($cell->is->t) ? (string)$cell->is->t : $rawV;
            } else {
                $val = $rawV;
            }
            $cells[$idx] = $val;
            if ($idx > $maxIdx) $maxIdx = $idx;
        }
        if ($maxIdx < 0) continue;

        $ordered = [];
        for ($i = 0; $i <= $maxIdx; $i++) $ordered[] = $cells[$i] ?? '';

        $isEmpty = true;
        foreach ($ordered as $v) { if (trim((string)$v) !== '') { $isEmpty = false; break; } }
        if ($isEmpty) continue;

        if ($headers === null) {
            $headers = array_map(fn($h) => mb_strtolower(trim((string)$h)), $ordered);
            continue;
        }
        $rowAssoc = [];
        foreach ($headers as $i => $h) {
            if ($h === '') continue;
            $rowAssoc[$h] = trim((string)($ordered[$i] ?? ''));
        }
        $rows[] = $rowAssoc;
    }

    $error = null;
    return ['headers' => $headers ?? [], 'rows' => $rows];
}

function _pt_xlsx_table_via_python(string $path, ?string &$error = null): array {
    $py = <<<'PY'
import sys, json
try:
    from openpyxl import load_workbook
except ImportError:
    print(json.dumps({"__error__": "no_openpyxl"}))
    sys.exit(0)
try:
    wb = load_workbook(sys.argv[1], data_only=True)
    ws = wb.active
    out = []
    for r in ws.iter_rows():
        vals = [("" if c.value is None else str(c.value)) for c in r]
        if any(v.strip() != "" for v in vals):
            out.append(vals)
    print(json.dumps(out))
except Exception as e:
    print(json.dumps({"__error__": str(e)}))
PY;

    $pyFile = tempnam(sys_get_temp_dir(), 'hs_rt_') . '.py';
    file_put_contents($pyFile, $py);

    $out = null;
    foreach (['python', 'python3'] as $cmd) {
        $test = @shell_exec($cmd . ' --version 2>&1');
        if ($test && stripos($test, 'python') !== false) {
            $out = @shell_exec($cmd . ' ' . escapeshellarg($pyFile) . ' ' . escapeshellarg($path) . ' 2>&1');
            if (trim((string)$out) !== '') break;
        }
    }
    @unlink($pyFile);

    $parsed = json_decode(trim((string)$out), true);
    if (!is_array($parsed) || isset($parsed['__error__'])) {
        $error = 'Python echwe tou.';
        return ['headers' => [], 'rows' => []];
    }
    if (empty($parsed)) {
        $error = null;
        return ['headers' => [], 'rows' => []];
    }

    $headers = array_map(fn($h) => mb_strtolower(trim((string)$h)), $parsed[0]);
    $rows = [];
    for ($i = 1; $i < count($parsed); $i++) {
        $r = $parsed[$i];
        $row = [];
        foreach ($headers as $ci => $h) {
            if ($h === '') continue;
            $row[$h] = trim((string)($r[$ci] ?? ''));
        }
        $rows[] = $row;
    }
    $error = null;
    return ['headers' => $headers, 'rows' => $rows];
}