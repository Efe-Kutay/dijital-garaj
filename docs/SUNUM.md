# Sunum notları

## Başlatma

XAMPP'ten Apache ve MySQL'i aç, Ollama açık olsun.

Terminal 1 (API, kapatma):
```
.\venv\Scripts\Activate.ps1
uvicorn api.main:app --reload
```

Terminal 2:
```
.\venv\Scripts\Activate.ps1
chcp 65001
```

Site: http://localhost/arac-degerleme/web/giris.php
API: http://127.0.0.1:8000/docs

## Proje

```
git log --oneline
ollama list
```

Model sonuçları:
```
Get-Content ml\models\metrikler.json -Encoding UTF8
```

Modeli yeniden eğitme (1-2 dk):
```
python ml/train.py
```

## API

```
curl.exe http://127.0.0.1:8000/
curl.exe -X POST http://127.0.0.1:8000/tahmin -H "Content-Type: application/json" --data-binary "@docs/demo/clio.json"
curl.exe -X POST http://127.0.0.1:8000/ilan-oku -H "Content-Type: application/json" --data-binary "@docs/demo/ilan.json"
```

## Veritabanı

MySQL bu bilgisayarda 3308 portunda.

```
C:\xampp\mysql\bin\mysql.exe -u root -P 3308 -h 127.0.0.1 --default-character-set=utf8mb4 arac_degerleme
```

Bağlandıktan sonra:
```
SHOW TABLES;
DESCRIBE araclar;
SELECT ad_soyad, eposta, sifre_hash FROM kullanicilar;
SELECT * FROM degerlemeler ORDER BY id DESC LIMIT 5;
SELECT * FROM bakim_kayitlari;
exit
```

## Hata olursa

- Site "API'ye ulaşılamadı" diyorsa: Terminal 1'de uvicorn'u tekrar başlat
- Açıklama hep aynı cümle: Ollama kapalı
- Not Found: Apache kapalı
