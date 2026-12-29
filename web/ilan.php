<?php
require __DIR__ . '/inc/oturum.php';
require __DIR__ . '/inc/api.php';
giris_gerekli();

const ALAN_ETIKETLERI = [
    'marka' => 'Marka', 'seri' => 'Seri', 'model' => 'Model', 'yil' => 'Model yılı',
    'kilometre' => 'Kilometre', 'vites_tipi' => 'Vites', 'yakit_tipi' => 'Yakıt',
    'kasa_tipi' => 'Kasa tipi', 'renk' => 'Renk', 'motor_hacmi' => 'Motor hacmi (cc)',
    'motor_gucu' => 'Motor gücü (HP)', 'degisen_sayisi' => 'Değişen parça',
    'boyali_sayisi' => 'Boyalı parça',
];

$ornek = 'Sahibinden 2014 Fiat Linea 1.3 Multijet Active Plus, manuel, dizel, 210 bin km, gri renk. '
       . 'Sağ ön çamurluk değişen, 3 parça boyalı.';

$metin = '';
$sonuc = null;
$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();
    $metin = trim($_POST['metin'] ?? '');
    if (mb_strlen($metin) < 10) {
        $hata = 'Lütfen ilan metnini yapıştırın (en az 10 karakter).';
    } else {
        try {
            // PHP -> Python: LLM ilandan bilgileri çıkarır, Random Forest fiyatı tahmin eder
            $sonuc = api_istek('/ilan-oku', ['metin' => $metin]);
        } catch (RuntimeException $istisna) {
            $hata = $istisna->getMessage();
        }
    }
}

sayfa_basi('İlandan Değerle');
?>
<section class="kart">
    <h1>İlandan değerle</h1>
    <p class="soluk">Bir ikinci el ilanının metnini yapıştır. Yapay zeka araç bilgilerini çıkarır,
        makine öğrenmesi modeli piyasa değerini tahmin eder. Böylece ilandaki fiyatın piyasaya göre
        nerede durduğunu görebilirsin.</p>
    <?php if ($hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endif; ?>
    <form method="post" onsubmit="this.querySelector('button').disabled = true;
                                  this.querySelector('button').textContent = 'İlan okunuyor, lütfen bekleyin...';">
        <?= csrf_alani() ?>
        <label>İlan metni
            <textarea name="metin" rows="5" required placeholder="<?= e($ornek) ?>"><?= e($metin) ?></textarea>
        </label>
        <div class="butonlar"><button type="submit">İlanı değerle</button></div>
    </form>
</section>

<?php if ($sonuc): ?>
<section class="kart">
    <h2>Yapay zekanın ilandan çıkardığı bilgiler</h2>
    <table>
        <tbody>
        <?php foreach (ALAN_ETIKETLERI as $alan => $etiket): ?>
            <?php $deger = $sonuc['bilgiler'][$alan] ?? null; ?>
            <tr>
                <td class="soluk"><?= e($etiket) ?></td>
                <td>
                    <?php if ($deger === null): ?>
                        <span class="soluk">ilanda yok</span>
                    <?php elseif ($alan === 'kilometre'): ?>
                        <?= number_format($deger, 0, ',', '.') ?> km
                    <?php elseif (in_array($alan, ['motor_hacmi', 'motor_gucu'], true)): ?>
                        <?= (int) $deger ?>
                    <?php else: ?>
                        <?= e($deger) ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (!empty($sonuc['tahmin'])): ?>
        <h2>Tahmini piyasa değeri</h2>
        <div class="fiyat"><?= tl($sonuc['tahmin']['tahmini_fiyat']) ?></div>
        <p class="soluk">Olası aralık: <?= tl($sonuc['tahmin']['alt_sinir']) ?> – <?= tl($sonuc['tahmin']['ust_sinir']) ?>
            · Haziran 2025 ilan fiyatlarına göre. İlandaki fiyat bu aralığın üstündeyse pahalı, altındaysa
            uygun olabilir; aracı yine de ekspertize göstermeyi unutma.</p>

        <!-- Çıkarılan bilgileri araclar.php'nin ekleme formuna gönderir: aracı tek tıkla garaja ekler -->
        <form method="post" action="araclar.php">
            <?= csrf_alani() ?>
            <?php foreach (array_keys(ALAN_ETIKETLERI) as $alan): ?>
                <input type="hidden" name="<?= $alan ?>" value="<?= e($sonuc['bilgiler'][$alan] ?? '') ?>">
            <?php endforeach; ?>
            <div class="butonlar"><button type="submit" class="buton ikincil">Bu aracı garajıma ekle</button></div>
        </form>
    <?php elseif (!empty($sonuc['hata'])): ?>
        <div class="mesaj hata"><?= e($sonuc['hata']) ?></div>
    <?php else: ?>
        <div class="mesaj hata">
            Fiyat tahmini için şu bilgiler ilanda bulunamadı:
            <?= e(implode(', ', array_map(fn($a) => ALAN_ETIKETLERI[$a] ?? $a, $sonuc['eksik_alanlar']))) ?>.
            Bu bilgileri ilan metnine ekleyip tekrar deneyin.
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php sayfa_sonu();