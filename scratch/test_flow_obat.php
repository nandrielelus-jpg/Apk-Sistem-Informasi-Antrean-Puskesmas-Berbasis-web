<?php
require_once __DIR__ . '/../config/koneksi.php';

echo "=== TEST RESEP RENDERING DATA ===\n";

$stmt = $pdo->query("
    SELECT 
        dr.id_detail, dr.id_resep, dr.id_rm, dr.jumlah, dr.dosis, dr.aturan_pakai, dr.jenis_resep, dr.status, dr.created_at,
        o.id_obat, o.nama_obat, o.satuan, o.stok, o.kategori,
        p.nama AS nama_pasien, p.id_pasien, p.nik,
        rm.diagnosis, rm.keluhan
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    WHERE dr.status IN ('Menunggu', 'Diproses')
    ORDER BY dr.created_at ASC
");
$reseps = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total active items: " . count($reseps) . "\n";

$grouped = [];
foreach ($reseps as $r) {
    $grouped[$r['id_rm']][] = $r;
}

foreach ($grouped as $id_rm => $rows) {
    $first = $rows[0];
    echo "\n-----------------------------------------\n";
    echo "Pasien: {$first['nama_pasien']} (RM-{$first['id_pasien']})\n";
    echo "Diagnosis: {$first['diagnosis']}\n";

    $obatJadi = [];
    $obatRacik = [];

    foreach ($rows as $item) {
        $isItemRacik = ($item['jenis_resep'] === 'racikan')
            || stripos($item['aturan_pakai'] ?? '', 'puyer') !== false
            || stripos($item['aturan_pakai'] ?? '', 'racik') !== false
            || stripos($item['dosis'] ?? '', 'puyer') !== false
            || stripos($item['dosis'] ?? '', 'racik') !== false;

        if ($isItemRacik) {
            $obatRacik[] = $item;
        } else {
            $obatJadi[] = $item;
        }
    }

    echo "Kategori Resep: " . (empty($obatRacik) ? "100% OBAT JADI (SIAP SERAH)" : (empty($obatJadi) ? "100% OBAT RACIKAN" : "CAMPURAN JADI + RACIK")) . "\n";
    echo " -> Obat Jadi (" . count($obatJadi) . " item):\n";
    foreach ($obatJadi as $j) {
        echo "    * {$j['nama_obat']} ({$j['jumlah']} {$j['satuan']}) - {$j['aturan_pakai']}\n";
    }
    echo " -> Obat Racikan (" . count($obatRacik) . " item):\n";
    foreach ($obatRacik as $rc) {
        echo "    * {$rc['nama_obat']} ({$rc['jumlah']} {$rc['satuan']}) - {$rc['aturan_pakai']}\n";
    }
}
echo "\n=== SELESAI TEST ===\n";
