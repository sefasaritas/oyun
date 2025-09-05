-- Oyun Veritabanı Yapısı
CREATE DATABASE IF NOT EXISTS oyun_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE oyun_db;

-- Oyuncular tablosu
CREATE TABLE oyuncular (
    id INT PRIMARY KEY AUTO_INCREMENT,
    kullanici_adi VARCHAR(50) UNIQUE NOT NULL,
    sifre VARCHAR(255) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    para DECIMAL(15,2) DEFAULT 1000.00,
    kredi_skoru INT DEFAULT 500,
    kayit_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    son_giris TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Mağaza türleri
CREATE TABLE magaza_turleri (
    id INT PRIMARY KEY AUTO_INCREMENT,
    tur_adi VARCHAR(50) NOT NULL,
    acilis_maliyeti DECIMAL(10,2) NOT NULL,
    gunluk_kira DECIMAL(8,2) NOT NULL,
    maksimum_raf INT NOT NULL
);

-- Mağazalar tablosu
CREATE TABLE magazalar (
    id INT PRIMARY KEY AUTO_INCREMENT,
    oyuncu_id INT NOT NULL,
    magaza_tur_id INT NOT NULL,
    magaza_adi VARCHAR(100) NOT NULL,
    acilis_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    durum ENUM('aktif', 'kapali', 'iflas') DEFAULT 'aktif',
    toplam_satis DECIMAL(15,2) DEFAULT 0,
    FOREIGN KEY (oyuncu_id) REFERENCES oyuncular(id) ON DELETE CASCADE,
    FOREIGN KEY (magaza_tur_id) REFERENCES magaza_turleri(id)
);

-- Ürün kategorileri
CREATE TABLE urun_kategorileri (
    id INT PRIMARY KEY AUTO_INCREMENT,
    kategori_adi VARCHAR(50) NOT NULL,
    aciklama TEXT
);

-- Ürünler tablosu (lojistik depodaki mevcut ürünler)
CREATE TABLE urunler (
    id INT PRIMARY KEY AUTO_INCREMENT,
    urun_adi VARCHAR(100) NOT NULL,
    kategori_id INT NOT NULL,
    alis_fiyati DECIMAL(8,2) NOT NULL,
    onerilen_satis_fiyati DECIMAL(8,2) NOT NULL,
    stok_durumu INT DEFAULT 0,
    FOREIGN KEY (kategori_id) REFERENCES urun_kategorileri(id)
);

-- Mağaza rafları
CREATE TABLE magaza_raflari (
    id INT PRIMARY KEY AUTO_INCREMENT,
    magaza_id INT NOT NULL,
    raf_numarasi INT NOT NULL,
    urun_id INT NULL,
    stok_miktari INT DEFAULT 0,
    satis_fiyati DECIMAL(8,2) NULL,
    FOREIGN KEY (magaza_id) REFERENCES magazalar(id) ON DELETE CASCADE,
    FOREIGN KEY (urun_id) REFERENCES urunler(id),
    UNIQUE KEY unique_raf (magaza_id, raf_numarasi)
);

-- Kredi sistemi
CREATE TABLE krediler (
    id INT PRIMARY KEY AUTO_INCREMENT,
    oyuncu_id INT NOT NULL,
    kredi_miktari DECIMAL(12,2) NOT NULL,
    faiz_orani DECIMAL(5,2) NOT NULL,
    vade_ay INT NOT NULL,
    aylik_odeme DECIMAL(10,2) NOT NULL,
    kalan_borc DECIMAL(12,2) NOT NULL,
    basvuru_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    durum ENUM('aktif', 'odendi', 'gecikme') DEFAULT 'aktif',
    FOREIGN KEY (oyuncu_id) REFERENCES oyuncular(id) ON DELETE CASCADE
);

-- Satış geçmişi
CREATE TABLE satis_gecmisi (
    id INT PRIMARY KEY AUTO_INCREMENT,
    magaza_id INT NOT NULL,
    urun_id INT NOT NULL,
    satis_miktari INT NOT NULL,
    birim_fiyat DECIMAL(8,2) NOT NULL,
    toplam_tutar DECIMAL(10,2) NOT NULL,
    satis_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (magaza_id) REFERENCES magazalar(id),
    FOREIGN KEY (urun_id) REFERENCES urunler(id)
);

-- Lojistik işlemleri (depodan mağazaya ürün transferi)
CREATE TABLE lojistik_islemleri (
    id INT PRIMARY KEY AUTO_INCREMENT,
    oyuncu_id INT NOT NULL,
    magaza_id INT NOT NULL,
    urun_id INT NOT NULL,
    miktar INT NOT NULL,
    birim_maliyet DECIMAL(8,2) NOT NULL,
    toplam_maliyet DECIMAL(10,2) NOT NULL,
    transfer_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    durum ENUM('beklemede', 'tamamlandi', 'iptal') DEFAULT 'tamamlandi',
    FOREIGN KEY (oyuncu_id) REFERENCES oyuncular(id),
    FOREIGN KEY (magaza_id) REFERENCES magazalar(id),
    FOREIGN KEY (urun_id) REFERENCES urunler(id)
);

-- Başlangıç verileri
INSERT INTO magaza_turleri (tur_adi, acilis_maliyeti, gunluk_kira, maksimum_raf) VALUES
('Manav', 5000.00, 50.00, 10),
('Süpermarket', 25000.00, 200.00, 30),
('Elektronik Mağazası', 50000.00, 400.00, 20),
('Giyim Mağazası', 30000.00, 250.00, 25);

INSERT INTO urun_kategorileri (kategori_adi, aciklama) VALUES
('Meyve', 'Taze meyveler'),
('Sebze', 'Taze sebzeler'),
('Süt Ürünleri', 'Süt, peynir, yoğurt vb.'),
('Et Ürünleri', 'Kırmızı et, tavuk, balık'),
('Elektronik', 'Telefon, bilgisayar, televizyon'),
('Giyim', 'Erkek, kadın, çocuk giyim');

INSERT INTO urunler (urun_adi, kategori_id, alis_fiyati, onerilen_satis_fiyati, stok_durumu) VALUES
-- Meyve Sebze
('Elma (1kg)', 1, 8.00, 12.00, 1000),
('Muz (1kg)', 1, 12.00, 18.00, 800),
('Portakal (1kg)', 1, 10.00, 15.00, 600),
('Domates (1kg)', 2, 6.00, 10.00, 500),
('Salatalık (1kg)', 2, 5.00, 8.00, 400),
('Soğan (1kg)', 2, 4.00, 7.00, 800),
-- Süt Ürünleri
('Süt (1L)', 3, 8.00, 12.00, 300),
('Beyaz Peynir (500g)', 3, 45.00, 60.00, 200),
('Yoğurt (1kg)', 3, 15.00, 22.00, 250),
-- Et Ürünleri  
('Tavuk (1kg)', 4, 35.00, 50.00, 150),
('Kıyma (1kg)', 4, 120.00, 160.00, 100),
-- Elektronik
('Akıllı Telefon', 5, 3000.00, 4500.00, 50),
('Laptop', 5, 8000.00, 12000.00, 30),
('Kulaklık', 5, 200.00, 350.00, 100),
-- Giyim
('T-Shirt', 6, 50.00, 85.00, 200),
('Jean Pantolon', 6, 150.00, 250.00, 120),
('Spor Ayakkabı', 6, 300.00, 500.00, 80);