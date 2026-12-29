<?php
// Bütçeme uygun araçlar: kullanıcının bütçesine ve tercihlerine uyan,
// piyasada en çok tercih edilen araçları Python API'den (/oneri) alıp gösterir.
// İstenirse yapay zekadan satın alma tavsiyesi de alınır (/tavsiye).
require __DIR__ . '/inc/oturum.php';
require __DIR__ . '/inc/api.php';
giris_gerekli();

// Form seçenekleri (veri setindeki değerlerle aynı yazılmalı)
$VITESLER = ['Düz', 'Otomatik', 'Yarı Otomatik'];
$YAKITLAR = ['Benzin', 'Dizel', 'LPG & Benzin', 'Hibrit', 'Elektrik'];
$KASALAR  = ['Sedan', 'Hatchback', 'Station wagon', 'SUV', 'MPV', 'Coupe'];
$YASLAR   = [3 => '3 yaştan genç', 5 => '5 yaştan genç', 10 => '10 yaştan genç', 15 => '15 yaştan genç'];
$KMLER    = [50000 => '50.000 km altı', 100000 => '100.000 km altı', 150000 => '150.000 km altı', 200000 => '200.000 km altı'];
$HIZLI    = [500000 => '500 bin', 750000 => '750 bin', 1000000 => '1 milyon', 1500000 => '1,5 milyon'];

// Hazır kullanım profilleri: tek tıkla birkaç tercihi birden seçer
$PROFILLER = [
    'sehir'    => ['ad' => 'İlk aracım / Şehir içi', 'simge' => '🏙', 'aciklama' => 'Otomatik vites, hatchback, 150 bin km altı',
                   'ayar' => ['vites_tipi' => 'Otomatik', 'kasa_tipi' => 'Hatchback', 'en_fazla_km' => 150000]],
    'aile'     => ['ad' => 'Aile aracı', 'simge' => '👨‍👩‍👧', 'aciklama' => 'Geniş bagajlı sedan, 10 yaştan genç',
                   'ayar' => ['kasa_tipi' => 'Sedan', 'en_fazla_yas' => 10]],
    'ekonomik' => ['ad' => 'Ekonomik yakıt', 'simge' => '⛽', 'aciklama' => 'Dizel, 200 bin km altı',
                   'ayar' => ['yakit_tipi' => 'Dizel', 'en_fazla_km' => 200000]],
    'az'       => ['ad' => 'Az kullanılmış', 'simge' => '✨', 'aciklama' => '5 yaştan genç, 100 bin km altı',
                   'ayar' => ['en_fazla_yas' => 5, 'en_fazla_km' => 100000]],
];

// Form GET ile gönderilir: arama sonucu adres çubuğunda kalır, sayfa yenilenebilir
$f = [
    'butce'        => trim($_GET['butce'] ?? ''),
    'vites_tipi'   => $_GET['vites_tipi'] ?? '',
    'yakit_tipi'   => $_GET['yakit_tipi'] ?? '',
    'kasa_tipi'    => $_GET['kasa_tipi'] ?? '',
    'en_fazla_yas' => $_GET['en_fazla_yas'] ?? '',
    'en_fazla_km'  => $_GET['en_fazla_km'] ?? '',
];
$tavsiye_istendi = isset($_GET['tavsiye']);

$sonuc = null;
$tavsiye = null;
$hata = null;
$istek = null;

if ($f['butce'] !== '') {
    $butce = (int) str_replace(['.', ' '], '', $f['butce']);   // "800.000" yazılırsa da çalışsın
    if ($butce < 50000 || $butce > 10000000) {
        $hata = 'Bütçe 50.000 TL ile 10.000.000 TL arasında olmalı.';
    } else {
        $istek = ['butce' => $butce];
        // Sadece listede olan seçenekleri gönder (başka bir değer gelirse yok say)
        if (in_array($f['vites_tipi'], $VITESLER, true)) $istek['vites_tipi'] = $f['vites_tipi'];
        if (in_array($f['yakit_tipi'], $YAKITLAR, true)) $istek['yakit_tipi'] = $f['yakit_tipi'];
        if (in_array($f['kasa_tipi'], $KASALAR, true))   $istek['kasa_tipi']  = $f['kasa_tipi'];
        if (isset($YASLAR[(int) $f['en_fazla_yas']]))    $istek['en_fazla_yas'] = (int) $f['en_fazla_yas'];
        if (isset($KMLER[(int) $f['en_fazla_km']]))      $istek['en_fazla_km']  = (int) $f['en_fazla_km'];

        try {
            $sonuc = api_istek('/oneri', $istek, 30);
            if ($tavsiye_istendi && $sonuc['araclar']) {
                $tavsiye = api_istek('/tavsiye', $istek, 120);   // LLM birkaç saniye sürebilir
            }
        } catch (RuntimeException $ex) {
            $hata = $ex->getMessage();
        }
    }
}

/** Bir <select> kutusunun seçeneklerini yazar; formda seçili olanı işaretler. */
function secenekler(array $liste, string $secili, bool $anahtar_deger = false): void
{
    foreach ($liste as $anahtar => $yazi) {
        $deger = $anahtar_deger ? (string) $anahtar : $yazi;
        $sec = $deger === $secili ? ' selected' : '';
        echo '<option value="' . e($deger) . '"' . $sec . '>' . e($yazi) . '</option>';
    }
}

/** Profilin ayarları şu anki seçimle birebir aynıysa o profil "seçili" görünür. */
function profil_secili(array $ayar, ?array $istek): bool
{
    if (!$istek) return false;
    $secim = $istek;
    unset($secim['butce']);
    ksort($secim);
    ksort($ayar);
    return $secim == $ayar;
}

$km = fn($sayi) => number_format((float) $sayi, 0, ',', '.') . ' km';
$butce_degeri = $istek['butce'] ?? 1000000;   // Profil bağlantıları için

sayfa_basi('Bütçeme uygun araçlar');
?>
<section class="kart vurgu-kart">
    <span class="etiket">Yeni</span>
    <h1>Bütçeme uygun araçlar</h1>
    <p class="soluk">Bütçeni ve tercihlerini seç. 50 bin ikinci el ilanı arasından bütçene uyan ve
       piyasada <strong>en çok tercih edilen</strong> araçları sıralayalım.</p>

    <h3 class="ara-baslik">Sana uygun bir profil seç</h3>
    <div class="profil-izgara">
        <?php foreach ($PROFILLER as $profil): ?>
            <a class="profil<?= profil_secili($profil['ayar'], $istek) ? ' secili' : '' ?>"
               href="?<?= e(http_build_query(['butce' => $butce_degeri] + $profil['ayar'])) ?>">
                <span class="profil-simge"><?= $profil['simge'] ?></span>
                <strong><?= e($profil['ad']) ?></strong>
                <span class="soluk"><?= e($profil['aciklama']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <h3 class="ara-baslik">ya da kendin seç</h3>
    <form method="get" class="butce-form">
        <label class="butce-alani">Bütçem (TL) *
            <input type="number" name="butce" min="50000" max="10000000" step="10000"
                   value="<?= e($f['butce']) ?>" placeholder="800000" required>
        </label>
        <div class="hizli-butce">
            <span class="soluk">Hızlı seç:</span>
            <?php foreach ($HIZLI as $tutar => $yazi): ?>
                <a class="cip" href="?butce=<?= $tutar ?>"><?= $yazi ?></a>
            <?php endforeach; ?>
        </div>

        <div class="form-izgara">
            <label>Vites
                <select name="vites_tipi"><option value="">Fark etmez</option><?php secenekler($VITESLER, $f['vites_tipi']) ?></select>
            </label>
            <label>Yakıt
                <select name="yakit_tipi"><option value="">Fark etmez</option><?php secenekler($YAKITLAR, $f['yakit_tipi']) ?></select>
            </label>
            <label>Kasa tipi
                <select name="kasa_tipi"><option value="">Fark etmez</option><?php secenekler($KASALAR, $f['kasa_tipi']) ?></select>
            </label>
            <label>Araç yaşı
                <select name="en_fazla_yas"><option value="">Fark etmez</option><?php secenekler($YASLAR, $f['en_fazla_yas'], true) ?></select>
            </label>
            <label>Kilometre
                <select name="en_fazla_km"><option value="">Fark etmez</option><?php secenekler($KMLER, $f['en_fazla_km'], true) ?></select>
            </label>
        </div>
        <button type="submit">Araçları göster</button>
    </form>
</section>

<?php if ($hata): ?>
    <div class="mesaj hata"><?= e($hata) ?></div>
<?php endif; ?>

<?php if ($sonuc && $sonuc['araclar']): ?>
<section class="kart tavsiye-kart" id="tavsiye">
    <?php if (!$tavsiye): ?>
        <div class="tavsiye-davet">
            <div>
                <h2>Hangisini almalıyım?</h2>
                <p class="soluk">Yapay zeka bu listeden senin için en mantıklı 3 seçeneği ve nedenlerini yazsın.</p>
            </div>
            <a class="buton" href="?<?= e(http_build_query($istek + ['tavsiye' => 1])) ?>#tavsiye"
               onclick="this.textContent = 'Yapay zeka düşünüyor...'">Yapay zekaya sor</a>
        </div>
    <?php else: ?>
        <h2>Yapay zekanın tavsiyesi</h2>
        <ol class="tavsiye-liste">
            <?php foreach ($tavsiye['secenekler'] as $s): ?>
                <li>
                    <div class="tavsiye-ust">
                        <strong><?= e($s['marka'] . ' ' . $s['seri']) ?></strong>
                        <span class="soluk kucuk">~<?= (int) $s['model_yili'] ?> · <?= $km($s['ortanca_km']) ?> · <?= tl($s['ortanca_fiyat']) ?></span>
                        <span class="puan">Uygunluk <?= (int) $s['puan'] ?>/100</span>
                    </div>
                    <p><?= e($s['neden']) ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="aciklama"><strong>İpucu:</strong> <?= e($tavsiye['genel_ipucu']) ?></p>
        <p class="alt-not">
            Seçimi Python yaptı: uygunluk puanı = %40 tercih edilme + %35 yenilik + %25 düşük kilometre.
            <?= $tavsiye['kaynak'] === 'llm'
                ? 'Nedenleri yapay zeka (yerel dil modeli) yazdı.'
                : 'Yapay zekaya ulaşılamadığı için nedenler hazır şablonla yazıldı.' ?>
        </p>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($sonuc): ?>
<section class="kart">
    <h2>Bütçene uygun en çok tercih edilen araçlar</h2>
    <p class="soluk">
        <?= tl($sonuc['alt_sinir']) ?> ile <?= tl($sonuc['butce']) ?> arasındaki
        <strong><?= number_format($sonuc['toplam_ilan'], 0, ',', '.') ?></strong> ilan incelendi.
        Sıralama, her modelin bu aralıktaki ilan sayısına göre. Karşılaştırmak için 2-3 araç seç.
    </p>

    <?php if (!$sonuc['araclar']): ?>
        <div class="bos-durum">
            <p><strong>Bu tercihlere uyan yeterli ilan bulunamadı.</strong></p>
            <p class="soluk">Bütçeyi biraz artırmayı ya da bazı tercihleri "Fark etmez" yapmayı dene.</p>
        </div>
    <?php else: ?>
        <?php $en_yuksek = max(array_column($sonuc['araclar'], 'tercih_payi')); // çubuklar en popülere göre ölçeklenir ?>
        <div class="oneri-izgara">
            <?php foreach ($sonuc['araclar'] as $sira => $a): ?>
                <article class="oneri"
                         data-ad="<?= e($a['marka'] . ' ' . $a['seri']) ?>"
                         data-fiyat="<?= (int) $a['ortanca_fiyat'] ?>"
                         data-yil="<?= (int) $a['model_yili'] ?>"
                         data-km="<?= (int) $a['ortanca_km'] ?>"
                         data-ilan="<?= (int) $a['ilan_sayisi'] ?>"
                         data-pay="<?= e($a['tercih_payi']) ?>"
                         data-vites="<?= e($a['en_sik_vites']) ?>"
                         data-yakit="<?= e($a['en_sik_yakit']) ?>">
                    <div class="oneri-ust">
                        <span class="sira"><?= $sira + 1 ?></span>
                        <div class="oneri-ad">
                            <h3><?= e($a['marka'] . ' ' . $a['seri']) ?></h3>
                            <?php if ($a['populer_model']): ?>
                                <span class="soluk">En çok: <?= e($a['populer_model']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="oneri-fiyat"><?= tl($a['ortanca_fiyat']) ?></div>
                    <div class="soluk kucuk">bu aralıktaki ortanca ilan fiyatı</div>
                    <ul class="ozellikler">
                        <li><span>Model yılı</span><strong>~<?= (int) $a['model_yili'] ?></strong></li>
                        <li><span>Kilometre</span><strong>~<?= number_format($a['ortanca_km'], 0, ',', '.') ?></strong></li>
                        <li><span>Vites</span><strong><?= e($a['en_sik_vites']) ?></strong></li>
                        <li><span>Yakıt</span><strong><?= e($a['en_sik_yakit']) ?></strong></li>
                    </ul>
                    <div class="tercih">
                        <div class="tercih-yazi">
                            <span><?= (int) $a['ilan_sayisi'] ?> ilan</span>
                            <span>%<?= e(number_format($a['tercih_payi'], 1, ',', '')) ?> tercih payı</span>
                        </div>
                        <div class="tercih-cubuk">
                            <div style="width: <?= round(100 * $a['tercih_payi'] / $en_yuksek) ?>%"></div>
                        </div>
                    </div>

                    <?php if (!empty($a['ornek_ilanlar'])): ?>
                        <details class="ornekler">
                            <summary>Bütçene uyan örnek ilanlar (<?= count($a['ornek_ilanlar']) ?>)</summary>
                            <?php foreach ($a['ornek_ilanlar'] as $ilan): ?>
                                <div class="ornek-ilan">
                                    <div class="ornek-satir">
                                        <strong><?= (int) $ilan['yil'] ?> · <?= $km($ilan['kilometre']) ?></strong>
                                        <strong class="ornek-fiyat"><?= tl($ilan['fiyat']) ?></strong>
                                    </div>
                                    <div class="soluk kucuk">
                                        <?= e($ilan['model'] ?? '') ?> · <?= e($ilan['vites_tipi']) ?> · <?= e($ilan['yakit_tipi']) ?>
                                        <?= $ilan['renk'] ? '· ' . e($ilan['renk']) : '' ?> · <?= e($ilan['kimden']) ?>
                                    </div>
                                    <div class="kucuk">
                                        <?php if ($ilan['degisen_sayisi'] == 0 && $ilan['boyali_sayisi'] == 0): ?>
                                            <span class="rozet iyi">Boyasız, değişensiz</span>
                                        <?php else: ?>
                                            <span class="rozet uyari"><?= (int) $ilan['boyali_sayisi'] ?> boyalı, <?= (int) $ilan['degisen_sayisi'] ?> değişen</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </details>
                    <?php endif; ?>

                    <label class="karsilastir-sec">
                        <input type="checkbox" class="karsilastir-kutu"> Karşılaştırmaya ekle
                    </label>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="alt-not"><?= e($sonuc['not']) ?></p>
</section>

<!-- Karşılaştırma: seçilen kartların bilgileri tarayıcıda (JavaScript) yan yana tabloya dökülür -->
<div class="karsilastir-cubuk" id="karsilastirCubuk" hidden>
    <span id="karsilastirSayi">0 araç seçildi</span>
    <button type="button" id="karsilastirButon">Karşılaştır</button>
    <button type="button" class="buton ikincil" id="karsilastirTemizle">Temizle</button>
</div>
<section class="kart" id="karsilastirma" hidden>
    <h2>Karşılaştırma</h2>
    <div class="tablo-kaydir"><table id="karsilastirTablo"></table></div>
    <p class="alt-not">Yeşil: o satırdaki en iyi değer.</p>
</section>

<script>
(function () {
    const EN_FAZLA = 3;
    const kutular = document.querySelectorAll('.karsilastir-kutu');
    if (!kutular.length) return;
    const cubuk = document.getElementById('karsilastirCubuk');
    const sayi = document.getElementById('karsilastirSayi');
    const bolum = document.getElementById('karsilastirma');
    const tablo = document.getElementById('karsilastirTablo');

    const tl = n => Number(n).toLocaleString('tr-TR') + ' TL';
    const km = n => Number(n).toLocaleString('tr-TR') + ' km';
    // Karttan gelen yazıyı tabloya güvenle koymak için (XSS'e karşı)
    const guvenli = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    // Satırlar: başlık, karttaki veri alanı, nasıl yazılacağı, en iyisi küçük mü büyük mü
    const SATIRLAR = [
        ['Ortanca fiyat', 'fiyat', tl, 'kucuk'],
        ['Model yılı', 'yil', n => '~' + n, 'buyuk'],
        ['Kilometre', 'km', km, 'kucuk'],
        ['İlan sayısı', 'ilan', n => n, 'buyuk'],
        ['Tercih payı', 'pay', n => '%' + String(n).replace('.', ','), 'buyuk'],
        ['En sık vites', 'vites', guvenli, null],
        ['En sık yakıt', 'yakit', guvenli, null],
    ];

    function secilenler() {
        return [...kutular].filter(k => k.checked).map(k => k.closest('.oneri').dataset);
    }

    function guncelle() {
        const secim = secilenler();
        kutular.forEach(k => {
            k.closest('.oneri').classList.toggle('secildi', k.checked);
            k.disabled = !k.checked && secim.length >= EN_FAZLA;   // en fazla 3 araç
        });
        cubuk.hidden = secim.length === 0;
        sayi.textContent = secim.length + ' araç seçildi' + (secim.length < 2 ? ' (en az 2 seç)' : '');
        document.getElementById('karsilastirButon').disabled = secim.length < 2;
    }

    function tabloyuYaz() {
        const secim = secilenler();
        let html = '<thead><tr><th></th>' + secim.map(a => '<th>' + guvenli(a.ad) + '</th>').join('') + '</tr></thead><tbody>';
        for (const [baslik, alan, yaz, yon] of SATIRLAR) {
            const degerler = secim.map(a => Number(a[alan]));
            const enIyi = yon === 'kucuk' ? Math.min(...degerler) : Math.max(...degerler);
            html += '<tr><th>' + baslik + '</th>' + secim.map(a => {
                const iyi = yon && Number(a[alan]) === enIyi ? ' class="en-iyi"' : '';
                return '<td' + iyi + '>' + yaz(a[alan]) + '</td>';
            }).join('') + '</tr>';
        }
        tablo.innerHTML = html + '</tbody>';
        bolum.hidden = false;
        bolum.scrollIntoView({ behavior: 'smooth' });
    }

    kutular.forEach(k => k.addEventListener('change', guncelle));
    document.getElementById('karsilastirButon').addEventListener('click', tabloyuYaz);
    document.getElementById('karsilastirTemizle').addEventListener('click', () => {
        kutular.forEach(k => { k.checked = false; });
        bolum.hidden = true;
        guncelle();
    });
})();
</script>
<?php endif; ?>
<?php sayfa_sonu();
