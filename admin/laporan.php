<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Laporan & Rekapitulasi Pelayanan';
$pageBreadcrumb = 'SIMPUS &rsaquo; Panel Administrator &rsaquo; Pusat Laporan & Rekap Medis';

// -------------------------------------------------------------
// PARAMETER FILTERING
// -------------------------------------------------------------
$search     = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterPoli = isset($_GET['id_poli']) && $_GET['id_poli'] !== '' ? (int)$_GET['id_poli'] : '';
$tglAwal    = isset($_GET['tgl_awal']) ? trim($_GET['tgl_awal']) : '';
$tglAkhir   = isset($_GET['tgl_akhir']) ? trim($_GET['tgl_akhir']) : '';
$bulan      = isset($_GET['bulan']) ? (int)$_GET['bulan'] : (int)date('m');
$tahun      = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');
$activeTab  = isset($_GET['tab']) ? trim($_GET['tab']) : 'poli';

// Jika rentang tanggal tidak diisi, gunakan awal & akhir bulan terpilih
if ($tglAwal === '' || $tglAkhir === '') {
    $tglAwal  = sprintf('%04d-%02d-01', $tahun, $bulan);
    $tglAkhir = date('Y-m-t', strtotime($tglAwal));
} else {
    // Sinkronkan bulan dan tahun berdasarkan tglAwal
    $bulan = (int)date('m', strtotime($tglAwal));
    $tahun = (int)date('Y', strtotime($tglAwal));
}

$namaBulan = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$namaBulanStr = $namaBulan[$bulan] ?? 'Bulan';

// -------------------------------------------------------------
// 1. DATA POLI & DAFTAR FILTER POLIKLINIK
// -------------------------------------------------------------
$daftarPoli = $pdo->query("SELECT id_poli, nama_poli FROM poli ORDER BY nama_poli ASC")->fetchAll(PDO::FETCH_ASSOC);

// -------------------------------------------------------------
// 2. QUERY REKAPITULASI KUNJUNGAN PER POLIKLINIK
// -------------------------------------------------------------
$wherePoli = ["a.tanggal BETWEEN ? AND ?"];
$paramsPoli = [$tglAwal, $tglAkhir];
if ($filterPoli !== '') {
    $wherePoli[] = "a.id_poli = ?";
    $paramsPoli[] = $filterPoli;
}
$sqlWherePoli = implode(" AND ", $wherePoli);

$stmtPoli = $pdo->prepare("
    SELECT pol.id_poli, pol.nama_poli,
           COUNT(a.id_antrean) AS total_kunjungan,
           SUM(CASE WHEN a.status='Selesai' THEN 1 ELSE 0 END) AS selesai,
           SUM(CASE WHEN a.status='Batal'   THEN 1 ELSE 0 END) AS batal,
           SUM(CASE WHEN a.status IN ('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil') THEN 1 ELSE 0 END) AS proses
    FROM antrean a
    JOIN poli pol ON a.id_poli = pol.id_poli
    WHERE $sqlWherePoli
    GROUP BY pol.id_poli, pol.nama_poli
    ORDER BY total_kunjungan DESC
");
$stmtPoli->execute($paramsPoli);
$laporanPoli = $stmtPoli->fetchAll(PDO::FETCH_ASSOC);

$totalSemua   = (int)array_sum(array_column($laporanPoli, 'total_kunjungan'));
$totalSelesai = (int)array_sum(array_column($laporanPoli, 'selesai'));
$totalBatal   = (int)array_sum(array_column($laporanPoli, 'batal'));
$totalProses  = (int)array_sum(array_column($laporanPoli, 'proses'));
$rateSelesai  = $totalSemua > 0 ? round(($totalSelesai / $totalSemua) * 100, 1) : 100;

// -------------------------------------------------------------
// 3. TREN KUNJUNGAN HARIAN (UNTUK CHART.JS)
// -------------------------------------------------------------
$stmtHarian = $pdo->prepare("
    SELECT a.tanggal, COUNT(*) AS total
    FROM antrean a
    WHERE $sqlWherePoli
    GROUP BY a.tanggal
    ORDER BY a.tanggal ASC
");
$stmtHarian->execute($paramsPoli);
$rawHarian = $stmtHarian->fetchAll(PDO::FETCH_KEY_PAIR);

// Bentuk deret tanggal berurutan dalam rentang
$labelsHari = [];
$dataHari = [];
$periodStart = new DateTime($tglAwal);
$periodEnd   = new DateTime($tglAkhir);
$periodEnd->modify('+1 day'); // inclusive
$interval = new DateInterval('P1D');
$dateRange = new DatePeriod($periodStart, $interval, $periodEnd);

foreach ($dateRange as $dt) {
    $ymd = $dt->format('Y-m-d');
    $labelsHari[] = $dt->format('d M');
    $dataHari[]   = isset($rawHarian[$ymd]) ? (int)$rawHarian[$ymd] : 0;
}

// -------------------------------------------------------------
// 4. TOP 10 DIAGNOSIS PENYAKIT (MORBIDITAS ICD-10)
// -------------------------------------------------------------
$stmtDiag = $pdo->prepare("
    SELECT rm.diagnosis, COUNT(*) AS total
    FROM rekam_medis rm
    WHERE DATE(rm.tanggal) BETWEEN ? AND ?
      AND rm.diagnosis IS NOT NULL 
      AND TRIM(rm.diagnosis) != ''
    GROUP BY rm.diagnosis
    ORDER BY total DESC
    LIMIT 10
");
$stmtDiag->execute([$tglAwal, $tglAkhir]);
$topDiagnosa = $stmtDiag->fetchAll(PDO::FETCH_ASSOC);
$totalKasusDiag = (int)array_sum(array_column($topDiagnosa, 'total'));

// -------------------------------------------------------------
// 5. QUERY DAFTAR RINCIAN KUNJUNGAN PASIEN (LOG DETAIL)
// -------------------------------------------------------------
$whereLog = ["a.tanggal BETWEEN ? AND ?"];
$paramsLog = [$tglAwal, $tglAkhir];

if ($filterPoli !== '') {
    $whereLog[] = "a.id_poli = ?";
    $paramsLog[] = $filterPoli;
}
if ($search !== '') {
    $whereLog[] = "(p.nama LIKE ? OR p.nik LIKE ? OR pol.nama_poli LIKE ? OR rm.diagnosis LIKE ?)";
    $like = "%$search%";
    $paramsLog[] = $like;
    $paramsLog[] = $like;
    $paramsLog[] = $like;
    $paramsLog[] = $like;
}
$sqlWhereLog = implode(" AND ", $whereLog);

$stmtLog = $pdo->prepare("
    SELECT a.id_antrean, a.no_antrean AS nomor_antrean, a.tanggal, a.status, a.created_at,
           p.id_pasien, p.nama AS nama_pasien, p.nik, p.jenis_kelamin, p.tanggal_lahir,
           pol.nama_poli,
           (SELECT d.nama_dokter FROM dokter d WHERE d.id_poli = a.id_poli LIMIT 1) AS nama_dokter,
           (SELECT rm.diagnosis FROM rekam_medis rm WHERE rm.id_pasien = p.id_pasien AND DATE(rm.tanggal) = a.tanggal ORDER BY rm.id_rm DESC LIMIT 1) AS diagnosis,
           (SELECT rm.keluhan FROM rekam_medis rm WHERE rm.id_pasien = p.id_pasien AND DATE(rm.tanggal) = a.tanggal ORDER BY rm.id_rm DESC LIMIT 1) AS keluhan,
           (SELECT rm.id_rm FROM rekam_medis rm WHERE rm.id_pasien = p.id_pasien AND DATE(rm.tanggal) = a.tanggal ORDER BY rm.id_rm DESC LIMIT 1) AS id_rm
    FROM antrean a
    JOIN pasien p ON a.id_pasien = p.id_pasien
    JOIN poli pol ON a.id_poli = pol.id_poli
    WHERE $sqlWhereLog
    ORDER BY a.tanggal DESC, a.no_antrean ASC
    LIMIT 100
");
$stmtLog->execute($paramsLog);
$logKunjungan = $stmtLog->fetchAll(PDO::FETCH_ASSOC);

// -------------------------------------------------------------
// 6. QUERY REKAP RESEP & FARMASI (UNTUK TAB RESEP & OBAT)
// -------------------------------------------------------------
$stmtResepStats = $pdo->prepare("
    SELECT 
        COUNT(dr.id_detail) AS total_resep_item,
        SUM(CASE WHEN dr.status = 'Diberikan' THEN 1 ELSE 0 END) AS resep_diberikan,
        SUM(CASE WHEN dr.status = 'Diproses' THEN 1 ELSE 0 END) AS resep_diproses,
        SUM(CASE WHEN dr.status = 'Menunggu' THEN 1 ELSE 0 END) AS resep_menunggu,
        SUM(CASE WHEN dr.jenis_resep = 'racikan' THEN 1 ELSE 0 END) AS total_racikan,
        SUM(CASE WHEN dr.jenis_resep = 'non_racikan' THEN 1 ELSE 0 END) AS total_non_racikan
    FROM detail_resep dr
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
");
$stmtResepStats->execute([$tglAwal, $tglAkhir]);
$statResep = $stmtResepStats->fetch(PDO::FETCH_ASSOC) ?: [
    'total_resep_item' => 0, 'resep_diberikan' => 0, 'resep_diproses' => 0, 
    'resep_menunggu' => 0, 'total_racikan' => 0, 'total_non_racikan' => 0
];

// Top 10 Obat Terbanyak Diresepkan
$stmtTopObat = $pdo->prepare("
    SELECT o.id_obat, o.nama_obat, o.kategori, o.satuan, o.stok,
           SUM(dr.jumlah) AS total_keluar,
           COUNT(dr.id_detail) AS total_kali_resep
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
    GROUP BY o.id_obat, o.nama_obat, o.kategori, o.satuan, o.stok
    ORDER BY total_keluar DESC
    LIMIT 10
");
$stmtTopObat->execute([$tglAwal, $tglAkhir]);
$topObat = $stmtTopObat->fetchAll(PDO::FETCH_ASSOC);
$totalItemObatKeluar = (int)array_sum(array_column($topObat, 'total_keluar'));

// Log Detail Resep Terkini
$stmtLogResep = $pdo->prepare("
    SELECT dr.id_detail, dr.jumlah, dr.aturan_pakai, dr.dosis, dr.jenis_resep, dr.status AS status_resep, dr.created_at,
           o.nama_obat, o.satuan, o.kategori,
           p.nama AS nama_pasien, p.nik,
           d.nama_dokter, pol.nama_poli,
           rm.diagnosis
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli pol ON d.id_poli = pol.id_poli
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
    ORDER BY dr.created_at DESC
    LIMIT 50
");
$stmtLogResep->execute([$tglAwal, $tglAkhir]);
$logResep = $stmtLogResep->fetchAll(PDO::FETCH_ASSOC);

$hasFilter = ($search !== '' || $filterPoli !== '' || isset($_GET['tgl_awal']) || isset($_GET['bulan']));

include '../includes/admin_header.php';
?>

<style>
/* ══════════════════════════════════════════════════════════
   HERO COMMAND BANNER (FOREST GREEN & GOLD)
══════════════════════════════════════════════════════════ */
.hero-forest-banner {
    background: linear-gradient(135deg, #032e23 0%, #064e3b 50%, #02241b 100%);
    border-radius: 24px;
    padding: 26px 32px;
    color: #ffffff;
    margin-bottom: 24px;
    border: 1.5px solid rgba(223, 159, 26, 0.35);
    box-shadow: 0 12px 30px -8px rgba(6, 59, 44, 0.35);
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.hero-forest-banner::before {
    content: '';
    position: absolute;
    top: -40px; right: -40px;
    width: 200px; height: 200px;
    border-radius: 50%;
    border: 40px solid rgba(255, 255, 255, 0.04);
    pointer-events: none;
}
.hero-forest-banner::after {
    content: '';
    position: absolute;
    bottom: -50px; right: 140px;
    width: 170px; height: 170px;
    border-radius: 50%;
    border: 32px solid rgba(223, 159, 26, 0.08);
    pointer-events: none;
}
.hero-badge-tag {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(223, 159, 26, 0.45);
    padding: 4px 14px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 800;
    color: #fef08a;
    letter-spacing: 0.05em;
    margin-bottom: 8px;
}
.hero-title-text {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 1.65rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: #ffffff;
    line-height: 1.25;
    margin-bottom: 6px;
}
.hero-desc-text {
    font-size: 0.85rem;
    color: #d1fae5;
    max-width: 680px;
    line-height: 1.5;
    margin: 0;
}

/* ══════════════════════════════════════════════════════════
   4 KPI STATS CARDS (1:1 DENGAN TAMPILAN RESEP & APOTEK)
══════════════════════════════════════════════════════════ */
.kpi-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}
@media (max-width: 1024px) {
    .kpi-stat-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .kpi-stat-grid { grid-template-columns: 1fr; }
}

.kpi-stat-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #e5e7eb;
    padding: 20px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
    position: relative;
    overflow: hidden;
}
.kpi-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(6, 78, 59, 0.08);
    border-color: #df9f1a;
}
.kpi-stat-label {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #64748b;
    margin-bottom: 4px;
}
.kpi-stat-num {
    font-size: 1.85rem;
    font-weight: 900;
    color: #0f172a;
    line-height: 1.15;
    font-family: 'Plus Jakarta Sans', sans-serif;
}
.kpi-stat-sub {
    font-size: 0.75rem;
    color: #64748b;
    font-weight: 600;
    margin-top: 4px;
}
.kpi-stat-icon {
    width: 52px; height: 52px;
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.kpi-stat-icon.green  { background: #ecfdf5; color: #16a34a; border: 1px solid #bbf7d0; }
.kpi-stat-icon.blue   { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
.kpi-stat-icon.amber  { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
.kpi-stat-icon.rose   { background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; }

/* ══════════════════════════════════════════════════════════
   FILTER & PENCARIAN CARD
══════════════════════════════════════════════════════════ */
.filter-panel-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #e5e7eb;
    padding: 20px 24px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
    margin-bottom: 24px;
}
.filter-panel-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 1px solid #f1f5f9;
}
.filter-icon-box {
    width: 38px; height: 38px;
    border-radius: 10px;
    background: #ecfdf5;
    color: #16a34a;
    border: 1px solid #bbf7d0;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.filter-input-label {
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #475569;
    margin-bottom: 6px;
    display: block;
}
.filter-control {
    width: 100%;
    padding: 9px 14px;
    border-radius: 12px;
    border: 1.5px solid #e2e8f0;
    background: #f8fafc;
    font-size: 0.82rem;
    font-weight: 600;
    color: #1e293b;
    outline: none;
    transition: all 0.2s;
}
.filter-control:focus {
    border-color: #16a34a;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.quick-chip-link {
    padding: 5px 14px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    background: #f1f5f9;
    color: #475569;
    text-decoration: none;
    transition: all 0.2s;
    border: 1px solid #e2e8f0;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.quick-chip-link:hover, .quick-chip-link.active {
    background: #ecfdf5;
    color: #065f46;
    border-color: #a7f3d0;
}

/* ══════════════════════════════════════════════════════════
   TAB NAVIGATION (PILL SWITCHER)
══════════════════════════════════════════════════════════ */
.tab-pills-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #f1f5f9;
    padding: 6px;
    border-radius: 16px;
    margin-bottom: 22px;
    overflow-x: auto;
    border: 1px solid #e2e8f0;
}
.tab-pill-btn {
    padding: 9px 18px;
    border-radius: 12px;
    font-size: 0.78rem;
    font-weight: 800;
    color: #475569;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    white-space: nowrap;
    border: none;
    background: transparent;
    cursor: pointer;
}
.tab-pill-btn.active {
    background: #ffffff;
    color: #064e3b;
    box-shadow: 0 4px 12px rgba(6, 78, 59, 0.08);
    border: 1px solid #cbd5e1;
}

/* ══════════════════════════════════════════════════════════
   WHITE CONTENT CONTAINER & TABLE STYLING
══════════════════════════════════════════════════════════ */
.white-box-container {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #e5e7eb;
    box-shadow: 0 4px 18px rgba(6, 59, 44, 0.03);
    padding: 22px 24px;
    margin-bottom: 24px;
}
.custom-report-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.82rem;
}
.custom-report-table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 800;
    font-size: 0.7rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    padding: 12px 18px;
    border-bottom: 1.5px solid #e2e8f0;
    white-space: nowrap;
}
.custom-report-table td {
    padding: 14px 18px;
    border-bottom: 1px solid #f1f5f9;
    color: #1e293b;
    vertical-align: middle;
}
.custom-report-table tbody tr:hover td {
    background: #fbfdfc;
}
.custom-report-table tfoot td {
    background: #f8fafc;
    border-top: 2px solid #cbd5e1;
    font-weight: 800;
    color: #04241b;
    padding: 14px 18px;
}

/* Badges & Chips */
.badge-status-selesai {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: #ecfdf5;
    color: #15803d;
    border: 1px solid #bbf7d0;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
}
.badge-status-proses {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
}
.badge-status-batal {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: #fff1f2;
    color: #be123c;
    border: 1px solid #fecdd3;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 800;
}
.badge-poli-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 8px;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 700;
    border: 1px solid #e2e8f0;
}
</style>

<!-- ══════════════════════════════════════════════════════════
     1. HERO COMMAND BANNER (FOREST GREEN & GOLD)
══════════════════════════════════════════════════════════ -->
<div class="hero-forest-banner">
    <div>
        <div class="hero-badge-tag">
            <i class="bi bi-file-earmark-bar-graph-fill text-amber-400"></i>
            <span>SIMPUS MAKASSAR &bull; PUSAT LAPORAN &amp; REKAPITULASI RESMI</span>
        </div>
        <h1 class="hero-title-text">
            Laporan Pelayanan &amp; Kunjungan Pasien
        </h1>
        <p class="hero-desc-text">
            Dokumentasi rekapitulasi data kunjungan per poliklinik, 10 besar morbiditas penyakit (ICD-10), log rincian pasien, serta distribusi obat dan e-resep farmasi Puskesmas Makassar.
        </p>
        <div class="flex items-center gap-3 pt-3 text-xs text-emerald-200 font-bold flex-wrap">
            <span class="flex items-center gap-1.5"><i class="bi bi-calendar-range-fill text-amber-400"></i> Periode: <?= date('d M Y', strtotime($tglAwal)) ?> &mdash; <?= date('d M Y', strtotime($tglAkhir)) ?></span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-hospital-fill text-amber-400"></i> <?= count($laporanPoli) ?> Poliklinik Terdata</span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-shield-check text-emerald-400"></i> Database Terverifikasi Realtime</span>
        </div>
    </div>
    <div class="flex items-center gap-3 flex-shrink-0">
        <a href="cetak_laporan.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn-gold-action" title="Buka Format Cetak Stempel & Tanda Tangan Resmi">
            <i class="bi bi-printer-fill"></i>
            <span>Cetak Rekap Resmi (PDF)</span>
        </a>
        <a href="laporan.php" class="btn-outline-glass" title="Muat Ulang Halaman">
            <i class="bi bi-arrow-clockwise"></i>
            <span>Reset Filter</span>
        </a>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     2. 4 KARTU METRIK EKSEKUTIF (KPI CARDS)
══════════════════════════════════════════════════════════ -->
<div class="kpi-stat-grid">
    <!-- Card 1: Total Kunjungan -->
    <div class="kpi-stat-card">
        <div>
            <div class="kpi-stat-label">Total Kunjungan</div>
            <div class="kpi-stat-num"><?= number_format($totalSemua) ?></div>
            <div class="kpi-stat-sub">Akumulasi seluruh poliklinik</div>
        </div>
        <div class="kpi-stat-icon green">
            <i class="bi bi-people-fill"></i>
        </div>
    </div>

    <!-- Card 2: Selesai Diperiksa -->
    <div class="kpi-stat-card">
        <div>
            <div class="kpi-stat-label">Pelayanan Selesai</div>
            <div class="kpi-stat-num"><?= number_format($totalSelesai) ?></div>
            <div class="kpi-stat-sub"><strong class="text-emerald-700"><?= $rateSelesai ?>%</strong> tuntas dilayani</div>
        </div>
        <div class="kpi-stat-icon blue">
            <i class="bi bi-check2-circle"></i>
        </div>
    </div>

    <!-- Card 3: Sedang Diproses -->
    <div class="kpi-stat-card">
        <div>
            <div class="kpi-stat-label">Sedang Diproses</div>
            <div class="kpi-stat-num"><?= number_format($totalProses) ?></div>
            <div class="kpi-stat-sub">Menunggu / Sedang Diperiksa</div>
        </div>
        <div class="kpi-stat-icon amber">
            <i class="bi bi-hourglass-split"></i>
        </div>
    </div>

    <!-- Card 4: Dibatalkan / Batal -->
    <div class="kpi-stat-card">
        <div>
            <div class="kpi-stat-label">Batal / Tidak Hadir</div>
            <div class="kpi-stat-num"><?= number_format($totalBatal) ?></div>
            <div class="kpi-stat-sub">Tiket antrean dibatalkan</div>
        </div>
        <div class="kpi-stat-icon rose">
            <i class="bi bi-x-circle-fill"></i>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     3. FILTER & PARAMETER PENCARIAN
══════════════════════════════════════════════════════════ -->
<div class="filter-panel-card">
    <div class="filter-panel-header">
        <div class="filter-icon-box">
            <i class="bi bi-funnel-fill"></i>
        </div>
        <div>
            <h4 class="text-sm font-extrabold text-slate-800 m-0">Filter &amp; Parameter Laporan</h4>
            <p class="text-xs text-slate-400 m-0">Saring data laporan berdasarkan periode tanggal, poliklinik tujuan, dan kata kunci pasien</p>
        </div>
    </div>

    <form method="GET" action="laporan.php" class="space-y-4">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Input 1: Search -->
            <div>
                <label class="filter-input-label">Cari Pasien / NIK / Diagnosa</label>
                <div class="relative">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                           placeholder="Ketik nama, NIK, atau keluhan..." 
                           class="filter-control pl-9">
                </div>
            </div>

            <!-- Input 2: Dropdown Poli -->
            <div>
                <label class="filter-input-label">Poliklinik Tujuan</label>
                <select name="id_poli" class="filter-control cursor-pointer">
                    <option value="">Semua Poliklinik</option>
                    <?php foreach ($daftarPoli as $p): ?>
                    <option value="<?= $p['id_poli'] ?>" <?= $filterPoli == $p['id_poli'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['nama_poli']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Input 3: Dari Tanggal -->
            <div>
                <label class="filter-input-label">Dari Tanggal</label>
                <input type="date" name="tgl_awal" value="<?= htmlspecialchars($tglAwal) ?>" class="filter-control cursor-pointer">
            </div>

            <!-- Input 4: Sampai Tanggal -->
            <div>
                <label class="filter-input-label">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" value="<?= htmlspecialchars($tglAkhir) ?>" class="filter-control cursor-pointer">
            </div>
        </div>

        <!-- Toolbar Cepat Bawah Filter -->
        <div class="pt-3 border-t border-slate-100 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2 flex-wrap text-xs">
                <span class="text-slate-400 font-bold">Filter Cepat:</span>
                <a href="laporan.php?tgl_awal=<?= date('Y-m-d') ?>&tgl_akhir=<?= date('Y-m-d') ?>&tab=<?= $activeTab ?>" class="quick-chip-link <?= ($tglAwal === date('Y-m-d') && $tglAkhir === date('Y-m-d')) ? 'active' : '' ?>">
                    <i class="bi bi-brightness-high"></i> Hari Ini
                </a>
                <a href="laporan.php?tgl_awal=<?= date('Y-m-d', strtotime('-6 days')) ?>&tgl_akhir=<?= date('Y-m-d') ?>&tab=<?= $activeTab ?>" class="quick-chip-link <?= ($tglAwal === date('Y-m-d', strtotime('-6 days')) && $tglAkhir === date('Y-m-d')) ? 'active' : '' ?>">
                    <i class="bi bi-clock-history"></i> 7 Hari Terakhir
                </a>
                <a href="laporan.php?tgl_awal=<?= date('Y-m-01') ?>&tgl_akhir=<?= date('Y-m-t') ?>&tab=<?= $activeTab ?>" class="quick-chip-link <?= ($tglAwal === date('Y-m-01') && $tglAkhir === date('Y-m-t')) ? 'active' : '' ?>">
                    <i class="bi bi-calendar3"></i> Bulan Ini (<?= $namaBulan[(int)date('m')] ?>)
                </a>
                <a href="laporan.php?tgl_awal=<?= date('Y-01-01') ?>&tgl_akhir=<?= date('Y-12-31') ?>&tab=<?= $activeTab ?>" class="quick-chip-link <?= ($tglAwal === date('Y-01-01') && $tglAkhir === date('Y-12-31')) ? 'active' : '' ?>">
                    <i class="bi bi-calendar-check"></i> Tahun Ini (<?= date('Y') ?>)
                </a>
            </div>

            <div class="flex items-center gap-2.5">
                <?php if ($hasFilter): ?>
                <a href="laporan.php?tab=<?= $activeTab ?>" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-500 hover:text-rose-600 hover:bg-slate-50 transition-all inline-flex items-center gap-1.5">
                    <i class="bi bi-x-circle"></i> Bersihkan
                </a>
                <?php endif; ?>
                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-800 hover:bg-emerald-900 text-white text-xs font-extrabold shadow-sm transition-all inline-flex items-center gap-2 cursor-pointer">
                    <i class="bi bi-search text-amber-400"></i>
                    <span>Terapkan Filter</span>
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ══════════════════════════════════════════════════════════
     4. TAB SWITCHER (INTERACTIVE PILLS)
══════════════════════════════════════════════════════════ -->
<div class="tab-pills-wrap">
    <a href="?tab=poli&tgl_awal=<?= $tglAwal ?>&tgl_akhir=<?= $tglAkhir ?>&id_poli=<?= $filterPoli ?>&search=<?= urlencode($search) ?>" 
       class="tab-pill-btn <?= $activeTab === 'poli' ? 'active' : '' ?>">
        <i class="bi bi-bar-chart-line-fill text-emerald-700"></i>
        <span>1. Rekap Poliklinik &amp; Tren Harian</span>
        <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 font-extrabold text-slate-600"><?= count($laporanPoli) ?> Poli</span>
    </a>

    <a href="?tab=morbiditas&tgl_awal=<?= $tglAwal ?>&tgl_akhir=<?= $tglAkhir ?>&id_poli=<?= $filterPoli ?>&search=<?= urlencode($search) ?>" 
       class="tab-pill-btn <?= $activeTab === 'morbiditas' ? 'active' : '' ?>">
        <i class="bi bi-heart-pulse-fill text-rose-600"></i>
        <span>2. 10 Besar Morbiditas Penyakit (ICD-10)</span>
        <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 font-extrabold text-slate-600"><?= count($topDiagnosa) ?> Top</span>
    </a>

    <a href="?tab=log&tgl_awal=<?= $tglAwal ?>&tgl_akhir=<?= $tglAkhir ?>&id_poli=<?= $filterPoli ?>&search=<?= urlencode($search) ?>" 
       class="tab-pill-btn <?= $activeTab === 'log' ? 'active' : '' ?>">
        <i class="bi bi-journal-text text-amber-600"></i>
        <span>3. Rincian Log Kunjungan Pasien</span>
        <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 font-extrabold text-slate-600"><?= count($logKunjungan) ?> Data</span>
    </a>

    <a href="?tab=farmasi&tgl_awal=<?= $tglAwal ?>&tgl_akhir=<?= $tglAkhir ?>&id_poli=<?= $filterPoli ?>&search=<?= urlencode($search) ?>" 
       class="tab-pill-btn <?= $activeTab === 'farmasi' ? 'active' : '' ?>">
        <i class="bi bi-capsule-pill text-teal-600"></i>
        <span>4. Rekap E-Resep &amp; Distribusi Obat</span>
        <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 font-extrabold text-slate-600"><?= (int)$statResep['total_resep_item'] ?> Resep</span>
    </a>
</div>

<!-- ══════════════════════════════════════════════════════════
     5. KONTEN TAB 1: REKAP POLIKLINIK & GRAFIK TREN HARIAN
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'poli'): ?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    <!-- Chart Tren Kunjungan Harian (2 Kolom Desktop) -->
    <div class="xl:col-span-2 white-box-container">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Grafik Distribusi Kunjungan Harian</h3>
                    <p class="text-xs text-slate-400">Periode: <?= date('d M Y', strtotime($tglAwal)) ?> s/d <?= date('d M Y', strtotime($tglAkhir)) ?></p>
                </div>
            </div>
            <span class="text-xs font-extrabold text-emerald-800 bg-emerald-50 px-3 py-1 rounded-full border border-emerald-200">
                <?= number_format($totalSemua) ?> Total Pasien
            </span>
        </div>
        <div style="height: 310px; position: relative;">
            <canvas id="chartHarian"></canvas>
        </div>
    </div>

    <!-- Tabel Kunjungan Per Poli (1 Kolom Desktop) -->
    <div class="white-box-container flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center font-bold">
                        <i class="bi bi-hospital-fill"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Kunjungan Per Poli</h3>
                        <p class="text-xs text-slate-400">Volume dari tertinggi ke terendah</p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="custom-report-table">
                    <thead>
                        <tr>
                            <th>Poliklinik</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Selesai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($laporanPoli as $lp): 
                            $pctPoli = $totalSemua > 0 ? round(($lp['total_kunjungan'] / $totalSemua) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td>
                                <div class="font-extrabold text-slate-900"><?= htmlspecialchars($lp['nama_poli']) ?></div>
                                <div class="w-full bg-slate-100 h-1.5 rounded-full mt-1.5 overflow-hidden">
                                    <div class="bg-emerald-700 h-full rounded-full" style="width: <?= $pctPoli ?>%;"></div>
                                </div>
                                <div class="text-[10px] text-slate-400 font-bold mt-1"><?= $pctPoli ?>% dari seluruh antrean</div>
                            </td>
                            <td class="text-right font-black text-emerald-800 text-sm">
                                <?= number_format($lp['total_kunjungan']) ?>
                            </td>
                            <td class="text-right font-bold text-emerald-600 text-xs">
                                <?= number_format($lp['selesai']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($laporanPoli)): ?>
                        <tr>
                            <td colspan="3" class="text-center py-8 text-slate-400 text-xs">
                                Tidak ada data kunjungan pada periode filter ini.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>TOTAL KESELURUHAN</td>
                            <td class="text-right text-emerald-950 text-sm"><?= number_format($totalSemua) ?></td>
                            <td class="text-right text-emerald-700 text-xs"><?= number_format($totalSelesai) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="pt-4 mt-4 border-t border-slate-100 flex items-center justify-between">
            <span class="text-xs text-slate-500 font-medium">Format cetak stempel resmi</span>
            <a href="cetak_laporan.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="text-xs font-black text-amber-700 hover:text-amber-800 inline-flex items-center gap-1">
                <i class="bi bi-printer"></i> Buka Lembar Cetak &rarr;
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     6. KONTEN TAB 2: 10 BESAR MORBIDITAS PENYAKIT (ICD-10)
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'morbiditas'): ?>
<div class="white-box-container">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 flex-wrap gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center font-bold text-lg">
                <i class="bi bi-activity"></i>
            </div>
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">10 Besar Morbiditas Penyakit Pasien</h3>
                <p class="text-xs text-slate-400">Peringkat diagnosis klinis terdata di rekam medis periode <?= date('d M Y', strtotime($tglAwal)) ?> s/d <?= date('d M Y', strtotime($tglAkhir)) ?></p>
            </div>
        </div>
        <div class="text-xs font-bold text-slate-500">
            Total Kasus Diagnosa: <span class="text-rose-700 font-black"><?= number_format($totalKasusDiag) ?></span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="custom-report-table">
            <thead>
                <tr>
                    <th style="width: 70px;" class="text-center">No</th>
                    <th>Nama Diagnosa Penyakit (ICD-10)</th>
                    <th class="text-center" style="width: 140px;">Jumlah Kasus</th>
                    <th style="width: 280px;">Proporsi Kasus</th>
                    <th class="text-center" style="width: 160px;">Tindakan Medis</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $rank = 1;
                foreach ($topDiagnosa as $td): 
                    $pctDiag = $totalKasusDiag > 0 ? round(($td['total'] / $totalKasusDiag) * 100, 1) : 0;
                ?>
                <tr>
                    <td class="text-center font-black text-slate-500">
                        <span class="w-7 h-7 rounded-full bg-slate-100 inline-flex items-center justify-center text-xs font-black <?= $rank <= 3 ? 'bg-amber-100 text-amber-900 border border-amber-300' : '' ?>">
                            #<?= $rank++ ?>
                        </span>
                    </td>
                    <td>
                        <div class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($td['diagnosis']) ?></div>
                        <div class="text-[11px] text-slate-400">Diagnosis Primer Pasien Puskesmas</div>
                    </td>
                    <td class="text-center font-black text-rose-700 text-base">
                        <?= number_format($td['total']) ?> <span class="text-xs text-slate-400 font-semibold">Pasien</span>
                    </td>
                    <td>
                        <div class="flex items-center justify-between text-xs font-bold text-slate-600 mb-1">
                            <span>Beban Morbiditas</span>
                            <span class="text-emerald-800"><?= $pctDiag ?>%</span>
                        </div>
                        <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                            <div class="bg-gradient-to-r from-emerald-600 to-amber-500 h-full rounded-full" style="width: <?= $pctDiag ?>%;"></div>
                        </div>
                    </td>
                    <td class="text-center">
                        <span class="badge-status-selesai">
                            <i class="bi bi-shield-check"></i> Terapi Terstandar
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($topDiagnosa)): ?>
                <tr>
                    <td colspan="5" class="text-center py-12 text-slate-400 text-xs">
                        <i class="bi bi-clipboard-x text-3xl block mb-2 text-slate-300"></i>
                        Belum ada data diagnosa rekam medis yang dicatat pada rentang tanggal ini.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     7. KONTEN TAB 3: RINCIAN LOG KUNJUNGAN PASIEN
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'log'): ?>
<div class="white-box-container">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 flex-wrap gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-lg">
                <i class="bi bi-journal-medical"></i>
            </div>
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Daftar Detail Transaksi Antrean &amp; Kunjungan</h3>
                <p class="text-xs text-slate-400">Log verifikasi rekam kunjungan pasien terdaftar pada sistem SIMPUS</p>
            </div>
        </div>
        <div class="text-xs font-bold text-slate-500">
            Menampilkan <span class="text-emerald-800 font-black"><?= count($logKunjungan) ?></span> data terakhir
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="custom-report-table">
            <thead>
                <tr>
                    <th>Waktu / Tanggal</th>
                    <th>No. Antrean</th>
                    <th>Identitas Pasien</th>
                    <th>Poliklinik &amp; Dokter</th>
                    <th>Keluhan &amp; Diagnosa</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logKunjungan as $row): 
                    $statusClass = 'badge-status-proses';
                    if ($row['status'] === 'Selesai') $statusClass = 'badge-status-selesai';
                    elseif ($row['status'] === 'Batal') $statusClass = 'badge-status-batal';
                ?>
                <tr>
                    <td>
                        <div class="font-extrabold text-slate-800"><?= date('d/m/Y', strtotime($row['tanggal'])) ?></div>
                        <div class="text-[11px] text-slate-400"><?= date('H:i', strtotime($row['created_at'])) ?> WITA</div>
                    </td>
                    <td>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 font-black text-xs border border-emerald-200">
                            #<?= str_pad($row['nomor_antrean'], 3, '0', STR_PAD_LEFT) ?>
                        </span>
                    </td>
                    <td>
                        <div class="font-extrabold text-slate-900"><?= htmlspecialchars($row['nama_pasien']) ?></div>
                        <div class="text-[11px] text-slate-400 font-medium">NIK: <?= htmlspecialchars($row['nik']) ?> &bull; <?= $row['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></div>
                    </td>
                    <td>
                        <div class="badge-poli-pill mb-1">
                            <i class="bi bi-hospital text-emerald-600"></i>
                            <?= htmlspecialchars($row['nama_poli']) ?>
                        </div>
                        <?php if (!empty($row['nama_dokter'])): ?>
                        <div class="text-[11px] text-slate-500 font-semibold flex items-center gap-1">
                            <i class="bi bi-person-badge"></i> <?= htmlspecialchars($row['nama_dokter']) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($row['diagnosis'])): ?>
                            <div class="font-bold text-slate-800 text-xs"><?= htmlspecialchars($row['diagnosis']) ?></div>
                            <div class="text-[11px] text-slate-400 truncate max-w-xs"><?= htmlspecialchars($row['keluhan']) ?></div>
                        <?php else: ?>
                            <span class="text-slate-400 text-xs italic">Belum ada input rekam medis</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <span class="<?= $statusClass ?>">
                            <?php if ($row['status'] === 'Selesai'): ?>
                                <i class="bi bi-check-circle-fill"></i>
                            <?php elseif ($row['status'] === 'Batal'): ?>
                                <i class="bi bi-x-circle-fill"></i>
                            <?php else: ?>
                                <i class="bi bi-hourglass-split"></i>
                            <?php endif; ?>
                            <?= htmlspecialchars($row['status']) ?>
                        </span>
                    </td>
                    <td class="text-center">
                        <a href="antrean.php?filter_poli=<?= $row['nama_poli'] ?>" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-800 text-xs font-bold transition-all inline-flex items-center gap-1 border border-slate-200" title="Buka Detail Antrean">
                            <i class="bi bi-arrow-up-right-square"></i> Detail
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($logKunjungan)): ?>
                <tr>
                    <td colspan="7" class="text-center py-12 text-slate-400 text-xs">
                        <i class="bi bi-inbox text-3xl block mb-2 text-slate-300"></i>
                        Tidak ada catatan log kunjungan pasien yang sesuai dengan filter pencarian.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     8. KONTEN TAB 4: REKAP E-RESEP & DISTRIBUSI OBAT FARMASI
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'farmasi'): ?>
<!-- Sub KPI Farmasi -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[10px] font-black uppercase text-slate-400 tracking-wider">Total Item Resep</div>
            <div class="text-2xl font-black text-slate-900 mt-1"><?= number_format($statResep['total_resep_item']) ?></div>
            <div class="text-xs text-slate-500 font-semibold mt-0.5">Resep dikeluarkan dokter</div>
        </div>
        <div class="w-11 h-11 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center text-xl font-bold border border-teal-200">
            <i class="bi bi-receipt"></i>
        </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[10px] font-black uppercase text-slate-400 tracking-wider">Selesai Diserahkan</div>
            <div class="text-2xl font-black text-emerald-700 mt-1"><?= number_format($statResep['resep_diberikan']) ?></div>
            <div class="text-xs text-emerald-600 font-semibold mt-0.5">Obat telah diterima pasien</div>
        </div>
        <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-xl font-bold border border-emerald-200">
            <i class="bi bi-check2-all"></i>
        </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[10px] font-black uppercase text-slate-400 tracking-wider">Dalam Proses Apotek</div>
            <div class="text-2xl font-black text-amber-700 mt-1"><?= number_format($statResep['resep_diproses'] + $statResep['resep_menunggu']) ?></div>
            <div class="text-xs text-amber-600 font-semibold mt-0.5">Menunggu / Sedang diracik</div>
        </div>
        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center text-xl font-bold border border-amber-200">
            <i class="bi bi-hourglass-top"></i>
        </div>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[10px] font-black uppercase text-slate-400 tracking-wider">Jenis Pembuatan</div>
            <div class="text-sm font-black text-slate-900 mt-1">
                <span class="text-teal-700"><?= number_format($statResep['total_non_racikan']) ?></span> Reguler &bull; 
                <span class="text-purple-700"><?= number_format($statResep['total_racikan']) ?></span> Racikan
            </div>
            <div class="text-xs text-slate-500 font-semibold mt-0.5">Formula sediaan obat</div>
        </div>
        <div class="w-11 h-11 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center text-xl font-bold border border-purple-200">
            <i class="bi bi-mortarboard"></i>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 mb-6">
    <!-- Kolom Kiri: Top 10 Obat Paling Banyak Diresepkan (5 Kolom) -->
    <div class="xl:col-span-5 white-box-container flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-teal-100 text-teal-800 flex items-center justify-center font-bold">
                        <i class="bi bi-capsule"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Top 10 Obat Diresepkan</h3>
                        <p class="text-xs text-slate-400">Distribusi obat keluar terbanyak di apotek</p>
                    </div>
                </div>
                <span class="text-xs font-bold text-teal-800 bg-teal-50 px-2.5 py-1 rounded-full border border-teal-200">
                    <?= number_format($totalItemObatKeluar) ?> Butir/Botol
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="custom-report-table">
                    <thead>
                        <tr>
                            <th>Obat &amp; Kategori</th>
                            <th class="text-right">Keluar</th>
                            <th class="text-right">Sisa Stok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topObat as $to): 
                            $pctObat = $totalItemObatKeluar > 0 ? round(($to['total_keluar'] / $totalItemObatKeluar) * 100, 1) : 0;
                            $stokColor = $to['stok'] > 20 ? 'text-emerald-700' : ($to['stok'] > 5 ? 'text-amber-700' : 'text-rose-700 font-black');
                        ?>
                        <tr>
                            <td>
                                <div class="font-bold text-slate-900"><?= htmlspecialchars($to['nama_obat']) ?></div>
                                <div class="text-[10px] text-slate-400 font-semibold"><?= htmlspecialchars($to['kategori'] ?? 'Lainnya') ?> &bull; <?= htmlspecialchars($to['satuan']) ?></div>
                                <div class="w-full bg-slate-100 h-1.5 rounded-full mt-1.5 overflow-hidden">
                                    <div class="bg-teal-600 h-full rounded-full" style="width: <?= $pctObat ?>%;"></div>
                                </div>
                            </td>
                            <td class="text-right font-black text-teal-800 text-sm">
                                <?= number_format($to['total_keluar']) ?>
                                <span class="text-[10px] font-semibold text-slate-400 block"><?= $to['total_kali_resep'] ?>x resep</span>
                            </td>
                            <td class="text-right text-xs font-bold <?= $stokColor ?>">
                                <?= number_format($to['stok']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($topObat)): ?>
                        <tr>
                            <td colspan="3" class="text-center py-8 text-slate-400 text-xs">
                                Belum ada transaksi resep obat pada rentang tanggal ini.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="pt-4 mt-4 border-t border-slate-100 flex items-center justify-between">
            <span class="text-xs text-slate-500 font-medium">Monitoring alur obat realtime</span>
            <a href="flow_obat.php" class="text-xs font-bold text-teal-800 hover:text-teal-900 inline-flex items-center gap-1">
                <i class="bi bi-diagram-3-fill"></i> Buka Papan Flow Obat &rarr;
            </a>
        </div>
    </div>

    <!-- Kolom Kanan: Log Detail E-Resep Terkini (7 Kolom) -->
    <div class="xl:col-span-7 white-box-container">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold">
                    <i class="bi bi-journal-medical"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Rincian Transaksi E-Resep Pasien</h3>
                    <p class="text-xs text-slate-400">Verifikasi penyerahan obat dokter &rarr; apoteker &rarr; pasien</p>
                </div>
            </div>
            <span class="text-xs text-slate-500 font-bold"><?= count($logResep) ?> Resep Terkini</span>
        </div>

        <div class="overflow-x-auto">
            <table class="custom-report-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pasien &amp; Dokter</th>
                        <th>Obat &amp; Aturan Pakai</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logResep as $lr): 
                        $badgeResep = 'badge-status-proses';
                        if ($lr['status_resep'] === 'Diberikan') $badgeResep = 'badge-status-selesai';
                        elseif ($lr['status_resep'] === 'Menunggu') $badgeResep = 'badge-status-batal';
                    ?>
                    <tr>
                        <td class="whitespace-nowrap">
                            <div class="font-bold text-slate-800 text-xs"><?= date('d/m/Y', strtotime($lr['created_at'])) ?></div>
                            <div class="text-[10px] text-slate-400"><?= date('H:i', strtotime($lr['created_at'])) ?> WITA</div>
                        </td>
                        <td>
                            <div class="font-bold text-slate-900 text-xs"><?= htmlspecialchars($lr['nama_pasien']) ?></div>
                            <div class="text-[11px] text-slate-500"><?= htmlspecialchars($lr['nama_dokter'] ?? 'Dokter Pemeriksa') ?></div>
                            <div class="text-[10px] text-slate-400 font-semibold"><?= htmlspecialchars($lr['nama_poli'] ?? '-') ?></div>
                        </td>
                        <td>
                            <div class="font-extrabold text-teal-900 text-xs flex items-center gap-1.5">
                                <span><?= htmlspecialchars($lr['nama_obat']) ?></span>
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-black <?= $lr['jenis_resep'] === 'racikan' ? 'bg-purple-100 text-purple-800' : 'bg-slate-100 text-slate-600' ?>">
                                    <?= $lr['jenis_resep'] === 'racikan' ? 'Racikan' : 'Reguler' ?>
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-600 font-semibold mt-0.5">
                                <?= $lr['jumlah'] ?> <?= htmlspecialchars($lr['satuan']) ?> &bull; <?= htmlspecialchars($lr['aturan_pakai'] ?? $lr['dosis'] ?? 'Sesuai petunjuk dokter') ?>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="<?= $badgeResep ?>">
                                <?= htmlspecialchars($lr['status_resep']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($logResep)): ?>
                    <tr>
                        <td colspan="4" class="text-center py-10 text-slate-400 text-xs">
                            Belum ada riwayat transaksi resep pada periode filter ini.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     9. JAVASCRIPT: CHART HARIAN (CHART.JS)
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'poli'): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const chartCanvas = document.getElementById('chartHarian');
    if (!chartCanvas) return;

    const ctx = chartCanvas.getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($labelsHari) ?>,
            datasets: [{
                label: 'Jumlah Kunjungan Pasien',
                data: <?= json_encode($dataHari) ?>,
                backgroundColor: 'rgba(6, 78, 59, 0.85)',
                hoverBackgroundColor: '#df9f1a',
                borderRadius: 6,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#032e23',
                    titleColor: '#df9f1a',
                    bodyColor: '#ffffff',
                    padding: 12,
                    cornerRadius: 10,
                    callbacks: {
                        label: function(context) {
                            return '  ' + context.parsed.y + ' Pasien Hadir';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0, 0, 0, 0.04)' },
                    ticks: { stepSize: 1, precision: 0, font: { size: 10, weight: 'bold' }, color: '#64748b' }
                },
                x: {
                    grid: { display: false },
                    ticks: { maxRotation: 45, minRotation: 0, font: { size: 9 }, color: '#64748b' }
                }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php include '../includes/admin_footer.php'; ?>
