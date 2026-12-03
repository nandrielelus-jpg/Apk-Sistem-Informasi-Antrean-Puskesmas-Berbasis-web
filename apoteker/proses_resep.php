<?php
// ============================================================
// PROSES PELAYANAN RESEP FARMASI (FLOW OBAT SIMPUS)
// - Aksi 1: Mulai Racik (Status: menunggu -> diproses, Antrean: Sedang Diracik)
// - Aksi 2: Siap Diambil (Status: diproses -> siap_diambil, Antrean: Siap Diambil)
// - Aksi 3: Konfirmasi Penyerahan / Serah Langsung Semua (Transaksi MySQL: Cek Stok -> Potong Stok -> Resep Selesai -> Antrean Selesai)
// - Aksi 4: Batal Racik (Status: diproses -> menunggu, Antrean: Menunggu Obat)
// - Aksi 5: Tambah Obat oleh Apoteker
// - Aksi 6: Serahkan 1 Item Obat (Serah Parsial / Satuan)
// - Aksi 7: Toggle Jenis Obat (non_racikan <-> racikan)
// ============================================================
session_start();
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['apoteker', 'admin'])) {
    header("Location: ../login.php");
    exit;
}

$errors  = [];
$success = 0;
$action  = $_POST['action'] ?? $_GET['action'] ?? '';
$id_resep = (int)($_POST['id_resep'] ?? $_GET['id_resep'] ?? 0);
$id_rm    = (int)($_POST['id_rm']    ?? $_GET['id_rm']    ?? 0);
$id_detail = (int)($_POST['id_detail'] ?? $_GET['id_detail'] ?? $_GET['id'] ?? 0);

// Jika aksi kosong tapi parameter id / id_detail dikirim, default ke serahkan_item
if (empty($action) && $id_detail > 0) {
    $action = 'serahkan_item';
}

try {
    $pdo->beginTransaction();

    // JIKA HANYA DIKIRIM id_rm, CARI id_resep TERKAIT
    if ($id_resep <= 0 && $id_rm > 0) {
        $stmtCariResep = $pdo->prepare("SELECT id_resep FROM resep WHERE id_rm = ? ORDER BY id_resep DESC LIMIT 1");
        $stmtCariResep->execute([$id_rm]);
        $id_resep = (int)$stmtCariResep->fetchColumn();
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 1: MULAI RACIK OBAT (STATUS: MENUNGGU -> DIPROSES)
    // ══════════════════════════════════════════════════════════════
    if ($action === 'mulai_racik') {
        if ($id_resep <= 0 && $id_rm <= 0) {
            throw new Exception("ID Resep / Rekam Medis tidak valid.");
        }

        // Ambil data resep & pasien
        if ($id_resep > 0) {
            $stmtR = $pdo->prepare("
                SELECT r.*, p.nama AS nama_pasien 
                FROM resep r 
                JOIN pasien p ON r.id_pasien = p.id_pasien 
                WHERE r.id_resep = ?
            ");
            $stmtR->execute([$id_resep]);
            $resepRow = $stmtR->fetch();
        } else {
            $stmtR = $pdo->prepare("
                SELECT rm.id_rm, p.nama AS nama_pasien,
                       (SELECT a.id_antrean FROM antrean a WHERE a.id_pasien = p.id_pasien ORDER BY a.id_antrean DESC LIMIT 1) AS id_antrean
                FROM rekam_medis rm 
                JOIN pasien p ON rm.id_pasien = p.id_pasien 
                WHERE rm.id_rm = ?
            ");
            $stmtR->execute([$id_rm]);
            $resepRow = $stmtR->fetch();
        }

        if (!$resepRow) throw new Exception("Data resep tidak ditemukan.");

        // Update status resep -> diproses
        if ($id_resep > 0) {
            $pdo->prepare("UPDATE resep SET status_resep = 'diproses', updated_at = NOW() WHERE id_resep = ?")->execute([$id_resep]);
            $pdo->prepare("UPDATE detail_resep SET status = 'Diproses' WHERE id_resep = ? AND status != 'Diberikan'")->execute([$id_resep]);
        }
        if ($id_rm > 0) {
            $pdo->prepare("UPDATE detail_resep SET status = 'Diproses' WHERE id_rm = ? AND status = 'Menunggu'")->execute([$id_rm]);
        }

        // Update status antrean -> Sedang Diracik
        $idAntrean = $resepRow['id_antrean'] ?? 0;
        if ($idAntrean > 0) {
            $pdo->prepare("UPDATE antrean SET status = 'Sedang Diracik' WHERE id_antrean = ?")->execute([$idAntrean]);
        }

        $success = 1;
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => "Obat racikan pasien <strong>" . htmlspecialchars($resepRow['nama_pasien']) . "</strong> sedang diracik oleh apoteker. Status antrean berubah menjadi 'Sedang Diracik'.",
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 2: SIAP DIAMBIL (STATUS: DIPROSES -> SIAP_DIAMBIL)
    // ══════════════════════════════════════════════════════════════
    elseif ($action === 'siap_diambil') {
        if ($id_resep <= 0 && $id_rm <= 0) throw new Exception("ID Resep tidak valid.");

        // Ambil data resep
        $stmtR = $pdo->prepare("
            SELECT r.*, p.nama AS nama_pasien, a.no_antrean, pol.nama_poli
            FROM resep r 
            JOIN pasien p ON r.id_pasien = p.id_pasien
            LEFT JOIN antrean a ON r.id_antrean = a.id_antrean
            LEFT JOIN dokter d ON r.id_dokter = d.id_dokter
            LEFT JOIN poli pol ON d.id_poli = pol.id_poli
            WHERE r.id_resep = ?
        ");
        $stmtR->execute([$id_resep]);
        $resepRow = $stmtR->fetch();
        if (!$resepRow) throw new Exception("Data resep tidak ditemukan.");

        // Update status resep -> siap_diambil
        $pdo->prepare("UPDATE resep SET status_resep = 'siap_diambil', updated_at = NOW() WHERE id_resep = ?")->execute([$id_resep]);

        // Update status antrean -> Siap Diambil
        if (!empty($resepRow['id_antrean'])) {
            $pdo->prepare("UPDATE antrean SET status = 'Siap Diambil' WHERE id_antrean = ?")->execute([$resepRow['id_antrean']]);
        }

        $success = 1;
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => "Obat racikan pasien <strong>" . htmlspecialchars($resepRow['nama_pasien']) . "</strong> telah selesai diracik dan SIAP DIAMBIL di Loket Farmasi.",
            'call_pasien' => [
                'nama' => $resepRow['nama_pasien'],
                'no'   => $resepRow['no_antrean'] ?? '001',
                'poli' => $resepRow['nama_poli'] ?? 'Poli Umum'
            ]
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 3: KONFIRMASI PENYERAHAN / SERAH LANGSUNG SEMUA OBAT
    // ══════════════════════════════════════════════════════════════
    elseif ($action === 'konfirmasi_penyerahan' || $action === 'serah_langsung_semua' || (isset($_GET['bulk']) && $_GET['bulk'] == 1)) {
        $catatanApoteker = trim($_POST['catatan_apoteker'] ?? '');

        // Cari semua detail_resep yang bersangkutan yang belum diberikan
        if ($id_resep > 0) {
            $stmtItems = $pdo->prepare("
                SELECT dr.*, o.id_obat, o.nama_obat, o.stok, o.satuan 
                FROM detail_resep dr
                JOIN obat o ON dr.id_obat = o.id_obat
                WHERE dr.id_resep = ? AND dr.status != 'Diberikan'
            ");
            $stmtItems->execute([$id_resep]);
            $items = $stmtItems->fetchAll();

            $stmtR = $pdo->prepare("SELECT r.*, p.nama AS nama_pasien FROM resep r JOIN pasien p ON r.id_pasien = p.id_pasien WHERE r.id_resep = ?");
            $stmtR->execute([$id_resep]);
            $resepRow = $stmtR->fetch();
        } else {
            $stmtItems = $pdo->prepare("
                SELECT dr.*, o.id_obat, o.nama_obat, o.stok, o.satuan 
                FROM detail_resep dr
                JOIN obat o ON dr.id_obat = o.id_obat
                WHERE dr.id_rm = ? AND dr.status IN ('Menunggu', 'Diproses')
            ");
            $stmtItems->execute([$id_rm]);
            $items = $stmtItems->fetchAll();

            $stmtR = $pdo->prepare("
                SELECT rm.id_rm, p.nama AS nama_pasien,
                       (SELECT a.id_antrean FROM antrean a WHERE a.id_pasien = p.id_pasien ORDER BY a.id_antrean DESC LIMIT 1) AS id_antrean
                FROM rekam_medis rm JOIN pasien p ON rm.id_pasien = p.id_pasien WHERE rm.id_rm = ?
            ");
            $stmtR->execute([$id_rm]);
            $resepRow = $stmtR->fetch();
        }

        if (empty($items)) {
            throw new Exception("Semua obat dalam resep ini sudah diserahkan sebelumnya.");
        }

        // VALIDASI STOK SEBELUM POTONG
        $stokKurang = [];
        foreach ($items as $it) {
            if ($it['stok'] < $it['jumlah']) {
                $stokKurang[] = "{$it['nama_obat']} (Butuh: {$it['jumlah']}, Stok Gudang: {$it['stok']})";
            }
        }

        if (!empty($stokKurang)) {
            throw new Exception("Stok obat tidak mencukupi untuk penyerahan: " . implode(', ', $stokKurang) . ". Harap restock terlebih dahulu.");
        }

        // POTONG STOK & UPDATE STATUS SETIAP OBAT
        $stmtPotong = $pdo->prepare("UPDATE obat SET stok = stok - ? WHERE id_obat = ?");
        $stmtUpItem = $pdo->prepare("UPDATE detail_resep SET status = 'Diberikan' WHERE id_detail = ?");

        foreach ($items as $it) {
            $stmtPotong->execute([$it['jumlah'], $it['id_obat']]);
            $stmtUpItem->execute([$it['id_detail']]);
            $success++;
        }

        // UPDATE STATUS HEADER RESEP -> SELESAI
        if ($id_resep > 0) {
            $stmtUpResep = $pdo->prepare("
                UPDATE resep 
                SET status_resep = 'selesai', 
                    catatan_apoteker = CASE WHEN ? != '' THEN ? ELSE catatan_apoteker END,
                    updated_at = NOW() 
                WHERE id_resep = ?
            ");
            $stmtUpResep->execute([$catatanApoteker, $catatanApoteker, $id_resep]);
        }

        // UPDATE STATUS ANTREAN -> SELESAI
        $idAntrean = $resepRow['id_antrean'] ?? 0;
        if ($idAntrean > 0) {
            $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_antrean = ?")->execute([$idAntrean]);
        }

        $_SESSION['apotek_msg'] = [
            'success' => $success,
            'errors'  => [],
            'info'    => "Penyerahan " . count($items) . " obat untuk pasien <strong>" . htmlspecialchars($resepRow['nama_pasien']) . "</strong> berhasil diserahkan langsung. Stok obat terpotong otomatis dan status antrean ditutup (Selesai).",
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 4: BATAL RACIK (STATUS: DIPROSES -> MENUNGGU)
    // ══════════════════════════════════════════════════════════════
    elseif ($action === 'batal_racik') {
        if ($id_resep > 0) {
            $stmtR = $pdo->prepare("SELECT id_antrean FROM resep WHERE id_resep = ?");
            $stmtR->execute([$id_resep]);
            $idAntrean = $stmtR->fetchColumn();

            $pdo->prepare("UPDATE resep SET status_resep = 'menunggu', updated_at = NOW() WHERE id_resep = ?")->execute([$id_resep]);
            $pdo->prepare("UPDATE detail_resep SET status = 'Menunggu' WHERE id_resep = ? AND status != 'Diberikan'")->execute([$id_resep]);
            if ($idAntrean) {
                $pdo->prepare("UPDATE antrean SET status = 'Menunggu Obat' WHERE id_antrean = ?")->execute([$idAntrean]);
            }
        }
        if ($id_rm > 0) {
            $pdo->prepare("UPDATE detail_resep SET status = 'Menunggu' WHERE id_rm = ? AND status = 'Diproses'")->execute([$id_rm]);
        }

        $success = 1;
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => "Proses peracikan telah dibatalkan. Status resep dikembalikan ke 'Menunggu Telaah'.",
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 5: TAMBAH OBAT OLEH APOTEKER (POST)
    // ══════════════════════════════════════════════════════════════
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'tambah_obat_apoteker') {
        $id_rm_post    = (int)($_POST['id_rm'] ?? 0);
        $id_resep_post = (int)($_POST['id_resep'] ?? $id_resep);
        $id_obat       = (int)($_POST['id_obat_hidden'] ?? 0);
        $jumlah        = (int)($_POST['jumlah'] ?? 0);
        $dosis         = trim($_POST['dosis'] ?? $_POST['aturan_pakai'] ?? '');
        $jenis_resep   = in_array($_POST['jenis_resep'] ?? '', ['non_racikan', 'racikan']) ? $_POST['jenis_resep'] : 'non_racikan';

        if ($id_obat <= 0) throw new Exception("Obat belum dipilih dari daftar.");
        if ($jumlah <= 0)  throw new Exception("Jumlah obat minimal 1.");

        $stmtObat = $pdo->prepare("SELECT id_obat, nama_obat, stok FROM obat WHERE id_obat = ?");
        $stmtObat->execute([$id_obat]);
        $obat = $stmtObat->fetch();
        if (!$obat) throw new Exception("Obat tidak ditemukan.");
        if ($obat['stok'] < $jumlah) {
            throw new Exception("Stok obat '{$obat['nama_obat']}' tidak cukup (tersedia: {$obat['stok']}).");
        }

        // Cari id_resep jika belum terisi
        if ($id_resep_post <= 0 && $id_rm_post > 0) {
            $stmtC = $pdo->prepare("SELECT id_resep FROM resep WHERE id_rm = ? LIMIT 1");
            $stmtC->execute([$id_rm_post]);
            $id_resep_post = (int)$stmtC->fetchColumn();
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO detail_resep (id_resep, id_rm, id_obat, jumlah, aturan_pakai, dosis, jenis_resep, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Menunggu', NOW())
        ");
        $stmtIns->execute([$id_resep_post ?: null, $id_rm_post, $id_obat, $jumlah, $dosis, $dosis, $jenis_resep]);

        $success = 1;
        $jenisLabel = ($jenis_resep === 'racikan') ? 'Obat Racikan' : 'Obat Jadi (Siap Langsung)';
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => "Obat '{$obat['nama_obat']}' ({$jumlah}) kategori <strong>{$jenisLabel}</strong> berhasil ditambahkan ke resep.",
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 6: SERAHKAN 1 ITEM OBAT SECARA SATUAN / PARSIAL
    // ══════════════════════════════════════════════════════════════
    elseif ($action === 'serahkan_item') {
        if ($id_detail <= 0) throw new Exception("ID Item Obat tidak valid.");

        // Ambil data detail_resep
        $stmtItem = $pdo->prepare("
            SELECT dr.*, o.nama_obat, o.stok, o.satuan, p.nama AS nama_pasien, r.id_antrean, r.id_resep
            FROM detail_resep dr
            JOIN obat o ON dr.id_obat = o.id_obat
            JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
            JOIN pasien p ON rm.id_pasien = p.id_pasien
            LEFT JOIN resep r ON dr.id_resep = r.id_resep
            WHERE dr.id_detail = ?
        ");
        $stmtItem->execute([$id_detail]);
        $item = $stmtItem->fetch();
        if (!$item) throw new Exception("Item resep obat tidak ditemukan.");

        if ($item['status'] === 'Diberikan') {
            throw new Exception("Obat ini sudah diserahkan sebelumnya.");
        }

        if ($item['stok'] < $item['jumlah']) {
            throw new Exception("Stok obat '{$item['nama_obat']}' tidak cukup (butuh: {$item['jumlah']}, sisa: {$item['stok']}).");
        }

        // Potong stok obat
        $pdo->prepare("UPDATE obat SET stok = stok - ? WHERE id_obat = ?")->execute([$item['jumlah'], $item['id_obat']]);

        // Update status item -> Diberikan
        $pdo->prepare("UPDATE detail_resep SET status = 'Diberikan' WHERE id_detail = ?")->execute([$id_detail]);

        // Cek apakah seluruh item di resep/rm ini sudah 'Diberikan'
        $idRm = $item['id_rm'];
        $idRes = $item['id_resep'];
        $sisaBelumDiberikan = 0;

        if ($idRes > 0) {
            $sisaBelumDiberikan = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE id_resep = {$idRes} AND status != 'Diberikan'")->fetchColumn();
            if ($sisaBelumDiberikan === 0) {
                $pdo->prepare("UPDATE resep SET status_resep = 'selesai', updated_at = NOW() WHERE id_resep = ?")->execute([$idRes]);
                if (!empty($item['id_antrean'])) {
                    $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_antrean = ?")->execute([$item['id_antrean']]);
                }
            }
        } else {
            $sisaBelumDiberikan = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE id_rm = {$idRm} AND status != 'Diberikan'")->fetchColumn();
            if ($sisaBelumDiberikan === 0) {
                $idAnt = $pdo->query("SELECT a.id_antrean FROM antrean a JOIN rekam_medis rm ON a.id_pasien = rm.id_pasien WHERE rm.id_rm = {$idRm} ORDER BY a.id_antrean DESC LIMIT 1")->fetchColumn();
                if ($idAnt) {
                    $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_antrean = ?")->execute([$idAnt]);
                }
            }
        }

        $success = 1;
        $infoTeks = "Obat <strong>{$item['nama_obat']}</strong> ({$item['jumlah']} {$item['satuan']}) telah diserahkan langsung ke pasien <strong>" . htmlspecialchars($item['nama_pasien']) . "</strong>. Stok terpotong.";
        if ($sisaBelumDiberikan === 0) {
            $infoTeks .= " Semua obat pasien ini telah lengkap diserahkan! Antrean ditutup (Selesai).";
        }
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => $infoTeks,
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // AKSI 7: TOGGLE JENIS OBAT (NON_RACIKAN <-> RACIKAN)
    // ══════════════════════════════════════════════════════════════
    elseif ($action === 'toggle_racik') {
        if ($id_detail <= 0) throw new Exception("ID Item Obat tidak valid.");
        $ke = $_GET['ke'] ?? '';
        if (!in_array($ke, ['non_racikan', 'racikan'])) {
            // Toggle otomatis
            $curr = $pdo->query("SELECT jenis_resep FROM detail_resep WHERE id_detail = {$id_detail}")->fetchColumn();
            $ke = ($curr === 'racikan') ? 'non_racikan' : 'racikan';
        }

        $stmtUp = $pdo->prepare("UPDATE detail_resep SET jenis_resep = ? WHERE id_detail = ?");
        $stmtUp->execute([$ke, $id_detail]);

        $namaObat = $pdo->query("SELECT o.nama_obat FROM detail_resep dr JOIN obat o ON dr.id_obat = o.id_obat WHERE dr.id_detail = {$id_detail}")->fetchColumn();
        $keLabel = ($ke === 'racikan') ? 'Obat Racikan (Perlu Diracik)' : 'Obat Jadi (Siap Diserahkan Langsung)';

        $success = 1;
        $_SESSION['apotek_msg'] = [
            'success' => 1,
            'errors'  => [],
            'info'    => "Klasifikasi obat <strong>" . htmlspecialchars($namaObat) . "</strong> diubah menjadi: <strong>{$keLabel}</strong>.",
        ];
    } else {
        throw new Exception("Aksi tidak valid atau tidak dikenali.");
    }

    $pdo->commit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['apotek_msg'] = [
        'success' => 0,
        'errors'  => [$e->getMessage()],
    ];
}

$redirectTo = 'index.php';
if ((isset($_GET['ref']) && $_GET['ref'] === 'flow_obat') || (isset($_POST['ref']) && $_POST['ref'] === 'flow_obat')) {
    $redirectTo = 'flow_obat.php';
} elseif (isset($_GET['tab'])) {
    $redirectTo = 'index.php?tab=' . urlencode($_GET['tab']);
}

header("Location: $redirectTo");
exit;
