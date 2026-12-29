<?php
require __DIR__ . '/inc/oturum.php';
require __DIR__ . '/inc/api.php';
$kullanici = giris_gerekli();

// veritabanındaki ENUM ile aynı liste
const ISLEM_TURLERI = ['Periyodik bakım', 'Yağ değişimi', 'Lastik', 'Fren',
                       'Kaporta/Boya', 'Kaporta koruma', 'Parça değişimi', 'Diğer'];

$arac_id = (int) ($_GET['id'] ?? 0);

// Araç sadece sahibine gösterilir: başkasının araç numarasını yazan "bulunamadı" görür
$sorgu = $pdo->prepare('SELECT * FROM araclar WHERE id = ? AND kullanici_id = ?');
$sorgu->execute([$arac_id, $kullanici['id']]);
$arac = $sorgu->fetch();

if (!$arac) {
    http_response_code(404);
    sayfa_basi('Araç bulunamadı');
    echo '<section class="kart"><h1>Araç bulunamadı</h1><p><a href="araclar.php">Araçlarıma dön</a></p></section>';
    sayfa_sonu();
    exit;
}

$bu_sayfa = 'arac.php?id=' . $arac_id;
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kontrol();
    $islem = $_POST['islem'] ?? '';

    // --- Değerleme: PHP -> Python API (Random Forest + LLM) -> MySQL ---
    if ($islem === 'degerle') {
        try {
            $sonuc = api_istek('/aciklama', arac_api_verisi($arac));
            $pdo->prepare('INSERT INTO degerlemeler (arac_id, tahmini_fiyat, alt_sinir, ust_sinir, aciklama)
                           VALUES (?, ?, ?, ?, ?)')
                ->execute([$arac_id, $sonuc['tahmini_fiyat'], $sonuc['alt_sinir'],
                           $sonuc['ust_sinir'], $sonuc['aciklama'] ?? null]);
            mesaj('basari', 'Değerleme tamamlandı.');
        } catch (RuntimeException $hata) {
            mesaj('hata', $hata->getMessage());
        }
        header('Location: ' . $bu_sayfa);
        exit;
    }

    // --- Bakım kaydı ekleme ---
    if ($islem === 'bakim_ekle') {
        $tarih      = $_POST['tarih'] ?? '';
        $kilometre  = (int) ($_POST['kilometre'] ?? -1);
        $islem_turu = $_POST['islem_turu'] ?? '';
        $aciklama   = trim($_POST['aciklama'] ?? '');
        $servis     = trim($_POST['servis'] ?? '');
        $tutar      = trim($_POST['tutar'] ?? '');

        $tarih_nesnesi = DateTime::createFromFormat('Y-m-d', $tarih);
        if (!$tarih_nesnesi || $tarih_nesnesi > new DateTime()) {
            $hatalar[] = 'Geçerli ve ileri bir tarih olmayan bir tarih girin.';
        }
        if ($kilometre < 0 || $kilometre > 1000000) {
            $hatalar[] = 'Kilometre 0 ile 1.000.000 arasında olmalı.';
        }
        if (!in_array($islem_turu, ISLEM_TURLERI, true)) {
            $hatalar[] = 'Geçerli bir işlem türü seçin.';
        }
        if ($tutar !== '' && (!is_numeric($tutar) || $tutar < 0)) {
            $hatalar[] = 'Tutar pozitif bir sayı olmalı.';
        }

        if (!$hatalar) {
            $pdo->prepare('INSERT INTO bakim_kayitlari (arac_id, tarih, kilometre, islem_turu, aciklama, tutar, servis)
                           VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$arac_id, $tarih, $kilometre, $islem_turu,
                           $aciklama ?: null, $tutar === '' ? null : $tutar, $servis ?: null]);

            // Bakımdaki km aracın kayıtlı km'sinden büyükse aracın km'sini güncelle:
            // böylece bir sonraki değerleme güncel kilometreyle yapılır
            if ($kilometre > (int) $arac['kilometre']) {
                $pdo->prepare('UPDATE araclar SET kilometre = ? WHERE id = ?')->execute([$kilometre, $arac_id]);
            }
            mesaj('basari', 'Bakım kaydı eklendi.');
            header('Location: ' . $bu_sayfa);
            exit;
        }
    }

    // --- Bakım kaydı silme (sadece kendi aracının kaydını silebilir) ---
    if ($islem === 'bakim_sil') {
        $pdo->prepare('DELETE b FROM bakim_kayitlari b
                         JOIN araclar a ON a.id = b.arac_id
                        WHERE b.id = ? AND a.kullanici_id = ?')
            ->execute([(int) $_POST['bakim_id'], $kullanici['id']]);
        mesaj('basari', 'Bakım kaydı silindi.');
        header('Location: ' . $bu_sayfa);
        exit;
    }
}

// Sayfada gösterilecek veriler
$sorgu = $pdo->prepare('SELECT * FROM bakim_kayitlari WHERE arac_id = ? ORDER BY tarih DESC, id DESC');
$sorgu->execute([$arac_id]);
$bakimlar = $sorgu->fetchAll();
$toplam_harcama = array_sum(array_map(fn($b) => (float) $b['tutar'], $bakimlar));

$sorgu = $pdo->prepare('SELECT * FROM degerlemeler WHERE arac_id = ? ORDER BY id DESC');
$sorgu->execute([$arac_id]);
$degerlemeler = $sorgu->fetchAll();
$son_degerleme = $degerlemeler[0] ?? null;

$eski = $_POST;
$son_bakim = $bakimlar[0] ?? null;
// Değer geçmişi grafiği için: eskiden yeniye sıralı, çubuk boyu en yüksek değere göre
$gecmis = array_reverse($degerlemeler);
$en_yuksek_deger = $gecmis ? max(array_column($gecmis, 'tahmini_fiyat')) : 1;

/** Araç bilgisi kutucuğu: boşsa "-" yazar. */
function bilgi_kutusu(string $etiket, $deger): string
{
    $deger = ($deger === null || $deger === '') ? '-' : $deger;
    return '<div class="bilgi"><span>' . e($etiket) . '</span><strong>' . e($deger) . '</strong></div>';
}

sayfa_basi($arac['marka'] . ' ' . $arac['seri']);
?>
<a class="geri" href="araclar.php">&larr; Araçlarım</a>

<section class="kart arac-baslik">
    <div class="arac-baslik-ust">
        <span class="arac-rozet buyuk renk-<?= crc32($arac['marka']) % 6 ?>"><?= e(mb_strtoupper(mb_substr($arac['marka'], 0, 1))) ?></span>
        <div>
            <h1><?= e($arac['marka'] . ' ' . $arac['seri']) ?></h1>
            <span class="soluk"><?= e($arac['model'] ?? '') ?></span>
        </div>
        <span class="plaka"><?= e($arac['plaka'] ?? 'Plakasız') ?></span>
    </div>
    <div class="bilgi-izgara">
        <?= bilgi_kutusu('Model yılı', $arac['yil']) ?>
        <?= bilgi_kutusu('Kilometre', number_format($arac['kilometre'], 0, ',', '.') . ' km') ?>
        <?= bilgi_kutusu('Vites', $arac['vites_tipi']) ?>
        <?= bilgi_kutusu('Yakıt', $arac['yakit_tipi']) ?>
        <?= bilgi_kutusu('Kasa', $arac['kasa_tipi']) ?>
        <?= bilgi_kutusu('Renk', $arac['renk']) ?>
        <?= bilgi_kutusu('Motor', $arac['motor_hacmi'] ? $arac['motor_hacmi'] . ' cc' . ($arac['motor_gucu'] ? ' · ' . $arac['motor_gucu'] . ' HP' : '') : null) ?>
        <?= bilgi_kutusu('Boya / değişen', ($arac['degisen_sayisi'] === null && $arac['boyali_sayisi'] === null)
                ? 'Belirtilmemiş'
                : (int) $arac['boyali_sayisi'] . ' boyalı, ' . (int) $arac['degisen_sayisi'] . ' değişen') ?>
    </div>
</section>

<div class="iki-sutun">
    <section class="kart deger-kart">
        <h2>Piyasa değeri</h2>
        <?php if ($son_degerleme): ?>
            <div class="fiyat"><?= tl($son_degerleme['tahmini_fiyat']) ?></div>
            <div class="aralik">
                <span><?= tl($son_degerleme['alt_sinir']) ?></span>
                <div class="aralik-cubuk"><div class="aralik-nokta"></div></div>
                <span><?= tl($son_degerleme['ust_sinir']) ?></span>
            </div>
            <p class="soluk kucuk">Olası aralık · <?= date('d.m.Y H:i', strtotime($son_degerleme['olusturma_tarihi'])) ?></p>
            <?php if ($son_degerleme['aciklama']): ?>
                <div class="aciklama"><strong>Yapay zeka yorumu:</strong> <?= nl2br(e($son_degerleme['aciklama'])) ?></div>
            <?php endif; ?>
        <?php else: ?>
            <div class="bos-durum kucuk-bos">
                <p><strong>Bu araç henüz değerlenmedi.</strong></p>
                <p class="soluk">Değerle'ye bas; model fiyatı hesaplasın, yapay zeka açıklasın.</p>
            </div>
        <?php endif; ?>

        <form method="post" onsubmit="this.querySelector('button').disabled = true;
                                      this.querySelector('button').textContent = 'Değerleniyor, lütfen bekleyin...';">
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="degerle">
            <div class="butonlar">
                <button type="submit"><?= $son_degerleme ? 'Yeniden değerle' : 'Değerle' ?></button>
            </div>
        </form>
        <p class="alt-not kucuk">Fiyatı makine öğrenmesi modeli (Random Forest) hesaplar, açıklamayı yapay zeka yazar.
            Tahminler Haziran 2025 ilan fiyatlarına dayanır. İşlem 10–20 saniye sürebilir.</p>

        <?php if (count($degerlemeler) > 1): ?>
            <h3>Değer geçmişi</h3>
            <div class="gecmis-grafik">
                <?php foreach ($gecmis as $d): ?>
                    <div class="gecmis-sutun" title="<?= e(tl($d['tahmini_fiyat'])) ?>">
                        <span class="gecmis-deger"><?= number_format($d['tahmini_fiyat'] / 1000, 0, ',', '.') ?>B</span>
                        <div class="gecmis-cubuk" style="height: <?= max(8, round(100 * $d['tahmini_fiyat'] / $en_yuksek_deger)) ?>%"></div>
                        <span class="gecmis-tarih"><?= date('d.m', strtotime($d['olusturma_tarihi'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="alt-not kucuk">B = bin TL. Kilometre arttıkça (bakım kayıtlarıyla güncellenir) değer düşer.</p>
        <?php endif; ?>
    </section>

    <section class="kart">
        <h2>Bakım özeti</h2>
        <div class="ozet-izgara dikey">
            <div class="ozet"><span>Bakım kaydı</span><strong><?= count($bakimlar) ?></strong></div>
            <div class="ozet"><span>Toplam harcama</span><strong><?= tl($toplam_harcama) ?></strong></div>
            <div class="ozet"><span>Son bakım</span>
                <strong><?= $son_bakim ? date('d.m.Y', strtotime($son_bakim['tarih'])) : '-' ?></strong>
                <?php if ($son_bakim): ?>
                    <span class="soluk kucuk"><?= e($son_bakim['islem_turu']) ?> · <?= number_format($son_bakim['kilometre'], 0, ',', '.') ?> km</span>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<section class="kart">
    <h2>Bakım geçmişi</h2>
    <?php if (!$bakimlar): ?>
        <p class="soluk">Henüz bakım kaydı yok. İlk kaydı aşağıdan ekleyebilirsin.</p>
    <?php else: ?>
        <ul class="zaman-cizelgesi">
            <?php foreach ($bakimlar as $b): ?>
                <li>
                    <div class="zaman-nokta"></div>
                    <div class="zaman-icerik">
                        <div class="zaman-ust">
                            <strong><?= e($b['islem_turu']) ?></strong>
                            <?php if ($b['tutar'] !== null): ?><span class="zaman-tutar"><?= tl($b['tutar']) ?></span><?php endif; ?>
                        </div>
                        <div class="soluk kucuk">
                            <?= date('d.m.Y', strtotime($b['tarih'])) ?> · <?= number_format($b['kilometre'], 0, ',', '.') ?> km
                            <?= $b['servis'] ? ' · ' . e($b['servis']) : '' ?>
                        </div>
                        <?php if ($b['aciklama']): ?><p><?= e($b['aciklama']) ?></p><?php endif; ?>
                    </div>
                    <form method="post" onsubmit="return confirm('Bu bakım kaydı silinsin mi?')">
                        <?= csrf_alani() ?>
                        <input type="hidden" name="islem" value="bakim_sil">
                        <input type="hidden" name="bakim_id" value="<?= (int) $b['id'] ?>">
                        <button type="submit" class="buton sil kucuk-buton" title="Kaydı sil">Sil</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h3 class="form-bolum">Bakım kaydı ekle</h3>
    <?php foreach ($hatalar as $hata): ?>
        <div class="mesaj hata"><?= e($hata) ?></div>
    <?php endforeach; ?>
    <form method="post">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="bakim_ekle">
        <div class="form-izgara">
            <label>Tarih * <input type="date" name="tarih" max="<?= date('Y-m-d') ?>" value="<?= e($eski['tarih'] ?? date('Y-m-d')) ?>" required></label>
            <label>Kilometre * <input type="number" name="kilometre" min="0" max="1000000" value="<?= e($eski['kilometre'] ?? $arac['kilometre']) ?>" required></label>
            <label>İşlem türü *
                <select name="islem_turu" required>
                    <?php foreach (ISLEM_TURLERI as $tur): ?>
                        <option <?= ($eski['islem_turu'] ?? '') === $tur ? 'selected' : '' ?>><?= e($tur) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tutar (TL) <input type="number" name="tutar" min="0" step="0.01" value="<?= e($eski['tutar'] ?? '') ?>"></label>
            <label>Servis <input name="servis" value="<?= e($eski['servis'] ?? '') ?>" placeholder="Yetkili servis"></label>
            <label>Açıklama <input name="aciklama" maxlength="255" value="<?= e($eski['aciklama'] ?? '') ?>" placeholder="Yağ ve filtre değişimi"></label>
        </div>
        <button type="submit">Bakım kaydını ekle</button>
    </form>
</section>
<?php sayfa_sonu();
