<?php
require_once __DIR__ . '/../config/koneksi.php';

echo "=== COLUMNS IN detail_resep ===\n";
foreach ($pdo->query("SHOW COLUMNS FROM detail_resep") as $c) {
    echo " - " . $c['Field'] . " (" . $c['Type'] . ")\n";
}

echo "\n=== COLUMNS IN resep ===\n";
foreach ($pdo->query("SHOW COLUMNS FROM resep") as $c) {
    echo " - " . $c['Field'] . " (" . $c['Type'] . ")\n";
}

echo "\n=== SAMPLE CURRENT PENDING DATA ===\n";
$stmt = $pdo->query("
    SELECT dr.*, o.nama_obat, o.satuan, o.kategori, o.stok, p.nama AS nama_pasien
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    WHERE dr.status IN ('Menunggu', 'Diproses')
    LIMIT 5
");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
