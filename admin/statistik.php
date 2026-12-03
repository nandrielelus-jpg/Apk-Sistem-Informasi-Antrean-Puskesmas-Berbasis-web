<?php
/**
 * Statistik Antrean — Dashboard Analitik Puskesmas Makassar
 * Menampilkan grafik dan ringkasan antrean harian, per poli, per status
 * Tema: Forest Green & Warm Gold Prestige
 */
require_once '../config/koneksi.php';

$pageTitle      = 'Statistik Antrean';
$pageBreadcrumb = 'Puskesmas &rsaquo; Laporan &rsaquo; Analitik & Statistik Antrean';
$currentPage    = 'statistik.php';

// ── Filter Rentang Tanggal ──
$filterBulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $filterBulan)) {
    $filterBulan = date('Y-m');
}
[$tahun, $bulan] = explode('-', $filterBulan);
$tglAwal  = "$tahun-$bulan-01";
$tglAkhir = date('Y-m-t', strtotime($tglAwal));

// ── 1. Total Antrean Bulan Ini ──
$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM antrean WHERE tanggal BETWEEN ? AND ?");
$stmtTotal->execute([$tglAwal, $tglAkhir]);
$totalBulan = (int)$stmtTotal->fetchColumn();

// ── 2. Statistik Per Status ──
$stmtStatus = $pdo->prepare("
    SELECT status, COUNT(*) AS jumlah
    FROM antrean
    WHERE tanggal BETWEEN ? AND ?
    GROUP BY status
    ORDER BY jumlah DESC
");
$stmtStatus->execute([$tglAwal, $tglAkhir]);
$statusData = $stmtStatus->fetchAll();

$statusMap = ['Menunggu' => 0, 'Diperiksa' => 0, 'Selesai' => 0, 'Batal' => 0];
foreach ($statusData as $row) {
    $statusMap[$row['status']] = (int)$row['jumlah'];
}

// ── 3. Antrean Per Poli (Bulan Ini) ──
$stmtPoli = $pdo->prepare("
    SELECT p.nama_poli, COUNT(a.id_antrean) AS jumlah
    FROM antrean a
    JOIN poli p ON a.id_poli = p.id_poli
    WHERE a.tanggal BETWEEN ? AND ?
    GROUP BY p.id_poli, p.nama_poli
    ORDER BY jumlah DESC
");
$stmtPoli->execute([$tglAwal, $tglAkhir]);
$poliData = $stmtPoli->fetchAll();

// ── 4. Tren Harian 30 Hari Terakhir ──
$stmtTren = $pdo->query("
    SELECT tanggal, COUNT(*) AS jumlah
    FROM antrean
    WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY tanggal
    ORDER BY tanggal ASC
");
$trenData = $stmtTren->fetchAll();

// ── 5. Top 5 Dokter Terbanyak Pasien (Bulan Ini) ──
$stmtDokter = $pdo->prepare("
    SELECT COALESCE(d.nama_dokter, 'Dokter Jaga') AS nama_dokter,
           p.nama_poli,
           COUNT(a.id_antrean) AS jumlah
    FROM antrean a
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    LEFT JOIN poli p ON a.id_poli = p.id_poli
    WHERE a.tanggal BETWEEN ? AND ?
    GROUP BY a.id_dokter, d.nama_dokter, p.nama_poli
    ORDER BY jumlah DESC
    LIMIT 5
");
$stmtDokter->execute([$tglAwal, $tglAkhir]);
$dokterData = $stmtDokter->fetchAll();

// ── 6. Antrean Hari Ini ──
$antreanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE()")->fetchColumn();
$selesaiHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Selesai'")->fetchColumn();
$menungguHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Menunggu'")->fetchColumn();
$diperiksaHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Diperiksa'")->fetchColumn();

// Format Tanggal Indonesia
$namaBulanIndo = [
    '01'=>'Januari', '02'=>'Februari', '03'=>'Maret', '04'=>'April',
    '05'=>'Mei', '06'=>'Juni', '07'=>'Juli', '08'=>'Agustus',
    '09'=>'September', '10'=>'Oktober', '11'=>'November', '12'=>'Desember'
];
$periodeText = ($namaBulanIndo[$bulan] ?? '') . ' ' . $tahun;

// Encode data untuk Chart.js
$jsPoliLabels   = json_encode(array_column($poliData, 'nama_poli'));
$jsPoliData     = json_encode(array_map('intval', array_column($poliData, 'jumlah')));
$jsTrenLabels   = json_encode(array_map(function($d) { return date('d M', strtotime($d)); }, array_column($trenData, 'tanggal')));
$jsTrenData     = json_encode(array_map('intval', array_column($trenData, 'jumlah')));

require_once '../includes/admin_header.php';
?>

<style>
/* ─── STYLING KHUSUS STATISTIK ANTREAN PRESTISIUS ─── */
.stats-header-banner {
    background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%);
    border-radius: 22px;
    padding: 26px 30px;
    color: #ffffff;
    margin-bottom: 24px;
    border: 1.5px solid rgba(223, 159, 26, 0.35);
    box-shadow: 0 12px 30px -6px rgba(6, 59, 44, 0.4);
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.stats-header-banner::after {
    content: '';
    position: absolute;
    right: -30px; top: -30px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(223, 159, 26, 0.18) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.banner-badge-gold {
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
.banner-title-cinzel {
    font-family: 'Cinzel', serif;
    font-size: 1.65rem;
    font-weight: 800;
    letter-spacing: 0.5px;
    color: #ffffff;
    line-height: 1.2;
}

/* 4 KPI CARDS STYLED */
.stat-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}
@media (max-width: 1024px) {
    .stat-kpi-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .stat-kpi-grid { grid-template-columns: 1fr; }
}

.stat-kpi-card {
    background: #ffffff;
    border-radius: 18px;
    padding: 20px 22px;
    border: 1.5px solid #e2e8f0;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    position: relative;
    overflow: hidden;
}
.stat-kpi-card:hover {
    transform: translateY(-3px);
    border-color: #df9f1a;
    box-shadow: 0 10px 25px rgba(6, 59, 44, 0.08);
}
.stat-kpi-icon {
    width: 44px; height: 44px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.25rem;
    flex-shrink: 0;
}

/* Filter Bar Modern */
.filter-card-bar {
    background: #ffffff;
    border-radius: 16px;
    padding: 14px 20px;
    border: 1.5px solid #e2e8f0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
    flex-wrap: wrap;
}

/* Chart Container Box */
.dash-white-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #e2e8f0;
    box-shadow: 0 4px 20px rgba(6, 59, 44, 0.04);
    padding: 22px 24px;
    transition: all 0.25s ease;
}
.dash-white-card:hover {
    border-color: rgba(223, 159, 26, 0.4);
    box-shadow: 0 8px 24px rgba(6, 59, 44, 0.08);
}

.table-stats-custom {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.85rem;
}
.table-stats-custom th {
    background: #f8fafc;
    color: #475569;
    font-weight: 800;
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 12px 16px;
    border-bottom: 1.5px solid #e2e8f0;
}
.table-stats-custom td {
    padding: 12px 16px;
    border-bottom: 1px solid #f1f5f9;
    color: #1e293b;
    vertical-align: middle;
}
.table-stats-custom tr:last-child td {
    border-bottom: none;
}
.table-stats-custom tr:hover td {
    background: #f8fafc;
}
</style>

<!-- ══════════════════════════════════════════════════════════
     1. HERO COMMAND BANNER (FOREST GREEN & GOLD)
══════════════════════════════════════════════════════════ -->
<div class="stats-header-banner">
    <div>
        <div class="banner-badge-gold">
            <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
            <span>ANALITIK EKSEKUTIF &amp; METRIK PELAYANAN</span>
        </div>
        <h1 class="banner-title-cinzel">
            Statistik Antrean &amp; Kunjungan Pasien
        </h1>
        <p class="text-sm text-emerald-100 mt-1 max-w-2xl leading-relaxed">
            Pantau performa layanan rawat jalan, sebaran antrean per poliklinik, efisiensi dokter, dan tren harian secara komprehensif untuk periode <strong><?= $periodeText ?></strong>.
        </p>
        <div class="flex items-center gap-3 pt-2 text-xs text-emerald-200 font-bold flex-wrap">
            <span class="flex items-center gap-1.5"><i class="bi bi-calendar-check-fill text-amber-400"></i> Periode Terpilih: <?= $periodeText ?></span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-people-fill text-amber-400"></i> <?= number_format($totalBulan) ?> Total Pasien Bulan Ini</span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-broadcast text-emerald-400 animate-pulse"></i> Data Real-Time</span>
        </div>
    </div>
    <div class="flex items-center gap-3 flex-shrink-0">
        <a href="cetak_laporan.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn-gold-action" title="Cetak Rekap Laporan Resmi">
            <i class="bi bi-printer-fill"></i>
            <span>Cetak Rekap Laporan</span>
        </a>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     2. FILTER PERIODE BULAN
══════════════════════════════════════════════════════════ -->
<div class="filter-card-bar">
    <form method="GET" class="flex items-center gap-3 flex-wrap">
        <div class="flex items-center gap-2 text-xs font-bold text-slate-700">
            <i class="bi bi-calendar3 text-emerald-700 text-sm"></i>
            <span>PILIH PERIODE:</span>
        </div>
        <input type="month" id="bulan" name="bulan"
               value="<?= htmlspecialchars($filterBulan) ?>"
               max="<?= date('Y-m') ?>"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 text-xs font-bold focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:bg-white transition-all cursor-pointer">
        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-800 hover:bg-emerald-900 text-white text-xs font-extrabold shadow-sm transition-all inline-flex items-center gap-1.5 cursor-pointer">
            <i class="bi bi-funnel-fill text-amber-400"></i>
            <span>Terapkan Filter</span>
        </button>
        <?php if ($filterBulan !== date('Y-m')): ?>
            <a href="statistik.php" class="text-xs font-bold text-slate-500 hover:text-emerald-800 inline-flex items-center gap-1 transition-colors">
                <i class="bi bi-arrow-counterclockwise"></i> Reset ke Bulan Ini
            </a>
        <?php endif; ?>
    </form>
    <div class="text-xs font-bold text-slate-400">
        Menampilkan ringkasan data tanggal <strong><?= date('d M Y', strtotime($tglAwal)) ?></strong> s/d <strong><?= date('d M Y', strtotime($tglAkhir)) ?></strong>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     3. 4 KARTU METRIK EKSEKUTIF (HARI INI & PERIODE)
══════════════════════════════════════════════════════════ -->
<div class="stat-kpi-grid">
    <!-- Card 1: Total Bulan Ini -->
    <div class="stat-kpi-card">
        <div>
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Total Antrean Bulan Ini</span>
                <div class="stat-kpi-icon bg-emerald-50 text-emerald-800 border border-emerald-200">
                    <i class="bi bi-calendar2-range-fill"></i>
                </div>
            </div>
            <div class="text-3xl font-black text-slate-900"><?= number_format($totalBulan) ?></div>
            <p class="text-xs text-slate-500 mt-2">Seluruh loket poliklinik terdaftar</p>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="font-bold text-emerald-700"><i class="bi bi-check-circle-fill"></i> <?= number_format($statusMap['Selesai']) ?> Selesai</span>
            <span class="text-slate-400 font-medium"><?= $totalBulan > 0 ? round(($statusMap['Selesai'] / $totalBulan) * 100) : 0 ?>% Rasio</span>
        </div>
    </div>

    <!-- Card 2: Antrean Hari Ini -->
    <div class="stat-kpi-card">
        <div>
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Antrean Hari Ini</span>
                <div class="stat-kpi-icon bg-amber-50 text-amber-700 border border-amber-200">
                    <i class="bi bi-ticket-detailed-fill"></i>
                </div>
            </div>
            <div class="text-3xl font-black text-slate-900"><?= number_format($antreanHariIni) ?></div>
            <p class="text-xs text-slate-500 mt-2"><?= date('d F Y') ?></p>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="font-bold text-amber-700"><i class="bi bi-hourglass-split"></i> <?= $menungguHariIni ?> Menunggu</span>
            <span class="font-bold text-blue-700"><i class="bi bi-heart-pulse"></i> <?= $diperiksaHariIni ?> Diperiksa</span>
        </div>
    </div>

    <!-- Card 3: Selesai Ditangani Hari Ini -->
    <div class="stat-kpi-card">
        <div>
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Selesai Layanan Hari Ini</span>
                <div class="stat-kpi-icon bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <i class="bi bi-clipboard2-check-fill"></i>
                </div>
            </div>
            <div class="text-3xl font-black text-slate-900"><?= number_format($selesaiHariIni) ?></div>
            <p class="text-xs text-slate-500 mt-2">Pemeriksaan dokter tuntas</p>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="font-bold text-emerald-800">
                <?= $antreanHariIni > 0 ? round(($selesaiHariIni / $antreanHariIni) * 100) : 100 ?>% Tuntas Hari Ini
            </span>
            <span class="text-emerald-600 font-extrabold">&bull; Siap Resep</span>
        </div>
    </div>

    <!-- Card 4: Status Pembatalan -->
    <div class="stat-kpi-card">
        <div>
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Batal / Tidak Hadir</span>
                <div class="stat-kpi-icon bg-rose-50 text-rose-700 border border-rose-200">
                    <i class="bi bi-x-circle-fill"></i>
                </div>
            </div>
            <div class="text-3xl font-black text-slate-900"><?= number_format($statusMap['Batal']) ?></div>
            <p class="text-xs text-slate-500 mt-2">Akumulasi pembatalan tiket bulan ini</p>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-rose-600 font-bold"><?= $totalBulan > 0 ? round(($statusMap['Batal'] / $totalBulan) * 100, 1) : 0 ?>% Rasio Batal</span>
            <span class="text-slate-400">Toleransi &lt; 5%</span>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     4. CHARTS: TREN 30 HARI & DONUT SEBARAN STATUS
══════════════════════════════════════════════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <!-- Chart Tren Harian 30 Hari (2 Kolom) -->
    <div class="lg:col-span-2 dash-white-card">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Tren Kunjungan 30 Hari Terakhir</h3>
                    <p class="text-xs text-slate-400">Fluktuasi jumlah pasien terdaftar di loket</p>
                </div>
            </div>
            <span class="text-xs font-bold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200">
                Aktivitas Harian
            </span>
        </div>
        <div style="height: 280px; position: relative;">
            <canvas id="chartTren30"></canvas>
        </div>
    </div>

    <!-- Donut Status Antrean (1 Kolom) -->
    <div class="dash-white-card flex flex-col justify-between">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center font-bold">
                    <i class="bi bi-pie-chart-fill"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Proporsi Status</h3>
                    <p class="text-xs text-slate-400"><?= $periodeText ?></p>
                </div>
            </div>
        </div>
        <div style="height: 190px; position: relative; margin-bottom: 12px;">
            <canvas id="chartStatusDonut"></canvas>
        </div>
        <div class="grid grid-cols-2 gap-2 text-xs pt-3 border-t border-slate-100">
            <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-emerald-600"></span>
                <span class="text-slate-600 font-bold">Selesai: <strong><?= $statusMap['Selesai'] ?></strong></span>
            </div>
            <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-amber-500"></span>
                <span class="text-slate-600 font-bold">Menunggu: <strong><?= $statusMap['Menunggu'] ?></strong></span>
            </div>
            <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-blue-600"></span>
                <span class="text-slate-600 font-bold">Diperiksa: <strong><?= $statusMap['Diperiksa'] ?></strong></span>
            </div>
            <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-rose-500"></span>
                <span class="text-slate-600 font-bold">Batal: <strong><?= $statusMap['Batal'] ?></strong></span>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     5. ANTREAN PER POLIKLINIK & TOP DOKTER TERSIBUK
══════════════════════════════════════════════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Bar Chart & Tabel Poli -->
    <div class="dash-white-card">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-teal-100 text-teal-800 flex items-center justify-center font-bold">
                    <i class="bi bi-hospital-fill"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Distribusi Kunjungan Per Poli</h3>
                    <p class="text-xs text-slate-400">Total akumulasi pasien pada periode <?= $periodeText ?></p>
                </div>
            </div>
        </div>
        <div style="height: 220px; position: relative; margin-bottom: 16px;">
            <canvas id="chartPoliBar"></canvas>
        </div>
        <div class="overflow-x-auto">
            <table class="table-stats-custom">
                <thead>
                    <tr>
                        <th>Poliklinik</th>
                        <th class="text-right">Total Pasien</th>
                        <th class="text-right">Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($poliData as $pd): 
                        $pct = $totalBulan > 0 ? round(($pd['jumlah'] / $totalBulan) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td class="font-bold text-slate-800">
                            <i class="bi bi-check2 text-emerald-700 mr-1.5"></i>
                            <?= htmlspecialchars($pd['nama_poli']) ?>
                        </td>
                        <td class="text-right font-black text-emerald-900"><?= number_format($pd['jumlah']) ?> Pasien</td>
                        <td class="text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                <?= $pct ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($poliData)): ?>
                    <tr><td colspan="3" class="text-center py-4 text-slate-400 text-xs">Belum ada kunjungan pada periode ini.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Top 5 Dokter Tersibuk -->
    <div class="dash-white-card">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold">
                    <i class="bi bi-award-fill"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">Top 5 Dokter Berdasarkan Penanganan</h3>
                    <p class="text-xs text-slate-400">Jumlah pasien ditangani periode <?= $periodeText ?></p>
                </div>
            </div>
            <a href="dokter_mgmt.php" class="text-xs font-extrabold text-emerald-800 hover:text-emerald-900">
                Kelola Dokter &rarr;
            </a>
        </div>
        <div class="space-y-3">
            <?php 
            $rank = 1;
            foreach ($dokterData as $dd): 
                $pctDok = $totalBulan > 0 ? round(($dd['jumlah'] / $totalBulan) * 100, 1) : 0;
            ?>
            <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/60 hover:bg-slate-50 transition-colors flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full <?= $rank === 1 ? 'bg-amber-400 text-emerald-950 font-black' : 'bg-slate-200 text-slate-700 font-bold' ?> flex items-center justify-center text-xs flex-shrink-0">
                        #<?= $rank++ ?>
                    </div>
                    <div>
                        <div class="text-sm font-extrabold text-slate-900"><?= htmlspecialchars($dd['nama_dokter']) ?></div>
                        <div class="text-xs text-slate-500 font-medium"><?= htmlspecialchars($dd['nama_poli'] ?? 'Poliklinik') ?></div>
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-sm font-black text-emerald-800"><?= number_format($dd['jumlah']) ?> <span class="text-xs font-normal text-slate-500">Pasien</span></div>
                    <div class="text-[11px] font-bold text-slate-400"><?= $pctDok ?>% kontribusi</div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($dokterData)): ?>
            <div class="text-center py-10 text-slate-400 text-xs">Belum ada riwayat penanganan dokter pada periode ini.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// ── 1. Chart Tren 30 Hari (Line Chart Hijau Tua & Emas) ──
const ctxTren = document.getElementById('chartTren30').getContext('2d');
new Chart(ctxTren, {
    type: 'line',
    data: {
        labels: <?= $jsTrenLabels ?>,
        datasets: [{
            label: 'Jumlah Antrean',
            data: <?= $jsTrenData ?>,
            borderColor: '#064e3b',
            backgroundColor: 'rgba(6, 78, 59, 0.08)',
            borderWidth: 2.5,
            fill: true,
            tension: 0.35,
            pointBackgroundColor: '#df9f1a',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#04241b',
                titleColor: '#df9f1a',
                bodyColor: '#ffffff',
                padding: 10,
                cornerRadius: 8
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10, weight: '600' }, color: '#64748b' }
            },
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(0, 0, 0, 0.04)' },
                ticks: { stepSize: 1, font: { size: 10, weight: '600' }, color: '#64748b' }
            }
        }
    }
});

// ── 2. Chart Donut Status ──
const ctxDonut = document.getElementById('chartStatusDonut').getContext('2d');
new Chart(ctxDonut, {
    type: 'doughnut',
    data: {
        labels: ['Selesai', 'Menunggu', 'Diperiksa', 'Batal'],
        datasets: [{
            data: [
                <?= $statusMap['Selesai'] ?>,
                <?= $statusMap['Menunggu'] ?>,
                <?= $statusMap['Diperiksa'] ?>,
                <?= $statusMap['Batal'] ?>
            ],
            backgroundColor: ['#059669', '#df9f1a', '#0284c7', '#ef4444'],
            borderWidth: 3,
            borderColor: '#ffffff',
            hoverOffset: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#04241b',
                bodyColor: '#ffffff',
                cornerRadius: 8
            }
        }
    }
});

// ── 3. Chart Bar Poliklinik ──
const ctxPoli = document.getElementById('chartPoliBar').getContext('2d');
new Chart(ctxPoli, {
    type: 'bar',
    data: {
        labels: <?= $jsPoliLabels ?>,
        datasets: [{
            label: 'Total Antrean',
            data: <?= $jsPoliData ?>,
            backgroundColor: [
                'rgba(6, 78, 59, 0.85)',
                'rgba(2, 132, 199, 0.85)',
                'rgba(223, 159, 26, 0.85)',
                'rgba(16, 185, 129, 0.85)',
                'rgba(99, 102, 241, 0.85)'
            ],
            borderRadius: 8,
            borderSkipped: false
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 11, weight: 'bold' }, color: '#334155' }
            },
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(0, 0, 0, 0.04)' },
                ticks: { stepSize: 1, font: { size: 10 }, color: '#64748b' }
            }
        }
    }
});
</script>

<?php include '../includes/admin_footer.php'; ?>
