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

sayfa_basi($arac['marka'] . ' ' . $arac['seri']);
?>
<p><a href="araclar.php">&larr; Araçlarım</a></p>

<section class="kart">
    <h1><?= e($arac['marka'] . ' ' . $arac['seri']) ?> <span class="soluk"><?= e($arac['model']) ?></span></h1>
    <p class="soluk">
        <?= e($arac['plaka'] ?? 'Plakasız') ?> ·
        <?= (int) $arac['yil'] ?> model ·
        <?= number_format($arac['kilometre'], 0, ',', '.') ?> km
        <?= $arac['vites_tipi'] ? ' · ' . e($arac['vites_tipi']) : '' ?>
        <?= $arac['yakit_tipi'] ? ' · ' . e($arac['yakit_tipi']) : '' ?>
        <?= $arac['renk'] ? ' · ' . e($arac['renk']) : '' ?>
    </p>
    <p class="soluk">
        Boya/değişen:
        <?php if ($arac['degisen_sayisi'] === null && $arac['boyali_sayisi'] === null): ?>
            belirtilmemiş
        <?php else: ?>
            <?= (int) $arac['degisen_sayisi'] ?> değişen, <?= (int) $arac['boyali_sayisi'] ?> boyalı
        <?php endif; ?>
    </p>
</section>

<section class="kart">
    <h2>Piyasa değeri</h2>
    <?php if ($son_degerleme): ?>
        <div class="fiyat"><?= tl($son_degerleme['tahmini_fiyat']) ?></div>
        <p class="soluk">
            Olası aralık: <?= tl($son_degerleme['alt_sinir']) ?> – <?= tl($son_degerleme['ust_sinir']) ?> ·
            <?= date('d.m.Y H:i', strtotime($son_degerleme['olusturma_tarihi'])) ?>
        </p>
        <?php if ($son_degerleme['aciklama']): ?>
            <div class="aciklama"><?= nl2br(e($son_degerleme['aciklama'])) ?></div>
        <?php endif; ?>
    <?php else: ?>
        <p class="soluk">Bu araç henüz değerlenmedi.</p>
    <?php endif; ?>

    <form method="post" onsubmit="this.querySelector('button').disabled = true;
                                  this.querySelector('button').textContent = 'Değerleniyor, lütfen bekleyin...';">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="degerle">
        <div class="butonlar">
            <button type="submit"><?= $son_degerleme ? 'Yeniden değerle' : 'Değerle' ?></button>
        </div>
    </form>
    <p class="soluk">Fiyatı makine öğrenmesi modeli (Random Forest) hesaplar, açıklamayı yapay zeka yazar.
        Tahminler Haziran 2025 ilan fiyatlarına dayanır. İşlem 10–20 saniye sürebilir.</p>

    <?php if (count($degerlemeler) > 1): ?>
        <h3>Değer geçmişi</h3>
        <table>
            <thead><tr><th>Tarih</th><th>Tahmini değer</th><th>Aralık</th></tr></thead>
            <tbody>
            <?php foreach ($degerlemeler as $d): ?>
                <tr>
                    <td><?= date('d.m.Y H:i', strtotime($d['olusturma_tarihi'])) ?></td>
                    <td><?= tl($d['tahmini_fiyat']) ?></td>
                    <td class="soluk"><?= tl($d['alt_sinir']) ?> – <?= tl($d['ust_sinir']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="kart">
    <h2>Bakım geçmişi</h2>
    <?php if (!$bakimlar): ?>
        <p class="soluk">Henüz bakım kaydı yok.</p>
    <?php else: ?>
        <p class="soluk"><?= count($bakimlar) ?> kayıt · toplam harcama <?= tl($toplam_harcama) ?></p>
        <table>
            <thead>
                <tr><th>Tarih</th><th>Km</th><th>İşlem</th><th>Açıklama</th><th>Servis</th><th>Tutar</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($bakimlar as $b): ?>
                <tr>
                    <td><?= date('d.m.Y', strtotime($b['tarih'])) ?></td>
                    <td><?= number_format($b['kilometre'], 0, ',', '.') ?></td>
                    <td><?= e($b['islem_turu']) ?></td>
                    <td><?= e($b['aciklama'] ?? '') ?></td>
                    <td><?= e($b['servis'] ?? '') ?></td>
                    <td><?= $b['tutar'] !== null ? tl($b['tutar']) : '' ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Bu bakım kaydı silinsin mi?')">
                            <?= csrf_alani() ?>
                            <input type="hidden" name="islem" value="bakim_sil">
                            <input type="hidden" name="bakim_id" value="<?= (int) $b['id'] ?>">
                            <button type="submit" class="buton ikincil">Sil</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3>Bakım kaydı ekle</h3>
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