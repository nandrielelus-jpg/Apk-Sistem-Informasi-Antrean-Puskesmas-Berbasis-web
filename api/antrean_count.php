<?php
require_once '../config/koneksi.php';
header('Content-Type: application/json; charset=utf-8');

try {
    // 1. Antrean Menunggu Dokter
    $antreanMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE status = 'Menunggu' AND (tanggal = CURDATE() OR tanggal IS NULL)")->fetchColumn();
    $antreanDiperiksa = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE status = 'Diperiksa'")->fetchColumn();

    // 2. Resep Menunggu Farmasi
    $resepMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();

    // 3. Obat Menipis (< 10)
    $obatMenipis = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();

    echo json_encode([
        'status' => 'success',
        'timestamp' => date('Y-m-d H:i:s'),
        'antrean_menunggu' => $antreanMenunggu,
        'antrean_diperiksa' => $antreanDiperiksa,
        'resep_menunggu' => $resepMenunggu,
        'obat_menipis' => $obatMenipis
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
