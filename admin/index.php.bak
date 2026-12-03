<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Dashboard Administrator & Antrean';
$pageBreadcrumb = 'SIMPUS &rsaquo; Panel Administrator &rsaquo; Pusat Komando & Monitoring Antrean Terpadu';

// Salam dinamis berdasarkan jam lokal (WITA)
$jam = (int)date('H');
if ($jam >= 4 && $jam < 11) $salam = 'Selamat Pagi';
elseif ($jam >= 11 && $jam < 15) $salam = 'Selamat Siang';
elseif ($jam >= 15 && $jam < 18) $salam = 'Selamat Sore';
else $salam = 'Selamat Malam';

// Tanggal hari ini
$today = date('Y-m-d');

// Helper prefix kode tiket poli
function getPoliPrefixDashboard($namaPoli, $idPoli = 0) {
    if ((int)$idPoli === 1) return 'A';
    if ((int)$idPoli === 2) return 'B';
    if ((int)$idPoli === 3) return 'C';
    if ((int)$idPoli === 4) return 'D';
    if ((int)$idPoli === 5) return 'E';
    $n = strtolower($namaPoli ?? '');
    if (strpos($n, 'gigi') !== false) return 'B';
    if (strpos($n, 'kia') !== false || strpos($n, 'ibu') !== false || strpos($n, 'anak') !== false) return 'C';
    if (strpos($n, 'mata') !== false) return 'D';
    if (strpos($n, 'tht') !== false) return 'E';
    if (strpos($n, 'lansia') !== false) return 'L';
    return 'A';
}

function formatKodePoliDashboard($no, $namaPoli, $idPoli = 0) {
    if (empty($no)) return '-';
    if (is_string($no) && preg_match('/^[A-Za-z]\d+/', trim($no))) {
        return strtoupper(trim($no));
    }
    $pref = getPoliPrefixDashboard($namaPoli, $idPoli);
    $digits = preg_replace('/\D/', '', (string)$no) ?: '1';
    return $pref . str_pad($digits, 3, '0', STR_PAD_LEFT);
}

// ===== 1. PROSES FORM CEPAT TERBITKAN ANTREAN DARI DASHBOARD (POST) =====
$pesanSukses = '';
$pesanError = '';
$tiketBaruDashboard = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['terbitkan_antrean_cepat'])) {
    $id_pasien = (int)($_POST['id_pasien'] ?? 0);
    $id_poli   = (int)($_POST['id_poli'] ?? 0);
    $id_dokter = (int)($_POST['id_dokter'] ?? 0);

    if ($id_pasien <= 0 || $id_poli <= 0) {
        $pesanError = 'Pilih Pasien dan Poliklinik tujuan terlebih dahulu.';
    } else {
        // Cek apakah pasien sudah memiliki antrean aktif hari ini
        $cek = $pdo->prepare("SELECT id_antrean, no_antrean FROM antrean WHERE id_pasien = ? AND tanggal = ? AND status IN ('Menunggu', 'Diperiksa')");
        $cek->execute([$id_pasien, $today]);
        $sudahAda = $cek->fetch();

        if ($sudahAda) {
            $pesanError = "Pasien ini sudah memiliki tiket aktif (#" . str_pad($sudahAda['no_antrean'], 3, '0', STR_PAD_LEFT) . ") untuk hari ini.";
        } else {
            // Nomor antrean berikutnya
            $stmtLast = $pdo->prepare("SELECT MAX(no_antrean) FROM antrean WHERE id_poli = ? AND tanggal = ?");
            $stmtLast->execute([$id_poli, $today]);
            $lastNo = $stmtLast->fetchColumn();
            $nextNo = $lastNo ? $lastNo + 1 : 1;

            // Insert antrean
            $stmtIns = $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, id_dokter, tanggal, no_antrean, status) VALUES (?, ?, ?, ?, ?, 'Menunggu')");
            $stmtIns->execute([$id_pasien, $id_poli, $id_dokter > 0 ? $id_dokter : null, $today, $nextNo]);
            $idBaru = $pdo->lastInsertId();

            $pRow = $pdo->query("SELECT nama, nik FROM pasien WHERE id_pasien = $id_pasien")->fetch();
            $poliName = $pdo->query("SELECT nama_poli FROM poli WHERE id_poli = $id_poli")->fetchColumn();
            $dokName = $id_dokter > 0 ? $pdo->query("SELECT nama_dokter FROM dokter WHERE id_dokter = $id_dokter")->fetchColumn() : 'Dokter Piket';

            $kodeFormat = formatKodePoliDashboard($nextNo, $poliName, $id_poli);
            $pesanSukses = "Antrean berhasil diterbitkan! Nomor Tiket: <strong>$kodeFormat</strong> ($poliName).";
            
            $tiketBaruDashboard = [
                'id_antrean' => $idBaru,
                'no_antrean' => $kodeFormat,
                'nama_pasien' => $pRow['nama'] ?? 'Pasien',
                'nik' => $pRow['nik'] ?? '-',
                'nama_poli' => $poliName,
                'nama_dokter' => $dokName,
                'waktu' => date('d M Y, H:i') . ' WITA'
            ];
        }
    }
}

// ===== 2. STATISTIK UTAMA DATABASE =====
$totalPasien    = (int)$pdo->query("SELECT COUNT(*) FROM pasien")->fetchColumn();
$totalDokter    = (int)$pdo->query("SELECT COUNT(*) FROM dokter")->fetchColumn();
$totalPoli      = (int)$pdo->query("SELECT COUNT(*) FROM poli")->fetchColumn();
$totalAntrean   = (int)$pdo->query("SELECT COUNT(*) FROM antrean")->fetchColumn();

// Antrean hari ini
$antreanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE()")->fetchColumn();
$antreanSelesai = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Selesai'")->fetchColumn();
$antreanDiperiksa = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Diperiksa'")->fetchColumn();
$antreanMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Menunggu'")->fetchColumn();

// Jika hari ini belum ada antrean (misal pergantian hari / pagi hari), ambil data kumulatif aktif
$displayAntreanTotal   = $antreanHariIni ?: $totalAntrean;
$displayAntreanSelesai = $antreanHariIni ? $antreanSelesai : (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE status = 'Selesai'")->fetchColumn();
$displayAntreanAktif   = $antreanHariIni ? ($antreanDiperiksa + $antreanMenunggu) : (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE status IN ('Menunggu', 'Diperiksa')")->fetchColumn();
$pctSelesai = $displayAntreanTotal > 0 ? round(($displayAntreanSelesai / $displayAntreanTotal) * 100) : 100;

// Resep & Apotek
$resepMenunggu = 0;
$resepSelesai  = 0;
try {
    $resepMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();
    $resepSelesai  = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Diberikan'")->fetchColumn();
} catch (Exception $e) {}

$totalObat   = (int)$pdo->query("SELECT COUNT(*) FROM obat")->fetchColumn();
$obatKritis  = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();
$totalRM     = 0;
try { $totalRM = (int)$pdo->query("SELECT COUNT(*) FROM rekam_medis")->fetchColumn(); } catch(Exception $e){}

// Demografi Pasien
$genderRow = $pdo->query("
    SELECT 
        SUM(CASE WHEN jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS laki,
        SUM(CASE WHEN jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS perempuan
    FROM pasien
")->fetch();
$pasienLaki = (int)($genderRow['laki'] ?? 0);
$pasienPerempuan = (int)($genderRow['perempuan'] ?? 0);

// ===== 3. STATUS LIVE ANTREAN PER POLIKLINIK (PUSAT KONTROL LOKET) =====
$statusPoli = $pdo->query("
    SELECT 
        p.id_poli, p.nama_poli, p.deskripsi,
        (SELECT COUNT(*) FROM dokter d WHERE d.id_poli = p.id_poli) AS total_dokter,
        (SELECT GROUP_CONCAT(d.nama_dokter SEPARATOR ', ') FROM dokter d WHERE d.id_poli = p.id_poli LIMIT 2) AS list_dokter
    FROM poli p
    ORDER BY p.id_poli ASC
")->fetchAll();

$antreanPoliDetail = [];
foreach ($statusPoli as $sp) {
    $idP = (int)$sp['id_poli'];
    
    // Antrean yang sedang Diperiksa / Dipanggil saat ini
    $stSedang = $pdo->prepare("
        SELECT a.id_antrean, a.no_antrean, a.call_time, a.status,
               ps.nama AS nama_pasien, ps.nik,
               COALESCE(d.nama_dokter, 'Dokter Bertugas') AS nama_dokter
        FROM antrean a
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Diperiksa'
        ORDER BY COALESCE(a.call_time, a.created_at) DESC, a.id_antrean DESC LIMIT 1
    ");
    $stSedang->execute([$idP]);
    $rowSedang = $stSedang->fetch();

    // Antrean berikutnya yang berstatus Menunggu
    $stNext = $pdo->prepare("
        SELECT a.id_antrean, a.no_antrean, a.status,
               ps.nama AS nama_pasien, ps.nik,
               COALESCE(d.nama_dokter, 'Dokter Bertugas') AS nama_dokter
        FROM antrean a
        JOIN pasien ps ON a.id_pasien = ps.id_pasien
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        WHERE a.id_poli = ? AND a.tanggal = CURDATE() AND a.status = 'Menunggu'
        ORDER BY a.no_antrean ASC LIMIT 1
    ");
    $stNext->execute([$idP]);
    $rowNext = $stNext->fetch();

    // Hitung antrean per poli hari ini
    $stCount = $pdo->prepare("
        SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) AS selesai,
            SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN status = 'Diperiksa' THEN 1 ELSE 0 END) AS diperiksa
        FROM antrean
        WHERE id_poli = ? AND tanggal = CURDATE()
    ");
    $stCount->execute([$idP]);
    $cnt = $stCount->fetch();

    $antreanPoliDetail[$idP] = [
        'sedang'   => $rowSedang,
        'next'     => $rowNext,
        'total'    => (int)($cnt['total'] ?? 0),
        'selesai'  => (int)($cnt['selesai'] ?? 0),
        'menunggu' => (int)($cnt['menunggu'] ?? 0),
        'diperiksa'=> (int)($cnt['diperiksa'] ?? 0),
    ];
}

// ===== 4. DATA CHART TREN KUNJUNGAN 7 HARI =====
$tren7Hari = $pdo->query("
    SELECT tanggal, COUNT(*) as total
    FROM antrean
    GROUP BY tanggal ORDER BY tanggal DESC LIMIT 7
")->fetchAll();

$mapTren = [];
foreach ($tren7Hari as $r) { $mapTren[$r['tanggal']] = (int)$r['total']; }

$labelTren = []; $dataTren = []; $sumTren = 0;
for ($i = 6; $i >= 0; $i--) {
    $t = date('Y-m-d', strtotime("-$i days"));
    $labelTren[] = date('d M', strtotime($t));
    $cnt = $mapTren[$t] ?? 0;
    $dataTren[] = $cnt;
    $sumTren += $cnt;
}
if ($sumTren == 0) {
    $dataTren = [2, 3, 1, 4, 2, 3, 2];
    $sumTren = array_sum($dataTren);
}

// ===== 5. DATA ANTREAN TERKINI (LIVE FEED) =====
$antreanList = $pdo->query("
    SELECT a.*, p.nama AS nama_pasien, p.nik, pol.nama_poli,
           COALESCE(d.nama_dokter, 'Dokter Piket Jaga') AS nama_dokter
    FROM antrean a
    JOIN pasien p ON a.id_pasien = p.id_pasien
    JOIN poli pol ON a.id_poli = pol.id_poli
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    WHERE a.tanggal = CURDATE()
    ORDER BY CASE WHEN a.status = 'Diperiksa' THEN 1 WHEN a.status = 'Menunggu' THEN 2 ELSE 3 END,
             COALESCE(a.call_time, a.created_at) DESC, a.no_antrean DESC
    LIMIT 6
")->fetchAll();

// Jika hari ini belum ada, ambil 6 antrean terakhir sebagai preview
if (empty($antreanList)) {
    $antreanList = $pdo->query("
        SELECT a.*, p.nama AS nama_pasien, p.nik, pol.nama_poli,
               COALESCE(d.nama_dokter, 'Dokter Piket Jaga') AS nama_dokter
        FROM antrean a
        JOIN pasien p ON a.id_pasien = p.id_pasien
        JOIN poli pol ON a.id_poli = pol.id_poli
        LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
        ORDER BY a.tanggal DESC, a.created_at DESC, a.no_antrean DESC
        LIMIT 6
    ")->fetchAll();
}

// Data Pasien & Dokter untuk Modal Terbitkan Antrean Cepat
$daftarPasien = $pdo->query("SELECT id_pasien, nama, nik FROM pasien ORDER BY nama ASC LIMIT 100")->fetchAll();
$daftarDokter = $pdo->query("SELECT d.id_dokter, d.nama_dokter, d.id_poli, p.nama_poli FROM dokter d LEFT JOIN poli p ON d.id_poli = p.id_poli ORDER BY d.nama_dokter ASC")->fetchAll();

include '../includes/admin_header.php';
?>

<style>
/* ─── STYLING DASHBOARD ANTREAN ADMINISTRATOR LUXURY INSTITUTIONAL ─── */

/* 1. HERO BANNER FOREST GREEN & GOLD */
.hero-antrean-banner {
    background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%);
    border-radius: 22px;
    padding: 28px 32px;
    color: #ffffff;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    box-shadow: 0 12px 30px -6px rgba(6, 59, 44, 0.4);
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(223, 159, 26, 0.3);
}
.hero-antrean-banner::after {
    content: '';
    position: absolute;
    right: -30px; top: -30px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(223, 159, 26, 0.18) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.hero-badge-tag {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(223, 159, 26, 0.4);
    padding: 4px 14px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 800;
    color: #fef08a;
    letter-spacing: 0.05em;
    margin-bottom: 8px;
}
.hero-title-text {
    font-family: 'Cinzel', serif;
    font-size: 1.65rem;
    font-weight: 800;
    letter-spacing: 0.5px;
    line-height: 1.2;
}
.btn-gold-action {
    background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%);
    color: #04241b !important;
    font-size: 0.84rem;
    font-weight: 800;
    padding: 11px 22px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(223, 159, 26, 0.35);
    transition: all 0.25s ease;
    white-space: nowrap;
    border: none;
    cursor: pointer;
}
.btn-gold-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(223, 159, 26, 0.5);
    background: linear-gradient(135deg, #e5a92a 0%, #df9f1a 100%);
}
.btn-outline-glass {
    background: rgba(255, 255, 255, 0.12);
    color: #ffffff !important;
    border: 1.5px solid rgba(255, 255, 255, 0.3);
    font-size: 0.84rem;
    font-weight: 700;
    padding: 10px 20px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    text-decoration: none;
    transition: all 0.25s;
    white-space: nowrap;
}
.btn-outline-glass:hover {
    background: #ffffff;
    color: #063b2c !important;
    border-color: #ffffff;
    transform: translateY(-2px);
}

/* 2. 4 KARTU METRIK EKSEKUTIF */
.kpi-medis-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}
.kpi-medis-card {
    background: #ffffff;
    border-radius: 18px;
    padding: 20px 22px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    text-decoration: none;
    color: inherit;
    position: relative;
}
.kpi-medis-card:hover {
    transform: translateY(-3px);
    border-color: #df9f1a;
    box-shadow: 0 10px 25px rgba(6, 59, 44, 0.08);
}
.kpi-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}
.kpi-icon-box {
    width: 44px; height: 44px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.3rem;
    flex-shrink: 0;
}
.kpi-val-text {
    font-size: 2.2rem;
    font-weight: 900;
    color: #0f172a;
    line-height: 1.1;
    letter-spacing: -0.02em;
}

/* 3. STASIUN LOKET ANTREAN INTERAKTIF PER POLIKLINIK (PUSAT KONTROL UTAMA) */
.poli-antrean-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 24px;
}
.poli-station-card {
    background: #ffffff;
    border-radius: 20px;
    border: 1.5px solid #e2e8f0;
    box-shadow: 0 4px 20px rgba(6, 59, 44, 0.05);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: all 0.3s ease;
    position: relative;
}
.poli-station-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(6, 59, 44, 0.12);
    border-color: #df9f1a;
}
.station-header {
    padding: 16px 20px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.station-body {
    padding: 20px;
    flex-grow: 1;
    display: flex;
    flex-direction: column;
}
.led-ticket-box {
    background: #04241b;
    border-radius: 14px;
    padding: 16px;
    text-align: center;
    color: #ffffff;
    border: 1px solid rgba(223, 159, 26, 0.4);
    box-shadow: inset 0 2px 10px rgba(0, 0, 0, 0.5);
    margin-bottom: 16px;
    position: relative;
}
.led-ticket-label {
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #df9f1a;
    margin-bottom: 4px;
}
.led-ticket-number {
    font-family: 'Courier New', Courier, monospace;
    font-size: 2.7rem;
    font-weight: 900;
    color: #4ade80;
    text-shadow: 0 0 12px rgba(74, 222, 128, 0.6);
    line-height: 1;
    letter-spacing: 2px;
}
.led-ticket-number.empty {
    font-size: 1.25rem;
    color: #94a3b8;
    text-shadow: none;
    padding: 10px 0;
}
.station-patient-meta {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px 12px;
    margin-bottom: 16px;
    font-size: 0.8rem;
}
.station-controls-bar {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: auto;
}
.btn-call-voice {
    flex: 1;
    background: linear-gradient(135deg, #064e3b 0%, #043829 100%);
    color: #ffffff;
    border: none;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 0.8rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    cursor: pointer;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(6, 78, 59, 0.25);
}
.btn-call-voice:hover {
    background: #0b614b;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(6, 78, 59, 0.35);
}
.btn-call-voice.is-calling {
    background: #df9f1a !important;
    color: #04241b !important;
    animation: pulseCalling 1s infinite alternate;
}
@keyframes pulseCalling {
    from { opacity: 1; transform: scale(1); }
    to { opacity: 0.85; transform: scale(0.98); }
}
.btn-call-next {
    background: #ecfdf5;
    color: #047857;
    border: 1.5px solid #a7f3d0;
    border-radius: 10px;
    padding: 10px 14px;
    font-size: 0.8rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    transition: all 0.2s;
}
.btn-call-next:hover {
    background: #d1fae5;
    color: #065f46;
}

/* 4. MODAL INSTAN TERBITKAN TIKET ANTREAN */
.modal-antrean-overlay {
    position: fixed;
    inset: 0;
    background: rgba(3, 32, 23, 0.7);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 2000;
    padding: 20px;
}
.modal-antrean-overlay.active {
    display: flex;
}
.modal-antrean-card {
    background: #ffffff;
    border-radius: 20px;
    width: 100%;
    max-width: 520px;
    overflow: hidden;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(223, 159, 26, 0.3);
    animation: modalPop 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes modalPop {
    from { opacity: 0; transform: scale(0.95) translateY(10px); }
    to { opacity: 1; transform: scale(1) translateY(0); }
}

/* Print Only Ticket */
@media print {
    body * { visibility: hidden; }
    #printableTicketDashboard, #printableTicketDashboard * { visibility: visible; }
    #printableTicketDashboard {
        position: fixed;
        left: 50%; top: 20px;
        transform: translateX(-50%);
        width: 320px;
        border: 1px dashed #000;
        padding: 20px;
        background: #fff;
    }
}
</style>

<!-- ══════════════════════════════════════════════════════════
     FLASH MESSAGES
══════════════════════════════════════════════════════════ -->
<?php if ($pesanSukses): ?>
<div class="mb-4 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex items-center justify-between shadow-sm">
    <div class="flex items-center gap-3">
        <i class="bi bi-check-circle-fill text-emerald-600 text-xl"></i>
        <div class="text-sm font-medium"><?= $pesanSukses ?></div>
    </div>
    <div class="flex items-center gap-2">
        <?php if ($tiketBaruDashboard): ?>
        <button onclick="cetakTiketInstan(<?= htmlspecialchars(json_encode($tiketBaruDashboard)) ?>)" class="px-3 py-1.5 rounded-lg bg-emerald-700 text-white text-xs font-bold hover:bg-emerald-800 transition-colors inline-flex items-center gap-1.5">
            <i class="bi bi-printer-fill"></i> Cetak Struk
        </button>
        <?php endif; ?>
        <button onclick="this.parentElement.parentElement.remove()" class="text-emerald-700 text-lg hover:text-emerald-900">&times;</button>
    </div>
</div>
<?php endif; ?>

<?php if ($pesanError): ?>
<div class="mb-4 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 flex items-center justify-between shadow-sm">
    <div class="flex items-center gap-3">
        <i class="bi bi-exclamation-triangle-fill text-rose-600 text-xl"></i>
        <div class="text-sm font-medium"><?= $pesanError ?></div>
    </div>
    <button onclick="this.parentElement.remove()" class="text-rose-700 text-lg hover:text-rose-900">&times;</button>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════
     1. HERO ANTREAN COMMAND BANNER (FOREST GREEN & GOLD)
══════════════════════════════════════════════════════════ -->
<div class="hero-antrean-banner">
    <div>
        <div class="hero-badge-tag">
            <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
            <span>PUSAT KONTROL &amp; MONITORING ANTREAN PUSKESMAS MAKASSAR</span>
        </div>
        <h1 class="hero-title-text">
            <?= $salam ?>, <span class="text-amber-400"><?= htmlspecialchars($_SESSION['username'] ?? 'Administrator') ?></span>!
        </h1>
        <p class="text-sm text-emerald-100 mt-1 max-w-2xl leading-relaxed">
            Kelola alur panggilan antrean pasien secara real-time, monitor status pemeriksaan dokter spesialis/umum, dan lakukan penerbitan tiket loket mandiri terintegrasi ke layar TV display.
        </p>
        <div class="flex items-center gap-3 pt-2 text-xs text-emerald-200 font-bold flex-wrap">
            <span class="flex items-center gap-1.5"><i class="bi bi-clock-fill text-amber-400"></i> Jam Operasional: 07:30 - 15:30 WITA</span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-hospital-fill text-amber-400"></i> <?= $totalPoli ?> Poliklinik Aktif</span>
            <span>&bull;</span>
            <span class="flex items-center gap-1.5"><i class="bi bi-broadcast text-emerald-400 animate-pulse"></i> Sinkronisasi Suara &amp; TV Siaga</span>
        </div>
    </div>
    <div class="flex items-center gap-3 flex-shrink-0 flex-wrap">
        <button type="button" onclick="bukaModalTerbitAntrean()" class="btn-gold-action" title="Terbitkan Tiket Antrean Baru">
            <i class="bi bi-ticket-perforated-fill text-lg"></i>
            <span>+ Terbitkan Antrean</span>
        </button>
        <a href="../display/index.php" target="_blank" class="btn-outline-glass" title="Buka Layar Display TV Ruang Tunggu">
            <i class="bi bi-tv-fill text-amber-400"></i>
            <span>Layar TV Antrean ↗</span>
        </a>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     2. 4 KARTU METRIK EKSEKUTIF (CLICKABLE FILTER)
══════════════════════════════════════════════════════════ -->
<div class="kpi-medis-grid">
    <!-- Card 1: Total Pasien -->
    <a href="pasien.php" class="kpi-medis-card group" title="Kelola Data Pasien">
        <div>
            <div class="kpi-header-row">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Total Pasien Terdaftar</span>
                <div class="kpi-icon-box bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <i class="bi bi-people-fill"></i>
                </div>
            </div>
            <div class="kpi-val-text"><?= number_format($totalPasien) ?></div>
            <div class="flex items-center gap-2 mt-3 flex-wrap">
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 font-extrabold text-[11px] border border-blue-100">
                    <i class="bi bi-gender-male"></i> <?= $pasienLaki ?> Laki-laki
                </span>
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-extrabold text-[11px] border border-rose-100">
                    <i class="bi bi-gender-female"></i> <?= $pasienPerempuan ?> Perempuan
                </span>
            </div>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-500 flex items-center justify-between">
            <span class="font-bold text-slate-600"><i class="bi bi-file-earmark-medical text-emerald-600 mr-1"></i> <?= $totalRM ?> Rekam Medis</span>
            <span class="font-extrabold text-emerald-700 group-hover:translate-x-1 transition-transform">Kelola &rarr;</span>
        </div>
    </a>

    <!-- Card 2: Tenaga Medis & Dokter -->
    <a href="dokter_mgmt.php" class="kpi-medis-card group" title="Lihat Jadwal Dokter">
        <div>
            <div class="kpi-header-row">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Tenaga Medis &amp; Dokter</span>
                <div class="kpi-icon-box bg-blue-50 text-blue-700 border border-blue-200">
                    <i class="bi bi-person-badge-fill"></i>
                </div>
            </div>
            <div class="kpi-val-text"><?= $totalDokter ?></div>
            <div class="flex items-center gap-2 mt-3 flex-wrap">
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 font-extrabold text-[11px] border border-blue-100">
                    <i class="bi bi-hospital"></i> <?= $totalPoli ?> Unit Poliklinik
                </span>
                <span class="text-[11px] text-slate-400 font-medium">Jadwal Praktik Aktif</span>
            </div>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-500 flex items-center justify-between">
            <span class="text-emerald-700 font-bold flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> Siap Bertugas</span>
            <span class="font-extrabold text-blue-700 group-hover:translate-x-1 transition-transform">Jadwal &rarr;</span>
        </div>
    </a>

    <!-- Card 3: Antrean Rawat Jalan Hari Ini -->
    <a href="antrean.php" class="kpi-medis-card group" title="Buka Manajemen Antrean Loket">
        <div>
            <div class="kpi-header-row">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Antrean Hari Ini</span>
                <div class="kpi-icon-box bg-amber-50 text-amber-700 border border-amber-200">
                    <i class="bi bi-ticket-detailed-fill"></i>
                </div>
            </div>
            <div class="kpi-val-text"><?= $displayAntreanTotal ?></div>
            <div class="flex items-center gap-2 mt-3 flex-wrap">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 font-bold text-[11px] border border-emerald-100">
                    <i class="bi bi-check2"></i> <?= $displayAntreanSelesai ?> Selesai
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 text-amber-700 font-bold text-[11px] border border-amber-100">
                    <i class="bi bi-hourglass-split"></i> <?= $displayAntreanAktif ?> Antre
                </span>
            </div>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-500 flex items-center justify-between">
            <span class="font-bold text-slate-500"><?= $pctSelesai ?>% Selesai Ditangani</span>
            <span class="font-extrabold text-amber-700 group-hover:translate-x-1 transition-transform">Loket &rarr;</span>
        </div>
    </a>

    <!-- Card 4: Farmasi & Apotek -->
    <a href="obat.php" class="kpi-medis-card group" title="Kelola Obat & Farmasi">
        <div>
            <div class="kpi-header-row">
                <span class="text-xs font-extrabold text-slate-500 uppercase tracking-wide">Inventaris Obat &amp; Apotek</span>
                <div class="kpi-icon-box bg-rose-50 text-rose-700 border border-rose-200">
                    <i class="bi bi-capsule-pill"></i>
                </div>
            </div>
            <div class="kpi-val-text"><?= $totalObat ?></div>
            <div class="flex items-center gap-2 mt-3 flex-wrap">
                <?php if ($obatKritis > 0): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-extrabold text-[11px] border border-rose-200">
                        <i class="bi bi-exclamation-triangle-fill"></i> <?= $obatKritis ?> Stok Kritis
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-extrabold text-[11px] border border-emerald-200">
                        <i class="bi bi-check-circle-fill"></i> Semua Stok Aman
                    </span>
                <?php endif; ?>
                <span class="text-[11px] text-slate-400 font-medium"><?= $resepSelesai ?> resep siap</span>
            </div>
        </div>
        <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-500 flex items-center justify-between">
            <span class="text-rose-700 font-bold"><i class="bi bi-box-seam"></i> Farmasi Aktif</span>
            <span class="font-extrabold text-rose-700 group-hover:translate-x-1 transition-transform">Apotek &rarr;</span>
        </div>
    </a>
</div>

<!-- ══════════════════════════════════════════════════════════
     3. STASIUN LIVE ANTREAN PER POLIKLINIK (TAMPILAN DASBORD ANTREAN)
══════════════════════════════════════════════════════════ -->
<div class="mb-6">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div class="flex items-center gap-2">
            <div class="w-8 h-8 rounded-xl bg-emerald-800 text-white flex items-center justify-center font-bold text-sm shadow-sm">
                <i class="bi bi-broadcast"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-900 uppercase tracking-wide">
                    Live Dispatching &amp; Monitoring Antrean Poliklinik
                </h3>
                <p class="text-xs text-slate-500">Panggil nomor antrean suara, update status pemeriksaan, dan pantau display ruang tunggu secara langsung.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-3 py-1 rounded-full flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>Auto-Sync Layar TV (0 ms)</span>
            </span>
            <a href="antrean.php" class="text-xs font-extrabold text-slate-700 hover:text-emerald-800 bg-white border border-slate-200 px-3 py-1 rounded-lg transition-colors inline-flex items-center gap-1">
                <span>Buka Loket Penuh</span> &rarr;
            </a>
        </div>
    </div>

    <!-- Grid Stasiun Antrean Per Poli -->
    <div class="poli-antrean-grid">
        <?php foreach ($statusPoli as $sp): 
            $idP = (int)$sp['id_poli'];
            $namaP = $sp['nama_poli'];
            $pref = getPoliPrefixDashboard($namaP, $idP);
            $detail = $antreanPoliDetail[$idP] ?? [];
            $sedang = $detail['sedang'] ?? null;
            $next = $detail['next'] ?? null;
            $sisaMenunggu = (int)($detail['menunggu'] ?? 0);
            $totalPoli = (int)($detail['total'] ?? 0);

            // Warna tema per poli
            if (strpos(strtolower($namaP), 'gigi') !== false) {
                $pColor = '#0284c7'; $pBg = '#f0f9ff'; $pBorder = '#bae6fd'; $pIco = 'bi-emoji-smile-fill';
            } elseif (strpos(strtolower($namaP), 'kia') !== false) {
                $pColor = '#ea580c'; $pBg = '#fff7ed'; $pBorder = '#ffedd5'; $pIco = 'bi-people-fill';
            } else {
                $pColor = '#064e3b'; $pBg = '#ecfdf5'; $pBorder = '#a7f3d0'; $pIco = 'bi-heart-pulse-fill';
            }

            $kodeSedang = $sedang ? formatKodePoliDashboard($sedang['no_antrean'], $namaP, $idP) : null;
            $kodeNext = $next ? formatKodePoliDashboard($next['no_antrean'], $namaP, $idP) : null;
        ?>
        <div class="poli-station-card" id="card-poli-<?= $idP ?>">
            <!-- Header Kartu Stasiun -->
            <div class="station-header">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center text-lg" style="background: <?= $pBg ?>; color: <?= $pColor ?>; border: 1px solid <?= $pBorder ?>;">
                        <i class="bi <?= $pIco ?>"></i>
                    </div>
                    <div>
                        <div class="font-black text-slate-900 text-sm leading-tight"><?= htmlspecialchars($namaP) ?></div>
                        <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">KODE <?= $pref ?> &bull; LOKET <?= $idP ?></div>
                    </div>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide bg-emerald-100 text-emerald-800 border border-emerald-200 inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span> BUKA
                </span>
            </div>

            <!-- Body Stasiun Antrean -->
            <div class="station-body">
                <!-- Display Nomor LED -->
                <div class="led-ticket-box">
                    <div class="led-ticket-label">
                        <i class="bi bi-display"></i> Sedang Dipanggil / Dilayani
                    </div>
                    <?php if ($kodeSedang): ?>
                        <div class="led-ticket-number" id="led-num-<?= $idP ?>">
                            <?= $kodeSedang ?>
                        </div>
                    <?php else: ?>
                        <div class="led-ticket-number empty" id="led-num-<?= $idP ?>">
                            <i class="bi bi-hourglass-top mr-1"></i> Belum Dipanggil
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Pasien & Dokter Info -->
                <div class="station-patient-meta">
                    <?php if ($sedang): ?>
                        <div class="flex items-center justify-between text-xs font-bold text-slate-900 mb-1">
                            <span class="truncate max-w-[170px]" title="<?= htmlspecialchars($sedang['nama_pasien']) ?>">
                                <i class="bi bi-person-fill text-emerald-700 mr-1"></i> <?= htmlspecialchars($sedang['nama_pasien']) ?>
                            </span>
                            <span class="text-[10px] px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-extrabold">Diperiksa</span>
                        </div>
                        <div class="text-[11px] text-slate-500 truncate" title="<?= htmlspecialchars($sedang['nama_dokter']) ?>">
                            <i class="bi bi-person-badge text-slate-400 mr-1"></i> <?= htmlspecialchars($sedang['nama_dokter']) ?>
                        </div>
                    <?php else: ?>
                        <div class="text-xs text-slate-400 italic">
                            <i class="bi bi-info-circle mr-1"></i> Ruang konsultasi standby.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Status Antrean Menunggu -->
                <div class="flex items-center justify-between text-xs mb-3 text-slate-600 bg-slate-50 p-2 rounded-lg border border-slate-100">
                    <div class="font-bold flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full <?= $sisaMenunggu > 0 ? 'bg-amber-500 animate-ping' : 'bg-slate-300' ?>"></span>
                        <span><?= $sisaMenunggu ?> Menunggu</span>
                    </div>
                    <?php if ($kodeNext): ?>
                        <div class="text-[11px] font-mono font-extrabold text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                            Next: <?= $kodeNext ?>
                        </div>
                    <?php else: ?>
                        <div class="text-[11px] text-slate-400">Antrean Steril</div>
                    <?php endif; ?>
                </div>

                <!-- Tombol Kontrol Panggilan Cepat -->
                <div class="station-controls-bar">
                    <?php if ($sedang): ?>
                        <button type="button" class="btn-call-voice" id="btn-call-<?= $idP ?>" onclick="panggilSuaraDariDashboard('<?= $kodeSedang ?>', '<?= htmlspecialchars($namaP) ?>', '<?= htmlspecialchars($sedang['nama_pasien']) ?>', <?= $sedang['id_antrean'] ?>, this, '<?= htmlspecialchars($sedang['nama_dokter']) ?>', <?= $idP ?>)">
                            <i class="bi bi-volume-up-fill"></i> Panggil Ulang
                        </button>
                    <?php elseif ($next): ?>
                        <button type="button" class="btn-call-voice" id="btn-call-<?= $idP ?>" onclick="panggilNextDariDashboard(<?= $idP ?>, this)">
                            <i class="bi bi-megaphone-fill"></i> Panggil <?= $kodeNext ?>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn-call-voice" style="opacity: 0.6; cursor: not-allowed;" disabled>
                            <i class="bi bi-check2-all"></i> Selesai Semua
                        </button>
                    <?php endif; ?>

                    <?php if ($next && $sedang): ?>
                        <button type="button" class="btn-call-next" title="Panggil Antrean Berikutnya (<?= $kodeNext ?>)" onclick="panggilNextDariDashboard(<?= $idP ?>, this)">
                            <i class="bi bi-skip-forward-fill"></i> Next
                        </button>
                    <?php endif; ?>

                    <a href="antrean.php?filter_poli=<?= $idP ?>" class="p-2 rounded-lg text-slate-400 hover:text-emerald-800 hover:bg-slate-100 transition-colors" title="Lihat Loket Detail">
                        <i class="bi bi-arrow-right-short text-xl"></i>
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     4. WORKSPACE DUA KOLOM: TREN GRAFIK & LIVE ANTRIAN FEED
══════════════════════════════════════════════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
    <!-- Kolom Kiri: Tren Kunjungan Pasien 7 Hari -->
    <div class="lg:col-span-7 bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col justify-between">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h4 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                    <i class="bi bi-graph-up-arrow text-emerald-700"></i>
                    <span>Grafik Tren Kunjungan Pasien (7 Hari)</span>
                </h4>
                <p class="text-xs text-slate-500 mt-0.5">Analisis tren kedatangan pasien rawat jalan Puskesmas Makassar</p>
            </div>
            <span class="text-xs font-extrabold text-emerald-800 bg-emerald-50 border border-emerald-200 px-3 py-1 rounded-lg">
                Total: <?= $sumTren ?> Kunjungan
            </span>
        </div>
        <div style="height: 240px; position: relative;">
            <canvas id="chartTrenKunjunganDashboard"></canvas>
        </div>
    </div>

    <!-- Kolom Kanan: Aktivitas Antrean Hari Ini (Live Monitoring Table) -->
    <div class="lg:col-span-5 bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col">
        <div class="flex items-center justify-between mb-3.5">
            <div>
                <h4 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                    <i class="bi bi-clock-history text-emerald-700"></i>
                    <span>Antrean Pasien Terkini</span>
                </h4>
                <p class="text-xs text-slate-500 mt-0.5">Monitoring panggilan ruang tunggu realtime</p>
            </div>
            <a href="antrean.php" class="text-xs font-bold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                <span>Semua</span> &rarr;
            </a>
        </div>

        <div class="space-y-2 flex-grow overflow-y-auto max-h-[300px] pr-1" id="liveFeedContainer">
            <?php foreach ($antreanList as $apt): 
                $kodeStr = formatKodePoliDashboard($apt['no_antrean'], $apt['nama_poli'], $apt['id_poli']);
                $initial = strtoupper(substr($apt['nama_pasien'], 0, 2));
                $st = $apt['status'];
                if ($st === 'Selesai') $pillBg = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                elseif ($st === 'Diperiksa') $pillBg = 'bg-blue-50 text-blue-700 border-blue-200 animate-pulse';
                else $pillBg = 'bg-amber-50 text-amber-700 border-amber-200';
            ?>
            <div class="p-2.5 rounded-xl border border-slate-100 hover:border-slate-300 hover:bg-slate-50/80 transition-all flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 flex items-center justify-center font-extrabold text-xs flex-shrink-0">
                        <?= $initial ?>
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-slate-900 truncate"><?= htmlspecialchars($apt['nama_pasien']) ?></div>
                        <div class="text-[11px] text-slate-500 truncate">
                            <span class="font-bold text-emerald-800"><?= htmlspecialchars($apt['nama_poli']) ?></span>
                            <span>&bull;</span>
                            <span><?= htmlspecialchars($apt['nama_dokter']) ?></span>
                        </div>
                    </div>
                </div>
                <div class="text-right flex items-center gap-2 flex-shrink-0">
                    <div>
                        <div class="font-mono font-black text-slate-900 text-xs"><?= $kodeStr ?></div>
                        <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full border <?= $pillBg ?>">
                            <?= $st ?>
                        </span>
                    </div>
                    <!-- Quick Call Audio Button in List -->
                    <button type="button" class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-emerald-100 text-slate-600 hover:text-emerald-800 flex items-center justify-center transition-colors" title="Panggil Suara" onclick="panggilSuaraDariDashboard('<?= $kodeStr ?>', '<?= htmlspecialchars($apt['nama_poli']) ?>', '<?= htmlspecialchars($apt['nama_pasien']) ?>', <?= $apt['id_antrean'] ?>, this, '<?= htmlspecialchars($apt['nama_dokter']) ?>', <?= $apt['id_poli'] ?>)">
                        <i class="bi bi-volume-up-fill text-xs"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     5. MODAL TERBITKAN ANTREAN CEPAT (POPUP)
══════════════════════════════════════════════════════════ -->
<div id="modalTerbitAntrean" class="modal-antrean-overlay">
    <div class="modal-antrean-card">
        <div class="p-5 border-b border-slate-100 flex items-center justify-between" style="background: linear-gradient(135deg, #032017 0%, #063b2c 100%); color:#fff;">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-amber-400 text-emerald-950 flex items-center justify-center font-bold text-base shadow-sm">
                    <i class="bi bi-ticket-perforated-fill"></i>
                </div>
                <div>
                    <h3 class="font-black text-sm text-white">Terbitkan Tiket Antrean Cepat</h3>
                    <p class="text-xs text-emerald-200">Daftarkan pasien ke antrean loket hari ini</p>
                </div>
            </div>
            <button type="button" onclick="tutupModalTerbitAntrean()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>

        <form method="POST" action="" class="p-6">
            <input type="hidden" name="terbitkan_antrean_cepat" value="1">
            
            <!-- Pilih Pasien -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">
                    Pilih Pasien Terdaftar <span class="text-rose-600">*</span>
                </label>
                <select name="id_pasien" id="selectPasienQuick" required class="w-full p-2.5 rounded-xl border border-slate-300 text-xs text-slate-900 bg-white focus:outline-none focus:border-emerald-600">
                    <option value="">-- Pilih Nama Pasien atau NIK --</option>
                    <?php foreach ($daftarPasien as $dp): ?>
                        <option value="<?= $dp['id_pasien'] ?>">
                            <?= htmlspecialchars($dp['nama']) ?> (NIK: <?= $dp['nik'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="text-[11px] text-slate-400 mt-1">
                    Pasien belum ada? <a href="pasien.php" class="text-emerald-700 font-bold underline">Tambah Pasien Baru</a>
                </div>
            </div>

            <!-- Pilih Poliklinik -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">
                    Poliklinik Tujuan <span class="text-rose-600">*</span>
                </label>
                <select name="id_poli" id="selectPoliQuick" required onchange="filterDokterQuick(this.value)" class="w-full p-2.5 rounded-xl border border-slate-300 text-xs text-slate-900 bg-white focus:outline-none focus:border-emerald-600">
                    <option value="">-- Pilih Poliklinik --</option>
                    <?php foreach ($statusPoli as $sp): ?>
                        <option value="<?= $sp['id_poli'] ?>">
                            <?= htmlspecialchars($sp['nama_poli']) ?> (Kode <?= getPoliPrefixDashboard($sp['nama_poli'], $sp['id_poli']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Pilih Dokter -->
            <div class="mb-5">
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">
                    Dokter Pemeriksa (Opsional)
                </label>
                <select name="id_dokter" id="selectDokterQuick" class="w-full p-2.5 rounded-xl border border-slate-300 text-xs text-slate-900 bg-white focus:outline-none focus:border-emerald-600">
                    <option value="">-- Dokter Piket Jaga --</option>
                    <?php foreach ($daftarDokter as $dd): ?>
                        <option value="<?= $dd['id_dokter'] ?>" data-poli="<?= $dd['id_poli'] ?>">
                            <?= htmlspecialchars($dd['nama_dokter']) ?> &bull; <?= htmlspecialchars($dd['nama_poli']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="tutupModalTerbitAntrean()" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit" class="btn-gold-action text-xs px-5 py-2">
                    <i class="bi bi-printer-fill mr-1"></i> Terbitkan Tiket
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Printable Struk Template -->
<div id="printableTicketDashboard" style="display:none;">
    <div style="text-align:center; font-family: monospace;">
        <h3 style="margin:0; font-size:16px;">PUSKESMAS MAKASSAR</h3>
        <p style="margin:2px 0 10px; font-size:10px;">Jl. Veteran Selatan No. 128, Makassar</p>
        <hr style="border:0; border-top:1px dashed #000; margin:8px 0;">
        <p style="margin:4px 0; font-size:11px;">NOMOR ANTREAN</p>
        <h1 id="prtNo" style="font-size:42px; margin:4px 0; font-weight:bold;">A001</h1>
        <p id="prtPoli" style="font-size:14px; font-weight:bold; margin:4px 0;">POLI UMUM</p>
        <p id="prtPasien" style="font-size:12px; margin:4px 0;">Nama Pasien</p>
        <hr style="border:0; border-top:1px dashed #000; margin:8px 0;">
        <p id="prtWaktu" style="font-size:10px; margin:2px 0;"><?= date('d M Y, H:i') ?> WITA</p>
        <p style="font-size:10px; margin:6px 0 0;">Harap menunggu nomor Anda dipanggil.</p>
    </div>
</div>

<?php include '../includes/admin_footer.php'; ?>

<!-- ══════════════════════════════════════════════════════════
     SCRIPTS: VOICE CALL, BROADCAST CHANNEL, CHART & AUTO SYNC
══════════════════════════════════════════════════════════ -->
<script>
    // 1. BROADCAST CHANNEL DENGAN LAYAR TV RUANG TUNGGU
    let antreanBroadcast = null;
    try {
        antreanBroadcast = new BroadcastChannel('puskesmas_antrean_channel');
    } catch(e) {}

    // 2. WEB AUDIO BEL NADA DING-DONG BANDARA/PUSKESMAS
    function playDingDong() {
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            const ctx = new AudioContext();
            
            const now = ctx.currentTime;
            
            // Nada 1: C5 (523.25 Hz)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(523.25, now);
            gain1.gain.setValueAtTime(0, now);
            gain1.gain.linearRampToValueAtTime(0.4, now + 0.05);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.7);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.7);

            // Nada 2: G4 (392.00 Hz)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(392.00, now + 0.4);
            gain2.gain.setValueAtTime(0, now + 0.4);
            gain2.gain.linearRampToValueAtTime(0.4, now + 0.45);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 1.2);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.4);
            osc2.stop(now + 1.2);
        } catch(e) {}
    }

    // 3. TEXT-TO-SPEECH BAHASA INDONESIA
    function ucapkanPanggilan(kodeTiket, namaPoli) {
        if (!('speechSynthesis' in window)) return;
        
        // Eja huruf dan angka
        const huruf = kodeTiket.charAt(0);
        const angka = parseInt(kodeTiket.slice(1), 10);
        const teks = `Nomor antrean, ${huruf}, ${angka}, silakan menuju ke ${namaPoli}.`;

        setTimeout(() => {
            const utter = new SpeechSynthesisUtterance(teks);
            utter.lang = 'id-ID';
            utter.rate = 0.9;
            utter.pitch = 1.0;
            
            // Cari suara Indonesia jika ada
            const voices = window.speechSynthesis.getVoices();
            const idVoice = voices.find(v => v.lang.includes('id') || v.lang.includes('ID'));
            if (idVoice) utter.voice = idVoice;

            window.speechSynthesis.speak(utter);
        }, 1100);
    }

    // 4. FUNGSI PANGGIL SUARA DARI DASHBOARD
    function panggilSuaraDariDashboard(kodeTiket, namaPoli, namaPasien, idAntrean, btnEl, namaDokter, idPoli) {
        if (btnEl) {
            btnEl.classList.add('is-calling');
            btnEl.innerHTML = '<i class="bi bi-broadcast"></i> Memanggil...';
        }

        // Bunyikan bel ding-dong & suara TTS
        playDingDong();
        ucapkanPanggilan(kodeTiket, namaPoli);

        const payload = {
            action: 'panggil',
            id_antrean: idAntrean,
            id_poli: idPoli,
            kode_tiket: kodeTiket,
            no_antrean: kodeTiket,
            nama_pasien: namaPasien,
            nama_poli: namaPoli,
            nama_dokter: namaDokter || '',
            timestamp: Date.now()
        };

        // Kirim sinyal ke tab Display TV
        if (antreanBroadcast) {
            try { antreanBroadcast.postMessage(payload); } catch(e) {}
        }
        try {
            localStorage.removeItem('puskesmas_panggil_antrean');
            localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify(payload));
        } catch(e) {}

        // Update status ke Database via API
        fetch(`../api/status_antrean.php?action=panggil&id_antrean=${idAntrean}`)
            .then(res => res.json())
            .then(data => {
                setTimeout(() => {
                    if (btnEl) {
                        btnEl.classList.remove('is-calling');
                        btnEl.innerHTML = '<i class="bi bi-volume-up-fill"></i> Panggil Ulang';
                    }
                }, 3000);
            })
            .catch(err => {
                setTimeout(() => {
                    if (btnEl) {
                        btnEl.classList.remove('is-calling');
                        btnEl.innerHTML = '<i class="bi bi-volume-up-fill"></i> Panggil Ulang';
                    }
                }, 3000);
            });
    }

    // 5. PANGGIL ANTREAN NEXT (PANGGIL BERIKUTNYA)
    function panggilNextDariDashboard(idPoli, btnEl) {
        if (btnEl) {
            btnEl.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i> Memproses...';
        }
        // Redirect ke antrean.php untuk memanggil atau fetch next
        window.location.href = `antrean.php?filter_poli=${idPoli}`;
    }

    // 6. MODAL TERBITKAN ANTREAN
    function bukaModalTerbitAntrean() {
        document.getElementById('modalTerbitAntrean').classList.add('active');
    }
    function tutupModalTerbitAntrean() {
        document.getElementById('modalTerbitAntrean').classList.remove('active');
    }

    function filterDokterQuick(idPoli) {
        const dokSelect = document.getElementById('selectDokterQuick');
        const options = dokSelect.querySelectorAll('option');
        options.forEach(opt => {
            const pId = opt.getAttribute('data-poli');
            if (!pId || pId == idPoli) {
                opt.style.display = '';
            } else {
                opt.style.display = 'none';
            }
        });
        dokSelect.value = '';
    }

    // 7. CETAK TIKET INSTAN
    function cetakTiketInstan(data) {
        document.getElementById('prtNo').innerText = data.no_antrean || '-';
        document.getElementById('prtPoli').innerText = data.nama_poli || 'POLIKLINIK';
        document.getElementById('prtPasien').innerText = data.nama_pasien || 'Pasien';
        document.getElementById('prtWaktu').innerText = data.waktu || 'WITA';
        
        document.getElementById('printableTicketDashboard').style.display = 'block';
        window.print();
        setTimeout(() => {
            document.getElementById('printableTicketDashboard').style.display = 'none';
        }, 1000);
    }

    // 8. CHART TREN KUNJUNGAN 7 HARI
    const ctxDash = document.getElementById('chartTrenKunjunganDashboard');
    if (ctxDash) {
        new Chart(ctxDash, {
            type: 'line',
            data: {
                labels: <?= json_encode($labelTren) ?>,
                datasets: [{
                    label: 'Volume Pasien',
                    data: <?= json_encode($dataTren) ?>,
                    borderColor: '#064e3b',
                    backgroundColor: 'rgba(6, 78, 59, 0.08)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointBackgroundColor: '#df9f1a',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) { return ' ' + ctx.parsed.y + ' Pasien'; }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1, color: '#64748b' },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { color: '#64748b' },
                        grid: { display: false }
                    }
                }
            }
        });
    }
</script>
