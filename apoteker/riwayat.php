<?php
require_once '../config/koneksi.php';
include '../includes/apoteker_header.php';

// Filter parameter
$search   = isset($_GET['search']) ? trim($_GET['search']) : '';
$tglAwal  = isset($_GET['tgl_awal']) ? trim($_GET['tgl_awal']) : '';
$tglAkhir = isset($_GET['tgl_akhir']) ? trim($_GET['tgl_akhir']) : '';
$filterPoli = isset($_GET['id_poli']) ? trim($_GET['id_poli']) : '';

// Build query
$whereClause = ["dr.status = 'Diberikan'"];
$params = [];

if ($search !== '') {
    $whereClause[] = "(p.nama LIKE ? OR p.nik LIKE ? OR o.nama_obat LIKE ? OR d.nama_dokter LIKE ? OR rm.diagnosis LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($tglAwal !== '') {
    $whereClause[] = "DATE(dr.created_at) >= ?";
    $params[] = $tglAwal;
}

if ($tglAkhir !== '') {
    $whereClause[] = "DATE(dr.created_at) <= ?";
    $params[] = $tglAkhir;
}

if ($filterPoli !== '') {
    $whereClause[] = "d.id_poli = ?";
    $params[] = $filterPoli;
}

$sqlWhere = implode(" AND ", $whereClause);

$stmt = $pdo->prepare("
    SELECT 
        dr.id_resep, dr.id_rm, dr.jumlah, dr.dosis, dr.status, dr.created_at,
        o.id_obat, o.nama_obat, o.satuan, o.kategori, o.harga,
        p.id_pasien, p.nama AS nama_pasien, p.nik, p.jenis_kelamin, p.tanggal_lahir,
        rm.tanggal AS tanggal_rm, rm.diagnosis, rm.keluhan,
        d.id_dokter, d.nama_dokter,
        pol.nama_poli
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    LEFT JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli pol ON d.id_poli = pol.id_poli
    WHERE $sqlWhere
    ORDER BY dr.created_at DESC
");
$stmt->execute($params);
$historyList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$daftarPoli = $pdo->query("SELECT id_poli, nama_poli FROM poli ORDER BY nama_poli ASC")->fetchAll(PDO::FETCH_ASSOC);

$totalItemDiberikan = 0;
$totalNilaiObat = 0;
$uniqueRM = [];
$uniquePasien = [];

foreach ($historyList as $item) {
    $totalItemDiberikan += (int)$item['jumlah'];
    $totalNilaiObat += ((int)$item['jumlah'] * (float)$item['harga']);
    $uniqueRM[$item['id_rm']] = true;
    $uniquePasien[$item['id_pasien']] = true;
}

$groupedHistory = [];
foreach ($historyList as $item) {
    $groupedHistory[$item['id_rm']][] = $item;
}

$hasFilter = $search || $tglAwal || $tglAkhir || $filterPoli;
?>

<style>
/* ========== PAGE STYLES ========== */
.stat-card {
    background: #fff;
    border-radius: 16px;
    border: 1px solid #e5e7eb;
    padding: 1.25rem;
    display: flex;
    align-items: center;
    gap: 1rem;
    transition: all 0.25s ease;
    position: relative;
    overflow: hidden;
}
.stat-card::before {
    content: '';
    position: absolute;
    top: 0; right: 0;
    width: 80px; height: 80px;
    border-radius: 50%;
    opacity: 0.05;
    transform: translate(20px, -20px);
}
.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.09);
    border-color: transparent;
}
.stat-card.green::before  { background: #16a34a; }
.stat-card.blue::before   { background: #0284c7; }
.stat-card.purple::before { background: #7c3aed; }
.stat-card.amber::before  { background: #d97706; }

.stat-icon {
    width: 52px; height: 52px;
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.25rem;
    flex-shrink: 0;
}
.stat-icon.green  { background: #dcfce7; color: #16a34a; }
.stat-icon.blue   { background: #dbeafe; color: #0284c7; }
.stat-icon.purple { background: #ede9fe; color: #7c3aed; }
.stat-icon.amber  { background: #fef3c7; color: #d97706; }

.stat-label { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #9ca3af; }
.stat-value { font-size: 1.6rem; font-weight: 900; color: #111827; line-height: 1.1; }
.stat-sub   { font-size: 0.7rem; font-weight: 600; margin-top: 2px; }

/* Filter panel */
.filter-panel {
    background: #fff;
    border-radius: 18px;
    border: 1px solid #e5e7eb;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}
.filter-label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: #6b7280;
    margin-bottom: 6px;
    display: block;
}
.filter-input {
    width: 100%;
    padding: 0.625rem 0.875rem;
    border-radius: 12px;
    border: 1.5px solid #e5e7eb;
    background: #f9fafb;
    font-size: 0.875rem;
    color: #374151;
    transition: all 0.2s;
    outline: none;
}
.filter-input:focus {
    border-color: #16a34a;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.filter-input-icon { position: relative; }
.filter-input-icon i {
    position: absolute;
    left: 12px; top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    pointer-events: none;
}
.filter-input-icon input { padding-left: 2.25rem; }

.quick-filter-btn {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 700;
    background: #f3f4f6;
    color: #6b7280;
    text-decoration: none;
    transition: all 0.2s;
    border: 1.5px solid transparent;
}
.quick-filter-btn:hover {
    background: #dcfce7;
    color: #14532d;
    border-color: #bbf7d0;
}

/* Recipe card */
.recipe-card {
    background: #fff;
    border-radius: 20px;
    border: 1.5px solid #e5e7eb;
    overflow: hidden;
    transition: all 0.25s ease;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}
.recipe-card:hover {
    border-color: #bbf7d0;
    box-shadow: 0 8px 24px rgba(22, 163, 74, 0.10);
    transform: translateY(-2px);
}
.recipe-card-header {
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 50%, #f0fdf4 100%);
    padding: 1rem 1.5rem;
    border-bottom: 1.5px solid #dcfce7;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}
.rm-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 20px;
    background: #16a34a;
    color: #fff;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.04em;
}
.info-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 10px;
    background: #fff;
    border: 1px solid #e5e7eb;
    font-size: 0.72rem;
    color: #374151;
    font-weight: 500;
}
.info-chip i { color: #16a34a; font-size: 0.8rem; }

.slip-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 16px;
    border-radius: 12px;
    background: #16a34a;
    color: #fff;
    font-size: 0.78rem;
    font-weight: 700;
    border: none;
    cursor: pointer;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(22,163,74,0.25);
}
.slip-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(22,163,74,0.35);
    background: #15803d;
}

/* Table */
.data-table { width: 100%; border-collapse: collapse; }
.data-table thead tr {
    background: #f9fafb;
    border-bottom: 1.5px solid #e5e7eb;
}
.data-table thead th {
    padding: 12px 20px;
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #9ca3af;
}
.data-table tbody tr {
    border-bottom: 1px solid #f3f4f6;
    transition: background 0.15s;
}
.data-table tbody tr:hover { background: #f8fafc; }
.data-table tbody td {
    padding: 13px 20px;
    font-size: 0.86rem;
    color: #374151;
}
.data-table tfoot tr { background: #f0fdf4; border-top: 2px solid #bbf7d0; }
.data-table tfoot td { padding: 12px 20px; font-size: 0.82rem; }

.qty-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 4px 10px;
    border-radius: 8px;
    background: #dcfce7;
    color: #15803d;
    font-weight: 800;
    font-size: 0.78rem;
}
.cat-badge {
    display: inline-flex;
    padding: 2px 8px;
    border-radius: 6px;
    background: #f3f4f6;
    color: #6b7280;
    font-size: 0.66rem;
    font-weight: 700;
}
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 20px;
    background: #dcfce7;
    color: #15803d;
    font-size: 0.7rem;
    font-weight: 700;
}

/* Empty state */
.empty-state {
    background: #fff;
    border-radius: 24px;
    border: 2px dashed #e5e7eb;
    padding: 5rem 2rem;
    text-align: center;
}
.empty-icon {
    width: 80px; height: 80px;
    border-radius: 24px;
    background: linear-gradient(135deg, #dcfce7, #bbf7d0);
    display: flex; align-items: center; justify-content: center;
    font-size: 2rem;
    color: #16a34a;
    margin: 0 auto 1.25rem;
}

/* MODAL */
.modal-overlay {
    position: fixed; inset: 0; z-index: 50;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 1rem;
}
.modal-overlay.active { display: flex; }
.modal-box {
    background: #fff;
    border-radius: 24px;
    box-shadow: 0 25px 60px rgba(0,0,0,0.25);
    width: 100%;
    max-width: 680px;
    overflow: hidden;
    animation: modalIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes modalIn {
    from { opacity: 0; transform: scale(0.92) translateY(20px); }
    to   { opacity: 1; transform: scale(1) translateY(0); }
}
.modal-header {
    background: linear-gradient(135deg, #032017 0%, #063b2c 100%);
    padding: 1.15rem 1.5rem;
    border-bottom: 2.5px solid #df9f1a;
    display: flex; align-items: center; justify-content: space-between;
}
.modal-close {
    width: 32px; height: 32px;
    border-radius: 10px;
    background: rgba(255,255,255,0.15);
    border: none;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    color: #fff;
    font-size: 1.1rem;
    transition: background 0.2s;
}
.modal-close:hover { background: rgba(255,255,255,0.25); }

/* Print */
@media print {
    body > *:not(#printableSlip) { display: none !important; }
    #printableSlip {
        display: block !important;
        position: fixed; inset: 0;
        padding: 20mm;
        background: #fff;
        z-index: 9999;
    }
}

/* Page header */
.page-title-bar {
    background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
    border-radius: 20px;
    padding: 1.5rem 2rem;
    margin-bottom: 1.5rem;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
    position: relative;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(22,163,74,0.25);
}
.page-title-bar::before {
    content: '';
    position: absolute;
    top: -40px; right: -40px;
    width: 180px; height: 180px;
    border-radius: 50%;
    border: 35px solid rgba(255,255,255,0.06);
}
.page-title-bar::after {
    content: '';
    position: absolute;
    bottom: -60px; right: 120px;
    width: 160px; height: 160px;
    border-radius: 50%;
    border: 30px solid rgba(255,255,255,0.04);
}
.header-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 18px;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 700;
    transition: all 0.2s;
    cursor: pointer;
    border: none;
}
.btn-white {
    background: rgba(255,255,255,0.2);
    color: #fff;
    border: 1.5px solid rgba(255,255,255,0.3);
}
.btn-white:hover {
    background: rgba(255,255,255,0.3);
}
</style>

<!-- ============================
     PAGE TITLE BAR
============================ -->
<div class="page-title-bar hero-forest-banner">
    <div style="position:relative;z-index:1;">
        <div class="hero-badge-tag mb-1">
            <i class="bi bi-journal-medical" style="color:#df9f1a;"></i>
            <span>SIMRS FARMASI &bull; ARSIP DISPENSING OBAT</span>
        </div>
        <h1 class="hero-title-text" style="font-size:1.65rem;margin:0 0 4px;">Riwayat Pemberian Obat</h1>
        <p class="hero-desc-text" style="font-size:0.85rem;margin:0;">Dokumentasi penyerahan obat resep yang telah diproses oleh unit Apotek Puskesmas.</p>
    </div>
    <div style="position:relative;z-index:1;" class="flex items-center gap-2.5">
        <button onclick="window.print()" class="btn-gold-action">
            <i class="bi bi-printer"></i> Cetak Laporan
        </button>
        <a href="riwayat.php" class="btn-outline-glass">
            <i class="bi bi-arrow-clockwise" style="color:#df9f1a;"></i> Reset Filter
        </a>
    </div>
</div>

<!-- ============================
     STATISTIK CARDS
============================ -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

    <div class="stat-card green">
        <div class="stat-icon green">
            <i class="bi bi-check-circle-fill"></i>
        </div>
        <div>
            <p class="stat-label">Resep Selesai</p>
            <p class="stat-value"><?= count($uniqueRM) ?></p>
            <p class="stat-sub" style="color:#16a34a;">Bundel Resep</p>
        </div>
    </div>

    <div class="stat-card blue">
        <div class="stat-icon blue">
            <i class="bi bi-capsule-pill"></i>
        </div>
        <div>
            <p class="stat-label">Total Item Obat</p>
            <p class="stat-value"><?= number_format($totalItemDiberikan, 0, ',', '.') ?></p>
            <p class="stat-sub" style="color:#0284c7;"><?= count($historyList) ?> Baris Obat</p>
        </div>
    </div>

    <div class="stat-card purple">
        <div class="stat-icon purple">
            <i class="bi bi-people-fill"></i>
        </div>
        <div>
            <p class="stat-label">Pasien Dilayani</p>
            <p class="stat-value"><?= count($uniquePasien) ?></p>
            <p class="stat-sub" style="color:#7c3aed;">Orang Pasien</p>
        </div>
    </div>

    <div class="stat-card amber">
        <div class="stat-icon amber">
            <i class="bi bi-cash-coin"></i>
        </div>
        <div>
            <p class="stat-label">Nilai Total Obat</p>
            <p class="stat-value" style="font-size:1.15rem;">Rp <?= number_format($totalNilaiObat, 0, ',', '.') ?></p>
            <p class="stat-sub" style="color:#d97706;">Estimasi Farmasi</p>
        </div>
    </div>
</div>

<!-- ============================
     FILTER PANEL
============================ -->
<div class="filter-panel">
    <div class="flex items-center gap-2 mb-4" style="border-bottom:1px solid #f3f4f6;padding-bottom:12px;">
        <div style="width:32px;height:32px;border-radius:10px;background:#dcfce7;display:flex;align-items:center;justify-content:center;color:#16a34a;">
            <i class="bi bi-funnel-fill"></i>
        </div>
        <div>
            <p style="font-weight:800;font-size:0.9rem;color:#111827;margin:0;">Filter & Pencarian</p>
            <p style="font-size:0.7rem;color:#9ca3af;margin:0;">Saring data berdasarkan parameter di bawah ini</p>
        </div>
        <?php if ($hasFilter): ?>
        <span style="margin-left:auto;padding:3px 10px;background:#fef3c7;color:#92400e;border-radius:20px;font-size:0.68rem;font-weight:700;">
            <i class="bi bi-funnel"></i> Filter aktif
        </span>
        <?php endif; ?>
    </div>

    <form method="GET" action="">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <!-- Pencarian -->
            <div>
                <label class="filter-label">Cari Pasien / Obat / Dokter</label>
                <div class="filter-input-icon">
                    <i class="bi bi-search"></i>
                    <input type="text" name="search"
                           value="<?= htmlspecialchars($search) ?>"
                           placeholder="Nama, NIK, obat..."
                           class="filter-input" style="padding-left:2.25rem;">
                </div>
            </div>

            <!-- Filter Poli -->
            <div>
                <label class="filter-label">Poliklinik Perujuk</label>
                <select name="id_poli" class="filter-input">
                    <option value="">Semua Poliklinik</option>
                    <?php foreach ($daftarPoli as $pl): ?>
                        <option value="<?= $pl['id_poli'] ?>" <?= $filterPoli == $pl['id_poli'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pl['nama_poli']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Tanggal Awal -->
            <div>
                <label class="filter-label">Dari Tanggal</label>
                <input type="date" name="tgl_awal"
                       value="<?= htmlspecialchars($tglAwal) ?>"
                       class="filter-input">
            </div>

            <!-- Tanggal Akhir -->
            <div>
                <label class="filter-label">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir"
                       value="<?= htmlspecialchars($tglAkhir) ?>"
                       class="filter-input">
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3" style="padding-top:12px;border-top:1px solid #f3f4f6;">
            <div class="flex items-center gap-2">
                <span style="font-size:0.72rem;color:#9ca3af;font-weight:600;">Filter Cepat:</span>
                <a href="riwayat.php?tgl_awal=<?= date('Y-m-d') ?>&tgl_akhir=<?= date('Y-m-d') ?>" class="quick-filter-btn">
                    <i class="bi bi-sun"></i> Hari Ini
                </a>
                <a href="riwayat.php?tgl_awal=<?= date('Y-m-d', strtotime('-7 days')) ?>&tgl_akhir=<?= date('Y-m-d') ?>" class="quick-filter-btn">
                    <i class="bi bi-calendar-week"></i> 7 Hari
                </a>
                <a href="riwayat.php?tgl_awal=<?= date('Y-m-01') ?>&tgl_akhir=<?= date('Y-m-t') ?>" class="quick-filter-btn">
                    <i class="bi bi-calendar-month"></i> Bulan Ini
                </a>
            </div>
            <div class="flex items-center gap-2">
                <a href="riwayat.php" style="font-size:0.8rem;color:#6b7280;font-weight:600;text-decoration:none;padding:8px 14px;border-radius:10px;background:#f3f4f6;transition:all 0.2s;" onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">
                    <i class="bi bi-x-circle"></i> Bersihkan
                </a>
                <button type="submit" style="display:inline-flex;align-items:center;gap:6px;padding:9px 22px;border-radius:12px;background:#16a34a;color:#fff;font-size:0.82rem;font-weight:800;border:none;cursor:pointer;box-shadow:0 4px 12px rgba(22,163,74,0.25);transition:all 0.2s;"
                        onmouseover="this.style.background='#15803d'"
                        onmouseout="this.style.background='#16a34a'">
                    <i class="bi bi-search"></i> Terapkan Filter
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ============================
     HASIL DATA
============================ -->
<?php if (empty($groupedHistory)): ?>
<div class="empty-state">
    <div class="empty-icon">
        <i class="bi bi-clipboard2-check"></i>
    </div>
    <h3 style="font-size:1.15rem;font-weight:800;color:#111827;margin:0 0 8px;">
        Tidak Ada Data Riwayat
    </h3>
    <p style="font-size:0.875rem;color:#9ca3af;max-width:420px;margin:0 auto 1.5rem;">
        <?php if ($hasFilter): ?>
            Tidak ada riwayat obat yang cocok dengan filter pencarian Anda. Coba ubah atau reset parameter filter.
        <?php else: ?>
            Belum ada resep yang diproses dengan status <strong>'Diberikan'</strong>. Resep yang telah diserahkan di menu
            <a href="index.php" style="color:#16a34a;font-weight:700;">Antrian Resep</a> akan muncul di sini.
        <?php endif; ?>
    </p>
    <?php if ($hasFilter): ?>
    <a href="riwayat.php" style="display:inline-flex;align-items:center;gap:6px;padding:9px 20px;border-radius:12px;background:#dcfce7;color:#15803d;font-size:0.82rem;font-weight:700;text-decoration:none;">
        <i class="bi bi-arrow-counterclockwise"></i> Bersihkan Filter
    </a>
    <?php endif; ?>
</div>

<?php else: ?>

<!-- Jumlah hasil -->
<div class="flex items-center justify-between mb-4">
    <div class="flex items-center gap-2">
        <span style="width:8px;height:8px;border-radius:50%;background:#16a34a;display:inline-block;"></span>
        <p style="font-size:0.82rem;color:#6b7280;font-weight:600;">
            Menampilkan <strong style="color:#111827;"><?= count($groupedHistory) ?> resep</strong>
            dari <strong style="color:#111827;"><?= count($uniquePasien) ?> pasien</strong>
        </p>
    </div>
    <?php if ($hasFilter): ?>
    <a href="riwayat.php" style="font-size:0.75rem;color:#16a34a;font-weight:700;text-decoration:none;">
        <i class="bi bi-x"></i> Hapus filter
    </a>
    <?php endif; ?>
</div>

<div style="display:flex;flex-direction:column;gap:1.25rem;">
    <?php foreach ($groupedHistory as $id_rm => $rows):
        $header = $rows[0];
        $totalBiayaResep = 0;
        foreach ($rows as $r) {
            $totalBiayaResep += ((int)$r['jumlah'] * (float)$r['harga']);
        }
        $umur = '';
        if (!empty($header['tanggal_lahir'])) {
            $tl = new DateTime($header['tanggal_lahir']);
            $now = new DateTime();
            $umur = $tl->diff($now)->y . ' th';
        }
    ?>

    <div class="recipe-card">
        <!-- CARD HEADER -->
        <div class="recipe-card-header">
            <div class="flex items-center gap-3 flex-wrap">
                <!-- RM Badge & Icon -->
                <div style="width:42px;height:42px;border-radius:14px;background:#16a34a;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.1rem;flex-shrink:0;box-shadow:0 4px 12px rgba(22,163,74,0.25);">
                    <i class="bi bi-file-earmark-medical"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="rm-badge">
                            <i class="bi bi-hash"></i>RM-<?= str_pad($id_rm, 5, '0', STR_PAD_LEFT) ?>
                        </span>
                        <span style="font-size:0.7rem;color:#6b7280;">
                            <i class="bi bi-clock mr-1"></i><?= date('d M Y, H:i', strtotime($header['created_at'])) ?> WITA
                        </span>
                    </div>
                    <p style="font-size:1rem;font-weight:800;color:#111827;margin:4px 0 0;">
                        <?= htmlspecialchars($header['nama_pasien']) ?>
                        <?php if ($umur): ?><span style="font-size:0.75rem;color:#9ca3af;font-weight:500;">&nbsp;• <?= $umur ?></span><?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="info-chip">
                    <i class="bi bi-building-fill-cross"></i>
                    <?= htmlspecialchars($header['nama_poli'] ?? 'Poli Umum') ?>
                </span>
                <span class="info-chip">
                    <i class="bi bi-person-badge"></i>
                    dr. <?= htmlspecialchars($header['nama_dokter'] ?? 'Dokter Pemeriksa') ?>
                </span>
                <span class="info-chip">
                    <i class="bi bi-clipboard2-pulse"></i>
                    <?= htmlspecialchars($header['diagnosis'] ?: 'Rawat Jalan') ?>
                </span>
                <button type="button"
                    onclick="openSlipModal(<?= htmlspecialchars(json_encode([
                        'id_rm'       => $id_rm,
                        'nama_pasien' => $header['nama_pasien'],
                        'nik'         => $header['nik'],
                        'gender'      => $header['jenis_kelamin'],
                        'poli'        => $header['nama_poli'] ?? 'Poli Umum',
                        'dokter'      => $header['nama_dokter'] ?? 'Dokter Pemeriksa',
                        'diagnosis'   => $header['diagnosis'],
                        'waktu'       => date('d/m/Y H:i', strtotime($header['created_at'])),
                        'items'       => $rows,
                        'total_biaya' => $totalBiayaResep
                    ])) ?>)"
                    class="slip-btn">
                    <i class="bi bi-receipt"></i> Cetak Slip
                </button>
            </div>
        </div>

        <!-- TABEL OBAT -->
        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="text-align:left;">Nama Obat & Kategori</th>
                        <th style="text-align:left;">Dosis / Aturan Pakai</th>
                        <th style="text-align:center;">Jumlah</th>
                        <th style="text-align:right;">Harga Satuan</th>
                        <th style="text-align:right;">Subtotal</th>
                        <th style="text-align:center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $item):
                        $subtotal = (int)$item['jumlah'] * (float)$item['harga'];
                    ?>
                    <tr>
                        <td>
                            <p style="font-weight:700;color:#111827;margin:0 0 3px;"><?= htmlspecialchars($item['nama_obat']) ?></p>
                            <div style="display:flex;align-items:center;gap:6px;">
                                <span class="cat-badge"><?= htmlspecialchars($item['kategori'] ?? 'Obat') ?></span>
                                <span style="font-size:0.68rem;color:#9ca3af;">Satuan: <?= htmlspecialchars($item['satuan']) ?></span>
                            </div>
                        </td>
                        <td style="color:#6b7280;">
                            <?= !empty($item['dosis']) ? htmlspecialchars($item['dosis']) : '<span style="color:#d1d5db;font-style:italic;">Sesuai anjuran dokter</span>' ?>
                        </td>
                        <td style="text-align:center;">
                            <span class="qty-badge"><?= $item['jumlah'] ?> <?= htmlspecialchars($item['satuan']) ?></span>
                        </td>
                        <td style="text-align:right;color:#6b7280;font-weight:600;">
                            Rp <?= number_format($item['harga'], 0, ',', '.') ?>
                        </td>
                        <td style="text-align:right;font-weight:800;color:#111827;">
                            Rp <?= number_format($subtotal, 0, ',', '.') ?>
                        </td>
                        <td style="text-align:center;">
                            <span class="status-badge">
                                <i class="bi bi-check-circle-fill"></i> Selesai
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align:right;font-weight:700;color:#374151;font-size:0.78rem;text-transform:uppercase;letter-spacing:0.04em;">
                            <i class="bi bi-calculator mr-1 text-green-600"></i> Total Estimasi Nilai Resep:
                        </td>
                        <td style="text-align:right;font-weight:900;font-size:1rem;color:#16a34a;">
                            Rp <?= number_format($totalBiayaResep, 0, ',', '.') ?>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <?php endforeach; ?>
</div>

<?php endif; ?>


<!-- ============================
     MODAL SLIP RESEP
============================ -->
<div id="slipModal" class="modal-overlay" onclick="if(event.target===this) closeSlipModal()">
    <div class="modal-box">
        <!-- MODAL HEADER -->
        <div class="modal-header">
            <div class="flex items-center gap-3">
                <div style="width:40px;height:40px;border-radius:10px;background:rgba(223,159,26,0.18);border:1px solid rgba(223,159,26,0.45);display:flex;align-items:center;justify-content:center;font-size:1.15rem;color:#fbbf24;">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>
                <div>
                    <h3 style="color:#fff;font-weight:800;font-size:1rem;margin:0;">Bukti Penyerahan Obat Farmasi</h3>
                    <p style="color:#a7f3d0;font-size:0.72rem;margin:0;">Instalasi Farmasi &mdash; Standar Pelayanan Kefarmasian RS</p>
                </div>
            </div>
            <button class="modal-close" onclick="closeSlipModal()">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <!-- MODAL BODY -->
        <div id="printableSlip" style="padding:1.5rem;overflow-y:auto;max-height:74vh;background:#ffffff;color:#0f172a;">

            <!-- KOP RESMI STANDAR RUMAH SAKIT (KOTAK TEGAS) -->
            <div style="border:2px solid #0f172a;display:flex;align-items:stretch;justify-content:space-between;margin-bottom:12px;background:#ffffff;">
                <div style="flex:1;display:flex;align-items:center;gap:12px;padding:10px 12px;">
                    <img src="../assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width:52px;height:52px;object-fit:contain;flex-shrink:0;">
                    <div style="text-align:left;">
                        <div style="font-size:0.65rem;font-weight:700;color:#334155;text-transform:uppercase;letter-spacing:0.05em;">Pemerintah Kota Makassar &bull; Dinas Kesehatan</div>
                        <div style="font-size:1.05rem;font-weight:900;text-transform:uppercase;letter-spacing:0.02em;color:#063b2c;margin:1px 0;">UPTD PUSKESMAS MAKASSAR</div>
                        <div style="font-size:0.65rem;color:#334155;line-height:1.35;">
                            Jl. Veteran Selatan No. 128, Kota Makassar &bull; Telp. (0411) 852 999<br>
                            <strong>Instalasi Farmasi &amp; Apotek</strong> &bull; Standar Kemenkes RI
                        </div>
                    </div>
                </div>
                <div style="width:190px;border-left:2px solid #0f172a;display:flex;flex-direction:column;font-size:0.66rem;flex-shrink:0;">
                    <div style="background:#063b2c;color:#ffffff;font-weight:800;padding:4px 8px;display:flex;justify-content:space-between;border-bottom:1.5px solid #0f172a;text-transform:uppercase;">
                        <span>Slip Farmasi</span>
                        <span style="color:#fbbf24;">FM-FRM-02</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:4px 8px;border-bottom:1px solid #94a3b8;">
                        <span style="color:#475569;font-weight:600;">No. RM</span>
                        <strong id="slipKopRM" style="font-family:monospace;color:#063b2c;">-</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:4px 8px;border-bottom:1px solid #94a3b8;">
                        <span style="color:#475569;font-weight:600;">Unit</span>
                        <strong style="color:#0f172a;">Apotek Rawat Jalan</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:4px 8px;">
                        <span style="color:#475569;font-weight:600;">Status</span>
                        <strong style="color:#059669;">DISERAHKAN</strong>
                    </div>
                </div>
            </div>

            <!-- JUDUL SLIP -->
            <div style="text-align:center;padding:6px 10px;background:#f0fdf4;border-top:2px solid #063b2c;border-bottom:2px solid #063b2c;margin-bottom:12px;">
                <div style="font-size:0.86rem;font-weight:900;text-transform:uppercase;color:#063b2c;letter-spacing:0.04em;">
                    BUKTI PENYERAHAN OBAT &amp; RINCIAN PELAYANAN FARMASI
                </div>
            </div>

            <!-- DETAIL PASIEN (TABEL GRID RS) -->
            <table style="width:100%;border-collapse:collapse;font-size:0.75rem;margin-bottom:12px;">
                <tr>
                    <td style="width:20%;padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">No. Rekam Medis</td>
                    <td style="width:30%;padding:5px 8px;border:1px solid #cbd5e1;font-family:monospace;font-weight:800;color:#063b2c;" id="slipRM">-</td>
                    <td style="width:20%;padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">Poli / Unit</td>
                    <td style="width:30%;padding:5px 8px;border:1px solid #cbd5e1;font-weight:700;color:#0f172a;" id="slipPoli">-</td>
                </tr>
                <tr>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">Nama Pasien</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;font-weight:800;text-transform:uppercase;color:#0f172a;" id="slipPasien">-</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">Dokter DPJP</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;font-weight:700;color:#0f172a;" id="slipDokter">-</td>
                </tr>
                <tr>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">NIK Pasien</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;font-family:monospace;color:#334155;" id="slipNIK">-</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;background:#f8fafc;color:#475569;font-weight:700;">Waktu Serah</td>
                    <td style="padding:5px 8px;border:1px solid #cbd5e1;color:#334155;" id="slipWaktu">-</td>
                </tr>
            </table>

            <!-- TABEL OBAT SLIP -->
            <table style="width:100%;border-collapse:collapse;font-size:0.76rem;margin-bottom:12px;">
                <thead>
                    <tr style="background:#063b2c;color:#ffffff;">
                        <th style="padding:7px 9px;text-align:left;font-weight:700;border:1px solid #04281d;text-transform:uppercase;font-size:0.7rem;">Nama Sediaan Obat</th>
                        <th style="padding:7px 9px;text-align:left;font-weight:700;border:1px solid #04281d;text-transform:uppercase;font-size:0.7rem;">Dosis / Aturan</th>
                        <th style="padding:7px 9px;text-align:center;font-weight:700;border:1px solid #04281d;text-transform:uppercase;font-size:0.7rem;">Jumlah</th>
                        <th style="padding:7px 9px;text-align:right;font-weight:700;border:1px solid #04281d;text-transform:uppercase;font-size:0.7rem;">Harga</th>
                        <th style="padding:7px 9px;text-align:right;font-weight:700;border:1px solid #04281d;text-transform:uppercase;font-size:0.7rem;">Subtotal</th>
                    </tr>
                </thead>
                <tbody id="slipTableBody">
                    <!-- Dynamic rows -->
                </tbody>
                <tfoot>
                    <tr style="background:#ecfdf5;border-top:2px solid #063b2c;">
                        <td colspan="4" style="padding:8px 10px;text-align:right;font-weight:800;color:#063b2c;border:1px solid #cbd5e1;text-transform:uppercase;font-size:0.73rem;">Total Estimasi Biaya Obat:</td>
                        <td id="slipTotal" style="padding:8px 10px;text-align:right;font-weight:900;color:#063b2c;font-size:0.88rem;border:1px solid #cbd5e1;">Rp 0</td>
                    </tr>
                </tfoot>
            </table>

            <!-- KETENTUAN -->
            <div style="background:#fffbeb;border:1px solid #fcd34d;border-left:4px solid #d97706;padding:10px 12px;margin-bottom:1.1rem;font-size:0.71rem;color:#92400e;">
                <strong><i class="bi bi-exclamation-triangle-fill mr-1"></i> Informasi &amp; Ketentuan Penggunaan Obat:</strong>
                <ul style="margin:4px 0 0;padding-left:16px;line-height:1.55;">
                    <li>Konsumsi obat sesuai aturan pakai pada etiket dan anjuran dokter/apoteker.</li>
                    <li>Habiskan antibiotik meskipun gejala sudah mereda untuk mencegah resistensi.</li>
                    <li>Simpan obat pada tempat sejuk, kering, dan jauhkan dari jangkauan anak-anak.</li>
                </ul>
            </div>

            <!-- TANDA TANGAN -->
            <div style="display:grid;grid-template-columns:1fr 1fr;text-align:center;font-size:0.74rem;padding-top:10px;border-top:1px solid #cbd5e1;">
                <div>
                    <p style="color:#475569;margin:0 0 4px;">Penerima Obat (Pasien / Keluarga)</p>
                    <div style="height:52px;border-bottom:1px solid #94a3b8;margin:0 24px;"></div>
                    <p style="font-weight:700;color:#0f172a;margin-top:4px;" id="slipTtdPasien">(....................................)</p>
                </div>
                <div>
                    <p style="color:#475569;margin:0 0 4px;">Petugas Farmasi / Apoteker</p>
                    <div style="height:52px;border-bottom:1px solid #94a3b8;margin:0 24px;"></div>
                    <p style="font-weight:700;color:#0f172a;margin-top:4px;">( <?= htmlspecialchars($_SESSION['username']) ?> )</p>
                </div>
            </div>
        </div>

        <!-- MODAL FOOTER -->
        <div style="background:#f8fafc;padding:0.9rem 1.5rem;border-top:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;">
            <button onclick="closeSlipModal()"
                style="padding:8px 18px;border-radius:8px;background:#e2e8f0;color:#334155;font-size:0.82rem;font-weight:700;border:none;cursor:pointer;transition:all 0.2s;"
                onmouseover="this.style.background='#cbd5e1'" onmouseout="this.style.background='#e2e8f0'">
                <i class="bi bi-x-circle mr-1"></i> Tutup
            </button>
            <button onclick="printSlipContent()"
                style="display:inline-flex;align-items:center;gap:7px;padding:9px 22px;border-radius:8px;background:linear-gradient(135deg,#063b2c 0%,#0a4d3a 100%);color:#fff;font-size:0.82rem;font-weight:800;border:1px solid rgba(223,159,26,0.45);cursor:pointer;box-shadow:0 4px 12px rgba(6,59,44,0.22);transition:all 0.2s;">
                <i class="bi bi-printer-fill" style="color:#fbbf24;"></i> Cetak Bukti Penyerahan
            </button>
        </div>
    </div>
</div>


<script>
function openSlipModal(data) {
    let rmStr = '#RM-' + String(data.id_rm).padStart(5, '0');
    document.getElementById('slipRM').innerText = rmStr;
    document.getElementById('slipKopRM').innerText = rmStr;
    document.getElementById('slipPasien').innerText = data.nama_pasien;
    document.getElementById('slipNIK').innerText = data.nik || '-';
    document.getElementById('slipPoli').innerText = data.poli;
    let dokterNama = (data.dokter || '-').trim();
    document.getElementById('slipDokter').innerText = /^dr/i.test(dokterNama) ? dokterNama : 'dr. ' + dokterNama;
    document.getElementById('slipWaktu').innerText = data.waktu + ' WITA';
    document.getElementById('slipTtdPasien').innerText = '( ' + data.nama_pasien + ' )';
    document.getElementById('slipTotal').innerText = 'Rp ' + Number(data.total_biaya).toLocaleString('id-ID');

    let tbody = document.getElementById('slipTableBody');
    tbody.innerHTML = '';

    data.items.forEach(function(item, idx) {
        let subtotal = Number(item.jumlah) * Number(item.harga);
        let tr = document.createElement('tr');
        tr.style.background = (idx % 2 === 1) ? '#f8fafc' : '#ffffff';
        tr.innerHTML = `
            <td style="padding:7px 9px;border:1px solid #cbd5e1;font-weight:700;color:#0f172a;">${escapeHtml(item.nama_obat)}<span style="display:block;font-size:0.64rem;color:#64748b;font-weight:500;">${escapeHtml(item.kategori || '')}</span></td>
            <td style="padding:7px 9px;border:1px solid #cbd5e1;color:#334155;">${escapeHtml(item.dosis || '-')}</td>
            <td style="padding:7px 9px;border:1px solid #cbd5e1;text-align:center;font-weight:800;color:#063b2c;">${item.jumlah} ${escapeHtml(item.satuan)}</td>
            <td style="padding:7px 9px;border:1px solid #cbd5e1;text-align:right;color:#334155;">Rp ${Number(item.harga).toLocaleString('id-ID')}</td>
            <td style="padding:7px 9px;border:1px solid #cbd5e1;text-align:right;font-weight:800;color:#0f172a;">Rp ${subtotal.toLocaleString('id-ID')}</td>
        `;
        tbody.appendChild(tr);
    });

    document.getElementById('slipModal').classList.add('active');
}

function closeSlipModal() {
    document.getElementById('slipModal').classList.remove('active');
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/[&<>"']/g, function(m) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[m];
    });
}

function printSlipContent() {
    let printContents = document.getElementById('printableSlip').innerHTML;
    let win = window.open('', '', 'height=750,width=860');
    win.document.write('<html><head><title>Slip Penyerahan Obat Farmasi</title>');
    win.document.write('<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">');
    win.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">');
    win.document.write('<style>*{font-family:"Plus Jakarta Sans",sans-serif;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}body{padding:24px;background:#fff;} @media print{body{padding:0;}}</style>');
    win.document.write('</head><body>');
    win.document.write(printContents);
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function() {
        win.print();
        win.close();
    }, 600);
}
</script>

<?php include '../includes/apoteker_footer.php'; ?>
