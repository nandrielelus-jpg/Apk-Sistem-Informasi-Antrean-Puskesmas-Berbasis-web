-- =====================================================
-- TAHAP 1: UPDATE DATABASE - Modul Apotek & Role Apoteker
-- Jalankan query ini di phpMyAdmin / MySQL CLI
-- =====================================================

USE puskesmas_db;

-- 1. Tambah role 'apoteker' ke tabel users (ENUM)
ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','dokter','pasien','apoteker') NOT NULL;

-- 2. Tabel Master Data Obat
CREATE TABLE IF NOT EXISTS `obat` (
  `id_obat`   INT AUTO_INCREMENT PRIMARY KEY,
  `nama_obat` VARCHAR(150) NOT NULL,
  `kategori`  ENUM('Antibiotik','Analgesik','Vitamin','Antihipertensi','Antidiabetes','Lainnya') DEFAULT 'Lainnya',
  `satuan`    VARCHAR(30) DEFAULT 'Tablet',
  `stok`      INT NOT NULL DEFAULT 0,
  `harga`     DECIMAL(12,2) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Tabel Detail Resep (penghubung rekam_medis ↔ obat)
CREATE TABLE IF NOT EXISTS `detail_resep` (
  `id_resep`   INT AUTO_INCREMENT PRIMARY KEY,
  `id_rm`      INT NOT NULL,
  `id_obat`    INT NOT NULL,
  `jumlah`     INT NOT NULL DEFAULT 1,
  `dosis`      VARCHAR(100) DEFAULT NULL,
  `status`     ENUM('Menunggu','Diproses','Diberikan') DEFAULT 'Menunggu',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`id_rm`)   REFERENCES `rekam_medis`(`id_rm`) ON DELETE CASCADE,
  FOREIGN KEY (`id_obat`) REFERENCES `obat`(`id_obat`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Insert Sample Data Obat
INSERT INTO `obat` (nama_obat, kategori, satuan, stok, harga) VALUES
('Paracetamol 500mg',     'Analgesik',       'Tablet', 500, 1500),
('Amoxicillin 500mg',     'Antibiotik',      'Kapsul', 300, 3500),
('Vitamin C 500mg',       'Vitamin',         'Tablet', 400, 2000),
('Amlodipine 5mg',        'Antihipertensi',  'Tablet', 200, 4500),
('Metformin 500mg',       'Antidiabetes',    'Tablet', 250, 3000),
('Ibuprofen 400mg',       'Analgesik',       'Tablet', 300, 2500),
('Antasida Doen',         'Lainnya',         'Tablet', 200, 1200),
('OBH Combi Sirup',       'Lainnya',         'Botol',  100, 15000),
('Cetirizine 10mg',       'Lainnya',         'Tablet', 150, 2000),
('Betahistine 6mg',       'Lainnya',         'Tablet', 100, 5500);
