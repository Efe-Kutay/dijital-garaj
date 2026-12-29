<?php
require __DIR__ . '/inc/oturum.php';
$kullanici = giris_gerekli();

// Kullanıcının garaj özeti: araç sayısı ve bakım harcaması
$ozet = $pdo->prepare(
    'SELECT (SELECT COUNT(*) FROM araclar WHERE kullanici_id = :k) AS arac_sayisi,
            (SELECT COALESCE(SUM(b.tutar), 0) FROM bakim_kayitlari b
               JOIN araclar a ON a.id = b.arac_id WHERE a.kullanici_id = :k2) AS bakim_toplam'
);
$ozet->execute(['k' => $kullanici['id'], 'k2' => $kullanici['id']]);
$ozet = $ozet->fetch();

sayfa_basi('Ana sayfa');
?>
<section class="karsilama">
    <div>
        <span class="etiket acik">Dijital Garaj</span>
        <h1>Hoş geldin, <?= e($kullanici['ad_soyad']) ?></h1>
        <p>Araçlarını kaydet, bakımlarını takip et, güncel piyasa değerini öğren ya da
           bütçene uygun en çok tercih edilen araçları keşfet.</p>
        <div class="butonlar">
            <a class="buton beyaz" href="butce.php">Bütçeme uygun araçlar</a>
            <a class="buton cerceve" href="araclar.php">Araçlarım</a>
        </div>
    </div>
    <div class="karsilama-ozet">
        <div><strong><?= (int) $ozet['arac_sayisi'] ?></strong><span>araç garajında</span></div>
        <div><strong><?= tl($ozet['bakim_toplam']) ?></strong><span>toplam bakım harcaması</span></div>
    </div>
</section>

<section class="ozellik-izgara">
    <a class="ozellik" href="butce.php">
        <span class="ozellik-simge">₺</span>
        <h3>Bütçeme uygun araçlar</h3>
        <p>Bütçeni ve tercihlerini seç; 50 bin ilan arasından en çok tercih edilen modelleri gör.</p>
    </a>
    <a class="ozellik" href="araclar.php">
        <span class="ozellik-simge">◎</span>
        <h3>Garajım ve değerleme</h3>
        <p>Aracını ekle, yapay zeka ile güncel piyasa değerini ve açıklamasını öğren.</p>
    </a>
    <a class="ozellik" href="ilan.php">
        <span class="ozellik-simge">✎</span>
        <h3>İlandan değerle</h3>
        <p>Bir ilan metnini yapıştır; yapay zeka bilgileri çıkarsın, fiyat makul mü görelim.</p>
    </a>
</section>
<?php sayfa_sonu();
