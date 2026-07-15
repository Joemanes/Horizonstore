<?php
/**
 * HorizonStore — Relve Bank Vandè (Retrè / Depo)
 * Jenere yon deklarasyon finansye ki sanble ak yon relve bank, ak balans
 * douvèti/femti, balans kap kouri sou chak liy, ak yon seksyon siyati
 * elektwonik (siyati vandè a desine + kòd verifikasyon HorizonStore).
 *
 * ⚠️ NÒT TEKNIK: nan baz done sa a, tranzaksyon retrè/depo REYÈL yo anrejistre
 * ak type='CREDIT' (depo) oswa type='DEBIT' (retrè) — pa 'DEPOSIT'/'WITHDRAWAL'.
 * Yo idantifye pa modèl deskripsyon fiks aplikasyon an itilize toujou:
 *   Depo     → deskripsyon kòmanse ak "Depo..."
 *   Retrè    → deskripsyon kòmanse ak "Retrait..."
 * Sa separe yo de lòt mouvman (komisyon vant, ajisteman manyèl admin, elatriye).
 */

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/report_i18n.php';
require_once __DIR__ . '/helpers/finance_report_builder.php';
requireSeller();

$req = array_merge($_GET, $_POST);

$user   = currentUser();
$seller = currentSeller();
$format = $req['format'] ?? 'pdf';

$built = hs_build_finance_report_data($req, $seller, $user);
$data         = $built['data'];
$baseFilename = $built['baseFilename'];

require __DIR__ . '/report_renderers/render_finance_' . (in_array($format,['pdf','docx','xlsx']) ? $format : 'pdf') . '.php';
