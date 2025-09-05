<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);
$mesaj = '';

// Tesis kurma işlemi
if (isset($_POST['tesis_kur'])) {
    $urun_id = $_POST['urun_id'];
    $tesis_adi = trim($_POST['tesis_adi']);
    $kapasite = (int)$_POST['kapasite'];
    
    if ($kapasite < 10 || $kapasite > 1000) {
        $mesaj = hataMesaj("Kapasite 10-1000 arasında olmalıdır!");
    } else {
        // Ürün bilgilerini al
        $stmt = $pdo->prepare("SELECT * FROM urunler WHERE id = ?");
        $stmt->execute([$urun_id]);
        $urun = $stmt->fetch();
        
        // Bu ürün için zaten tesis var mı kontrol et
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM uretim_tesisleri WHERE oyuncu_id = ? AND urun_id = ?");
        $stmt->execute([$_SESSION['oyuncu_id'], $urun_id]);
        $mevcut_tesis = $stmt->fetchColumn();
        
        if ($mevcut_tesis > 0) {
            $mesaj = hataMesaj("Bu ürün için zaten bir tesisiniz var!");
        } else {
            // Tesis maliyeti hesapla (kapasite * temel_maliyet * 50)
            $acilis_maliyeti = $kapasite * $urun['temel_maliyet'] * 50;
            $birim_uretim_maliyeti = $urun['temel_maliyet'] * 0.8; // %20 indirim
            
            if ($oyuncu['para'] >= $acilis_maliyeti) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO uretim_tesisleri (oyuncu_id, urun_id, tesis_adi, acilis_maliyeti, gunluk_uretim_kapasitesi, birim_uretim_maliyeti) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $_SESSION['oyuncu_id'], 
                        $urun_id, 
                        $tesis_adi, 
                        $acilis_maliyeti, 
                        $kapasite, 
                        $birim_uretim_maliyeti
                    ]);
                    
                    // Para düş
                    $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
                    $stmt->execute([$acilis_maliyeti, $_SESSION['oyuncu_id']]);
                    
                    $oyuncu['para'] -= $acilis_maliyeti;
                    $mesaj = basariliMesaj("Tesis kuruldu! Maliyet: " . formatPara($acilis_maliyeti) . 
                                         " - Günlük Kapasite: {$kapasite} - Birim Maliyet: " . formatPara($birim_uretim_maliyeti));
                    
                } catch (Exception $e) {
                    $mesaj = hataMesaj("Tesis kurulurken hata oluştu!");
                }
            } else {
                $mesaj = hataMesaj("Yetersiz bakiye! Gerekli: " . formatPara($acilis_maliyeti));
            }
        }
    }
}

// Üretim yapma işlemi
if (isset($_POST['uretim_yap'])) {
    $tesis_id = $_POST['tesis_id'];
    $uretim_miktari = (int)$_POST['uretim_miktari'];
    
    // Tesis bilgilerini al
    $stmt = $pdo->prepare("
        SELECT ut.*, u.urun_adi 
        FROM uretim_tesisleri ut
        JOIN urunler u ON ut.urun_id = u.id
        WHERE ut.id = ? AND ut.oyuncu_id = ? AND ut.durum = 'aktif'
    ");
    $stmt->execute([$tesis_id, $_SESSION['oyuncu_id']]);
    $tesis = $stmt->fetch();
    
    if (!$tesis) {
        $mesaj = hataMesaj("Geçersiz tesis seçimi!");
    } elseif ($uretim_miktari <= 0 || $uretim_miktari > $tesis['gunluk_uretim_kapasitesi']) {
        $mesaj = hataMesaj("Üretim miktarı 1-{$tesis['gunluk_uretim_kapasitesi']} arasında olmalıdır!");
    } else {
        $toplam_maliyet = $uretim_miktari * $tesis['birim_uretim_maliyeti'];
        
        if ($oyuncu['para'] >= $toplam_maliyet) {
            $pdo->beginTransaction();
            try {
                // Para düş
                $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
                $stmt->execute([$toplam_maliyet, $_SESSION['oyuncu_id']]);
                
                // Depoya ürün ekle
                $stmt = $pdo->prepare("
                    INSERT INTO oyuncu_depolari (oyuncu_id, urun_id, stok_miktari, ortalama_maliyet) 
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    stok_miktari = stok_miktari + VALUES(stok_miktari),
                    ortalama_maliyet = ((stok_miktari * ortalama_maliyet) + (VALUES(stok_miktari) * VALUES(ortalama_maliyet))) / (stok_miktari + VALUES(stok_miktari))
                ");
                $stmt->execute([$_SESSION['oyuncu_id'], $tesis['urun_id'], $uretim_miktari, $tesis['birim_uretim_maliyeti']]);
                
                // Üretim geçmişi kaydet
                $stmt = $pdo->prepare("
                    INSERT INTO uretim_gecmisi (tesis_id, uretilen_miktar, toplam_maliyet) 
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$tesis_id, $uretim_miktari, $toplam_maliyet]);
                
                $pdo->commit();
                $oyuncu['para'] -= $toplam_maliyet;
                $mesaj = basariliMesaj("{$uretim_miktari} adet {$tesis['urun_adi']} üretildi! Maliyet: " . formatPara($toplam_maliyet));
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $mesaj = hataMesaj("Üretim sırasında hata oluştu!");
            }
        } else {
            $mesaj = hataMesaj("Yetersiz bakiye! Gerekli: " . formatPara($toplam_maliyet));
        }
    }
}

// Ürün kategorilerini al
$stmt = $pdo->query("SELECT * FROM urun_kategorileri ORDER BY kategori_adi");
$kategoriler = $stmt->fetchAll();

// Seçili kategoriye göre ürünleri al
$kategori_id = isset($_GET['kategori']) ? $_GET['kategori'] : '';
$where_clause = $kategori_id ? "WHERE u.kategori_id = ?" : "";
$params = $kategori_id ? [$kategori_id] : [];

$stmt = $pdo->prepare("
    SELECT u.*, k.kategori_adi 
    FROM urunler u
    JOIN urun_kategorileri k ON u.kategori_id = k.id
    {$where_clause}
    ORDER BY k.kategori_adi, u.urun_adi
");
$stmt->execute($params);
$urunler = $stmt->fetchAll();

// Oyuncunun tesislerini al
$stmt = $pdo->prepare("
    SELECT ut.*, u.urun_adi, k.kategori_adi 
    FROM uretim_tesisleri ut
    JOIN urunler u ON ut.urun_id = u.id
    JOIN urun_kategorileri k ON u.kategori_id = k.id
    WHERE ut.oyuncu_id = ?
    ORDER BY ut.acilis_tarihi DESC
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$tesisler = $stmt->fetchAll();

// Son üretimler
$stmt = $pdo->prepare("
    SELECT ug.*, ut.tesis_adi, u.urun_adi 
    FROM uretim_gecmisi ug
    JOIN uretim_tesisleri ut ON ug.tesis_id = ut.id
    JOIN urunler u ON ut.urun_id = u.id
    WHERE ut.oyuncu_id = ?
    ORDER BY ug.uretim_tarihi DESC
    LIMIT 10
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$son_uretimler = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Üretim Tesisleri</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .facility-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .facility-card:hover {
            transform: translateY(-5px);
        }
        .production-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">🏪 İş Simülasyonu</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    Bakiye: <?php echo formatPara($oyuncu['para']); ?>
                </span>
                <a href="index.php" class="btn btn-outline-light btn-sm">Ana Sayfa</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2><i class="fas fa-industry"></i> Üretim Tesisleri</h2>
        
        <?php echo $mesaj; ?>

        <!-- Kategori Filtreleme -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h5><i class="fas fa-filter"></i> Kategori Filtresi</h5>
                        <div class="btn-group flex-wrap" role="group">
                            <a href="tesisler.php" class="btn <?php echo !$kategori_id ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                Tümü
                            </a>
                            <?php foreach ($kategoriler as $kategori): ?>
                            <a href="tesisler.php?kategori=<?php echo $kategori['id']; ?>" 
                               class="btn <?php echo $kategori_id == $kategori['id'] ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tesis Kurma Bölümü -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card facility-card">
                    <div class="card-header bg-success text-white">
                        <h5><i class="fas fa-plus"></i> Yeni Tesis Kur</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($urunler as $urun): ?>
                                <?php
                                // Bu ürün için tesis var mı kontrol et
                                $stmt = $pdo->prepare("SELECT COUNT(*) FROM uretim_tesisleri WHERE oyuncu_id = ? AND urun_id = ?");
                                $stmt->execute([$_SESSION['oyuncu_id'], $urun['id']]);
                                $tesis_var = $stmt->fetchColumn() > 0;
                                ?>
                                
                                <div class="col-md-6 col-lg-4 mb-3">
                                    <div class="card <?php echo $tesis_var ? 'border-success' : ''; ?>">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="card-title"><?php echo htmlspecialchars($urun['urun_adi']); ?></h6>
                                                <span class="badge bg-secondary"><?php echo htmlspecialchars($urun['kategori_adi']); ?></span>
                                            </div>
                                            
                                            <?php if ($tesis_var): ?>
                                                <div class="alert alert-success alert-sm">
                                                    <i class="fas fa-check"></i> Tesis mevcut
                                                </div>
                                            <?php else: ?>
                                                <div class="mb-3">
                                                    <small>Temel Maliyet: <?php echo formatPara($urun['temel_maliyet']); ?></small><br>
                                                    <small>Üretim Maliyeti: <?php echo formatPara($urun['temel_maliyet'] * 0.8); ?></small>
                                                </div>
                                                
                                                <form method="POST">
                                                    <input type="hidden" name="urun_id" value="<?php echo $urun['id']; ?>">
                                                    
                                                    <div class="mb-2">
                                                        <label class="form-label form-label-sm">Tesis Adı</label>
                                                        <input type="text" name="tesis_adi" class="form-control form-control-sm" 
                                                               value="<?php echo htmlspecialchars($urun['urun_adi']); ?> Fabrikası" required>
                                                    </div>
                                                    
                                                    <div class="mb-2">
                                                        <label class="form-label form-label-sm">Günlük Kapasite</label>
                                                        <input type="number" name="kapasite" class="form-control form-control-sm" 
                                                               min="10" max="1000" value="50" required 
                                                               onchange="calculateCost(this, <?php echo $urun['temel_maliyet']; ?>)">
                                                    </div>
                                                    
                                                    <div class="mb-2">
                                                        <small class="text-muted">
                                                            Kurulum Maliyeti: <span id="cost_<?php echo $urun['id']; ?>">
                                                                <?php echo formatPara(50 * $urun['temel_maliyet'] * 50); ?>
                                                            </span>
                                                        </small>
                                                    </div>
                                                    
                                                    <button type="submit" name="tesis_kur" class="btn btn-success btn-sm w-100">
                                                        <i class="fas fa-industry"></i> Tesis Kur
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mevcut Tesisler -->
        <?php if (!empty($tesisler)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card facility-card">
                    <div class="card-header bg-primary text-white">
                        <h5><i class="fas fa-industry"></i> Tesislerim</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($tesisler as $tesis): ?>
                            <div class="col-md-6 mb-4">
                                <div class="card production-card">
                                    <div class="card-body">
                                        <h6><?php echo htmlspecialchars($tesis['tesis_adi']); ?></h6>
                                        <p class="mb-2"><?php echo htmlspecialchars($tesis['urun_adi']); ?></p>
                                        
                                        <div class="row mb-3">
                                            <div class="col-6">
                                                <small>Günlük Kapasite:</small><br>
                                                <strong><?php echo $tesis['gunluk_uretim_kapasitesi']; ?> adet</strong>
                                            </div>
                                            <div class="col-6">
                                                <small>Birim Maliyet:</small><br>
                                                <strong><?php echo formatPara($tesis['birim_uretim_maliyeti']); ?></strong>
                                            </div>
                