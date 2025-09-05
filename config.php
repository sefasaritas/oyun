<?php
// Veritabanı bağlantı ayarları
define('DB_HOST', 'localhost');
define('DB_USER', 'oyun_db');
define('DB_PASS', 'B5ZzSJGY6XcPAAHS');
define('DB_NAME', 'oyun_db');

// Veritabanı bağlantısı
try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Veritabanı bağlantı hatası: " . $e->getMessage());
}

// Oturum kontrolü
session_start();

function kullaniciKontrol() {
    if (!isset($_SESSION['oyuncu_id'])) {
        header("Location: login.php");
        exit();
    }
}

function oyuncuBilgileri($pdo, $oyuncu_id) {
    $stmt = $pdo->prepare("SELECT * FROM oyuncular WHERE id = ?");
    $stmt->execute([$oyuncu_id]);
    return $stmt->fetch();
}

function formatPara($miktar) {
    return number_format($miktar, 2, ',', '.') . ' ₺';
}

function basariliMesaj($mesaj) {
    return "<div class='alert alert-success'>$mesaj</div>";
}

function hataMesaj($mesaj) {
    return "<div class='alert alert-danger'>$mesaj</div>";
}

function uyariMesaj($mesaj) {
    return "<div class='alert alert-warning'>$mesaj</div>";
}
?>