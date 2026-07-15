<?php
/**
 * HorizonStore — Page "Ajoute Pwodui" Rapid ak Presets
 * =====================================================
 * Fichye: horizonstore/seller/add_product.php
 *
 * Entegrasyon:
 *   1. Kopye fichye sa a nan dossye horizonstore/seller/
 *   2. Ajoute lyen nan dashboard.php tab products:
 *      <a href="add_product.php">➕ Ajoute Pwodui Rapid</a>
 *   3. Asire require_once anba a trouve fichye yo kòrèkteman
 *
 * Fonksyonalite:
 *   - Seksyon 1: Chwazi Kategori → Presets chaje otomatik
 *   - Seksyon 2: Tit + Deskripsyon (template par kategori + bouton "Itilize modèl")
 *   - Seksyon 3: Tags predefini (klike pou aktive/dezaktive)
 *   - Seksyon 4: Eta + Variantes (tay / koulè / mak selon kategori)
 *   - Seksyon 5: Pri, Stock, Flash Sale
 *   - Seksyon 6: Foto (konsèy foto selon kategori)
 *   - Soumèt bay dashboard.php action=add_product
 */

require_once __DIR__ . '/../../../backend/helpers/functions.php';
requireSeller();

$db     = getDB();
$user   = currentUser();

$seller = $db->prepare("SELECT * FROM sellers WHERE user_id=?");
$seller->execute([$user['id']]); $seller = $seller->fetch();
if (!$seller || $seller['status'] !== 'APPROVED') {
    header("Location: pending.php"); exit;
}
if ($seller['is_blocked']) { header("Location: blocked.php"); exit; }

$categories = $db->query("SELECT * FROM categories ORDER BY sort_order ASC")->fetchAll();

$pageTitle = "Ajoute Pwodui Rapid — HorizonStore";
include __DIR__ . '/../../../frontend/components/header.php';
?>
<!DOCTYPE html>
<html lang="ht">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($pageTitle) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/*──────────────────────────────────────
  TOKENS
──────────────────────────────────────*/
:root {
  --bg:        #f0eff4;
  --surface:   #ffffff;
  --surface2:  #f8f7fb;
  --border:    #e3e1ec;
  --text:      #1c1a26;
  --muted:     #6e6a80;
  --accent:    #5b2ef5;
  --accent-lt: #ede8ff;
  --green:     #12a05c;
  --green-lt:  #e8faf2;
  --amber:     #d97706;
  --amber-lt:  #fffbeb;
  --red:       #dc2626;
  --red-lt:    #fef2f2;
  --radius:    16px;
  --radius-sm: 10px;
  --shadow:    0 2px 14px rgba(91,46,245,.07);
  --shadow-lg: 0 8px 40px rgba(91,46,245,.12);
  --font-h:    'Syne', sans-serif;
  --font-b:    'Plus Jakarta Sans', sans-serif;
  --ease:      cubic-bezier(.4,0,.2,1);
}
*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; }
body { font-family:var(--font-b); background:var(--bg); color:var(--text);
       font-size:15px; line-height:1.6; -webkit-font-smoothing:antialiased; }

/*──────────────────────────────────────
  LAYOUT
──────────────────────────────────────*/
.ap-wrap { max-width:940px; margin:0 auto; padding:32px 20px 80px; }
.ap-back  { display:inline-flex; align-items:center; gap:6px; color:var(--muted);
            font-size:.82rem; font-weight:600; text-decoration:none; margin-bottom:24px;
            transition:color .2s; }
.ap-back:hover { color:var(--accent); }

.ap-hero  { margin-bottom:36px; }
.ap-hero h1 { font-family:var(--font-h); font-size:2rem; font-weight:800;
              letter-spacing:-.03em; line-height:1.1; }
.ap-hero p  { font-size:.9rem; color:var(--muted); margin-top:8px; }

/*──────────────────────────────────────
  PROGRESS STEPPER
──────────────────────────────────────*/
.stepper { display:flex; gap:0; background:var(--surface); border-radius:var(--radius);
           padding:5px; border:1px solid var(--border); margin-bottom:32px;
           box-shadow:var(--shadow); }
.step { flex:1; display:flex; align-items:center; justify-content:center; gap:7px;
        padding:10px 6px; border-radius:12px; font-size:.8rem; font-weight:600;
        color:var(--muted); cursor:pointer; transition:all .2s var(--ease);
        white-space:nowrap; user-select:none; }
.step.active  { background:var(--accent); color:#fff; box-shadow:0 2px 12px rgba(91,46,245,.3); }
.step.done    { background:var(--green-lt); color:var(--green); }
.step-n { width:20px; height:20px; border-radius:50%; background:currentColor;
          display:flex; align-items:center; justify-content:center;
          font-size:.66rem; font-weight:800; flex-shrink:0; }
.step.active  .step-n { background:#fff; color:var(--accent); }
.step.done    .step-n { background:var(--green); color:#fff; }
.step-label   { display:none; }
@media(min-width:500px) { .step-label { display:inline; } }

.prog-bar  { height:3px; background:var(--border); border-radius:3px;
             margin-bottom:28px; overflow:hidden; }
.prog-fill { height:100%; background:var(--accent); border-radius:3px;
             transition:width .4s var(--ease); }

/*──────────────────────────────────────
  CARDS
──────────────────────────────────────*/
.card { background:var(--surface); border-radius:var(--radius);
        border:1px solid var(--border); padding:26px; margin-bottom:18px;
        box-shadow:var(--shadow); }
.card-title { font-family:var(--font-h); font-size:1rem; font-weight:800;
              margin-bottom:20px; display:flex; align-items:center; gap:9px; }
.card-title .ico { font-size:1.15rem; }

/*──────────────────────────────────────
  CATEGORY GRID
──────────────────────────────────────*/
.cat-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(110px,1fr)); gap:10px; }
.cat-tile { border:2px solid var(--border); border-radius:var(--radius-sm); padding:14px 8px;
            text-align:center; cursor:pointer; background:var(--surface2);
            transition:all .2s var(--ease); position:relative; }
.cat-tile:hover  { border-color:var(--accent); transform:translateY(-2px); box-shadow:var(--shadow); }
.cat-tile.sel    { border-color:var(--accent); background:var(--accent-lt);
                   box-shadow:0 0 0 3px rgba(91,46,245,.14); }
.cat-tile .t-ico { font-size:1.7rem; display:block; margin-bottom:5px; }
.cat-tile .t-lbl { font-size:.7rem; font-weight:700; color:var(--text); line-height:1.25; }
.cat-tile.sel .t-lbl { color:var(--accent); }
.cat-tile .t-chk { position:absolute; top:6px; right:6px; width:18px; height:18px;
                   border-radius:50%; background:var(--accent); color:#fff;
                   font-size:.65rem; display:none; align-items:center;
                   justify-content:center; font-weight:800; }
.cat-tile.sel .t-chk { display:flex; }

/*──────────────────────────────────────
  PRESET BANNER
──────────────────────────────────────*/
.preset-bar { background:linear-gradient(135deg,var(--text) 0%,#2d2347 100%);
              border-radius:var(--radius-sm); padding:14px 18px; margin-bottom:18px;
              display:flex; align-items:center; gap:14px; animation:slideIn .3s var(--ease); }
@keyframes slideIn { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
.pb-icon  { font-size:2rem; flex-shrink:0; }
.pb-title { font-family:var(--font-h); font-size:.95rem; font-weight:800; color:#fff; }
.pb-sub   { font-size:.78rem; color:rgba(255,255,255,.6); margin-top:2px; }

/*──────────────────────────────────────
  FORM ELEMENTS
──────────────────────────────────────*/
.fg     { display:flex; flex-direction:column; gap:5px; }
.fg-2   { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.fg-3   { display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; }
.span2  { grid-column:1/-1; }
.flbl   { font-size:.71rem; font-weight:700; text-transform:uppercase;
          letter-spacing:.06em; color:var(--muted); }
.flbl .req { color:var(--red); margin-left:2px; }
.finp   { padding:10px 13px; border:1.5px solid var(--border); border-radius:9px;
          font-size:.9rem; font-family:var(--font-b); color:var(--text);
          background:var(--surface); transition:border-color .15s; width:100%; outline:none; }
.finp:focus   { border-color:var(--accent); box-shadow:0 0 0 3px rgba(91,46,245,.08); }
.finp::placeholder { color:#c0bdd0; }
textarea.finp { resize:vertical; min-height:96px; }

/* Tpl button */
.tpl-btn { font-size:.74rem; font-weight:700; color:var(--accent); background:none;
           border:none; cursor:pointer; padding:0; text-decoration:underline dashed;
           text-underline-offset:3px; transition:opacity .15s; }
.tpl-btn:hover { opacity:.7; }
/* Lang select */
.lang-row { display:flex; align-items:center; gap:10px; background:var(--green-lt);
            border-radius:8px; padding:8px 12px; border:1px solid #b6f0d4;
            margin-top:8px; font-size:.8rem; }
.lang-sel { border:1px solid #b6f0d4; border-radius:6px; padding:3px 8px;
            font-size:.8rem; background:#fff; color:var(--green); font-weight:700; }

/*──────────────────────────────────────
  TAGS
──────────────────────────────────────*/
.tag-cloud { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
.tpill { display:inline-flex; align-items:center; gap:5px; border:1.5px solid var(--border);
         border-radius:50px; padding:4px 11px; font-size:.75rem; font-weight:600;
         cursor:pointer; background:var(--surface2); color:var(--muted);
         transition:all .15s var(--ease); user-select:none; }
.tpill:hover { border-color:var(--accent); color:var(--accent); }
.tpill.on    { background:var(--accent); border-color:var(--accent); color:#fff; }
.tpill .rx   { font-size:.85rem; line-height:1; }
.tag-add-row { display:flex; gap:8px; }

/*──────────────────────────────────────
  CONDITIONS
──────────────────────────────────────*/
.cond-chips { display:flex; flex-wrap:wrap; gap:8px; }
.cond-chip  { border:1.5px solid var(--border); border-radius:9px; padding:8px 16px;
              font-size:.82rem; font-weight:600; cursor:pointer; background:var(--surface2);
              color:var(--muted); transition:all .15s var(--ease); }
.cond-chip:hover { border-color:var(--accent); color:var(--accent); }
.cond-chip.on    { background:var(--text); border-color:var(--text); color:#fff; }
.cond-chip.add   { border-style:dashed; color:var(--accent); border-color:var(--accent);
                   background:var(--accent-lt); }
.cond-chip.add:hover { background:var(--accent); color:#fff; }
/* Inline manual input (appears after clicking "Lòt") */
.inline-add { display:flex; align-items:center; gap:6px; margin-top:8px;
              animation:fadeSlide .2s var(--ease); }
.inline-add .finp-sm { padding:7px 11px; border:1.5px solid var(--accent);
                       border-radius:8px; font-size:.84rem; font-family:var(--font-b);
                       color:var(--text); background:#fff; outline:none;
                       box-shadow:0 0 0 3px rgba(91,46,245,.1); }
.inline-add .finp-sm:focus { box-shadow:0 0 0 4px rgba(91,46,245,.18); }
.btn-confirm { padding:7px 14px; background:var(--accent); color:#fff; border:none;
               border-radius:8px; font-size:.8rem; font-weight:700; cursor:pointer;
               font-family:var(--font-b); transition:background .15s; }
.btn-confirm:hover { background:#4620dd; }
.btn-cancel-sm { padding:7px 10px; background:transparent; color:var(--muted); border:1.5px solid var(--border);
                 border-radius:8px; font-size:.8rem; font-weight:600; cursor:pointer;
                 font-family:var(--font-b); transition:all .15s; }
.btn-cancel-sm:hover { border-color:var(--text); color:var(--text); }
@keyframes fadeSlide { from{opacity:0;transform:translateY(-4px)} to{opacity:1;transform:translateY(0)} }

/*──────────────────────────────────────
  VARIANT BUILDER  (réutilise VARIANT_CONFIG existant)
──────────────────────────────────────*/
.vbtn-row { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
.vbtn { display:inline-flex; align-items:center; gap:6px; padding:7px 14px;
        border:1.5px solid var(--border); border-radius:8px; background:var(--surface2);
        font-size:.8rem; font-weight:700; cursor:pointer; color:var(--muted);
        transition:all .15s; }
.vbtn:hover { border-color:var(--accent); color:var(--accent); background:var(--accent-lt); }
.variant-row { display:flex; gap:8px; align-items:flex-start; flex-wrap:wrap;
               padding:10px; border:1px solid var(--border); border-radius:9px;
               margin-bottom:8px; background:var(--surface2); }
.vdel { background:#fee2e2; color:var(--red); border:none; border-radius:6px;
        padding:6px 9px; font-size:.8rem; cursor:pointer; align-self:center;
        flex-shrink:0; transition:background .15s; }
.vdel:hover { background:var(--red); color:#fff; }
.variant-hint { font-size:.8rem; background:var(--amber-lt); border:1px solid #fde68a;
                border-radius:8px; padding:8px 12px; color:var(--amber);
                margin-bottom:12px; font-weight:500; }

/*──────────────────────────────────────
  IMAGE UPLOAD
──────────────────────────────────────*/
.drop-zone { border:2px dashed var(--border); border-radius:var(--radius-sm);
             padding:26px; text-align:center; background:var(--surface2);
             cursor:pointer; transition:all .2s; position:relative; }
.drop-zone:hover, .drop-zone.drag { border-color:var(--accent); background:var(--accent-lt); }
.drop-zone input[type=file] { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; }
.dz-ico  { font-size:2rem; margin-bottom:8px; }
.dz-txt  { font-size:.86rem; font-weight:600; color:var(--muted); }
.dz-sub  { font-size:.74rem; color:#b0adc0; margin-top:3px; }
.prev-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(88px,1fr));
             gap:8px; margin-top:12px; }
.prev-item { position:relative; border-radius:9px; overflow:hidden; aspect-ratio:1;
             border:1.5px solid var(--border); }
.prev-item img { width:100%; height:100%; object-fit:cover; display:block; }
.prev-item .rm  { position:absolute; top:3px; right:3px; background:rgba(0,0,0,.65);
                  color:#fff; border:none; border-radius:4px; width:20px; height:20px;
                  font-size:.7rem; cursor:pointer; display:flex; align-items:center; justify-content:center; }
.prev-item .pos-lbl { position:absolute; bottom:0; left:0; right:0;
                      background:rgba(0,0,0,.6); color:#fff; font-size:.58rem;
                      font-weight:700; text-align:center; padding:2px;
                      text-transform:uppercase; letter-spacing:.04em; }
.photo-tips { background:var(--surface2); border-radius:9px; padding:13px;
              border:1px solid var(--border); margin-top:10px; }
.photo-tips h4 { font-size:.72rem; font-weight:800; text-transform:uppercase;
                 letter-spacing:.05em; color:var(--muted); margin-bottom:7px; }
.photo-tips ul { list-style:none; display:flex; flex-wrap:wrap; gap:5px; }
.photo-tips li { font-size:.74rem; background:var(--surface); border:1px solid var(--border);
                 border-radius:6px; padding:3px 9px; }

/*──────────────────────────────────────
  PRICE PREVIEW
──────────────────────────────────────*/
.price-prev { background:var(--surface2); border-radius:9px; padding:13px;
              border:1px solid var(--border); margin-top:14px;
              display:flex; align-items:center; gap:16px; flex-wrap:wrap; }
.p-main  { font-family:var(--font-h); font-size:2rem; font-weight:800; }
.p-cross { text-decoration:line-through; color:var(--muted); font-size:.9rem; }
.disc-badge { background:#fef3c7; color:#92400e; border-radius:6px;
              padding:3px 10px; font-size:.75rem; font-weight:800; }

/*──────────────────────────────────────
  SUMMARY CARD
──────────────────────────────────────*/
.sum-card { background:linear-gradient(135deg,var(--text) 0%,#2d2347 100%);
            border-radius:var(--radius); padding:24px; color:#fff;
            margin-bottom:18px; }
.sum-card .sm-title { font-family:var(--font-h); font-size:1.15rem; font-weight:800; }
.sum-card .sm-cat   { font-size:.8rem; color:rgba(255,255,255,.55); margin-top:3px; }
.sum-grid  { display:grid; grid-template-columns:repeat(3,1fr); gap:18px; margin-top:18px; }
.sg-item   { }
.sg-lbl    { font-size:.68rem; text-transform:uppercase; letter-spacing:.06em;
             font-weight:700; color:rgba(255,255,255,.45); }
.sg-val    { font-family:var(--font-h); font-size:1.3rem; font-weight:800;
             color:#a78bfa; margin-top:2px; }
.sg-val.green { color:#6ee7b7; }

/*──────────────────────────────────────
  BUTTONS
──────────────────────────────────────*/
.btn { display:inline-flex; align-items:center; justify-content:center; gap:7px;
       padding:11px 22px; border-radius:10px; font-size:.87rem; font-weight:700;
       font-family:var(--font-b); cursor:pointer; border:none;
       transition:all .18s var(--ease); text-decoration:none; }
.btn-primary { background:var(--accent); color:#fff; }
.btn-primary:hover { background:#4620dd; transform:translateY(-1px); box-shadow:var(--shadow-lg); }
.btn-success { background:var(--green); color:#fff; }
.btn-success:hover { background:#0d8a4e; }
.btn-outline { background:transparent; color:var(--text); border:1.5px solid var(--border); }
.btn-outline:hover { border-color:var(--text); }
.btn-lg { padding:14px 28px; font-size:.94rem; }
.btn:disabled { opacity:.5; cursor:not-allowed; transform:none !important; }

.form-actions { display:flex; gap:10px; justify-content:flex-end;
                padding-top:16px; border-top:1px solid var(--border); margin-top:6px; }

/*──────────────────────────────────────
  COLOR GRID PICKER
──────────────────────────────────────*/
.cg-container { flex:1; min-width:200px; }
.cg-preview   { display:flex; align-items:center; gap:8px; padding:7px 11px;
                border:1.5px solid var(--border); border-radius:8px; cursor:pointer;
                background:#fff; min-height:38px; transition:border-color .2s; }
.cg-swatch { width:18px; height:18px; border-radius:50%; background:#e0dcea;
             border:1.5px solid rgba(0,0,0,.1); flex-shrink:0; transition:background .2s; }
.cg-lbl    { font-size:.83rem; color:#b0adc0; font-weight:500; }
.cg-grid   { display:none; flex-wrap:wrap; gap:5px; margin-top:7px; padding:9px;
             background:var(--surface2); border-radius:8px; border:1px solid var(--border); }

/*──────────────────────────────────────
  MISC
──────────────────────────────────────*/
.alert { padding:11px 15px; border-radius:9px; margin-bottom:16px;
         font-weight:600; font-size:.86rem; display:flex; align-items:center;
         gap:8px; border-left:4px solid; }
.alert-info { background:var(--accent-lt); border-color:var(--accent); color:var(--accent); }
.hidden { display:none !important; }
.badge-type { display:inline-flex; align-items:center; justify-content:center;
              min-width:28px; height:28px; border-radius:6px; font-size:.68rem;
              font-weight:800; flex-shrink:0; padding:0 6px; }

@media(max-width:580px) {
  .fg-2, .fg-3 { grid-template-columns:1fr; }
  .sum-grid    { grid-template-columns:1fr 1fr; }
  .stepper { padding:3px; gap:2px; }
  .step { font-size:.72rem; padding:8px 3px; gap:3px; }
  .cat-grid { grid-template-columns:repeat(3,1fr); }
}
</style>
</head>
<body>

<?php
// ── Presets par kategori ─────────────────────────────────────────────────────
// Chak kategori gen: icon, tags, desc_template, photo_tips, conditions
// Index map: id baz done → slug → preset
$CAT_PRESETS = [
  // id (match database.sql)  => preset
  1  => [
    'icon'=>'👗', 'label'=>'Rad ak Mòd',
    'tags' => 'rad,chemiz,mòd,pantalon,wòb,jip,nwa,blan,ble,wouj,chanpyon,polo,vès',
    'desc_tpl' => "Mak: [...]. Materyèl: [Koton 100% / Polyesté / Miks]. Koupi: [Slim / Regular / Oversized / Lach].\nPou ki moun: [Gason / Dam / Timoun]. Bon pou: [Travay / Sòti / Chak jou / Spò].\nÈspesyalite: [...]. Lavaj: [Machin dlo frèch / Alamen].",
    'photo_tips' => ['Devan sou mannken oswa à plat','Dèyè','Detay twal / logo','Etikèt tay ak brand'],
    'conditions' => ['Neuf avèk etikèt','Neuf (débalé)','Trè Bon Eta','Bon Eta','Occasion'],
    'variant_type' => 'clothing',
  ],
  2  => [
    'icon'=>'📱', 'label'=>'Elektwonik',
    'tags' => 'laptop,telefòn,tablèt,Samsung,Apple,HP,Dell,Lenovo,USB,chajè,Bluetooth,ekran',
    'desc_tpl' => "Mak & Modèl: [...]. Processeur: [...]. RAM: [...]. Stockage: [SSD ...GB].\nEkran: [... pous, ... résolution]. OS: [Windows 11 / Android / iOS].\nBatri: [Neuf / Bon / Faib]. Akseswa enkli: [Chajè / Souris / Sak / Bwèt].",
    'photo_tips' => ['Devan — ekran limen','Dèyè + nimewo serye','Tout pò (USB,HDMI…)','Akseswa yo','Detay grafiy / domaj'],
    'conditions' => ['Neuf sele (bwèt fèmen)','Neuf débalé','Reconditionné A+','Occasion — Bon Eta','Pou pièces'],
    'variant_type' => 'electronics',
  ],
  3  => [
    'icon'=>'🏡', 'label'=>'Kay & Dekorasyon',
    'tags' => 'mèb,dekorasyon,kwizin,ekleraj,tapi,ridò,chèz,tab,kanape,dòmi',
    'desc_tpl' => "Tip: [Mèb / Dekorasyon / Ekipman]. Dimansyon: [L × l × H cm].\nMateryèl: [Bwa / Metal / Plastik / Vè]. Koulè: [...].\nMontaj: [Fasil / Livrezon deja monte]. Bon pou: [Salon / Chanm / Kwizin / Jaden].",
    'photo_tips' => ['Foto prensipal (angle bèl)','Detay materyèl','Foto nan pièce reyèl','Dimansyon klèman vizib'],
    'conditions' => ['Neuf','Trè Bon Eta','Bon Eta','Occasion'],
    'variant_type' => 'furniture',
  ],
  4  => [
    'icon'=>'💄', 'label'=>'Bote & Sante',
    'tags' => 'bote,kwafaj,wòz,parfum,krem,serum,vitamine,sante,po,chevèy',
    'desc_tpl' => "Mak: [...]. Tip pwodui: [...]. Kontni: [... ml / g].\nEngrédyan prensipal: [...]. Bon pou: [Tèn po... / Tip chevèy...].\nEkspire: [...]. Sètifye: [FDA / Halal / Vegan / Bio].",
    'photo_tips' => ['Pwodui fèmen — etikèt klar','Devan ak dèyè','Tèks engrédyan','Sou pèsonaj si disponib'],
    'conditions' => ['Neuf sele','Neuf ouvè','Tès (demi-vide)'],
    'variant_type' => 'color',
  ],
  5  => [
    'icon'=>'⚽', 'label'=>'Espò & Aktivite',
    'tags' => 'espò,foutbòl,jimnastik,vèlo,yoga,kouri,Nike,Adidas,pwa,natasyòn',
    'desc_tpl' => "Spò / Aktivite: [...]. Mak: [...]. Tay: [...]. Materyèl: [...].\nPwa: [...]. Adekwa: [Debutant / Entèmedyè / Pwofesyonèl].\nAkseswa enkli: [...].",
    'photo_tips' => ['Pwodui konplè','Logo ak mak vizib','Detay teknik','Akseswa enkli'],
    'conditions' => ['Neuf','Bon Eta','Occasion'],
    'variant_type' => 'clothing',
  ],
  6  => [
    'icon'=>'🍎', 'label'=>'Manje & Bwason',
    'tags' => 'manje,bwason,jus,epis,fritay,pâte,sòs,konfiti,bio,natirèl',
    'desc_tpl' => "Tip: [Manje chèch / Bwason / Epis / ...]. Kontni: [... g / ml / L].\nEngrédyan: [...]. Ekspire: [jj/mm/aaaa].\nKonsève: [Fredi / Tanperati pyès]. Sètifye: [Halal / Bio / Vegan].",
    'photo_tips' => ['Pwodui + etikèt klar','Dèyè (engrédyan + ekspire)','Pòsyon oswa sèvis'],
    'conditions' => ['Frèch','Dezyèm chwa'],
    'variant_type' => 'color',
  ],
  7  => [
    'icon'=>'🧸', 'label'=>'Jwèt & Timoun',
    'tags' => 'jwèt,timoun,bebe,edikasyon,pòpèt,lego,puzzle,bwèt,jwe',
    'desc_tpl' => "Laj rekòmande: [... an]. Tip: [Edikasyonèl / Jwe / Kreyatif].\nMateryèl: [Plastik BPA-free / Bwa / Twal]. Dimansyon: [...].\nPil: [Enkli / Pa enkli]. Sètifye: [CE / ASTM].",
    'photo_tips' => ['Jwèt konplè — tout pièces','Bwèt / embalaj','Laj rekòmande vizib','Timoun ap jwe si posib'],
    'conditions' => ['Neuf nan bwèt','Neuf débalé','Bon Eta','Occasion'],
    'variant_type' => 'color',
  ],
  8  => [
    'icon'=>'📚', 'label'=>'Liv & Edikasyon',
    'tags' => 'liv,edikasyon,woman,fòmasyon,haïti,fransè,anglè,syans,istwa',
    'desc_tpl' => "Otè: [...]. Editè: [...]. Ane: [...]. Lang: [Fransè / Kreyòl / Anglè].\nNomb paj: [...]. Sijè: [...]. ISBN: [...].\nRézimé kout: [...].",
    'photo_tips' => ['Kouvèti devan','Kouvèti dèyè','Kèk paj (sans droit d\'auteur)','Eta papye yo'],
    'conditions' => ['Neuf','Bon Eta','Asez Bon','Uzé'],
    'variant_type' => 'color',
  ],
  9  => [
    'icon'=>'👜', 'label'=>'Akseswa',
    'tags' => 'sak,sentiwon,lannèt,chapo,mont,sak-do,portefèy,bijou-mòd',
    'desc_tpl' => "Mak: [...]. Tip: [Sak / Sentiwon / Chapo / Mont / ...].\nMateryèl: [Kwi / Twal / Sentetik]. Dimansyon: [L × l cm].\nFermatire: [Zip / Bouton / Magnèt]. Bon pou: [Travay / Plaj / Sòti].",
    'photo_tips' => ['Foto 3/4 (angle bèl)','Detay materyèl / logo','Enteryè (pòch si genyen)','Akseswa enkli'],
    'conditions' => ['Neuf','Trè Bon Eta','Bon Eta'],
    'variant_type' => 'color',
  ],
  10 => [
    'icon'=>'👟', 'label'=>'Soulye & Chosèt',
    'tags' => 'soulye,sandal,bòt,espadan,Nike,Adidas,tong,talè,pantouf',
    'desc_tpl' => "Mak: [...]. Modèl: [...]. Kalite: [Espò / Formal / Kasiyèl / Sandal].\nMateryèl: [Kwi / Mèch / Sentetik]. Sòl: [Kawoutchou / Kò].\nPou ki moun: [Gason / Dam / Timoun].",
    'photo_tips' => ['Kote kòt (profil)','Sòl / anba','Pwen + talon','Etikèt tay'],
    'conditions' => ['Neuf nan bwèt','Neuf débalé','Bon Eta','Occasion'],
    'variant_type' => 'shoes',
  ],
  11 => [
    'icon'=>'💍', 'label'=>'Bijou',
    'tags' => 'bijou,kolye,bous,bag,bwòch,lò,ajan,kristal,perla,diamant',
    'desc_tpl' => "Materyèl: [Lò 18k / Ajan 925 / Plaké lò / Bijou mòd].\nPwa: [... g]. Dimansyon / Longè: [...].\nFèt alamen: [Wi / Non]. Sètifye: [...]. Pakèt: [Bwèt kado / Sachèt].",
    'photo_tips' => ['Sou fon blan (prop)','Detay gravure / logo','Sou pèsonaj / modèl','Embalaj / bwèt kado'],
    'conditions' => ['Neuf','Trè Bon Eta'],
    'variant_type' => 'color',
  ],
  12 => [
    'icon'=>'🚗', 'label'=>'Oto & Moto',
    'tags' => 'oto,moto,Toyota,Honda,Suzuki,pièces,akseswa,GPS,reflesion,reflektè',
    'desc_tpl' => "Mak / Modèl: [...]. Ane: [...]. Kilomètraj: [... km].\nMotè: [... cc / ... L]. Transmisyon: [Otomatik / Manwèl]. Koulè: [...].\nDokiman: [Titr / Rezistre / Plaques]. Eta mekanik: [Bon / Revize].\nAkseswa: [GPS / Sièj / ...].",
    'photo_tips' => ['Devan (fas)','Dèyè','3/4 angle bèl','Enteryè / tablò de bò','Nimewo chassis/VIN','Domaj si genyen'],
    'conditions' => ['Neuf','Occasion — Bon Eta','Occasion (travay piti)','Pou pièces'],
    'variant_type' => 'moto',
  ],
];
?>

<div class="ap-wrap">
  <a href="dashboard.php?tab=products" class="ap-back">← Retounen nan Pwodui yo</a>

  <div class="ap-hero">
    <h1>➕ Ajoute Pwodui Rapid</h1>
    <p>Chwazi kategori → Tout champs yo chaje otomatik. Mwens klik, pi vit!</p>
  </div>

  <!-- Progress bar -->
  <div class="prog-bar"><div class="prog-fill" id="progFill" style="width:25%"></div></div>

  <!-- Stepper -->
  <div class="stepper">
    <div class="step active" id="sBtn1" onclick="goStep(1)">
      <div class="step-n">1</div><span class="step-label">Kategori</span>
    </div>
    <div class="step" id="sBtn2" onclick="goStep(2)">
      <div class="step-n">2</div><span class="step-label">Enfòmasyon</span>
    </div>
    <div class="step" id="sBtn3" onclick="goStep(3)">
      <div class="step-n">3</div><span class="step-label">Foto &amp; Eta</span>
    </div>
    <div class="step" id="sBtn4" onclick="goStep(4)">
      <div class="step-n">4</div><span class="step-label">Pri &amp; Pibliye</span>
    </div>
  </div>

  <form method="POST" action="dashboard.php" enctype="multipart/form-data" id="apForm">
    <input type="hidden" name="action"          value="add_product">
    <input type="hidden" name="category_id"     id="hCatId"       value="">
    <input type="hidden" name="tags"            id="hTags"        value="">
    <input type="hidden" name="condition_label" id="hCondition"   value="">
    <input type="hidden" name="variants_json"   id="variantsJson" value="">
    <input type="hidden" name="specs_json"      id="specsJson"    value="">
    <input type="hidden" name="image_mode"      id="hImgMode"     value="upload">

    <!-- ═══════════════════════════════════════
         STEP 1 — CHWAZI KATEGORI
    ═══════════════════════════════════════ -->
    <div id="step1">
      <div class="card">
        <div class="card-title"><span class="ico">🗂️</span> Ki kalite pwodui w ap mete?</div>
        <div class="cat-grid" id="catGrid">
          <?php foreach($categories as $c):
            $p = $CAT_PRESETS[$c['id']] ?? null;
            $ico = $p['icon'] ?? ($c['icon'] ?? '📦');
          ?>
          <div class="cat-tile" id="ctile-<?= $c['id'] ?>" onclick="pickCat(<?= $c['id'] ?>, '<?= addslashes($c['name']) ?>')">
            <div class="t-chk">✓</div>
            <span class="t-ico"><?= $ico ?></span>
            <span class="t-lbl"><?= htmlspecialchars($c['name']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="form-actions">
        <button type="button" class="btn btn-primary btn-lg" id="s1Next" onclick="goStep(2)" disabled>
          Kontinye → Enfòmasyon
        </button>
      </div>
    </div>

    <!-- ═══════════════════════════════════════
         STEP 2 — ENFÒMASYON PWODUI
    ═══════════════════════════════════════ -->
    <div id="step2" class="hidden">

      <!-- Preset banner -->
      <div class="preset-bar" id="presetBar">
        <div class="pb-icon" id="pbIcon">📦</div>
        <div><div class="pb-title" id="pbTitle">—</div>
             <div class="pb-sub"  id="pbSub">Champs prepare pou kategori sa a</div></div>
      </div>

      <!-- Tit -->
      <div class="card">
        <div class="card-title"><span class="ico">📝</span> Tit ak Deskripsyon</div>
        <div class="fg fg-2">
          <div class="fg span2">
            <label class="flbl">Tit Pwodui <span class="req">*</span></label>
            <input type="text" name="title" id="pTitle" class="finp" required
                   placeholder="Egzanp: Samsung Galaxy A54 – 128GB – Nwa">
            <div class="lang-row">
              <span style="color:var(--green);font-weight:700;font-size:.82rem">🌐 Lang:</span>
              <select name="title_lang" class="lang-sel">
                <option value="ht">🇭🇹 Kreyòl</option>
                <option value="fr">🇫🇷 Fransè</option>
                <option value="en">🇺🇸 Anglè</option>
                <option value="es">🇪🇸 Espanyòl</option>
              </select>
              <span style="font-size:.76rem;color:var(--muted)">Sistèm ap tradui nan 4 lang</span>
            </div>
          </div>
          <div class="fg span2">
            <label class="flbl">
              Deskripsyon <span class="req">*</span>
              <button type="button" class="tpl-btn" id="tplBtn" onclick="useTemplate()">
                ↙ Itilize modèl kategori
              </button>
            </label>
            <textarea name="description" id="pDesc" class="finp" required
                      placeholder="Deskriye pwodui ou a..."></textarea>
          </div>
        </div>
      </div>

      <!-- Tags -->
      <div class="card">
        <div class="card-title"><span class="ico">🏷️</span> Tags — Kliyan yo ka jwenn pwodui ou pi fasil</div>
        <div class="alert alert-info">
          💡 Klike sou tags ki koresponn, oswa ajoute pa ou yo anba.
        </div>
        <div id="sugTagCloud" class="tag-cloud"></div>
        <div class="tag-add-row">
          <input type="text" id="tagInput" class="finp" placeholder="Ajoute tag pa ou..."
                 style="flex:1" onkeydown="if(event.key==='Enter'){event.preventDefault();addCustomTag()}">
          <button type="button" class="btn btn-outline" onclick="addCustomTag()">+ Ajoute</button>
        </div>
        <div id="selTagCloud" class="tag-cloud" style="margin-top:10px;min-height:28px;
          border:1.5px dashed var(--border);border-radius:8px;padding:8px;"></div>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" onclick="goStep(1)">← Retounen</button>
        <button type="button" class="btn btn-primary btn-lg" onclick="goStep(3)">Kontinye → Foto &amp; Eta</button>
      </div>
    </div>

    <!-- ═══════════════════════════════════════
         STEP 3 — FOTO AK ETA
    ═══════════════════════════════════════ -->
    <div id="step3" class="hidden">

      <!-- Photos -->
      <div class="card">
        <div class="card-title"><span class="ico">📸</span> Foto Pwodui yo</div>

        <div class="photo-tips">
          <h4>📋 Foto rekòmande pou kategori sa a</h4>
          <ul id="photoTipsList"></ul>
        </div>

        <div class="drop-zone" id="dropZone" style="margin-top:14px"
             ondragover="dzDrag(event)" ondragleave="dzLeave(event)" ondrop="dzDrop(event)">
          <input type="file" name="product_images[]" id="fileInpMain" multiple accept="image/*"
                 onchange="onFilePick(this)">
          <div class="dz-ico">📁</div>
          <div class="dz-txt">Klike pou chwazi foto, oswa trennen yo isit</div>
          <div class="dz-sub">JPG · PNG · WEBP &nbsp;•&nbsp; Maks 5 MB chak &nbsp;•&nbsp; Jiska 8 foto</div>
        </div>

        <!-- Camera button for mobile -->
        <div style="display:flex;gap:8px;margin-top:8px">
          <button type="button" class="btn btn-outline" style="flex:1;font-size:.82rem"
                  onclick="document.getElementById('camInpMain').click()">
            📷 Pran Foto (Telefòn)
          </button>
          <input type="file" id="camInpMain" accept="image/*" capture="environment"
                 style="display:none" onchange="onFilePick(this)">
        </div>

        <div class="prev-grid" id="prevGrid"></div>

        <!-- URL fallback -->
        <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border)">
          <label class="flbl" style="margin-bottom:6px">Oswa kole URL foto yo (separe pa vigil)</label>
          <div style="display:flex;gap:8px">
            <input type="text" id="urlInp" class="finp" placeholder="https://... , https://..." style="flex:1">
            <button type="button" class="btn btn-outline" style="font-size:.8rem" onclick="addUrlImages()">OK</button>
          </div>
        </div>
      </div>

      <!-- Eta -->
      <div class="card">
        <div class="card-title"><span class="ico">🔍</span> Eta Pwodui a</div>
        <div class="cond-chips" id="condChips"></div>
        <!-- Manual condition input (shown when "Lòt…" clicked) -->
        <div id="condManualWrap" style="display:none;align-items:center;gap:6px;margin-top:8px;animation:fadeSlide .2s var(--ease)">
          <input type="text" id="condManualInput" class="finp-sm" placeholder="Ekri eta pwodui a…" style="flex:1;padding:7px 11px;border:1.5px solid var(--accent);border-radius:8px;font-size:.84rem;outline:none;box-shadow:0 0 0 3px rgba(91,46,245,.1)">
          <button type="button" class="btn-confirm" onclick="confirmManualCond()">✓ OK</button>
          <button type="button" class="btn-cancel-sm" onclick="cancelManualCond()">Anile</button>
        </div>
        <div id="condNoteWrap" class="fg hidden" style="margin-top:12px">
          <label class="flbl">Nòt sou eta (opsyonèl)</label>
          <input type="text" name="condition_note" class="finp" placeholder="Egzanp: yon ti grafiy sou kote...">
        </div>
      </div>

      <!-- Variantes — utilise exactement le même VARIANT_CONFIG du dashboard -->
      <div class="card" id="varCard">
        <div class="card-title"><span class="ico">🎨</span> Variantes (Tay / Koulè / Mak…)</div>
        <div id="varHint" class="variant-hint hidden"></div>
        <div class="vbtn-row" id="varBtns"></div>
        <div id="varContainer"></div>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" onclick="goStep(2)">← Retounen</button>
        <button type="button" class="btn btn-primary btn-lg" onclick="goStep(4)">Kontinye → Pri &amp; Pibliye</button>
      </div>
    </div>

    <!-- ═══════════════════════════════════════
         STEP 4 — PRI, STOCK AK PIBLIYE
    ═══════════════════════════════════════ -->
    <div id="step4" class="hidden">

      <!-- Pri -->
      <div class="card">
        <div class="card-title"><span class="ico">💰</span> Pri ak Stock</div>
        <div class="fg fg-3">
          <div class="fg">
            <label class="flbl">Pri (HTG) <span class="req">*</span></label>
            <input type="number" name="price" id="pPrice" class="finp"
                   required min="1" step="1" placeholder="2500" oninput="refreshPrice()">
          </div>
          <div class="fg">
            <label class="flbl">Ansyen Pri / Bari</label>
            <input type="number" name="compare_price" id="pCompare" class="finp"
                   min="0" step="1" placeholder="3000" oninput="refreshPrice()">
          </div>
          <div class="fg">
            <label class="flbl">Kantite Dispo <span class="req">*</span></label>
            <input type="number" name="stock" id="pStock" class="finp"
                   required min="0" step="1" placeholder="10" oninput="refreshSum()">
          </div>
        </div>
        <div class="price-prev">
          <div class="p-main" id="pMain">—</div>
          <div id="pCrossWrap" class="hidden" style="display:flex;align-items:center;gap:8px">
            <span class="p-cross" id="pCross"></span>
            <span class="disc-badge" id="pDisc"></span>
          </div>
        </div>
      </div>

      <!-- Spésifikasyon Teknik -->
      <div class="card">
        <div class="card-title"><span class="ico">🔧</span> Spésifikasyon Teknik <span style="font-size:.75rem;font-weight:400;color:var(--muted)">(opsyonèl)</span></div>
        <div style="font-size:.78rem;color:var(--muted);margin-bottom:14px">Ajoute détay teknik: Couleur, RAM, Capacité, Processeur, Génération, etc.</div>
        <div id="specsList" style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="button" class="btn btn-outline" style="font-size:.8rem;padding:7px 14px" onclick="addSpecRow()">＋ Ajoute Spésifikasyon</button>
          <button type="button" class="btn btn-outline" style="font-size:.78rem;padding:7px 12px;color:var(--muted)" onclick="addPresetSpecs()">⚡ Presets Òdinatè</button>
        </div>
      </div>

      <!-- Flash sale -->
      <div class="card">
        <div class="card-title"><span class="ico">⚡</span> Flash Sale (opsyonèl)</div>
        <label style="display:flex;align-items:center;gap:9px;cursor:pointer;font-weight:600;font-size:.9rem">
          <input type="checkbox" name="is_flash_sale" id="flashChk"
                 onchange="document.getElementById('flashEnd').classList.toggle('hidden',!this.checked)"
                 style="width:16px;height:16px">
          🔥 Aktive Flash Sale
        </label>
        <div class="fg hidden" id="flashEnd" style="margin-top:12px">
          <label class="flbl">Dat Fin Flash Sale</label>
          <input type="datetime-local" name="flash_sale_end" class="finp">
        </div>
      </div>

      <!-- Résumé -->
      <div class="sum-card" id="sumCard">
        <div style="display:flex;align-items:center;gap:12px">
          <img id="sumImg" src="" alt="" style="width:72px;height:72px;border-radius:10px;
               object-fit:cover;border:2px solid rgba(255,255,255,.2);display:none;flex-shrink:0">
          <div>
            <div class="sm-title" id="sumTitle">—</div>
            <div class="sm-cat"   id="sumCat">—</div>
          </div>
        </div>
        <div class="sum-grid">
          <div class="sg-item"><div class="sg-lbl">Pri</div>
            <div class="sg-val" id="sumPrice">—</div></div>
          <div class="sg-item"><div class="sg-lbl">Stock</div>
            <div class="sg-val green" id="sumStock">—</div></div>
          <div class="sg-item"><div class="sg-lbl">Eta</div>
            <div class="sg-val" style="color:#fff;font-size:1rem" id="sumCond">—</div></div>
        </div>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" onclick="goStep(3)">← Retounen</button>
        <button type="submit" class="btn btn-success btn-lg" id="submitBtn" onclick="prepareSubmit()">
          ✅ Pibliye Pwodui
        </button>
      </div>
    </div>
  </form>
</div>

<script>
/* ═══════════════════════════════════════════════════════════════
   PRESETS (PHP → JS)
═══════════════════════════════════════════════════════════════ */
const PHP_PRESETS = <?= json_encode($CAT_PRESETS, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

/* ═══════════════════════════════════════════════════════════════
   VARIANT CONFIG  (identique au dashboard.php existant)
═══════════════════════════════════════════════════════════════ */
const COLOR_HEX = {
  'Nwa':'#111111','Blan':'#f5f5f0','Wouj':'#e05252','Ble':'#4a90d9',
  'Vèt':'#4caf7d','Lò':'#c9a84c','Woz':'#e8799c','Gri':'#6b7280',
  'Mawon':'#7c4f2a','Jòn':'#e8c730','Violèt':'#7c3aed','Oraj':'#e07020',
  'Bèj':'#d4b896','Marin':'#1e3a5f','Tirkwaz':'#0ea5e9','Ajan':'#94a3b8',
  'Inox':'#cbd5e1','Transparann':'rgba(200,200,200,.3)',
  'Chenn':'#b45309','Nwa Mat':'#1a1a1a','Krem':'#f0e6d3',
  'Wouj Fonse':'#991b1b','Ble Klè':'#bfdbfe','Vèt Klè':'#bbf7d0',
  'Nwa':'#111111','Blan':'#f5f5f0','Gri':'#6b7280','Ajan':'#94a3b8'
};
const VARIANT_CONFIG = {
  clothing:{label:'👕 Rad',hint:'Chwazi tay (XS–XXXL) ak koulè',fields:[
    {key:'size',type:'select',ph:'Tay',opts:['XS','S','M','L','XL','XXL','XXXL','Unique']},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Wouj','Ble','Vèt','Lò','Woz','Gri','Mawon','Jòn','Violèt','Oraj','Bèj','Marin','Tirkwaz','Ajan']},
    {key:'price',type:'number',ph:'Pri',w:'80px'},
    {key:'stock',type:'number',ph:'Stock',w:'70px'}]},
  shoes:{label:'👟 Soulye',hint:'Ponyèt 35–46',fields:[
    {key:'size',type:'select',ph:'Ponyèt',opts:['35','36','37','38','39','40','41','42','43','44','45','46']},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Mawon','Gri','Bèj','Wouj','Ble','Vèt','Lò','Ajan','Marin']},
    {key:'price',type:'number',ph:'Pri',w:'80px'},
    {key:'stock',type:'number',ph:'Stock',w:'70px'}]},
  electronics:{label:'📱 Elektwonik',hint:'Laptop, telefòn, tablèt, TV…',fields:[
    {key:'make',type:'text',ph:'Mak (Samsung, HP…)'},
    {key:'size',type:'text',ph:'Modèl / Kapasité (128GB…)'},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Gri','Lò','Ajan','Ble','Wouj','Vèt','Woz']},
    {key:'condition_',type:'select',ph:'Eta',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Pou Pyes']},
    {key:'price',type:'number',ph:'Pri',w:'85px'},
    {key:'stock',type:'number',ph:'Stock',w:'65px'}]},
  appliance:{label:'🏠 Aparèy Mènaj',hint:'Frigo, TV, ventilateur…',fields:[
    {key:'make',type:'text',ph:'Mak (LG, Samsung, Beko…)'},
    {key:'size',type:'text',ph:'Modèl / Tay (43 pous…)'},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Gri','Ajan','Inox','Wouj','Ble']},
    {key:'condition_',type:'select',ph:'Eta',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Defektye']},
    {key:'price',type:'number',ph:'Pri',w:'85px'},
    {key:'stock',type:'number',ph:'Stock',w:'65px'}]},
  furniture:{label:'🪑 Mèb',hint:'Biwo, chèz, tab, kanape…',fields:[
    {key:'make',type:'text',ph:'Materyèl (Bwa, Metal…)'},
    {key:'size',type:'text',ph:'Dimansyon (120×60 cm…)'},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Gri','Mawon','Bèj','Chenn','Nwa Mat','Wouj','Ble']},
    {key:'condition_',type:'select',ph:'Eta',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon']},
    {key:'price',type:'number',ph:'Pri',w:'85px'},
    {key:'stock',type:'number',ph:'Stock',w:'65px'}]},
  machine:{label:'⚙️ Machin',hint:'Machin, zouti, group, pompe…',fields:[
    {key:'make',type:'text',ph:'Mak / Tip (Honda, Bosch…)'},
    {key:'size',type:'text',ph:'Modèl / Puisans (5KVA…)'},
    {key:'condition_',type:'select',ph:'Eta',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon','Defektye']},
    {key:'price',type:'number',ph:'Pri',w:'85px'},
    {key:'stock',type:'number',ph:'Stock',w:'65px'}]},
  moto:{label:'🏍️ Machin/Moto',hint:'Moto, machin, pick-up…',fields:[
    {key:'make',type:'text',ph:'Mak (Honda, Toyota, Nissan…)'},
    {key:'color',type:'color_picker',ph:'Koulè',opts:['Nwa','Blan','Gri','Wouj','Ble','Jòn','Vèt','Oraj','Ajan']},
    {key:'year',type:'number',ph:'Ane',w:'75px',min:1990,max:2030},
    {key:'condition_',type:'select',ph:'Eta',opts:['Neuf','Kòm Neuf','Bon Eta','Asez Bon']},
    {key:'price',type:'number',ph:'Pri',w:'85px'},
    {key:'stock',type:'number',ph:'Stock',w:'65px'}]},
  color:{label:'🎨 Koulè',hint:'Variyan pa koulè sèlman',fields:[
    {key:'color',type:'color_picker',ph:'Koulè',opts:Object.keys(COLOR_HEX)},
    {key:'price',type:'number',ph:'Pri',w:'90px'},
    {key:'stock',type:'number',ph:'Stock',w:'80px'}]}
};

/* ═══════════════════════════════════════════════════════════════
   STATE
═══════════════════════════════════════════════════════════════ */
let curStep    = 1;
let selCatId   = null;
let selCatName = '';
let selTags    = new Set();
let selCond    = null;
let uploads    = [];   // {blobUrl, position}
const POS_NAMES = ['devan','dèyè','kote','detay','akseswa','ekstra1','ekstra2','ekstra3'];

/* ═══════════════════════════════════════════════════════════════
   STEP NAVIGATION
═══════════════════════════════════════════════════════════════ */
function goStep(n) {
  if (n > 1 && !selCatId) { alert('Chwazi yon kategori anvan!'); return; }
  if (n > 2) {
    if (!document.getElementById('pTitle').value.trim()) { alert('Mete tit pwodui a!'); return; }
    if (!document.getElementById('pDesc').value.trim())  { alert('Mete deskripsyon an!'); return; }
  }
  if (n === 4) refreshSummary();

  ['step1','step2','step3','step4'].forEach((id,i) => {
    document.getElementById(id).classList.toggle('hidden', i+1 !== n);
  });
  for (let i=1;i<=4;i++) {
    const b = document.getElementById('sBtn'+i);
    b.classList.remove('active','done');
    if (i < n)  b.classList.add('done');
    if (i === n) b.classList.add('active');
  }
  document.getElementById('progFill').style.width = {1:25,2:50,3:75,4:100}[n]+'%';
  curStep = n;
  window.scrollTo({top:0,behavior:'smooth'});
}

/* ═══════════════════════════════════════════════════════════════
   CATEGORY PICK
═══════════════════════════════════════════════════════════════ */
function pickCat(id, name) {
  document.querySelectorAll('.cat-tile').forEach(t => t.classList.remove('sel'));
  document.getElementById('ctile-'+id).classList.add('sel');
  selCatId   = id;
  selCatName = name;
  document.getElementById('hCatId').value = id;
  document.getElementById('s1Next').disabled = false;

  const p = PHP_PRESETS[id] || {};

  // Preset banner
  document.getElementById('pbIcon').textContent  = p.icon  || '📦';
  document.getElementById('pbTitle').textContent = (p.icon||'')+ ' ' + (p.label||name);
  document.getElementById('pbSub').textContent   = 'Tags, deskripsyon ak variantes prepare pou kategori sa a!';

  // Desc placeholder
  document.getElementById('pDesc').placeholder = p.desc_tpl || 'Deskriye pwodui ou a...';

  // Suggested tags
  const cloud = document.getElementById('sugTagCloud');
  cloud.innerHTML = '<span style="font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;align-self:center;margin-right:4px;letter-spacing:.05em">Sijesyon →</span>';
  (p.tags||'').split(',').map(t=>t.trim()).filter(Boolean).forEach(t => {
    const el = document.createElement('div');
    el.className = 'tpill';
    el.textContent = t;
    el.onclick = () => toggleTag(t, el);
    cloud.appendChild(el);
  });

  // Photo tips
  const ul = document.getElementById('photoTipsList');
  ul.innerHTML = '';
  (p.photo_tips||[]).forEach(tip => {
    const li = document.createElement('li'); li.textContent = tip; ul.appendChild(li);
  });

  // Conditions
  const chips = document.getElementById('condChips');
  chips.innerHTML = '';
  selCond = null;
  (p.conditions||['Neuf','Occasion']).forEach(c => {
    const d = document.createElement('div');
    d.className = 'cond-chip'; d.textContent = c;
    d.onclick = () => pickCond(c, d); chips.appendChild(d);
  });
  // "Lòt…" chip — always at end so seller can type a custom condition
  const addChip = document.createElement('div');
  addChip.className = 'cond-chip';
  addChip.style.cssText = 'border-style:dashed;color:var(--accent);border-color:var(--accent);background:var(--accent-lt)';
  addChip.innerHTML = '➕ Lòt…';
  addChip.onclick = () => openManualCond();
  chips.appendChild(addChip);

  // Variant buttons
  const vtype = p.variant_type || 'color';
  buildVariantBtns([vtype]);
}

function useTemplate() {
  if (!selCatId) return;
  const tpl = (PHP_PRESETS[selCatId]||{}).desc_tpl || '';
  if (tpl) { document.getElementById('pDesc').value = tpl; document.getElementById('pDesc').focus(); }
}

/* ═══════════════════════════════════════════════════════════════
   TAGS
═══════════════════════════════════════════════════════════════ */
function toggleTag(tag, el) {
  if (selTags.has(tag)) { selTags.delete(tag); el.classList.remove('on'); }
  else                  { selTags.add(tag);    el.classList.add('on');    }
  renderSelTags();
}
function addCustomTag() {
  const v = document.getElementById('tagInput').value.trim().toLowerCase();
  if (v) { selTags.add(v); document.getElementById('tagInput').value = ''; renderSelTags(); }
}
function removeTag(t) {
  selTags.delete(t);
  document.querySelectorAll('#sugTagCloud .tpill').forEach(p => {
    if (p.textContent.trim() === t) p.classList.remove('on');
  });
  renderSelTags();
}
function renderSelTags() {
  const w = document.getElementById('selTagCloud');
  if (selTags.size === 0) {
    w.innerHTML = '<span style="color:var(--muted);font-size:.8rem;font-style:italic">Pa gen tag chwazi ankò…</span>';
    document.getElementById('hTags').value = '';
    return;
  }
  w.innerHTML = '';
  selTags.forEach(t => {
    const p = document.createElement('div');
    p.className = 'tpill on';
    p.innerHTML = `${t} <span class="rx" onclick="removeTag('${t}')">×</span>`;
    w.appendChild(p);
  });
  document.getElementById('hTags').value = [...selTags].join(',');
}

/* ═══════════════════════════════════════════════════════════════
   CONDITION
═══════════════════════════════════════════════════════════════ */
function pickCond(c, el) {
  document.querySelectorAll('.cond-chip').forEach(x => x.classList.remove('on'));
  el.classList.add('on');
  selCond = c;
  document.getElementById('hCondition').value = c;
  document.getElementById('condNoteWrap').classList.remove('hidden');
  // Hide manual input if open
  document.getElementById('condManualWrap').style.display = 'none';
}
function openManualCond() {
  const w = document.getElementById('condManualWrap');
  w.style.display = 'flex';
  const inp = document.getElementById('condManualInput');
  inp.value = '';
  inp.focus();
  inp.onkeydown = e => {
    if (e.key === 'Enter') { e.preventDefault(); confirmManualCond(); }
    if (e.key === 'Escape') cancelManualCond();
  };
}
function confirmManualCond() {
  const val = document.getElementById('condManualInput').value.trim();
  if (!val) { document.getElementById('condManualInput').focus(); return; }
  // Add as a new chip and select it
  const chips = document.getElementById('condChips');
  // Check not already there
  let existing = [...chips.querySelectorAll('.cond-chip')].find(d => d.textContent.trim() === val);
  if (!existing) {
    existing = document.createElement('div');
    existing.className = 'cond-chip';
    existing.textContent = val;
    existing.onclick = () => pickCond(val, existing);
    // Insert before the "Lòt…" chip (last)
    chips.insertBefore(existing, chips.lastElementChild);
  }
  pickCond(val, existing);
  document.getElementById('condManualWrap').style.display = 'none';
}
function cancelManualCond() {
  document.getElementById('condManualWrap').style.display = 'none';
}

/* ═══════════════════════════════════════════════════════════════
   VARIANT BUILDER  (same logic as dashboard.php)
═══════════════════════════════════════════════════════════════ */
function buildVariantBtns(types) {
  const hint = document.getElementById('varHint');
  const btns = document.getElementById('varBtns');
  document.getElementById('varContainer').innerHTML = '';

  // Show all types but pre-select the recommended one
  const allTypes = Object.keys(VARIANT_CONFIG);
  const hints = types.map(t => VARIANT_CONFIG[t]?.hint).filter(Boolean);
  if (hints.length) { hint.textContent = '💡 '+hints.join(' · '); hint.classList.remove('hidden'); }
  else hint.classList.add('hidden');

  btns.innerHTML = '';
  allTypes.forEach(vt => {
    const cfg = VARIANT_CONFIG[vt]; if (!cfg) return;
    const btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'vbtn'; btn.textContent = cfg.label;
    if (types.includes(vt)) btn.style.cssText = 'border-color:var(--accent);color:var(--accent);background:var(--accent-lt)';
    btn.onclick = () => addVariantRow(vt);
    btns.appendChild(btn);
  });
}

function addVariantRow(type) {
  const cfg = VARIANT_CONFIG[type]; if (!cfg) return;
  const uid = 'v'+(Date.now()+Math.random()).toString(36).replace('.','');
  const row = document.createElement('div');
  row.className = 'variant-row'; row.dataset.id = uid; row.dataset.type = type;

  const bcolors = {clothing:'#dbeafe|#1e40af',shoes:'#fce7f3|#9d174d',
    electronics:'#f0fdf4|#166534',appliance:'#fef9c3|#854d0e',
    furniture:'#f5f3ff|#5b21b6',machine:'#fff7ed|#9a3412',
    moto:'#fef2f2|#991b1b',color:'#fdf4ff|#7e22ce'};
  const [bg,tc] = (bcolors[type]||'#f1f5f9|#374151').split('|');
  const badge = document.createElement('span');
  badge.className = 'badge-type';
  badge.style.cssText = `background:${bg};color:${tc};`;
  badge.textContent = cfg.label.replace(/^[^\s]+\s/,'').substring(0,3).toUpperCase();
  row.appendChild(badge);

  cfg.fields.forEach(f => {
    if (f.key === 'color') {
      row.appendChild(buildColorPicker(uid, f));
    } else if (f.type === 'select') {
      // Wrapper so we can show/hide a manual input next to the select
      const wrapper = document.createElement('div');
      wrapper.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:6px;flex:1;';
      if (f.w) wrapper.style.flex = '0 0 auto';

      const sel = document.createElement('select');
      sel.className = 'finp'; sel.dataset.key = f.key;
      if (f.w) { sel.style.flex = '0 0 '+f.w; sel.style.minWidth = '80px'; }
      // Options list + "Lòt…" at end
      sel.innerHTML = `<option value="">${f.ph}`
        +(f.opts||[]).map(o=>`<option value="${o}">${o}`).join('')
        +`<option value="__other__">✏️ Lòt…</option>`;

      // Inline manual input (hidden by default)
      const manInp = document.createElement('input');
      manInp.type = 'text'; manInp.placeholder = `Tape ${f.ph.toLowerCase()}…`;
      manInp.style.cssText = 'display:none;padding:7px 11px;border:1.5px solid var(--accent);border-radius:8px;font-size:.84rem;font-family:var(--font-b);outline:none;box-shadow:0 0 0 3px rgba(91,46,245,.1);min-width:100px;flex:1';
      manInp.dataset.key = f.key; // used by saveVariants to override
      manInp.addEventListener('input', () => {
        // Keep a data attribute so saveVariants reads the manual value
        sel.dataset.manualValue = manInp.value.trim();
      });
      manInp.addEventListener('keydown', e => {
        if (e.key === 'Escape') { sel.value = ''; sel.dataset.manualValue=''; manInp.style.display='none'; }
      });

      sel.addEventListener('change', () => {
        if (sel.value === '__other__') {
          manInp.style.display = 'block';
          manInp.value = '';
          sel.dataset.manualValue = '';
          setTimeout(() => manInp.focus(), 50);
        } else {
          manInp.style.display = 'none';
          sel.dataset.manualValue = '';
        }
      });

      wrapper.appendChild(sel);
      wrapper.appendChild(manInp);
      row.appendChild(wrapper);
    } else {
      const inp = document.createElement('input');
      inp.type = f.type; inp.className = 'finp'; inp.dataset.key = f.key; inp.placeholder = f.ph;
      if (f.w) { inp.style.flex = '0 0 '+f.w; inp.style.minWidth = '0'; }
      if (f.min !== undefined) inp.min = f.min;
      if (f.max !== undefined) inp.max = f.max;
      row.appendChild(inp);
    }
  });

  const del = document.createElement('button');
  del.type = 'button'; del.className = 'vdel'; del.innerHTML = '✕';
  del.onclick = () => row.remove(); row.appendChild(del);
  document.getElementById('varContainer').appendChild(row);
}

function buildColorPicker(uid, f) {
  const wrap = document.createElement('div');
  wrap.className = 'cg-container'; wrap.dataset.key = 'color';

  const hidden = document.createElement('input');
  hidden.type = 'hidden'; hidden.dataset.key = 'color'; hidden.name = 'color_'+uid;
  wrap.appendChild(hidden);

  const prev = document.createElement('div');
  prev.className = 'cg-preview';
  prev.innerHTML = `<span class="cg-swatch" id="csw_${uid}"></span>
                    <span class="cg-lbl" id="clbl_${uid}">Chwazi koulè…</span>
                    <span style="margin-left:auto;font-size:.7rem;color:var(--muted)">▼</span>`;
  prev.onclick = () => { const g=document.getElementById('cgrid_'+uid); g.style.display=g.style.display==='flex'?'none':'flex'; };
  wrap.appendChild(prev);

  const grid = document.createElement('div');
  grid.id = 'cgrid_'+uid; grid.className = 'cg-grid';
  (f.opts||Object.keys(COLOR_HEX)).forEach(clr => {
    const hex = COLOR_HEX[clr]||'#888';
    const cb = document.createElement('button');
    cb.type = 'button';
    cb.style.cssText = `display:inline-flex;align-items:center;gap:5px;padding:5px 10px 5px 6px;border-radius:20px;border:2px solid var(--border);background:#fff;cursor:pointer;font-size:.75rem;font-weight:600;color:var(--text);transition:all .15s;white-space:nowrap`;
    cb.innerHTML = `<span style="width:14px;height:14px;border-radius:50%;background:${hex};flex-shrink:0;border:1px solid rgba(0,0,0,.1)"></span>${clr}`;
    cb.onclick = () => {
      hidden.value = clr;
      document.getElementById('csw_'+uid).style.background = hex;
      document.getElementById('clbl_'+uid).textContent = clr;
      document.getElementById('clbl_'+uid).style.color = 'var(--text)';
      document.getElementById('cgrid_'+uid).style.display = 'none';
      prev.style.borderColor = 'var(--accent)';
      grid.querySelectorAll('button').forEach(b => b.style.borderColor='var(--border)');
      cb.style.borderColor = hex; cb.style.background = '#f0f9ff';
    };
    grid.appendChild(cb);
  });
  wrap.appendChild(grid);

  // "Lòt koulè…" button at bottom of color grid
  const otherBtn = document.createElement('div');
  otherBtn.style.cssText = 'width:100%;padding-top:8px;border-top:1px solid var(--border);margin-top:2px';
  const otherRow = document.createElement('div');
  otherRow.style.cssText = 'display:none;align-items:center;gap:6px;';
  otherRow.id = 'cgOther_'+uid;

  const colorInput = document.createElement('input');
  colorInput.type = 'color'; colorInput.value = '#888888';
  colorInput.style.cssText = 'width:32px;height:32px;border:none;border-radius:6px;cursor:pointer;padding:0;background:none';

  const textInput = document.createElement('input');
  textInput.type = 'text'; textInput.placeholder = 'Non koulè a (ex: Violèt Fonse)…';
  textInput.style.cssText = 'flex:1;padding:6px 10px;border:1.5px solid var(--accent);border-radius:8px;font-size:.8rem;font-family:var(--font-b);outline:none;box-shadow:0 0 0 3px rgba(91,46,245,.1)';

  const confirmOther = document.createElement('button');
  confirmOther.type = 'button'; confirmOther.className = 'btn-confirm';
  confirmOther.textContent = '✓';
  confirmOther.onclick = () => {
    const name = textInput.value.trim() || 'Koulè pèsonalize';
    const hex  = colorInput.value;
    hidden.value = name;
    document.getElementById('csw_'+uid).style.background = hex;
    document.getElementById('clbl_'+uid).textContent = name;
    document.getElementById('clbl_'+uid).style.color = 'var(--text)';
    document.getElementById('cgrid_'+uid).style.display = 'none';
    prev.style.borderColor = hex;
    otherRow.style.display = 'none';
  };

  otherRow.appendChild(colorInput);
  otherRow.appendChild(textInput);
  otherRow.appendChild(confirmOther);

  const triggerOther = document.createElement('button');
  triggerOther.type = 'button';
  triggerOther.style.cssText = 'display:flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;border:2px dashed var(--accent);background:var(--accent-lt);cursor:pointer;font-size:.75rem;font-weight:700;color:var(--accent);transition:all .15s;white-space:nowrap';
  triggerOther.innerHTML = '✏️ Lòt koulè…';
  triggerOther.onclick = () => {
    otherRow.style.display = otherRow.style.display === 'flex' ? 'none' : 'flex';
    if (otherRow.style.display === 'flex') setTimeout(() => textInput.focus(), 50);
  };

  otherBtn.appendChild(triggerOther);
  otherBtn.appendChild(otherRow);
  grid.appendChild(otherBtn);

  return wrap;
}

function saveVariants() {
  const rows = document.querySelectorAll('#varContainer .variant-row');
  const arr = [];
  rows.forEach(row => {
    const v = {type: row.dataset.type};
    row.querySelectorAll('input[data-key], select[data-key]').forEach(el => {
      if (el.tagName === 'SELECT') {
        // If "Lòt…" was chosen, use the manual typed value instead
        v[el.dataset.key] = (el.value === '__other__')
          ? (el.dataset.manualValue || '')
          : el.value;
      } else {
        v[el.dataset.key] = el.value;
      }
    });
    const ch = row.querySelector('input[type=hidden][name^="color_"]');
    if (ch) v.color = ch.value;
    if (!v.size)  v.size  = '';
    if (!v.color) v.color = '';
    arr.push(v);
  });
  document.getElementById('variantsJson').value = JSON.stringify(arr);
}

/* ═══════════════════════════════════════════════════════════════
   IMAGE UPLOAD
═══════════════════════════════════════════════════════════════ */
// Kenbe fichye reyèl yo nan yon DataTransfer pou fòm lan ka voye yo
const dt = new DataTransfer();

function onFilePick(inp) {
  [...inp.files].forEach(f => {
    if (uploads.length >= 8) return;
    uploads.push({blobUrl: URL.createObjectURL(f), file: f, position: POS_NAMES[uploads.length]||'ekstra'});
    dt.items.add(f);
  });
  document.getElementById('fileInpMain').files = dt.files;
  renderPrevGrid();
}
function dzDrag(e)  { e.preventDefault(); document.getElementById('dropZone').classList.add('drag'); }
function dzLeave(e) { document.getElementById('dropZone').classList.remove('drag'); }
function dzDrop(e)  {
  e.preventDefault(); document.getElementById('dropZone').classList.remove('drag');
  onFilePick(e.dataTransfer);
}
function removeUpload(i) {
  uploads.splice(i,1);
  uploads.forEach((u,idx) => u.position = POS_NAMES[idx]||'ekstra');
  // Remèt DataTransfer ak fichye ki rete yo
  dt.items.clear();
  uploads.forEach(u => { if (u.file) dt.items.add(u.file); });
  document.getElementById('fileInpMain').files = dt.files;
  renderPrevGrid();
}
function renderPrevGrid() {
  const g = document.getElementById('prevGrid');
  g.innerHTML = '';
  uploads.forEach((u,i) => {
    g.innerHTML += `
      <div class="prev-item">
        <img src="${u.blobUrl}" alt="">
        <button class="rm" onclick="removeUpload(${i})">×</button>
        <div class="pos-lbl">${u.position}</div>
      </div>`;
  });
}
function addUrlImages() {
  const v = document.getElementById('urlInp').value.trim();
  if (!v) return;
  const urls = v.split(',').map(u=>u.trim()).filter(u=>u.startsWith('http'));
  urls.forEach(u => {
    if (uploads.length < 8) uploads.push({blobUrl:u, file:null, position:POS_NAMES[uploads.length]||'ekstra'});
  });
  renderPrevGrid();
  // Mete image_mode = 'both' pou sipòte foto lokal + URL ansanm
  document.getElementById('hImgMode').value = 'both';
  // Akimile URL yo (pa ranplase — ajoute sou sa ki deja la)
  let hi = document.getElementById('hidUrlInput');
  if (!hi) { hi=document.createElement('input');hi.type='hidden';hi.name='image_url';hi.id='hidUrlInput';document.getElementById('apForm').appendChild(hi); }
  const existing = hi.value ? hi.value.split(',') : [];
  hi.value = [...existing, ...urls].filter(Boolean).join(',');
  document.getElementById('urlInp').value = '';
}

/* ═══════════════════════════════════════════════════════════════
   PRICE PREVIEW
═══════════════════════════════════════════════════════════════ */
function refreshPrice() {
  const pr = parseFloat(document.getElementById('pPrice').value)||0;
  const cp = parseFloat(document.getElementById('pCompare').value)||0;
  document.getElementById('pMain').textContent = pr>0 ? 'HTG '+pr.toLocaleString('fr-HT') : '—';
  const cw = document.getElementById('pCrossWrap');
  if (cp > pr && pr > 0) {
    cw.classList.remove('hidden');
    document.getElementById('pCross').textContent = 'HTG '+cp.toLocaleString('fr-HT');
    document.getElementById('pDisc').textContent  = '−'+Math.round((1-pr/cp)*100)+'%';
  } else { cw.classList.add('hidden'); }
  refreshSummary();
}

/* ═══════════════════════════════════════════════════════════════
   SUMMARY
═══════════════════════════════════════════════════════════════ */
function refreshSummary() {
  const t  = document.getElementById('pTitle').value   || '—';
  const pr = document.getElementById('pPrice').value;
  const st = document.getElementById('pStock').value;
  const p  = selCatId ? PHP_PRESETS[selCatId] : null;

  document.getElementById('sumTitle').textContent = t;
  document.getElementById('sumCat').textContent   = p ? (p.icon+' '+p.label) : '—';
  document.getElementById('sumPrice').textContent = pr ? 'HTG '+parseFloat(pr).toLocaleString('fr-HT') : '—';
  document.getElementById('sumStock').textContent = st ? st+' inite' : '—';
  document.getElementById('sumCond').textContent  = selCond || 'Pa spesifye';

  if (uploads.length > 0) {
    const img = document.getElementById('sumImg');
    img.src = uploads[0].blobUrl; img.style.display = 'block';
  }
}
function refreshSum() { refreshSummary(); }

/* ═══════════════════════════════════════════════════════════════
   SUBMIT PREP
═══════════════════════════════════════════════════════════════ */
function prepareSubmit() {
  document.getElementById('hTags').value = [...selTags].join(',');
  saveVariants();
  saveSpecs();
  // Inject image_positions
  uploads.forEach((u,i) => {
    const inp = document.createElement('input');
    inp.type='hidden'; inp.name='image_positions[]'; inp.value=u.position;
    document.getElementById('apForm').appendChild(inp);
  });
}

/* Init */
document.addEventListener('DOMContentLoaded', () => {
  renderSelTags();
});

/* ── SPÉSIFIKASYON TEKNIK ─────────────────────────────────────────── */
const SPEC_PRESETS_PC = [
  {key:'Couleur',      value:''},
  {key:'Processeur',   value:''},
  {key:'Génération',   value:''},
  {key:'RAM',          value:''},
  {key:'Capacité SSD', value:''},
  {key:'Écran',        value:''},
  {key:'Système',      value:''},
];

function addSpecRow(key='', value='') {
  const list = document.getElementById('specsList');
  const row  = document.createElement('div');
  row.style.cssText = 'display:flex;gap:8px;align-items:center';
  row.innerHTML = `
    <input type="text" placeholder="Clé (ex: RAM)" value="${escHtml(key)}"
      style="flex:1;background:var(--surface2);border:1.5px solid var(--border);color:var(--fg);
             border-radius:8px;padding:8px 12px;font-size:.84rem;font-family:var(--font-b);outline:none"
      class="spec-key" onfocus="this.style.borderColor='var(--accent)'" onblur="this.style.borderColor='var(--border)'">
    <input type="text" placeholder="Valeur (ex: 16 Go)" value="${escHtml(value)}"
      style="flex:2;background:var(--surface2);border:1.5px solid var(--border);color:var(--fg);
             border-radius:8px;padding:8px 12px;font-size:.84rem;font-family:var(--font-b);outline:none"
      class="spec-val" onfocus="this.style.borderColor='var(--accent)'" onblur="this.style.borderColor='var(--border)'">
    <button type="button" onclick="this.parentElement.remove()"
      style="width:32px;height:32px;background:rgba(228,74,74,.12);border:1px solid rgba(228,74,74,.3);
             color:#e44a4a;border-radius:8px;cursor:pointer;font-size:1rem;flex-shrink:0">×</button>
  `;
  list.appendChild(row);
}

function addPresetSpecs() {
  SPEC_PRESETS_PC.forEach(s => addSpecRow(s.key, s.value));
}

function saveSpecs() {
  const rows = document.querySelectorAll('#specsList > div');
  const specs = [];
  rows.forEach(r => {
    const k = r.querySelector('.spec-key')?.value?.trim();
    const v = r.querySelector('.spec-val')?.value?.trim();
    if (k && v) specs.push({key:k, value:v});
  });
  document.getElementById('specsJson').value = JSON.stringify(specs);
}

function escHtml(s) {
  return s.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
</script>
</body>
</html>