<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Manajemen Antrean Loket';
$pageBreadcrumb = 'Puskesmas &rsaquo; Layanan &rsaquo; Antrean Loket';

$msg_success = $msg_error = '';

// Pastikan kolom id_dokter ada di tabel antrean
$hasIdDokter = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM antrean LIKE 'id_dokter'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE antrean ADD COLUMN id_dokter INT NULL AFTER id_poli");
    }
    $hasIdDokter = true;
} catch (Exception $e) {
    try {
        $colCheck = $pdo->query("SHOW COLUMNS FROM antrean LIKE 'id_dokter'")->fetch();
        $hasIdDokter = !empty($colCheck);
    } catch (Exception $e2) {
        $hasIdDokter = false;
    }
}

// Data tiket baru untuk struk cetak instan jika baru ditambahkan
$tiketBaru = null;

// ===== PROSES DAFTARKAN ANTREAN BARU OLEH ADMIN (LOKET) =====
if (isset($_POST['tambah_antrean'])) {
    $id_pasien = (int)($_POST['id_pasien'] ?? 0);
    $id_poli   = (int)($_POST['id_poli'] ?? 0);
    $id_dokter = (int)($_POST['id_dokter'] ?? 0);
    $tanggal   = trim($_POST['tanggal'] ?? date('Y-m-d'));

    if ($id_pasien <= 0 || $id_poli <= 0) {
        $msg_error = 'Silakan pilih Pasien dan Poliklinik tujuan terlebih dahulu.';
    } else {
        // Cek apakah pasien sudah memiliki antrean aktif di tanggal tersebut
        $cek = $pdo->prepare("SELECT id_antrean, no_antrean FROM antrean WHERE id_pasien = ? AND tanggal = ? AND status IN ('Menunggu', 'Diperiksa')");
        $cek->execute([$id_pasien, $tanggal]);
        $sudahAda = $cek->fetch();

        if ($sudahAda) {
            $msg_error = "Pasien ini sudah memiliki tiket antrean aktif (Nomor: <strong>#" . str_pad($sudahAda['no_antrean'], 3, '0', STR_PAD_LEFT) . "</strong>) pada tanggal $tanggal.";
        } else {
            // Ambil nomor antrean berikutnya di poli tersebut
            $stmtLast = $pdo->prepare("SELECT MAX(no_antrean) FROM antrean WHERE id_poli = ? AND tanggal = ?");
            $stmtLast->execute([$id_poli, $tanggal]);
            $lastNo = $stmtLast->fetchColumn();
            $nextNo = $lastNo ? $lastNo + 1 : 1;

            if ($hasIdDokter && $id_dokter > 0) {
                $stmtIns = $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, id_dokter, tanggal, no_antrean, status) VALUES (?, ?, ?, ?, ?, 'Menunggu')");
                $stmtIns->execute([$id_pasien, $id_poli, $id_dokter, $tanggal, $nextNo]);
            } else {
                $stmtIns = $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, tanggal, no_antrean, status) VALUES (?, ?, ?, ?, 'Menunggu')");
                $stmtIns->execute([$id_pasien, $id_poli, $tanggal, $nextNo]);
            }
            $idAntreanBaru = $pdo->lastInsertId();

            $pasienRow = $pdo->query("SELECT nama, nik FROM pasien WHERE id_pasien = $id_pasien")->fetch();
            $namaPasien = $pasienRow['nama'] ?? 'Pasien';
            $nikPasien  = $pasienRow['nik'] ?? '-';
            $namaPoli   = $pdo->query("SELECT nama_poli FROM poli WHERE id_poli = $id_poli")->fetchColumn();
            $namaDokterTerpilih = '';
            if ($id_dokter > 0) {
                $namaDokterTerpilih = $pdo->query("SELECT nama_dokter FROM dokter WHERE id_dokter = $id_dokter")->fetchColumn();
            } else {
                $namaDokterTerpilih = $pdo->query("SELECT GROUP_CONCAT(nama_dokter SEPARATOR ', ') FROM dokter WHERE id_poli = $id_poli")->fetchColumn();
            }
            $noStr = str_pad($nextNo, 3, '0', STR_PAD_LEFT);
            $kodeTiketBaru = formatKodeTiketAntrean($nextNo, $namaPoli, $id_poli);
            $infoDokter = $namaDokterTerpilih ? " (Dokter: <strong>$namaDokterTerpilih</strong>)" : "";

            $msg_success = "Antrean berhasil diterbitkan! Pasien <strong>$namaPasien</strong> terdaftar di <strong>$namaPoli</strong>$infoDokter dengan <strong>Nomor Antrean: $kodeTiketBaru</strong>.";
            
            $tiketBaru = [
                'id_antrean' => $idAntreanBaru,
                'kode_tiket' => $kodeTiketBaru,
                'no_antrean' => $kodeTiketBaru,
                'no_rm'      => 'RM-' . str_pad($id_pasien, 4, '0', STR_PAD_LEFT),
                'nama_pasien'=> $namaPasien,
                'nik'        => $nikPasien,
                'nama_poli'  => $namaPoli,
                'nama_dokter'=> $namaDokterTerpilih ?: 'Dokter Piket',
                'tanggal'    => date('d M Y', strtotime($tanggal)),
                'jam'        => date('H:i') . ' WITA'
            ];
        }
    }
}

// ===== PROSES UPDATE STATUS =====
if (isset($_GET['id']) && isset($_GET['status'])) {
    $allowed = ['Menunggu', 'Diperiksa', 'Selesai', 'Batal'];
    if (in_array($_GET['status'], $allowed)) {
        $pdo->prepare("UPDATE antrean SET status=? WHERE id_antrean=?")
            ->execute([$_GET['status'], (int)$_GET['id']]);
    }
    header("Location: antrean.php?msg=updated");
    exit;
}

include '../includes/admin_header.php';

// Filter Poli & Tanggal
$filterPoli = isset($_GET['filter_poli']) ? (int)$_GET['filter_poli'] : 0;
$filterTgl  = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : date('Y-m-d');

$sql = "
    SELECT a.*, p.nama AS nama_pasien, p.nik, p.jenis_kelamin, pol.nama_poli,
           COALESCE(d.nama_dokter, (SELECT GROUP_CONCAT(dk.nama_dokter SEPARATOR ', ') FROM dokter dk WHERE dk.id_poli = pol.id_poli)) AS nama_dokter
    FROM antrean a
    JOIN pasien p ON a.id_pasien = p.id_pasien
    JOIN poli pol ON a.id_poli = pol.id_poli
    LEFT JOIN dokter d ON " . ($hasIdDokter ? "a.id_dokter = d.id_dokter" : "1=0") . "
    WHERE 1=1
";
$params = [];

if ($filterPoli > 0) {
    $sql .= " AND a.id_poli = ?";
    $params[] = $filterPoli;
}
if (!empty($filterTgl)) {
    $sql .= " AND a.tanggal = ?";
    $params[] = $filterTgl;
}

$sql .= " ORDER BY a.tanggal DESC, a.no_antrean ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$antreans = $stmt->fetchAll();

// Data Pasien & Poli untuk form dropdown
$semuaPasien = $pdo->query("SELECT id_pasien, nama, nik, jenis_kelamin FROM pasien ORDER BY nama ASC")->fetchAll();
$semuaPoli   = $pdo->query("SELECT id_poli, nama_poli FROM poli ORDER BY nama_poli ASC")->fetchAll();

// Hitung Statistik Real-Time Hari Ini
$statMenunggu = 0;
$statDiperiksa = 0;
$statSelesai = 0;
$statBatal = 0;

foreach ($antreans as $a) {
    if ($a['status'] === 'Menunggu') $statMenunggu++;
    elseif ($a['status'] === 'Diperiksa') $statDiperiksa++;
    elseif ($a['status'] === 'Selesai') $statSelesai++;
    elseif ($a['status'] === 'Batal') $statBatal++;
}
$statTotal = count($antreans);
$persenSelesai = $statTotal > 0 ? round(($statSelesai / $statTotal) * 100) : 0;

// Data Dokter per Poli untuk auto-display nama dokter saat poli dipilih
$dokterPerPoli = [];
$daftarDokter = $pdo->query("
    SELECT d.id_dokter, d.nama_dokter, d.id_poli, d.jadwal, p.nama_poli 
    FROM dokter d 
    LEFT JOIN poli p ON d.id_poli = p.id_poli 
    WHERE d.id_poli IS NOT NULL
    ORDER BY d.nama_dokter ASC
")->fetchAll();

foreach ($daftarDokter as $dok) {
    $idPoliKey = (string)$dok['id_poli'];
    if (!isset($dokterPerPoli[$idPoliKey])) {
        $dokterPerPoli[$idPoliKey] = [];
    }
    $dokterPerPoli[$idPoliKey][] = [
        'id_dokter'   => (int)$dok['id_dokter'],
        'nama_dokter' => $dok['nama_dokter'],
        'jadwal'      => !empty($dok['jadwal']) ? $dok['jadwal'] : 'Sesuai Jam Operasional Puskesmas'
    ];
}

$pilihPasienId = (int)($_GET['pilih_pasien'] ?? 0);

// Helper Prefix & Format Kode Tiket Antrean (A001, B001, C001, dll)
function getPoliPrefixAntrean($nama_poli, $id_poli = 0) {
    if ((int)$id_poli === 1) return 'A';
    if ((int)$id_poli === 2) return 'B';
    if ((int)$id_poli === 3) return 'C';
    if ((int)$id_poli === 4) return 'D';
    if ((int)$id_poli === 5) return 'E';

    $nama = strtolower($nama_poli ?? '');
    if (strpos($nama, 'gigi') !== false) return 'B';
    if (strpos($nama, 'kia') !== false || strpos($nama, 'anak') !== false || strpos($nama, 'ibu') !== false || strpos($nama, 'kandungan') !== false) return 'C';
    if (strpos($nama, 'mata') !== false) return 'D';
    if (strpos($nama, 'tht') !== false || strpos($nama, 'telinga') !== false) return 'E';
    if (strpos($nama, 'bedah') !== false) return 'F';
    if (strpos($nama, 'lansia') !== false) return 'L';
    return 'A'; // Poli Umum / Default
}

function formatKodeTiketAntrean($no, $nama_poli, $id_poli = 0) {
    $prefix = getPoliPrefixAntrean($nama_poli, $id_poli);
    $digits = preg_replace('/\D/', '', (string)$no) ?: '1';
    return $prefix . str_pad($digits, 3, '0', STR_PAD_LEFT);
}

// Helper Theme per Poliklinik
function getPoliThemeAntrean($nama_poli) {
    $nama = strtolower($nama_poli ?? '');
    if (strpos($nama, 'gigi') !== false) {
        return ['icon' => 'bi-emoji-smile-fill', 'bg' => '#ecfeff', 'color' => '#0891b2', 'border' => '#a5f3fc', 'tag' => 'POL-GGI'];
    } elseif (strpos($nama, 'kia') !== false || strpos($nama, 'anak') !== false || strpos($nama, 'ibu') !== false) {
        return ['icon' => 'bi-heart-pulse-fill', 'bg' => '#fff1f2', 'color' => '#e11d48', 'border' => '#fecdd3', 'tag' => 'POL-KIA'];
    } elseif (strpos($nama, 'umum') !== false) {
        return ['icon' => 'bi-hospital-fill', 'bg' => '#ecfdf5', 'color' => '#059669', 'border' => '#a7f3d0', 'tag' => 'POL-UMM'];
    } elseif (strpos($nama, 'mata') !== false) {
        return ['icon' => 'bi-eye-fill', 'bg' => '#eef2ff', 'color' => '#4f46e5', 'border' => '#c7d2fe', 'tag' => 'POL-MTA'];
    } elseif (strpos($nama, 'tht') !== false) {
        return ['icon' => 'bi-soundwave', 'bg' => '#fffbeb', 'color' => '#d97706', 'border' => '#fde68a', 'tag' => 'POL-THT'];
    } else {
        return ['icon' => 'bi-clipboard2-pulse-fill', 'bg' => '#eff6ff', 'color' => '#1d4ed8', 'border' => '#bfdbfe', 'tag' => 'POL-UMM'];
    }
}
?>

<style>
/* ===== DESIGN SYSTEM & COMPONENT STYLES ===== */
:root {
    --primary: #16a34a;
    --primary-dark: #15803d;
    --primary-light: #dcfce7;
    --slate-800: #1e293b;
    --slate-600: #475569;
    --slate-400: #94a3b8;
    --border: #e2e8f0;
}

/* Page Header Banner (Forest Green & Gold Institutional) */
.antrean-header-card {
    background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%) !important;
    border-radius: 22px !important;
    padding: 28px 32px !important;
    color: #ffffff !important;
    margin-bottom: 24px !important;
    position: relative !important;
    overflow: hidden !important;
    box-shadow: 0 12px 30px -6px rgba(6, 59, 44, 0.4) !important;
    border: 1.5px solid rgba(223, 159, 26, 0.35) !important;
}
.antrean-header-card::after {
    content: '' !important;
    position: absolute !important;
    right: -30px !important;
    top: -30px !important;
    width: 260px !important;
    height: 260px !important;
    background: radial-gradient(circle, rgba(223, 159, 26, 0.18) 0%, transparent 70%) !important;
    border-radius: 50% !important;
    pointer-events: none !important;
}
.antrean-header-title {
    font-family: 'Cinzel', serif !important;
    font-size: 1.65rem !important;
    font-weight: 800 !important;
    letter-spacing: 0.5px !important;
    color: #ffffff !important;
    margin: 0 0 6px !important;
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
}
.antrean-header-desc {
    font-size: 0.88rem !important;
    color: #a7f3d0 !important;
    margin: 0 !important;
    max-width: 650px !important;
    line-height: 1.5 !important;
}

/* Stat Grid */
.antrean-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.antrean-stat-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 18px 20px;
    border: 1px solid #eef2f6;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.02);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.antrean-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.05);
}
.antrean-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.antrean-stat-info .label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 3px;
}
.antrean-stat-info .value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.antrean-stat-info .sub {
    font-size: 0.72rem;
    color: #94a3b8;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Registration Form Panel */
.form-antrean-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #d1fae5;
    padding: 24px 28px;
    margin-bottom: 24px;
    box-shadow: 0 10px 25px -5px rgba(22, 163, 74, 0.08);
    position: relative;
    overflow: hidden;
}
.form-antrean-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    background: linear-gradient(90deg, #10b981, #059669);
}

/* Toolbar & Filter Bar */
.antrean-toolbar {
    background: #ffffff;
    border-radius: 16px;
    padding: 14px 18px;
    border: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
}
.antrean-search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 360px;
}
.antrean-search-box i.search-ico {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.95rem;
}
.antrean-search-input {
    width: 100%;
    padding: 9px 36px 9px 38px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-size: 0.85rem;
    background: #f8fafc;
    color: #0f172a;
    outline: none;
    transition: all 0.2s ease;
}
.antrean-search-input:focus {
    background: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.antrean-search-clear {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    font-size: 0.8rem;
    display: none;
}

/* Filter Chips */
.filter-chip-antrean {
    padding: 6px 13px;
    border-radius: 999px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #64748b;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    user-select: none;
}
.filter-chip-antrean:hover {
    background: #f1f5f9;
    color: #1e293b;
}
.filter-chip-antrean.active {
    background: #16a34a;
    color: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
}

/* Antrean Table Card */
.antrean-table-card {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    overflow: hidden;
}
.antrean-table-header {
    padding: 16px 22px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafcfb;
    flex-wrap: wrap;
    gap: 10px;
}
.antrean-table-header .title {
    font-size: 0.92rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

.table-custom-antrean {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.86rem;
}
.table-custom-antrean thead th {
    background: #f8fafc;
    padding: 13px 18px;
    font-size: 0.72rem;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}
.table-custom-antrean tbody tr {
    transition: background 0.15s ease;
}
.table-custom-antrean tbody tr:hover {
    background: #f8fafc;
}
.table-custom-antrean tbody td {
    padding: 15px 18px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.table-custom-antrean tbody tr:last-child td {
    border-bottom: none;
}

/* Ticket Badge inside Table */
.ticket-num-badge {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 1.5px solid #86efac;
    padding: 6px 14px;
    border-radius: 12px;
    min-width: 82px;
    box-shadow: 0 2px 8px rgba(22, 163, 74, 0.08);
}
.ticket-num-badge .num {
    font-size: 1.4rem;
    font-weight: 900;
    color: #15803d;
    line-height: 1;
    font-family: inherit;
    letter-spacing: -0.02em;
}
.ticket-num-badge .rm {
    font-size: 0.65rem;
    font-weight: 700;
    color: #166534;
    letter-spacing: 0.05em;
    margin-top: 3px;
    font-family: monospace;
}

/* Status Badges */
.status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.02em;
}
.status-menunggu {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}
.status-diperiksa {
    background: #e0f2fe;
    color: #0369a1;
    border: 1px solid #bae6fd;
}
.status-selesai {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.status-batal {
    background: #f1f5f9;
    color: #64748b;
    border: 1px solid #e2e8f0;
}

/* Pulsing Dots */
.pulse-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    display: inline-block;
    animation: pulseAnim 1.8s infinite;
}
@keyframes pulseAnim {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.4; transform: scale(1.2); }
}

/* ===== VOICE CALL MODERN SUITE ===== */
.voice-control-group {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    padding: 4px 10px;
    border-radius: 999px;
    box-shadow: 0 1px 3px rgba(16, 185, 129, 0.08);
}
.voice-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.74rem;
    font-weight: 700;
    color: #047857;
    letter-spacing: 0.02em;
}
/* Audio Waveform Bars Animation */
.audio-wave-bars {
    display: inline-flex;
    align-items: flex-end;
    gap: 2px;
    height: 12px;
    padding: 0 1px;
}
.audio-wave-bars span {
    display: block;
    width: 2.5px;
    background: #10b981;
    border-radius: 2px;
    animation: waveBar 1.2s ease-in-out infinite alternate;
}
.audio-wave-bars span:nth-child(1) { height: 4px; animation-delay: 0.1s; }
.audio-wave-bars span:nth-child(2) { height: 11px; animation-delay: 0.3s; }
.audio-wave-bars span:nth-child(3) { height: 6px; animation-delay: 0.2s; }
.audio-wave-bars span:nth-child(4) { height: 9px; animation-delay: 0.4s; }

@keyframes waveBar {
    0% { height: 3px; opacity: 0.5; }
    100% { height: 12px; opacity: 1; }
}

/* Tombol Tes Audio Suara */
.btn-voice-test {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #ffffff;
    color: #059669;
    border: 1px solid #86efac;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
    transition: all 0.2s ease;
}
.btn-voice-test:hover {
    background: #059669;
    color: #ffffff;
    border-color: #059669;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
}

/* LIVE CALLING FLOATING BANNER */
.live-calling-banner {
    display: none;
    margin: 14px 18px 0;
    background: linear-gradient(135deg, #064e3b 0%, #065f46 50%, #047857 100%);
    border-radius: 14px;
    padding: 14px 18px;
    color: #ffffff;
    box-shadow: 0 8px 24px -4px rgba(4, 120, 87, 0.35);
    animation: slideDownBanner 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    position: relative;
    overflow: hidden;
}
.live-calling-banner.active {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
@keyframes slideDownBanner {
    from { opacity: 0; transform: translateY(-12px); }
    to { opacity: 1; transform: translateY(0); }
}

.calling-pulse-ring {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    color: #a7f3d0;
    position: relative;
    flex-shrink: 0;
}
.calling-pulse-ring::after {
    content: '';
    position: absolute;
    inset: -4px;
    border: 2px solid rgba(167, 243, 208, 0.45);
    border-radius: 16px;
    animation: ringRipple 1.4s ease-out infinite;
}
@keyframes ringRipple {
    0% { transform: scale(0.9); opacity: 1; }
    100% { transform: scale(1.3); opacity: 0; }
}

.btn-banner-action {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.2s ease;
}
.btn-banner-repeat {
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.3);
}
.btn-banner-repeat:hover {
    background: rgba(255, 255, 255, 0.28);
}
.btn-banner-confirm {
    background: #ffffff;
    color: #065f46;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.btn-banner-confirm:hover {
    background: #f0fdf4;
    transform: translateY(-1px);
}
.btn-banner-close {
    background: transparent;
    color: rgba(255, 255, 255, 0.7);
    padding: 6px;
    font-size: 1.1rem;
    cursor: pointer;
    border: none;
}
.btn-banner-close:hover {
    color: #ffffff;
}

/* ENHANCED PANGGIL BUTTON */
.btn-loket-call {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: #ffffff;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    position: relative;
    overflow: hidden;
}
.btn-loket-call:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.38);
    background: linear-gradient(135deg, #047857 0%, #065f46 100%);
}
.btn-loket-call:active {
    transform: translateY(0);
}
.btn-loket-call.is-calling {
    background: linear-gradient(135deg, #2563eb, #1d4ed8) !important;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3) !important;
    pointer-events: none;
    animation: callingPulse 1s infinite alternate;
}
@keyframes callingPulse {
    from { opacity: 0.85; }
    to { opacity: 1; }
}

/* Highlight Row saat sedang dipanggil */
.antrean-row.is-active-calling {
    background: #ecfdf5 !important;
    outline: 2px solid #34d399;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.12);
}
.btn-loket-cancel {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #fff1f2;
    color: #e11d48;
    border: 1px solid #fecdd3;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
}
.btn-loket-cancel:hover {
    background: #e11d48;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(225, 29, 72, 0.25);
    transform: translateY(-1px);
}
.btn-loket-print {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #f8fafc;
    color: #475569;
    border: 1px solid #e2e8f0;
    padding: 6px 10px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s;
}
.btn-loket-print:hover {
    background: #eff6ff;
    color: #2563eb;
    border-color: #bfdbfe;
}

/* Modal Dialogs */
.modal-overlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(5px);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.25s ease, visibility 0.25s ease;
}
.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}
.modal-dialog {
    background: #ffffff;
    width: 100%;
    max-width: 440px;
    border-radius: 20px;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    overflow: hidden;
    transform: translateY(20px) scale(0.97);
    transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.modal-overlay.active .modal-dialog {
    transform: translateY(0) scale(1);
}

/* Thermal Struk Card Styling */
.thermal-ticket-card {
    background: #ffffff;
    border: 2px dashed #cbd5e1;
    border-radius: 16px;
    padding: 24px;
    text-align: center;
    position: relative;
    font-family: 'Inter', sans-serif;
    color: #0f172a;
}
.thermal-ticket-card::before, .thermal-ticket-card::after {
    content: '';
    position: absolute;
    width: 20px;
    height: 20px;
    background: rgba(15, 23, 42, 0.6);
    border-radius: 50%;
    top: 50%;
    transform: translateY(-50%);
}
.thermal-ticket-card::before { left: -10px; }
.thermal-ticket-card::after { right: -10px; }

/* Responsive */
@media (max-width: 1100px) {
    .antrean-stat-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .antrean-stat-grid { grid-template-columns: 1fr; }
    .antrean-toolbar { flex-direction: column; align-items: stretch; }
    .table-custom-antrean { font-size: 0.8rem; }
}

/* Print Only Styles */
@media print {
    body * { visibility: hidden; }
    #printableTicket, #printableTicket * { visibility: visible; }
    #printableTicket {
        position: fixed;
        left: 50%;
        top: 20px;
        transform: translateX(-50%);
        width: 320px;
        border: 1px solid #000;
        box-shadow: none;
    }
}
</style>

<!-- ===== PAGE HEADER BANNER ===== -->
<div class="antrean-header-card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:18px;position:relative;z-index:2;">
        <div>
            <div style="display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,0.12);border:1px solid rgba(223,159,26,0.45);padding:4px 14px;border-radius:999px;font-size:0.72rem;font-weight:800;color:#fef08a;letter-spacing:0.05em;margin-bottom:8px;backdrop-filter:blur(4px);">
                <span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#fbbf24;box-shadow:0 0 8px #fbbf24;"></span>
                <span>LIVE DISPATCH LOKET PENDAFTARAN RAWAT JALAN</span>
            </div>
            <h1 class="antrean-header-title">
                <i class="bi bi-ticket-perforated-fill" style="color:#df9f1a;"></i> Manajemen Antrean Pasien
            </h1>
            <p class="antrean-header-desc">
                Pusat penerbitan tiket antrean loket terpadu, pemanggilan suara pasien (voice call &amp; TTS), sinkronisasi display TV antrean secara real-time, dan pencetakan struk tiket puskesmas.
            </p>
            <div style="display:flex;align-items:center;gap:14px;margin-top:10px;font-size:0.75rem;color:#a7f3d0;font-weight:700;flex-wrap:wrap;">
                <span><i class="bi bi-clock-fill" style="color:#df9f1a;"></i> Jam Layanan: 07:30 - 15:30 WITA</span>
                <span>&bull;</span>
                <span><i class="bi bi-broadcast" style="color:#34d399;"></i> Web Speech TTS &amp; Broadcast Channel Aktif</span>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <a href="../display/index.php" target="_blank" style="padding:10px 18px;font-size:0.84rem;border:1px solid rgba(255,255,255,0.3);background:rgba(255,255,255,0.12);color:#ffffff;text-decoration:none;border-radius:50px;font-weight:700;display:inline-flex;align-items:center;gap:8px;backdrop-filter:blur(6px);transition:all 0.2s ease;">
                <i class="bi bi-display"></i> Layar TV Antrean <i class="bi bi-box-arrow-up-right" style="font-size:0.75rem;"></i>
            </a>
            <button type="button" onclick="toggleFormAntrean()" style="padding:10px 22px;font-size:0.84rem;font-weight:800;border-radius:50px;background:linear-gradient(135deg, #df9f1a 0%, #c78b10 100%);color:#04241b;border:none;display:inline-flex;align-items:center;gap:8px;box-shadow:0 4px 15px rgba(223,159,26,0.35);cursor:pointer;transition:all 0.2s ease;">
                <i class="bi bi-plus-circle-fill" style="font-size:1rem;"></i> + Daftarkan Antrean Pasien
            </button>
        </div>
    </div>
</div>

<!-- ===== FLASH MESSAGES ===== -->
<?php if ($msg_success): ?>
<div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(16,185,129,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-check-circle-fill" style="font-size:1.25rem;color:#10b981;"></i>
        <div><?= $msg_success ?></div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;">
        <?php if ($tiketBaru): ?>
        <button onclick="showTicketModal(<?= htmlspecialchars(json_encode($tiketBaru)) ?>)" 
            style="background:#10b981;color:#ffffff;border:none;padding:6px 14px;border-radius:8px;font-size:0.78rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:5px;">
            <i class="bi bi-printer-fill"></i> Cetak Struk Tiket
        </button>
        <?php endif; ?>
        <button onclick="this.parentElement.parentElement.remove()" style="background:none;border:none;color:#065f46;cursor:pointer;font-size:1.1rem;">&times;</button>
    </div>
</div>
<?php endif; ?>

<?php if ($msg_error): ?>
<div style="background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(225,29,72,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-exclamation-triangle-fill" style="font-size:1.25rem;color:#e11d48;"></i>
        <div><?= $msg_error ?></div>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#9f1239;cursor:pointer;font-size:1.1rem;">&times;</button>
</div>
<?php endif; ?>

<!-- ===== STAT CARDS OVERVIEW ===== -->
<div class="antrean-stat-grid">
    <!-- Stat 1: Total Tiket -->
    <div class="antrean-stat-card">
        <div class="antrean-stat-icon" style="background:#ecfdf5;color:#10b981;">
            <i class="bi bi-ticket-perforated-fill"></i>
        </div>
        <div class="antrean-stat-info">
            <div class="label">Total Antrean</div>
            <div class="value"><?= $statTotal ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Tiket</span></div>
            <div class="sub"><i class="bi bi-calendar-event" style="color:#10b981;"></i> <?= date('d M Y', strtotime($filterTgl)) ?></div>
        </div>
    </div>

    <!-- Stat 2: Sedang Menunggu -->
    <div class="antrean-stat-card">
        <div class="antrean-stat-icon" style="background:#fffbeb;color:#d97706;">
            <i class="bi bi-hourglass-split"></i>
        </div>
        <div class="antrean-stat-info">
            <div class="label">Menunggu Panggilan</div>
            <div class="value" style="color:<?= $statMenunggu > 0 ? '#d97706' : '#0f172a' ?>;">
                <?= $statMenunggu ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Pasien</span>
            </div>
            <div class="sub">
                <?php if ($statMenunggu > 0): ?>
                    <span class="pulse-dot" style="background:#f59e0b;"></span> <span style="color:#d97706;font-weight:600;">Perlu dipanggil ke poli</span>
                <?php else: ?>
                    <i class="bi bi-check-all" style="color:#10b981;"></i> Antrean ruang tunggu steril
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stat 3: Sedang Diperiksa -->
    <div class="antrean-stat-card">
        <div class="antrean-stat-icon" style="background:#eff6ff;color:#2563eb;">
            <i class="bi bi-heart-pulse-fill"></i>
        </div>
        <div class="antrean-stat-info">
            <div class="label">Sedang Diperiksa</div>
            <div class="value" style="color:<?= $statDiperiksa > 0 ? '#2563eb' : '#0f172a' ?>;">
                <?= $statDiperiksa ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Pasien</span>
            </div>
            <div class="sub">
                <?php if ($statDiperiksa > 0): ?>
                    <span class="pulse-dot" style="background:#2563eb;"></span> <span style="color:#2563eb;font-weight:600;">Di ruang konsultasi dokter</span>
                <?php else: ?>
                    <i class="bi bi-dash-circle" style="color:#94a3b8;"></i> Tidak ada pemeriksaan aktif
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stat 4: Selesai Layanan -->
    <div class="antrean-stat-card">
        <div class="antrean-stat-icon" style="background:#f0fdf4;color:#16a34a;">
            <i class="bi bi-check-circle-fill"></i>
        </div>
        <div class="antrean-stat-info">
            <div class="label">Selesai Layanan</div>
            <div class="value" style="color:#15803d;"><?= $statSelesai ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Pasien</span></div>
            <div class="sub">
                <span style="font-weight:700;color:#15803d;"><?= $persenSelesai ?>%</span> telah selesai ditangani
            </div>
        </div>
    </div>
</div>

<!-- ===== FORM DAFTARKAN ANTREAN BARU ===== -->
<div id="formAntreanPanel" class="form-antrean-card" style="display:<?= $pilihPasienId > 0 ? 'block' : 'none' ?>;">
    <div style="display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #f1f5f9;padding-bottom:14px;margin-bottom:20px;">
        <div style="display:flex;align-items:center;gap:10px;">
            <div style="width:36px;height:36px;background:#ecfdf5;color:#10b981;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;">
                <i class="bi bi-ticket-detailed-fill"></i>
            </div>
            <div>
                <h3 style="font-size:1.05rem;font-weight:800;color:#0f172a;margin:0;">
                    Daftarkan Pasien ke Antrean Poliklinik
                </h3>
                <p style="font-size:0.76rem;color:#64748b;margin:2px 0 0;">
                    Pilih pasien terdaftar, poli tujuan, dan dokter pemeriksa untuk mencetak tiket antrean.
                </p>
            </div>
        </div>
        <button type="button" onclick="toggleFormAntrean()" 
            style="width:32px;height:32px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all 0.15s;"
            onmouseover="this.style.background='#fee2e2';this.style.color='#dc2626'" onmouseout="this.style.background='#f8fafc';this.style.color='#64748b'">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <form method="POST">
        <div style="display:grid;grid-template-columns:1.5fr 1fr 1.2fr 1fr;gap:16px;align-items:start;margin-bottom:20px;">
            <!-- Pilih Pasien -->
            <div>
                <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:6px;">
                    Pilih Pasien Terdaftar <span style="color:#dc2626;">*</span>
                </label>
                <div style="position:relative;">
                    <select name="id_pasien" id="selectPasien" required onchange="updateTicketPreview()"
                        style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;background:#fff;outline:none;transition:border 0.2s;"
                        onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                        <option value="">-- Cari / Pilih Pasien Terdaftar --</option>
                        <?php foreach ($semuaPasien as $ps): ?>
                        <option value="<?= $ps['id_pasien'] ?>" 
                                data-nama="<?= htmlspecialchars($ps['nama']) ?>"
                                data-nik="<?= $ps['nik'] ?>"
                                data-rm="RM-<?= str_pad($ps['id_pasien'], 4, '0', STR_PAD_LEFT) ?>"
                                <?= ($pilihPasienId === (int)$ps['id_pasien']) ? 'selected' : '' ?>>
                            RM-<?= str_pad($ps['id_pasien'], 4, '0', STR_PAD_LEFT) ?> &mdash; <?= htmlspecialchars($ps['nama']) ?> (NIK: <?= $ps['nik'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="margin-top:6px;font-size:0.75rem;color:#64748b;">
                    Pasien belum terdaftar? <a href="pasien.php" style="color:#16a34a;font-weight:700;text-decoration:none;">+ Registrasi Pasien Baru</a>
                </div>
            </div>

            <!-- Poliklinik Tujuan -->
            <div>
                <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:6px;">
                    Poliklinik Tujuan <span style="color:#dc2626;">*</span>
                </label>
                <select name="id_poli" id="selectPoliTujuan" required onchange="tampilkanDokterPoli(this.value); updateTicketPreview();"
                    style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;background:#fff;outline:none;font-weight:600;transition:border 0.2s;"
                    onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    <option value="">-- Pilih Poliklinik --</option>
                    <?php foreach ($semuaPoli as $pl): ?>
                    <option value="<?= $pl['id_poli'] ?>"><?= htmlspecialchars($pl['nama_poli']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="margin-top:6px;font-size:0.75rem;color:#64748b;">
                    Pilih poli untuk melihat dokter pemeriksa
                </div>
            </div>

            <!-- Dokter Pemeriksa -->
            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
                    <label style="font-size:0.78rem;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.04em;">
                        Dokter Pemeriksa <span style="color:#dc2626;">*</span>
                    </label>
                    <span id="badgeDokterCount" style="font-size:0.68rem;color:#047857;background:#ecfdf5;padding:2px 8px;border-radius:999px;font-weight:700;display:none;"></span>
                </div>
                <select name="id_dokter" id="selectDokterForm" required onchange="updateInfoDokter(this.value); updateTicketPreview();"
                    style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;background:#fff;outline:none;font-weight:600;transition:border 0.2s;"
                    onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    <option value="">-- Pilih Poli Terlebih Dahulu --</option>
                </select>

                <!-- Box info jadwal dokter -->
                <div id="infoDokterCard" style="display:none;margin-top:8px;background:#ecfdf5;border:1px solid #a7f3d0;padding:8px 12px;border-radius:10px;font-size:0.76rem;">
                    <div style="font-weight:700;color:#065f46;display:flex;align-items:center;gap:6px;">
                        <i class="bi bi-person-check-fill" style="color:#10b981;"></i>
                        <span id="infoNamaDokter">-</span>
                    </div>
                    <div style="color:#047857;margin-top:2px;display:flex;align-items:center;gap:5px;">
                        <i class="bi bi-clock-history"></i>
                        <span id="infoJadwalDokter">-</span>
                    </div>
                </div>

                <div id="infoDokterKosong" style="display:none;margin-top:8px;background:#fffbeb;border:1px solid #fde68a;padding:8px 12px;border-radius:10px;font-size:0.76rem;color:#92400e;">
                    <i class="bi bi-exclamation-triangle-fill"></i> Belum ada dokter di poli ini.
                </div>
            </div>

            <!-- Tanggal Kunjungan -->
            <div>
                <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:6px;">
                    Tanggal Kunjungan <span style="color:#dc2626;">*</span>
                </label>
                <input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>" onchange="updateTicketPreview()"
                    style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;background:#fff;outline:none;transition:border 0.2s;"
                    onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                <div style="margin-top:6px;font-size:0.75rem;color:#64748b;">
                    Jadwal kedatangan antrean pasien
                </div>
            </div>
        </div>

        <!-- Live Ticket Preview Strip -->
        <div id="ticketPreviewStrip" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 18px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <div style="display:flex;align-items:center;gap:12px;">
                <div style="width:36px;height:36px;background:#dcfce7;color:#16a34a;border-radius:9px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:0.9rem;">
                    #
                </div>
                <div>
                    <div style="font-size:0.72rem;font-weight:700;color:#94a3b8;text-transform:uppercase;">Pratinjau Antrean Terbitan</div>
                    <div style="font-size:0.88rem;font-weight:700;color:#0f172a;" id="prevSummary">Pilih pasien dan poli tujuan untuk melihat pratinjau</div>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:10px;">
                <button type="submit" name="tambah_antrean"
                    style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:10px 24px;border-radius:10px;font-size:0.88rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:7px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                    <i class="bi bi-printer-fill"></i> Terbitkan Tiket Antrean
                </button>
                <button type="button" onclick="toggleFormAntrean()"
                    style="background:#f1f5f9;color:#64748b;border:none;padding:10px 18px;border-radius:10px;font-size:0.86rem;font-weight:600;cursor:pointer;">
                    Batal
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ===== TOOLBAR (SEARCH, STATUS FILTER & DATE PICKER) ===== -->
<div class="antrean-toolbar">
    <!-- Live Search -->
    <div class="antrean-search-box">
        <i class="bi bi-search search-ico"></i>
        <input type="text" id="searchInputAntrean" class="antrean-search-input" placeholder="Cari nama pasien, NIK, atau nomor tiket..." onkeyup="filterAntreanTable()">
        <button id="clearSearchBtnAntrean" class="antrean-search-clear" onclick="clearSearchAntrean()"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- Filter Status Chips -->
    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
        <div class="filter-chip-antrean active" data-status="all" onclick="applyStatusFilter(this, 'all')">
            Semua (<?= $statTotal ?>)
        </div>
        <div class="filter-chip-antrean" data-status="Menunggu" onclick="applyStatusFilter(this, 'Menunggu')">
            <span class="pulse-dot" style="background:#f59e0b;"></span> Menunggu (<?= $statMenunggu ?>)
        </div>
        <div class="filter-chip-antrean" data-status="Diperiksa" onclick="applyStatusFilter(this, 'Diperiksa')">
            <span class="pulse-dot" style="background:#0284c7;"></span> Diperiksa (<?= $statDiperiksa ?>)
        </div>
        <div class="filter-chip-antrean" data-status="Selesai" onclick="applyStatusFilter(this, 'Selesai')">
            <i class="bi bi-check2-circle text-emerald-600"></i> Selesai (<?= $statSelesai ?>)
        </div>
    </div>

    <!-- Date & Poli Filter Form -->
    <form method="GET" style="display:flex;align-items:center;gap:8px;margin-left:auto;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:6px;">
            <span style="font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;">Poli:</span>
            <select name="filter_poli" onchange="this.form.submit()"
                style="padding:6px 10px;font-size:0.8rem;border:1px solid #e2e8f0;border-radius:8px;background:#fff;outline:none;font-weight:600;">
                <option value="0">Semua Poliklinik</option>
                <?php foreach ($semuaPoli as $pl): ?>
                <option value="<?= $pl['id_poli'] ?>" <?= ($filterPoli === (int)$pl['id_poli']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($pl['nama_poli']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:flex;align-items:center;gap:6px;">
            <span style="font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;">Tanggal:</span>
            <input type="date" name="filter_tanggal" value="<?= htmlspecialchars($filterTgl) ?>" onchange="this.form.submit()"
                style="padding:5px 8px;font-size:0.8rem;border:1px solid #e2e8f0;border-radius:8px;background:#fff;outline:none;font-weight:600;">
        </div>

        <a href="antrean.php" style="font-size:0.78rem;color:#16a34a;text-decoration:none;font-weight:700;">Reset</a>
    </form>
</div>

<!-- ===== TABLE CARD ===== -->
<div class="antrean-table-card">
    <div class="antrean-table-header">
        <div class="title">
            <div style="width:36px;height:36px;background:#ecfdf5;border-radius:10px;border:1px solid #a7f3d0;display:flex;align-items:center;justify-content:center;color:#059669;font-size:1.15rem;flex-shrink:0;">
                <i class="bi bi-display-fill"></i>
            </div>
            <div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="font-size:0.96rem;font-weight:800;color:#0f172a;">Daftar Tiket Antrean Loket</span>
                    <span style="background:#ecfdf5;color:#047857;font-size:0.75rem;font-weight:800;padding:2px 10px;border-radius:999px;border:1px solid #a7f3d0;" id="tableCountBadge">
                        <?= count($antreans) ?> Tiket
                    </span>
                </div>
                <div style="font-size:0.73rem;color:#64748b;font-weight:500;">
                    Pemantauan antrean pasien, pemanggilan suara speaker loket, dan pencetakan struk
                </div>
            </div>
        </div>


    </div>



    <div style="overflow-x:auto;">
        <table class="table-custom-antrean">
            <thead>
                <tr>
                    <th style="min-width:130px;text-align:center;">No. Antrean</th>
                    <th style="min-width:240px;">Nama Pasien</th>
                    <th style="min-width:220px;">Poliklinik &amp; Dokter</th>
                    <th style="min-width:130px;">Tanggal</th>
                    <th style="min-width:140px;text-align:center;">Status</th>
                    <th style="width:200px;text-align:center;">Aksi Loket</th>
                </tr>
            </thead>
            <tbody id="antreanTableBody">
                <?php foreach ($antreans as $a):
                    $isSelesai = ($a['status'] === 'Selesai');
                    $isBatal   = ($a['status'] === 'Batal');
                    $isMenunggu = ($a['status'] === 'Menunggu');
                    $isDiperiksa = ($a['status'] === 'Diperiksa');

                    $theme = getPoliThemeAntrean($a['nama_poli']);
                    $kodeTiket = formatKodeTiketAntrean($a['no_antrean'], $a['nama_poli'], (int)$a['id_poli']);
                    $noStr = str_pad($a['no_antrean'], 3, '0', STR_PAD_LEFT);
                    $rmStr = 'RM-' . str_pad($a['id_pasien'], 4, '0', STR_PAD_LEFT);

                    // Patient initials
                    $initial = strtoupper(substr($a['nama_pasien'], 0, 2));
                    $isMale = (($a['jenis_kelamin'] ?? 'L') === 'L');

                    // Data for voice call & print
                    $ticketData = [
                        'id_antrean' => $a['id_antrean'],
                        'kode_tiket' => $kodeTiket,
                        'no_antrean' => $kodeTiket,
                        'no_rm'      => $rmStr,
                        'nama_pasien'=> $a['nama_pasien'],
                        'nik'        => $a['nik'],
                        'nama_poli'  => $a['nama_poli'],
                        'nama_dokter'=> $a['nama_dokter'] ?: 'Dokter Piket',
                        'tanggal'    => date('d M Y', strtotime($a['tanggal'])),
                        'jam'        => date('H:i', strtotime($a['created_at'])) . ' WITA'
                    ];
                ?>
                <tr class="antrean-row"
                    data-nama="<?= strtolower(htmlspecialchars($a['nama_pasien'])) ?>"
                    data-nik="<?= strtolower(htmlspecialchars($a['nik'])) ?>"
                    data-no="<?= $kodeTiket ?>"
                    data-raw-no="<?= $noStr ?>"
                    data-poli="<?= strtolower(htmlspecialchars($a['nama_poli'])) ?>"
                    data-status="<?= $a['status'] ?>">

                    <!-- Kolom No. Antrean Badge -->
                    <td style="text-align:center;">
                        <div class="ticket-num-badge">
                            <span class="num"><?= $kodeTiket ?></span>
                            <span class="rm"><?= $rmStr ?></span>
                        </div>
                    </td>

                    <!-- Kolom Nama Pasien -->
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <div style="width:40px;height:40px;border-radius:10px;background:<?= $isMale ? '#eff6ff' : '#fdf2f8' ?>;color:<?= $isMale ? '#2563eb' : '#db2777' ?>;border:1px solid <?= $isMale ? '#bfdbfe' : '#fbcfe8' ?>;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:0.88rem;flex-shrink:0;">
                                <?= $initial ?>
                            </div>
                            <div>
                                <div style="font-weight:700;color:#0f172a;font-size:0.92rem;">
                                    <?= htmlspecialchars($a['nama_pasien']) ?>
                                </div>
                                <div style="font-size:0.75rem;color:#64748b;margin-top:2px;display:flex;align-items:center;gap:8px;">
                                    <span>NIK: <code style="background:#f1f5f9;padding:1px 5px;border-radius:4px;"><?= htmlspecialchars($a['nik']) ?></code></span>
                                    <span>&bull;</span>
                                    <span style="color:<?= $isMale ? '#2563eb' : '#db2777' ?>;font-weight:600;"><?= $isMale ? 'Laki-laki' : 'Perempuan' ?></span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Kolom Poliklinik & Dokter -->
                    <td>
                        <div style="display:flex;flex-direction:column;gap:5px;">
                            <div>
                                <span style="display:inline-flex;align-items:center;gap:5px;background:<?= $theme['bg'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;font-size:0.76rem;font-weight:700;padding:3px 10px;border-radius:999px;">
                                    <i class="bi <?= $theme['icon'] ?>"></i>
                                    <span><?= htmlspecialchars($a['nama_poli']) ?></span>
                                </span>
                            </div>
                            <?php if (!empty($a['nama_dokter'])): ?>
                            <div style="font-size:0.75rem;color:#475569;display:flex;align-items:center;gap:5px;">
                                <i class="bi bi-person-badge" style="color:#16a34a;"></i>
                                <span style="font-weight:600;"><?= htmlspecialchars($a['nama_dokter']) ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </td>

                    <!-- Kolom Tanggal -->
                    <td>
                        <div style="font-size:0.82rem;color:#0f172a;font-weight:600;">
                            <?= date('d M Y', strtotime($a['tanggal'])) ?>
                        </div>
                        <div style="font-size:0.72rem;color:#94a3b8;margin-top:2px;">
                            <?= date('H:i', strtotime($a['created_at'])) ?> WITA
                        </div>
                    </td>

                    <!-- Kolom Status -->
                    <td style="text-align:center;">
                        <?php if ($isMenunggu): ?>
                            <span class="status-pill status-menunggu">
                                <span class="pulse-dot" style="background:#f59e0b;"></span>
                                <span>Menunggu</span>
                            </span>
                        <?php elseif ($isDiperiksa): ?>
                            <span class="status-pill status-diperiksa">
                                <span class="pulse-dot" style="background:#0284c7;"></span>
                                <span>Diperiksa</span>
                            </span>
                        <?php elseif ($isSelesai): ?>
                            <span class="status-pill status-selesai">
                                <i class="bi bi-check-circle-fill" style="color:#10b981;"></i>
                                <span>Selesai</span>
                            </span>
                        <?php else: ?>
                            <span class="status-pill status-batal">
                                <i class="bi bi-x-circle-fill" style="color:#94a3b8;"></i>
                                <span>Batal</span>
                            </span>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Aksi Loket -->
                    <td style="text-align:center;">
                        <div style="display:flex;align-items:center;justify-content:center;gap:6px;flex-wrap:wrap;">
                            <?php if (!$isSelesai && !$isBatal): ?>
                                <!-- Tombol Panggil Suara (Voice Call) -->
                                <button type="button" class="btn-loket-call"
                                    onclick="panggilPasien('<?= $kodeTiket ?>', '<?= addslashes(htmlspecialchars($a['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($a['nama_pasien'])) ?>', <?= $a['id_antrean'] ?>, this, '<?= addslashes(htmlspecialchars($a['nama_dokter'] ?? '')) ?>', <?= (int)$a['id_poli'] ?>)"
                                    title="Panggil Suara &amp; Buka Panggilan Loket">
                                    <i class="bi bi-megaphone-fill"></i> Panggil
                                </button>

                                <!-- Tombol Batalkan -->
                                <a href="antrean.php?id=<?= $a['id_antrean'] ?>&status=Batal" 
                                   onclick="return confirm('Batalkan tiket antrean <?= $kodeTiket ?> atas nama <?= addslashes($a['nama_pasien']) ?>?')"
                                   class="btn-loket-cancel" title="Batalkan Tiket">
                                    <i class="bi bi-x-circle"></i> Batal
                                </a>
                            <?php else: ?>
                                <span style="font-size:0.75rem;color:#94a3b8;font-weight:600;">
                                    <?= $isSelesai ? 'Layanan Selesai' : 'Dibatalkan' ?>
                                </span>
                            <?php endif; ?>

                            <!-- Tombol Cetak Struk -->
                            <button type="button" class="btn-loket-print" 
                                onclick="showTicketModal(<?= htmlspecialchars(json_encode($ticketData)) ?>)"
                                title="Cetak Struk Tiket">
                                <i class="bi bi-printer"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (count($antreans) === 0): ?>
                <tr>
                    <td colspan="6" style="text-align:center;padding:50px 20px;color:#94a3b8;">
                        <div style="width:64px;height:64px;background:#f8fafc;border-radius:18px;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;color:#cbd5e1;font-size:2rem;">
                            <i class="bi bi-calendar2-x"></i>
                        </div>
                        <h4 style="font-size:1.05rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Tidak Ada Antrean Terdaftar</h4>
                        <p style="font-size:0.82rem;color:#64748b;margin:0 0 16px;">
                            Belum ada pasien yang mengambil antrean pada tanggal <?= date('d M Y', strtotime($filterTgl)) ?>.
                        </p>
                        <button onclick="toggleFormAntrean()" class="btn-tambah-dokter" style="font-size:0.85rem;">
                            <i class="bi bi-ticket-plus-fill"></i> Terbitkan Tiket Sekarang
                        </button>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== MODAL KONFIRMASI MASUK POLI ELEGAN ===== -->
<div id="modalConfirmPoli" class="modal-overlay">
    <div class="modal-dialog" style="max-width:420px;border-radius:18px;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,0.2);">
        <div style="padding:20px 24px;background:#f0fdf4;border-bottom:1px solid #bbf7d0;display:flex;align-items:center;gap:14px;">
            <div style="width:44px;height:44px;border-radius:12px;background:#16a34a;color:#ffffff;display:flex;align-items:center;justify-content:center;font-size:1.35rem;flex-shrink:0;box-shadow:0 4px 10px rgba(22,163,74,0.3);">
                <i class="bi bi-person-check-fill"></i>
            </div>
            <div>
                <h4 style="margin:0;font-size:1.02rem;font-weight:800;color:#065f46;">Konfirmasi Kedatangan Pasien</h4>
                <div style="font-size:0.78rem;color:#047857;margin-top:2px;">Ubah status antrean menuju ruang periksa dokter</div>
            </div>
        </div>

        <div style="padding:22px;background:#ffffff;">
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:18px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                    <span style="font-size:0.75rem;color:#64748b;font-weight:700;text-transform:uppercase;">No. Antrean</span>
                    <span id="cfmNoAntrean" style="font-size:1.1rem;font-weight:900;color:#16a34a;background:#ecfdf5;padding:2px 10px;border-radius:6px;border:1px solid #a7f3d0;">#001</span>
                </div>
                <div style="font-size:0.95rem;font-weight:800;color:#0f172a;" id="cfmNamaPasien">Nama Pasien</div>
                <div style="font-size:0.8rem;color:#64748b;margin-top:3px;" id="cfmPoliTujuan">Poliklinik Tujuan</div>
            </div>

            <p style="font-size:0.85rem;color:#475569;margin:0 0 20px;line-height:1.45;">
                Pasien telah merespons panggilan suara dan siap diarahkan masuk ke ruang dokter?
            </p>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
                <button type="button" onclick="closeConfirmModal()" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;padding:8px 16px;border-radius:8px;font-size:0.82rem;font-weight:700;cursor:pointer;">
                    Nanti / Tetap Menunggu
                </button>
                <a id="btnCfmProceed" href="#" style="display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg, #16a34a, #15803d);color:#ffffff;padding:8px 18px;border-radius:8px;font-size:0.82rem;font-weight:800;text-decoration:none;box-shadow:0 3px 8px rgba(22,163,74,0.3);">
                    <i class="bi bi-check-lg"></i> Pasien Masuk Poli
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ===== MODAL CETAK TIKET ANTREAN ELEGAN ===== -->
<div id="modalPrintTicket" class="modal-overlay">
    <div class="modal-dialog" style="max-width:380px;">
        <div style="padding:20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-weight:800;color:#0f172a;font-size:0.95rem;display:flex;align-items:center;gap:7px;">
                <i class="bi bi-printer-fill" style="color:#16a34a;"></i> Cetak Struk Antrean
            </div>
            <button type="button" onclick="closeTicketModal()" style="border:none;background:none;color:#94a3b8;font-size:1.1rem;cursor:pointer;">&times;</button>
        </div>

        <div style="padding:22px;">
            <!-- Ticket Container -->
            <div id="printableTicket" class="thermal-ticket-card">
                <!-- Header Puskesmas -->
                <div style="font-weight:900;font-size:1.1rem;color:#065f46;letter-spacing:-0.02em;">
                    PUSKESMAS MAKASSAR
                </div>
                <div style="font-size:0.72rem;color:#64748b;margin-top:2px;">
                    Jl. Pelayanan Kesehatan No. 12, Kota Makassar
                </div>
                <div style="height:1px;background:#e2e8f0;margin:14px 0;"></div>

                <div style="font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.06em;">
                    NOMOR TIKET ANTREAN
                </div>

                <!-- Nomor Besar -->
                <div id="tktNo" style="font-size:3.2rem;font-weight:900;color:#15803d;line-height:1.1;margin:6px 0;letter-spacing:-0.03em;">
                    #001
                </div>

                <div id="tktPoli" style="display:inline-block;background:#ecfdf5;color:#047857;font-weight:800;font-size:0.85rem;padding:4px 14px;border-radius:999px;border:1px solid #a7f3d0;margin-bottom:14px;">
                    POLIKLINIK UMUM
                </div>

                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:0.76rem;text-align:left;line-height:1.5;margin-bottom:14px;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:3px;">
                        <span style="color:#64748b;">No. RM / Pasien:</span>
                        <strong id="tktRmNama" style="color:#0f172a;">RM-0001 (Budi)</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-bottom:3px;">
                        <span style="color:#64748b;">Dokter:</span>
                        <strong id="tktDokter" style="color:#0f172a;">dr. Dokter</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;">
                        <span style="color:#64748b;">Waktu Cetak:</span>
                        <span id="tktWaktu" style="color:#64748b;">02 Nov 2026, 08:30</span>
                    </div>
                </div>

                <div style="font-size:0.7rem;color:#94a3b8;font-style:italic;">
                    Silakan menunggu dengan tertib di ruang tunggu.<br>Nomor akan dipanggil melalui pengeras suara.
                </div>
            </div>
        </div>

        <div style="padding:16px 22px;background:#f8fafc;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
            <button type="button" onclick="closeTicketModal()" 
                style="background:#f1f5f9;color:#64748b;border:none;padding:9px 18px;border-radius:9px;font-size:0.84rem;font-weight:600;cursor:pointer;">
                Tutup
            </button>
            <button type="button" onclick="window.print()"
                style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 20px;border-radius:9px;font-size:0.84rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                <i class="bi bi-printer-fill"></i> Cetak Sekarang
            </button>
        </div>
    </div>
</div>

<!-- ===== JAVASCRIPT LOGIC ===== -->
<script>
const dataDokterPerPoli = <?= json_encode($dokterPerPoli, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// 1. TAMPILKAN DOKTER PER POLI
function tampilkanDokterPoli(idPoli) {
    const selDokter  = document.getElementById('selectDokterForm');
    const badgeCount = document.getElementById('badgeDokterCount');
    const cardInfo   = document.getElementById('infoDokterCard');
    const infoKosong = document.getElementById('infoDokterKosong');

    if (!selDokter) return;
    selDokter.innerHTML = '';
    if (cardInfo) cardInfo.style.display = 'none';
    if (infoKosong) infoKosong.style.display = 'none';

    if (!idPoli || idPoli === "" || idPoli === "0") {
        selDokter.innerHTML = '<option value="">-- Pilih Poli Terlebih Dahulu --</option>';
        if (badgeCount) badgeCount.style.display = 'none';
        return;
    }

    const key = String(idPoli);
    const listDokter = dataDokterPerPoli[key] || [];

    if (listDokter.length === 0) {
        selDokter.innerHTML = '<option value="0">-- Belum ada dokter di poli ini --</option>';
        if (badgeCount) badgeCount.style.display = 'none';
        if (infoKosong) infoKosong.style.display = 'block';
        return;
    }

    if (badgeCount) {
        badgeCount.textContent = listDokter.length + ' Dokter';
        badgeCount.style.display = 'inline-block';
    }

    const defOpt = document.createElement('option');
    defOpt.value = "";
    defOpt.textContent = `-- Pilih Dokter (${listDokter.length} Tersedia) --`;
    defOpt.selected = true;
    selDokter.appendChild(defOpt);

    listDokter.forEach((d) => {
        const opt = document.createElement('option');
        opt.value = d.id_dokter;
        opt.textContent = d.nama_dokter + ' (' + d.jadwal + ')';
        opt.setAttribute('data-nama', d.nama_dokter);
        opt.setAttribute('data-jadwal', d.jadwal);
        selDokter.appendChild(opt);
    });

    updateInfoDokter("");
}

function updateInfoDokter(idDokter) {
    const selDokter  = document.getElementById('selectDokterForm');
    const cardInfo   = document.getElementById('infoDokterCard');
    const infoNama   = document.getElementById('infoNamaDokter');
    const infoJadwal = document.getElementById('infoJadwalDokter');

    if (!selDokter || !cardInfo) return;

    if (!idDokter || idDokter === "" || idDokter === "0") {
        cardInfo.style.display = 'none';
        return;
    }

    const selectedOption = selDokter.options[selDokter.selectedIndex];
    if (selectedOption && selectedOption.getAttribute('data-nama')) {
        infoNama.textContent = selectedOption.getAttribute('data-nama');
        infoJadwal.textContent = selectedOption.getAttribute('data-jadwal');
        cardInfo.style.display = 'block';
    } else {
        cardInfo.style.display = 'none';
    }
}

function updateTicketPreview() {
    const selPasien = document.getElementById('selectPasien');
    const selPoli = document.getElementById('selectPoliTujuan');
    const prevText = document.getElementById('prevSummary');

    const pasienText = selPasien.options[selPasien.selectedIndex]?.getAttribute('data-nama');
    const rmText = selPasien.options[selPasien.selectedIndex]?.getAttribute('data-rm');
    const poliText = selPoli.options[selPoli.selectedIndex]?.text;

    if (pasienText && selPoli.value) {
        prevText.innerHTML = `Menerbitkan tiket untuk <strong>${pasienText}</strong> (${rmText}) &rarr; <span style="color:#16a34a;font-weight:800;">${poliText}</span>`;
    } else if (pasienText) {
        prevText.innerHTML = `Pasien terpilih: <strong>${pasienText}</strong> (${rmText}) &bull; Silakan pilih poliklinik tujuan`;
    } else {
        prevText.innerText = 'Pilih pasien dan poli tujuan untuk melihat pratinjau';
    }
}

function toggleFormAntrean() {
    const p = document.getElementById('formAntreanPanel');
    if (p) {
        p.style.display = (p.style.display === 'none' || p.style.display === '') ? 'block' : 'none';
        if (p.style.display === 'block') {
            p.scrollIntoView({behavior:'smooth', block:'start'});
        }
    }
}

// 2. LIVE SEARCH & STATUS FILTER
let activeStatusFilter = 'all';

function applyStatusFilter(el, status) {
    activeStatusFilter = status;
    document.querySelectorAll('.filter-chip-antrean').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    filterAntreanTable();
}

function clearSearchAntrean() {
    const input = document.getElementById('searchInputAntrean');
    input.value = '';
    filterAntreanTable();
}

function filterAntreanTable() {
    const input = document.getElementById('searchInputAntrean');
    const query = input.value.trim().toLowerCase();
    const clearBtn = document.getElementById('clearSearchBtnAntrean');
    if (clearBtn) clearBtn.style.display = query ? 'block' : 'none';

    const rows = document.querySelectorAll('.antrean-row');
    let visible = 0;

    rows.forEach(r => {
        const nama = r.getAttribute('data-nama') || '';
        const nik = r.getAttribute('data-nik') || '';
        const no = r.getAttribute('data-no') || '';
        const poli = r.getAttribute('data-poli') || '';
        const status = r.getAttribute('data-status') || '';

        const matchQuery = !query || nama.includes(query) || nik.includes(query) || no.includes(query) || poli.includes(query);
        const matchStatus = (activeStatusFilter === 'all') || (status === activeStatusFilter);

        if (matchQuery && matchStatus) {
            r.style.display = '';
            visible++;
        } else {
            r.style.display = 'none';
        }
    });

    const badge = document.getElementById('tableCountBadge');
    if (badge) badge.innerText = visible + ' Tiket';
}

// 3. PEMANGGILAN PASIEN KE LAYAR TV DISPLAY (TANPA AUDIO DI LAPTOP ADMIN)
let activeCallingBtn = null;

function panggilPasien(kodeTiket, namaPoli, namaPasien, idAntrean, btnElement, namaDokter, idPoli) {
    // Dukungan pemanggilan fleksibel via objek atau argumen
    if (typeof kodeTiket === 'object' && kodeTiket !== null) {
        const obj = kodeTiket;
        idPoli = obj.idPoli || obj.id_poli;
        namaPoli = obj.namaPoli || obj.nama_poli;
        namaPasien = obj.namaPasien || obj.nama_pasien;
        idAntrean = obj.idAntrean || obj.id_antrean;
        btnElement = obj.btnElement || obj.btn;
        namaDokter = obj.namaDokter || obj.nama_dokter;
        kodeTiket = obj.kodeTiket || obj.kode_tiket || obj.no_antrean;
    }

    if (btnElement) {
        activeCallingBtn = btnElement;
        btnElement.classList.add('is-calling');
        btnElement.innerHTML = '<i class="bi bi-broadcast"></i> Terkirim ke TV...';
    }

    // Deteksi jika argumen terbalik antara namaPoli dan namaPasien
    let cleanPoli = namaPoli;
    let cleanPasien = namaPasien;
    let pId = parseInt(idPoli, 10);

    if (!pId || isNaN(pId)) {
        const pStr = String(namaPoli || '').toLowerCase();
        if (pStr.includes('kia') || pStr.includes('ibu') || pStr.includes('anak')) pId = 3;
        else if (pStr.includes('gigi')) pId = 2;
        else if (pStr.includes('umum')) pId = 1;
        else {
            const pasStr = String(namaPasien || '').toLowerCase();
            if (pasStr.includes('kia') || pasStr.includes('ibu') || pasStr.includes('anak')) {
                pId = 3;
                cleanPoli = namaPasien;
                cleanPasien = namaPoli;
            } else if (pasStr.includes('gigi')) {
                pId = 2;
                cleanPoli = namaPasien;
                cleanPasien = namaPoli;
            }
        }
    }

    // Normalisasi Kode Tiket agar selalu memiliki prefix huruf yang benar (A, B, C)
    let cleanKode = String(kodeTiket || '').trim().replace(/[^a-zA-Z0-9]/g, '');
    let letterPrefix = cleanKode.match(/^[a-zA-Z]/) ? cleanKode.charAt(0).toUpperCase() : '';
    if (!letterPrefix) {
        if (pId === 3) letterPrefix = 'C';
        else if (pId === 2) letterPrefix = 'B';
        else letterPrefix = 'A';
    }
    const digits = cleanKode.replace(/\D/g, '') || '1';
    cleanKode = letterPrefix + digits.padStart(3, '0');

    const payload = {
        action: 'panggil',
        id_antrean: idAntrean,
        id_poli: pId || 1,
        kode_tiket: cleanKode,
        no_antrean: cleanKode,
        nama_pasien: cleanPasien,
        nama_poli: cleanPoli,
        nama_dokter: namaDokter || '',
        timestamp: Date.now()
    };

    // 1. BROADCAST VIA BROADCASTCHANNEL (Instant 0 ms across tabs)
    try {
        const bc = new BroadcastChannel('puskesmas_antrean_channel');
        bc.postMessage(payload);
    } catch(e) {}

    // 2. BROADCAST VIA LOCALSTORAGE (Hapus item dahulu agar storage event selalu terpicu)
    try {
        localStorage.removeItem('puskesmas_panggil_antrean');
        localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify(payload));
    } catch(e) {}

    // 3. UPDATE STATUS 'Diperiksa' & TIMESTAMP call_time KE DATABASE VIA API
    if (idAntrean) {
        fetch('../api/status_antrean.php?action=panggil&id_antrean=' + idAntrean)
            .then(r => r.json())
            .then(res => {
                showAdminToast(`Antrean ${cleanKode} (${cleanPasien}) dipanggil di Layar TV Antrean`);
                // Jika API mengembalikan data resmi terverifikasi, broadcast ulang untuk sinkronisasi mutlak
                if (res && res.kode_tiket) {
                    try {
                        const verifiedPayload = Object.assign({}, payload, {
                            kode_tiket: res.kode_tiket,
                            no_antrean: res.kode_tiket,
                            nama_poli: res.nama_poli || payload.nama_poli,
                            id_poli: res.id_poli || payload.id_poli
                        });
                        const bc = new BroadcastChannel('puskesmas_antrean_channel');
                        bc.postMessage(verifiedPayload);
                        localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify(verifiedPayload));
                    } catch(e2) {}
                }
            })
            .catch(e => console.log('Update status error:', e));
    }

    // Kembalikan status tombol setelah 2 detik
    setTimeout(() => {
        if (btnElement) {
            btnElement.classList.remove('is-calling');
            btnElement.innerHTML = '<i class="bi bi-megaphone-fill"></i> Panggil';
        }
    }, 2000);
}

// Toast Notifikasi Konfirmasi Pengiriman ke TV
function showAdminToast(msg) {
    let t = document.getElementById('adminCallToast');
    if (!t) {
        t = document.createElement('div');
        t.id = 'adminCallToast';
        t.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:9999;background:#064e3b;color:#ffffff;padding:12px 20px;border-radius:12px;font-size:0.86rem;font-weight:700;display:flex;align-items:center;gap:10px;box-shadow:0 8px 24px rgba(0,0,0,0.18);border:1px solid #34d399;transition:all 0.3s;opacity:0;transform:translateY(10px);';
        document.body.appendChild(t);
    }
    t.innerHTML = '<i class="bi bi-tv-fill" style="color:#facc15;font-size:1.15rem;"></i> ' + msg;
    t.style.opacity = '1';
    t.style.transform = 'translateY(0)';
    setTimeout(() => {
        t.style.opacity = '0';
        t.style.transform = 'translateY(10px)';
    }, 3500);
}

// Modal Konfirmasi Masuk Poli
function openConfirmModal(noAntrean, namaPasien, namaPoli, idAntrean) {
    document.getElementById('cfmNoAntrean').innerText = '#' + noAntrean;
    document.getElementById('cfmNamaPasien').innerText = namaPasien;
    document.getElementById('cfmPoliTujuan').innerText = 'Tujuan: ' + namaPoli;
    document.getElementById('btnCfmProceed').href = `antrean.php?id=${idAntrean}&status=Diperiksa`;

    document.getElementById('modalConfirmPoli').classList.add('active');
}

function closeConfirmModal() {
    document.getElementById('modalConfirmPoli').classList.remove('active');
}

// 4. MODAL PRINT TICKET
function showTicketModal(data) {
    if (!data) return;
    const nomor = data.kode_tiket || data.no_antrean;
    document.getElementById('tktNo').innerText = nomor ? (String(nomor).startsWith('#') ? nomor : '#' + nomor) : '#---';
    document.getElementById('tktPoli').innerText = (data.nama_poli || '').toUpperCase();
    document.getElementById('tktRmNama').innerText = data.no_rm + ' (' + data.nama_pasien + ')';
    document.getElementById('tktDokter').innerText = data.nama_dokter || 'Dokter Pemeriksa';
    document.getElementById('tktWaktu').innerText = (data.tanggal || '') + ', ' + (data.jam || '');

    document.getElementById('modalPrintTicket').classList.add('active');
}

function closeTicketModal() {
    document.getElementById('modalPrintTicket').classList.remove('active');
}

// 5. AUTO REFRESH TIMER
let refreshInterval = null;
let secondsLeft = 15;

function toggleAutoRefresh(enable) {
    clearInterval(refreshInterval);
    const cd = document.getElementById('countdownTimer');
    if (enable) {
        secondsLeft = 15;
        if (cd) cd.innerText = secondsLeft;
        refreshInterval = setInterval(() => {
            secondsLeft--;
            if (cd) cd.innerText = secondsLeft;
            if (secondsLeft <= 0) {
                location.reload();
            }
        }, 1000);
        localStorage.setItem('antrean_auto_refresh', '1');
    } else {
        localStorage.setItem('antrean_auto_refresh', '0');
        if (cd) cd.innerText = '15';
    }
}

// Restore auto refresh preference
document.addEventListener('DOMContentLoaded', function() {
    if (localStorage.getItem('antrean_auto_refresh') === '1') {
        const chk = document.getElementById('autoRefreshToggle');
        if (chk) {
            chk.checked = true;
            toggleAutoRefresh(true);
        }
    }
});

// Close modal on escape or background click
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeTicketModal();
        closeConfirmModal();
    }
});
document.getElementById('modalPrintTicket')?.addEventListener('click', function(e) {
    if (e.target === this) closeTicketModal();
});
</script>

<?php include '../includes/admin_footer.php'; ?>
