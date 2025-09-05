<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);
$mesaj = '';

// Kredi başvurusu
if (isset($_POST['kredi_basvur'])) {
    $kredi_miktari = (float)$_POST['kredi_miktari'];
    $vade_ay = (int)$_POST['vade_ay'];
    
    if ($kredi_miktari <= 0 || $vade_ay <= 0) {
        $mesaj = hataMesaj("Geçerli bir kredi miktarı ve vade girin!");
    } else {
        // Mevcut aktif kredi kontrol et
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM krediler WHERE oyuncu_id = ? AND durum = 'aktif'");
        $stmt->execute([$_SESSION['oyuncu_id']]);
        $aktif_kredi_sayisi = $stmt->fetchColumn();
        
        if ($aktif_kredi_sayisi >= 3) {
            $mesaj = hataMesaj("En fazla 3 aktif krediniz olabilir!");
        } else {
            // Kredi skoru kontrolü ve faiz oranı belirleme
            $kredi_skoru = $oyuncu['kredi_skoru'];
            $faiz_orani = 0;
            $onaylanacak_miktar = $kredi_miktari;
            
            if ($kredi_skoru >= 750) {
                $faiz_orani = 1.5; // %1.5 aylık
                $max_kredi = 100000;
            } elseif ($kredi_skoru >= 600) {
                $faiz_orani = 2.0; // %2.0 aylık  
                $max_kredi = 50000;
            } elseif ($kredi_skoru >= 450) {
                $faiz_orani = 3.0; // %3.0 aylık
                $max_kredi = 25000;
            } else {
                $mesaj = hataMesaj("Kredi skorunuz yetersiz! Minimum 450 puan gerekli.");
                $max_kredi = 0;
            }
            
            if ($max_kredi > 0) {
                if ($kredi_miktari > $max_kredi) {
                    $onaylanacak_miktar = $max_kredi;
                    $mesaj = uyariMesaj("Kredi miktarı düşürüldü. Maksimum limit: " . formatPara($max_kredi));
                }
                
                // Aylık ödeme hesapla (basit faiz)
                $aylik_faiz = $onaylanacak_miktar * ($faiz_orani / 100);
                $aylik_anapara = $onaylanacak_miktar / $vade_ay;
                $aylik_odeme = $aylik_anapara + $aylik_faiz;
                
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO krediler (oyuncu_id, kredi_miktari, faiz_orani, vade_ay, aylik_odeme, kalan_borc) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $_SESSION['oyuncu_id'], 
                        $onaylanacak_miktar, 
                        $faiz_orani, 
                        $vade_ay, 
                        $aylik_odeme, 
                        $onaylanacak_miktar
                    ]);
                    
                    // Oyuncunun parasına ekle
                    $stmt = $pdo->prepare("UPDATE oyuncular SET para = para + ? WHERE id = ?");
                    $stmt->execute([$onaylanacak_miktar, $_SESSION['oyuncu_id']]);
                    
                    // Kredi skorunu güncelle (kredi çekmek skoru biraz düşürür)
                    $yeni_skor = max(300, $oyuncu['kredi_skoru'] - 20);
                    $stmt = $pdo->prepare("UPDATE oyuncular SET kredi_skoru = ? WHERE id = ?");
                    $stmt->execute([$yeni_skor, $_SESSION['oyuncu_id']]);
                    
                    $oyuncu['para'] += $onaylanacak_miktar;
                    $oyuncu['kredi_skoru'] = $yeni_skor;
                    
                    $mesaj = basariliMesaj("Kredi onaylandı! " . formatPara($onaylanacak_miktar) . " hesabınıza aktarıldı. Aylık ödeme: " . formatPara($aylik_odeme));
                    
                } catch (Exception $e) {
                    $mesaj = hataMesaj("Kredi işlemi sırasında hata oluştu!");
                }
            }
        }
    }
}

// Kredi ödemesi
if (isset($_POST['kredi_ode'])) {
    $kredi_id = (int)$_POST['kredi_id'];
    $odeme_miktari = (float)$_POST['odeme_miktari'];
    
    if ($odeme_miktari <= 0) {
        $mesaj = hataMesaj("Geçerli bir ödeme miktarı girin!");
    } else {
        // Kredi bilgilerini al
        $stmt = $pdo->prepare("SELECT * FROM krediler WHERE id = ? AND oyuncu_id = ? AND durum = 'aktif'");
        $stmt->execute([$kredi_id, $_SESSION['oyuncu_id']]);
        $kredi = $stmt->fetch();
        
        if (!$kredi) {
            $mesaj = hataMesaj("Geçersiz kredi seçimi!");
        } elseif ($oyuncu['para'] < $odeme_miktari) {
            $mesaj = hataMesaj("Yetersiz bakiye!");
        } else {
            $pdo->beginTransaction();
            try {
                // Ödeme miktarını kalan borçtan düş
                $yeni_kalan_borc = max(0, $kredi['kalan_borc'] - $odeme_miktari);
                
                if ($yeni_kalan_borc <= 0) {
                    // Kredi tamamen ödendi
                    $stmt = $pdo->prepare("UPDATE krediler SET kalan_borc = 0, durum = 'odendi' WHERE id = ?");
                    $stmt->execute([$kredi_id]);
                    
                    // Kredi skorunu artır
                    $yeni_skor = min(850, $oyuncu['kredi_skoru'] + 50);
                    $stmt = $pdo->prepare("UPDATE oyuncular SET kredi_skoru = ? WHERE id = ?");
                    $stmt->execute([$yeni_skor, $_SESSION['oyuncu_id']]);
                    
                    $mesaj = basariliMesaj("Kredi tamamen ödendi! Kredi skorunuz arttı.");
                    $oyuncu['kredi_skoru'] = $yeni_skor;
                } else {
                    // Kısmi ödeme
                    $stmt = $pdo->prepare("UPDATE krediler SET kalan_borc = ? WHERE id = ?");
                    $stmt->execute([$yeni_kalan_borc, $kredi_id]);
                    
                    // Kredi skorunu biraz artır
                    $yeni_skor = min(850, $oyuncu['kredi_skoru'] + 10);
                    $stmt = $pdo->prepare("UPDATE oyuncular SET kredi_skoru = ? WHERE id = ?");
                    $stmt->execute([$yeni_skor, $_SESSION['oyuncu_id']]);
                    
                    $mesaj = basariliMesaj("Ödeme yapıldı! Kalan borç: " . formatPara($yeni_kalan_borc));
                    $oyuncu['kredi_skoru'] = $yeni_skor;
                }
                
                // Oyuncunun parasından düş
                $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
                $stmt->execute([$odeme_miktari, $_SESSION['oyuncu_id']]);
                
                $oyuncu['para'] -= $odeme_miktari;
                $pdo->commit();
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $mesaj = hataMesaj("Ödeme sırasında hata oluştu!");
            }
        }
    }
}

// Aktif kredileri al
$stmt = $pdo->prepare("SELECT * FROM krediler WHERE oyuncu_id = ? AND durum = 'aktif' ORDER BY basvuru_tarihi DESC");
$stmt->execute([$_SESSION['oyuncu_id']]);
$aktif_krediler = $stmt->fetchAll();

// Kredi geçmişini al
$stmt = $pdo->prepare("SELECT * FROM krediler WHERE oyuncu_id = ? ORDER BY basvuru_tarihi DESC LIMIT 10");
$stmt->execute([$_SESSION['oyuncu_id']]);
$kredi_gecmisi = $stmt->fetchAll();

// Kredi limiti hesapla
function kredilimit($kredi_skoru) {
    if ($kredi_skoru >= 750) return 100000;
    if ($kredi_skoru >= 600) return 50000;
    if ($kredi_skoru >= 450) return 25000;
    return 0;
}

function faizOrani($kredi_skoru) {
    if ($kredi_skoru >= 750) return 1.5;
    if ($kredi_skoru >= 600) return 2.0;
    if ($kredi_skoru >= 450) return 3.0;
    return 0;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banka Sistemi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .bank-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .credit-score {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
        }
        .score-excellent { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .score-good { background: linear-gradient(135deg, #ffc107 0%, #ff8f00 100%) !important; }
        .score-fair { background: linear-gradient(135deg, #ff9800 0%, #ff5722 100%) !important; }
        .score-poor { background: linear-gradient(135deg, #f44336 0%, #e91e63 100%) !important; }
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
        <h2><i class="fas fa-university"></i> Banka Sistemi</h2>
        
        <?php echo $mesaj; ?>

        <!-- Kredi Skoru Kartı -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card credit-score <?php 
                    echo $oyuncu['kredi_skoru'] >= 750 ? 'score-excellent' : 
                        ($oyuncu['kredi_skoru'] >= 600 ? 'score-good' : 
                        ($oyuncu['kredi_skoru'] >= 450 ? 'score-fair' : 'score-poor')); 
                ?>">
                    <div class="card-body text-center">
                        <i class="fas fa-star fa-3x mb-3"></i>
                        <h3>Kredi Skorunuz</h3>
                        <h1 class="display-4"><?php echo $oyuncu['kredi_skoru']; ?></h1>
                        <p class="mb-0">
                            <?php 
                            if ($oyuncu['kredi_skoru'] >= 750) echo "Mükemmel";
                            elseif ($oyuncu['kredi_skoru'] >= 600) echo "İyi";
                            elseif ($oyuncu['kredi_skoru'] >= 450) echo "Orta";
                            else echo "Düşük";
                            ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card bank-card">
                    <div class="card-body">
                        <h5><i class="fas fa-info-circle"></i> Kredi Bilgileri</h5>
                        <table class="table table-sm">
                            <tr>
                                <td>Kredi Limitiniz:</td>
                                <td><strong><?php echo formatPara(kredilimit($oyuncu['kredi_skoru'])); ?></strong></td>
                            </tr>
                            <tr>
                                <td>Faiz Oranınız:</td>
                                <td><strong>%<?php echo faizOrani($oyuncu['kredi_skoru']); ?> (Aylık)</strong></td>
                            </tr>
                            <tr>
                                <td>Aktif Kredi Sayısı:</td>
                                <td><strong><?php echo count($aktif_krediler); ?>/3</strong></td>
                            </tr>
                            <tr>
                                <td>Toplam Borç:</td>
                                <td><strong><?php 
                                    $toplam_borc = array_sum(array_column($aktif_krediler, 'kalan_borc'));
                                    echo formatPara($toplam_borc);
                                ?></strong></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kredi Başvuru Formu -->
        <?php if (kredilimit($oyuncu['kredi_skoru']) > 0 && count($aktif_krediler) < 3): ?>
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card bank-card">
                    <div class="card-header bg-success text-white">
                        <h5><i class="fas fa-hand-holding-usd"></i> Kredi Başvurusu</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Kredi Miktarı (₺)</label>
                                    <input type="number" name="kredi_miktari" class="form-control" 
                                           min="1000" max="<?php echo kredilimit($oyuncu['kredi_skoru']); ?>" 
                                           step="1000" required>
                                    <small class="text-muted">
                                        Maksimum: <?php echo formatPara(kredilimit($oyuncu['kredi_skoru'])); ?>
                                    </small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Vade (Ay)</label>
                                    <select name="vade_ay" class="form-select" required>
                                        <option value="6">6 Ay</option>
                                        <option value="12">12 Ay</option>
                                        <option value="24">24 Ay</option>
                                        <option value="36">36 Ay</option>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" name="kredi_basvur" class="btn btn-success">
                                <i class="fas fa-check"></i> Kredi Başvurusu Yap
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Aktif Krediler -->
        <?php if (!empty($aktif_krediler)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card bank-card">
                    <div class="card-header bg-warning text-dark">
                        <h5><i class="fas fa-credit-card"></i> Aktif Kredileriniz</h5>
                    </div>
                    <div class="card-body">
                        <?php foreach ($aktif_krediler as $kredi): ?>
                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h6>Kredi #<?php echo $kredi['id']; ?></h6>
                                        <div class="row">
                                            <div class="col-sm-3">
                                                <small>Kredi Miktarı:</small><br>
                                                <strong><?php echo formatPara($kredi['kredi_miktari']); ?></strong>
                                            </div>
                                            <div class="col-sm-3">
                                                <small>Kalan Borç:</small><br>
                                                <strong class="text-danger"><?php echo formatPara($kredi['kalan_borc']); ?></strong>
                                            </div>
                                            <div class="col-sm-3">
                                                <small>Aylık Ödeme:</small><br>
                                                <strong><?php echo formatPara($kredi['aylik_odeme']); ?></strong>
                                            </div>
                                            <div class="col-sm-3">
                                                <small>Faiz Oranı:</small><br>
                                                <strong>%<?php echo $kredi['faiz_orani']; ?></strong>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <form method="POST">
                                            <input type="hidden" name="kredi_id" value="<?php echo $kredi['id']; ?>">
                                            <div class="input-group">
                                                <input type="number" name="odeme_miktari" class="form-control" 
                                                       placeholder="Ödeme miktarı" min="100" 
                                                       max="<?php echo min($oyuncu['para'], $kredi['kalan_borc']); ?>" 
                                                       value="<?php echo min($kredi['aylik_odeme'], $kredi['kalan_borc']); ?>" 
                                                       step="100" required>
                                                <button type="submit" name="kredi_ode" class="btn btn-primary">
                                                    <i class="fas fa-money-bill"></i> Öde
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Kredi Geçmişi -->
        <?php if (!empty($kredi_gecmisi)): ?>
        <div class="row">
            <div class="col-12">
                <div class="card bank-card">
                    <div class="card-header">
                        <h5><i class="fas fa-history"></i> Kredi Geçmişi</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Tarih</th>
                                        <th>Kredi Miktarı</th>
                                        <th>Faiz Oranı</th>
                                        <th>Vade</th>
                                        <th>Kalan Borç</th>
                                        <th>Durum</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kredi_gecmisi as $kredi): ?>
                                    <tr>
                                        <td><?php echo date('