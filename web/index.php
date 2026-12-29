<?php
require __DIR__ . '/inc/oturum.php';
$kullanici = giris_gerekli();

sayfa_basi('Ana sayfa');
?>
<section class="kart">
    <h1>Hoş geldin, <?= e($kullanici['ad_soyad']) ?></h1>
    <p>Dijital garajında araçlarını kaydedebilir, bakım geçmişlerini tutabilir ve
       yapay zeka ile güncel piyasa değerlerini öğrenebilirsin.</p>
    <div class="butonlar">
        <a class="buton" href="araclar.php">Araçlarım</a>
        <a class="buton ikincil" href="ilan.php">Bir ilanı değerle</a>
    </div>
</section>
<?php sayfa_sonu();