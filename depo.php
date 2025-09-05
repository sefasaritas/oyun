<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);
$mesaj = '';

// Pazar yerinde ürün satma işlemi
if (isset($_POST['pazara_sat'])) {
    $urun_id = $_POST['urun_id'];
    $miktar = (int)$_POST['miktar'];
    $birim_fiyat = (float)$_POST['birim_fiyat'];
    
    if ($miktar <= 0 || $birim_fiyat <= 0) {
        $mesaj = hataMesaj("Geçerli miktar ve fiyat girin!");
    } else {
        // Depoda bu üründen yeterli stok var mı kontrol et
        $stmt = $pdo->prepare("SELECT * FROM oyuncu_depolari WHERE oyuncu_id = ? AND urun_id = ?");
        $stmt->execute([$_SESSION['oyuncu_id'], $urun_id]);
        $depo_stok = $stmt->fetch();
        
        if (!$depo_stok || $depo_stok['stok_miktari'] < $miktar) {
            $mesaj = hataMesaj("Yetersiz stok! Mevcut: " . ($depo_stok ? $depo_stok['stok_miktari'] : 0) . " adet");
        } else {
            $toplam_tutar = $miktar * $birim_fiyat;
            
            $pdo->beginTransaction();
            try {
                // Depodan stok düş
                $stmt = $pdo->prepare("UPDATE oyuncu_depolari SET stok_miktari = stok_miktari - ? WHERE oyuncu_id = ? AND urun_id = ?");
                $stmt->execute([$miktar, $_SESSION['oyuncu_id'], $urun_id]);
                
                // Pazar yerinde ilan oluştur
                $stmt = $pdo->prepare("
                    INSERT INTO pazar_ilanları (satici_id, urun_id, miktar, birim_fiyat, toplam_tutar) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$_SESSION['oyuncu_id'], $urun_id, $miktar, $birim_fiyat, $toplam_tutar]);
                
                $pdo->commit();
                $mesaj = basariliMesaj("Ürün pazar yerinde satışa çıkarıldı! {$miktar} adet - " . formatPara($toplam_tutar));
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $mesaj = hataMesaj("İşlem sırasında hata oluştu!");
            }
        }
    }
}

// Pazar yerinden ürün satın alma işlemi
if (isset($_POST['pazardan_al'])) {
    $ilan_id = $_POST['ilan_id'];
    $satin_alma_miktari = (int)$_POST['satin_alma_miktari'];
    
    // İlan bilgilerini al
    $stmt = $pdo->prepare("
        SELECT pi.*, u.urun_adi, o.kullanici_adi as satici_adi 
        FROM pazar_ilanları pi
        JOIN urunler u ON pi.urun_id = u.id
        JOIN oyuncular o ON pi.satici_id = o.id
        WHERE pi.id = ? AND pi.durum = 'aktif' AND pi.satici_id != ?
    ");
    $stmt->execute([$ilan_id, $_SESSION['oyuncu_id']]);
    $ilan = $stmt->fetch();
    
    if (!$ilan) {
        $mesaj = hataMesaj("Geçersiz ilan veya kendi ilanınızı alamazsınız!");
    } elseif ($satin_alma_miktari <= 0 || $satin_alma_miktari > $ilan['miktar']) {
        $mesaj = hataMesaj("Geçersiz miktar! Mevcut: {$ilan['miktar']} adet");
    } else {
        $toplam_tutar = $satin_alma_miktari * $ilan['birim_fiyat'];
        
        if ($oyuncu['para'] >= $toplam_tutar) {
            $pdo->beginTransaction();
            try {
                // Alıcının parasını düş
                $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
                $stmt->execute([$toplam_tutar, $_SESSION['oyuncu_id']]);
                
                // Satıcının parasını artır
                $stmt = $pdo->prepare("UPDATE oyuncular SET para = para + ? WHERE id = ?");
                $stmt->execute([$toplam_tutar, $ilan['satici_id']]);
                
                // Alıcının deposuna ürün ekle
                $stmt = $pdo->prepare("
                    INSERT INTO oyuncu_depolari (oyuncu_id, urun_id, stok_miktari, ortalama_maliyet) 
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    stok_miktari = stok_miktari + VALUES(stok_miktari),
                    ortalama_maliyet = ((stok_miktari * ortalama_maliyet) + (VALUES(stok_miktari) * VALUES(ortalama_maliyet))) / (stok_miktari + VALUES(stok_miktari))
                ");
                $stmt->execute([$_SESSION['oyuncu_id'], $ilan['urun_id'], $satin_alma_miktari, $ilan['birim_fiyat']]);
                
                // Ticaret geçmişi kaydet
                $stmt = $pdo->prepare("
                    INSERT INTO ticaret_gecmisi (ilan_id, alici_id, satici_id, urun_id, miktar, birim_fiyat, toplam_tutar) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$ilan_id, $_SESSION['oyuncu_id'], $ilan['satici_id'], $ilan['urun_id'], $satin_alma_miktari, $ilan['birim_fiyat'], $toplam_tutar]);
                
                // İlanı güncelle
                if ($satin_alma_miktari == $ilan['miktar']) {
                    // Tüm miktar alındı, ilan tamamlandı
                    $stmt = $pdo->prepare("UPDATE pazar_ilanları SET durum = 'satildi' WHERE id = ?");
                    $stmt->execute([$ilan_id]);
                } else {
                    // Kısmi alım, ilandaki miktarı azalt
                    $yeni_miktar = $ilan['miktar'] - $satin_alma_miktari;
                    $yeni_toplam = $yeni_miktar * $ilan['birim_fiyat'];
                    $stmt = $pdo->prepare("UPDATE pazar_ilanları SET miktar = ?, toplam_tutar = ? WHERE id = ?");
                    $stmt->execute([$yeni_miktar, $yeni_toplam, $ilan_id]);
                }
                
                $pdo->commit();
                $oyuncu['para'] -= $toplam_tutar;
                $mesaj = basariliMesaj("{$satin_alma_miktari} adet {$ilan['urun_adi']} satın alındı! Toplam: " . formatPara($toplam_tutar));
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $mesaj = hataMesaj("Satın alma sırasında hata oluştu!");
            }
        } else {
            $mesaj = hataMesaj("Yetersiz bakiye! Gerekli: " . formatPara($toplam_tutar));
        }
    }
}

// Mağazaya ürün transfer işlemi
if (isset($_POST['magazaya_transfer'])) {
    $urun_id = $_POST['urun_id'];
    $miktar = (int)$_POST['miktar'];
    $magaza_id = $_POST['magaza_id'];
    $raf_id = $_POST['raf_id'];
    
    if ($miktar <= 0) {
        $mesaj = hataMesaj("Geçerli bir miktar girin!");
    } else {
        // Depo stoku kontrol et
        $stmt = $pdo->prepare("SELECT * FROM oyuncu_depolari WHERE oyuncu_id = ? AND urun_id = ?");
        $stmt->execute([$_SESSION['oyuncu_id'], $urun_id]);
        $depo_stok = $stmt->fetch();
        
        // Raf bilgilerini kontrol et
        $stmt = $pdo->prepare("
            SELECT mr.*, m.magaza_adi 
            FROM magaza_raflari mr
            JOIN magazalar m ON mr.magaza_id = m.id
            WHERE mr.id = ? AND m.oyuncu_id = ?
        ");
        $stmt->execute([$raf_id, $_SESSION['oyuncu_id']]);
        $raf = $stmt->fetch();
        
        if (!$depo_stok || $depo_stok['stok_miktari'] < $miktar) {
            $mesaj = hataMesaj("Yetersiz depo stoku! Mevcut: " . ($depo_stok ? $depo_stok['stok_miktari'] : 0) . " adet");
        } elseif (!$raf) {
            $mesaj = hataMesaj("Geçersiz raf seçimi!");
        } elseif ($raf['urun_id'] && $raf['urun_id'] != $urun_id) {
            $mesaj = hataMesaj("Bu rafta farklı bir ürün var!");
        } else {
            $pdo->beginTransaction();
            try {
                // Depodan stok düş
                $stmt = $pdo->prepare("UPDATE oyuncu_depolari SET stok_miktari = stok_miktari - ? WHERE oyuncu_id = ? AND urun_id = ?");
                $stmt->execute([$miktar, $_SESSION['oyuncu_id'], $urun_id]);
                
                // Rafa ürün ekle
                if ($raf['urun_id']) {
                    // Mevcut ürün varsa stok artır
                    $stmt = $pdo->prepare("UPDATE magaza_raflari SET stok_miktari = stok_miktari + ? WHERE id = ?");
                    $stmt->execute([$miktar, $raf_id]);
                } else {
                    // Boş rafa ürün yerleştir
                    $stmt = $pdo->prepare("
                        UPDATE magaza_raflari 
                        SET urun_id = ?, stok_miktari = ?, satis_fiyati = ? 
                        WHERE id = ?
                    ");
                    $urun_bilgi = $pdo->prepare("SELECT onerilen_satis_fiyati FROM urunler WHERE id = ?");
                    $urun_bilgi->execute([$urun_id]);
                    $onerilen_fiyat = $urun_bilgi->fetchColumn();
                    $stmt->execute([$urun_id, $miktar, $onerilen_fiyat, $raf_id]);
                }
                
                $pdo->commit();
                $mesaj = basariliMesaj("{$miktar} adet ürün mağazaya transfer edildi!");
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $mesaj = hataMesaj("Transfer sırasında hata oluştu!");
            }
        }
    }
}

// İlan iptal işlemi
if (isset($_POST['ilan_iptal'])) {
    $ilan_id = $_POST['ilan_id'];
    
    $stmt = $pdo->prepare("SELECT * FROM pazar_ilanları WHERE id = ? AND satici_id = ? AND durum = 'aktif'");
    $stmt->execute([$ilan_id, $_SESSION['oyuncu_id']]);
    $ilan = $stmt->fetch();
    
    if ($ilan) {
        $pdo->beginTransaction();
        try {
            // İlanı iptal et
            $stmt = $pdo->prepare("UPDATE pazar_ilanları SET durum = 'iptal' WHERE id = ?");
            $stmt->execute([$ilan_id]);
            
            // Ürünü depoya geri ekle
            $stmt = $pdo->prepare("
                UPDATE oyuncu_depolari 
                SET stok_miktari = stok_miktari + ? 
                WHERE oyuncu_id = ? AND urun_id = ?
            ");
            $stmt->execute([$ilan['miktar'], $_SESSION['oyuncu_id'], $ilan['urun_id']]);
            
            $pdo->commit();
            $mesaj = basariliMesaj("İlan iptal edildi ve ürün depoya geri eklendi!");
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $mesaj = hataMesaj("İptal işlemi sırasında hata oluştu!");
        }
    }
}

// Oyuncunun depo stoklarını al
$stmt = $pdo->prepare("
    SELECT od.*, u.urun_adi, k.kategori_adi 
    FROM oyuncu_depolari od
    JOIN urunler u ON od.urun_id = u.id
    JOIN urun_kategorileri k ON u.kategori_id = k.id
    WHERE od.oyuncu_id = ? AND od.stok_miktari > 0
    ORDER BY k.kategori_adi, u.urun_adi
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$depo_stoklari = $stmt->fetchAll();

// Pazar yeri ilanlarını al (kendi ilanları hariç)
$stmt = $pdo->prepare("
    SELECT pi.*, u.urun_adi, k.kategori_adi, o.kullanici_adi as satici_adi 
    FROM pazar_ilanları pi
    JOIN urunler u ON pi.urun_id = u.id
    JOIN urun_kategorileri k ON u.kategori_id = k.id
    JOIN oyuncular o ON pi.satici_id = o.id
    WHERE pi.durum = 'aktif' AND pi.satici_id != ?
    ORDER BY pi.ilan_tarihi DESC
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$pazar_ilanları = $stmt->fetchAll();

// Oyuncunun kendi ilanlarını al
$stmt = $pdo->prepare("
    SELECT pi.*, u.urun_adi 
    FROM pazar_ilanları pi
    JOIN urunler u ON pi.urun_id = u.id
    WHERE pi.satici_id = ? AND pi.durum = 'aktif'
    ORDER BY pi.ilan_tarihi DESC
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$kendi_ilanları = $stmt->fetchAll();

// Oyuncunun mağazalarını al
$stmt = $pdo->prepare("SELECT * FROM magazalar WHERE oyuncu_id = ? AND durum = 'aktif' ORDER BY magaza_adi");
$stmt->execute([$_SESSION['oyuncu_id']]);
$magazalar = $stmt->fetchAll();

// Son ticaret işlemlerini al
$stmt = $pdo->prepare("
    SELECT tg.*, u.urun_adi, alici.kullanici_adi as alici_adi, satici.kullanici_adi as satici_adi 
    FROM ticaret_gecmisi tg
    JOIN urunler u ON tg.urun_id = u.id
    JOIN oyuncular alici ON tg.alici_id = alici.id
    JOIN oyuncular satici ON tg.satici_id = satici.id
    WHERE tg.alici_id = ? OR tg.satici_id = ?
    ORDER BY tg.ticaret_tarihi DESC
    LIMIT 10
");
$stmt->execute([$_SESSION['oyuncu_id'], $_SESSION['oyuncu_id']]);
$son_ticaretler = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Depo ve Pazar Yeri</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .market-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .market-card:hover {
            transform: translateY(-2px);
        }
        .stock-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
        }
        .marketplace-card {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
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
        <h2><i class="fas fa-warehouse"></i> Depo ve Pazar Yeri</h2>
        
        <?php echo $mesaj; ?>

        <!-- Depo Stoklarım -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card stock-card">
                    <div class="card-header">
                        <h5><i class="fas fa-boxes"></i> Depo Stoklarım</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($depo_stoklari)): ?>
                            <p class="text-center">Deponuzda ürün bulunmamaktadır. Tesislerinizden ürün üretin!</p>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($depo_stoklari as $stok): ?>
                                <div class="col-md-6 col-lg-4 mb-3">
                                    <div class="card bg-white text-dark">
                                        <div class="card-body">
                                            <h6><?php echo htmlspecialchars($stok['urun_adi']); ?></h6>
                                            <p class="mb-2">
                                                <small>Kategori: <?php echo htmlspecialchars($stok['kategori_adi']); ?></small><br>
                                                <strong>Stok: <?php echo $stok['stok_miktari']; ?> adet</strong><br>
                                                <small>Ort. Maliyet: <?php echo formatPara($stok['ortalama_maliyet']); ?></small>
                                            </p>
                                            
                                            <!-- Pazara Sat Formu -->
                                            <form method="POST"