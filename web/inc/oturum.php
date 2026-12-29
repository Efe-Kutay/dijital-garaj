<?php
// Her sayfanın başında çağrılır: oturum, veritabanı bağlantısı ve ortak yardımcı fonksiyonlar.
session_start();
require __DIR__ . '/db.php';

// Python FastAPI servisinin adresi (uvicorn api.main:app ile çalışır)
const API_ADRESI = 'http://127.0.0.1:8000';

/** Kullanıcıdan gelen metni HTML'e güvenle yazar (XSS saldırılarına karşı koruma). */
function e($metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES, 'UTF-8');
}

/** Sayıyı Türk lirası biçiminde yazar: 705000 -> "705.000 TL" */
function tl($sayi): string
{
    return number_format((float) $sayi, 0, ',', '.') . ' TL';
}

/** Giriş yapılmamışsa giriş sayfasına yönlendirir; yapılmışsa kullanıcıyı döndürür. */
function giris_gerekli(): array
{
    if (empty($_SESSION['kullanici'])) {
        header('Location: giris.php');
        exit;
    }
    return $_SESSION['kullanici'];
}

/** Bir sonraki sayfada gösterilecek bilgi mesajı bırakır. */
function mesaj(string $tur, string $metin): void
{
    $_SESSION['mesajlar'][] = [$tur, $metin];
}

function mesajlari_al(): array
{
    $mesajlar = $_SESSION['mesajlar'] ?? [];
    unset($_SESSION['mesajlar']);
    return $mesajlar;
}

/* CSRF koruması: formun gerçekten bizim sayfamızdan gönderildiğini doğrular. */
function csrf_alani(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function csrf_kontrol(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Geçersiz form isteği. Sayfayı yenileyip tekrar deneyin.');
    }
}

/** Her sayfanın üst kısmı: başlık, menü ve mesajlar. */
function sayfa_basi(string $baslik): void
{
    $kullanici = $_SESSION['kullanici'] ?? null;
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($baslik) ?> · Dijital Garaj</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="ust">
    <a class="logo" href="index.php">Dijital Garaj</a>
    <nav>
        <?php if ($kullanici): ?>
            <a href="araclar.php">Araçlarım</a>
            <a href="ilan.php">İlandan Değerle</a>
            <span class="kullanici"><?= e($kullanici['ad_soyad']) ?></span>
            <a href="cikis.php">Çıkış</a>
        <?php else: ?>
            <a href="giris.php">Giriş</a>
            <a href="kayit.php">Kayıt ol</a>
        <?php endif; ?>
    </nav>
</header>
<main>
    <?php foreach (mesajlari_al() as [$tur, $metin]): ?>
        <div class="mesaj <?= e($tur) ?>"><?= e($metin) ?></div>
    <?php endforeach; ?>
<?php
}

/** Her sayfanın alt kısmı. */
function sayfa_sonu(): void
{
    ?>
</main>
<footer>Yapay Zeka Destekli Araç Değerleme ve Bakım Takip Platformu · Efe Kutay Eryılmaz</footer>
</body>
</html>
<?php
}