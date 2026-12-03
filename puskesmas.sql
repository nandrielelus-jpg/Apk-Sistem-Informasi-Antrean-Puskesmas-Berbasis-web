CREATE DATABASE IF NOT EXISTS puskesmas_db;
USE puskesmas_db;

-- Tabel Users
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'dokter', 'pasien') NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Poli
CREATE TABLE `poli` (
  `id_poli` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_poli` VARCHAR(100) NOT NULL,
  `deskripsi` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Pasien
CREATE TABLE `pasien` (
  `id_pasien` INT AUTO_INCREMENT PRIMARY KEY,
  `nik` VARCHAR(16) NOT NULL UNIQUE,
  `nama` VARCHAR(100) NOT NULL,
  `tanggal_lahir` DATE NOT NULL,
  `jenis_kelamin` ENUM('L', 'P') NOT NULL,
  `alamat` TEXT,
  `id_user` INT,
  FOREIGN KEY (`id_user`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Dokter
CREATE TABLE `dokter` (
  `id_dokter` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_dokter` VARCHAR(100) NOT NULL,
  `id_poli` INT,
  `jadwal` VARCHAR(255),
  `id_user` INT,
  FOREIGN KEY (`id_poli`) REFERENCES `poli`(`id_poli`) ON DELETE SET NULL,
  FOREIGN KEY (`id_user`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Antrean
CREATE TABLE `antrean` (
  `id_antrean` INT AUTO_INCREMENT PRIMARY KEY,
  `id_pasien` INT NOT NULL,
  `id_poli` INT NOT NULL,
  `tanggal` DATE NOT NULL,
  `no_antrean` INT NOT NULL,
  `status` ENUM('Menunggu', 'Diperiksa', 'Selesai', 'Batal') DEFAULT 'Menunggu',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`id_pasien`) REFERENCES `pasien`(`id_pasien`) ON DELETE CASCADE,
  FOREIGN KEY (`id_poli`) REFERENCES `poli`(`id_poli`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Rekam Medis
CREATE TABLE `rekam_medis` (
  `id_rm` INT AUTO_INCREMENT PRIMARY KEY,
  `id_pasien` INT NOT NULL,
  `id_dokter` INT NOT NULL,
  `tanggal` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `keluhan` TEXT NOT NULL,
  `diagnosis` TEXT,
  `resep` TEXT,
  FOREIGN KEY (`id_pasien`) REFERENCES `pasien`(`id_pasien`) ON DELETE CASCADE,
  FOREIGN KEY (`id_dokter`) REFERENCES `dokter`(`id_dokter`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
