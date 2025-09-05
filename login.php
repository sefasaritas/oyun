<?php
require_once 'config.php';

$hata = '';
$basari = '';

// Kayıt işlemi
if (isset($_POST['kayit'])) {
    $kullanici_adi = trim($_POST['kullanici_adi']);
    $email = trim($_POST['email']);
    $sifre = $_POST['sifre'];
    $sifre_tekrar = $_POST['sifre_tekrar'];
    
    if ($sifre !== $sifre_tekrar) {
        $hata = "Şifreler eşleşmiyor!";
    } elseif (strlen($sifre) < 6) {
        $hata = "Şifre en az 6 karakter olmalıdır!";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO oyuncular (kullanici_adi, email, sifre) VALUES (?, ?, ?)");
            $stmt->execute([$kullanici_adi, $email, password_hash($sifre, PASSWORD_DEFAULT)]);
            $basari = "Kayıt başarılı! Giriş yapabilirsiniz.";
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $hata = "Bu kullanıcı adı veya email zaten kullanılıyor!";
            } else {
                $hata = "Kayıt sırasında hata oluştu!";
            }
        }
    }
}

// Giriş işlemi
if (isset($_POST['giris'])) {
    $kullanici_adi = trim($_POST['kullanici_adi']);
    $sifre = $_POST['sifre'];
    
    $stmt = $pdo->prepare("SELECT * FROM oyuncular WHERE kullanici_adi = ?");
    $stmt->execute([$kullanici_adi]);
    $oyuncu = $stmt->fetch();
    
    if ($oyuncu && password_verify($sifre, $oyuncu['sifre'])) {
        $_SESSION['oyuncu_id'] = $oyuncu['id'];
        $_SESSION['kullanici_adi'] = $oyuncu['kullanici_adi'];
        
        // Son giriş zamanını güncelle
        $stmt = $pdo->prepare("UPDATE oyuncular SET son_giris = NOW() WHERE id = ?");
        $stmt->execute([$oyuncu['id']]);
        
        header("Location: index.php");
        exit();
    } else {
        $hata = "Kullanıcı adı veya şifre hatalı!";
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İş Simülasyon Oyunu - Giriş</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .login-container {
            max-width: 500px;
            margin: 50px auto;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="login-container">
            <div class="card">
                <div class="card-body p-5">
                    <h2 class="text-center mb-4">Ticaret Oyunu</h2>
                    
                    <?php if ($hata): ?>
                        <?php echo hataMesaj($hata); ?>
                    <?php endif; ?>
                    
                    <?php if ($basari): ?>
                        <?php echo basariliMesaj($basari); ?>
                    <?php endif; ?>
                    
                    <!-- Nav tabs -->
                    <ul class="nav nav-tabs justify-content-center mb-4" role="tablist">
                        <li class="nav-item" role="presentation">
                            <a class="nav-link active" data-bs-toggle="tab" href="#giris" role="tab">Giriş Yap</a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link" data-bs-toggle="tab" href="#kayit" role="tab">Kayıt Ol</a>
                        </li>
                    </ul>
                    
                    <!-- Tab content -->
                    <div class="tab-content">
                        <!-- Giriş Tab -->
                        <div class="tab-pane fade show active" id="giris" role="tabpanel">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Kullanıcı Adı</label>
                                    <input type="text" name="kullanici_adi" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Şifre</label>
                                    <input type="password" name="sifre" class="form-control" required>
                                </div>
                                <button type="submit" name="giris" class="btn btn-primary w-100">Giriş Yap</button>
                            </form>
                        </div>
                        
                        <!-- Kayıt Tab -->
                        <div class="tab-pane fade" id="kayit" role="tabpanel">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Kullanıcı Adı</label>
                                    <input type="text" name="kullanici_adi" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Şifre</label>
                                    <input type="password" name="sifre" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Şifre Tekrar</label>
                                    <input type="password" name="sifre_tekrar" class="form-control" required>
                                </div>
                                <button type="submit" name="kayit" class="btn btn-success w-100">Kayıt Ol</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>