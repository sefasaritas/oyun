<?php
require_once 'config.php';
kullaniciKontrol();

$oyuncu = oyuncuBilgileri($pdo, $_SESSION['oyuncu_id']);
$mesaj = '';

// Ürün satın alma işlemi
if (isset($_POST['urun_satin_al'])) {
    $urun_id = $_POST['urun_id'];
    $miktar = (int)$_POST['miktar'];
    $magaza_id = $_POST['magaza_id'];
    $raf_id = $_POST['raf_id'];
    
    if ($miktar <= 0) {
        $mesaj = hataMesaj("Geçerli bir miktar girin!");
    } else {
        // Ürün bilgilerini al
        $stmt = $pdo->prepare("SELECT * FROM urunler WHERE id = ?");
        $stmt->execute([$urun_id]);
        $urun = $stmt->fetch();
        
        // Raf bilgilerini kontrol et
        $stmt = $pdo->prepare("
            SELECT mr.*, m.magaza_adi 
            FROM magaza_raflari mr
            JOIN magazalar m ON mr.magaza_id = m.id
            WHERE mr.id = ? AND m.oyuncu_id = ?
        ");
        $stmt->execute([$raf_id, $_SESSION['oyuncu_id']]);
        $raf = $stmt->fetch();
        
        if (!$raf) {
            $mesaj = hataMesaj("Geçersiz raf seçimi!");
        } elseif ($raf['urun_id'] && $raf['urun_id'] != $urun_id) {
            $mesaj = hataMesaj("Bu rafta farklı bir ürün var! Önce mevcut ürünü satın.");
        } else {
            $toplam_maliyet = $miktar * $urun['alis_fiyati'];
            
            if ($oyuncu['para'] >= $toplam_maliyet) {
                if ($urun['stok_durumu'] >= $miktar) {
                    $pdo->beginTransaction();
                    try {
                        // Ürün stokunu düş
                        $stmt = $pdo->prepare("UPDATE urunler SET stok_durumu = stok_durumu - ? WHERE id = ?");
                        $stmt->execute([$miktar, $urun_id]);
                        
                        // Oyuncu parasını düş
                        $stmt = $pdo->prepare("UPDATE oyuncular SET para = para - ? WHERE id = ?");
                        $stmt->execute([$toplam_maliyet, $_SESSION['oyuncu_id']]);
                        
                        // Rafa ürün ekle
                        if ($raf['urun_id']) {
                            // Mevcut ürün varsa stok artır
                            $stmt = $pdo->prepare("UPDATE magaza_raflari SET stok_miktari = stok_miktari + ? WHERE id = ?");
                            $stmt->execute([$miktar, $raf_id]);
                        } else {
                            // Boş rafa ürün yerleştir
                            $stmt = $pdo->prepare("UPDATE magaza_raflari SET urun_id = ?, stok_miktari = ?, satis_fiyati = ? WHERE id = ?");
                            $stmt->execute([$urun_id, $miktar, $urun['onerilen_satis_fiyati'], $raf_id]);
                        }
                        
                        // Lojistik işlemi kaydet
                        $stmt = $pdo->prepare("
                            INSERT INTO lojistik_islemleri (oyuncu_id, magaza_id, urun_id, miktar, birim_maliyet, toplam_maliyet) 
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$_SESSION['oyuncu_id'], $magaza_id, $urun_id, $miktar, $urun['alis_fiyati'], $toplam_maliyet]);
                        
                        $pdo->commit();
                        $mesaj = basariliMesaj("Başarılı! {$miktar} adet {$urun['urun_adi']} satın alındı. Toplam: " . formatPara($toplam_maliyet));
                        $oyuncu['para'] -= $toplam_maliyet;
                        
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $mesaj = hataMesaj("İşlem sırasında hata oluştu!");
                    }
                } else {
                    $mesaj = hataMesaj("Depoda yeterli stok yok! Mevcut: {$urun['stok_durumu']} adet");
                }
            } else {
                $mesaj = hataMesaj("Yetersiz bakiye! " . formatPara($toplam_maliyet) . " gerekli.");
            }
        }
    }
}

// Ürün kategorilerini al
$stmt = $pdo->query("SELECT * FROM urun_kategorileri ORDER BY kategori_adi");
$kategoriler = $stmt->fetchAll();

// Seçili kategoriye göre ürünleri al
$kategori_id = isset($_GET['kategori']) ? $_GET['kategori'] : '';
$where_clause = $kategori_id ? "WHERE kategori_id = ?" : "";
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

// Oyuncunun mağazalarını al
$stmt = $pdo->prepare("SELECT * FROM magazalar WHERE oyuncu_id = ? AND durum = 'aktif' ORDER BY magaza_adi");
$stmt->execute([$_SESSION['oyuncu_id']]);
$magazalar = $stmt->fetchAll();

// Son lojistik işlemlerini al
$stmt = $pdo->prepare("
    SELECT li.*, u.urun_adi, m.magaza_adi 
    FROM lojistik_islemleri li
    JOIN urunler u ON li.urun_id = u.id
    JOIN magazalar m ON li.magaza_id = m.id
    WHERE li.oyuncu_id = ?
    ORDER BY li.transfer_tarihi DESC
    LIMIT 10
");
$stmt->execute([$_SESSION['oyuncu_id']]);
$son_islemler = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lojistik Depo</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .product-card {
            border-radius: 10px;
            border: none;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .product-card:hover {
            transform: translateY(-5px);
        }
        .stock-high { color: #28a745; }
        .stock-medium { color: #ffc107; }
        .stock-low { color: #dc3545; }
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
        <h2><i class="fas fa-warehouse"></i> Lojistik Depo</h2>
        
        <?php echo $mesaj; ?>

        <!-- Kategori Filtreleme -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h5><i class="fas fa-filter"></i> Kategori Filtresi</h5>
                        <div class="btn-group flex-wrap" role="group">
                            <a href="depo.php" class="btn <?php echo !$kategori_id ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                Tümü
                            </a>
                            <?php foreach ($kategoriler as $kategori): ?>
                            <a href="depo.php?kategori=<?php echo $kategori['id']; ?>" 
                               class="btn <?php echo $kategori_id == $kategori['id'] ? 'btn-primary' : 'btn-outline-primary'; ?>">
                                <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ürün Listesi -->
        <div class="row">
            <?php if (empty($magazalar)): ?>
            <div class="col-12">
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> 
                    Ürün satın alabilmek için önce bir mağaza açmalısınız. 
                    <a href="magaza.php" class="btn btn-primary btn-sm ms-2">Mağaza Aç</a>
                </div>
            </div>
            <?php else: ?>
                <?php foreach ($urunler as $urun): ?>
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="card product-card h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="card-title"><?php echo htmlspecialchars($urun['urun_adi']); ?></h6>
                                <span class="badge bg-secondary"><?php echo htmlspecialchars($urun['kategori_adi']); ?></span>
                            </div>
                            
                            <div class="mb-3">
                                <div class="d-flex justify-content-between">
                                    <small>Alış Fiyatı:</small>
                                    <strong class="text-danger"><?php echo formatPara($urun['alis_fiyati']); ?></strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <small>Önerilen Satış:</small>
                                    <strong class="text-success"><?php echo formatPara($urun['onerilen_satis_fiyati']); ?></strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <small>Stok:</small>
                                    <span class="<?php 
                                        echo $urun['stok_durumu'] > 100 ? 'stock-high' : 
                                            ($urun['stok_durumu'] > 20 ? 'stock-medium' : 'stock-low'); 
                                    ?>">
                                        <strong><?php echo $urun['stok_durumu']; ?> adet</strong>
                                    </span>
                                </div>
                            </div>

                            <?php if ($urun['stok_durumu'] > 0): ?>
                            <form method="POST">
                                <input type="hidden" name="urun_id" value="<?php echo $urun['id']; ?>">
                                
                                <div class="mb-2">
                                    <label class="form-label form-label-sm">Mağaza Seçin</label>
                                    <select name="magaza_id" class="form-select form-select-sm" required onchange="loadShelves(this, <?php echo $urun['id']; ?>)">
                                        <option value="">Mağaza seçin...</option>
                                        <?php foreach ($magazalar as $magaza): ?>
                                        <option value="<?php echo $magaza['id']; ?>">
                                            <?php echo htmlspecialchars($magaza['magaza_adi']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="mb-2">
                                    <label class="form-label form-label-sm">Raf Seçin</label>
                                    <select name="raf_id" class="form-select form-select-sm" required id="raf_<?php echo $urun['id']; ?>" disabled>
                                        <option value="">Önce mağaza seçin</option>
                                    </select>
                                </div>
                                
                                <div class="mb-2">
                                    <label class="form-label form-label-sm">Miktar</label>
                                    <input type="number" name="miktar" class="form-control form-control-sm" 
                                           min="1" max="<?php echo $urun['stok_durumu']; ?>" value="1" required>
                                </div>
                                
                                <button type="submit" name="urun_satin_al" class="btn btn-success btn-sm w-100">
                                    <i class="fas fa-shopping-cart"></i> Satın Al
                                </button>
                            </form>
                            <?php else: ?>
                            <div class="alert alert-danger alert-sm">
                                <small><i class="fas fa-times"></i> Stokta yok</small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Son İşlemler -->
        <?php if (!empty($son_islemler)): ?>
        <div class="row mt-5">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-history"></i> Son Lojistik İşlemleri</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Tarih</th>
                                        <th>Ürün</th>
                                        <th>Mağaza</th>
                                        <th>Miktar</th>
                                        <th>Birim Fiyat</th>
                                        <th>Toplam</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($son_islemler as $islem): ?>
                                    <tr>
                                        <td><?php echo date('d.m.Y H:i', strtotime($islem['transfer_tarihi'])); ?></td>
                                        <td><?php echo htmlspecialchars($islem['urun_adi']); ?></td>
                                        <td><?php echo htmlspecialchars($islem['magaza_adi']); ?></td>
                                        <td><?php echo $islem['miktar']; ?> adet</td>
                                        <td><?php echo formatPara($islem['birim_maliyet']); ?></td>
                                        <td><strong><?php echo formatPara($islem['toplam_maliyet']); ?></strong></td>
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
    <script>
        function loadShelves(select, urunId) {
            const magazaId = select.value;
            const rafSelect = document.getElementById('raf_' + urunId);
            
            if (!magazaId) {
                rafSelect.innerHTML = '<option value="">Önce mağaza seçin</option>';
                rafSelect.disabled = true;
                return;
            }
            
            // AJAX ile rafları yükle
            fetch('get_shelves.php?magaza_id=' + magazaId + '&urun_id=' + urunId)
                .then(response => response.json())
                .then(data => {
                    rafSelect.innerHTML = '';
                    if (data.length === 0) {
                        rafSelect.innerHTML = '<option value="">Uygun raf bulunamadı</option>';
                        rafSelect.disabled = true;
                    } else {
                        rafSelect.disabled = false;
                        data.forEach(raf => {
                            const option = document.createElement('option');
                            option.value = raf.id;
                            option.textContent = 'Raf ' + raf.raf_numarasi + 
                                (raf.urun_adi ? ' (' + raf.urun_adi + ' - ' + raf.stok_miktari + ' adet)' : ' (Boş)');
                            rafSelect.appendChild(option);
                        });
                    }
                })
                .catch(error => {
                    console.error('Hata:', error);
                    rafSelect.innerHTML = '<option value="">Hata oluştu</option>';
                    rafSelect.disabled = true;
                });
        }
    </script>
</body>
</html>