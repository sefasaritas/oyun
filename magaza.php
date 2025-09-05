<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);
$mesaj = '';

// Mağaza açma işlemi
if (isset($_POST['magaza_ac'])) {
    $magaza_tur_id = $_POST['magaza_tur_id'];
    $magaza_adi = trim($_POST['magaza_adi']);
    
    // Mağaza türü bilgilerini al
    $stmt = $pdo->prepare("SELECT * FROM magaza_turleri WHERE id = ?");
    $stmt->execute([$magaza_tur_id]);
    $magaza_turu = $stmt->fetch();
    
    if ($oyuncu['para'] >= $magaza_turu['acilis_maliyeti']) {
        $pdo->beginTransaction();
        try {
            // Mağazayı oluştur
            $stmt = $pdo->prepare("INSERT INTO magazalar (oyuncu_id, magaza_tur_id, magaza_adi) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['oyuncu_id'], $magaza_tur_id, $magaza_adi]);
            $magaza_id = $pdo->lastInsertId();
            
            // Rafları oluştur
            for ($i = 1; $i <= $magaza_turu['maksimum_raf']; $i++) {
                $stmt = $pdo->prepare("INSERT INTO magaza_raflari (magaza_id, raf_numarasi) VALUES (?, ?)");
                $stmt->execute([$magaza_id, $i]);
            }
            
            // Para düş
            $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
            $stmt->execute([$magaza_turu['acilis_maliyeti'], $_SESSION['oyuncu_id']]);
            
            $pdo->commit();
            $mesaj = basariliMesaj("Mağaza başarıyla açıldı! " . formatPara($magaza_turu['acilis_maliyeti']) . " ödendi.");
            $oyuncu['para'] -= $magaza_turu['acilis_maliyeti'];
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $mesaj = hataMesaj("Mağaza açılırken hata oluştu!");
        }
    } else {
        $mesaj = hataMesaj("Yetersiz bakiye! " . formatPara($magaza_turu['acilis_maliyeti']) . " gerekli.");
    }
}

// Raf güncelleme işlemi
if (isset($_POST['raf_guncelle'])) {
    $raf_id = $_POST['raf_id'];
    $satis_fiyati = $_POST['satis_fiyati'];
    
    if ($satis_fiyati > 0) {
        $stmt = $pdo->prepare("UPDATE magaza_raflari SET satis_fiyati = ? WHERE id = ? AND magaza_id IN (SELECT id FROM magazalar WHERE oyuncu_id = ?)");
        $stmt->execute([$satis_fiyati, $raf_id, $_SESSION['oyuncu_id']]);
        $mesaj = basariliMesaj("Raf fiyatı güncellendi!");
    } else {
        $mesaj = hataMesaj("Geçerli bir fiyat girin!");
    }
}

// Satış simülasyonu (basit)
if (isset($_POST['satis_yap'])) {
    $magaza_id = $_POST['magaza_id'];
    
    // Bu mağazadaki dolu rafları al
    $stmt = $pdo->prepare("
        SELECT mr.*, u.urun_adi, u.alis_fiyati 
        FROM magaza_raflari mr
        JOIN urunler u ON mr.urun_id = u.id
        WHERE mr.magaza_id = ? AND mr.stok_miktari > 0 AND mr.satis_fiyati > 0
    ");
    $stmt->execute([$magaza_id]);
    $raflar = $stmt->fetchAll();
    
    $toplam_satis = 0;
    $satilan_urunler = [];
    
    foreach ($raflar as $raf) {
        // Rastgele satış miktarı (1-5 arası veya stoktan az)
        $satis_miktari = min(rand(1, 5), $raf['stok_miktari']);
        if ($satis_miktari > 0) {
            $satis_tutari = $satis_miktari * $raf['satis_fiyati'];
            $toplam_satis += $satis_tutari;
            
            // Stoktan düş
            $stmt = $pdo->prepare("UPDATE magaza_raflari SET stok_miktari = stok_miktari - ? WHERE id = ?");
            $stmt->execute([$satis_miktari, $raf['id']]);
            
            // Satış geçmişine ekle
            $stmt = $pdo->prepare("
                INSERT INTO satis_gecmisi (magaza_id, urun_id, satis_miktari, birim_fiyat, toplam_tutar) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$magaza_id, $raf['urun_id'], $satis_miktari, $raf['satis_fiyati'], $satis_tutari]);
            
            $satilan_urunler[] = $raf['urun_adi'] . " x" . $satis_miktari;
        }
    }
    
    if ($toplam_satis > 0) {
        // Oyuncunun parasına ekle
        $stmt = $pdo->prepare("UPDATE oyuncular SET para = para + ? WHERE id = ?");
        $stmt->execute([$toplam_satis, $_SESSION['oyuncu_id']]);
        
        // Mağaza toplam satışını güncelle
        $stmt = $pdo->prepare("UPDATE magazalar SET toplam_satis = toplam_satis + ? WHERE id = ?");
        $stmt->execute([$toplam_satis, $magaza_id]);
        
        $oyuncu['para'] += $toplam_satis;
        $mesaj = basariliMesaj("Satış tamamlandı! " . formatPara($toplam_satis) . " kazandınız. Satılan: " . implode(', ', $satilan_urunler));
    } else {
        $mesaj = uyariMesaj("Satılacak ürün bulunamadı!");
    }
}

// Mağaza türlerini al
$stmt = $pdo->query("SELECT * FROM magaza_turleri ORDER BY acilis_maliyeti");
$magaza_turleri = $stmt->fetchAll();

// Oyuncunun mağazalarını al
$stmt = $pdo->prepare("
    SELECT m.*, mt.tur_adi, mt.maksimum_raf 
    FROM magazalar m
    JOIN magaza_turleri mt ON m.magaza_tur_id = mt.id
    WHERE m.oyuncu_id = ? AND m.durum = 'aktif'
    ORDER BY m.acilis_tarihi DESC
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$magazalar = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mağaza Yönetimi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .store-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .shelf {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
            min-height: 80px;
            transition: all 0.3s;
        }
        .shelf.filled {
            border-color: #28a745;
            background-color: #f8fff8;
        }
        .shelf.empty {
            border-color: #dc3545;
            background-color: #fff8f8;
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">Ticaret Oyunu</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    Bakiye: <?php echo formatPara($oyuncu['para']); ?>
                </span>
                <a href="index.php" class="btn btn-outline-light btn-sm">Ana Sayfa</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2><i class="fas fa-store"></i> Mağaza Yönetimi</h2>
        
        <?php echo $mesaj; ?>

        <!-- Mağaza Açma Formu -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card store-card">
                    <div class="card-header bg-primary text-white">
                        <h5><i class="fas fa-plus"></i> Yeni Mağaza Aç</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Mağaza Türü</label>
                                <select name="magaza_tur_id" class="form-select" required onchange="updateCost(this)">
                                    <option value="">Seçiniz...</option>
                                    <?php foreach ($magaza_turleri as $tur): ?>
                                    <option value="<?php echo $tur['id']; ?>" 
                                            data-cost="<?php echo $tur['acilis_maliyeti']; ?>"
                                            data-shelves="<?php echo $tur['maksimum_raf']; ?>">
                                        <?php echo $tur['tur_adi']; ?> - <?php echo formatPara($tur['acilis_maliyeti']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Mağaza Adı</label>
                                <input type="text" name="magaza_adi" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i> 
                                    Seçilen mağaza türüne göre açılış maliyeti ve raf sayısı değişir.
                                </small>
                            </div>
                            <button type="submit" name="magaza_ac" class="btn btn-success">
                                <i class="fas fa-store"></i> Mağaza Aç
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Mağaza Türleri Bilgi -->
            <div class="col-md-6">
                <div class="card store-card">
                    <div class="card-header bg-info text-white">
                        <h5><i class="fas fa-info"></i> Mağaza Türleri</h5>
                    </div>
                    <div class="card-body">
                        <?php foreach ($magaza_turleri as $tur): ?>
                        <div class="border-bottom pb-2 mb-2">
                            <strong><?php echo $tur['tur_adi']; ?></strong><br>
                            <small>
                                Açılış: <?php echo formatPara($tur['acilis_maliyeti']); ?> | 
                                Günlük Kira: <?php echo formatPara($tur['gunluk_kira']); ?> | 
                                <?php echo $tur['maksimum_raf']; ?> Raf
                            </small>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mevcut Mağazalar -->
        <?php if (!empty($magazalar)): ?>
        <h4><i class="fas fa-building"></i> Mağazalarım</h4>
        <?php foreach ($magazalar as $magaza): ?>
            <?php
            // Bu mağazanın raflarını al
            $stmt = $pdo->prepare("
                SELECT mr.*, u.urun_adi, u.alis_fiyati 
                FROM magaza_raflari mr
                LEFT JOIN urunler u ON mr.urun_id = u.id
                WHERE mr.magaza_id = ?
                ORDER BY mr.raf_numarasi
            ");
            $stmt->execute([$magaza['id']]);
            $raflar = $stmt->fetchAll();
            ?>
            
            <div class="card store-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>
                        <i class="fas fa-store"></i> <?php echo htmlspecialchars($magaza['magaza_adi']); ?>
                        <small class="text-muted">(<?php echo $magaza['tur_adi']; ?>)</small>
                    </h5>
                    <div>
                        <span class="badge bg-success me-2">
                            Toplam Satış: <?php echo formatPara($magaza['toplam_satis']); ?>
                        </span>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="magaza_id" value="<?php echo $magaza['id']; ?>">
                            <button type="submit" name="satis_yap" class="btn btn-primary btn-sm">
                                <i class="fas fa-cash-register"></i> Satış Yap
                            </button>
                        </form>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php foreach ($raflar as $raf): ?>
                        <div class="col-md-4">
                            <div class="shelf <?php echo $raf['urun_id'] ? 'filled' : 'empty'; ?>">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong>Raf <?php echo $raf['raf_numarasi']; ?></strong>
                                    <?php if ($raf['urun_id']): ?>
                                        <span class="badge bg-success"><?php echo $raf['stok_miktari']; ?> adet</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Boş</span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($raf['urun_id']): ?>
                                    <div class="mt-2">
                                        <small><strong><?php echo htmlspecialchars($raf['urun_adi']); ?></strong></small><br>
                                        <small>Maliyet: <?php echo formatPara($raf['alis_fiyati']); ?></small>
                                        
                                        <form method="POST" class="mt-2">
                                            <input type="hidden" name="raf_id" value="<?php echo $raf['id']; ?>">
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="satis_fiyati" 
                                                       value="<?php echo $raf['satis_fiyati']; ?>" 
                                                       step="0.01" min="0" class="form-control" 
                                                       placeholder="Satış fiyatı">
                                                <button type="submit" name="raf_guncelle" class="btn btn-outline-primary">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            <i class="fas fa-arrow-right"></i> Lojistik Depodan ürün ekleyin
                                        </small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> Henüz hiç mağazanız yok. Yukarıdan yeni bir mağaza açabilirsiniz.
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateCost(select) {
            const option = select.options[select.selectedIndex];
            const cost = option.dataset.cost;
            const shelves = option.dataset.shelves;
            
            if (cost) {
                // Burada maliyet bilgisini gösterebiliriz
                console.log("Maliyet: " + cost + ", Raf sayısı: " + shelves);
            }
        }
    </script>
</body>
</html>