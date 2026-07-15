<?php
/**
 * HorizonStore — Apèsi Relve Bank Vandè (Retrè / Depo)
 *
 * Afiche menm rapò a an HTML (pou modal/iframe nan finance_report.php),
 * itilizan EGZAKTEMAN menm done ak lojik kalkil ke fichye final la
 * (PDF/DOCX/XLSX), pou vandè a ka verifye tout bagay anvan li telechaje.
 *
 * Sa a se yon APÈSI sèlman — pa gen okenn telechajman, ak yon watermak
 * "APÈSI" byen vizib pou pa gen konfizyon ak dokiman final la.
 */

require_once __DIR__ . '/../../backend/helpers/functions.php';
require_once __DIR__ . '/../../backend/helpers/report_i18n.php';
require_once __DIR__ . '/helpers/finance_report_builder.php';
requireSeller();

$req    = array_merge($_GET, $_POST);
$user   = currentUser();
$seller = currentSeller();

$built = hs_build_finance_report_data($req, $seller, $user);
$data  = $built['data'];
$L     = $data['labels'];
$tt    = $data['totals'];
$fmtN  = fn($n) => number_format((float)$n, 0, ',', ' ');

$sigDataUri = $data['signature']['seller_sig_png']
    ? ('data:image/png;base64,' . $data['signature']['seller_sig_png'])
    : null;

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?= esc($data['lang'] ?? 'ht') ?>">
<head>
<meta charset="UTF-8">
<title><?= esc($data['report_title']) ?> — Apèsi</title>
<style>
  * { box-sizing: border-box; }
  body{font-family:Arial,Helvetica,sans-serif;color:#1e293b;margin:0;padding:0 24px 40px;position:relative}
  .watermark{
    position:fixed;top:42%;left:50%;transform:translate(-50%,-50%) rotate(-28deg);
    font-size:6.5rem;font-weight:900;color:rgba(220,38,38,.10);
    letter-spacing:.1em;pointer-events:none;z-index:0;white-space:nowrap;
  }
  .content{position:relative;z-index:1}
  .preview-banner{
    background:#FFF7ED;border:1px solid #FDBA74;color:#9A3412;
    font-size:.82rem;font-weight:600;padding:10px 14px;border-radius:8px;
    margin:16px 0;display:flex;align-items:center;gap:8px
  }
  .banner{background:#0f172a;color:#fff;padding:18px 20px;margin:0 -24px 0}
  .banner h2{margin:0 0 4px;font-size:1.3rem}
  .banner .sub{font-size:.82rem;color:#cbd5e1}
  .acct-grid{display:flex;gap:20px;flex-wrap:wrap;margin-bottom:16px;font-size:.85rem}
  .acct-grid div{flex:1;min-width:220px}
  .bal-grid{display:flex;gap:12px;margin-bottom:18px}
  .bal-box{flex:0 0 300px;border-radius:10px;padding:12px 16px}
  .bal-single{background:#f0fdf4;border:1px solid #bbf7d0}
  .bal-box .lbl{font-size:.7rem;text-transform:uppercase;color:#64748b}
  .bal-box .val{font-size:1.3rem;font-weight:800;color:#0f172a;margin-top:2px}
  h3{font-size:1.05rem;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;margin-top:28px}
  table{width:100%;border-collapse:collapse;font-size:.78rem;margin-top:8px}
  th{background:#0f172a;color:#fff;padding:6px 6px;text-align:center}
  td{padding:5px 6px;border-bottom:1px solid #e2e8f0;text-align:center}
  td.left{text-align:left}
  tr:nth-child(even) td{background:#f6f8fb}
  .empty{padding:14px;color:#64748b;font-style:italic}
  .final-grid{display:flex;gap:16px;margin-top:14px}
  .logo-box{flex:0 0 38%;border:1px dashed #cbd5e1;border-radius:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:20px;min-height:110px}
  .logo-icon{width:48px;height:48px;border-radius:8px;background:#0f172a;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:1.05rem;margin-bottom:8px}
  .logo-name{font-weight:700;color:#0f172a;font-size:.9rem}
  .sige-box{flex:1;border-radius:10px;padding:14px 16px;font-size:.8rem;background:#f0fdf4;border:1px solid #bbf7d0}
  .sige-box .party{font-weight:800;font-size:.95rem;margin-bottom:8px;color:#15803d}
  .sig-line{border-bottom:1px solid #94a3b8;min-height:36px;display:flex;align-items:flex-end;margin-bottom:6px}
  .sig-line img{max-height:34px}
  .sig-name{font-weight:700;color:#0f172a}
  .sig-code{font-weight:700;font-family:monospace;font-size:.85rem;margin:6px 0 2px}
</style>
</head>
<body>
  <div class="watermark">APÈSI</div>
  <div class="banner"><div style="padding-top:18px"></div></div>
  <div class="content">
    <div class="banner" style="margin-top:-18px">
      <h2><?= esc($data['report_title']) ?></h2>
      <div><?= esc($L['stmt_page_title']) ?></div>
      <div class="sub"><?= esc($L['lbl_period']) ?>: <?= esc($data['periode_label']) ?> &nbsp;·&nbsp; <?= esc($L['lbl_generated_on']) ?>: <?= esc($data['genere_le']) ?></div>
    </div>

    <div class="preview-banner">
      👁️ Sa se yon <strong>APÈSI</strong> — dokiman sa a poko telechaje. Verifye enfòmasyon yo, epi klike sou youn nan bouton fòma yo (PDF / Word / Excel) pou jenere vrè fichye a.
    </div>

    <div class="acct-grid">
      <div>
        <b><?= esc($L['stmt_account_holder']) ?>:</b> <?= esc($data['seller_name']) ?><br>
        <b><?= esc($L['stmt_business_name']) ?>:</b> <?= esc($data['store_name']) ?><br>
        <b><?= esc($L['stmt_account_number']) ?>:</b> <?= esc($data['account_number']) ?><br>
        <b><?= esc($L['stmt_email']) ?>:</b> <?= esc($data['seller_email']) ?>
      </div>
    </div>

    <div class="bal-grid">
      <div class="bal-box bal-single"><div class="lbl"><?= esc(mb_strtoupper($L['th_txn_balance'])) ?></div><div class="val"><?= $fmtN($data['closing_balance']) ?> HTG</div></div>
    </div>

    <h3><?= esc($L['fin_summary_title']) ?></h3>
    <p style="font-size:.85rem">
      <?= esc($L['fin_total_deposits']) ?>: <b style="color:#16a34a"><?= $fmtN($tt['total_deposit']) ?> HTG</b> &nbsp;·&nbsp;
      <?= esc($L['fin_total_withdrawals']) ?>: <b style="color:#dc2626"><?= $fmtN($tt['total_withdrawal']) ?> HTG</b> &nbsp;·&nbsp;
      <?= esc($L['fin_total_fees']) ?>: <b style="color:#d97706"><?= $fmtN($tt['total_fee']) ?> HTG</b> &nbsp;·&nbsp;
      <?= esc($L['fin_txn_count']) ?>: <b><?= $fmtN($tt['count']) ?></b>
    </p>

    <table>
      <thead><tr><th><?= esc($L['th_txn_date']) ?></th><th><?= esc($L['th_txn_description']) ?></th><th><?= esc($L['th_txn_debit']) ?></th><th><?= esc($L['th_txn_credit']) ?></th><th><?= esc($L['th_txn_balance']) ?></th></tr></thead>
      <tbody>
        <?php if (empty($data['transactions'])): ?>
        <?php else: foreach ($data['transactions'] as $t): ?>
        <tr>
          <td><?= esc($t['date_fmt']) ?></td>
          <td class="left"><?= esc($t['description']) ?></td>
          <td style="color:#dc2626"><?= $t['type']==='WITHDRAWAL' ? $fmtN($t['amount']) : '—' ?></td>
          <td style="color:#16a34a"><?= $t['type']==='DEPOSIT' ? $fmtN($t['amount']) : '—' ?></td>
          <td><b><?= $fmtN($t['balance_after']) ?></b></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
    <?php if (empty($data['transactions'])): ?>
      <div class="empty"><?= esc($L['empty_no_transactions']) ?></div>
    <?php endif; ?>

    <h3><?= esc($L['sig_section_title']) ?></h3>
    <?php if (!empty($data['category_disclaimer'])): ?>
      <p style="font-size:.76rem;color:#475569;font-style:italic"><?= esc($data['category_disclaimer']) ?></p>
    <?php endif; ?>
    <div class="final-grid">
      <div class="logo-box">
        <?php $hsLogoFsPath = __DIR__ . '/../../assets/images/hs_logo.png'; ?>
        <?php if (is_file($hsLogoFsPath) && defined('SITE_URL')): ?>
          <img src="<?= SITE_URL ?>/assets/images/hs_logo.png" alt="HorizonStore" style="width:48px;height:48px;object-fit:contain;margin-bottom:8px">
        <?php else: ?>
          <div class="logo-icon">HS</div>
        <?php endif; ?>
        <div class="logo-name"><?= esc($L['sig_hs_party']) ?></div>
      </div>
      <div class="sige-box">
        <div class="party"><?= esc($L['sig_section_title']) ?></div>
        <div class="sig-line">
          <?php if ($sigDataUri): ?>
            <img src="<?= $sigDataUri ?>" alt="signature">
          <?php endif; ?>
        </div>
        <?php if (!$sigDataUri): ?>
          <div style="font-size:.72rem;color:#94a3b8;font-style:italic;margin-bottom:6px"><?= esc($L['sig_no_drawn']) ?></div>
        <?php endif; ?>
        <div class="sig-name"><?= esc($data['signature']['seller_name']) ?></div>
      </div>
    </div>
  </div>
</body>
</html>
