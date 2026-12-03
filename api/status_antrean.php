<?php
/**
 * API: Status Antrian & Estimasi Waktu
 * GET  ?id_pasien=X            => status antrian pasien
 * GET  ?id_poli=X              => daftar antrian poli (untuk display)
 * GET  ?mode=display           => semua data untuk display publik (satu poli aktif)
 * GET  ?mode=display_multipoli => semua poli dengan status masing-masing (TV multi-kolom)
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/koneksi.php';

// Helper: konversi nama poli ke prefix kode tiket
function poliPrefix($namaPoli) {
    $n = strtolower($namaPoli ?? '');
    if (strpos($n, 'gigi') !== false)                                           return 'B';
    if (strpos($n, 'kia') !== false || strpos($n, 'ibu') !== false
        || strpos($n, 'anak') !== false || strpos($n, 'kandungan') !== false)   return 'C';
    if (strpos($n, 'mata') !== false)                                           return 'D';
    if (strpos($n, 'tht') !== false || strpos($n, 'telinga') !== false)         return 'E';
    if (strpos($n, 'bedah') !== false)                                          return 'F';
    if (strpos($n, 'saraf') !== false)                                          return 'G';
    if (strpos($n, 'jantung') !== false || strpos($n, 'kardio') !== false)      return 'H';
    return 'A'; // Poli Umum / default
}

function poliRuang($namaPoli) {
    $n = strtolower($namaPoli ?? '');
    if (strpos($n, 'gigi') !== false)   return '201';
    if (strpos($n, 'kia') !== false || strpos($n, 'ibu') !== false
        || strpos($n, 'anak') !== false) return '102';
    if (strpos($n, 'mata') !== false)   return '202';
    if (strpos($n, 'tht') !== false)    return '203';
    if (strpos($n, 'bedah') !== false)  return '301';
    return '101';
}

$mode      = $_GET['mode']      ?? '';
$id_pasien = isset($_GET['id_pasien']) ? (int)$_GET['id_pasien'] : 0;
$id_poli   = isset($_GET['id_poli'])   ? (int)$_GET['id_poli']   : 0;

// === ACTION: PANGGIL ANTREAN ===
if (isset($_GET['action']) && $_GET['action'] === 'panggil' && isset($_GET['id_antrean'])) {
    $idAnt = (int)$_GET['id_antrean'];
    
    // Ambil info poli & tanggal dari antrean yang dipanggil
    $stInfo = $pdo->prepare("
        SELECT a.id_antrean, a.id_poli, a.no_antrean, a.tanggal, pol.nama_poli, ps.nama AS nama_pasien,
               COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter
        FROM antrean a
        JOIN poli pol ON a.id_poli = pol.id_poli
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.id_antrean = ?
    ");
    $stInfo->execute([$idAnt]);
    $info = $stInfo->fetch(PDO::FETCH_ASSOC);
    if ($info) {
        // Otomatis ubah tiket lain di poli yang sama yang masih 'Diperiksa' hari ini menjadi 'Selesai'
        $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_poli = ? AND tanggal = ? AND status = 'Diperiksa' AND id_antrean != ?")
            ->execute([$info['id_poli'], $info['tanggal'], $idAnt]);
    }

    // Update status tiket ini ke 'Diperiksa' & perbarui timestamp call_time agar layar TV langsung mendeteksi panggilan ini
    $stmtUp = $pdo->prepare("UPDATE antrean SET status = 'Diperiksa', call_time = CURRENT_TIMESTAMP WHERE id_antrean = ?");
    $stmtUp->execute([$idAnt]);

    $pref = 'A';
    if ($info) {
        if ((int)$info['id_poli'] === 1) $pref = 'A';
        elseif ((int)$info['id_poli'] === 2) $pref = 'B';
        elseif ((int)$info['id_poli'] === 3) $pref = 'C';
        elseif ((int)$info['id_poli'] === 4) $pref = 'D';
        elseif ((int)$info['id_poli'] === 5) $pref = 'E';
        else $pref = poliPrefix($info['nama_poli']);
    }
    $kodeClean = $info ? ($pref . str_pad($info['no_antrean'], 3, '0', STR_PAD_LEFT)) : '';
    
    echo json_encode([
        'success'     => true,
        'id_antrean'  => $idAnt,
        'id_poli'     => $info ? (int)$info['id_poli'] : 0,
        'nama_poli'   => $info ? $info['nama_poli'] : '',
        'kode_tiket'  => $kodeClean,
        'no_antrean'  => $kodeClean,
        'nama_pasien' => $info ? $info['nama_pasien'] : '',
        'nama_dokter' => $info ? $info['nama_dokter'] : '',
        'call_time'   => date('Y-m-d H:i:s'),
        'timestamp'   => time() * 1000
    ]);
    exit;
}

// === MODE: STATUS PASIEN ===
if ($id_pasien > 0) {
    $stmtA = $pdo->prepare("
        SELECT a.id_antrean, a.no_antrean, a.status, a.id_poli,
               pol.nama_poli,
               COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter,
               a.created_at
        FROM antrean a
        JOIN poli pol ON a.id_poli = pol.id_poli
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.id_pasien = ? AND a.tanggal = CURDATE()
          AND a.status IN ('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil')
        ORDER BY a.created_at DESC
        LIMIT 1
    ");
    $stmtA->execute([$id_pasien]);
    $antrean = $stmtA->fetch();

    if (!$antrean) {
        echo json_encode(['has_antrean' => false]);
        exit;
    }

    $stmtDepan = $pdo->prepare("
        SELECT COUNT(*) FROM antrean
        WHERE id_poli = ? AND tanggal = CURDATE()
          AND status = 'Menunggu'
          AND no_antrean < ?
    ");
    $stmtDepan->execute([$antrean['id_poli'], $antrean['no_antrean']]);
    $posisiDepan = (int)$stmtDepan->fetchColumn();

    $avgMenit = 10;
    try {
        $stmtAvg = $pdo->prepare("
            SELECT AVG(TIMESTAMPDIFF(MINUTE, a.created_at, rm.tanggal)) AS avg_menit
            FROM antrean a
            JOIN rekam_medis rm ON rm.id_pasien = a.id_pasien
                AND DATE(rm.tanggal) = a.tanggal
            WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Selesai'
            HAVING avg_menit IS NOT NULL AND avg_menit BETWEEN 2 AND 60
        ");
        $stmtAvg->execute([$antrean['id_poli']]);
        $avgRow = $stmtAvg->fetch();
        if ($avgRow && $avgRow['avg_menit']) {
            $avgMenit = (int)round($avgRow['avg_menit']);
        }
    } catch (Exception $e) {}

    $estimasiMenit = $posisiDepan * $avgMenit;
    $estimasiJam   = floor($estimasiMenit / 60);
    $estimasiSisa  = $estimasiMenit % 60;

    if ($estimasiMenit <= 0 || $antrean['status'] === 'Diperiksa') {
        $estimasiTeks = 'Giliran Anda segera!';
    } elseif ($estimasiJam > 0) {
        $estimasiTeks = "± {$estimasiJam} jam {$estimasiSisa} menit";
    } else {
        $estimasiTeks = "± {$estimasiMenit} menit";
    }

    $stmtDipanggil = $pdo->prepare("SELECT no_antrean FROM antrean WHERE id_poli = ? AND tanggal = CURDATE() AND status = 'Diperiksa' ORDER BY id_antrean DESC LIMIT 1");
    $stmtDipanggil->execute([$antrean['id_poli']]);
    $antreanSedangDipanggil = (int)$stmtDipanggil->fetchColumn();

    $stmtTotalPoli = $pdo->prepare("SELECT COUNT(*) FROM antrean WHERE id_poli = ? AND tanggal = CURDATE() AND status = 'Menunggu'");
    $stmtTotalPoli->execute([$antrean['id_poli']]);
    $totalMenungguPoli = (int)$stmtTotalPoli->fetchColumn();

    $prefix = poliPrefix($antrean['nama_poli']);
    $kodeTimet = $prefix . str_pad($antrean['no_antrean'], 3, '0', STR_PAD_LEFT);

    echo json_encode([
        'has_antrean'    => true,
        'id_antrean'     => $antrean['id_antrean'],
        'no_antrean'     => str_pad($antrean['no_antrean'], 3, '0', STR_PAD_LEFT),
        'kode_tiket'     => $kodeTimet,
        'no_raw'         => (int)$antrean['no_antrean'],
        'status'         => $antrean['status'],
        'nama_poli'      => $antrean['nama_poli'],
        'nama_dokter'    => $antrean['nama_dokter'],
        'sedang_dilayani'=> $antreanSedangDipanggil > 0 ? '#' . str_pad($antreanSedangDipanggil, 3, '0', STR_PAD_LEFT) : '—',
        'posisi_depan'   => $posisiDepan,
        'estimasi_menit' => $estimasiMenit,
        'estimasi_teks'  => $estimasiTeks,
        'total_menunggu' => $totalMenungguPoli,
        'is_dipanggil'   => ($antrean['status'] === 'Diperiksa'),
    ]);
    exit;
}

// === MODE: DISPLAY PUBLIK MULTI-POLI (TV) ===
if ($mode === 'display_multipoli') {
    // Ambil semua poli yang aktif
    $semuaPoli = $pdo->query("SELECT id_poli, nama_poli FROM poli ORDER BY id_poli ASC")->fetchAll();

    $poliStatus = [];
    $globalNewest = null;

    foreach ($semuaPoli as $p) {
        $idPoli   = $p['id_poli'];
        $namaPoli = $p['nama_poli'];
        $prefix   = poliPrefix($namaPoli);
        $ruang    = poliRuang($namaPoli);

        // 1. Antrean yang SEDANG DIPERIKSA (SERVING) di poli ini — urutkan berdasarkan call_time/id_antrean terbaru
        $sedang = $pdo->prepare("
            SELECT a.id_antrean, a.no_antrean, a.status, a.call_time, ps.nama AS nama_pasien,
                   COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter
            FROM antrean a
            JOIN pasien ps ON a.id_pasien = ps.id_pasien
            LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
            WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Diperiksa'
            ORDER BY COALESCE(a.call_time, a.created_at) DESC, a.id_antrean DESC LIMIT 1
        ");
        $sedang->execute([$idPoli]);
        $sedangRow = $sedang->fetch();

        // 2. Antrean MENUNGGU pertama di poli ini (jika belum ada yang diperiksa)
        $menungguPertama = $pdo->prepare("
            SELECT a.id_antrean, a.no_antrean, a.status, ps.nama AS nama_pasien,
                   COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter
            FROM antrean a
            JOIN pasien ps ON a.id_pasien = ps.id_pasien
            LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
            WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Menunggu'
            ORDER BY a.no_antrean ASC LIMIT 1
        ");
        $menungguPertama->execute([$idPoli]);
        $menungguPertamaRow = $menungguPertama->fetch();

        // 3. Antrean terakhir yang SELESAI di poli ini
        $selesaiTerakhir = $pdo->prepare("
            SELECT a.id_antrean, a.no_antrean, a.status, ps.nama AS nama_pasien,
                   COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter
            FROM antrean a
            JOIN pasien ps ON a.id_pasien = ps.id_pasien
            LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
            WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Selesai'
            ORDER BY a.id_antrean DESC LIMIT 1
        ");
        $selesaiTerakhir->execute([$idPoli]);
        $selesaiTerakhirRow = $selesaiTerakhir->fetch();

        // Tentukan data display TERKINI untuk kartu poli ini:
        // Prioritas: Diperiksa (SERVING) -> Menunggu (ANTRE) -> Selesai (SELESAI) -> null
        $terkiniData = null;
        $terkiniStatus = 'IDLE';

        if ($sedangRow) {
            $terkiniData = $sedangRow;
            $terkiniStatus = 'SERVING';
        } elseif ($menungguPertamaRow) {
            $terkiniData = $menungguPertamaRow;
            $terkiniStatus = 'WAITING';
        } elseif ($selesaiTerakhirRow) {
            $terkiniData = $selesaiTerakhirRow;
            $terkiniStatus = 'SELESAI';
        }

        // Daftar antrean menunggu berikutnya
        $menunggu = $pdo->prepare("
            SELECT a.no_antrean, ps.nama AS nama_pasien
            FROM antrean a
            JOIN pasien ps ON a.id_pasien = ps.id_pasien
            WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Menunggu'
            ORDER BY a.no_antrean ASC LIMIT 5
        ");
        $menunggu->execute([$idPoli]);
        $menungguRows = $menunggu->fetchAll();

        $sisaPoli = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE id_poli = $idPoli AND tanggal = CURDATE() AND status = 'Menunggu'")->fetchColumn();
        $totalPoli = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE id_poli = $idPoli AND tanggal = CURDATE()")->fetchColumn();

        $terkiniFormatted = null;
        if ($terkiniData) {
            $kodeFormatted = $prefix . '-' . str_pad($terkiniData['no_antrean'], 3, '0', STR_PAD_LEFT);
            $terkiniFormatted = [
                'id_antrean'  => $terkiniData['id_antrean'],
                'no_antrean'  => $terkiniData['no_antrean'],
                'kode_tiket'  => $kodeFormatted,
                'nama_pasien' => $terkiniData['nama_pasien'],
                'nama_dokter' => $terkiniData['nama_dokter'],
                'status'      => $terkiniStatus,
                'is_serving'  => ($terkiniStatus === 'SERVING'),
            ];
        }

        $poliStatus[] = [
            'id_poli'     => $idPoli,
            'nama_poli'   => $namaPoli,
            'prefix'      => $prefix,
            'ruang'       => $ruang,
            'terkini'     => $terkiniFormatted,
            'sedang'      => $sedangRow ? [
                'id_antrean'  => $sedangRow['id_antrean'],
                'no_antrean'  => $sedangRow['no_antrean'],
                'call_time'   => $sedangRow['call_time'] ?? null,
                'kode_tiket'  => $prefix . '-' . str_pad($sedangRow['no_antrean'], 3, '0', STR_PAD_LEFT),
                'nama_pasien' => $sedangRow['nama_pasien'],
                'nama_dokter' => $sedangRow['nama_dokter'],
            ] : null,
            'menunggu'    => array_map(function($w) use ($prefix) {
                return [
                    'no_antrean'  => $w['no_antrean'],
                    'kode_tiket'  => $prefix . '-' . str_pad($w['no_antrean'], 3, '0', STR_PAD_LEFT),
                    'nama_pasien' => $w['nama_pasien'],
                ];
            }, $menungguRows),
            'sisa'        => $sisaPoli,
            'total'       => $totalPoli,
        ];
    }

    // Cari antrean yang paling baru dipanggil hari ini (status: Diperiksa)
    $aktifDipanggil = $pdo->query("
        SELECT a.id_antrean, a.no_antrean, a.id_pasien, a.call_time, pol.nama_poli, pol.id_poli,
               ps.nama AS nama_pasien,
               COALESCE(d.nama_dokter, 'Dokter Piket') AS nama_dokter
        FROM antrean a
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        JOIN poli pol ON a.id_poli = pol.id_poli
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.tanggal = CURDATE() AND a.status = 'Diperiksa'
        ORDER BY COALESCE(a.call_time, a.created_at) DESC, a.id_antrean DESC LIMIT 1
    ")->fetch();

    // HANYA ambil antrean yang statusnya 'Diperiksa' (artinya telah dipanggil secara resmi oleh admin/dokter)
    // JANGAN fallback ke 'Menunggu', karena jika belum dipanggil tidak boleh ditampilkan sebagai panggilan aktif


    $sisaTotal = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Menunggu'")->fetchColumn();
    $totalSemua = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE()")->fetchColumn();

    $aktifGlobal = null;
    if ($aktifDipanggil) {
        $pref = 'A';
        $idPoliAktif = (int)$aktifDipanggil['id_poli'];
        if ($idPoliAktif === 1) $pref = 'A';
        elseif ($idPoliAktif === 2) $pref = 'B';
        elseif ($idPoliAktif === 3) $pref = 'C';
        elseif ($idPoliAktif === 4) $pref = 'D';
        elseif ($idPoliAktif === 5) $pref = 'E';
        else $pref = poliPrefix($aktifDipanggil['nama_poli']);

        $cleanKode = $pref . str_pad($aktifDipanggil['no_antrean'], 3, '0', STR_PAD_LEFT);
        $aktifGlobal = [
            'id_antrean'  => (int)$aktifDipanggil['id_antrean'],
            'no_antrean'  => $cleanKode,
            'kode_tiket'  => $cleanKode,
            'call_time'   => $aktifDipanggil['call_time'] ?? null,
            'nama_poli'   => $aktifDipanggil['nama_poli'],
            'id_poli'     => $idPoliAktif,
            'ruang'       => poliRuang($aktifDipanggil['nama_poli']),
            'nama_pasien' => $aktifDipanggil['nama_pasien'],
            'nama_dokter' => $aktifDipanggil['nama_dokter'],
        ];
    }

    echo json_encode([
        'poli_status'   => $poliStatus,
        'aktif_global'  => $aktifGlobal,
        'sisa_total'    => $sisaTotal,
        'total_semua'   => $totalSemua,
        'timestamp'     => date('H:i:s'),
    ]);
    exit;
}

// === MODE: DISPLAY PUBLIK (LEGACY — satu poli) ===
if ($mode === 'display') {
    $dipanggil = $pdo->query("
        SELECT a.id_antrean, a.no_antrean, a.id_pasien, pol.nama_poli,
               ps.nama AS nama_pasien,
               COALESCE(d.nama_dokter, 'Dokter Spesialis') AS nama_dokter
        FROM antrean a
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        JOIN poli pol ON a.id_poli = pol.id_poli
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.tanggal = CURDATE() AND a.status = 'Diperiksa'
        ORDER BY a.id_antrean DESC LIMIT 5
    ")->fetchAll();

    $menunggu = $pdo->query("
        SELECT a.no_antrean, a.id_pasien, pol.nama_poli, ps.nama AS nama_pasien
        FROM antrean a
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        JOIN poli pol ON a.id_poli = pol.id_poli
        WHERE a.tanggal = CURDATE() AND a.status = 'Menunggu'
        ORDER BY a.no_antrean ASC LIMIT 20
    ")->fetchAll();

    $stats = $pdo->query("
        SELECT 
            SUM(status IN ('Menunggu','Diperiksa')) AS menunggu,
            SUM(status = 'Selesai') AS selesai,
            COUNT(*) AS total
        FROM antrean WHERE tanggal = CURDATE()
    ")->fetch();

    $sisaAntrean = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Menunggu'")->fetchColumn();

    // Tambah kode_tiket & id_antrean ke setiap item
    foreach ($dipanggil as &$d) {
        $d['kode_tiket'] = poliPrefix($d['nama_poli']) . str_pad($d['no_antrean'], 3, '0', STR_PAD_LEFT);
        $d['ruang']      = poliRuang($d['nama_poli']);
    }
    foreach ($menunggu as &$m) {
        $m['kode_tiket'] = poliPrefix($m['nama_poli']) . str_pad($m['no_antrean'], 3, '0', STR_PAD_LEFT);
    }

    echo json_encode([
        'dipanggil'    => $dipanggil,
        'menunggu'     => $menunggu,
        'stats'        => $stats,
        'sisa_antrean' => $sisaAntrean,
        'timestamp'    => date('H:i:s'),
    ]);
    exit;
}

echo json_encode(['error' => 'Parameter tidak valid']);


