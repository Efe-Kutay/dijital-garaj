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

sayfa_basi('Araçlarım');
?>
<section class="kart">
    <h1>Araçlarım</h1>
    <?php if (!$araclar): ?>
        <p class="soluk">Henüz araç eklemedin. Aşağıdaki formdan ilk aracını ekleyebilirsin.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Araç</th><th>Plaka</th><th>Yıl</th><th>Kilometre</th><th>Son değer</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($araclar as $a): ?>
                <tr>
                    <td><a href="arac.php?id=<?= (int) $a['id'] ?>">
                        <strong><?= e($a['marka'] . ' ' . $a['seri']) ?></strong> <?= e($a['model']) ?>
                    </a></td>
                    <td><?= e($a['plaka'] ?? '-') ?></td>
                    <td><?= (int) $a['yil'] ?></td>
                    <td><?= number_format($a['kilometre'], 0, ',', '.') ?> km</td>
                    <td><?= $a['son_deger'] ? tl($a['son_deger']) : '<span class="soluk">Değerlenmedi</span>' ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Bu araç ve tüm bakım kayıtları silinsin mi?')">
                            <?= csrf_alani() ?>
                            <input type="hidden" name="islem" value="sil">
                            <input type="hidden" name="arac_id" value="<?= (int) $a['id'] ?>">
                            <button type="submit" class="buton ikincil">Sil</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="kart">
    <h2>Yeni araç ekle</h2>
    <?php foreach ($hatalar as $hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <?= csrf_alani() ?>
        <div class="form-izgara">
            <label>Marka *  <input name="marka" value="<?= e($eski['marka'] ?? '') ?>" placeholder="Renault" required></label>
            <label>Seri *   <input name="seri" value="<?= e($eski['seri'] ?? '') ?>" placeholder="Clio" required></label>
            <label>Model    <input name="model" value="<?= e($eski['model'] ?? '') ?>" placeholder="1.5 dCi Joy"></label>
            <label>Plaka    <input name="plaka" value="<?= e($eski['plaka'] ?? '') ?>" placeholder="34 ABC 123"></label>
            <label>Model yılı * <input type="number" name="yil" min="1950" max="<?= date('Y') ?>" value="<?= e($eski['yil'] ?? '') ?>" required></label>
            <label>Kilometre *  <input type="number" name="kilometre" min="0" max="1000000" value="<?= e($eski['kilometre'] ?? '') ?>" required></label>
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
                       <label>Değişen parça sayısı <input type="number" name="degisen_sayisi" min="0" max="13" value="<?= e($eski['degisen_sayisi'] ?? '') ?>"></label>
            <label>Boyalı parça sayısı  <input type="number" name="boyali_sayisi" min="0" max="13" value="<?= e($eski['boyali_sayisi'] ?? '') ?>"></label>
        </div>
        <datalist id="kasalar">
            <option value="Sedan"><option value="Hatchback/5"><option value="Hatchback/3">
            <option value="Station wagon"><option value="Coupe"><option value="Cabrio">
        </datalist>
        <p class="soluk">* zorunlu alanlar. Boya/değişen bilgisini bilmiyorsan boş bırak; değerlemede "bilinmiyor" olarak ele alınır.</p>
        <button type="submit">Aracı ekle</button>
    </form>
</section>
<?php sayfa_sonu();
      