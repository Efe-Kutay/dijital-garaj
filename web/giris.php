<?php
require __DIR__ . '/inc/oturum.php';

$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();
    $sorgu = $pdo->prepare('SELECT id, ad_soyad, sifre_hash FROM kullanicilar WHERE eposta = ?');
    $sorgu->execute([trim($_POST['eposta'] ?? '')]);
    $kullanici = $sorgu->fetch();

    // password_verify girilen şifreyi saklanan hash ile karşılaştırır
    if ($kullanici && password_verify($_POST['sifre'] ?? '', $kullanici['sifre_hash'])) {
        session_regenerate_id(true);
        $_SESSION['kullanici'] = ['id' => (int) $kullanici['id'], 'ad_soyad' => $kullanici['ad_soyad']];
        header('Location: index.php');
        exit;
    }
    // Hangisinin yanlış olduğunu söylemiyoruz: kayıtlı e-postaları tahmin etmeyi zorlaştırır
    $hata = 'E-posta veya şifre hatalı.';
}

sayfa_basi('Giriş');
?>
<section class="kart dar">
    <h1>Giriş yap</h1>
    <?php if ($hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endif; ?>
    <form method="post">
        <?= csrf_alani() ?>
        <label>E-posta
            <input type="email" name="eposta" value="<?= e($_POST['eposta'] ?? '') ?>" required>
        </label>
        <label>Şifre
            <input type="password" name="sifre" required>
        </label>
        <button type="submit">Giriş yap</button>
    </form>
    <p class="alt-not">Hesabın yok mu? <a href="kayit.php">Kayıt ol</a></p>
</section>
<?php sayfa_sonu();