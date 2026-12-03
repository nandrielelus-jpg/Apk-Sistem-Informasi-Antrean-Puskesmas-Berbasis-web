<?php
require_once __DIR__ . '/../config/koneksi.php';

try {
    echo "=== MULAI MIGRASI SKEMA FLOW OBAT ===\n";

    // 1. UPDATE TABEL OBAT: Tambah kode_obat dan updated_at jika belum ada
    echo "1. Memeriksa tabel obat...\n";
    $colsObat = $pdo->query("SHOW COLUMNS FROM obat")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('kode_obat', $colsObat)) {
        $pdo->exec("ALTER TABLE obat ADD COLUMN kode_obat VARCHAR(50) NULL AFTER id_obat");
        echo "   -> Kolom kode_obat berhasil ditambahkan.\n";
    }

    if (!in_array('updated_at', $colsObat)) {
        $pdo->exec("ALTER TABLE obat ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        echo "   -> Kolom updated_at berhasil ditambahkan.\n";
    }

    // Generate kode_obat untuk data yang masih NULL/kosong
    $obatList = $pdo->query("SELECT id_obat, kode_obat FROM obat ORDER BY id_obat ASC")->fetchAll();
    $upKode = $pdo->prepare("UPDATE obat SET kode_obat = ? WHERE id_obat = ?");
    foreach ($obatList as $ob) {
        if (empty($ob['kode_obat'])) {
            $kd = 'OBT-' . str_pad($ob['id_obat'], 3, '0', STR_PAD_LEFT);
            $upKode->execute([$kd, $ob['id_obat']]);
        }
    }
    // Pastikan unique index
    try {
        $pdo->exec("ALTER TABLE obat ADD UNIQUE KEY uq_kode_obat (kode_obat)");
        echo "   -> Index UNIQUE uq_kode_obat ditambahkan.\n";
    } catch (Exception $e) {
        // Index mungkin sudah ada
    }

    // Tambah / pastikan dummy obat umum puskesmas
    $dummyObat = [
        ['kode' => 'OBT-001', 'nama' => 'Paracetamol 500mg', 'satuan' => 'Tablet', 'stok' => 250, 'kategori' => 'Analgesik', 'harga' => 1500],
        ['kode' => 'OBT-002', 'nama' => 'Amoxicillin 500mg', 'satuan' => 'Kapsul', 'stok' => 200, 'kategori' => 'Antibiotik', 'harga' => 3500],
        ['kode' => 'OBT-003', 'nama' => 'Antasida Doen', 'satuan' => 'Tablet', 'stok' => 180, 'kategori' => 'Lainnya', 'harga' => 2000],
        ['kode' => 'OBT-004', 'nama' => 'Vitamin B Complex', 'satuan' => 'Tablet', 'stok' => 300, 'kategori' => 'Vitamin', 'harga' => 1200],
        ['kode' => 'OBT-005', 'nama' => 'OBH Sirup 100ml', 'satuan' => 'Sirup', 'stok' => 85, 'kategori' => 'Lainnya', 'harga' => 12000],
        ['kode' => 'OBT-006', 'nama' => 'Salep Hidrokortison 1%', 'satuan' => 'Salep', 'stok' => 50, 'kategori' => 'Lainnya', 'harga' => 8500],
    ];

    $cekObat = $pdo->prepare("SELECT id_obat FROM obat WHERE nama_obat = ? LIMIT 1");
    $insObat = $pdo->prepare("INSERT INTO obat (kode_obat, nama_obat, satuan, stok, kategori, harga) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($dummyObat as $d) {
        $cekObat->execute([$d['nama']]);
        if (!$cekObat->fetch()) {
            // Cari kode unik jika OBT-xxx sudah dipakai
            $code = $d['kode'];
            $cCheck = $pdo->query("SELECT COUNT(*) FROM obat WHERE kode_obat = '{$code}'")->fetchColumn();
            if ($cCheck > 0) {
                $maxId = (int)$pdo->query("SELECT MAX(id_obat) FROM obat")->fetchColumn() + 1;
                $code = 'OBT-' . str_pad($maxId, 3, '0', STR_PAD_LEFT);
            }
            $insObat->execute([$code, $d['nama'], $d['satuan'], $d['stok'], $d['kategori'], $d['harga']]);
            echo "   -> Obat umum ditambahkan: {$d['nama']} ({$code})\n";
        }
    }

    // 2. CREATE TABLE RESEP
    echo "2. Membuat / Menyesuaikan tabel resep...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `resep` (
            `id_resep` INT AUTO_INCREMENT PRIMARY KEY,
            `id_antrean` INT NULL,
            `id_kunjungan` INT NULL,
            `id_rm` INT NULL,
            `id_pasien` INT NOT NULL,
            `id_dokter` INT NOT NULL,
            `tanggal_resep` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `status_resep` ENUM('menunggu', 'diproses', 'siap_diambil', 'selesai') DEFAULT 'menunggu',
            `catatan_apoteker` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_resep_antrean` (`id_antrean`),
            KEY `idx_resep_rm` (`id_rm`),
            KEY `idx_resep_pasien` (`id_pasien`),
            KEY `idx_resep_dokter` (`id_dokter`),
            KEY `idx_resep_status` (`status_resep`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "   -> Tabel resep siap.\n";

    // 3. MENYESUAIKAN TABEL DETAIL_RESEP
    echo "3. Menyesuaikan tabel detail_resep...\n";
    $colsDetail = $pdo->query("SHOW COLUMNS FROM detail_resep")->fetchAll(PDO::FETCH_COLUMN);

    // Jika detail_resep memiliki id_resep sebagai PK lama, kita ubah agar id_detail adalah PK, dan id_resep mengarah ke resep.id_resep
    if (!in_array('id_detail', $colsDetail)) {
        // Cek struktur lama: id_resep adalah PK
        // Kita rename id_resep lama menjadi id_detail
        $pdo->exec("ALTER TABLE detail_resep CHANGE COLUMN id_resep id_detail INT AUTO_INCREMENT");
        echo "   -> Kolom PK di-rename menjadi id_detail.\n";
    }

    $colsDetail = $pdo->query("SHOW COLUMNS FROM detail_resep")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('id_resep', $colsDetail)) {
        $pdo->exec("ALTER TABLE detail_resep ADD COLUMN id_resep INT NULL AFTER id_detail");
        echo "   -> Kolom id_resep (FK) ditambahkan ke detail_resep.\n";
    }

    if (!in_array('aturan_pakai', $colsDetail)) {
        $pdo->exec("ALTER TABLE detail_resep ADD COLUMN aturan_pakai VARCHAR(150) NULL AFTER jumlah");
        // Salin dari dosis jika ada
        if (in_array('dosis', $colsDetail)) {
            $pdo->exec("UPDATE detail_resep SET aturan_pakai = dosis WHERE aturan_pakai IS NULL OR aturan_pakai = ''");
        }
        echo "   -> Kolom aturan_pakai ditambahkan.\n";
    }

    // 4. MIGRASI DATA LAMA (JIKA ADA DATA DETAIL_RESEP YANG BELUM PUNYA HEADER DI RESEP)
    echo "4. Menyinkronkan data lama ke header tabel resep...\n";
    $legacyRms = $pdo->query("
        SELECT DISTINCT dr.id_rm 
        FROM detail_resep dr 
        WHERE (dr.id_resep IS NULL OR dr.id_resep = 0) AND dr.id_rm IS NOT NULL
    ")->fetchAll(PDO::FETCH_COLUMN);

    $insResep = $pdo->prepare("
        INSERT INTO resep (id_antrean, id_rm, id_pasien, id_dokter, tanggal_resep, status_resep, created_at)
        SELECT 
            (SELECT a.id_antrean FROM antrean a WHERE a.id_pasien = rm.id_pasien ORDER BY a.id_antrean DESC LIMIT 1) AS id_antrean,
            rm.id_rm,
            rm.id_pasien,
            rm.id_dokter,
            rm.tanggal,
            CASE 
                WHEN (SELECT COUNT(*) FROM detail_resep d2 WHERE d2.id_rm = rm.id_rm AND d2.status = 'Menunggu') > 0 THEN 'menunggu'
                WHEN (SELECT COUNT(*) FROM detail_resep d2 WHERE d2.id_rm = rm.id_rm AND d2.status = 'Diproses') > 0 THEN 'diproses'
                ELSE 'selesai'
            END AS status_resep,
            rm.tanggal
        FROM rekam_medis rm
        WHERE rm.id_rm = ?
    ");

    $upDetailFk = $pdo->prepare("UPDATE detail_resep SET id_resep = ? WHERE id_rm = ? AND (id_resep IS NULL OR id_resep = 0)");

    foreach ($legacyRms as $id_rm) {
        $insResep->execute([$id_rm]);
        $newIdResep = $pdo->lastInsertId();
        $upDetailFk->execute([$newIdResep, $id_rm]);
    }
    echo "   -> Sebanyak " . count($legacyRms) . " rekam medis disinkronkan ke tabel resep.\n";

    // 5. UPDATE TABEL ANTREAN: Enum Status
    echo "5. Memperbarui status antrean di tabel antrean...\n";
    $pdo->exec("
        ALTER TABLE antrean 
        MODIFY status ENUM('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil', 'Selesai', 'Batal') 
        DEFAULT 'Menunggu'
    ");
    echo "   -> ENUM status antrean berhasil diperbarui.\n";

    echo "\n=== MIGRASI SELESAI DENGAN SUKSES! ===\n";

} catch (Exception $e) {
    echo "ERROR MIGRASI: " . $e->getMessage() . "\n";
    exit(1);
}
