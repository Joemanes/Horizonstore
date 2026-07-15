<?php
require_once __DIR__ . '/../../backend/helpers/functions.php';
$pageTitle = 'Politik Konfidansyalite — HorizonStore';
include __DIR__ . '/../../frontend/components/header.php';
?>

<style>
.privacy-page {
    max-width: 860px;
    margin: 48px auto;
    padding: 0 24px 64px;
    color: #c0c0d0;
    line-height: 1.8;
}
.privacy-page h1 {
    font-size: 1.8rem;
    font-weight: 900;
    color: #fff;
    margin-bottom: 8px;
    font-family: Georgia, serif;
}
.privacy-page .last-updated {
    font-size: .82rem;
    color: #666;
    margin-bottom: 40px;
}
.privacy-page h2 {
    font-size: 1.1rem;
    font-weight: 800;
    color: #c9a84c;
    margin: 36px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #2a2a3a;
}
.privacy-page p {
    margin: 0 0 14px;
    color: #a0a0b8;
}
.privacy-page ul {
    margin: 0 0 14px 20px;
    color: #a0a0b8;
}
.privacy-page ul li {
    margin-bottom: 8px;
}
.privacy-page a {
    color: #c9a84c;
    text-decoration: none;
    font-weight: 600;
}
.privacy-page a:hover { text-decoration: underline; }
.privacy-header {
    background: linear-gradient(135deg, #1e1030, #2d1a50);
    padding: 48px 24px;
    text-align: center;
}
</style>

<div class="privacy-header">
    <h1 style="font-size:2rem;font-weight:900;color:#fff;font-family:Georgia,serif;margin:0">
        🔒 Politik Konfidansyalite
    </h1>
    <p style="color:#a0a0b8;margin:8px 0 0">Nou pran pwoteksyon done ou yo trè seryezman.</p>
</div>

<div class="privacy-page">
    <p class="last-updated">Dènye mizajou: <?= date('d F Y') ?></p>

    <h2>1. Enfòmasyon Nou Kolekte</h2>
    <p>Lè ou itilize HorizonStore, nou ka kolekte enfòmasyon sa yo:</p>
    <ul>
        <li><strong>Enfòmasyon idantite:</strong> Non, prenon, imel, nimewo telefòn</li>
        <li><strong>Enfòmasyon kont:</strong> Modpas (ankripte), foto profil</li>
        <li><strong>Enfòmasyon kòmand:</strong> Adrès livrezon, istwa achte</li>
        <li><strong>Enfòmasyon pèman:</strong> Nimewo MonCash (pa done kat kredi)</li>
        <li><strong>Enfòmasyon teknik:</strong> Adrès IP, tip navigatè, paj ou vizite</li>
        <li><strong>Kont sosyal:</strong> Imel ak non piblik si ou konekte via Google/Facebook</li>
    </ul>

    <h2>2. Kijan Nou Itilize Done Ou Yo</h2>
    <p>Nou itilize enfòmasyon ou yo pou:</p>
    <ul>
        <li>Trete kòmand ak livrezon ou yo</li>
        <li>Voye notifikasyon enpòtan sou kòmand ou</li>
        <li>Amelyore eksperyans ou sou platfòm nan</li>
        <li>Pwoteje kont ou kont frode ak aksè ilegal</li>
        <li>Voye imel pwomosyonèl (si ou aksepte)</li>
        <li>Respekte obligasyon legal nou yo        </li>
    </ul>

    <h2>3. Pataj Done ak Tièspati</h2>
    <p>Nou <strong>pa vann</strong> done pèsonèl ou yo. Nou ka pataje done ou sèlman ak:</p>
    <ul>
        <li><strong>Vandè:</strong> Non ak adrès livrezon pou trete kòmand ou</li>
        <li><strong>Sèvis pèman:</strong> MonCash ak lòt pwosesè pèman apwouve</li>
        <li><strong>Google/Facebook:</strong> Si ou chwazi konekte via OAuth</li>
        <li><strong>Otorite legal:</strong> Si lalwa egzije sa</li>
    </ul>

    <h2>4. Sekirite Done Ou Yo</h2>
    <p>Nou pran mezi pou pwoteje done ou:</p>
    <ul>
        <li>Modpas yo enkripte ak bcrypt</li>
        <li>Koneksyon HTTPS sou sit piblik la</li>
        <li>Aksè baz done limite a pèsonèl otorize sèlman</li>
        <li>Token OAuth pa janm estoke — sèlman imel ak non piblik</li>
    </ul>

    <h2>5. Koki (Cookies) ak Sesyon</h2>
    <p>
        HorizonStore itilize koki pou kenbe sesyon koneksyon ou ak preferans ou (lang, panye).
        Koki sa yo esansyèl pou fonksyònman sit la — ou pa ka dezaktive yo.
    </p>

    <h2>6. Dwa Ou Sou Done Ou Yo</h2>
    <p>Ou gen dwa pou:</p>
    <ul>
        <li><strong>Wè</strong> enfòmasyon nou gen sou ou</li>
        <li><strong>Korije</strong> enfòmasyon ki pa egzak</li>
        <li><strong>Efase</strong> kont ou ak tout done ki asosye avèk li</li>
        <li><strong>Eksporte</strong> done ou yo nan fòma lisib</li>
        <li><strong>Retire</strong> konsantman pou imel makteting</li>
    </ul>
    <p>Pou egzèse dwa sa yo, kontakte nou: <a href="mailto:<?= defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'support@horizonstore.com' ?>"><?= defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'support@horizonstore.com' ?></a></p>

    <h2>7. Retansyon Done</h2>
    <p>
        Nou kenbe done ou pandan ou gen yon kont aktif. Si ou efase kont ou, nou retire done pèsonèl ou yo nan 30 jou.
        Kèk done ka kenbe pou rezon legal (istwa tranzaksyon, pou yon peryòd maksimòm 7 ane).
    </p>

    <h2>8. Enfan</h2>
    <p>
        HorizonStore pa destine pou moun ki poko gen 13 an. Nou pa kolekte konsyamman done pèsonèl timoun.
        Si ou kwè yon timoun bay nou enfòmasyon, kontakte nou pou nou efase yo.
    </p>

    <h2>9. Chanjman nan Politik Sa</h2>
    <p>
        Nou ka mete politik sa ajou nenpòt ki lè. Nou ap avize ou via imel oswa yon avi sou sit la.
        Kontinye itilize HorizonStore apre chanjman vle di ou aksepte nouvo politik la.
    </p>

    <h2>10. Kontakte Nou</h2>
    <p>Pou nenpòt kesyon sou konfidansyalite:</p>
    <ul>
        <li>📧 Imel: <a href="mailto:<?= defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'support@horizonstore.com' ?>"><?= defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'support@horizonstore.com' ?></a></li>
        <li>🌐 Sit: <a href="<?= SITE_URL ?>"><?= SITE_URL ?></a></li>
    </ul>

    <div style="margin-top:48px;padding:20px;background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:10px;text-align:center">
        <p style="margin:0 0 8px;color:#fff;font-weight:700">📋 Wè tou</p>
        <a href="<?= SITE_URL ?>/terms.php" style="color:#c9a84c;font-weight:700;text-decoration:none">Kondisyon Itilizasyon →</a>
    </div>
</div>

<?php include __DIR__ . '/../../frontend/components/footer.php'; ?>