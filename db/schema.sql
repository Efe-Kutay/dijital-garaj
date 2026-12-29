-- Dijital Garaj: Yapay Zeka Destekli Araç Fiyat Tahmini, Bütçe Önerisi ve Bakım Takip Platformu
-- Veritabanı şeması (MySQL / MariaDB, XAMPP)

CREATE DATABASE IF NOT EXISTS dijital_garaj
  CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
USE dijital_garaj;

-- Platformu kullanan kişiler. Şifre düz metin olarak değil, hash olarak saklanır.
CREATE TABLE IF NOT EXISTS kullanicilar (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  ad_soyad         VARCHAR(100) NOT NULL,
  eposta           VARCHAR(150) NOT NULL UNIQUE,
  sifre_hash       VARCHAR(255) NOT NULL,
  olusturma_tarihi DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Kullanıcının dijital garajındaki araçlar. Sütunlar ML modelinin girdileriyle aynı.
CREATE TABLE IF NOT EXISTS araclar (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  kullanici_id     INT NOT NULL,
  plaka            VARCHAR(15),
  marka            VARCHAR(50)  NOT NULL,
  seri             VARCHAR(50)  NOT NULL,
  model            VARCHAR(100),
  yil              SMALLINT     NOT NULL,
  kilometre        INT          NOT NULL,
  vites_tipi       VARCHAR(20),
  yakit_tipi       VARCHAR(20),
  kasa_tipi        VARCHAR(30),
  renk             VARCHAR(30),
  motor_hacmi      INT,
  motor_gucu       INT,
  degisen_sayisi   TINYINT,
  boyali_sayisi    TINYINT,
  olusturma_tarihi DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Her aracın bakım, onarım ve kaporta koruma geçmişi
CREATE TABLE IF NOT EXISTS bakim_kayitlari (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  arac_id          INT  NOT NULL,
  tarih            DATE NOT NULL,
  kilometre        INT  NOT NULL,
  islem_turu       ENUM('Periyodik bakım', 'Yağ değişimi', 'Lastik', 'Fren',
                        'Kaporta/Boya', 'Kaporta koruma', 'Parça değişimi', 'Diğer') NOT NULL,
  aciklama         VARCHAR(255),
  tutar            DECIMAL(10,2),
  servis           VARCHAR(100),
  olusturma_tarihi DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (arac_id) REFERENCES araclar(id) ON DELETE CASCADE,
  INDEX idx_arac_tarih (arac_id, tarih)
) ENGINE=InnoDB;

-- Yapılan her fiyat değerlemesi saklanır: aracın değer geçmişi izlenebilir
CREATE TABLE IF NOT EXISTS degerlemeler (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  arac_id          INT NOT NULL,
  tahmini_fiyat    DECIMAL(12,2) NOT NULL,
  alt_sinir        DECIMAL(12,2),
  ust_sinir        DECIMAL(12,2),
  aciklama         TEXT,
  olusturma_tarihi DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (arac_id) REFERENCES araclar(id) ON DELETE CASCADE
) ENGINE=InnoDB;