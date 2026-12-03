<?php
// ============================================================
// API: Simpan Obat Rekomendasi ke detail_resep secara Realtime
// Dipanggil via AJAX dari halaman periksa.php oleh dokter
// Method: POST (JSON body)
// ============================================================
session_start();
require_once '../config/koneksi.php';
header('Content-Type: application/json; charset=utf-8');

// Hanya dokter yang login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'dokter') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Akses ditolak.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    // Fallback ke POST form-data
    $input = $_POST;
}

$action  = $input['action'] ?? '';
$id_rm   = (int)($input['id_rm'] ?? 0);

// ══════════════════════════════════════════
// ACTION: simpan_obat_rekomendasi
// Payload: { action, id_rm, drugs: [{id_obat, jumlah, dosis}] }
// ══════════════════════════════════════════
if ($action === 'simpan_obat_rekomendasi') {
    if ($id_rm <= 0) {
        echo json_encode(['ok' => false, 'msg' => 'id_rm tidak valid.']);
        exit;
    }

    $drugs = $input['drugs'] ?? [];
    if (empty($drugs)) {
        echo json_encode(['ok' => false, 'msg' => 'Tidak ada obat yang dikirim.']);
        exit;
    }

    // Pastikan rekam medis ini milik dokter yang login
    $stmtDok = $pdo->prepare("
        SELECT rm.id_rm FROM rekam_medis rm
        JOIN dokter d ON rm.id_dokter = d.id_dokter
        WHERE rm.id_rm = ? AND d.id_user = ?
    ");
    $stmtDok->execute([$id_rm, $_SESSION['user_id']]);
    if (!$stmtDok->fetch()) {
        echo json_encode(['ok' => false, 'msg' => 'Rekam medis tidak ditemukan atau bukan milik dokter ini.']);
        exit;
    }

    $inserted = 0;
    $skipped  = 0;
    $errors   = [];

    try {
        $pdo->beginTransaction();

        $stmtCek = $pdo->prepare("
            SELECT id_resep FROM detail_resep
            WHERE id_rm = ? AND id_obat = ? AND status = 'Menunggu'
            LIMIT 1
        ");
        $stmtIns = $pdo->prepare("
            INSERT INTO detail_resep (id_rm, id_obat, jumlah, dosis, status, created_at)
            VALUES (?, ?, ?, ?, 'Menunggu', NOW())
        ");
        $stmtObat = $pdo->prepare("
            SELECT id_obat, nama_obat, stok, satuan FROM obat WHERE id_obat = ?
        ");

        foreach ($drugs as $drug) {
            $id_obat = (int)($drug['id_obat'] ?? 0);
            $jumlah  = (int)($drug['jumlah']  ?? 1);
            $dosis   = trim($drug['dosis']     ?? '');

            if ($id_obat <= 0 || $jumlah <= 0) continue;

            // Cek obat ada di DB
            $stmtObat->execute([$id_obat]);
            $obat = $stmtObat->fetch();
            if (!$obat) {
                $errors[] = "Obat ID $id_obat tidak ditemukan.";
                $skipped++;
                continue;
            }

            // Cek duplikat
            $stmtCek->execute([$id_rm, $id_obat]);
            if ($stmtCek->fetch()) {
                $skipped++;
                continue; // sudah ada, skip
            }

            // Insert
            $stmtIns->execute([$id_rm, $id_obat, $jumlah, $dosis]);
            $inserted++;
        }

        $pdo->commit();
        echo json_encode([
            'ok'       => true,
            'inserted' => $inserted,
            'skipped'  => $skipped,
            'msg'      => "$inserted obat berhasil dikirim ke antrean apoteker." .
                          ($skipped > 0 ? " ($skipped dilewati karena sudah ada.)" : ''),
            'errors'   => $errors,
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'msg' => 'DB Error: ' . $e->getMessage()]);
    }
    exit;
}

// Action tidak dikenal
http_response_code(400);
echo json_encode(['ok' => false, 'msg' => 'Action tidak dikenal.']);

