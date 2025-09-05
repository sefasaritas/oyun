<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);

// Mağaza sayısını al
$stmt = $pdo->prepare("SELECT COUNT(*) FROM magazalar WHERE oyuncu_id = ? AND durum = 'aktif'");
$stmt->execute([$_SESSION['oyuncu_id']]);
$magaza_sayisi = $stmt->fetchColumn();

// Toplam satışları al
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(toplam_satis), 0) as toplam_satis 
    FROM magazalar 
    WHERE oyuncu_id = ?
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$toplam_satis = $stmt->fetchColumn();

// Aktif kredi var mı kontrol et
$stmt = $pdo->prepare("SELECT COUNT(*) FROM krediler WHERE oyuncu_id = ? AND durum = 'aktif'");
$stmt->execute([$_SESSION['oyuncu_id']]);
$aktif_kredi = $stmt->fetchColumn() > 0;

// Son satışlar
$stmt = $pdo->prepare("
    SELECT sg.*, u.urun_adi, m.magaza_adi 
    FROM satis_gecmisi sg
    JOIN urunler u ON sg.urun_id = u.id
    JOIN magazalar m ON sg.magaza_id = m.id
    WHERE m.oyuncu_id = ?
    ORDER BY sg.satis_tarihi DESC
    LIMIT 5
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$son_satislar = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İş Simülasyon Oyunu - Ana Sayfa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .dashboard-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
        }
        .nav-card {
            height: 150px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: inherit;
        }
        .nav-card:hover {
            color: inherit;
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
                    Hoş geldin, <?php echo htmlspecialchars($oyuncu['kullanici_adi']); ?>!
                </span>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Çıkış</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- İstatistik Kartları -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card stat-card">
                    <div class="card-body text-center">
                        <i class="fas fa-wallet fa-2x mb-2"></i>
                        <h5>Bakiye</h5>
                        <h3><?php echo formatPara($oyuncu['para']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card dashboard-card">
                    <div class="card-body text-center">
                        <i class="fas fa-store fa-2x text-primary mb-2"></i>
                        <h5>Mağazalar</h5>
                        <h3><?php echo $magaza_sayisi; ?> Adet</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card dashboard-card">
                    <div class="card-body text-center">
                        <i class="fas fa-chart-line fa-2x text-success mb-2"></i>
                        <h5>Toplam Satış</h5>
                        <h3><?php echo formatPara($toplam_satis); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card dashboard-card">
                    <div class="card-body text-center">
                        <i class="fas fa-credit-card fa-2x <?php echo $aktif_kredi ? 'text-danger' : 'text-warning'; ?> mb-2"></i>
                        <h5>Kredi Skoru</h5>
                        <h3><?php echo $oyuncu['kredi_skoru']; ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Navigasyon Kartları -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <a href="magaza.php" class="nav-card">
                    <div class="card dashboard-card w-100 nav-card">
                        <div class="card-body text-center">
                            <i class="fas fa-store fa-3x text-primary mb-3"></i>
                            <h4>Mağazalar</h4>
                            <p>Mağaza aç, rafları yönet</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-4 mb-3">
                <a href="depo.php" class="nav-card">
                    <div class="card dashboard-card w-100 nav-card">
                        <div class="card-body text-center">
                            <i class="fas fa-warehouse fa-3x text-success mb-3"></i>
                            <h4>Lojistik Depo</h4>
                            <p>Ürün tedarik et</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-4 mb-3">
                <a href="banka.php" class="nav-card">
                    <div class="card dashboard-card w-100 nav-card">
                        <div class="card-body text-center">
                            <i class="fas fa-university fa-3x text-warning mb-3"></i>
                            <h4>Banka</h4>
                            <p>Kredi çek, borçları öde</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Son Satışlar -->
        <?php if (!empty($son_satislar)): ?>
        <div class="row">
            <div class="col-12">
                <div class="card dashboard-card">
                    <div class="card-header">
                        <h5><i class="fas fa-history"></i> Son Satışlar</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Mağaza</th>
                                        <th>Ürün</th>
                                        <th>Miktar</th>
                                        <th>Tutar</th>
                                        <th>Tarih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($son_satislar as $satis): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($satis['magaza_adi']); ?></td>
                                        <td><?php echo htmlspecialchars($satis['urun_adi']); ?></td>
                                        <td><?php echo $satis['satis_miktari']; ?></td>
                                        <td><?php echo formatPara($satis['toplam_tutar']); ?></td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($satis['satis_tarihi'])); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>