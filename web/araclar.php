<?php
require __DIR__ . '/inc/oturum.php';
$kullanici = giris_gerekli();

/** Formdan gelen boş metni NULL yapar (veritabanında "bilinmiyor" olarak saklansın). */
function bos_ise_null($deger)
{
    $deger = trim((string) $deger);
    return $deger === '' ? null : $deger;
}

/** Formdan gelen sayıyı tam sayıya çevirir, boşsa NULL yapar. */
function sayi_ya_da_null($deger)
{
    $deger = trim((string) $deger);
    return $deger === '' ? null : (int) $deger;
}

$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();

    // --- Araç silme ---
    if (($_POST['islem'] ?? '') === 'sil') {
        // WHERE'deki kullanici_id kontrolü sayesinde kimse başkasının aracını silemez
        $pdo->prepare('DELETE FROM araclar WHERE id = ? AND kullanici_id = ?')
            ->execute([(int) $_POST['arac_id'], $kullanici['id']]);
        mesaj('basari', 'Araç ve ona bağlı bakım kayıtları silindi.');
        header('Location: araclar.php');
        exit;
    }

    // --- Araç ekleme ---
    $arac = [
        'kullanici_id'   => $kullanici['id'],
        'plaka'          => bos_ise_null(mb_strtoupper($_POST['plaka'] ?? '')),
        'marka'          => trim($_POST['marka'] ?? ''),
        'seri'           => trim($_POST['seri'] ?? ''),
        'model'          => bos_ise_null($_POST['model'] ?? ''),
        'yil'            => (int) ($_POST['yil'] ?? 0),
        'kilometre'      => (int) ($_POST['kilometre'] ?? -1),
        'vites_tipi'     => bos_ise_null($_POST['vites_tipi'] ?? ''),
        'yakit_tipi'     => bos_ise_null($_POST['yakit_tipi'] ?? ''),
        'kasa_tipi'      => bos_ise_null($_POST['kasa_tipi'] ?? ''),
        'renk'           => bos_ise_null($_POST['renk'] ?? ''),
        'motor_hacmi'    => sayi_ya_da_null($_POST['motor_hacmi'] ?? ''),
        'motor_gucu'     => sayi_ya_da_null($_POST['motor_gucu'] ?? ''),
        'degisen_sayisi' => sayi_ya_da_null($_POST['degisen_sayisi'] ?? ''),
        'boyali_sayisi'  => sayi_ya_da_null($_POST['boyali_sayisi'] ?? ''),
    ];

    if ($arac['marka'] === '' || $arac['seri'] === '') {
        $hatalar[] = 'Marka ve seri zorunlu.';
    }
    if ($arac['yil'] < 1950 || $arac['yil'] > (int) date('Y')) {
        $hatalar[] = 'Model yılı 1950 ile ' . date('Y') . ' arasında olmalı.';
    }
    if ($arac['kilometre'] < 0 || $arac['kilometre'] > 1000000) {
        $hatalar[] = 'Kilometre 0 ile 1.000.000 arasında olmalı.';
    }

    if (!$hatalar) {
        $pdo->prepare(
            'INSERT INTO araclar (kullanici_id, plaka, marka, seri, model, yil, kilometre, vites_tipi,
                                  yakit_tipi, kasa_tipi, renk, motor_hacmi, motor_gucu, degisen_sayisi, boyali_sayisi)
             VALUES (:kullanici_id, :plaka, :marka, :seri, :model, :yil, :kilometre, :vites_tipi,
                     :yakit_tipi, :kasa_tipi, :renk, :motor_hacmi, :motor_gucu, :degisen_sayisi, :boyali_sayisi)'
        )->execute($arac);
        mesaj('basari', $arac['marka'] . ' ' . $arac['seri'] . ' garajına eklendi.');
        header('Location: araclar.php');
        exit;
    }
}

// Kullanıcının araçları + her birinin en son değerlemesi (alt sorgu ile)
$sorgu = $pdo->prepare(
    'SELECT a.*,
            (SELECT d.tahmini_fiyat FROM degerlemeler d
              WHERE d.arac_id = a.id ORDER BY d.id DESC LIMIT 1) AS son_deger
       FROM araclar a
      WHERE a.kullanici_id = ?
      ORDER BY a.olusturma_tarihi DESC'
);
$sorgu->execute([$kullanici['id']]);
$araclar = $sorgu->fetchAll();

$eski = $_POST;   // Hata olursa form, girilen değerlerle tekrar dolsun

// Üstteki özet için: değerlenmiş araçların toplam güncel değeri
$degerlenen = array_filter($araclar, fn($a) => $a['son_deger']);
$toplam_deger = array_sum(array_column($degerlenen, 'son_deger'));

/** Markanın baş harfi ve markaya göre sabit bir renk (her marka hep aynı renkte görünür). */
function marka_rozeti(string $marka): string
{
    $renk = crc32($marka) % 6;
    return '<span class="arac-rozet renk-' . $renk . '">' . e(mb_strtoupper(mb_substr($marka, 0, 1))) . '</span>';
}

sayfa_basi('Araçlarım');
?>
<section class="sayfa-baslik">
    <div>
        <h1>Araçlarım</h1>
        <p class="soluk">Garajındaki araçlar, son değerleri ve bakım geçmişleri.</p>
    </div>
    <a class="buton" href="#yeni-arac">+ Yeni araç ekle</a>
</section>

<div class="ozet-izgara">
    <div class="ozet"><span>Araç sayısı</span><strong><?= count($araclar) ?></strong></div>
    <div class="ozet"><span>Değerlenen araç</span><strong><?= count($degerlenen) ?></strong></div>
    <div class="ozet"><span>Garajın toplam değeri</span><strong><?= $degerlenen ? tl($toplam_deger) : '-' ?></strong></div>
</div>

<?php if (!$araclar): ?>
    <section class="kart bos-durum">
        <p><strong>Garajın şimdilik boş.</strong></p>
        <p class="soluk">Aşağıdaki formdan ilk aracını ekle ya da bir ilanı değerleyip tek tıkla garajına ekle.</p>
        <div class="butonlar" style="justify-content:center">
            <a class="buton" href="#yeni-arac">Aracımı ekle</a>
            <a class="buton ikincil" href="ilan.php">İlandan ekle</a>
        </div>
    </section>
<?php else: ?>
    <div class="arac-izgara">
        <?php foreach ($araclar as $a): ?>
            <article class="arac-kart">
                <a class="arac-kart-ust" href="arac.php?id=<?= (int) $a['id'] ?>">
                    <?= marka_rozeti($a['marka']) ?>
                    <div>
                        <h3><?= e($a['marka'] . ' ' . $a['seri']) ?></h3>
                        <span class="soluk kucuk"><?= e($a['model'] ?? '') ?></span>
                    </div>
                    <?php if ($a['plaka']): ?><span class="plaka"><?= e($a['plaka']) ?></span><?php endif; ?>
                </a>
                <div class="etiketler">
                    <span><?= (int) $a['yil'] ?></span>
                    <span><?= number_format($a['kilometre'], 0, ',', '.') ?> km</span>
                    <?php if ($a['yakit_tipi']): ?><span><?= e($a['yakit_tipi']) ?></span><?php endif; ?>
                    <?php if ($a['vites_tipi']): ?><span><?= e($a['vites_tipi']) ?></span><?php endif; ?>
                </div>
                <div class="arac-deger">
                    <?php if ($a['son_deger']): ?>
                        <span class="soluk kucuk">Son değerleme</span>
                        <strong><?= tl($a['son_deger']) ?></strong>
                    <?php else: ?>
                        <span class="soluk kucuk">Henüz değerlenmedi</span>
                        <strong class="soluk">-</strong>
                    <?php endif; ?>
                </div>
                <div class="arac-kart-alt">
                    <a class="buton" href="arac.php?id=<?= (int) $a['id'] ?>"><?= $a['son_deger'] ? 'Detay ve bakım' : 'Değerle' ?></a>
                    <form method="post" onsubmit="return confirm('Bu araç ve tüm bakım kayıtları silinsin mi?')">
                        <?= csrf_alani() ?>
                        <input type="hidden" name="islem" value="sil">
                        <input type="hidden" name="arac_id" value="<?= (int) $a['id'] ?>">
                        <button type="submit" class="buton sil" title="Aracı sil">Sil</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="kart" id="yeni-arac">
    <h2>Yeni araç ekle</h2>
    <?php foreach ($hatalar as $hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <?= csrf_alani() ?>

        <h3 class="form-bolum">1. Temel bilgiler</h3>
        <div class="form-izgara">
            <label>Marka *  <input name="marka" value="<?= e($eski['marka'] ?? '') ?>" placeholder="Renault" required></label>
            <label>Seri *   <input name="seri" value="<?= e($eski['seri'] ?? '') ?>" placeholder="Clio" required></label>
            <label>Model    <input name="model" value="<?= e($eski['model'] ?? '') ?>" placeholder="1.5 dCi Joy"></label>
            <label>Plaka    <input name="plaka" value="<?= e($eski['plaka'] ?? '') ?>" placeholder="34 ABC 123"></label>
            <label>Model yılı * <input type="number" name="yil" min="1950" max="<?= date('Y') ?>" value="<?= e($eski['yil'] ?? '') ?>" placeholder="2017" required></label>
            <label>Kilometre *  <input type="number" name="kilometre" min="0" max="1000000" value="<?= e($eski['kilometre'] ?? '') ?>" placeholder="140000" required></label>
        </div>

        <h3 class="form-bolum">2. Teknik özellikler</h3>
        <div class="form-izgara">
            <label>Vites
                <select name="vites_tipi">
                    <option value="">Seçiniz</option>
                    <?php foreach (['Düz', 'Otomatik', 'Yarı Otomatik'] as $s): ?>
                        <option <?= ($eski['vites_tipi'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Yakıt
                <select name="yakit_tipi">
                    <option value="">Seçiniz</option>
                    <?php foreach (['Benzin', 'Dizel', 'LPG & Benzin', 'Hibrit', 'Elektrik'] as $s): ?>
                        <option <?= ($eski['yakit_tipi'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Kasa tipi <input name="kasa_tipi" list="kasalar" value="<?= e($eski['kasa_tipi'] ?? '') ?>" placeholder="Sedan"></label>
            <label>Renk      <input name="renk" value="<?= e($eski['renk'] ?? '') ?>" placeholder="Beyaz"></label>
            <label>Motor hacmi (cc) <input type="number" name="motor_hacmi" value="<?= e($eski['motor_hacmi'] ?? '') ?>" placeholder="1461"></label>
            <label>Motor gücü (HP)  <input type="number" name="motor_gucu" value="<?= e($eski['motor_gucu'] ?? '') ?>" placeholder="90"></label>
        </div>

        <h3 class="form-bolum">3. Hasar durumu</h3>
        <div class="form-izgara">
            <label>Değişen parça sayısı <input type="number" name="degisen_sayisi" min="0" max="13" value="<?= e($eski['degisen_sayisi'] ?? '') ?>" placeholder="Bilmiyorsan boş bırak"></label>
            <label>Boyalı parça sayısı  <input type="number" name="boyali_sayisi" min="0" max="13" value="<?= e($eski['boyali_sayisi'] ?? '') ?>" placeholder="Bilmiyorsan boş bırak"></label>
        </div>
        <datalist id="kasalar">
            <option value="Sedan"><option value="Hatchback/5"><option value="Hatchback/3">
            <option value="Station wagon"><option value="Coupe"><option value="Cabrio">
        </datalist>
        <p class="soluk kucuk">* zorunlu alanlar. Boya/değişen bilgisini bilmiyorsan boş bırak; değerlemede "bilinmiyor" olarak ele alınır.</p>
        <button type="submit">Aracı garajıma ekle</button>
    </form>
</section>
<?php sayfa_sonu();
