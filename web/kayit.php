<?php
require __DIR__ . '/inc/oturum.php';

$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();
    $ad_soyad = trim($_POST['ad_soyad'] ?? '');
    $eposta   = trim($_POST['eposta'] ?? '');
    $sifre    = $_POST['sifre'] ?? '';

    if ($ad_soyad === '') {
        $hatalar[] = 'Ad soyad boş olamaz.';
    }
    if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
        $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    }
    if (strlen($sifre) < 8) {
        $hatalar[] = 'Şifre en az 8 karakter olmalı.';
    }

    if (!$hatalar) {
        // Aynı e-postayla ikinci hesap açılmasın
        $sorgu = $pdo->prepare('SELECT id FROM kullanicilar WHERE eposta = ?');
        $sorgu->execute([$eposta]);
        if ($sorgu->fetch()) {
            $hatalar[] = 'Bu e-posta adresiyle zaten bir hesap var.';
        }
    }

    if (!$hatalar) {
        // Şifre düz metin olarak değil, password_hash ile tek yönlü şifrelenerek saklanır
        $pdo->prepare('INSERT INTO kullanicilar (ad_soyad, eposta, sifre_hash) VALUES (?, ?, ?)')
            ->execute([$ad_soyad, $eposta, password_hash($sifre, PASSWORD_DEFAULT)]);

        session_regenerate_id(true);
        $_SESSION['kullanici'] = ['id' => (int) $pdo->lastInsertId(), 'ad_soyad' => $ad_soyad];
        mesaj('basari', 'Hesabın oluşturuldu. Hoş geldin!');
        header('Location: index.php');
        exit;
    }
}

sayfa_basi('Kayıt ol');
?>
<section class="kart dar">
    <h1>Kayıt ol</h1>
    <?php foreach ($hatalar as $hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <?= csrf_alani() ?>
        <label>Ad soyad
            <input name="ad_soyad" value="<?= e($_POST['ad_soyad'] ?? '') ?>" required>
        </label>
        <label>E-posta
            <input type="email" name="eposta" value="<?= e($_POST['eposta'] ?? '') ?>" required>
        </label>
        <label>Şifre (en az 8 karakter)
            <input type="password" name="sifre" minlength="8" required>
        </label>
        <button type="submit">Kayıt ol</button>
    </form>
    <p class="alt-not">Hesabın var mı? <a href="giris.php">Giriş yap</a></p>
</section>
<?php sayfa_sonu();