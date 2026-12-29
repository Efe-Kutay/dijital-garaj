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

// Tek tıkla denemek için hazır örnek ilanlar
$ornek_ilanlar = [
    'Hasarsız Corolla' => "Sahibinden temiz Toyota Corolla 1.6 Vision. 2019 model, 78.000 km'de. Benzinli, otomatik vites, sedan kasa. Motor 1598 cc, 132 beygir. Rengi beyaz. Boya yok, değişen yok.",
    'Boyalı Golf'      => "Galeriden 2015 model Volkswagen Golf 1.6 TDI Comfortline. Kilometresi 164.000. Dizel, manuel vites, hatchback kasa. Motor hacmi 1598 cc, 105 hp. Renk gri. 2 parça boyalı, 1 parça değişen.",
    'Eksik bilgili Egea' => "Acil satılık Fiat Egea, 2021 model. Dizel, manuel vites. Rengi kırmızı. Aile aracı olarak kullanıldı, bakımlı.",
];

sayfa_basi('İlandan Değerle');
?>
<section class="sayfa-baslik">
    <div>
        <h1>İlandan değerle</h1>
        <p class="soluk">Bir ikinci el ilanının metnini yapıştır; ilandaki fiyatın piyasaya göre nerede durduğunu gör.</p>
    </div>
</section>

<div class="adimlar">
    <div class="adim"><span>1</span><div><strong>Yapıştır</strong><p class="soluk kucuk">İlan metnini kopyala, kutuya yapıştır.</p></div></div>
    <div class="adim"><span>2</span><div><strong>Yapay zeka okur</strong><p class="soluk kucuk">Dil modeli marka, yıl, km ve hasarı çıkarır.</p></div></div>
    <div class="adim"><span>3</span><div><strong>Model fiyatlar</strong><p class="soluk kucuk">Random Forest piyasa değerini tahmin eder.</p></div></div>
</div>

<section class="kart vurgu-kart">
    <?php if ($hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endif; ?>
    <form method="post" onsubmit="this.querySelector('button[type=submit]').disabled = true;
                                  this.querySelector('button[type=submit]').textContent = 'İlan okunuyor, lütfen bekleyin...';">
        <?= csrf_alani() ?>
        <label>İlan metni
            <textarea id="ilanMetni" name="metin" rows="6" required placeholder="<?= e($ornek) ?>"><?= e($metin) ?></textarea>
        </label>
        <div class="hizli-butce">
            <span class="soluk">Örnek ilan dene:</span>
            <?php foreach ($ornek_ilanlar as $ad => $yazi): ?>
                <button type="button" class="cip" data-metin="<?= e($yazi) ?>"
                        onclick="document.getElementById('ilanMetni').value = this.dataset.metin"><?= e($ad) ?></button>
            <?php endforeach; ?>
        </div>
        <button type="submit">İlanı değerle</button>
    </form>
</section>

<?php if ($sonuc): ?>
    <?php $bulunan = count(array_filter($sonuc['bilgiler'], fn($d) => $d !== null)); ?>

    <?php if (!empty($sonuc['tahmin'])): ?>
    <section class="kart sonuc-kart">
        <div>
            <span class="etiket">Tahmini piyasa değeri</span>
            <div class="fiyat"><?= tl($sonuc['tahmin']['tahmini_fiyat']) ?></div>
            <div class="aralik">
                <span><?= tl($sonuc['tahmin']['alt_sinir']) ?></span>
                <div class="aralik-cubuk"><div class="aralik-nokta"></div></div>
                <span><?= tl($sonuc['tahmin']['ust_sinir']) ?></span>
            </div>
            <p class="soluk kucuk">İlandaki fiyat bu aralığın üstündeyse pahalı, altındaysa uygun olabilir.
                Haziran 2025 ilan fiyatlarına göre. Aracı yine de ekspertize göstermeyi unutma.</p>
        </div>
        <!-- Çıkarılan bilgileri araclar.php'nin ekleme formuna gönderir: aracı tek tıkla garaja ekler -->
        <form method="post" action="araclar.php">
            <?= csrf_alani() ?>
            <?php foreach (array_keys(ALAN_ETIKETLERI) as $alan): ?>
                <input type="hidden" name="<?= $alan ?>" value="<?= e($sonuc['bilgiler'][$alan] ?? '') ?>">
            <?php endforeach; ?>
            <button type="submit">Bu aracı garajıma ekle</button>
        </form>
    </section>
    <?php elseif (!empty($sonuc['hata'])): ?>
        <div class="mesaj hata"><?= e($sonuc['hata']) ?></div>
    <?php else: ?>
        <div class="mesaj hata">
            Fiyat tahmini için şu bilgiler ilanda bulunamadı:
            <strong><?= e(implode(', ', array_map(fn($a) => ALAN_ETIKETLERI[$a] ?? $a, $sonuc['eksik_alanlar']))) ?></strong>.
            Bu bilgileri ilan metnine ekleyip tekrar deneyin.
        </div>
    <?php endif; ?>

    <section class="kart">
        <h2>Yapay zekanın ilandan çıkardığı bilgiler</h2>
        <p class="soluk"><?= $bulunan ?> / <?= count(ALAN_ETIKETLERI) ?> bilgi bulundu. Gri olanlar ilanda yazmıyor; yapay zeka bunları uydurmaz.</p>
        <div class="bilgi-izgara">
            <?php foreach (ALAN_ETIKETLERI as $alan => $etiket): ?>
                <?php $deger = $sonuc['bilgiler'][$alan] ?? null; ?>
                <div class="bilgi<?= $deger === null ? ' eksik' : ' bulundu' ?>">
                    <span><?= e($etiket) ?></span>
                    <strong>
                        <?php if ($deger === null): ?>
                            ilanda yok
                        <?php elseif ($alan === 'kilometre'): ?>
                            <?= number_format($deger, 0, ',', '.') ?> km
                        <?php elseif (in_array($alan, ['motor_hacmi', 'motor_gucu'], true)): ?>
                            <?= (int) $deger ?>
                        <?php else: ?>
                            <?= e($deger) ?>
                        <?php endif; ?>
                    </strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<?php sayfa_sonu();
