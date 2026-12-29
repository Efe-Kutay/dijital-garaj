<?php
// Veritabanı bağlantısı (PDO). Tüm sayfalar bu dosyayı kullanır.
$DB_HOST = '127.0.0.1';
$DB_PORT = 3308;   // XAMPP MySQL bu bilgisayarda 3308 portunda çalışıyor (3306 başka bir MySQL'de)
$DB_NAME = 'arac_degerleme';
$DB_USER = 'root';
$DB_PASS = '';     // XAMPP'te root kullanıcısının şifresi varsayılan olarak boş

$pdo = new PDO(
    "mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // Hata olursa sessiz kalma, hata fırlat
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // Sonuçları dizi olarak getir
        PDO::ATTR_EMULATE_PREPARES   => false,                   // Gerçek prepared statement (SQL injection koruması)
    ]
);