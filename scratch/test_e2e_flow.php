<?php
require_once __DIR__ . '/../config/koneksi.php';

echo "=== TEST END-TO-END SIMULASI FLOW OBAT ===\n";

try {
    // 1. Cek pasien dummy atau antrean
    $pasien = $pdo->query("SELECT id_pasien, nama FROM pasien ORDER BY id_pasien ASC LIMIT 1")->fetch();
    $dokter = $pdo->query("SELECT id_dokter, nama_dokter, id_poli FROM dokter ORDER BY id_dokter ASC LIMIT 1")->fetch();
    $obat1  = $pdo->query("SELECT id_obat, nama_obat, stok FROM obat WHERE stok >= 10 ORDER BY id_obat ASC LIMIT 1")->fetch();
    $obat2  = $pdo->query("SELECT id_obat, nama_obat, stok FROM obat WHERE stok >= 10 AND id_obat != {$obat1['id_obat']} ORDER BY id_obat ASC LIMIT 1")->fetch();

    echo "Pasien: {$pasien['nama']} (ID: {$pasien['id_pasien']})\n";
    echo "Dokter: {$dokter['nama_dokter']} (ID: {$dokter['id_dokter']})\n";
    echo "Obat Jadi: {$obat1['nama_obat']} (Stok awal: {$obat1['stok']})\n";
    echo "Obat Racik: {$obat2['nama_obat']} (Stok awal: {$obat2['stok']})\n";

    // 2. Buat antrean uji coba
    $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, id_dokter, tanggal, no_antrean, status, created_at) VALUES (?, ?, ?, CURDATE(), 999, 'Diperiksa', NOW())")
        ->execute([$pasien['id_pasien'], $dokter['id_poli'], $dokter['id_dokter']]);
    $id_antrean = $pdo->lastInsertId();
    echo "✓ Antrean uji coba dibuat: ID {$id_antrean}\n";

    // 3. Dokter simpan rekam medis & e-resep
    $pdo->prepare("INSERT INTO rekam_medis (id_pasien, id_dokter, tanggal, keluhan, diagnosis, resep) VALUES (?, ?, NOW(), 'Uji coba flow obat', 'Demam & Batuk Racik', 'Paracetamol & Puyer')")
        ->execute([$pasien['id_pasien'], $dokter['id_dokter']]);
    $id_rm = $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO resep (id_antrean, id_kunjungan, id_rm, id_pasien, id_dokter, tanggal_resep, status_resep) VALUES (?, ?, ?, ?, ?, NOW(), 'menunggu')")
        ->execute([$id_antrean, $id_antrean, $id_rm, $pasien['id_pasien'], $dokter['id_dokter']]);
    $id_resep = $pdo->lastInsertId();

    // Item 1: Obat Jadi (2 unit)
    $pdo->prepare("INSERT INTO detail_resep (id_resep, id_rm, id_obat, jumlah, aturan_pakai, dosis, jenis_resep, status) VALUES (?, ?, ?, 2, '3x1 tablet', '3x1 tablet', 'non_racikan', 'Menunggu')")
        ->execute([$id_resep, $id_rm, $obat1['id_obat']]);

    // Item 2: Obat Racikan (3 unit)
    $pdo->prepare("INSERT INTO detail_resep (id_resep, id_rm, id_obat, jumlah, aturan_pakai, dosis, jenis_resep, status) VALUES (?, ?, ?, 3, '3x1 bungkus puyer', '3x1 puyer', 'racikan', 'Menunggu')")
        ->execute([$id_resep, $id_rm, $obat2['id_obat']]);

    $pdo->prepare("UPDATE antrean SET status = 'Menunggu Obat' WHERE id_antrean = ?")->execute([$id_antrean]);
    echo "✓ E-Resep berhasil diterbitkan. Status antrean: 'Menunggu Obat'\n";

    // 4. Apoteker proses racik (mulai racik)
    $pdo->prepare("UPDATE resep SET status_resep = 'diproses' WHERE id_resep = ?")->execute([$id_resep]);
    $pdo->prepare("UPDATE detail_resep SET status = 'Diproses' WHERE id_resep = ? AND jenis_resep = 'racikan'")->execute([$id_resep]);
    $pdo->prepare("UPDATE antrean SET status = 'Sedang Diracik' WHERE id_antrean = ?")->execute([$id_antrean]);
    echo "✓ Apoteker mulai racik. Status resep: 'diproses', antrean: 'Sedang Diracik'\n";

    // 5. Apoteker tandai siap diambil
    $pdo->prepare("UPDATE resep SET status_resep = 'siap_diambil' WHERE id_resep = ?")->execute([$id_resep]);
    $pdo->prepare("UPDATE antrean SET status = 'Siap Diambil' WHERE id_antrean = ?")->execute([$id_antrean]);
    echo "✓ Selesai racik. Status resep: 'siap_diambil', antrean: 'Siap Diambil'\n";

    // 6. Konfirmasi penyerahan obat & potong stok via MySQL Transaction
    $pdo->beginTransaction();
    $items = $pdo->query("SELECT * FROM detail_resep WHERE id_resep = {$id_resep}")->fetchAll();
    foreach ($items as $it) {
        $stokSekarang = (int)$pdo->query("SELECT stok FROM obat WHERE id_obat = {$it['id_obat']}")->fetchColumn();
        if ($stokSekarang < $it['jumlah']) {
            throw new Exception("Stok tidak cukup!");
        }
        $pdo->prepare("UPDATE obat SET stok = stok - ? WHERE id_obat = ?")->execute([$it['jumlah'], $it['id_obat']]);
        $pdo->prepare("UPDATE detail_resep SET status = 'Diberikan' WHERE id_detail = ?")->execute([$it['id_detail']]);
    }
    $pdo->prepare("UPDATE resep SET status_resep = 'selesai', catatan_apoteker = 'Obat diserahkan lengkap' WHERE id_resep = ?")->execute([$id_resep]);
    $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_antrean = ?")->execute([$id_antrean]);
    $pdo->commit();
    echo "✓ Konfirmasi penyerahan obat berhasil! Stok terpotong dan status antrean: 'Selesai'\n";

    // 7. Cek stok akhir
    $stokAkhir1 = (int)$pdo->query("SELECT stok FROM obat WHERE id_obat = {$obat1['id_obat']}")->fetchColumn();
    $stokAkhir2 = (int)$pdo->query("SELECT stok FROM obat WHERE id_obat = {$obat2['id_obat']}")->fetchColumn();
    echo "Stok akhir {$obat1['nama_obat']}: {$stokAkhir1} (berkurang " . ($obat1['stok'] - $stokAkhir1) . ")\n";
    echo "Stok akhir {$obat2['nama_obat']}: {$stokAkhir2} (berkurang " . ($obat2['stok'] - $stokAkhir2) . ")\n";

    // Bersihkan data uji coba agar tidak mengotori database
    $pdo->exec("DELETE FROM detail_resep WHERE id_resep = {$id_resep}");
    $pdo->exec("DELETE FROM resep WHERE id_resep = {$id_resep}");
    $pdo->exec("DELETE FROM rekam_medis WHERE id_rm = {$id_rm}");
    $pdo->exec("DELETE FROM antrean WHERE id_antrean = {$id_antrean}");
    // Kembalikan stok uji coba
    $pdo->prepare("UPDATE obat SET stok = ? WHERE id_obat = ?")->execute([$obat1['stok'], $obat1['id_obat']]);
    $pdo->prepare("UPDATE obat SET stok = ? WHERE id_obat = ?")->execute([$obat2['stok'], $obat2['id_obat']]);
    echo "✓ Data uji coba berhasil dibersihkan dan stok awal dipulihkan.\n";

    echo "\n=== SEMUA TAHAP FLOW OBAT SUKSES 100% ===\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "ERROR: " . $e->getMessage() . "\n";
}
