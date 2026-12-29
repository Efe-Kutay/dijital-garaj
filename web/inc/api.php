<?php
// PHP ile Python FastAPI servisi arasındaki köprü.

/** Python API'ye JSON isteği gönderir, cevabı dizi olarak döndürür. */
function api_istek(string $yol, array $veri, int $zaman_asimi = 120): array
{
    $baglam = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/json\r\n",
        'content'       => json_encode($veri, JSON_UNESCAPED_UNICODE),
        'timeout'       => $zaman_asimi,   // LLM cevabı birkaç saniye sürebilir
        'ignore_errors' => true,           // Hata kodlarında da cevabın gövdesini oku
    ]]);

    $cevap = @file_get_contents(API_ADRESI . $yol, false, $baglam);
    if ($cevap === false) {
        throw new RuntimeException('Python API servisine ulaşılamadı. uvicorn çalışıyor mu?');
    }

    // HTTP durum kodunu oku (200 = başarılı)
    $durum = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $eslesme)) {
        $durum = (int) $eslesme[1];
    }

    $json = json_decode($cevap, true);
    if ($durum >= 400 || !is_array($json)) {
        $detay = 'Beklenmeyen bir cevap geldi.';
        if (is_array($json) && isset($json['detail'])) {
            $detay = is_string($json['detail']) ? $json['detail'] : 'Araç bilgileri modelin kabul ettiği aralıkta değil.';
        }
        throw new RuntimeException("Değerleme yapılamadı ($durum): $detay");
    }
    return $json;
}

/** Veritabanındaki araç satırını API'nin beklediği biçime çevirir. Boş alanlar gönderilmez. */
function arac_api_verisi(array $arac): array
{
    $metin_alanlari = ['marka', 'seri', 'model', 'vites_tipi', 'yakit_tipi', 'kasa_tipi', 'renk'];
    $sayi_alanlari  = ['yil', 'kilometre', 'motor_hacmi', 'motor_gucu', 'degisen_sayisi', 'boyali_sayisi'];

    $veri = [];
    foreach ($metin_alanlari as $alan) {
        if ($arac[$alan] !== null && $arac[$alan] !== '') {
            $veri[$alan] = $arac[$alan];
        }
    }
    foreach ($sayi_alanlari as $alan) {
        if ($arac[$alan] !== null) {
            $veri[$alan] = (int) $arac[$alan];
        }
    }
    return $veri;
}