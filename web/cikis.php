<?php
require __DIR__ . '/inc/oturum.php';

// Oturumdaki tüm bilgileri sil ve oturumu kapat
$_SESSION = [];
session_destroy();
header('Location: giris.php');
exit;