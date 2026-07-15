<!DOCTYPE html>
<html lang="<?= currentLang() ?>" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="google" content="notranslate">
    <title><?= $pageTitle ?? SITE_NAME ?></title>
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/responsive-fix.css">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"></noscript>
    <?= themeStyleTag() /* --hs-brand-dark / --hs-brand-light / --hs-brand-grad — itilize nan dashboard vandè a, chanje nan admin/frontend/pages/appearance.php */ ?>
<style>
.amazon-cat-bar{background:#1a2433;border-bottom:1px solid rgba(255,255,255,.08)}
.amazon-cat-inner{max-width:1300px;margin:0 auto;padding:0 16px;display:flex;overflow-x:auto;scrollbar-width:none;gap:0}
.amazon-cat-inner::-webkit-scrollbar{display:none}
.amazon-cat-link{flex-shrink:0;padding:9px 14px;font-size:.82rem;font-weight:500;color:#d1d9e3;white-space:nowrap;transition:all .15s;border-bottom:2px solid transparent}
.amazon-cat-link:hover{background:rgba(255,255,255,.06);color:#fff;border-bottom-color:var(--gold)}
.amazon-cat-seller{color:var(--gold)!important;font-weight:700}
.amazon-cat-seller:hover{border-bottom-color:var(--gold)!important}

.lang-btn{background:var(--dark-3);border:1px solid var(--border);border-radius:6px;padding:5px 10px 5px 8px;color:var(--white);cursor:pointer;font-size:.82rem;display:flex;align-items:center;gap:5px;font-family:var(--font-b)}
.lang-btn:hover{border-color:var(--gold)}
.lang-switcher{position:relative}
.lang-dropdown{position:absolute;top:calc(100% + 6px);right:0;background:var(--dark-2);border:1px solid var(--border);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.5);min-width:140px;overflow:hidden;display:none;z-index:9999}
.lang-dropdown.open{display:block}
.lang-option{display:flex;align-items:center;gap:10px;padding:10px 14px;font-size:.85rem;color:var(--gray-lt);transition:all .15s;text-decoration:none}
.lang-option:hover{background:rgba(201,168,76,.07);color:var(--gold)}
.lang-option.active{color:var(--gold);font-weight:700;background:rgba(201,168,76,.05)}
.theme-btn{display:flex;align-items:center;gap:6px;padding:5px 13px;border-radius:8px;border:1.5px solid rgba(255,255,255,.15);background:rgba(255,255,255,.08);color:var(--white);cursor:pointer;font-size:.82rem;font-weight:600;font-family:var(--font-b);transition:all .2s;backdrop-filter:blur(4px)}
.theme-btn:hover{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.25)}
.lang-flag{font-size:1.1rem}

.topbar{background:#0b1523;border-bottom:1px solid rgba(255,255,255,.06);font-size:.78rem;padding:7px 0}
.topbar-inner{max-width:1300px;margin:0 auto;padding:0 16px;display:flex;justify-content:space-between;align-items:center}

.user-menu{position:relative;display:inline-block}
.user-btn{background:transparent;border:1px solid rgba(201,168,76,.35);border-radius:8px;padding:5px 12px 5px 6px;display:flex;align-items:center;gap:8px;cursor:pointer;color:#f5f5f0;font-size:.85rem;font-weight:500;transition:all .22s;white-space:nowrap;font-family:inherit}
.user-btn:hover{border-color:#c9a84c;background:rgba(201,168,76,.06)}
.user-btn-avatar{width:28px;height:28px;border-radius:50%;object-fit:cover;border:2px solid rgba(201,168,76,.6);flex-shrink:0}
.user-initials{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,#c9a84c,#a07830);border:2px solid rgba(201,168,76,.6);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:800;color:#1a1a1a;letter-spacing:.03em;text-transform:uppercase}
.user-initials-lg{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#c9a84c,#a07830);border:2px solid rgba(201,168,76,.6);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:800;color:#1a1a1a;letter-spacing:.03em;text-transform:uppercase}
.user-btn .chev{font-size:.65rem;color:#8a8a8a;transition:transform .2s}
.user-menu.open .user-btn .chev{transform:rotate(180deg)}

.user-dropdown{display:none;position:absolute;top:calc(100% + 8px);right:0;width:220px;background:#1e2533;border:1px solid rgba(255,255,255,.10);border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,.55);z-index:99999;overflow:hidden}
.user-menu.open .user-dropdown{display:block;animation:uddFade .18s ease}
@keyframes uddFade{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}

.ud-info{padding:14px 16px 12px;background:rgba(255,255,255,.04);border-bottom:1px solid rgba(255,255,255,.08)}
.ud-info strong{display:block;font-size:.92rem;font-weight:700;color:#f5f5f0;margin-bottom:2px}
.ud-info small{font-size:.75rem;color:#8a9ab0}

.ud-link{display:flex!important;align-items:center!important;gap:10px!important;padding:11px 16px!important;font-size:.87rem!important;font-weight:500!important;color:#d1d9e3!important;background:transparent!important;border-bottom:1px solid rgba(255,255,255,.06)!important;text-decoration:none!important;transition:all .15s!important;white-space:nowrap!important}
.ud-link:last-child{border-bottom:none!important}
.ud-link:hover{background:rgba(201,168,76,.10)!important;color:#c9a84c!important}
.ud-link i{width:18px;text-align:center;font-size:.85rem;color:#5a6a80;flex-shrink:0}
.ud-link:hover i{color:#c9a84c}
.ud-sep{border:none;border-top:1px solid rgba(255,255,255,.08);margin:0}
.ud-logout{color:#e05252!important;font-weight:600!important}
.ud-logout:hover{background:rgba(224,82,82,.12)!important;color:#ff6b6b!important}
.ud-logout i{color:#e05252!important}

.hamburger{flex-shrink:0}
.hamburger.open span:nth-child(1){transform:translateY(7px) rotate(45deg)}
.hamburger.open span:nth-child(2){opacity:0}
.hamburger.open span:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
</style>
<!-- PWA -->
<link rel="manifest" href="<?= SITE_URL ?>/manifest.json">
<meta name="theme-color" content="#c9a84c">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="HorizonStore">
<link rel="apple-touch-icon" href="<?= SITE_URL ?>/assets/img/icon-192.png">
<meta name="description" content="Platfòm e-commerce #1 Ayiti — Achte ak vann fasil, an sekirite.">
<meta property="og:site_name" content="HorizonStore">
<meta property="og:image" content="<?= SITE_URL ?>/assets/img/og-default.jpg">
</head>
<body>

<script>
function toggleTheme(){
    var light = document.body.classList.toggle('theme-light');
    localStorage.setItem('hs_theme', light ? 'light' : 'dark');
    _updateThemeBtn(light);
}

function _updateThemeBtn(isLight) {
    var btn = document.getElementById('themeSwitchBtn');
    if (!btn) return;
    btn.innerHTML = isLight
        ? '<i class="fas fa-moon"></i> Nwa'
        : '<i class="fas fa-sun"></i> Klè';
    btn.title = isLight ? 'Pase nan mòd nwa' : 'Pase nan mòd klè';
}

(function(){
    var saved = localStorage.getItem('hs_theme');
    if (saved === 'light') document.body.classList.add('theme-light');
})();

function _hsCloseAll() {
    var um = document.getElementById('userMenu');
    if(um){ um.classList.remove('open'); var umDd = um.querySelector('.user-dropdown'); if(umDd) umDd.classList.remove('open'); }
    var gm = document.getElementById('guestMenu');
    if(gm){ gm.classList.remove('open'); var gmDd = gm.querySelector('.user-dropdown'); if(gmDd) gmDd.classList.remove('open'); }
    var ld = document.getElementById('langDropdown');
    if(ld) ld.classList.remove('open');
    var lc = document.getElementById('langChevron');
    if(lc) lc.style.transform = '';
    var np = document.getElementById('navNotifPanel');
    if(np) np.style.display = 'none';
    var mm = document.getElementById('navMobileLinks');
    if(mm) mm.classList.remove('open');
    var hb = document.getElementById('hamburgerBtn');
    if(hb){ hb.classList.remove('open'); hb.setAttribute('aria-expanded','false'); }
}

function toggleMobileMenu(e) {
    if(e){ e.preventDefault(); e.stopPropagation(); }
    var menu = document.getElementById('navMobileLinks');
    var btn  = document.getElementById('hamburgerBtn');
    if(!menu) return;
    var wasOpen = menu.classList.contains('open');
    _hsCloseAll();
    if(!wasOpen){ menu.classList.add('open'); if(btn){ btn.classList.add('open'); btn.setAttribute('aria-expanded','true'); } }
}

function toggleUserMenu(e) {
    if(e){ e.preventDefault(); e.stopPropagation(); }
    var menu = document.getElementById('userMenu');
    if(!menu) return;
    var wasOpen = menu.classList.contains('open');
    _hsCloseAll();
    if(!wasOpen) menu.classList.add('open');
}

function toggleGuestMenu(e) {
    if(e){ e.preventDefault(); e.stopPropagation(); }
    var menu = document.getElementById('guestMenu');
    if(!menu) return;
    var wasOpen = menu.classList.contains('open');
    _hsCloseAll();
    if(!wasOpen) menu.classList.add('open');
}

function toggleLangMenu(e) {
    if(e){ e.preventDefault(); e.stopPropagation(); }
    var dd = document.getElementById('langDropdown');
    var ch = document.getElementById('langChevron');
    if(!dd) return;
    var wasOpen = dd.classList.contains('open');
    _hsCloseAll();
    if(!wasOpen){ dd.classList.add('open'); if(ch) ch.style.transform = 'rotate(180deg)'; }
}

function toggleNotifPanel(e) {
    if(e){ e.preventDefault(); e.stopPropagation(); }
    var np = document.getElementById('navNotifPanel');
    if(!np) return;
    var wasOpen = np.style.display === 'block';
    _hsCloseAll();
    if(!wasOpen) np.style.display = 'block';
}

(function() {
    function _bindOutsideClick() {
        document.addEventListener('click', function(e) {
            var um = document.getElementById('userMenu');
            var gm = document.getElementById('guestMenu');
            var ls = document.getElementById('langSwitcher');
            var nb = document.getElementById('notifToggleBtn');
            var np = document.getElementById('navNotifPanel');
            var mm = document.getElementById('navMobileLinks');
            var hb = document.getElementById('hamburgerBtn');
            var inUM = um && um.contains(e.target);
            var inGM = gm && gm.contains(e.target);
            var inLS = ls && ls.contains(e.target);
            var inNP = (nb && nb.contains(e.target)) || (np && np.contains(e.target));
            var inMM = (mm && mm.contains(e.target)) || (hb && hb.contains(e.target));
            if(!inUM && !inGM && !inLS && !inNP && !inMM) _hsCloseAll();
        });
        document.addEventListener('keydown', function(e){ if(e.key === 'Escape') _hsCloseAll(); });
    }
    if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', _bindOutsideClick);
    else _bindOutsideClick();
})();

(function(){
    function _syncThemeBtn() { _updateThemeBtn(document.body.classList.contains('theme-light')); }
    if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', _syncThemeBtn);
    else _syncThemeBtn();
})();

window._siteUrl = '<?= SITE_URL ?>';
window._csrf    = '<?= csrfToken() ?>';

// ── Tradiksyon JS pou notifikasyon ──
const _HS_LANG = {
    lang: '<?= currentLang() ?>',
    no_notifications: '<?= t("no_notifications") ?>',
    confirm_delete_all: '<?= t("confirm_delete_all_notif") ?>',
    // Tablo tradiksyon pou kontni notifikasyon ki sove an Kreyòl nan BD
    map: {
        // Eta kòmann
        'Estatè kòmann ou:': { en:'Order status:', fr:'Statut commande:', es:'Estado pedido:' },
        'Kòmand': { en:'Order', fr:'Commande', es:'Pedido' },
        'Livre': { en:'Delivered', fr:'Livré', es:'Entregado' },
        'An Atant': { en:'Pending', fr:'En attente', es:'Pendiente' },
        'Ap Prepare': { en:'Preparing', fr:'En préparation', es:'Preparando' },
        'An Wout': { en:'On the way', fr:'En route', es:'En camino' },
        'Anile': { en:'Cancelled', fr:'Annulé', es:'Cancelado' },
        'Retounen': { en:'Returned', fr:'Retourné', es:'Devuelto' },
        // Lòt mesaj
        'Ou Merite Yon Koupon': { en:'You earned a coupon', fr:'Vous avez gagné un coupon', es:'Ganaste un cupón' },
        'Koupon': { en:'Coupon', fr:'Coupon', es:'Cupón' },
        'Valid': { en:'Valid', fr:'Valide', es:'Válido' },
        'jou': { en:'days', fr:'jours', es:'días' },
        'Kont ou bloke': { en:'Account suspended', fr:'Compte suspendu', es:'Cuenta suspendida' },
        'Kont ou aktif ankò': { en:'Account reactivated', fr:'Compte réactivé', es:'Cuenta reactivada' },
        'Boutik ou apwouve': { en:'Store approved', fr:'Boutique approuvée', es:'Tienda aprobada' },
        'Boutik ou bloke': { en:'Store suspended', fr:'Boutique suspendue', es:'Tienda suspendida' },
        'Retrait Apwouve': { en:'Withdrawal Approved', fr:'Retrait Approuvé', es:'Retiro Aprobado' },
        'Retrait Rejte': { en:'Withdrawal Rejected', fr:'Retrait Rejeté', es:'Retiro Rechazado' },
        'Kredi Pòtfèy': { en:'Wallet Credit', fr:'Crédit Portefeuille', es:'Crédito Billetera' },
        'mwen ap jere sa': { en:'handling this', fr:'je gère ça', es:'lo estoy gestionando' },
        'Modpas ou chanje': { en:'Password changed', fr:'Mot de passe modifié', es:'Contraseña cambiada' },
        'Admin renitialize modpas ou': { en:'Admin reset your password', fr:"L'admin a réinitialisé votre mot de passe", es:'El admin restableció tu contraseña' },
        'Konekte ak nouvo modpas la': { en:'Log in with your new password', fr:'Connectez-vous avec le nouveau mot de passe', es:'Inicia sesión con tu nueva contraseña' },
        'Rezon': { en:'Reason', fr:'Raison', es:'Razón' },
        'Ou ka itilize HorizonStore ankò': { en:'You can use HorizonStore again', fr:'Vous pouvez utiliser HorizonStore à nouveau', es:'Puedes usar HorizonStore de nuevo' },
        'Kòmanse vann kounye a': { en:'Start selling now', fr:'Commencez à vendre maintenant', es:'Empieza a vender ahora' },
        'aktif': { en:'active', fr:'actif', es:'activo' },
    }
};

function _translateNotifText(text) {
    if (!text || _HS_LANG.lang === 'ht') return text;
    let result = text;
    for (const [ht, translations] of Object.entries(_HS_LANG.map)) {
        const tr = translations[_HS_LANG.lang];
        if (tr && result.includes(ht)) {
            result = result.split(ht).join(tr);
        }
    }
    return result;
}

// ══════════════════════════════════════════════════════════════
// 💱 SISTÈM DEVISE GLOBAL
// ══════════════════════════════════════════════════════════════
window.HS_CURRENCY = (function(){
    const RATES   = { HTG:1, USD:0.0075, EUR:0.0069, CAD:0.0103, MXN:0.127 };
    const SYMBOLS = { HTG:'G', USD:'$', EUR:'€', CAD:'CA$', MXN:'MX$' };
    const FLAGS   = { HTG:'🇭🇹', USD:'🇺🇸', EUR:'🇪🇺', CAD:'🇨🇦', MXN:'🇲🇽' };
    let current = localStorage.getItem('hs_currency') || 'HTG';

    function fmt(amount, code) {
        const val = amount * RATES[code];
        const sym = SYMBOLS[code] || code;
        if(code === 'HTG') return sym + ' ' + val.toLocaleString('fr-HT', {minimumFractionDigits:2, maximumFractionDigits:2});
        if(val >= 1000)    return sym + ' ' + val.toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
        return sym + ' ' + val.toFixed(2);
    }

    function applyAll() {
        document.querySelectorAll('[data-htg]').forEach(el => {
            const htg = parseFloat(el.dataset.htg);
            if(isNaN(htg)) return;
            const newText = fmt(htg, current);
            if(el.textContent !== newText) el.textContent = newText;
        });
        const flagEl = document.getElementById('currFlag');
        const codeEl = document.getElementById('currCode');
        if(flagEl && flagEl.textContent !== (FLAGS[current] || '💱')) flagEl.textContent = FLAGS[current] || '💱';
        if(codeEl && codeEl.textContent !== current) codeEl.textContent = current;
        document.querySelectorAll('.curr-opt').forEach(b => {
            const isActive = b.dataset.code === current;
            b.style.fontWeight = isActive ? '800' : '';
            b.style.background = isActive ? 'rgba(201,168,76,.12)' : '';
            const spanEl = b.querySelector('span:first-child');
            if(spanEl) spanEl.textContent = isActive ? '✓ ' + FLAGS[current] : FLAGS[b.dataset.code] || '🌍';
        });
    }

    function tryFetchRates() {
        fetch('https://open.er-api.com/v6/latest/HTG')
            .then(r => r.json())
            .then(d => {
                if(d && d.rates){
                    RATES.USD = d.rates.USD || RATES.USD;
                    RATES.EUR = d.rates.EUR || RATES.EUR;
                    RATES.CAD = d.rates.CAD || RATES.CAD;
                    RATES.MXN = d.rates.MXN || RATES.MXN;
                    sessionStorage.setItem('hs_rates', JSON.stringify({ USD:RATES.USD, EUR:RATES.EUR, CAD:RATES.CAD, MXN:RATES.MXN, ts:Date.now() }));
                    applyAll();
                }
            }).catch(() => {});
    }

    try {
        const cached = JSON.parse(sessionStorage.getItem('hs_rates') || '{}');
        if(cached.ts && Date.now() - cached.ts < 21600000){
            if(cached.USD) RATES.USD = cached.USD;
            if(cached.EUR) RATES.EUR = cached.EUR;
            if(cached.CAD) RATES.CAD = cached.CAD;
            if(cached.MXN) RATES.MXN = cached.MXN;
        } else {
            window.addEventListener('load', () => setTimeout(tryFetchRates, 1500), {once:true});
        }
    } catch(e) { window.addEventListener('load', () => setTimeout(tryFetchRates, 1500), {once:true}); }

    function init() { applyAll(); setInterval(applyAll, 3000); }
    if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    return {
        set: function(code, flag, sym){ current = code; localStorage.setItem('hs_currency', code); applyAll(); },
        fmt: fmt,
        getCurrent: () => current,
    };
})();

function setCurrency(code, flag, sym) {
    window.HS_CURRENCY.set(code, flag, sym);
    document.getElementById('currDropdown').style.display = 'none';
}

function toggleCurrMenu(e) {
    e && e.stopPropagation();
    const dd = document.getElementById('currDropdown');
    const ch = document.getElementById('currChevron');
    const isOpen = dd.style.display !== 'none';
    document.querySelectorAll('.lang-dropdown').forEach(d => d.classList.remove('open'));
    dd.style.display = isOpen ? 'none' : 'block';
    if(ch) ch.style.transform = isOpen ? '' : 'rotate(180deg)';
}

document.addEventListener('click', function(e) {
    const sw = document.getElementById('currSwitcher');
    if(sw && !sw.contains(e.target)){
        const dd = document.getElementById('currDropdown');
        const ch = document.getElementById('currChevron');
        if(dd) dd.style.display = 'none';
        if(ch) ch.style.transform = '';
    }
});
</script>

<!-- TOPBAR -->
<div class="topbar">
    <div class="topbar-inner">
        <div style="display:flex;align-items:center;gap:16px;color:var(--gray)">
            <span>🚚 <strong style="color:var(--gold)"><?= t('national_delivery') ?></strong></span>
            <span>|</span>
            <span>🔒 <strong style="color:var(--gold)"><?= t('secure_payment') ?></strong></span>
            <span>|</span>
            <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" style="color:var(--gold);font-weight:600">💼 <?= t('free_seller') ?></a>
        </div>
        <div style="display:flex;align-items:center;gap:10px">
            <button id="themeSwitchBtn" class="theme-btn" onclick="toggleTheme()" title="Chanje thèm">
                <i class="fas fa-sun"></i> Klè
            </button>
        </div>
    </div>
</div>

<?php $flash = getFlash(); if ($flash): ?>
<div id="flashToast" class="flash-toast flash-toast-<?= $flash['type'] ?>">
  <div class="flash-toast-inner">
    <span class="flash-toast-icon">
      <?php if($flash['type']==='success'): ?>✅
      <?php elseif($flash['type']==='error'): ?>❌
      <?php elseif($flash['type']==='info'): ?>ℹ️
      <?php else: ?>📢<?php endif; ?>
    </span>
    <span class="flash-toast-msg"><?= htmlspecialchars($flash['msg']) ?></span>
    <button class="flash-toast-close" onclick="document.getElementById('flashToast').remove()">✕</button>
  </div>
  <div class="flash-toast-bar" id="flashToastBar"></div>
</div>
<style>
.flash-toast{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%) scale(1);z-index:999999;min-width:320px;max-width:500px;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.55),0 0 0 1px rgba(255,255,255,.06);overflow:hidden;animation:toastPop .25s cubic-bezier(.34,1.56,.64,1) both;backdrop-filter:blur(10px)}
.flash-toast-success{background:rgba(20,50,35,.95);border:1.5px solid rgba(76,175,125,.5)}
.flash-toast-error{background:rgba(50,15,15,.95);border:1.5px solid rgba(224,82,82,.5)}
.flash-toast-info{background:rgba(30,25,10,.95);border:1.5px solid rgba(201,168,76,.4)}
.flash-toast-warning{background:rgba(50,30,5,.95);border:1.5px solid rgba(251,191,36,.4)}
.flash-toast-inner{display:flex;align-items:center;gap:12px;padding:18px 20px 14px}
.flash-toast-icon{font-size:1.4rem;flex-shrink:0}
.flash-toast-msg{flex:1;font-size:.9rem;font-weight:600;color:#f1f5f9;line-height:1.4}
.flash-toast-close{background:none;border:none;color:#94a3b8;cursor:pointer;font-size:.9rem;padding:2px 4px;flex-shrink:0;border-radius:4px;transition:color .15s}
.flash-toast-close:hover{color:#f1f5f9}
.flash-toast-bar{height:3px;background:rgba(255,255,255,.15);animation:toastProgress 4s linear forwards;transform-origin:left}
.flash-toast-success .flash-toast-bar{background:rgba(76,175,125,.7)}
.flash-toast-error .flash-toast-bar{background:rgba(224,82,82,.7)}
.flash-toast-info .flash-toast-bar{background:rgba(201,168,76,.6)}
@keyframes toastPop{0%{opacity:0;transform:translate(-50%,-50%) scale(.85)}100%{opacity:1;transform:translate(-50%,-50%) scale(1)}}
@keyframes toastProgress{from{transform:scaleX(1)}to{transform:scaleX(0)}}
</style>
<script>
(function(){
    var t = document.getElementById('flashToast');
    if(!t) return;
    setTimeout(function(){
        if(t && t.parentNode){
            t.style.transition = 'opacity .35s, transform .35s';
            t.style.opacity = '0';
            t.style.transform = 'translate(-50%,-50%) scale(.9)';
            setTimeout(function(){ if(t.parentNode) t.remove(); }, 350);
        }
    }, 4000);
    document.addEventListener('click', function handler(e){
        if(t && !t.contains(e.target)){ t.remove(); document.removeEventListener('click', handler); }
    });
})();
</script>
<?php endif; ?>

<!-- NAVBAR -->
<nav class="navbar">
    <div class="nav-container">

        <button type="button" class="hamburger" id="hamburgerBtn" onclick="toggleMobileMenu(event)" aria-label="Meni" aria-expanded="false" aria-controls="navMobileLinks">
            <span></span><span></span><span></span>
        </button>

        <a href="<?= SITE_URL ?>" class="nav-logo">
            <span class="logo-icon">🛍️</span>
            <span>Horizon<strong>Store</strong></span>
        </a>

        <form class="nav-search" action="<?= SITE_URL ?>/frontend/pages/products.php" method="GET">
            <input class="search-input" type="text" name="q"
                placeholder="<?= t('search_placeholder') ?>"
                value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
            <button class="search-btn" type="submit"><i class="fas fa-search"></i></button>
        </form>

        <div class="nav-actions">

            <!-- 💱 Devise Switcher -->
            <div class="curr-switcher" id="currSwitcher" style="position:relative">
                <button class="lang-btn" type="button" onclick="toggleCurrMenu(event)" title="Chanje Devise"
                    style="gap:6px;padding:3px 8px;align-items:center;display:flex;background:transparent;border:none">
                    <span id="currFlag" style="font-size:1.2rem">🇭🇹</span>
                    <i class="fas fa-chevron-down" id="currChevron" style="font-size:.6rem;opacity:.7;color:var(--gold)"></i>
                </button>
                <div id="currDropdown" style="display:none;position:absolute;top:calc(100% + 8px);right:0;
                     background:var(--white);border:1px solid var(--border);border-radius:12px;
                     box-shadow:0 8px 32px rgba(0,0,0,.15);min-width:180px;z-index:9999;overflow:hidden">
                    <div style="padding:10px 14px 6px;font-size:.68rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.08em">Chwazi Devise</div>
                    <?php
                    $devises = [
                        'HTG' => ['flag'=>'🇭🇹','name'=>'Goud Ayisyen',  'symbol'=>'G'],
                        'USD' => ['flag'=>'🇺🇸','name'=>'Dollar Ameriken','symbol'=>'$'],
                        'EUR' => ['flag'=>'🇪🇺','name'=>'Euro',           'symbol'=>'€'],
                        'CAD' => ['flag'=>'🇨🇦','name'=>'Dollar Kanadyen','symbol'=>'CA$'],
                        'MXN' => ['flag'=>'🇲🇽','name'=>'Peso Meksiken',  'symbol'=>'MX$'],
                    ];
                    foreach($devises as $code => $d): ?>
                    <button type="button" onclick="setCurrency('<?=$code?>','<?=$d['flag']?>','<?=$d['symbol']?>')"
                        class="curr-opt" data-code="<?=$code?>"
                        style="display:flex;align-items:center;gap:10px;width:100%;padding:9px 14px;background:transparent;border:none;cursor:pointer;font-size:.84rem;color:var(--text);text-align:left;transition:background .15s"
                        onmouseover="this.style.background='rgba(201,168,76,.08)'" onmouseout="this.style.background='transparent'">
                        <span style="font-size:1.1rem"><?=$d['flag']?></span>
                        <span style="font-weight:700;min-width:36px;color:var(--gold)"><?=$code?></span>
                        <span style="color:var(--gray);font-size:.78rem"><?=$d['name']?></span>
                    </button>
                    <?php endforeach; ?>
                    <div style="padding:8px 14px;font-size:.65rem;color:var(--gray);border-top:1px solid var(--border);margin-top:4px">
                        ⚡ Taux otomatik (BNH/BRH)
                    </div>
                </div>
            </div>

            <!-- Lang -->
            <div class="lang-switcher" id="langSwitcher">
                <button class="lang-btn" type="button" onclick="toggleLangMenu(event)" translate="no">
                    <?php
                    $langs = [
                        'ht' => ['flag'=>'🇭🇹','short'=>'HT','name'=>'Kreyòl'],
                        'en' => ['flag'=>'🇺🇸','short'=>'EN','name'=>'English'],
                        'fr' => ['flag'=>'🇫🇷','short'=>'FR','name'=>'Français'],
                        'es' => ['flag'=>'🇪🇸','short'=>'ES','name'=>'Español'],
                    ];
                    $cur = currentLang();
                    echo $langs[$cur]['flag'].' '.$langs[$cur]['short'];
                    ?>
                    <i class="fas fa-chevron-down" id="langChevron"></i>
                </button>
                <div class="lang-dropdown" id="langDropdown">
                    <?php
                    $baseUrl = strtok($_SERVER['REQUEST_URI'],'?');
                    $params = $_GET;
                    foreach($langs as $code => $info):
                        $params['lang'] = $code;
                        $langUrl = $baseUrl.'?'.http_build_query($params);
                    ?>
                    <a href="<?= htmlspecialchars($langUrl) ?>" class="lang-option <?= $cur===$code?'active':'' ?>" translate="no">
                        <span class="lang-flag" translate="no"><?= $info['flag'] ?></span>
                        <span translate="no"><?= $info['name'] ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Cart -->
            <a href="<?= SITE_URL ?>/frontend/pages/cart.php" class="nav-icon-btn" title="Panye">
                <i class="fas fa-shopping-cart"></i>
                <?php $cartCount = getCartCount(); if($cartCount > 0): ?>
                <span class="nav-badge"><?= $cartCount ?></span>
                <?php endif; ?>
            </a>

            <?php if(isLoggedIn()):
                $navUser = currentUser();
                $navUnread = ($navUser && function_exists('getUnreadNotifications')) ? getUnreadNotifications($navUser['id'] ?? '') : [];
                $navUnreadCount = is_array($navUnread) ? count($navUnread) : (int)$navUnread;
            ?>

            <!-- Wishlist -->
            <a href="<?= SITE_URL ?>/frontend/pages/wishlist.php" class="nav-icon-btn" title="Wishlist">
                <i class="fas fa-heart"></i>
            </a>

            <!-- Notif -->
            <div style="position:relative">
                <button class="nav-icon-btn" id="notifToggleBtn" onclick="toggleNotifPanel(event)" title="Notifikasyon">
                    <i class="fas fa-bell"></i>
                    <?php if($navUnreadCount > 0): ?>
                    <span class="nav-badge"><?= $navUnreadCount ?></span>
                    <?php endif; ?>
                </button>
                <div id="navNotifPanel" style="display:none;position:absolute;top:48px;right:0;
                     background:var(--white);border:1px solid var(--border);border-radius:12px;
                     box-shadow:0 8px 32px rgba(0,0,0,.3);width:300px;z-index:99999;max-height:380px;overflow-y:auto">
                    <div style="padding:12px 14px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between">
                        <span style="font-weight:700;font-size:.9rem">🔔 <?= t('notifications') ?></span>
                        <?php if(!empty($navUnread)): ?>
                        <button onclick="deleteAllNotifs(event)" style="font-size:.72rem;background:rgba(228,74,74,.12);border:1px solid rgba(228,74,74,.3);color:#e44a4a;padding:3px 9px;border-radius:6px;cursor:pointer;transition:all .15s" onmouseover="this.style.background='rgba(228,74,74,.22)'" onmouseout="this.style.background='rgba(228,74,74,.12)'"><?= t('delete_all_notif') ?></button>
                        <?php endif; ?>
                    </div>
                    <?php if(empty($navUnread)): ?>
                    <p style="padding:20px;text-align:center;color:var(--gray);font-size:.85rem"><?= t('no_notifications') ?></p>
                    <?php else: foreach($navUnread as $nn):
                        $nnData = !empty($nn['data']) ? json_decode($nn['data'], true) : [];
                        $nnLink = ($nn['type']==='new_message' && !empty($nnData['message_id']))
                            ? SITE_URL.'/frontend/pages/messages.php?id='.$nnData['message_id']
                            : (!empty($nnData['order_id'])
                                ? SITE_URL.'/customer/frontend/pages/orders.php?id='.$nnData['order_id']
                                : SITE_URL.'/frontend/pages/notifications.php');
                        $nnTitle = translateNotif($nn['title'] ?? '', currentLang());
                        $nnBody  = translateNotif($nn['body']  ?? $nn['message'] ?? '', currentLang());
                    ?>
                    <div id="notif-<?= $nn['id'] ?>" style="display:flex;align-items:flex-start;border-bottom:1px solid var(--border);background:<?= !$nn['is_read']?'rgba(201,168,76,.06)':'transparent' ?>">
                        <a href="<?= $nnLink ?>" style="flex:1;display:block;padding:10px 14px;text-decoration:none;transition:background .15s" onmouseover="this.style.background='rgba(255,255,255,.05)'" onmouseout="this.style.background='transparent'">
                            <div style="font-weight:<?= !$nn['is_read']?'700':'600' ?>;font-size:.85rem;color:<?= !$nn['is_read']?'var(--white)':'var(--gray-lt)' ?>"><?= htmlspecialchars($nnTitle) ?></div>
                            <div style="font-size:.78rem;color:var(--gray);margin-top:2px"><?= htmlspecialchars(substr($nnBody,0,80)) ?></div>
                            <div style="font-size:.72rem;color:var(--gray);margin-top:4px"><?= date('d/m H:i',strtotime($nn['created_at'])) ?></div>
                        </a>
                        <button onclick="deleteNotif(event,'<?= $nn['id'] ?>')" title="<?= t('delete') ?>" style="padding:8px 10px;background:none;border:none;color:var(--gray);cursor:pointer;font-size:.85rem;flex-shrink:0;transition:color .15s;align-self:center" onmouseover="this.style.color='#e44a4a'" onmouseout="this.style.color='var(--gray)'">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <?php endforeach; endif; ?>
                    <div style="padding:10px 14px;text-align:center;border-top:1px solid var(--border)">
                        <a href="<?= SITE_URL ?>/frontend/pages/notifications.php" style="font-size:.82rem;color:var(--primary)"><?= t('see_all') ?> →</a>
                    </div>
                </div>
            </div>

            <?php endif; ?>

            <!-- USER MENU -->
            <?php $user = currentUser(); if($user):
                $nameParts = explode(' ', trim($user['name'] ?? 'U'));
                $init1 = mb_strtoupper(mb_substr($nameParts[0], 0, 1));
                $init2 = isset($nameParts[1]) ? mb_strtoupper(mb_substr($nameParts[1], 0, 1)) : '';
            ?>
            <div class="user-menu" id="userMenu">
                <button class="user-btn" type="button" onclick="toggleUserMenu(event)">
                    <?php if(!empty($user['avatar'])): ?>
                        <img src="<?= htmlspecialchars($user['avatar']) ?>" class="user-btn-avatar" alt="avatar">
                    <?php else: ?>
                        <div class="user-initials"><?= $init1 . $init2 ?></div>
                    <?php endif; ?>
                    <span><?= htmlspecialchars(explode(' ', $user['name'] ?? 'User')[0]) ?></span>
                    <i class="fas fa-chevron-down chev"></i>
                </button>

                <div class="user-dropdown">
                    <div class="ud-info" style="display:flex;align-items:center;gap:10px">
                        <?php if(!empty($user['avatar'])): ?>
                            <img src="<?= htmlspecialchars($user['avatar']) ?>" style="width:38px;height:38px;border-radius:50%;object-fit:cover;border:2px solid rgba(201,168,76,.6);flex-shrink:0" alt="avatar">
                        <?php else: ?>
                            <div class="user-initials-lg"><?= $init1 . $init2 ?></div>
                        <?php endif; ?>
                        <div>
                            <strong><?= htmlspecialchars($user['name']) ?></strong>
                            <small><?= htmlspecialchars($user['email']) ?></small>
                        </div>
                    </div>
                    <a href="<?= SITE_URL ?>/customer/frontend/pages/profile.php" class="ud-link"><i class="fas fa-user-edit"></i> <?= t('my_profile') ?></a>
                    <a href="<?= SITE_URL ?>/customer/frontend/pages/dashboard.php" class="ud-link"><i class="fas fa-tachometer-alt"></i> <?= t('my_dashboard') ?></a>
                    <a href="<?= SITE_URL ?>/customer/frontend/pages/orders.php" class="ud-link"><i class="fas fa-box"></i> <?= t('my_orders') ?></a>
                    <a href="<?= SITE_URL ?>/frontend/pages/messages.php" class="ud-link"><i class="fas fa-envelope"></i> <?= t('messages') ?></a>
                    <a href="<?= SITE_URL ?>/frontend/pages/loyalty.php" class="ud-link"><i class="fas fa-ticket-alt"></i> <?= t('my_coupons') ?></a>
                    <a href="<?= SITE_URL ?>/frontend/pages/loyalty.php" class="ud-link"><i class="fas fa-star"></i> Pwen Fidèlite</a>
                    <a href="<?= SITE_URL ?>/frontend/pages/my_reviews.php" class="ud-link"><i class="fas fa-star-half-alt"></i> Review Mwen</a>
                    <a href="<?= SITE_URL ?>/frontend/pages/recently_viewed.php" class="ud-link"><i class="fas fa-history"></i> Wè Dènyèman</a>
                    <a href="<?= SITE_URL ?>/frontend/pages/addresses.php" class="ud-link"><i class="fas fa-map-marker-alt"></i> Adrès Mwen</a>
                    <a href="<?= SITE_URL ?>/frontend/pages/wishlist.php" class="ud-link"><i class="fas fa-heart"></i> <?= t('wishlist') ?></a>
                    <?php if($user['role']==='SELLER' || $user['role']==='ADMIN'): ?>
                    <hr class="ud-sep">
                    <a href="<?= SITE_URL ?>/seller/frontend/pages/dashboard.php" class="ud-link"><i class="fas fa-store"></i> <?= t('seller_dashboard') ?></a>
                    <?php endif; ?>
                    <?php if($user['role']==='ADMIN'): ?>
                    <a href="<?= SITE_URL ?>/admin/frontend/pages/dashboard.php" class="ud-link"><i class="fas fa-cog"></i> <?= t('admin_dashboard_link') ?></a>
                    <?php endif; ?>
                    <hr class="ud-sep">
                    <a href="<?= SITE_URL ?>/backend/auth/logout.php" class="ud-link ud-logout"><i class="fas fa-sign-out-alt"></i> <?= t('logout') ?></a>
                </div>
            </div>

            <?php else: ?>
            <!-- GUEST -->
            <div class="user-menu" id="guestMenu">
                <button class="user-btn" type="button" onclick="toggleGuestMenu(event)">
                    <i class="fas fa-user-circle" style="font-size:1.1rem;color:var(--gold)"></i>
                    <span style="font-size:.83rem"><?= t('signin_register') ?></span>
                    <i class="fas fa-chevron-down chev"></i>
                </button>
                <div class="user-dropdown">
                    <div style="padding:14px 16px 12px;background:rgba(255,255,255,.04);border-bottom:1px solid rgba(255,255,255,.08);text-align:center">
                        <a href="<?= SITE_URL ?>/backend/auth/login.php"
                           style="display:block;width:100%;padding:10px;background:#c9a84c;color:#111;border-radius:6px;font-weight:700;font-size:.88rem;text-decoration:none;margin-bottom:8px;box-sizing:border-box">
                            <i class="fas fa-sign-in-alt"></i> <?= t('guest_connect') ?>
                        </a>
                        <div style="font-size:.75rem;color:#8a9ab0">
                            <?= t('new_customer') ?>
                            <a href="<?= SITE_URL ?>/backend/auth/register.php" style="color:#c9a84c;font-weight:700"><?= t('start_here') ?></a>
                        </div>
                    </div>
                    <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=/customer/frontend/pages/orders.php" class="ud-link"><i class="fas fa-box"></i> <?= t('my_orders') ?></a>
                    <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=/frontend/pages/messages.php" class="ud-link"><i class="fas fa-envelope"></i> <?= t('my_message') ?></a>
                    <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=/customer/frontend/pages/profile.php" class="ud-link"><i class="fas fa-ticket-alt"></i> <?= t('my_coupons') ?></a>
                    <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=/customer/frontend/pages/profile.php" class="ud-link"><i class="fas fa-star"></i> <?= t('my_points') ?></a>
                    <a href="<?= SITE_URL ?>/backend/auth/login.php?redirect=/customer/frontend/pages/orders.php" class="ud-link"><i class="fas fa-history"></i> <?= t('recently_viewed') ?></a>
                    <hr class="ud-sep">
                    <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="ud-link">
                        <i class="fas fa-store" style="color:#c9841a"></i>
                        <span style="color:#c9841a;font-weight:600"><?= t('more_services') ?></span>
                    </a>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>

    <!-- Mobile search bar -->
    <form class="mobile-search-bar" action="<?= SITE_URL ?>/frontend/pages/products.php" method="GET">
        <input type="text" name="q"
            placeholder="<?= t('search_placeholder') ?>"
            value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
        <button type="submit"><i class="fas fa-search"></i></button>
    </form>

    <!-- CATEGORY BAR -->
    <div class="amazon-cat-bar">
        <div class="amazon-cat-inner">
            <?php
            $catNav = function(){
                try { $db = getDB(); return $db->query("SELECT id,name,name_ht,name_en,name_fr,name_es,icon FROM categories WHERE parent_id IS NULL ORDER BY sort_order LIMIT 10")->fetchAll(); }
                catch(Exception $e){ return []; }
            };
            $navCats = $catNav();
            ?>
            <a href="<?= SITE_URL ?>/frontend/pages/products.php" class="amazon-cat-link"><i class="fas fa-th"></i> Tout</a>
            <?php foreach($navCats as $nc): ?>
            <a href="<?= SITE_URL ?>/frontend/pages/products.php?category=<?= $nc['id'] ?>" class="amazon-cat-link">
                <?= htmlspecialchars($nc['icon']??'') ?> <?= htmlspecialchars(getCategoryName($nc)) ?>
            </a>
            <?php endforeach; ?>
            <a href="<?= SITE_URL ?>/frontend/pages/products.php?flash=1" class="amazon-cat-link" style="color:#ff6b35;font-weight:700">⚡ Flash Sale</a>
            <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php" class="amazon-cat-link amazon-cat-seller"><i class="fas fa-store"></i> Vin Vandè</a>
            <a href="<?= SITE_URL ?>/frontend/pages/about.php" class="amazon-cat-link">Ki Nou Ye</a>
            <a href="<?= SITE_URL ?>/frontend/pages/faq.php" class="amazon-cat-link">FAQ</a>
        </div>
    </div>

    <div class="nav-mobile-links" id="navMobileLinks">
        <a href="<?= SITE_URL ?>"><i class="fas fa-home"></i> <?= t('home') ?></a>
        <a href="<?= SITE_URL ?>/frontend/pages/products.php"><i class="fas fa-th"></i> <?= t('shop') ?></a>
        <a href="<?= SITE_URL ?>/seller/frontend/pages/application.php"><i class="fas fa-store"></i> <?= t('become_seller') ?></a>
    </div>
</nav>

<script>
const _NOTIF_API = '<?= defined("SITE_URL") ? SITE_URL : "" ?>/backend/api/notifications.php';

function deleteNotif(e, id) {
    e.preventDefault(); e.stopPropagation();
    const el = document.getElementById('notif-' + id);
    if(el){ el.style.opacity = '0.4'; el.style.pointerEvents = 'none'; }
    fetch(_NOTIF_API, {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'action=delete&id=' + encodeURIComponent(id)
    })
    .then(r => r.json())
    .then(d => {
        if(d.success && el){
            el.style.transition = 'all .2s';
            el.style.maxHeight = el.offsetHeight + 'px';
            setTimeout(() => { el.style.maxHeight='0'; el.style.overflow='hidden'; el.style.padding='0'; el.style.margin='0'; }, 10);
            setTimeout(() => {
                el.remove();
                const badge = document.querySelector('#notifToggleBtn .nav-badge');
                if(badge){ const cur = parseInt(badge.textContent)||0; if(cur<=1) badge.remove(); else badge.textContent = cur-1; }
            }, 220);
        }
    });
}

function deleteAllNotifs(e) {
    e.preventDefault(); e.stopPropagation();
    if(!confirm(_HS_LANG.confirm_delete_all)) return;
    fetch(_NOTIF_API, {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'action=delete_all'
    })
    .then(r => r.json())
    .then(d => {
        if(d.success){
            document.querySelectorAll('[id^="notif-"]').forEach(el => el.remove());
            const badge = document.querySelector('#notifToggleBtn .nav-badge');
            if(badge) badge.remove();
            const panel = document.getElementById('navNotifPanel');
            if(panel){
                const empty = document.createElement('p');
                empty.style.cssText = 'padding:20px;text-align:center;color:var(--gray);font-size:.85rem';
                empty.textContent = _HS_LANG.no_notifications;
                const lastDiv = panel.querySelector('div:last-child');
                if(lastDiv) panel.insertBefore(empty, lastDiv); else panel.appendChild(empty);
                const btn = panel.querySelector('button[onclick^="deleteAllNotifs"]');
                if(btn) btn.style.display = 'none';
            }
        }
    });
}

<?php if(isLoggedIn()): ?>
(function(){
    const POLL_URL = '<?= SITE_URL ?>/backend/api/notifications_poll.php';
    let lastTs = Math.floor(Date.now() / 1000);
    let pollTimer, isPolling = false;

    const typeIcon = {
        ORDER_STATUS:'📦', PAYMENT_CONFIRMED:'✅', WALLET_CREDIT:'💰',
        WITHDRAWAL_APPROVED:'💸', WITHDRAWAL_REJECTED:'❌',
        COUPON_EARNED:'🎉', ORDER_CANCELLED:'🚫',
        NEW_MESSAGE:'💬', DEFAULT:'🔔'
    };

    function getIcon(type){ return typeIcon[type] || typeIcon.DEFAULT; }

    function updateBadge(count){
        const bellBtn = document.getElementById('notifToggleBtn');
        if(!bellBtn) return;
        let badge = bellBtn.querySelector('.nav-badge');
        if(count > 0){
            if(!badge){ badge = document.createElement('span'); badge.className = 'nav-badge'; bellBtn.appendChild(badge); }
            badge.textContent = count > 99 ? '99+' : count;
        } else { if(badge) badge.remove(); }
    }

    function addNotifToPanel(notif){
        const panel = document.getElementById('navNotifPanel');
        if(!panel) return;
        const emptyMsg = panel.querySelector('p');
        if(emptyMsg && emptyMsg.textContent.includes('Pa gen')) emptyMsg.remove();
        const icon = getIcon(notif.type);
        const timeStr = new Date(notif.ts * 1000).toLocaleTimeString('fr-HT', {hour:'2-digit',minute:'2-digit'});
        const title = _translateNotifText(notif.title || '');
        const body  = _translateNotifText(notif.body  || '');
        const div = document.createElement('div');
        div.id = 'notif-' + notif.id;
        div.style.cssText = 'display:flex;align-items:flex-start;border-bottom:1px solid var(--border);background:rgba(201,168,76,.06);animation:fadeIn .3s ease';
        div.innerHTML = `
            <div style="flex:1;padding:12px 14px;cursor:pointer">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:3px">
                    <span style="font-size:1rem">${icon}</span>
                    <strong style="font-size:.82rem;color:var(--white)">${title}</strong>
                    <span style="font-size:.7rem;color:var(--gray);margin-left:auto">${timeStr}</span>
                </div>
                <div style="font-size:.78rem;color:var(--gray-lt);padding-left:24px">${body}</div>
            </div>
            <button onclick="deleteNotif(event,'${notif.id}')" style="background:none;border:none;color:var(--gray);padding:12px 10px;cursor:pointer;font-size:.8rem" title="Efase">✕</button>
        `;
        const firstItem = panel.querySelector('[id^="notif-"]');
        if(firstItem) panel.insertBefore(div, firstItem);
        else { const lastDiv = panel.querySelector('div:last-child'); if(lastDiv) panel.insertBefore(div, lastDiv); else panel.appendChild(div); }
    }

    function showToast(notif){
        const icon = getIcon(notif.type);
        const toast = document.createElement('div');
        toast.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:99999;background:var(--dark-2);border:1px solid var(--gold);border-radius:12px;padding:14px 18px;max-width:320px;box-shadow:0 8px 32px rgba(0,0,0,.5);animation:slideUp .3s ease;cursor:pointer';
        const toastTitle = _translateNotifText(notif.title || '');
        const toastBody  = _translateNotifText(notif.body  || '');
        toast.innerHTML = `
            <div style="display:flex;align-items:flex-start;gap:10px">
                <span style="font-size:1.2rem;flex-shrink:0">${icon}</span>
                <div>
                    <div style="font-weight:700;font-size:.85rem;color:var(--white);margin-bottom:3px">${toastTitle}</div>
                    <div style="font-size:.78rem;color:var(--gray-lt)">${toastBody}</div>
                </div>
                <button onclick="this.parentElement.parentElement.remove()" style="background:none;border:none;color:var(--gray);cursor:pointer;font-size:.9rem;margin-left:4px;flex-shrink:0">✕</button>
            </div>
        `;
        document.body.appendChild(toast);
        setTimeout(() => { if(toast.parentNode){ toast.style.opacity='0'; toast.style.transition='opacity .3s'; setTimeout(() => toast.remove(), 300); } }, 5000);
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator(); const gain = ctx.createGain();
            osc.connect(gain); gain.connect(ctx.destination);
            osc.frequency.value = 880; gain.gain.value = 0.1;
            osc.start(); osc.stop(ctx.currentTime + 0.1);
        } catch(e){}
    }

    async function poll(){
        if(isPolling) return;
        isPolling = true;
        try {
            const res = await fetch(`${POLL_URL}?since=${lastTs}`, { signal: AbortSignal.timeout(8000) });
            if(!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if(data.auth === false) return;
            if(data.new && data.items && data.items.length > 0){
                data.items.forEach(n => { addNotifToPanel(n); showToast(n); if(n.ts > lastTs) lastTs = n.ts; });
                updateBadge(data.unread);
            }
            if(data.ts) lastTs = Math.max(lastTs, data.ts - 1);
        } catch(err){
            if(err.name !== 'AbortError') console.debug('[Notif]', err.message);
        } finally {
            isPolling = false;
            pollTimer = setTimeout(poll, 60000);
        }
    }

    const style = document.createElement('style');
    style.textContent = '@keyframes slideUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}} @keyframes fadeIn{from{opacity:0}to{opacity:1}}';
    document.head.appendChild(style);

    setTimeout(poll, 10000);

    document.addEventListener('visibilitychange', () => {
        if(document.hidden){ clearTimeout(pollTimer); isPolling = false; }
        else { clearTimeout(pollTimer); isPolling = false; poll(); }
    });
})();
<?php endif; ?>
</script>

<script>
/* ── Search Autocomplete ── */
(function(){
    const SITE_URL_AC = "<?= SITE_URL ?>";
    let acTimer, acBox;

    function initAC(){
        const inp = document.getElementById('searchInput') || document.querySelector('input[name="q"]');
        if(!inp) return;

        acBox = document.createElement('div');
        acBox.id = 'acBox';
        acBox.style.cssText = 'position:absolute;top:100%;left:0;right:0;background:#1e2533;border:1px solid rgba(201,168,76,.3);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.6);z-index:99999;max-height:360px;overflow-y:auto;display:none;margin-top:4px';
        inp.parentElement.style.position = 'relative';
        inp.parentElement.appendChild(acBox);

        inp.addEventListener('input', function(){
            clearTimeout(acTimer);
            const q = this.value.trim();
            if(q.length < 2){ acBox.style.display='none'; return; }
            acTimer = setTimeout(() => fetchAC(q), 220);
        });
        inp.addEventListener('blur', () => setTimeout(() => acBox.style.display='none', 180));
        document.addEventListener('click', e => { if(!acBox.contains(e.target) && e.target !== inp) acBox.style.display='none'; });
    }

    function fetchAC(q){
        fetch(SITE_URL_AC + '/backend/api/search_autocomplete.php?q=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(d => renderAC(d.results || []))
            .catch(() => acBox.style.display='none');
    }

    function renderAC(results){
        if(!results.length){ acBox.style.display='none'; return; }
        let html = '';
        results.forEach(r => {
            if(r.type === 'category'){
                html += `<a href="${r.url}" style="display:flex;align-items:center;gap:10px;padding:10px 14px;text-decoration:none;border-bottom:1px solid rgba(255,255,255,.05);transition:background .15s" onmouseover="this.style.background='rgba(201,168,76,.07)'" onmouseout="this.style.background=''">
                    <span style="font-size:1.2rem;width:28px;text-align:center">${r.icon}</span>
                    <span style="font-size:.85rem;color:#94a3b8;flex:1">${r.label}</span>
                    <span style="font-size:.7rem;color:#4a5568;background:rgba(255,255,255,.06);padding:2px 8px;border-radius:10px">Kategori</span>
                </a>`;
            } else if(r.type === 'product'){
                const stars = r.rating > 0 ? `<span style="color:#c9a84c;font-size:.7rem">★ ${r.rating}</span>` : '';
                html += `<a href="${r.url}" style="display:flex;align-items:center;gap:10px;padding:10px 14px;text-decoration:none;border-bottom:1px solid rgba(255,255,255,.05);transition:background .15s" onmouseover="this.style.background='rgba(201,168,76,.07)'" onmouseout="this.style.background=''">
                    <img src="${r.thumb||''}" onerror="this.style.display='none'" style="width:36px;height:36px;object-fit:cover;border-radius:6px;flex-shrink:0">
                    <span style="flex:1;font-size:.85rem;color:#e2e8f0">${r.label}</span>
                    <span style="display:flex;flex-direction:column;align-items:flex-end;gap:2px">
                        <span style="font-size:.82rem;font-weight:700;color:#c9a84c">${r.price}</span>${stars}
                    </span>
                </a>`;
            } else if(r.type === 'seller'){
                html += `<a href="${r.url}" style="display:flex;align-items:center;gap:10px;padding:10px 14px;text-decoration:none;border-bottom:1px solid rgba(255,255,255,.05);transition:background .15s" onmouseover="this.style.background='rgba(201,168,76,.07)'" onmouseout="this.style.background=''">
                    <span style="font-size:1.1rem;width:28px;text-align:center">🏪</span>
                    <span style="font-size:.85rem;color:#e2e8f0;flex:1">${r.label}</span>
                    <span style="font-size:.7rem;color:#4a5568;background:rgba(255,255,255,.06);padding:2px 8px;border-radius:10px">Boutik</span>
                </a>`;
            }
        });
        acBox.innerHTML = html;
        acBox.style.display = 'block';
    }

    document.addEventListener('DOMContentLoaded', initAC);
})();
</script>