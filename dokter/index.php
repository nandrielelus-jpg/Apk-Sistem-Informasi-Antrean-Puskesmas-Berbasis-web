<?php
require_once '../config/koneksi.php';
include '../includes/dokter_header.php';

// Verifikasi Profil Dokter dari sesi login
$dokter = $currentDokter;
if (!$dokter) {
    echo '<div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:24px;border-radius:16px;margin:20px;display:flex;align-items:flex-start;gap:16px;box-shadow:0 4px 12px rgba(0,0,0,0.03);">
            <div style="width:44px;height:44px;border-radius:12px;background:#fee2e2;color:#dc2626;display:flex;align-items:center;justify-content:center;font-size:1.5rem;flex-shrink:0;">
                <i class="bi bi-shield-x"></i>
            </div>
            <div>
                <h3 style="font-size:1.05rem;font-weight:800;color:#991b1b;margin-bottom:4px;">Otorisasi DPJP Tidak Ditemukan</h3>
                <p style="font-size:0.85rem;color:#7f1d1d;line-height:1.5;margin:0;">
                    Akun login Anda belum terhubung dengan data Master Dokter di SIMRS. Harap hubungi Administrator SIMRS untuk mengonfigurasi Poliklinik Tugas Anda.
                </p>
            </div>
          </div>';
    include '../includes/dokter_footer.php';
    exit;
}

// ══════════════════════════════════════════════════════════════════════════
// 🔒 STRICT ACCESS ISOLATION: 
// Dokter HANYA BISA MENGAKSES DAN MEMERIKSA PASIEN DI POLINYA SENDIRI!
// Parameter ?poli= dari URL diabaikan dan dipaksa ke id_poli dokter saat ini.
// ══════════════════════════════════════════════════════════════════════════
$idPoliDokter  = (int)$dokter['id_poli'];
$idDokterLogin = (int)$dokter['id_dokter'];
$filterStatus  = isset($_GET['status']) ? trim($_GET['status']) : 'aktif';

function getPoliPrefixDokter($nama_poli, $id_poli = 0) {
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
    return 'A';
}

function formatKodeTiketDokter($no, $nama_poli, $id_poli = 0) {
    $prefix = getPoliPrefixDokter($nama_poli, $id_poli);
    $digits = preg_replace('/\D/', '', (string)$no) ?: '1';
    return $prefix . str_pad($digits, 3, '0', STR_PAD_LEFT);
}

// Query Antrean Pasien KHUSUS DOKTER INI & POLIKLINIK TUGASNYA
$sql = "
    SELECT a.*, p.nama AS nama_pasien, p.id_pasien, p.jenis_kelamin, p.tanggal_lahir, p.nik, p.alamat, pol.nama_poli, d.nama_dokter
    FROM antrean a
    JOIN pasien p ON a.id_pasien = p.id_pasien
    JOIN poli pol ON a.id_poli = pol.id_poli
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    WHERE a.id_poli = ? AND (a.id_dokter = ? OR a.id_dokter IS NULL OR a.id_dokter = 0)
";
$params = [$idPoliDokter, $idDokterLogin];

if ($filterStatus === 'menunggu') {
    $sql .= " AND a.status = 'Menunggu' AND a.tanggal = CURDATE()";
} elseif ($filterStatus === 'diperiksa') {
    $sql .= " AND a.status = 'Diperiksa' AND a.tanggal = CURDATE()";
} elseif ($filterStatus === 'selesai') {
    $sql .= " AND a.status IN ('Selesai', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil') AND a.tanggal = CURDATE()";
} elseif ($filterStatus === 'semua') {
    $sql .= " AND a.tanggal = CURDATE()";
} else {
    // Default 'aktif': HANYA pasien yang sudah dipanggil/dikonfirmasi oleh admin loket (status = 'Diperiksa')
    // Pasien 'Menunggu' harus melalui loket pendaftaran admin terlebih dahulu sebelum masuk ke dokter!
    $sql .= " AND a.status = 'Diperiksa' AND (a.tanggal = CURDATE() OR a.status = 'Diperiksa')";
}

$sql .= " ORDER BY CASE WHEN a.status = 'Diperiksa' THEN 1 WHEN a.status = 'Menunggu' THEN 2 ELSE 3 END, a.no_antrean ASC";

$stmtAntrean = $pdo->prepare($sql);
$stmtAntrean->execute($params);
$antreans = $stmtAntrean->fetchAll();

// Hitung statistik hari ini KHUSUS DOKTER INI
$stmtStats = $pdo->prepare("
    SELECT 
        SUM(CASE WHEN status = 'Menunggu' AND tanggal = CURDATE() THEN 1 ELSE 0 END) AS jml_menunggu,
        SUM(CASE WHEN status = 'Diperiksa' AND tanggal = CURDATE() THEN 1 ELSE 0 END) AS jml_diperiksa,
        SUM(CASE WHEN status IN ('Selesai', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil') AND tanggal = CURDATE() THEN 1 ELSE 0 END) AS jml_selesai,
        COUNT(CASE WHEN tanggal = CURDATE() THEN 1 END) AS total_hari_ini
    FROM antrean 
    WHERE id_poli = ? AND (id_dokter = ? OR id_dokter IS NULL OR id_dokter = 0)
");
$stmtStats->execute([$idPoliDokter, $idDokterLogin]);
$statCounts = $stmtStats->fetch() ?: ['jml_menunggu'=>0, 'jml_diperiksa'=>0, 'jml_selesai'=>0, 'total_hari_ini'=>0];

$totalMenunggu  = (int)($statCounts['jml_menunggu'] ?? 0);
$totalDiperiksa = (int)($statCounts['jml_diperiksa'] ?? 0);
$totalSelesai   = (int)($statCounts['jml_selesai'] ?? 0);
$totalHariIni   = (int)($statCounts['total_hari_ini'] ?? 0);
$totalAktif     = $totalDiperiksa; // Pasien aktif dokter adalah yang sudah masuk & siap diperiksa (status Diperiksa)
?>

<style>
    /* Styling Elegan Dasbor Dokter - Forest Green & Gold Heritage */
    .doctor-hero-banner {
        background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%);
        border: 1.5px solid rgba(223, 159, 26, 0.35);
        border-radius: 20px;
        padding: 26px 30px;
        margin-bottom: 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 20px;
        box-shadow: 0 12px 36px rgba(3, 32, 23, 0.22);
        position: relative;
        overflow: hidden;
    }
    .doctor-hero-banner::after {
        content: '';
        position: absolute;
        top: -40px;
        right: -40px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(223, 159, 26, 0.16) 0%, transparent 70%);
        pointer-events: none;
    }
    .hero-info-group {
        display: flex;
        align-items: center;
        gap: 18px;
        min-width: 0;
    }
    .hero-badge-avatar {
        width: 60px;
        height: 60px;
        border-radius: 16px;
        background: rgba(223, 159, 26, 0.16);
        border: 1.5px solid rgba(223, 159, 26, 0.45);
        color: #df9f1a;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.7rem;
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);
        flex-shrink: 0;
    }
    .hero-text h2 {
        font-family: 'Cinzel', serif;
        font-size: 1.4rem;
        font-weight: 800;
        color: #ffffff;
        letter-spacing: 0.3px;
        margin-bottom: 6px;
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .hero-text .badge-role-dpjp {
        background: rgba(223, 159, 26, 0.18);
        color: #df9f1a;
        font-size: 0.72rem;
        font-weight: 800;
        padding: 3px 10px;
        border-radius: 6px;
        border: 1px solid rgba(223, 159, 26, 0.4);
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-family: 'Plus Jakarta Sans', sans-serif;
    }
    .hero-meta-row {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        font-size: 0.82rem;
        color: #d1fae5;
    }
    .hero-meta-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .hero-meta-item strong {
        color: #ffffff;
    }

    /* Actions di Hero */
    .hero-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* ── STATS GRID ── */
    .doctor-stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        margin-bottom: 24px;
    }
    @media (max-width: 1080px) {
        .doctor-stats-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 640px) {
        .doctor-stats-grid { grid-template-columns: 1fr; }
    }
    .stat-card-modern {
        background: #ffffff;
        border: 1px solid var(--border-light);
        border-radius: 16px;
        padding: 22px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        position: relative;
        overflow: hidden;
    }
    .stat-card-modern:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 28px rgba(3, 32, 23, 0.08);
        border-color: rgba(223, 159, 26, 0.45);
    }
    .stat-card-modern::before {
        content: '';
        position: absolute;
        left: 0; top: 0; bottom: 0;
        width: 4px;
    }
    .stat-card-modern.amber::before { background: #df9f1a; }
    .stat-card-modern.sky::before   { background: #0284c7; }
    .stat-card-modern.emerald::before { background: #10b981; }
    .stat-card-modern.indigo::before { background: #6366f1; }

    .stat-content .stat-label {
        font-size: 0.72rem;
        font-weight: 800;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .stat-content .stat-number {
        font-size: 2.15rem;
        font-weight: 900;
        color: #0f172a;
        line-height: 1.1;
        margin-top: 4px;
        letter-spacing: -0.03em;
    }
    .stat-content .stat-sub {
        font-size: 0.72rem;
        color: #94a3b8;
        margin-top: 4px;
    }
    .stat-icon-box {
        width: 50px;
        height: 50px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.45rem;
        flex-shrink: 0;
    }

    /* ── CARD TABEL ANTREAN ── */
    .queue-table-card {
        background: #ffffff;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-xl);
        box-shadow: var(--shadow-card);
        overflow: hidden;
    }
    .queue-toolbar {
        padding: 16px 22px;
        background: #ffffff;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
    }
    .tab-pills-container {
        display: flex;
        align-items: center;
        gap: 6px;
        background: #f1f5f9;
        padding: 5px;
        border-radius: 12px;
    }
    .tab-filter-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        border-radius: 9px;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        color: #64748b;
        transition: all 0.18s ease;
    }
    .tab-filter-link:hover {
        color: #0f172a;
        background: rgba(255, 255, 255, 0.7);
    }
    .tab-filter-link.active {
        background: #064e3b;
        color: #ffffff;
        box-shadow: 0 2px 8px rgba(6, 78, 59, 0.25);
    }
    .tab-count-badge {
        background: #e2e8f0;
        color: #475569;
        font-size: 0.68rem;
        font-weight: 800;
        padding: 2px 7px;
        border-radius: 999px;
    }
    .tab-filter-link.active .tab-count-badge {
        background: #df9f1a;
        color: #04241b;
    }

    /* Input Search Cepat */
    .quick-search-box {
        position: relative;
        min-width: 260px;
    }
    .quick-search-box i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.85rem;
    }
    .quick-search-input {
        width: 100%;
        padding: 8px 14px 8px 34px;
        border: 1.5px solid var(--border-light);
        border-radius: var(--radius-md);
        font-size: 0.82rem;
        font-family: inherit;
        outline: none;
        transition: all 0.2s ease;
    }
    .quick-search-input:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }

    /* Tabel Pasien */
    .modern-queue-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.86rem;
    }
    .modern-queue-table thead th {
        background: #f8fafc;
        color: #475569;
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        padding: 14px 18px;
        border-bottom: 1px solid var(--border-light);
        white-space: nowrap;
        text-align: left;
    }
    .modern-queue-table tbody tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s ease;
    }
    .modern-queue-table tbody tr:hover {
        background: #f8fafc;
    }
    .modern-queue-table tbody td {
        padding: 16px 18px;
        vertical-align: middle;
    }

    /* Queue Number Badge */
    .no-ticket-badge {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        background: #f0fdf4;
        border: 1.5px solid #bbf7d0;
        border-radius: 12px;
        padding: 6px 12px;
        min-width: 68px;
        text-align: center;
    }
    .no-ticket-number {
        font-size: 1.45rem;
        font-weight: 900;
        color: #047857;
        line-height: 1;
        letter-spacing: -0.03em;
    }
    .no-ticket-label {
        font-size: 0.62rem;
        font-weight: 800;
        color: #059669;
        text-transform: uppercase;
        margin-top: 2px;
        letter-spacing: 0.05em;
    }

    /* Status Pills */
    .status-badge-modern {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        letter-spacing: 0.02em;
    }
    .status-badge-modern.menunggu {
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fde68a;
    }
    .status-badge-modern.diperiksa {
        background: #e0f2fe;
        color: #0369a1;
        border: 1px solid #bae6fd;
    }
    .status-badge-modern.selesai {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    .pulse-dot-blue {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #0284c7;
        animation: pulse-ring-blue 1.8s infinite;
    }
    @keyframes pulse-ring-blue {
        0% { box-shadow: 0 0 0 0 rgba(2, 132, 199, 0.7); }
        70% { box-shadow: 0 0 0 6px rgba(2, 132, 199, 0); }
        100% { box-shadow: 0 0 0 0 rgba(2, 132, 199, 0); }
    }

    /* Action Buttons in Table */
    .btn-action-group {
        display: flex;
        align-items: center;
        gap: 8px;
        justify-content: flex-end;
    }
    .btn-call-audio {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #f8fafc;
        color: #475569;
        border: 1px solid var(--border-light);
        padding: 8px 12px;
        border-radius: var(--radius-md);
        font-size: 0.78rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .btn-call-audio:hover {
        background: #e0f2fe;
        color: #0284c7;
        border-color: #bae6fd;
    }
</style>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ══ HERO BANNER: STATUS DOKTER & UNIT TERKUNCI ══ -->
<!-- ══════════════════════════════════════════════════════ -->
<div class="doctor-hero-banner">
    <div class="hero-info-group">
        <div class="hero-badge-avatar">
            <i class="bi bi-person-fill-check"></i>
        </div>
        <div class="hero-text">
            <h2>
                <span><?= htmlspecialchars($dokter['nama_dokter']) ?></span>
                <span class="badge-role-dpjp">DPJP Aktif</span>
            </h2>
            <div class="hero-meta-row">
                <span class="hero-meta-item">
                    <i class="bi bi-hospital" style="color:var(--primary);"></i>
                    Poliklinik Tugas: <strong style="color:var(--primary-dark);"><?= htmlspecialchars($dokter['nama_poli']) ?></strong>
                </span>
                <span>&bull;</span>
                <span class="hero-meta-item">
                    <i class="bi bi-calendar3-week" style="color:#0284c7;"></i>
                    Jadwal Praktik: <strong><?= htmlspecialchars($dokter['jadwal'] ?? 'Senin - Jumat') ?></strong>
                </span>
                <span>&bull;</span>
                <span class="hero-meta-item" style="color:#059669; font-weight:700;">
                    <i class="bi bi-shield-lock-fill"></i> Sesi Akses Mandiri (Khusus Dokter Ini)
                </span>
            </div>
        </div>
    </div>

    <!-- Tombol Aksi Cepat -->
    <div class="hero-actions">
        <?php
        // Ambil pasien antrean pertama yang menunggu untuk tombol 'Panggil Pasien Berikutnya'
        $pasienBerikutnya = null;
        foreach ($antreans as $item) {
            if ($item['status'] === 'Menunggu') {
                $pasienBerikutnya = $item;
                break;
            }
        }
        ?>
        <?php if ($pasienBerikutnya): 
            $kodeBrikut = formatKodeTiketDokter($pasienBerikutnya['no_antrean'], $dokter['nama_poli'], (int)$dokter['id_poli']);
        ?>
            <button onclick="panggilSuaraAntrean('<?= $kodeBrikut ?>', '<?= htmlspecialchars(addslashes($pasienBerikutnya['nama_pasien'])) ?>', '<?= htmlspecialchars(addslashes($dokter['nama_poli'])) ?>', '<?= htmlspecialchars(addslashes($dokter['nama_dokter'])) ?>', <?= (int)$pasienBerikutnya['id_antrean'] ?>, <?= (int)$dokter['id_poli'] ?>)"
                    class="btn-dark-glass" title="Panggil Antrean <?= $kodeBrikut ?>">
                <i class="bi bi-megaphone-fill" style="color:#df9f1a;"></i>
                <span>Panggil Antrean <?= $kodeBrikut ?></span>
            </button>
        <?php endif; ?>

        <button onclick="location.reload()" class="btn-gold-action" title="Segarkan Data Antrean">
            <i class="bi bi-arrow-clockwise"></i>
            <span>Segarkan</span>
        </button>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ══ STATISTIK METRICS KLINIK (HANYA UNTUK POLI INI) ══ -->
<!-- ══════════════════════════════════════════════════════ -->
<div class="doctor-stats-grid">
    <!-- Antrean Menunggu -->
    <div class="stat-card-modern amber">
        <div class="stat-content">
            <div class="stat-label">Antrean Menunggu</div>
            <div class="stat-number" style="color:#b45309;"><?= $totalMenunggu ?></div>
            <div class="stat-sub">Menunggu dipanggil dokter</div>
        </div>
        <div class="stat-icon-box" style="background:#fef3c7; color:#b45309;">
            <i class="bi bi-hourglass-split"></i>
        </div>
    </div>

    <!-- Sedang Diperiksa -->
    <div class="stat-card-modern sky">
        <div class="stat-content">
            <div class="stat-label">Sedang Diperiksa</div>
            <div class="stat-number" style="color:#0284c7;"><?= $totalDiperiksa ?></div>
            <div class="stat-sub">Di ruang pemeriksaan</div>
        </div>
        <div class="stat-icon-box" style="background:#e0f2fe; color:#0284c7;">
            <i class="bi bi-heart-pulse-fill"></i>
        </div>
    </div>

    <!-- Selesai Hari Ini -->
    <div class="stat-card-modern emerald">
        <div class="stat-content">
            <div class="stat-label">Selesai Ditangani</div>
            <div class="stat-number" style="color:#059669;"><?= $totalSelesai ?></div>
            <div class="stat-sub">Telah selesai konsultasi</div>
        </div>
        <div class="stat-icon-box" style="background:#ecfdf5; color:#059669;">
            <i class="bi bi-check2-circle"></i>
        </div>
    </div>

    <!-- Total Pasien Terdaftar Hari Ini -->
    <div class="stat-card-modern indigo">
        <div class="stat-content">
            <div class="stat-label">Total Tiket Hari Ini</div>
            <div class="stat-number" style="color:#4f46e5;"><?= $totalHariIni ?></div>
            <div class="stat-sub">Di poliklinik tugas Anda</div>
        </div>
        <div class="stat-icon-box" style="background:#e0e7ff; color:#4f46e5;">
            <i class="bi bi-people-fill"></i>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ══ TABEL DAFTAR ANTREAN PASIEN POLIKLINIK ══ -->
<!-- ══════════════════════════════════════════════════════ -->
<div class="queue-table-card">
    
    <!-- Toolbar Tabel & Filter -->
    <div class="queue-toolbar">
        <div class="tab-pills-container">
            <a href="index.php?status=aktif" class="tab-filter-link <?= $filterStatus === 'aktif' ? 'active' : '' ?>">
                <i class="bi bi-lightning-charge-fill"></i>
                <span>Pasien Aktif</span>
                <span class="tab-count-badge"><?= $totalAktif ?></span>
            </a>
            <a href="index.php?status=menunggu" class="tab-filter-link <?= $filterStatus === 'menunggu' ? 'active' : '' ?>">
                <i class="bi bi-clock-history"></i>
                <span>Menunggu</span>
                <span class="tab-count-badge"><?= $totalMenunggu ?></span>
            </a>
            <a href="index.php?status=diperiksa" class="tab-filter-link <?= $filterStatus === 'diperiksa' ? 'active' : '' ?>">
                <i class="bi bi-stethoscope"></i>
                <span>Diperiksa</span>
                <span class="tab-count-badge"><?= $totalDiperiksa ?></span>
            </a>
            <a href="index.php?status=selesai" class="tab-filter-link <?= $filterStatus === 'selesai' ? 'active' : '' ?>">
                <i class="bi bi-check-circle-fill"></i>
                <span>Selesai</span>
                <span class="tab-count-badge"><?= $totalSelesai ?></span>
            </a>
            <a href="index.php?status=semua" class="tab-filter-link <?= $filterStatus === 'semua' ? 'active' : '' ?>">
                <i class="bi bi-collection"></i>
                <span>Semua Tiket Hari Ini</span>
            </a>
        </div>

        <!-- Pencarian Cepat Pasien Realtime di Tabel -->
        <div class="quick-search-box">
            <i class="bi bi-search"></i>
            <input type="text" id="patientSearchInput" class="quick-search-input" 
                   placeholder="Cari pasien / NIK / No. RM..." autocomplete="off">
        </div>
    </div>

    <!-- State Kosong Jika Tidak Ada Pasien -->
    <?php if (count($antreans) === 0): ?>
    <div style="text-align:center; padding:64px 20px; color:#94a3b8;">
        <div style="width:76px; height:76px; border-radius:24px; background:#f8fafc; border:1px solid #e2e8f0; color:#cbd5e1; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; font-size:2.4rem;">
            <i class="bi bi-inbox-fill"></i>
        </div>
        <h4 style="font-size:1.1rem; font-weight:800; color:#334155; margin-bottom:6px;">Tidak Ada Antrean Aktif</h4>
        <p style="font-size:0.84rem; color:#64748b; max-width:440px; margin:0 auto; line-height:1.5;">
            Saat ini tidak ada pasien yang berada dalam status ini di <strong><?= htmlspecialchars($dokter['nama_poli']) ?></strong>. Pasien baru yang mendaftar di loket akan muncul secara otomatis.
        </p>
    </div>
    <?php else: ?>

    <div style="overflow-x:auto;">
        <table class="modern-queue-table" id="queueTable">
            <thead>
                <tr>
                    <th style="width:110px;">No. Antrean</th>
                    <th>Identitas Pasien</th>
                    <th>No. Rekam Medis</th>
                    <th>Umur / Gender</th>
                    <th>Status Layanan</th>
                    <th style="text-align:right; width:260px;">Tindakan Dokter DPJP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($antreans as $a):
                    $tgl    = (!empty($a['tanggal_lahir'])) ? $a['tanggal_lahir'] : date('Y-m-d');
                    $umur   = date_diff(date_create($tgl), date_create('today'))->y;
                    $gender = ($a['jenis_kelamin'] === 'L') ? 'Laki-laki' : 'Perempuan';
                    $kodeTiketDokter = formatKodeTiketDokter($a['no_antrean'], $dokter['nama_poli'], (int)$dokter['id_poli']);
                    $noAntre = str_pad($a['no_antrean'], 3, '0', STR_PAD_LEFT);
                    $rmCode  = 'RM-' . str_pad($a['id_pasien'], 4, '0', STR_PAD_LEFT);
                    $isDiperiksa = ($a['status'] === 'Diperiksa');
                    $isSelesai   = ($a['status'] === 'Selesai');
                ?>
                <tr class="patient-row" data-search="<?= strtolower(htmlspecialchars($a['nama_pasien'] . ' ' . $a['nik'] . ' ' . $rmCode . ' ' . $kodeTiketDokter . ' ' . $noAntre)) ?>">
                    <td>
                        <div class="no-ticket-badge">
                            <span class="no-ticket-number"><?= $kodeTiketDokter ?></span>
                            <span class="no-ticket-label">Antrean</span>
                        </div>
                    </td>

                    <td>
                        <div style="font-weight:800; color:var(--text-main); font-size:0.92rem; display:flex; align-items:center; gap:8px;">
                            <span><?= htmlspecialchars($a['nama_pasien']) ?></span>
                        </div>
                        <div style="font-size:0.74rem; color:var(--text-muted); font-family:monospace; margin-top:3px; display:flex; align-items:center; gap:6px;">
                            <i class="bi bi-credit-card-2-front"></i> NIK: <?= htmlspecialchars($a['nik'] ?? '-') ?>
                        </div>
                    </td>

                    <td>
                        <span style="font-family:monospace; font-weight:700; color:#0f172a; background:#f1f5f9; padding:4px 8px; border-radius:6px; border:1px solid #e2e8f0; font-size:0.8rem;">
                            <?= $rmCode ?>
                        </span>
                    </td>

                    <td>
                        <div style="font-weight:700; color:#334155; font-size:0.83rem;"><?= $umur ?> Tahun</div>
                        <span style="background:<?= $a['jenis_kelamin']==='L'?'#eff6ff':'#fdf2f8' ?>; color:<?= $a['jenis_kelamin']==='L'?'#1d4ed8':'#be185d' ?>; font-size:0.7rem; font-weight:700; padding:2px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:3px; margin-top:3px;">
                            <i class="bi <?= $a['jenis_kelamin']==='L'?'bi-gender-male':'bi-gender-female' ?>"></i>
                            <?= $gender ?>
                        </span>
                    </td>

                    <td>
                        <?php if ($isDiperiksa): ?>
                            <span class="status-badge-modern diperiksa">
                                <span class="pulse-dot-blue"></span> Siap Diperiksa
                            </span>
                        <?php elseif ($a['status'] === 'Menunggu Obat'): ?>
                            <span class="status-badge-modern" style="background:#fef3c7;color:#b45309;border:1px solid #fde68a;">
                                <i class="bi bi-prescription2"></i> Menunggu Obat (Apotek)
                            </span>
                        <?php elseif ($a['status'] === 'Sedang Diracik'): ?>
                            <span class="status-badge-modern" style="background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd;">
                                <i class="bi bi-capsule"></i> Sedang Diracik
                            </span>
                        <?php elseif ($a['status'] === 'Siap Diambil'): ?>
                            <span class="status-badge-modern" style="background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">
                                <i class="bi bi-bell-fill" style="color:#df9f1a;"></i> Siap Diambil di Loket
                            </span>
                        <?php elseif ($isSelesai): ?>
                            <span class="status-badge-modern selesai">
                                <i class="bi bi-check-circle-fill"></i> Selesai
                            </span>
                        <?php else: ?>
                            <span class="status-badge-modern" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;">
                                <i class="bi bi-hourglass-split"></i> Menunggu Loket Admin
                            </span>
                        <?php endif; ?>
                    </td>

                    <td style="text-align:right;">
                        <div class="btn-action-group">
                            <?php if ($isDiperiksa): ?>
                                <!-- Tombol Panggil Suara (Hanya jika sudah dipanggil admin) -->
                                <button type="button" 
                                        onclick="panggilSuaraAntrean('<?= $kodeTiketDokter ?>', '<?= htmlspecialchars(addslashes($a['nama_pasien'])) ?>', '<?= htmlspecialchars(addslashes($dokter['nama_poli'])) ?>', '<?= htmlspecialchars(addslashes($dokter['nama_dokter'])) ?>', <?= (int)$a['id_antrean'] ?>, <?= (int)$dokter['id_poli'] ?>)"
                                        class="btn-call-audio" title="Panggil Pasien dengan Suara">
                                    <i class="bi bi-volume-up-fill" style="color:#0284c7;"></i>
                                    <span>Panggil</span>
                                </button>

                                <!-- Tombol Mulai Periksa -->
                                <a href="periksa.php?id_antrean=<?= $a['id_antrean'] ?>&id_pasien=<?= $a['id_pasien'] ?>"
                                   class="btn-modern-primary" style="font-size:0.78rem; padding:8px 14px;">
                                   <i class="bi bi-stethoscope"></i>
                                   <span>Mulai Periksa</span>
                                </a>
                            <?php elseif ($isSelesai): ?>
                                <a href="periksa.php?id_antrean=<?= $a['id_antrean'] ?>&id_pasien=<?= $a['id_pasien'] ?>"
                                   class="btn-modern-primary" style="font-size:0.78rem; padding:8px 14px; background:#059669;">
                                   <i class="bi bi-clipboard2-check"></i>
                                   <span>Buka EMR</span>
                                </a>
                            <?php else: ?>
                                <!-- Belum Dipanggil Admin: Dokter Belum Bisa Akses -->
                                <span style="font-size:0.74rem;color:#94a3b8;font-weight:700;display:inline-flex;align-items:center;gap:5px;background:#f8fafc;padding:6px 12px;border-radius:8px;border:1px solid #e2e8f0;" title="Pasien harus dipanggil & diverifikasi oleh Admin Loket terlebih dahulu">
                                    <i class="bi bi-lock-fill"></i> Lewat Admin Dulu
                                </span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php endif; ?>
</div>

<script>
// Filter Cepat Tabel Pasien secara Realtime
document.getElementById('patientSearchInput')?.addEventListener('input', function() {
    const query = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('.patient-row');
    rows.forEach(row => {
        const text = row.getAttribute('data-search') || '';
        if (text.includes(query)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

// Multi-tone Chime Rumah Sakit
function playDokterChime() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const notes = [523.25, 659.25, 783.99, 1046.50];
        notes.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            const startTime = ctx.currentTime + (idx * 0.16);
            gain.gain.setValueAtTime(0, startTime);
            gain.gain.linearRampToValueAtTime(0.25, startTime + 0.04);
            gain.gain.exponentialRampToValueAtTime(0.001, startTime + 0.55);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(startTime);
            osc.stop(startTime + 0.6);
        });
    } catch(e) {}
}

// Panggilan Antrean dari Dokter (Hanya pemicu ke Layar TV & Database, tanpa audio di laptop dokter)
function panggilSuaraAntrean(nomor, nama, poli, dokter, idAntrean, idPoli) {
    const payload = {
        action: 'panggil',
        id_antrean: idAntrean,
        id_poli: idPoli,
        kode_tiket: nomor,
        no_antrean: nomor,
        nama_pasien: nama,
        nama_poli: poli,
        nama_dokter: dokter || '',
        timestamp: Date.now()
    };

    // 1. Broadcast via BroadcastChannel (Instant 0 ms across tabs di browser modern)
    try {
        const bc = new BroadcastChannel('puskesmas_antrean_channel');
        bc.postMessage(payload);
    } catch(e) {}

    // 2. Broadcast langsung via localStorage ke Layar TV
    try {
        localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify(payload));
    } catch(e) {}

    // 3. Update status ke 'Diperiksa' di database
    if (idAntrean) {
        fetch('../api/status_antrean.php?action=panggil&id_antrean=' + idAntrean)
            .then(r => r.json())
            .then(data => {
                console.log('Antrean berhasil dipanggil ke TV:', data);
            })
            .catch(e => console.log('Update status error:', e));
    }

    // Dapatkan kode tiket untuk tampilan notifikasi toast di dokter saja
    function getPoliPrefix(namaPoli) {
        const n = (namaPoli || '').toLowerCase();
        if (n.includes('gigi')) return 'B';
        if (n.includes('kia') || n.includes('ibu') || n.includes('anak') || n.includes('kandungan')) return 'C';
        if (n.includes('mata')) return 'D';
        if (n.includes('tht') || n.includes('telinga')) return 'E';
        if (n.includes('bedah')) return 'F';
        return 'A';
    }

    const prefix = getPoliPrefix(poli);
    const kodeTiket = prefix + '-' + String(nomor).padStart(3, '0');

    // Tampilkan notifikasi visual toast di panel dokter bahwa panggilan sudah dikirim ke TV
    if (typeof showToast === 'function') {
        showToast('Memanggil ke Layar TV', `Nomor ${kodeTiket} (${nama}) sedang dipanggil di ruang tunggu.`, 'bi-tv', 'success');
    }
}
</script>

<?php include '../includes/dokter_footer.php'; ?>
