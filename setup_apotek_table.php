<?php
require_once __DIR__ . '/config/koneksi.php';

try {
    // 1. Buat tabel apotek jika belum ada
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `apotek` (
            `id_apotek` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_apotek` VARCHAR(150) NOT NULL,
            `jenis` ENUM('Puskesmas', 'Jejaring BPJS', '24 Jam', 'Apotek Mandiri') DEFAULT 'Jejaring BPJS',
            `alamat` TEXT NOT NULL,
            `kecamatan` VARCHAR(80) NOT NULL,
            `telepon` VARCHAR(30) NULL,
            `whatsapp` VARCHAR(30) NULL,
            `jam_buka` VARCHAR(80) DEFAULT '08:00 - 21:00 WITA',
            `jarak_km` DECIMAL(4,1) DEFAULT 0.0,
            `maps_url` VARCHAR(255) NULL,
            `status_kerjasama` VARCHAR(60) DEFAULT 'Mitra Resmi Jejaring',
            `layanan` VARCHAR(255) DEFAULT 'E-Resep, Konseling Obat, Layanan Farmasi',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // 2. Cek apakah sudah ada data apotek
    $count = (int)$pdo->query("SELECT COUNT(*) FROM apotek")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("
            INSERT INTO apotek (nama_apotek, jenis, alamat, kecamatan, telepon, whatsapp, jam_buka, jarak_km, maps_url, status_kerjasama, layanan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $dataApotek = [
            [
                'Apotek Farmasi Puskesmas Makassar',
                'Puskesmas',
                'Jl. Balai Kota No. 1, Sawerigading, Kec. Ujung Pandang, Kota Makassar',
                'Ujung Pandang',
                '(0411) 361-2345',
                '081242334455',
                '07:30 - 15:30 WITA (Senin - Sabtu)',
                0.0,
                'https://maps.google.com/?q=Puskesmas+Makassar',
                'Instalasi Farmasi Utama (Gratis/BPJS)',
                'Pelayanan Resep Dokter Puskesmas, Skrining Resep, PIO Gratis'
            ],
            [
                'Apotek Kimia Farma Hasanuddin',
                'Jejaring BPJS',
                'Jl. Sultan Hasanuddin No. 42, Sawerigading, Kec. Ujung Pandang, Kota Makassar',
                'Ujung Pandang',
                '(0411) 361-7890',
                '08114152637',
                'Buka 24 Jam Setiap Hari',
                0.8,
                'https://maps.google.com/?q=Apotek+Kimia+Farma+Hasanuddin+Makassar',
                'Apotek Jejaring Resmi BPJS',
                'Penebusan Resep PRB, Obat Kronis, Buka 24 Jam, Antar Obat'
            ],
            [
                'Apotek K-24 Toddopuli',
                '24 Jam',
                'Jl. Toddopuli Raya No. 18, Pandang, Kec. Panakkukang, Kota Makassar',
                'Panakkukang',
                '(0411) 456-789',
                '082190887766',
                'Buka 24 Jam Setiap Hari',
                1.5,
                'https://maps.google.com/?q=Apotek+K-24+Toddopuli+Makassar',
                'Apotek Mitra Kerjasama',
                'Resep Dokter, Obat Bebas/OTC, Buka 24 Jam, Layanan Delivery'
            ],
            [
                'Apotek Kimia Farma Pettarani',
                'Jejaring BPJS',
                'Jl. A.P. Pettarani No. 88, Banta-Bantaeng, Kec. Rappocini, Kota Makassar',
                'Rappocini',
                '(0411) 876-543',
                '081355443322',
                'Buka 24 Jam Setiap Hari',
                2.1,
                'https://maps.google.com/?q=Apotek+Kimia+Farma+Pettarani+Makassar',
                'Apotek Jejaring Resmi BPJS',
                'Lengkap, Obat Resep & Bebas, Konseling Apoteker'
            ],
            [
                'Apotek Sehat Farma Ratulangi',
                'Apotek Mandiri',
                'Jl. Dr. Ratulangi No. 102, Mario, Kec. Mariso, Kota Makassar',
                'Mariso',
                '(0411) 852-300',
                '085299881122',
                '08:00 - 22:00 WITA',
                2.7,
                'https://maps.google.com/?q=Apotek+Ratulangi+Makassar',
                'Mitra Apotek Komunitas',
                'Resep Dokter, Konseling Farmasi, Alat Kesehatan'
            ],
            [
                'Apotek Kimia Farma Perintis Kemerdekaan',
                'Jejaring BPJS',
                'Jl. Perintis Kemerdekaan KM. 10, Tamalanrea Indah, Kec. Tamalanrea, Kota Makassar',
                'Tamalanrea',
                '(0411) 587-111',
                '08114422001',
                '07:00 - 23:00 WITA',
                4.2,
                'https://maps.google.com/?q=Apotek+Kimia+Farma+Perintis+Makassar',
                'Apotek Jejaring Resmi BPJS',
                'Penebusan Resep Luar, Obat Generik & Paten'
            ]
        ];

        foreach ($dataApotek as $apo) {
            $stmt->execute($apo);
        }
        echo "SUCCESS: Tabel apotek dibuat dan " . count($dataApotek) . " apotek berhasil diinput.\n";
    } else {
        echo "INFO: Tabel apotek sudah ada dengan $count data.\n";
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

