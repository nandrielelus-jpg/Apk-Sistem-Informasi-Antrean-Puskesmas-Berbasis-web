<?php
require_once __DIR__ . '/../config/koneksi.php';

try {
    echo "=== MIGRASI: TAMBAH KOLOM jenis_resep PADA detail_resep ===\n";

    $cols = $pdo->query("SHOW COLUMNS FROM detail_resep")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('jenis_resep', $cols)) {
        $pdo->exec("
            ALTER TABLE detail_resep 
            ADD COLUMN jenis_resep ENUM('non_racikan', 'racikan') NOT NULL DEFAULT 'non_racikan' 
            AFTER aturan_pakai
        ");
        echo "✓ Kolom jenis_resep ENUM('non_racikan', 'racikan') berhasil ditambahkan ke detail_resep.\n";
    } else {
        echo "ℹ Kolom jenis_resep sudah ada di detail_resep.\n";
    }

    // Periksa apakah ada baris obat yang memiliki kata 'puyer', 'racik', 'pulv', 'kapsul racik'
    // Otomatis ubah menjadi 'racikan'
    $affected = $pdo->exec("
        UPDATE detail_resep 
        SET jenis_resep = 'racikan' 
        WHERE (LOWER(aturan_pakai) LIKE '%puyer%' 
           OR LOWER(aturan_pakai) LIKE '%racik%' 
           OR LOWER(aturan_pakai) LIKE '%pulv%' 
           OR LOWER(dosis) LIKE '%puyer%'
           OR LOWER(dosis) LIKE '%racik%')
    ");
    echo "✓ Diperbarui {$affected} baris obat menjadi 'racikan' berdasarkan kata kunci dosis/aturan pakai.\n";

    echo "=== SELESAI MIGRASI ===\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
