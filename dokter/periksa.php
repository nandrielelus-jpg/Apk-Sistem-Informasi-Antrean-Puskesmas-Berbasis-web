<?php
require_once '../config/koneksi.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Validasi Login Sesi Dokter
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Ambil Profil Dokter yang sedang Login
$stmtDok = $pdo->prepare("
    SELECT d.id_dokter, d.nama_dokter, d.id_poli, d.jadwal, p.nama_poli 
    FROM dokter d 
    LEFT JOIN poli p ON d.id_poli = p.id_poli 
    WHERE d.id_user = ?
");
$stmtDok->execute([$_SESSION['user_id']]);
$currentDokter = $stmtDok->fetch();

if (!$currentDokter) {
    header("Location: index.php");
    exit;
}

$id_dokter = (int)$currentDokter['id_dokter'];
$idPoliDokter = (int)$currentDokter['id_poli'];

// Parameter Antrean
$id_antrean = isset($_GET['id_antrean']) ? (int)$_GET['id_antrean'] : 0;
$id_pasien  = isset($_GET['id_pasien'])  ? (int)$_GET['id_pasien']  : 0;

if (!$id_antrean) {
    header("Location: index.php");
    exit;
}

// Ambil Data Antrean Pasien, Poli Tujuan, dan Dokter Pilihan
$stmtAntrean = $pdo->prepare("
    SELECT a.*, pol.nama_poli, p.nama AS nama_pasien, p.nik, p.tanggal_lahir, p.jenis_kelamin, p.alamat, d.nama_dokter AS nama_dokter_pilihan
    FROM antrean a
    JOIN poli pol ON a.id_poli = pol.id_poli
    JOIN pasien p ON a.id_pasien = p.id_pasien
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    WHERE a.id_antrean = ?
");
$stmtAntrean->execute([$id_antrean]);
$antreanData = $stmtAntrean->fetch();

// ══════════════════════════════════════════════════════════════════════════
// 🔒 STRICT SECURITY & AUTHORIZATION CHECK:
// Setiap halaman hanya bisa diakses dokter terkait (sesuai Poliklinik & Dokter tugasnya).
// ══════════════════════════════════════════════════════════════════════════
$isAuthorized = true;
$unauthorizedReason = '';

if (!$antreanData) {
    $isAuthorized = false;
    $unauthorizedReason = 'Data tiket antrean ini tidak ditemukan dalam sistem SIMRS.';
} elseif ((int)$antreanData['id_poli'] !== $idPoliDokter) {
    $isAuthorized = false;
    $unauthorizedReason = 'Tiket antrean ini terdaftar untuk <strong>' . htmlspecialchars($antreanData['nama_poli']) . '</strong>. Anda login sebagai DPJP di <strong>' . htmlspecialchars($currentDokter['nama_poli']) . '</strong> (' . htmlspecialchars($currentDokter['nama_dokter']) . '). Sesuai kebijakan isolasi privasi & data medis, setiap dokter hanya berwenang memeriksa antrean di unit polikliniknya sendiri.';
} elseif (!empty($antreanData['id_dokter']) && (int)$antreanData['id_dokter'] !== $id_dokter) {
    $isAuthorized = false;
    $unauthorizedReason = 'Pasien ini secara spesifik memilih dokter pemeriksa <strong>' . htmlspecialchars($antreanData['nama_dokter_pilihan'] ?? 'Dokter Lain') . '</strong>. Anda login sebagai <strong>' . htmlspecialchars($currentDokter['nama_dokter']) . '</strong>. Halaman ini hanya dapat diakses oleh dokter yang dipilih oleh pasien.';
}

if (!$isAuthorized) {
    include '../includes/dokter_header.php';
    ?>
    <div style="max-width:760px; margin:40px auto; background:#ffffff; border-radius:20px; border:1px solid #fee2e2; box-shadow:0 10px 30px rgba(220, 38, 38, 0.08); overflow:hidden;">
        <div style="background:linear-gradient(135deg, #ef4444 0%, #b91c1c 100%); padding:28px; text-align:center; color:#ffffff;">
            <div style="width:68px; height:68px; border-radius:20px; background:rgba(255,255,255,0.2); border:2px solid rgba(255,255,255,0.4); display:flex; align-items:center; justify-content:center; margin:0 auto 14px; font-size:2.2rem;">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <h2 style="font-size:1.35rem; font-weight:900; margin-bottom:4px; letter-spacing:-0.02em;">Akses Pemeriksaan Ditolak</h2>
            <p style="font-size:0.85rem; opacity:0.9; margin:0;">Protokol Keamanan Hak Akses Dokter SIMRS</p>
        </div>
        <div style="padding:32px 28px; text-align:center;">
            <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:12px; padding:18px 20px; font-size:0.88rem; color:#991b1b; line-height:1.6; text-align:left; margin-bottom:24px;">
                <div style="font-weight:800; display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                    <i class="bi bi-exclamation-triangle-fill"></i> Hak Akses Poliklinik Tidak Sesuai
                </div>
                <?= $unauthorizedReason ?>
            </div>
            <a href="index.php" class="btn-modern-primary" style="padding:12px 24px; font-size:0.9rem;">
                <i class="bi bi-arrow-left"></i> Kembali ke Antrean <?= htmlspecialchars($currentDokter['nama_poli']) ?>
            </a>
        </div>
    </div>
    <?php
    include '../includes/dokter_footer.php';
    exit;
}

// Pastikan id_pasien sesuai dengan antrean
$id_pasien = (int)$antreanData['id_pasien'];

// Validasi Status: Pasien harus sudah dipanggil & diverifikasi oleh Admin Loket terlebih dahulu
if ($antreanData['status'] === 'Menunggu') {
    include '../includes/dokter_header.php';
    ?>
    <div style="max-width:760px; margin:40px auto; background:#ffffff; border-radius:20px; border:1px solid #fed7aa; box-shadow:0 10px 30px rgba(234, 88, 12, 0.08); overflow:hidden;">
        <div style="background:linear-gradient(135deg, #f97316 0%, #ea580c 100%); padding:28px; text-align:center; color:#ffffff;">
            <div style="width:68px; height:68px; border-radius:20px; background:rgba(255,255,255,0.2); border:2px solid rgba(255,255,255,0.4); display:flex; align-items:center; justify-content:center; margin:0 auto 14px; font-size:2.2rem;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <h2 style="font-size:1.35rem; font-weight:900; margin-bottom:4px; letter-spacing:-0.02em;">Pasien Belum Melalui Loket Admin</h2>
            <p style="font-size:0.85rem; opacity:0.9; margin:0;">Protokol Alur Pelayanan Puskesmas</p>
        </div>
        <div style="padding:32px 28px; text-align:center;">
            <div style="background:#fff7ed; border:1px solid #ffedd5; border-radius:12px; padding:18px 20px; font-size:0.88rem; color:#9a3412; line-height:1.6; text-align:left; margin-bottom:24px;">
                <div style="font-weight:800; display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                    <i class="bi bi-info-circle-fill"></i> Pasien Belum Dipanggil di Loket Pendaftaran
                </div>
                Pasien atas nama <strong><?= htmlspecialchars($antreanData['nama_pasien']) ?></strong> (No. Antrean: <strong>#<?= str_pad($antreanData['no_antrean'], 3, '0', STR_PAD_LEFT) ?></strong>) masih berstatus <em>Menunggu di Loket</em>. Sesuai alur, pasien harus dipanggil dan diverifikasi oleh petugas Admin Loket terlebih dahulu sebelum dapat masuk ke ruang periksa dokter.
            </div>
            <a href="index.php" class="btn-modern-primary" style="padding:12px 24px; font-size:0.9rem;">
                <i class="bi bi-arrow-left"></i> Kembali ke Antrean <?= htmlspecialchars($currentDokter['nama_poli']) ?>
            </a>
        </div>
    </div>
    <?php
    include '../includes/dokter_footer.php';
    exit;
}

// Ambil daftar obat yang tersedia di apotek (termasuk stok untuk validasi)
$daftarObat = $pdo->query("SELECT id_obat, kode_obat, nama_obat, satuan, stok, kategori FROM obat ORDER BY nama_obat ASC")->fetchAll();

// Ambil Riwayat Rekam Medis Sebelumnya untuk Pasien ini (Maksimal 3 kunjungan terakhir)
$stmtRiwayatLalu = $pdo->prepare("
    SELECT rm.*, d.nama_dokter, p.nama_poli 
    FROM rekam_medis rm
    JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli p ON d.id_poli = p.id_poli
    WHERE rm.id_pasien = ?
    ORDER BY rm.tanggal DESC
    LIMIT 3
");
$stmtRiwayatLalu->execute([$id_pasien]);
$riwayatLalu = $stmtRiwayatLalu->fetchAll();

// ===== PROSES SIMPAN HASIL PEMERIKSAAN MEDIS =====
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keluhan   = trim($_POST['keluhan'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $tensi     = trim($_POST['tensi'] ?? '');
    $suhu      = trim($_POST['suhu'] ?? '');
    $berat     = trim($_POST['berat'] ?? '');
    $catatan   = trim($_POST['resep'] ?? '');
    
    // Gabungkan tanda vital ke dalam keluhan jika diisi
    $vitalArr = [];
    if (!empty($tensi)) $vitalArr[] = "TD: {$tensi} mmHg";
    if (!empty($suhu))  $vitalArr[] = "Suhu: {$suhu} °C";
    if (!empty($berat)) $vitalArr[] = "BB: {$berat} kg";
    
    $fullKeluhan = $keluhan;
    if (!empty($vitalArr)) {
        $fullKeluhan .= "\n[Tanda Vital: " . implode(' | ', $vitalArr) . "]";
    }

    $mode_resep = $_POST['mode_resep'] ?? 'dengan_resep';
    $obat_ids   = $_POST['obat_id'] ?? [];
    $jumlahs    = $_POST['jumlah']  ?? [];
    $aturan_arr = $_POST['aturan_pakai'] ?? $_POST['dosis'] ?? [];
    $jenis_arr  = $_POST['jenis_resep'] ?? [];

    if ($keluhan === '' || $diagnosis === '') {
        $error = 'Keluhan Utama dan Diagnosis Medis wajib diisi sebelum menyimpan.';
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Simpan Rekam Medis
            $stmtRm = $pdo->prepare("
                INSERT INTO rekam_medis (id_pasien, id_dokter, tanggal, keluhan, diagnosis, resep) 
                VALUES (?, ?, NOW(), ?, ?, ?)
            ");
            $stmtRm->execute([$id_pasien, $id_dokter, $fullKeluhan, $diagnosis, $catatan]);
            $id_rm = $pdo->lastInsertId();

            // Cek apakah ada obat valid yang dipilih
            $validObats = [];
            if ($mode_resep === 'dengan_resep' && !empty($obat_ids)) {
                foreach ($obat_ids as $idx => $id_obat) {
                    $id_ob = (int)$id_obat;
                    $jml   = isset($jumlahs[$idx]) ? (int)$jumlahs[$idx] : 0;
                    $aturan = trim($aturan_arr[$idx] ?? '');
                    $jenis  = $jenis_arr[$idx] ?? 'non_racikan';
                    if (!in_array($jenis, ['non_racikan', 'racikan'])) {
                        $jenis = (stripos($aturan, 'puyer') !== false || stripos($aturan, 'racik') !== false) ? 'racikan' : 'non_racikan';
                    }
                    if ($id_ob > 0 && $jml > 0) {
                        $validObats[] = [
                            'id_obat'     => $id_ob,
                            'jumlah'      => $jml,
                            'aturan'      => $aturan,
                            'jenis_resep' => $jenis
                        ];
                    }
                }
            }

            // 2. Simpan Resep Elektronik ke Apotek (Tabel resep & detail_resep)
            if (!empty($validObats)) {
                // Header Resep
                $stmtResep = $pdo->prepare("
                    INSERT INTO resep (id_antrean, id_kunjungan, id_rm, id_pasien, id_dokter, tanggal_resep, status_resep)
                    VALUES (?, ?, ?, ?, ?, NOW(), 'menunggu')
                ");
                $stmtResep->execute([$id_antrean, $id_antrean, $id_rm, $id_pasien, $id_dokter]);
                $id_resep = $pdo->lastInsertId();

                // Detail Resep
                $stmtDr = $pdo->prepare("
                    INSERT INTO detail_resep (id_resep, id_rm, id_obat, jumlah, aturan_pakai, dosis, jenis_resep, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Menunggu')
                ");
                foreach ($validObats as $item) {
                    $stmtDr->execute([$id_resep, $id_rm, $item['id_obat'], $item['jumlah'], $item['aturan'], $item['aturan'], $item['jenis_resep']]);
                }

                // 3. Update Status Antrean -> Menunggu Obat (Pasien menuju Loket Farmasi)
                $pdo->prepare("UPDATE antrean SET status = 'Menunggu Obat' WHERE id_antrean = ?")->execute([$id_antrean]);
            } else {
                // Opsi "Tanpa Resep" atau tidak ada obat -> Status Antrean langsung Selesai
                $pdo->prepare("UPDATE antrean SET status = 'Selesai' WHERE id_antrean = ?")->execute([$id_antrean]);
            }

            $pdo->commit();
            header("Location: index.php?selesai=1");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Gagal menyimpan data pemeriksaan: ' . $e->getMessage();
        }
    }
}

include '../includes/dokter_header.php';

$tglLahir = (!empty($antreanData['tanggal_lahir'])) ? $antreanData['tanggal_lahir'] : date('Y-m-d');
$umur = date_diff(date_create($tglLahir), date_create('today'))->y;
$noAntreFormatted = str_pad($antreanData['no_antrean'], 3, '0', STR_PAD_LEFT);
$noRmFormatted    = 'RM-' . str_pad($antreanData['id_pasien'], 4, '0', STR_PAD_LEFT);
?>

<style>
    /* Styling Elegan Form Pemeriksaan Medis */
    .periksa-container {
        display: grid;
        grid-template-columns: 310px 1fr;
        gap: 24px;
        align-items: start;
    }
    @media (max-width: 1024px) {
        .periksa-container { grid-template-columns: 1fr; }
    }

    /* Kartu Pasien (Kiri) */
    .patient-summary-card {
        background: #ffffff;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-xl);
        overflow: hidden;
        box-shadow: var(--shadow-card);
        position: sticky;
        top: 96px;
    }
    .patient-summary-header {
        background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%);
        border-bottom: 2px solid #df9f1a;
        padding: 24px 20px;
        text-align: center;
        color: #ffffff;
        position: relative;
    }
    .patient-avatar-box {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        background: rgba(223, 159, 26, 0.2);
        border: 2px solid #df9f1a;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 12px;
        font-size: 1.5rem;
        font-weight: 900;
        color: #df9f1a;
    }
    .patient-name-title {
        font-family: 'Cinzel', serif;
        font-size: 1.1rem;
        font-weight: 800;
        margin-bottom: 3px;
        line-height: 1.3;
        color: #ffffff;
    }
    .patient-rm-pill {
        display: inline-block;
        background: rgba(223, 159, 26, 0.2);
        color: #df9f1a;
        border: 1px solid rgba(223, 159, 26, 0.4);
        padding: 3px 12px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        letter-spacing: 0.05em;
        margin-top: 4px;
    }

    .patient-details-body {
        padding: 20px;
    }
    .patient-meta-item {
        margin-bottom: 14px;
    }
    .patient-meta-label {
        font-size: 0.68rem;
        font-weight: 800;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.06em;
        margin-bottom: 3px;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .patient-meta-value {
        font-size: 0.85rem;
        font-weight: 700;
        color: var(--text-main);
    }

    /* Form Rekam Medis (Kanan) */
    .emr-form-section {
        background: #ffffff;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-xl);
        padding: 24px 28px;
        margin-bottom: 20px;
        box-shadow: var(--shadow-card);
    }
    .emr-section-title {
        font-size: 0.98rem;
        font-weight: 800;
        color: var(--text-main);
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 14px;
        border-bottom: 1px solid var(--border-light);
        margin-bottom: 20px;
    }
    .emr-section-title i {
        font-size: 1.2rem;
        color: var(--primary);
    }

    .form-label-modern {
        display: block;
        font-size: 0.74rem;
        font-weight: 800;
        color: #334155;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-bottom: 6px;
    }
    .form-label-modern span.req {
        color: #dc2626;
    }

    .form-input-modern, .form-textarea-modern {
        width: 100%;
        padding: 10px 14px;
        border: 1.5px solid var(--border-light);
        border-radius: var(--radius-md);
        font-size: 0.86rem;
        font-family: inherit;
        outline: none;
        transition: all 0.2s ease;
        background: #ffffff;
    }
    .form-input-modern:focus, .form-textarea-modern:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }

    /* Grid Tanda Vital */
    .vital-signs-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 14px;
        background: #f8fafc;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-lg);
        padding: 16px;
        margin-bottom: 18px;
    }
    @media (max-width: 640px) {
        .vital-signs-grid { grid-template-columns: 1fr; }
    }

    /* Quick Diagnosis Chips */
    .quick-chips-wrap {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
        margin-top: 8px;
        min-height: 36px;
        transition: all 0.2s ease;
    }
    .chip-btn {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        padding: 5px 12px;
        border-radius: 8px;
        font-size: 0.74rem;
        font-weight: 700;
        color: #334155;
        cursor: pointer;
        transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        display: inline-flex;
        align-items: center;
        gap: 5px;
        user-select: none;
    }
    .chip-btn:hover {
        background: #e2e8f0;
        color: #0f172a;
        border-color: #94a3b8;
        transform: translateY(-1px);
    }
    .chip-btn.chip-matched {
        background: linear-gradient(135deg, #ecfdf5 0%, #f0fdf4 100%);
        border: 1.5px solid #86efac;
        color: #065f46;
        box-shadow: 0 2px 6px rgba(16, 185, 129, 0.12);
        animation: pulseSoft 0.25s ease-out;
    }
    .chip-btn.chip-matched:hover {
        background: #dcfce7;
        border-color: #4ade80;
        color: #047857;
        box-shadow: 0 4px 10px rgba(16, 185, 129, 0.22);
        transform: translateY(-2px);
    }
    .chip-btn.chip-active {
        background: #059669 !important;
        border-color: #047857 !important;
        color: #ffffff !important;
        box-shadow: 0 2px 8px rgba(5, 150, 105, 0.32) !important;
    }
    @keyframes pulseSoft {
        0% { transform: scale(0.96); opacity: 0.6; }
        100% { transform: scale(1); opacity: 1; }
    }

    /* Resep Baris */
    .resep-item-row {
        display: grid;
        grid-template-columns: 1fr 135px 85px 1.2fr 40px;
        gap: 10px;
        align-items: center;
        margin-bottom: 10px;
        animation: fadeIn 0.2s ease;
    }
    @keyframes fadeIn {
        from { opacity:0; transform: translateY(-4px); }
        to { opacity:1; transform: translateY(0); }
    }
    .btn-delete-row {
        width: 38px;
        height: 38px;
        border-radius: var(--radius-md);
        border: 1px solid #fee2e2;
        background: #fef2f2;
        color: #dc2626;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        transition: all 0.15s ease;
    }
    .btn-delete-row:hover {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* ── Panel Rekomendasi Terapi Obat Standar ── */
    .rekomendasi-obat-panel {
        background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
        border: 1.5px solid #a7f3d0;
        border-radius: var(--radius-lg);
        padding: 16px 20px;
        margin-bottom: 20px;
        box-shadow: 0 4px 14px rgba(5, 150, 105, 0.08);
        transition: all 0.25s ease;
    }
    .rek-obat-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 14px;
        padding-bottom: 12px;
        border-bottom: 1px dashed #bbf7d0;
    }
    .rek-obat-title-group h4 {
        font-size: 0.92rem;
        font-weight: 800;
        color: #065f46;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
    }
    .rek-obat-title-group p {
        font-size: 0.74rem;
        color: #047857;
        margin: 3px 0 0;
    }
    .btn-apply-all-package {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, #059669 0%, #047857 100%);
        color: #ffffff;
        border: none;
        padding: 8px 16px;
        border-radius: 8px;
        font-size: 0.78rem;
        font-weight: 800;
        cursor: pointer;
        box-shadow: 0 3px 10px rgba(5, 150, 105, 0.25);
        transition: all 0.18s ease;
    }
    .btn-apply-all-package:hover {
        background: linear-gradient(135deg, #047857 0%, #064e3b 100%);
        transform: translateY(-1px);
        box-shadow: 0 5px 14px rgba(5, 150, 105, 0.35);
    }
    .rek-obat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 12px;
    }
    .rek-obat-card {
        background: #ffffff;
        border: 1px solid #bbf7d0;
        border-radius: 10px;
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 8px;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
        transition: all 0.2s ease;
    }
    .rek-obat-card:hover {
        border-color: #10b981;
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        transform: translateY(-2px);
    }
    .rek-obat-card-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
    }
    .rek-obat-name {
        font-size: 0.82rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.3;
    }
    .rek-obat-role {
        font-size: 0.68rem;
        font-weight: 700;
        color: #059669;
        margin-top: 2px;
    }
    .rek-obat-dosis {
        font-size: 0.72rem;
        color: #334155;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 4px 8px;
        border-radius: 6px;
        line-height: 1.4;
    }
    .rek-obat-card-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        margin-top: 4px;
    }
    .rek-obat-stock-badge {
        font-size: 0.68rem;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 4px;
    }
    .rek-obat-stock-badge.ready {
        background: #dcfce7;
        color: #15803d;
        border: 1px solid #bbf7d0;
    }
    .rek-obat-stock-badge.out {
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fde68a;
    }
    .btn-apply-single-drug {
        background: #f0fdf4;
        color: #059669;
        border: 1px solid #a7f3d0;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 0.72rem;
        font-weight: 800;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .btn-apply-single-drug:hover {
        background: #059669;
        color: #ffffff;
        border-color: #059669;
    }

    /* ── Bilah Pencarian Cepat Obat di Apotek ── */
    .quick-drug-search-wrapper {
        position: relative;
        margin-bottom: 16px;
    }
    .search-drug-box {
        position: relative;
        display: flex;
        align-items: center;
    }
    .search-drug-box i.bi-search {
        position: absolute;
        left: 14px;
        color: #64748b;
        font-size: 0.85rem;
    }
    .search-drug-input {
        width: 100%;
        padding: 10px 38px 10px 38px;
        border: 1.5px solid var(--border-light);
        border-radius: var(--radius-md);
        font-size: 0.84rem;
        font-family: inherit;
        outline: none;
        background: #f8fafc;
        transition: all 0.2s ease;
    }
    .search-drug-input:focus {
        background: #ffffff;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }
    .btn-clear-drug-search {
        position: absolute;
        right: 12px;
        background: none;
        border: none;
        color: #94a3b8;
        font-size: 1.1rem;
        cursor: pointer;
        padding: 0 4px;
        display: none;
    }
    .search-drug-dropdown {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-lg);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        max-height: 280px;
        overflow-y: auto;
        z-index: 100;
        display: none;
    }
    .search-drug-item {
        padding: 10px 14px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        transition: background 0.15s ease;
    }
    .search-drug-item:last-child {
        border-bottom: none;
    }
    .search-drug-item:hover {
        background: #f0fdf4;
    }
    .search-drug-item-left {
        display: flex;
        flex-direction: column;
    }
    .search-drug-item-name {
        font-size: 0.84rem;
        font-weight: 800;
        color: #0f172a;
    }
    .search-drug-item-category {
        font-size: 0.7rem;
        font-weight: 600;
        color: #64748b;
    }
    .search-drug-item-stock {
        font-size: 0.72rem;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 6px;
        background: #f1f5f9;
        color: #334155;
    }
    .badge-macam-counter {
        font-size: 0.72rem;
        font-weight: 800;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
        padding: 3px 10px;
        border-radius: 999px;
    }
</style>

<!-- Navigasi Kembali & Judul -->
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <a href="index.php" class="btn-modern-secondary" style="font-size:0.8rem; padding:8px 14px;">
        <i class="bi bi-arrow-left"></i>
        <span>Kembali ke Daftar Antrean <?= htmlspecialchars($currentDokter['nama_poli']) ?></span>
    </a>

    <div style="display:flex; align-items:center; gap:8px;">
        <span class="status-badge-modern diperiksa">
            <span class="pulse-dot-blue"></span> Sedang Melakukan Pemeriksaan Medis
        </span>
    </div>
</div>

<!-- Pesan Error Jika Ada -->
<?php if ($error): ?>
<div style="background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:14px 18px; border-radius:12px; font-size:0.85rem; font-weight:600; margin-bottom:20px; display:flex; align-items:center; gap:10px;">
    <i class="bi bi-exclamation-triangle-fill" style="font-size:1.1rem; color:#dc2626;"></i>
    <span><?= htmlspecialchars($error) ?></span>
</div>
<?php endif; ?>

<form method="POST">
<div class="periksa-container">

    <!-- ══════════════════════════════════════════════ -->
    <!-- ══ KOLOM KIRI: SUMMARY DATA PASIEN & REKAM ══ -->
    <!-- ══════════════════════════════════════════════ -->
    <div>
        <div class="patient-summary-card">
            <!-- Header Kartu -->
            <div class="patient-summary-header">
                <div class="patient-avatar-box">
                    <?= strtoupper(substr($antreanData['nama_pasien'], 0, 1)) ?>
                </div>
                <div class="patient-name-title"><?= htmlspecialchars($antreanData['nama_pasien']) ?></div>
                <div class="patient-rm-pill"><?= $noRmFormatted ?></div>
            </div>

            <!-- Detail Pasien -->
            <div class="patient-details-body">
                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-ticket-perforated"></i> Nomor Tiket Antrean</div>
                    <div class="patient-meta-value" style="color:var(--primary); font-size:1.15rem; font-weight:900;">
                        #<?= $noAntreFormatted ?> &bull; <?= htmlspecialchars($antreanData['nama_poli']) ?>
                    </div>
                </div>

                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-person"></i> Umur / Jenis Kelamin</div>
                    <div class="patient-meta-value">
                        <?= $umur ?> Tahun &bull; <?= ($antreanData['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan') ?>
                    </div>
                </div>

                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-credit-card"></i> Nomor Induk Kependudukan (NIK)</div>
                    <div class="patient-meta-value" style="font-family:monospace;">
                        <?= htmlspecialchars($antreanData['nik'] ?? '-') ?>
                    </div>
                </div>

                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-calendar-event"></i> Tanggal Lahir</div>
                    <div class="patient-meta-value">
                        <?= date('d M Y', strtotime($tglLahir)) ?>
                    </div>
                </div>

                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-geo-alt"></i> Alamat Domisili</div>
                    <div class="patient-meta-value" style="font-size:0.8rem; font-weight:500; color:#475569;">
                        <?= htmlspecialchars($antreanData['alamat'] ?: 'Tidak ada catatan alamat') ?>
                    </div>
                </div>

                <hr style="border:none; border-top:1px solid var(--border-light); margin:16px 0;">

                <div class="patient-meta-item">
                    <div class="patient-meta-label"><i class="bi bi-person-badge"></i> Dokter DPJP Bertugas</div>
                    <div class="patient-meta-value" style="color:var(--primary-dark);">
                        <?= htmlspecialchars($currentDokter['nama_dokter']) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Riwayat Singkat Kunjungan Sebelumnya -->
        <?php if (!empty($riwayatLalu)): ?>
        <div style="background:#ffffff; border:1px solid var(--border-light); border-radius:var(--radius-xl); padding:18px; margin-top:16px; box-shadow:var(--shadow-card);">
            <div style="font-size:0.75rem; font-weight:800; color:var(--text-main); text-transform:uppercase; letter-spacing:0.04em; margin-bottom:12px; display:flex; align-items:center; gap:6px;">
                <i class="bi bi-clock-history" style="color:var(--primary);"></i>
                <span>Riwayat Pasien Sebelumnya</span>
            </div>
            <?php foreach ($riwayatLalu as $rl): ?>
            <div style="border-left:3px solid var(--primary-border); padding-left:10px; margin-bottom:12px; font-size:0.78rem;">
                <div style="font-weight:700; color:var(--text-main);"><?= date('d M Y', strtotime($rl['tanggal'])) ?> &bull; <?= htmlspecialchars($rl['nama_poli'] ?? 'Poli') ?></div>
                <div style="color:var(--text-muted); font-size:0.72rem; margin-top:2px;">
                    <strong>Diag:</strong> <?= htmlspecialchars($rl['diagnosis']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ══════════════════════════════════════════════ -->
    <!-- ══ KOLOM KANAN: FORM CLINICAL EXAMINATION ══ -->
    <!-- ══════════════════════════════════════════════ -->
    <div>
        <!-- Bagian 1: Anamnesa & Tanda Vital -->
        <div class="emr-form-section">
            <h3 class="emr-section-title">
                <i class="bi bi-file-earmark-medical"></i>
                <span>Anamnesa &amp; Tanda Vital Pasien</span>
            </h3>

            <!-- Grid Tanda Vital (Tensi, Suhu, BB) -->
            <div class="vital-signs-grid">
                <div>
                    <label class="form-label-modern">Tekanan Darah (TD)</label>
                    <input type="text" name="tensi" placeholder="mis: 120/80" class="form-input-modern">
                </div>
                <div>
                    <label class="form-label-modern">Suhu Tubuh (°C)</label>
                    <input type="text" name="suhu" placeholder="mis: 36.5" class="form-input-modern">
                </div>
                <div>
                    <label class="form-label-modern">Berat Badan (kg)</label>
                    <input type="number" step="0.1" name="berat" placeholder="mis: 55" class="form-input-modern">
                </div>
            </div>

            <!-- Keluhan Pasien -->
            <div style="margin-bottom:18px;">
                <label class="form-label-modern" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px;">
                    <span>Keluhan Utama &amp; Hasil Anamnesis <span class="req">*</span></span>
                    <span style="font-size:0.68rem; font-weight:700; color:#059669; display:inline-flex; align-items:center; gap:4px;">
                        <i class="bi bi-stars"></i> Rekomendasi otomatis aktif saat diisi
                    </span>
                </label>
                <textarea name="keluhan" id="inputKeluhan" rows="3" required class="form-textarea-modern"
                    placeholder="Catat anamnesis, keluhan fisik yang dirasakan pasien, durasi gejala..."><?= htmlspecialchars($_POST['keluhan'] ?? '') ?></textarea>
            </div>

            <!-- Diagnosis Klinis -->
            <div>
                <label class="form-label-modern" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px;">
                    <span>Hasil Diagnosis Klinis (ICD-10 / Temuan Medis) <span class="req">*</span></span>
                    <span id="rekomendasiStatusBadge" style="font-size:0.7rem; font-weight:700; color:#047857; background:#dcfce7; border:1px solid #bbf7d0; padding:2px 10px; border-radius:999px; display:none;">
                        <i class="bi bi-stars"></i> Rekomendasi Sesuai Keluhan
                    </span>
                </label>
                <textarea name="diagnosis" id="inputDiagnosis" rows="2" required class="form-textarea-modern"
                    placeholder="Tuliskan diagnosis akhir hasil pemeriksaan dokter..."><?= htmlspecialchars($_POST['diagnosis'] ?? '') ?></textarea>

                <!-- Quick Diagnosis Chips untuk memudahkan pengisian (Dinamis sesuai Anamnesis) -->
                <div style="margin-top:10px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
                        <span id="labelRekomendasi" style="font-size:0.68rem; font-weight:800; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.04em; display:flex; align-items:center; gap:5px;">
                            <i class="bi bi-lightning-charge-fill" style="color:#f59e0b;"></i> Rekomendasi Cepat:
                        </span>
                        <span id="keywordDetectedBadge" style="font-size:0.7rem; font-weight:700; color:#047857; background:#ecfdf5; border:1px solid #a7f3d0; padding:2px 10px; border-radius:999px; display:none;"></span>
                    </div>

                    <div class="quick-chips-wrap" id="containerRekomendasiChips">
                        <?php
                        $quickDiag = ['ISPA / Faringitis', 'Hipertensi Primer', 'Dispepsia / Gastritis', 'Karies Gigi / Gangren Pulpa', 'Gingivitis Akut', 'Febris / Demam', 'Dermatitis Alergi', 'Myalgia'];
                        foreach ($quickDiag as $qd):
                        ?>
                        <button type="button" class="chip-btn" onclick="tambahDiagnosis('<?= addslashes($qd) ?>')">
                            + <?= htmlspecialchars($qd) ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bagian 2: Resep Obat Elektronik (Langsung Sinkron ke Apoteker) -->
        <div class="emr-form-section">
            <div style="display:flex; align-items:center; justify-content:space-between; padding-bottom:14px; border-bottom:1px solid var(--border-light); margin-bottom:16px;">
                <h3 class="emr-section-title" style="margin:0; padding:0; border:none;">
                    <i class="bi bi-capsule-pill" style="color:#d97706;"></i>
                    <span>Resep Obat Elektronik (E-Prescription)</span>
                </h3>
                <div style="display:flex; align-items:center; gap:8px;">
                    <span class="badge-macam-counter" id="badgeMacamObat">0 Jenis Obat</span>
                    <button type="button" onclick="tambahBarisObat()" class="btn-modern-secondary" id="btnTambahObatManual" style="font-size:0.75rem; padding:6px 12px; background:#f0fdf4; color:#15803d; border-color:#bbf7d0;">
                        <i class="bi bi-plus-circle-fill"></i> Tambah Obat Manual
                    </button>
                </div>
            </div>

            <!-- OPSI PILIHAN: DENGAN RESEP VS TANPA RESEP -->
            <div style="margin-bottom:18px; padding:12px 16px; border-radius:14px; background:#f8fafc; border:1px solid #e2e8f0; display:flex; align-items:center; gap:20px; flex-wrap:wrap;">
                <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer; font-size:0.84rem; font-weight:800; color:#065f46;">
                    <input type="radio" name="mode_resep" value="dengan_resep" checked onchange="toggleModeResep(this.value)" style="accent-color:#059669; width:16px; height:16px;">
                    <span><i class="bi bi-prescription2"></i> Berikan E-Resep Obat (Pasien Menuju Apotek)</span>
                </label>
                <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer; font-size:0.84rem; font-weight:700; color:#64748b;">
                    <input type="radio" name="mode_resep" value="tanpa_resep" onchange="toggleModeResep(this.value)" style="accent-color:#059669; width:16px; height:16px;">
                    <span><i class="bi bi-check2-circle"></i> Tanpa Resep (Pasien Tidak Memerlukan Obat)</span>
                </label>
            </div>

            <div id="resepDetailWrapper">
            <!-- PANEL REKOMENDASI TERAPI OBAT (Muncul otomatis setelah diagnosis dipilih) -->
            <div id="panelRekomendasiObat" class="rekomendasi-obat-panel" style="display:none;">
                <div class="rek-obat-header">
                    <div class="rek-obat-title-group">
                        <h4><i class="bi bi-stars" style="color:#059669;"></i> <span id="rekObatDiagLabel">Rekomendasi Terapi Obat</span></h4>
                        <p id="rekObatSubLabel">Berdasarkan diagnosis yang dipilih — sesuai Formularium Nasional &amp; Panduan Klinis Puskesmas</p>
                    </div>
                    <button type="button" class="btn-apply-all-package" onclick="applyAllRecommendedDrugs()" id="btnApplyAllDrugs">
                        <i class="bi bi-check2-all"></i> Terapkan Semua Obat
                    </button>
                </div>
                <div class="rek-obat-grid" id="containerRekomendasiObat">
                    <!-- Drug cards rendered by JS -->
                </div>
            </div>

            <!-- PENCARIAN OBAT CEPAT -->
            <div class="quick-drug-search-wrapper">
                <div style="font-size:0.74rem; font-weight:800; color:#334155; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <i class="bi bi-search" style="color:#059669;"></i> Cari Obat di Apotek
                </div>
                <div class="search-drug-box">
                    <i class="bi bi-search"></i>
                    <input type="text" id="quickDrugSearch" class="search-drug-input"
                           placeholder="Ketik nama obat untuk mencari (mis: paracetamol, amoxicillin, antasida)..."
                           oninput="onDrugSearchInput(this.value)" autocomplete="off">
                    <button type="button" class="btn-clear-drug-search" id="btnClearDrugSearch" onclick="clearDrugSearch()" style="display:none;">
                        <i class="bi bi-x-circle-fill"></i>
                    </button>
                </div>
                <div class="search-drug-dropdown" id="drugSearchDropdown" style="display:none;"></div>
            </div>

            <!-- Header Kolom Obat -->
            <div style="display:grid; grid-template-columns:1fr 135px 85px 1.2fr 40px; gap:10px; margin-bottom:8px; font-size:0.7rem; font-weight:800; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.04em;">
                <div>Nama Obat &amp; Sediaan</div>
                <div>Tipe Resep</div>
                <div style="text-align:center;">Jumlah</div>
                <div>Aturan Pakai (Signa)</div>
                <div></div>
            </div>

            <!-- Kontainer Baris Obat -->
            <div id="obat-rows-container">
                <div class="resep-item-row">
                    <select name="obat_id[]" class="form-input-modern" onchange="onSelectObatChange(this)">
                        <option value="">&mdash; Pilih Obat &mdash;</option>
                        <?php foreach ($daftarObat as $ob): ?>
                        <option value="<?= $ob['id_obat'] ?>" data-stok="<?= $ob['stok'] ?>" <?= $ob['stok'] <= 0 ? 'disabled style="color:#94a3b8;"' : '' ?>>
                            <?= htmlspecialchars($ob['nama_obat']) ?> &bull; [Stok: <?= $ob['stok'] ?> <?= htmlspecialchars($ob['satuan']) ?>] <?= $ob['stok'] <= 0 ? '(Stok Habis)' : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="jenis_resep[]" class="form-input-modern text-xs" style="font-weight:700;">
                        <option value="non_racikan">📦 Obat Jadi</option>
                        <option value="racikan">🧪 Racikan / Puyer</option>
                    </select>

                    <input type="number" name="jumlah[]" min="1" value="1" placeholder="Jml" class="form-input-modern" style="text-align:center;" oninput="validateStokRow(this)" onchange="validateStokRow(this)">

                    <input type="text" name="aturan_pakai[]" placeholder="mis: 3x1 tablet sesudah makan" class="form-input-modern">

                    <button type="button" class="btn-delete-row" onclick="hapusBaris(this)" title="Hapus baris obat">
                        <i class="bi bi-trash3"></i>
                    </button>
                </div>
            </div>

            <!-- Petunjuk Dosis Cepat -->
            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:10px;">
                <span style="font-size:0.68rem; font-weight:700; color:var(--text-muted);">Template Aturan Pakai:</span>
                <?php
                $templateDosis = ['3x1 sesudah makan', '2x1 sebelum makan', '1x1 malam hari', '3x1 tablet jika demam'];
                foreach ($templateDosis as $td):
                ?>
                <button type="button" class="chip-btn" onclick="isiDosisAktif('<?= addslashes($td) ?>')">
                    <?= htmlspecialchars($td) ?>
                </button>
                <?php endforeach; ?>
            </div>

            <div style="margin-top:14px; padding:12px 16px; border-radius:14px; background:linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%); border:1px solid #a7f3d0; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <i class="bi bi-building-check" style="color:#059669; font-size:1.2rem;"></i>
                    <div style="font-size:0.76rem; color:#065f46; font-weight:700;">
                        <span>Apotek Penyerahan: <strong>Instalasi Farmasi Puskesmas Makassar</strong> (Loket 3 Apotek)</span>
                        <div style="font-size:0.69rem; color:#047857; font-weight:500; margin-top:2px;">
                            Resep yang disimpan otomatis sinkron ke antrean Petugas Apoteker &amp; pasien dapat melihat status atau mencari apotek via Portal Pasien.
                        </div>
                    </div>
                </div>
                <span style="font-size:0.7rem; font-weight:800; padding:4px 10px; border-radius:8px; background:#dcfce7; color:#15803d; border:1px solid #86efac; display:inline-flex; align-items:center; gap:5px;">
                    <i class="bi bi-shield-check"></i> E-Resep Terintegrasi
                </span>
            </div>
            </div><!-- end #resepDetailWrapper -->
        </div>

        <!-- Bagian 3: Catatan Instruksi Tambahan & Tombol Simpan -->
        <div class="emr-form-section">
            <h3 class="emr-section-title">
                <i class="bi bi-pencil-square"></i>
                <span>Instruksi Edukasi / Catatan Dokter</span>
            </h3>

            <div style="margin-bottom:20px;">
                <textarea name="resep" rows="2" class="form-textarea-modern"
                    placeholder="Instruksi tambahan bagi pasien (misal: kontrol ulang 3 hari lagi, hindari makanan pedas/asam, istirahat cukup)..."></textarea>
            </div>

            <!-- Tombol Submit Akhir -->
            <button type="submit" 
                    onclick="return confirm('Konfirmasi Simpan Rekam Medis:\nData pemeriksaan ini akan direkam secara resmi dan antrean pasien ini akan ditutup sebagai Selesai. Lanjutkan?')"
                    class="btn-modern-primary" style="width:100%; padding:14px; font-size:0.95rem; justify-content:center;">
                <i class="bi bi-check-circle-fill"></i>
                <span>Simpan Rekam Medis &amp; Selesaikan Pelayanan Pasien</span>
            </button>
        </div>
    </div>

</div>
</form>

<script>
// ══════════════════════════════════════════════════════════════════════════
// 🧠 BASIS PENGETAHUAN KLINIS PUSKESMAS & SISTEM REKOMENDASI DIAGNOSIS ICD-10
// Menyesuaikan rekomendasi secara realtime berdasarkan keluhan pasien
// ══════════════════════════════════════════════════════════════════════════
const CURRENT_POLI = <?= json_encode($currentDokter['nama_poli'] ?? '') ?>;

const CLINICAL_KNOWLEDGE_BASE = [
    // 1. Saluran Cerna / Gastrointestinal & Abdomen
    {
        category: 'Pencernaan',
        keywords: [
            'perut', 'kram perut', 'keram perut', 'mual', 'muntah', 'muntah-muntah', 'muntah muntah',
            'lambung', 'maag', 'mag', 'ulu hati', 'uluhati', 'perih', 'diare', 'mencret', 'bab cair',
            'melilit', 'kembung', 'begah', 'mules', 'asam lambung', 'gerd', 'panas dada', 'heartburn',
            'tinja', 'susah bab', 'sembelit', 'konstipasi', 'wasir', 'ambien', 'ambeien', 'darah bab',
            'buang air besar', 'bab', 'makan asam', 'pedas', 'keracunan', 'kolik', 'usus buntu', 'apendisitis'
        ],
        diagnoses: [
            { name: 'Dispepsia / Gastritis (K29.7)', triggers: ['lambung', 'maag', 'mag', 'ulu hati', 'uluhati', 'perih', 'mual', 'kembung', 'begah', 'asam lambung', 'perut'] },
            { name: 'Gastroenteritis Akut / GEA (A09)', triggers: ['diare', 'mencret', 'bab cair', 'muntah', 'buang air besar', 'mules', 'melilit', 'muntah muntah', 'mual muntah', 'bab'] },
            { name: 'Kolik Abdomen (R10.4)', triggers: ['keram perut', 'kram perut', 'melilit', 'kram', 'keram', 'kolik', 'mules', 'nyeri perut'] },
            { name: 'Keracunan Makanan / Food Poisoning (A05.9)', triggers: ['keracunan', 'muntah', 'mual muntah', 'muntah-muntah', 'muntah muntah', 'makanan'] },
            { name: 'GERD / Refluks Gastroesofageal (K21.9)', triggers: ['gerd', 'asam lambung', 'panas dada', 'heartburn', 'sendawa', 'mual'] },
            { name: 'Konstipasi / Sembelit (K59.0)', triggers: ['sembelit', 'konstipasi', 'susah bab', 'tinja keras'] },
            { name: 'Hemoroid / Wasir (K64.9)', triggers: ['wasir', 'ambien', 'ambeien', 'darah bab', 'benjolan anus'] },
            { name: 'Susp. Apendisitis Akut (K35.8)', triggers: ['usus buntu', 'perut kanan bawah', 'nyeri perut hebat', 'apendisitis'] }
        ]
    },

    // 2. Respiratori / Saluran Pernapasan & THT
    {
        category: 'Pernapasan',
        keywords: [
            'batuk', 'pilek', 'flu', 'ingus', 'bersin', 'tersumbat', 'sesak', 'sesak napas', 'napas sesak',
            'tenggorokan', 'nyeri menelan', 'sakit menelan', 'radang', 'serak', 'dahak', 'asma', 'mengi',
            'bengek', 'amandel', 'tonsil', 'hidung', 'faringitis', 'bronkitis', 'paru'
        ],
        diagnoses: [
            { name: 'ISPA / Common Cold (J00)', triggers: ['batuk', 'pilek', 'flu', 'bersin', 'hidung tersumbat', 'ingus', 'hidung'] },
            { name: 'Faringitis Akut (J02.9)', triggers: ['tenggorokan', 'nyeri menelan', 'sakit menelan', 'radang tenggorokan', 'serak'] },
            { name: 'Tonsilitis Akut / Radang Amandel (J03.9)', triggers: ['amandel', 'tonsil', 'sulit menelan', 'bengkak tenggorokan'] },
            { name: 'Bronkitis Akut (J20.9)', triggers: ['batuk berdahak', 'dahak', 'batuk lama', 'dada sesak'] },
            { name: 'Asma Bronkial Eksaserbasi Akut (J45.9)', triggers: ['asma', 'mengi', 'bengek', 'napas bunyi', 'sesak napas', 'sesak'] },
            { name: 'Rhinitis Alergi (J30.4)', triggers: ['bersin bersin', 'hidung berair', 'pilek pagi', 'alergi debu'] },
            { name: 'Pneumonia Komunitas (J18.9)', triggers: ['sesak berat', 'batuk parah', 'paru', 'napas cepat'] }
        ]
    },

    // 3. Demam / Infeksi Tropis & Sistemik
    {
        category: 'Demam & Tropis',
        keywords: [
            'demam', 'panas', 'meriang', 'menggigil', 'dingin', 'suhu tinggi', 'badan panas', 'febris',
            'bintik merah', 'ruam merah', 'trombosit', 'mimisan', 'gusi berdarah', 'lidah kotor',
            'lidah pahit', 'lemas', 'lemah', 'tifus', 'tipes', 'dbd', 'dengue', 'malaria'
        ],
        diagnoses: [
            { name: 'Febris / Demam Tidak Spesifik (R50.9)', triggers: ['demam', 'panas', 'meriang', 'febris', 'badan panas', 'suhu tinggi'] },
            { name: 'Susp. Demam Berdarah Dengue / DBD (A91)', triggers: ['dbd', 'dengue', 'bintik merah', 'trombosit', 'mimisan', 'menggigil'] },
            { name: 'Demam Tifoid / Typhoid Fever (A01.0)', triggers: ['tifus', 'tipes', 'lidah kotor', 'demam malam', 'perut sakit demam'] },
            { name: 'Varicella / Cacar Air (B01.9)', triggers: ['cacar', 'melenting', 'bintil air', 'cacar air'] },
            { name: 'Morbili / Campak (B05.9)', triggers: ['campak', 'ruam merah seluruh tubuh', 'bintik merah'] }
        ]
    },

    // 4. Neurologi, Kepala & Kardiovaskular
    {
        category: 'Saraf & Kardiovaskular',
        keywords: [
            'pusing', 'sakit kepala', 'pening', 'berputar', 'keliyengan', 'tengkuk', 'kaku leher',
            'leher tegang', 'leher kaku', 'tensi', 'hipertensi', 'darah tinggi', 'migrain', 'nyut nyut',
            'jantung', 'berdebar', 'nyeri dada', 'kesemutan', 'kebas', 'baal', 'vertigo', 'sempoyongan'
        ],
        diagnoses: [
            { name: 'Hipertensi Primer / Esensial (I10)', triggers: ['tensi', 'hipertensi', 'darah tinggi', 'tengkuk', 'leher tegang', 'leher kaku'] },
            { name: 'Cephalgia / Sakit Kepala (R51)', triggers: ['sakit kepala', 'pusing', 'pening', 'kepala sakit'] },
            { name: 'Tension Type Headache / TTH (G44.2)', triggers: ['leher tegang', 'kepala diikat', 'tengkuk berat', 'tegang'] },
            { name: 'Vertigo Perifer / BPPV (H81.3)', triggers: ['berputar', 'keliyengan', 'sempoyongan', 'vertigo', 'pusing berputar'] },
            { name: 'Migrain Tanpa Aura (G43.0)', triggers: ['migrain', 'nyut nyut', 'sakit sebelah', 'kepala sebelah'] },
            { name: 'Neuropati Perifer (G62.9)', triggers: ['kesemutan', 'kebas', 'baal', 'kebas kaki tangan'] }
        ]
    },

    // 5. Muskuloskeletal / Otot, Sendi & Tulang
    {
        category: 'Otot & Sendi',
        keywords: [
            'pegal', 'linu', 'pegel', 'nyeri otot', 'otot kaku', 'kram otot', 'encok', 'asam urat',
            'sendi', 'nyeri sendi', 'lutut', 'lutut sakit', 'sendi bengkak', 'pinggang', 'nyeri pinggang',
            'punggung', 'rematik', 'keseleo', 'terkilir', 'leher pegal', 'bahu'
        ],
        diagnoses: [
            { name: 'Myalgia / Nyeri Otot (M79.1)', triggers: ['pegal', 'linu', 'nyeri otot', 'otot kaku', 'badan pegal', 'pegel'] },
            { name: 'Low Back Pain / LBP (M54.5)', triggers: ['pinggang', 'nyeri pinggang', 'punggung', 'boyok'] },
            { name: 'Artritis Gout / Asam Urat (M10.9)', triggers: ['asam urat', 'jempol bengkak', 'sendi panas', 'gout'] },
            { name: 'Osteoarthritis / OA Lutut (M17.9)', triggers: ['lutut', 'sendi lutut', 'kaku pagi hari', 'bunyi gemertak sendi'] },
            { name: 'Sprain / Keseleo (T14.3)', triggers: ['keseleo', 'terkilir', 'engkel', 'salah urat'] }
        ]
    },

    // 6. Gigi & Mulut
    {
        category: 'Gigi & Mulut',
        keywords: [
            'gigi', 'sakit gigi', 'gigi berlubang', 'ngilu', 'gusi', 'gusi bengkak', 'gusi berdarah',
            'karang gigi', 'cabut gigi', 'sariawan', 'bau mulut', 'bibir pecah', 'pipi bengkak',
            'pulpitis', 'geraham'
        ],
        diagnoses: [
            { name: 'Karies Gigi / Karies Dentis (K02.9)', triggers: ['gigi berlubang', 'gigi hitam', 'lubang gigi', 'sakit gigi', 'gigi'] },
            { name: 'Pulpitis Akut / Gangren Pulpa (K04.0)', triggers: ['ngilu', 'nyut nyut gigi', 'gigi ngilu', 'sakit gigi malam'] },
            { name: 'Gingivitis Akut (K05.0)', triggers: ['gusi', 'gusi berdarah', 'gusi bengkak', 'radang gusi'] },
            { name: 'Periodontitis Kronis (K05.3)', triggers: ['gigi goyang', 'karang gigi', 'bau mulut', 'periodontitis'] },
            { name: 'Stomatitis Aftosa / Sariawan (K12.0)', triggers: ['sariawan', 'bibir pecah', 'luka mulut', 'lidah sariawan'] },
            { name: 'Abses Dentoalveolar / Abses Gigi (K04.7)', triggers: ['pipi bengkak', 'abses', 'gusi bernanah', 'bengkak gigi'] }
        ]
    },

    // 7. Kulit & Alergi
    {
        category: 'Kulit & Alergi',
        keywords: [
            'gatal', 'kulit', 'merah', 'bentol', 'bintik', 'eksim', 'alergi', 'biduran', 'kaligata',
            'panu', 'kadas', 'kurap', 'jamur', 'kutu air', 'koreng', 'bisul', 'jerawat', 'nanah',
            'ruam', 'borok', 'gatal malam'
        ],
        diagnoses: [
            { name: 'Dermatitis Alergi / Kontak (L23.9)', triggers: ['alergi', 'kulit merah', 'eksim', 'gatal gatal', 'gatal', 'kulit'] },
            { name: 'Urtikaria Akut / Biduran (L50.0)', triggers: ['biduran', 'bentol', 'kaligata', 'bentol merah'] },
            { name: 'Tinea / Infeksi Jamur Kulit (B35.9)', triggers: ['panu', 'kadas', 'kurap', 'jamur', 'kutu air', 'lingkaran merah'] },
            { name: 'Skabies / Kudis (B86)', triggers: ['gatal malam', 'sela jari', 'kudis', 'skabies', 'gatal serumah'] },
            { name: 'Pioderma / Folikulitis / Bisul (L08.0)', triggers: ['bisul', 'nanah', 'koreng', 'jerawat batu'] }
        ]
    },

    // 8. Saluran Kemih & Ginjal
    {
        category: 'Urogenital',
        keywords: [
            'kencing', 'bak', 'buang air kecil', 'anyang anyangan', 'anyang-anyangan', 'kencing sakit',
            'kencing perih', 'kencing panas', 'kencing keruh', 'kencing berdarah', 'sering kencing',
            'batu ginjal', 'anyang', 'pipis'
        ],
        diagnoses: [
            { name: 'Infeksi Saluran Kemih / ISK (N39.0)', triggers: ['anyang', 'anyang anyangan', 'kencing sakit', 'kencing perih', 'kencing keruh', 'sering kencing', 'kencing'] },
            { name: 'Sistitis Akut (N30.0)', triggers: ['kencing panas', 'nyeri bawah perut', 'kencing tidak tuntas'] },
            { name: 'Urolitiasis / Susp. Batu Ginjal (N20.9)', triggers: ['batu ginjal', 'kencing berdarah', 'pinggang kolik'] }
        ]
    },

    // 9. Mata
    {
        category: 'Mata',
        keywords: [
            'mata', 'mata merah', 'mata perih', 'belek', 'belekan', 'kelilipan', 'mata gatal',
            'mata berair', 'mata kabur', 'bintitan', 'timbilen'
        ],
        diagnoses: [
            { name: 'Konjungtivitis Akut (H10.9)', triggers: ['mata merah', 'belek', 'belekan', 'mata berair', 'mata belekan', 'mata'] },
            { name: 'Hordeolum / Bintitan (H00.0)', triggers: ['bintitan', 'timbilen', 'kelopak bengkak', 'bintil mata'] },
            { name: 'Dry Eye Syndrome / Mata Kering (H04.1)', triggers: ['mata perih', 'mata kering', 'mata lelah', 'kelilipan'] }
        ]
    },

    // 10. Metabolik & Lainnya
    {
        category: 'Metabolik',
        keywords: [
            'gula', 'diabetes', 'kencing manis', 'sering lapar', 'sering haus', 'kolesterol',
            'trigliserida', 'kurus drastis', 'lelah lemas', 'luka lama sembuh'
        ],
        diagnoses: [
            { name: 'Diabetes Melitus Tipe 2 (E11.9)', triggers: ['gula', 'diabetes', 'kencing manis', 'sering lapar', 'sering haus', 'luka lama sembuh'] },
            { name: 'Dislipidemia / Hiperkolesterolemia (E78.5)', triggers: ['kolesterol', 'trigliserida', 'lemak darah'] }
        ]
    }
];

// Fallback Default jika belum diisi (disesuaikan dengan Poliklinik Dokter)
function getDefaultDiagnosesForPoli(poliName) {
    const p = (poliName || '').toLowerCase();
    if (p.includes('gigi')) {
        return [
            'Karies Gigi / Karies Dentis (K02.9)',
            'Pulpitis Akut / Gangren Pulpa (K04.0)',
            'Gingivitis Akut (K05.0)',
            'Periodontitis Kronis (K05.3)',
            'Stomatitis Aftosa / Sariawan (K12.0)',
            'Abses Dentoalveolar (K04.7)'
        ];
    } else if (p.includes('kia') || p.includes('anak')) {
        return [
            'ISPA / Common Cold (J00)',
            'Febris / Demam Tidak Spesifik (R50.9)',
            'Gastroenteritis Akut / GEA (A09)',
            'Dermatitis Alergi / Kontak (L23.9)',
            'Faringitis Akut (J02.9)',
            'Bronkitis Akut (J20.9)'
        ];
    } else {
        return [
            'ISPA / Faringitis (J00 / J02.9)',
            'Hipertensi Primer / Esensial (I10)',
            'Dispepsia / Gastritis (K29.7)',
            'Febris / Demam Tidak Spesifik (R50.9)',
            'Myalgia / Nyeri Otot (M79.1)',
            'Cephalgia / Sakit Kepala (R51)',
            'Dermatitis Alergi (L23.9)',
            'Gastroenteritis Akut / GEA (A09)'
        ];
    }
}

// ── Fungsi Inti: Analisis Keluhan & Perbarui Rekomendasi ──
function updateDiagnosisRecommendations() {
    const inputKeluhan = document.getElementById('inputKeluhan');
    const container    = document.getElementById('containerRekomendasiChips');
    const badgeKw      = document.getElementById('keywordDetectedBadge');
    const badgeStatus  = document.getElementById('rekomendasiStatusBadge');
    const labelRek     = document.getElementById('labelRekomendasi');

    if (!container) return;

    const rawKeluhan = (inputKeluhan ? inputKeluhan.value : '').trim();
    const cleanText  = rawKeluhan.toLowerCase().replace(/[^\w\s-]/g, ' ');

    // Cek juga tanda vital (tensi & suhu)
    const tensiVal = (document.querySelector('input[name="tensi"]')?.value || '').trim();
    const suhuVal  = parseFloat(document.querySelector('input[name="suhu"]')?.value || '0');

    // Jika keluhan kosong atau sangat pendek
    if (cleanText.length < 3) {
        if (badgeKw)     badgeKw.style.display = 'none';
        if (badgeStatus) badgeStatus.style.display = 'none';
        if (labelRek) {
            labelRek.innerHTML = '<i class="bi bi-lightning-charge-fill" style="color:#f59e0b;"></i> REKOMENDASI CEPAT:';
        }

        renderChips(getDefaultDiagnosesForPoli(CURRENT_POLI), false);
        return;
    }

    // Skor kecocokan untuk setiap diagnosis
    const scores = new Map(); // diagnosisName -> { score, triggersMatched, category }
    const detectedKeywords = new Set();

    CLINICAL_KNOWLEDGE_BASE.forEach(cat => {
        cat.diagnoses.forEach(diag => {
            let score = 0;
            const matchedTriggers = [];

            // Cek trigger spesifik
            diag.triggers.forEach(trig => {
                const tr = trig.toLowerCase();
                if (cleanText.includes(tr)) {
                    // Beri bobot lebih tinggi jika trigger berupa frasa多 kata (misal 'keram perut', 'muntah muntah')
                    const weight = tr.includes(' ') ? 14 : 7;
                    score += weight;
                    matchedTriggers.push(tr);
                    detectedKeywords.add(tr);
                }
            });

            // Cek keyword umum kategori jika belum ada match langsung
            cat.keywords.forEach(kw => {
                const k = kw.toLowerCase();
                if (cleanText.includes(k)) {
                    score += 2;
                    detectedKeywords.add(k);
                }
            });

            if (score > 0) {
                scores.set(diag.name, {
                    name: diag.name,
                    score: score,
                    category: cat.category,
                    matchedTriggers: matchedTriggers
                });
            }
        });
    });

    // Pengecekan Tambahan Berdasarkan Tanda Vital
    if (tensiVal) {
        const parts = tensiVal.split('/');
        const sys = parseInt(parts[0], 10);
        const dia = parseInt(parts[1], 10);
        if (sys >= 140 || dia >= 90) {
            const htnName = 'Hipertensi Primer / Esensial (I10)';
            const cur = scores.get(htnName) || { name: htnName, score: 0, category: 'Saraf & Kardiovaskular', matchedTriggers: [] };
            cur.score += 20;
            cur.matchedTriggers.push('TD tinggi: ' + tensiVal);
            detectedKeywords.add('TD ' + tensiVal);
            scores.set(htnName, cur);
        }
    }

    if (suhuVal >= 37.8) {
        const febrisName = 'Febris / Demam Tidak Spesifik (R50.9)';
        const cur = scores.get(febrisName) || { name: febrisName, score: 0, category: 'Demam & Tropis', matchedTriggers: [] };
        cur.score += 18;
        cur.matchedTriggers.push('Suhu ' + suhuVal + '°C');
        detectedKeywords.add('Suhu ' + suhuVal + '°C');
        scores.set(febrisName, cur);
    }

    const sortedDiagnoses = Array.from(scores.values())
        .sort((a, b) => b.score - a.score);

    if (sortedDiagnoses.length > 0) {
        // Tampilkan status & badge kata kunci terdeteksi
        if (badgeStatus) badgeStatus.style.display = 'inline-flex';
        if (badgeKw) {
            badgeKw.style.display = 'inline-flex';
            const kwList = Array.from(detectedKeywords).slice(0, 4).join(', ');
            badgeKw.innerHTML = '<i class="bi bi-stars"></i> Terdeteksi: <strong>' + escapeHtml(kwList) + '</strong>';
        }
        if (labelRek) {
            labelRek.innerHTML = '<i class="bi bi-magic" style="color:#059669;"></i> REKOMENDASI TERKAIT KELUHAN PASIEN:';
        }

        const topMatches = sortedDiagnoses.slice(0, 8).map(d => d.name);
        renderChips(topMatches, true);
    } else {
        // Jika teks tidak cocok dengan kata kunci spesifik
        if (badgeStatus) badgeStatus.style.display = 'none';
        if (badgeKw)     badgeKw.style.display = 'none';
        if (labelRek) {
            labelRek.innerHTML = '<i class="bi bi-lightning-charge-fill" style="color:#f59e0b;"></i> REKOMENDASI UMUM:';
        }
        renderChips(getDefaultDiagnosesForPoli(CURRENT_POLI), false);
    }
}

// ── Render Tombol Chips Rekomendasi ──
function renderChips(diagnosesList, isMatched) {
    const container = document.getElementById('containerRekomendasiChips');
    if (!container) return;

    container.innerHTML = '';

    diagnosesList.forEach(diag => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'chip-btn' + (isMatched ? ' chip-matched' : '');
        btn.setAttribute('data-diag', diag);
        btn.innerHTML = (isMatched ? '<i class="bi bi-stars" style="color:#059669;"></i> ' : '<i class="bi bi-plus-lg"></i> ') + escapeHtml(diag);
        btn.onclick = function() {
            tambahDiagnosis(diag);
        };
        container.appendChild(btn);
    });

    updateActiveChipsState();
}

// ── Fungsi Tambah / Toggle Diagnosis ──
function tambahDiagnosis(namaDiag) {
    const el = document.getElementById('inputDiagnosis');
    if (!el) return;

    let currentVal = el.value.trim();

    if (currentVal === '') {
        el.value = namaDiag;
    } else {
        // Cek apakah sudah ada (toggle off jika sudah ada)
        let items = currentVal.split(',').map(s => s.trim()).filter(Boolean);
        const index = items.indexOf(namaDiag);
        if (index >= 0) {
            items.splice(index, 1);
            el.value = items.join(', ');
        } else {
            items.push(namaDiag);
            el.value = items.join(', ');
        }
    }

    updateActiveChipsState();
    el.focus();
    updateDrugRecommendations();
}

// ── Perbarui Status Aktif Chip (Menyala Hijau jika sudah dipilih) ──
function updateActiveChipsState() {
    const el = document.getElementById('inputDiagnosis');
    if (!el) return;

    const currentText = el.value.toLowerCase();
    const chips = document.querySelectorAll('#containerRekomendasiChips .chip-btn');

    chips.forEach(btn => {
        const diagName = btn.getAttribute('data-diag') || '';
        if (diagName && currentText.includes(diagName.toLowerCase())) {
            btn.classList.add('chip-active');
            const icon = btn.querySelector('i');
            if (icon) icon.className = 'bi bi-check-circle-fill';
        } else {
            btn.classList.remove('chip-active');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = btn.classList.contains('chip-matched') ? 'bi bi-stars' : 'bi bi-plus-lg';
            }
        }
    });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

// ── Event Listener Inisialisasi ──
document.addEventListener('DOMContentLoaded', function() {
    const inputKeluhan   = document.getElementById('inputKeluhan');
    const inputDiagnosis = document.getElementById('inputDiagnosis');
    const inputTensi     = document.querySelector('input[name="tensi"]');
    const inputSuhu      = document.querySelector('input[name="suhu"]');

    if (inputKeluhan) {
        inputKeluhan.addEventListener('input', updateDiagnosisRecommendations);
        inputKeluhan.addEventListener('change', updateDiagnosisRecommendations);
        inputKeluhan.addEventListener('paste', () => setTimeout(updateDiagnosisRecommendations, 50));
    }

    if (inputDiagnosis) {
        inputDiagnosis.addEventListener('input', function() { updateActiveChipsState(); updateDrugRecommendations(); });
        inputDiagnosis.addEventListener('change', function() { updateActiveChipsState(); updateDrugRecommendations(); });
    }

    if (inputTensi) {
        inputTensi.addEventListener('input', updateDiagnosisRecommendations);
    }
    if (inputSuhu) {
        inputSuhu.addEventListener('input', updateDiagnosisRecommendations);
    }

    // Jalankan segera saat halaman selesai dimuat
    updateDiagnosisRecommendations();
});

// Jalankan juga secara inline agar siap seketika
updateDiagnosisRecommendations();

// ══════════════════════════════════════════════════════════════════════════
// 💊 SISTEM REKOMENDASI TERAPI OBAT — FORMULARIUM NASIONAL PUSKESMAS
// ══════════════════════════════════════════════════════════════════════════

// Data Obat dari Database (PHP → JS)
const DAFTAR_OBAT_DB = <?= json_encode($daftarObat, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// Basis Pengetahuan Terapi Obat Klinis (Formularium Nasional Puskesmas)
const DRUG_KNOWLEDGE_BASE = [
    // 1. Dispepsia / Gastritis
    {
        diagKeywords: ['dispepsia', 'gastritis', 'k29', 'maag', 'mag', 'ulu hati'],
        label: 'Terapi Dispepsia / Gastritis',
        drugs: [
            { nameKey: 'antasida', role: 'Antasida (Penetral Asam Lambung)', jumlah: 30, dosis: '3x1 tablet, 1 jam sebelum makan', satuan: 'Tablet' },
            { nameKey: 'ranitidin', role: 'Antagonis H2 (Reduksi Asam)', jumlah: 10, dosis: '2x1 tablet', satuan: 'Tablet' },
            { nameKey: 'omeprazol', role: 'PPI (Pelindung Lambung)', jumlah: 10, dosis: '1x1 kapsul pagi hari sebelum makan', satuan: 'Kapsul' },
        ]
    },
    // 2. Gastroenteritis / GEA
    {
        diagKeywords: ['gastroenteritis', 'gea', 'diare', 'a09', 'mencret', 'bab cair'],
        label: 'Terapi Gastroenteritis / GEA',
        drugs: [
            { nameKey: 'oralit', role: 'Rehidrasi Oral (Cegah Dehidrasi)', jumlah: 20, dosis: 'Larutkan 1 sachet dalam 200ml air, minum setiap habis BAB', satuan: 'Sachet' },
            { nameKey: 'zinc', role: 'Suplemen Zinc (Percepat Penyembuhan)', jumlah: 10, dosis: '1x1 tablet per hari selama 10 hari', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik / Antipiretik (jika demam)', jumlah: 10, dosis: '3x1 tablet jika demam atau nyeri', satuan: 'Tablet' },
        ]
    },
    // 3. Kolik Abdomen
    {
        diagKeywords: ['kolik', 'r10', 'keram perut', 'kram perut', 'melilit'],
        label: 'Terapi Kolik Abdomen',
        drugs: [
            { nameKey: 'antasida', role: 'Antasida / Antispasmodik', jumlah: 15, dosis: '3x1 tablet sebelum makan', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik (Pereda Nyeri)', jumlah: 10, dosis: '3x1 tablet jika nyeri, maksimal 4x/hari', satuan: 'Tablet' },
            { nameKey: 'ibuprofen', role: 'Anti-Inflamasi (jika nyeri berat)', jumlah: 10, dosis: '3x1 tablet sesudah makan', satuan: 'Tablet' },
        ]
    },
    // 4. GERD / Refluks
    {
        diagKeywords: ['gerd', 'refluks', 'k21', 'heartburn', 'asam lambung', 'panas dada'],
        label: 'Terapi GERD / Refluks Gastroesofageal',
        drugs: [
            { nameKey: 'omeprazol', role: 'PPI Lini Pertama (Reduksi Asam Kuat)', jumlah: 14, dosis: '1x1 kapsul 20mg pagi hari 30 menit sebelum makan', satuan: 'Kapsul' },
            { nameKey: 'antasida', role: 'Antasida (Simtomatik Cepat)', jumlah: 20, dosis: '3x1 tablet bila ada gejala', satuan: 'Tablet' },
        ]
    },
    // 5. Keracunan Makanan
    {
        diagKeywords: ['keracunan', 'food poisoning', 'a05'],
        label: 'Terapi Keracunan Makanan',
        drugs: [
            { nameKey: 'oralit', role: 'Rehidrasi Oral', jumlah: 20, dosis: 'Larutkan 1 sachet dalam 200ml air, minum sesering mungkin', satuan: 'Sachet' },
            { nameKey: 'paracetamol', role: 'Antipiretik (jika demam)', jumlah: 10, dosis: '3x1 tablet jika demam', satuan: 'Tablet' },
        ]
    },
    // 6. ISPA / Common Cold
    {
        diagKeywords: ['ispa', 'common cold', 'j00', 'batuk pilek', 'flu'],
        label: 'Terapi ISPA / Common Cold',
        drugs: [
            { nameKey: 'paracetamol', role: 'Antipiretik / Analgesik (Demam & Nyeri)', jumlah: 10, dosis: '3x1 tablet jika demam atau nyeri tenggorokan', satuan: 'Tablet' },
            { nameKey: 'vitamin c', role: 'Vitamin C (Imunitas)', jumlah: 10, dosis: '1x1 tablet per hari sesudah makan', satuan: 'Tablet' },
            { nameKey: 'obh', role: 'Sirup Batuk (jika ada batuk)', jumlah: 1, dosis: '3x1 sendok teh (5ml)', satuan: 'Botol' },
            { nameKey: 'cetirizin', role: 'Antihistamin (jika ada pilek / alergi)', jumlah: 7, dosis: '1x1 tablet malam hari', satuan: 'Tablet' },
        ]
    },
    // 7. Faringitis Akut
    {
        diagKeywords: ['faringitis', 'j02', 'radang tenggorokan', 'nyeri menelan'],
        label: 'Terapi Faringitis Akut',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik (bila ada infeksi bakteri)', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5 hari', satuan: 'Kapsul' },
            { nameKey: 'paracetamol', role: 'Antipiretik / Analgesik', jumlah: 10, dosis: '3x1 tablet jika demam atau nyeri', satuan: 'Tablet' },
            { nameKey: 'vitamin c', role: 'Vitamin C (Imunitas)', jumlah: 7, dosis: '1x1 tablet per hari', satuan: 'Tablet' },
        ]
    },
    // 8. Tonsilitis
    {
        diagKeywords: ['tonsilitis', 'amandel', 'j03'],
        label: 'Terapi Tonsilitis Akut',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik Lini Pertama', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5-7 hari', satuan: 'Kapsul' },
            { nameKey: 'paracetamol', role: 'Antipiretik / Analgesik', jumlah: 10, dosis: '3x1 tablet jika demam atau nyeri', satuan: 'Tablet' },
            { nameKey: 'vitamin c', role: 'Vitamin C (Imunitas)', jumlah: 7, dosis: '1x1 tablet per hari', satuan: 'Tablet' },
        ]
    },
    // 9. Bronkitis Akut
    {
        diagKeywords: ['bronkitis', 'j20', 'batuk berdahak'],
        label: 'Terapi Bronkitis Akut',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik Lini Pertama', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5 hari', satuan: 'Kapsul' },
            { nameKey: 'paracetamol', role: 'Antipiretik (jika demam)', jumlah: 10, dosis: '3x1 tablet jika demam', satuan: 'Tablet' },
            { nameKey: 'obh', role: 'Mukolitik / Ekspektoran (Pengencer Dahak)', jumlah: 1, dosis: '3x1 sendok teh (5ml) sesudah makan', satuan: 'Botol' },
        ]
    },
    // 10. Febris / Demam
    {
        diagKeywords: ['febris', 'demam', 'r50', 'badan panas'],
        label: 'Terapi Febris / Demam',
        drugs: [
            { nameKey: 'paracetamol', role: 'Antipiretik Utama', jumlah: 15, dosis: '3x1 tablet (500mg) jika suhu >38°C, maksimal 4x/hari', satuan: 'Tablet' },
            { nameKey: 'vitamin c', role: 'Vitamin C (Dukungan Imunitas)', jumlah: 7, dosis: '1x1 tablet per hari', satuan: 'Tablet' },
        ]
    },
    // 11. Hipertensi Primer
    {
        diagKeywords: ['hipertensi', 'i10', 'tekanan darah', 'darah tinggi', 'esensial'],
        label: 'Terapi Hipertensi Primer',
        drugs: [
            { nameKey: 'amlodipine', role: 'CCB Lini Pertama (Antihipertensi)', jumlah: 30, dosis: '1x1 tablet 5mg pagi hari (kontrol rutin)', satuan: 'Tablet' },
        ]
    },
    // 12. Cephalgia / Sakit Kepala
    {
        diagKeywords: ['cephalgia', 'sakit kepala', 'r51', 'tension type headache', 'tth', 'g44'],
        label: 'Terapi Cephalgia / Sakit Kepala',
        drugs: [
            { nameKey: 'paracetamol', role: 'Analgesik Utama (Pereda Nyeri Kepala)', jumlah: 10, dosis: '3x1 tablet jika nyeri kepala', satuan: 'Tablet' },
            { nameKey: 'ibuprofen', role: 'NSAID (nyeri kepala berat)', jumlah: 10, dosis: '2x1 tablet sesudah makan jika paracetamol tidak cukup', satuan: 'Tablet' },
        ]
    },
    // 13. Myalgia / Nyeri Otot
    {
        diagKeywords: ['myalgia', 'nyeri otot', 'm79', 'pegal', 'linu'],
        label: 'Terapi Myalgia / Nyeri Otot',
        drugs: [
            { nameKey: 'ibuprofen', role: 'NSAID Anti-Inflamasi / Analgesik', jumlah: 15, dosis: '3x1 tablet sesudah makan (hindari jika maag)', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik Alternatif (lebih aman lambung)', jumlah: 10, dosis: '3x1 tablet jika nyeri, sesudah makan', satuan: 'Tablet' },
        ]
    },
    // 14. LBP / Nyeri Pinggang
    {
        diagKeywords: ['low back pain', 'lbp', 'm54', 'nyeri pinggang', 'sakit pinggang'],
        label: 'Terapi Low Back Pain',
        drugs: [
            { nameKey: 'ibuprofen', role: 'NSAID Anti-Inflamasi', jumlah: 15, dosis: '3x1 tablet sesudah makan', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik Tambahan', jumlah: 10, dosis: '3x1 tablet jika nyeri', satuan: 'Tablet' },
        ]
    },
    // 15. Vertigo / BPPV
    {
        diagKeywords: ['vertigo', 'bppv', 'h81', 'berputar', 'keliyengan'],
        label: 'Terapi Vertigo / BPPV',
        drugs: [
            { nameKey: 'betahistine', role: 'Antivertigo (Betahistin Mesilat)', jumlah: 30, dosis: '3x1 tablet 6mg sesudah makan', satuan: 'Tablet' },
        ]
    },
    // 16. Dermatitis Alergi / Urtikaria
    {
        diagKeywords: ['dermatitis', 'alergi', 'urtikaria', 'biduran', 'l23', 'l50', 'gatal'],
        label: 'Terapi Dermatitis / Alergi Kulit',
        drugs: [
            { nameKey: 'cetirizin', role: 'Antihistamin Generasi 2 (Antipruritus)', jumlah: 7, dosis: '1x1 tablet 10mg malam hari', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik (jika nyeri)', jumlah: 10, dosis: '3x1 tablet jika nyeri', satuan: 'Tablet' },
        ]
    },
    // 17. Karies Gigi / Pulpitis
    {
        diagKeywords: ['karies', 'pulpitis', 'k02', 'k04', 'sakit gigi', 'gigi berlubang', 'gangren pulpa'],
        label: 'Terapi Karies / Pulpitis Gigi',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik (Pencegah Infeksi Gigi)', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5 hari', satuan: 'Kapsul' },
            { nameKey: 'ibuprofen', role: 'Analgesik Anti-Inflamasi (Nyeri Gigi)', jumlah: 10, dosis: '3x1 tablet 400mg sesudah makan', satuan: 'Tablet' },
            { nameKey: 'paracetamol', role: 'Analgesik Alternatif (Pereda Nyeri)', jumlah: 10, dosis: '3x1 tablet jika nyeri', satuan: 'Tablet' },
        ]
    },
    // 18. Gingivitis Akut
    {
        diagKeywords: ['gingivitis', 'k05', 'gusi berdarah', 'gusi bengkak'],
        label: 'Terapi Gingivitis Akut',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik (Infeksi Bakteri Gusi)', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5 hari', satuan: 'Kapsul' },
            { nameKey: 'ibuprofen', role: 'Anti-Inflamasi (Bengkak & Nyeri Gusi)', jumlah: 10, dosis: '3x1 tablet sesudah makan', satuan: 'Tablet' },
        ]
    },
    // 19. ISK / Infeksi Saluran Kemih
    {
        diagKeywords: ['isk', 'infeksi saluran kemih', 'n39', 'sistitis', 'anyang', 'kencing perih'],
        label: 'Terapi ISK / Infeksi Saluran Kemih',
        drugs: [
            { nameKey: 'amoxicillin', role: 'Antibiotik Lini Pertama ISK', jumlah: 15, dosis: '3x1 kapsul 500mg selama 5 hari', satuan: 'Kapsul' },
            { nameKey: 'paracetamol', role: 'Analgesik (Nyeri Berkemih)', jumlah: 10, dosis: '3x1 tablet jika nyeri', satuan: 'Tablet' },
        ]
    },
    // 20. Diabetes Melitus
    {
        diagKeywords: ['diabetes', 'dm', 'e11', 'kencing manis', 'diabetis'],
        label: 'Terapi Diabetes Melitus Tipe 2',
        drugs: [
            { nameKey: 'metformin', role: 'Antidiabetes Oral Lini Pertama', jumlah: 60, dosis: '2x1 tablet 500mg sesudah makan', satuan: 'Tablet' },
        ]
    },
    // 21. Rhinitis Alergi
    {
        diagKeywords: ['rhinitis', 'j30', 'bersin', 'hidung berair', 'pilek alergi'],
        label: 'Terapi Rhinitis Alergi',
        drugs: [
            { nameKey: 'cetirizin', role: 'Antihistamin Lini Pertama', jumlah: 10, dosis: '1x1 tablet 10mg malam hari', satuan: 'Tablet' },
            { nameKey: 'vitamin c', role: 'Vitamin C (Dukungan Imunitas)', jumlah: 7, dosis: '1x1 tablet per hari', satuan: 'Tablet' },
        ]
    },
];

// ── Cari Rekomendasi Obat Berdasarkan Diagnosis Aktif ──
function getRecommendedDrugsForDiagnosis(diagnosisText) {
    if (!diagnosisText || diagnosisText.trim().length < 3) return null;
    const diagLower = diagnosisText.toLowerCase();

    let matched = null;
    let bestScore = 0;

    DRUG_KNOWLEDGE_BASE.forEach(entry => {
        let score = 0;
        entry.diagKeywords.forEach(kw => {
            if (diagLower.includes(kw.toLowerCase())) {
                score += kw.length > 4 ? 10 : 5;
            }
        });
        if (score > bestScore) {
            bestScore = score;
            matched = entry;
        }
    });

    return matched;
}

// ── Render Panel Rekomendasi Obat ──
function updateDrugRecommendations() {
    const diagnosisEl = document.getElementById('inputDiagnosis');
    const panel       = document.getElementById('panelRekomendasiObat');
    const container   = document.getElementById('containerRekomendasiObat');
    const labelEl     = document.getElementById('rekObatDiagLabel');
    const subLabelEl  = document.getElementById('rekObatSubLabel');

    if (!panel || !container || !diagnosisEl) return;

    const diagText = diagnosisEl.value.trim();
    if (diagText.length < 3) {
        panel.style.display = 'none';
        return;
    }

    const matched = getRecommendedDrugsForDiagnosis(diagText);
    if (!matched) {
        panel.style.display = 'none';
        return;
    }

    // Tampilkan panel
    panel.style.display = 'block';
    if (labelEl)    labelEl.textContent = matched.label;
    if (subLabelEl) subLabelEl.textContent = matched.drugs.length + ' jenis obat direkomendasikan — Formularium Nasional & Panduan Klinis Puskesmas';

    container.innerHTML = '';

    matched.drugs.forEach(function(drug) {
        const dbDrug  = findDrugInDB(drug.nameKey);
        const inStock = dbDrug && parseInt(dbDrug.stok) > 0;
        const stockLabel = dbDrug
            ? (inStock ? 'Stok: ' + dbDrug.stok + ' ' + dbDrug.satuan : 'Stok Habis')
            : 'Tidak di Apotek';

        const card = document.createElement('div');
        card.className = 'rek-obat-card';

        const applyBtn = (dbDrug && inStock)
            ? '<button type="button" class="btn-apply-single-drug" onclick=\'applySingleDrug(' + JSON.stringify({id: dbDrug.id_obat, nama: dbDrug.nama_obat, jumlah: drug.jumlah, dosis: drug.dosis}) + ')\'><i class="bi bi-plus-circle-fill"></i> Tambahkan</button>'
            : '<span style="font-size:0.68rem; color:#94a3b8; font-style:italic;">Tidak tersedia di apotek</span>';

        card.innerHTML =
            '<div class="rek-obat-card-top">' +
                '<div>' +
                    '<div class="rek-obat-name">' + escapeHtml(dbDrug ? dbDrug.nama_obat : drug.nameKey.toUpperCase()) + '</div>' +
                    '<div class="rek-obat-role">' + escapeHtml(drug.role) + '</div>' +
                '</div>' +
            '</div>' +
            '<div class="rek-obat-dosis">' +
                '<i class="bi bi-clock-fill" style="color:#059669; font-size:0.65rem; margin-right:3px;"></i>' +
                '<strong>Dosis:</strong> ' + escapeHtml(drug.dosis) + '<br>' +
                '<i class="bi bi-box-seam" style="color:#0284c7; font-size:0.65rem; margin-right:3px;"></i>' +
                '<strong>Jumlah:</strong> ' + drug.jumlah + ' ' + escapeHtml(drug.satuan) +
            '</div>' +
            '<div class="rek-obat-card-bottom">' +
                '<span class="rek-obat-stock-badge ' + (inStock ? 'ready' : 'out') + '">' + stockLabel + '</span>' +
                applyBtn +
            '</div>';

        container.appendChild(card);
    });
}

// ── Cari Obat di DB berdasarkan keyword nama ──
function findDrugInDB(nameKey) {
    if (!nameKey || !DAFTAR_OBAT_DB || !DAFTAR_OBAT_DB.length) return null;
    const kw = nameKey.toLowerCase();
    return DAFTAR_OBAT_DB.find(function(o) {
        return o.nama_obat.toLowerCase().includes(kw);
    }) || null;
}

// ── Tambahkan Satu Obat ke Baris Resep ──
function applySingleDrug(drug) {
    const container = document.getElementById('obat-rows-container');
    const selects   = container.querySelectorAll('select[name="obat_id[]"]');

    // Cek apakah obat ini sudah ada di baris yang terisi
    for (let sel of selects) {
        if (sel.value == drug.id) {
            // Sudah ada — flash highlight & skip
            const row = sel.closest('.resep-item-row');
            row.style.background = '#fef9c3';
            setTimeout(function() { row.style.background = ''; }, 1000);
            return;
        }
    }

    // Cek apakah ada baris kosong yang bisa diisi
    let emptyRow = null;
    for (let sel of selects) {
        if (!sel.value) { emptyRow = sel.closest('.resep-item-row'); break; }
    }

    let targetRow = emptyRow;
    if (!targetRow) {
        // Buat baris baru
        tambahBarisObat();
        const rows = container.querySelectorAll('.resep-item-row');
        targetRow  = rows[rows.length - 1];
    }

    const sel       = targetRow.querySelector('select[name="obat_id[]"]');
    const jmlInput  = targetRow.querySelector('input[name="jumlah[]"]');
    const dosisInput = targetRow.querySelector('input[name="dosis[]"]');

    if (sel)       sel.value       = drug.id;
    if (jmlInput)  jmlInput.value  = drug.jumlah;
    if (dosisInput) dosisInput.value = drug.dosis;

    updateObatCounter();

    // Flash hijau
    targetRow.style.transition = 'background 0.3s';
    targetRow.style.background = '#ecfdf5';
    setTimeout(function() { targetRow.style.background = ''; }, 900);
}

// ── Terapkan Semua Obat yang Direkomendasikan ──
function applyAllRecommendedDrugs() {
    const diagnosisEl = document.getElementById('inputDiagnosis');
    if (!diagnosisEl) return;

    const matched = getRecommendedDrugsForDiagnosis(diagnosisEl.value);
    if (!matched) return;

    // Hapus baris kosong dulu
    const container = document.getElementById('obat-rows-container');
    const rows = container.querySelectorAll('.resep-item-row');
    rows.forEach(function(row) {
        const sel = row.querySelector('select[name="obat_id[]"]');
        if (sel && !sel.value) row.remove();
    });

    let applied   = 0;
    let notInDB   = [];
    let outStock  = [];

    matched.drugs.forEach(function(drug) {
        const dbDrug = findDrugInDB(drug.nameKey);
        if (!dbDrug) {
            notInDB.push(drug.nameKey.toUpperCase());
        } else if (parseInt(dbDrug.stok) <= 0) {
            outStock.push(dbDrug.nama_obat);
        } else {
            applySingleDrug({ id: dbDrug.id_obat, nama: dbDrug.nama_obat, jumlah: drug.jumlah, dosis: drug.dosis });
            applied++;
        }
    });

    updateObatCounter();

    // Tampilkan toast informatif
    if (applied > 0) {
        showApotekToast(
            applied + ' obat berhasil diterapkan ke resep.',
            'success'
        );
    }
    if (notInDB.length > 0) {
        showApotekToast(
            'Obat berikut belum tersedia di stok apotek: ' + notInDB.join(', ') +
            '. Hubungi apoteker untuk penambahan stok.',
            'warning'
        );
    }
    if (outStock.length > 0) {
        showApotekToast(
            'Stok habis: ' + outStock.join(', ') + '. Apoteker perlu restock.',
            'error'
        );
    }
    if (applied === 0 && notInDB.length === 0 && outStock.length === 0) {
        showApotekToast('Tidak ada obat yang bisa diterapkan untuk diagnosis ini.', 'warning');
    }
}

// ── Toast Notifikasi Ringan ──
function showApotekToast(msg, type) {
    let container = document.getElementById('apotekToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'apotekToastContainer';
        container.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;';
        document.body.appendChild(container);
    }

    const colors = {
        success: { bg: '#f0fdf4', border: '#a7f3d0', text: '#065f46', icon: 'bi-check-circle-fill' },
        warning: { bg: '#fffbeb', border: '#fde68a', text: '#92400e', icon: 'bi-exclamation-triangle-fill' },
        error:   { bg: '#fef2f2', border: '#fecaca', text: '#991b1b', icon: 'bi-x-circle-fill' },
        info:    { bg: '#eff6ff', border: '#bfdbfe', text: '#1e40af', icon: 'bi-info-circle-fill' },
    };
    const c = colors[type] || colors.info;

    const toast = document.createElement('div');
    toast.style.cssText = [
        'pointer-events:auto',
        'background:' + c.bg,
        'border:1.5px solid ' + c.border,
        'border-radius:14px',
        'box-shadow:0 8px 24px rgba(0,0,0,0.12)',
        'padding:12px 16px',
        'display:flex',
        'align-items:flex-start',
        'gap:10px',
        'min-width:260px',
        'max-width:360px',
        'font-family:inherit',
        'animation:slideInToastR 0.3s ease',
    ].join(';');

    toast.innerHTML =
        '<i class="bi ' + c.icon + '" style="color:' + c.text + ';font-size:1.1rem;flex-shrink:0;margin-top:1px;"></i>' +
        '<span style="font-size:0.8rem;font-weight:600;color:' + c.text + ';line-height:1.4;">' + escapeHtml(msg) + '</span>';

    if (!document.getElementById('apotekToastStyle')) {
        const style = document.createElement('style');
        style.id = 'apotekToastStyle';
        style.textContent = '@keyframes slideInToastR{from{opacity:0;transform:translateX(20px);}to{opacity:1;transform:translateX(0);}}';
        document.head.appendChild(style);
    }

    container.appendChild(toast);
    setTimeout(function() {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(20px)';
        toast.style.transition = 'all 0.3s';
        setTimeout(function() { toast.remove(); }, 320);
    }, type === 'warning' || type === 'error' ? 5000 : 3000);
}

// ── Counter Jumlah Jenis Obat di Resep ──
function updateObatCounter() {
    const container = document.getElementById('obat-rows-container');
    const badge     = document.getElementById('badgeMacamObat');
    if (!badge || !container) return;

    const selects = container.querySelectorAll('select[name="obat_id[]"]');
    let filled = 0;
    selects.forEach(function(sel) { if (sel.value) filled++; });
    badge.textContent = filled + ' Jenis Obat';
}

// ── Pencarian Cepat Obat di Apotek ──
function onDrugSearchInput(query) {
    const dropdown = document.getElementById('drugSearchDropdown');
    const clearBtn = document.getElementById('btnClearDrugSearch');

    if (!dropdown) return;
    if (clearBtn) clearBtn.style.display = query.length > 0 ? 'inline-flex' : 'none';

    if (query.trim().length < 1) {
        dropdown.style.display = 'none';
        return;
    }

    const q = query.toLowerCase();
    const matches = DAFTAR_OBAT_DB.filter(function(o) {
        return o.nama_obat.toLowerCase().includes(q);
    }).slice(0, 10);

    if (matches.length === 0) {
        dropdown.innerHTML = '<div style="padding:14px; text-align:center; color:#94a3b8; font-size:0.82rem;"><i class="bi bi-search" style="margin-right:5px;"></i>Obat tidak ditemukan di database apotek.</div>';
        dropdown.style.display = 'block';
        return;
    }

    dropdown.innerHTML = '';
    matches.forEach(function(ob) {
        const item = document.createElement('div');
        item.className = 'search-drug-item';
        const inStock = parseInt(ob.stok) > 0;
        item.innerHTML =
            '<div class="search-drug-item-left">' +
                '<span class="search-drug-item-name">' + escapeHtml(ob.nama_obat) + '</span>' +
                '<span class="search-drug-item-category">' + escapeHtml(ob.kategori || '') + (ob.satuan ? ' &bull; ' + escapeHtml(ob.satuan) : '') + '</span>' +
            '</div>' +
            '<span class="search-drug-item-stock" style="color:' + (inStock ? '#059669' : '#ef4444') + '">' +
                (inStock ? 'Stok: ' + ob.stok : 'Habis') +
            '</span>';
        item.onclick = function() { selectDrugFromSearch(ob); };
        dropdown.appendChild(item);
    });
    dropdown.style.display = 'block';
}

function selectDrugFromSearch(ob) {
    const dropdown   = document.getElementById('drugSearchDropdown');
    const searchInput = document.getElementById('quickDrugSearch');

    if (searchInput) searchInput.value = '';
    if (dropdown)    dropdown.style.display = 'none';
    const clearBtn = document.getElementById('btnClearDrugSearch');
    if (clearBtn) clearBtn.style.display = 'none';

    // Tambah ke resep dengan dosis kosong (dokter isi sendiri)
    applySingleDrug({ id: ob.id_obat, nama: ob.nama_obat, jumlah: 1, dosis: '' });

    // Fokus ke input dosis baris terakhir
    setTimeout(function() {
        const rows = document.getElementById('obat-rows-container').querySelectorAll('.resep-item-row');
        const lastDosis = rows[rows.length - 1] ? rows[rows.length - 1].querySelector('input[name="dosis[]"]') : null;
        if (lastDosis) lastDosis.focus();
    }, 120);
}

function clearDrugSearch() {
    const searchInput = document.getElementById('quickDrugSearch');
    const dropdown    = document.getElementById('drugSearchDropdown');
    const clearBtn    = document.getElementById('btnClearDrugSearch');
    if (searchInput) searchInput.value = '';
    if (dropdown)    dropdown.style.display = 'none';
    if (clearBtn)    clearBtn.style.display = 'none';
}

// Tutup dropdown ketika klik di luar
document.addEventListener('click', function(e) {
    if (!e.target.closest('.quick-drug-search-wrapper')) {
        const dd = document.getElementById('drugSearchDropdown');
        if (dd) dd.style.display = 'none';
    }
});

// Mode Resep: Dengan Resep vs Tanpa Resep
function toggleModeResep(mode) {
    const wrapper = document.getElementById('resepDetailWrapper');
    const badge = document.getElementById('badgeMacamObat');
    const btnTambah = document.getElementById('btnTambahObatManual');
    const btnSubmit = document.querySelector('button[type="submit"]');

    if (mode === 'tanpa_resep') {
        if (wrapper) wrapper.style.display = 'none';
        if (badge) badge.style.display = 'none';
        if (btnTambah) btnTambah.style.display = 'none';
        if (btnSubmit) {
            btnSubmit.innerHTML = '<i class="bi bi-check-circle-fill"></i> <span>Simpan Rekam Medis (Tanpa Resep & Antrean Langsung Selesai)</span>';
            btnSubmit.style.background = '#475569';
        }
    } else {
        if (wrapper) wrapper.style.display = 'block';
        if (badge) badge.style.display = 'inline-flex';
        if (btnTambah) btnTambah.style.display = 'inline-flex';
        if (btnSubmit) {
            btnSubmit.innerHTML = '<i class="bi bi-send-check-fill"></i> <span>Simpan Rekam Medis & Terbitkan E-Resep (Status Pasien: Menunggu Obat)</span>';
            btnSubmit.style.background = '';
        }
    }
}

// Validasi stok saat obat dipilih
function onSelectObatChange(select) {
    const row = select.closest('.resep-item-row');
    if (!row) return;
    const opt = select.selectedOptions[0];
    const stok = opt ? parseInt(opt.getAttribute('data-stok') || '0') : 0;
    const jmlInput = row.querySelector('input[name="jumlah[]"]');
    
    if (jmlInput) {
        jmlInput.max = stok;
        if (stok <= 0 && select.value !== '') {
            alert('Perhatian: Stok obat ini habis (0 unit). Silakan pilih sediaan obat lain.');
            select.value = '';
            jmlInput.value = 1;
        } else if (parseInt(jmlInput.value) > stok) {
            jmlInput.value = Math.max(1, stok);
        }
    }
    updateObatCounter();
}

// Validasi batas maksimal jumlah berdasarkan stok
function validateStokRow(input) {
    const row = input.closest('.resep-item-row');
    if (!row) return;
    const sel = row.querySelector('select[name="obat_id[]"]');
    const opt = sel ? sel.selectedOptions[0] : null;
    const stok = opt ? parseInt(opt.getAttribute('data-stok') || '9999') : 9999;
    const val = parseInt(input.value) || 0;

    if (val < 1) {
        input.value = 1;
    } else if (val > stok) {
        alert(`Jumlah resep (${val}) melebihi sisa stok apotek yang tersedia (${stok}). Nilai disesuaikan ke stok maksimal.`);
        input.value = stok;
    }
}

// Generate HTML opsi obat
function getObatOptionsHtml() {
    return `<?php
        $opts = '<option value="">&mdash; Pilih Obat &mdash;<\/option>';
        foreach ($daftarObat as $ob) {
            $disabled = ($ob['stok'] <= 0) ? ' disabled style="color:#94a3b8;"' : '';
            $stokText = ($ob['stok'] <= 0) ? '(Stok Habis)' : '[Stok: ' . $ob['stok'] . ' ' . htmlspecialchars($ob['satuan'], ENT_QUOTES) . ']';
            $opts .= '<option value="'.$ob['id_obat'].'" data-stok="'.$ob['stok'].'"'.$disabled.'>'
                   . htmlspecialchars($ob['nama_obat'], ENT_QUOTES)
                   . ' &bull; ' . $stokText . '<\/option>';
        }
        echo addslashes($opts);
    ?>`;
}

// Menambah Baris Obat
function tambahBarisObat() {
    const container = document.getElementById('obat-rows-container');
    const newRow = document.createElement('div');
    newRow.className = 'resep-item-row';
    newRow.innerHTML = `
        <select name="obat_id[]" class="form-input-modern" onchange="onSelectObatChange(this)">${getObatOptionsHtml()}</select>
        <select name="jenis_resep[]" class="form-input-modern text-xs" style="font-weight:700;">
            <option value="non_racikan">📦 Obat Jadi</option>
            <option value="racikan">🧪 Racikan / Puyer</option>
        </select>
        <input type="number" name="jumlah[]" min="1" value="1" placeholder="Jml" class="form-input-modern" style="text-align:center;" oninput="validateStokRow(this)" onchange="validateStokRow(this)">
        <input type="text" name="aturan_pakai[]" placeholder="mis: 3x1 tablet sesudah makan" class="form-input-modern">
        <button type="button" class="btn-delete-row" onclick="hapusBaris(this)" title="Hapus baris obat">
            <i class="bi bi-trash3"></i>
        </button>
    `;
    container.appendChild(newRow);
    updateObatCounter();
}

// Hapus Baris Obat
function hapusBaris(btn) {
    const rows = document.querySelectorAll('.resep-item-row');
    if (rows.length > 1) {
        btn.closest('.resep-item-row').remove();
        updateObatCounter();
    } else {
        alert('Minimal harus ada 1 baris input resep obat.');
    }
}

// Isi aturan pakai ke baris obat terakhir yang sedang aktif
function isiDosisAktif(teksDosis) {
    const inputs = document.querySelectorAll('input[name="aturan_pakai[]"], input[name="dosis[]"]');
    if (inputs.length > 0) {
        const lastInput = inputs[inputs.length - 1];
        lastInput.value = teksDosis;
        lastInput.focus();
    }
}
</script>

<?php include '../includes/dokter_footer.php'; ?>
