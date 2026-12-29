# Yapay Zeka Destekli Araç Değerleme ve Bakım Takip Platformu

İkinci el araçlar için web tabanlı bir "dijital garaj". Kullanıcılar araçlarını kaydeder, bakım geçmişlerini tutar ve araçlarının güncel piyasa değerini yapay zeka ile öğrenir. Bir ikinci el ilanının metnini yapıştırarak ilandaki aracın da değerini tahmin ettirebilirler.

Bitirme projesi · Bilgisayar Mühendisliği · 2026-2027 Güz · Efe Kutay Eryılmaz

## Özellikler

- **Kayıt ve giriş:** Şifreler hash'lenerek saklanır. Formlar CSRF'ye, sorgular SQL injection'a karşı korunur.
- **Dijital garaj:** Araç ekleme, listeleme ve silme.
- **Bakım takibi:** Periyodik bakım, yağ değişimi, kaporta koruma gibi kayıtlar ve toplam harcama. Bakımda girilen km, aracın km'sini günceller.
- **Fiyat değerlemesi:** Random Forest modeli fiyatı tahmin eder. Her değerleme saklanır ve değer geçmişi görüntülenebilir.
- **Yapay zeka açıklaması:** Yerel bir LLM (Ollama, qwen2.5:7b) tahmini sade bir Türkçeyle açıklar.
- **İlandan değerleme:** LLM serbest ilan metninden araç bilgilerini çıkarır, model fiyatı tahmin eder, araç tek tıkla garaja eklenir.

## Mimari

```
Tarayıcı ──> PHP (XAMPP / Apache) ──SQL──> MySQL
                  │
                  └──HTTP + JSON──> Python FastAPI ──> Random Forest modeli (scikit-learn)
                                          └──────────> Ollama (qwen2.5:7b, yerel LLM)
```

- **PHP:** Kullanıcı arayüzü, oturum yönetimi, veritabanı işlemleri.
- **Python (FastAPI):** Fiyat tahmini ve LLM işlemleri. PHP bu servise HTTP üzerinden JSON gönderir.
- **İş bölümü:** Fiyatı her zaman makine öğrenmesi modeli verir. LLM sadece dil işini yapar: ilan metnini okur ve tahmini açıklar.

## Teknolojiler

| Katman | Teknoloji |
| --- | --- |
| Arayüz | HTML, CSS, JavaScript |
| Sunucu | PHP 8.2 (XAMPP, Apache) |
| Veritabanı | MySQL / MariaDB (PDO, prepared statements) |
| Makine öğrenmesi | Python, pandas, scikit-learn (Random Forest) |
| API | FastAPI, Uvicorn, Pydantic |
| LLM | Ollama, qwen2.5:7b (yerel, ücretsiz) |

## Klasör yapısı

```
arac-degerleme/
├── api/
│   ├── main.py            # FastAPI: /tahmin, /ilan-oku, /aciklama
│   └── llm.py             # Ollama ile ilan okuma ve açıklama
├── db/
│   └── schema.sql         # Veritabanı şeması (4 tablo)
├── ml/
│   ├── 01_veri_inceleme.ipynb  # Veri inceleme ve temizleme
│   ├── train.py           # Model eğitimi ve karşılaştırma
│   └── models/metrikler.json   # Model başarı ölçüleri
├── web/
│   ├── inc/               # Veritabanı bağlantısı, oturum, API köprüsü
│   ├── assets/style.css
│   ├── index.php, kayit.php, giris.php, cikis.php
│   ├── araclar.php        # Araç listesi ve ekleme
│   ├── arac.php           # Araç detayı, değerleme, bakım kayıtları
│   └── ilan.php           # İlandan değerleme
└── requirements.txt
```

## Kurulum

Gerekenler: Python 3.11 veya üstü, XAMPP (PHP 8.2 ve MySQL), [Ollama](https://ollama.com), Git.

### 1. Projeyi indir ve Python ortamını kur

```powershell
git clone https://github.com/Efe-Kutay/arac-degerleme.git
cd arac-degerleme
python -m venv venv
.\venv\Scripts\Activate.ps1
pip install -r requirements.txt
```

### 2. Veriyi indir ve modeli eğit

1. Kaggle'dan [Used Car Prices Dataset (Turkey - arabam.com)](https://www.kaggle.com/datasets/mehmettanriverdi/used-car-prices-dataset-turkey-arabam-com) veri setini indir.
2. `car_price_prediction.csv` dosyasını `ml/data/raw/` klasörüne koy.
3. `ml/01_veri_inceleme.ipynb` notebook'unu aç ve **Run All** ile çalıştır. Temiz veri `ml/data/processed/arac_temiz.csv` olarak kaydedilir.
4. Modeli eğit:

```powershell
python ml/train.py
```

Model `ml/models/fiyat_modeli.joblib` olarak kaydedilir. Veri ve model dosyası lisans ve boyut nedeniyle repoda yoktur.

### 3. LLM'i kur

```powershell
ollama pull qwen2.5:7b
```

### 4. Python API'yi başlat

```powershell
uvicorn api.main:app --reload
```

Test sayfası: http://127.0.0.1:8000/docs

### 5. Veritabanını kur

XAMPP'te Apache ve MySQL'i başlat. Sonra phpMyAdmin'de **SQL** sekmesine `db/schema.sql` dosyasının içeriğini yapıştırıp çalıştır, ya da komut satırından:

```powershell
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < db\schema.sql"
```

MySQL'in portu 3306 değilse `web/inc/db.php` dosyasındaki `$DB_PORT` satırını değiştir (geliştirme bilgisayarında 3308).

### 6. Web uygulamasını aç

Projeyi XAMPP'in `htdocs` klasörüne kopyala ya da bir bağlantı (junction) oluştur:

```powershell
New-Item -ItemType Junction -Path "C:\xampp\htdocs\arac-degerleme" -Target "$PWD"
```

Tarayıcıda aç: http://localhost/arac-degerleme/web/kayit.php

## Model sonuçları

Veri: arabam.com, Haziran 2025, 50.755 ilan. Temizlik sonrası 49.923 ilan. %80 eğitim, %20 test.

| Model | R2 | Ortalama hata (MAE) | Ortalama yüzde hata (MAPE) |
| --- | --- | --- | --- |
| **Random Forest** (seçilen) | **0,949** | **74.283 TL** | **%10,68** |
| Çoklu Doğrusal Regresyon | 0,904 | 84.386 TL | %11,20 |
| Karar Ağacı | 0,920 | 97.232 TL | %13,65 |

## API uç noktaları

| Uç nokta | Ne yapar |
| --- | --- |
| `GET /` | API durumu, kullanılan modeller ve başarı ölçüleri |
| `POST /tahmin` | Araç bilgilerinden fiyat tahmini ve aralığı |
| `POST /ilan-oku` | Serbest ilan metninden araç bilgilerini çıkarır ve fiyat tahmini yapar |
| `POST /aciklama` | Fiyat tahmini ve Türkçe açıklama |

## Güvenlik

- Şifreler `password_hash` ile saklanır, `password_verify` ile doğrulanır.
- Tüm SQL sorguları prepared statement ile yazılmıştır (SQL injection koruması).
- Ekrana yazılan her veri `htmlspecialchars` ile kaçırılır (XSS koruması).
- Her formda CSRF token'ı vardır.
- Kullanıcılar yalnızca kendi araçlarını görebilir ve değiştirebilir.

## Kısıtlar

- Fiyatlar Haziran 2025 ilan fiyatlarına dayanır, enflasyona göre güncellenmez.
- Veri ilan fiyatıdır, gerçekleşen satış fiyatı değildir.
- Tramer (hasar kaydı) tutarı veride yoktur. Sadece boyalı ve değişen parça sayısı kullanılır.
- LLM küçük bir yerel modeldir. Bu yüzden sayısal bilgiler ve boya/değişen yorumu kurallarla yazılır, LLM'in çıktısı dil kontrolünden geçirilir ve LLM'e ulaşılamazsa şablon bir açıklama kullanılır.
