<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Data Poliklinik';
$pageBreadcrumb = 'Puskesmas &rsaquo; Master Data &rsaquo; Data Poliklinik';

$msg_success = $msg_error = '';

// ===== PROSES TAMBAH =====
if (isset($_POST['tambah'])) {
    $nama = trim($_POST['nama_poli'] ?? '');
    $desk = trim($_POST['deskripsi'] ?? '');
    if ($nama === '') {
        $msg_error = 'Nama poliklinik tidak boleh kosong.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO poli (nama_poli, deskripsi) VALUES (?, ?)");
        $stmt->execute([$nama, $desk]);
        $msg_success = "Poliklinik <strong>" . htmlspecialchars($nama) . "</strong> berhasil ditambahkan.";
    }
}

// ===== PROSES EDIT =====
if (isset($_POST['edit'])) {
    $id   = (int)($_POST['id_poli'] ?? 0);
    $nama = trim($_POST['nama_poli'] ?? '');
    $desk = trim($_POST['deskripsi'] ?? '');
    if ($nama === '' || $id <= 0) {
        $msg_error = 'Nama poliklinik tidak boleh kosong.';
    } else {
        $pdo->prepare("UPDATE poli SET nama_poli=?, deskripsi=? WHERE id_poli=?")
            ->execute([$nama, $desk, $id]);
        $msg_success = "Data poliklinik <strong>" . htmlspecialchars($nama) . "</strong> berhasil diperbarui.";
    }
}

// ===== PROSES HAPUS =====
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    // Cek apakah ada dokter di poli ini
    $cek = $pdo->prepare("SELECT COUNT(*) FROM dokter WHERE id_poli = ?");
    $cek->execute([$id]);
    $jmlDokter = (int)$cek->fetchColumn();

    if ($jmlDokter > 0) {
        $msg_error = "Tidak dapat menghapus poliklinik karena masih memiliki <strong>$jmlDokter dokter</strong> terdaftar. Pindahkan atau hapus dokter terlebih dahulu.";
    } else {
        $pdo->prepare("DELETE FROM poli WHERE id_poli = ?")->execute([$id]);
        $msg_success = 'Poliklinik berhasil dihapus.';
    }
}

// ===== AMBIL SEMUA POLI BESERTA INFO DOKTER & ANTREAN HARI INI =====
$polis = $pdo->query("
    SELECT 
        p.*,
        COALESCE(doc.jumlah_dokter, 0) AS jumlah_dokter,
        doc.dokter_names,
        doc.dokter_details,
        COALESCE(ant.antrean_hari_ini, 0) AS antrean_hari_ini,
        COALESCE(ant.antrean_selesai, 0) AS antrean_selesai,
        COALESCE(ant.antrean_menunggu, 0) AS antrean_menunggu
    FROM poli p
    LEFT JOIN (
        SELECT 
            id_poli, 
            COUNT(id_dokter) AS jumlah_dokter,
            GROUP_CONCAT(nama_dokter ORDER BY nama_dokter ASC SEPARATOR ', ') AS dokter_names,
            GROUP_CONCAT(CONCAT(nama_dokter, ':::', COALESCE(NULLIF(jadwal, ''), 'Jadwal belum ditentukan')) ORDER BY nama_dokter ASC SEPARATOR '|||') AS dokter_details
        FROM dokter
        GROUP BY id_poli
    ) doc ON p.id_poli = doc.id_poli
    LEFT JOIN (
        SELECT 
            id_poli,
            COUNT(*) AS antrean_hari_ini,
            SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) AS antrean_selesai,
            SUM(CASE WHEN status = 'Menunggu' OR status = 'Diperiksa' THEN 1 ELSE 0 END) AS antrean_menunggu
        FROM antrean
        WHERE tanggal = CURDATE()
        GROUP BY id_poli
    ) ant ON p.id_poli = ant.id_poli
    ORDER BY p.nama_poli ASC
")->fetchAll();

// ===== STATISTIK OVERVIEW =====
$totalPoli = count($polis);
$totalDokter = (int)$pdo->query("SELECT COUNT(*) FROM dokter")->fetchColumn();
$totalAntreanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE()")->fetchColumn();
$totalAntreanSelesai = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status = 'Selesai'")->fetchColumn();

// Poli terpopuler bulan ini
$poliPopuler = $pdo->query("
    SELECT p.nama_poli, COUNT(a.id_antrean) AS total
    FROM antrean a
    JOIN poli p ON a.id_poli = p.id_poli
    WHERE MONTH(a.tanggal) = MONTH(CURDATE()) AND YEAR(a.tanggal) = YEAR(CURDATE())
    GROUP BY p.id_poli
    ORDER BY total DESC
    LIMIT 1
")->fetch();

$namaPoliPopuler = $poliPopuler ? $poliPopuler['nama_poli'] : ($polis[0]['nama_poli'] ?? 'Poli Umum');
$totalKunjunganPopuler = $poliPopuler ? $poliPopuler['total'] . ' Kunjungan' : 'Aktif Melayani';

// Helper Theme per Poliklinik
function getPoliTheme($nama_poli) {
    $nama = strtolower($nama_poli);
    if (strpos($nama, 'gigi') !== false) {
        return [
            'icon' => 'bi-emoji-smile-fill',
            'gradient' => 'linear-gradient(135deg, #06b6d4 0%, #0891b2 100%)',
            'bg_soft' => '#ecfeff',
            'color' => '#0891b2',
            'border' => '#a5f3fc',
            'tag' => 'POL-GGI',
            'sub' => 'Kesehatan Gigi & Mulut'
        ];
    } elseif (strpos($nama, 'kia') !== false || strpos($nama, 'anak') !== false || strpos($nama, 'ibu') !== false) {
        return [
            'icon' => 'bi-heart-pulse-fill',
            'gradient' => 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)',
            'bg_soft' => '#fff1f2',
            'color' => '#e11d48',
            'border' => '#fecdd3',
            'tag' => 'POL-KIA',
            'sub' => 'Kesehatan Ibu, Anak & Imunisasi'
        ];
    } elseif (strpos($nama, 'umum') !== false) {
        return [
            'icon' => 'bi-hospital-fill',
            'gradient' => 'linear-gradient(135deg, #10b981 0%, #059669 100%)',
            'bg_soft' => '#ecfdf5',
            'color' => '#059669',
            'border' => '#a7f3d0',
            'tag' => 'POL-UMM',
            'sub' => 'Pelayanan Medis Umum'
        ];
    } elseif (strpos($nama, 'mata') !== false) {
        return [
            'icon' => 'bi-eye-fill',
            'gradient' => 'linear-gradient(135deg, #6366f1 0%, #4f46e5 100%)',
            'bg_soft' => '#eef2ff',
            'color' => '#4f46e5',
            'border' => '#c7d2fe',
            'tag' => 'POL-MTA',
            'sub' => 'Pemeriksaan Kesehatan Mata'
        ];
    } elseif (strpos($nama, 'tht') !== false) {
        return [
            'icon' => 'bi-soundwave',
            'gradient' => 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)',
            'bg_soft' => '#fffbeb',
            'color' => '#d97706',
            'border' => '#fde68a',
            'tag' => 'POL-THT',
            'sub' => 'Telinga, Hidung & Tenggorokan'
        ];
    } elseif (strpos($nama, 'lansia') !== false || strpos($nama, 'geriatri') !== false) {
        return [
            'icon' => 'bi-person-heart',
            'gradient' => 'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)',
            'bg_soft' => '#f5f3ff',
            'color' => '#7c3aed',
            'border' => '#ddd6fe',
            'tag' => 'POL-LNS',
            'sub' => 'Pelayanan Kesehatan Lansia'
        ];
    } elseif (strpos($nama, 'gizi') !== false) {
        return [
            'icon' => 'bi-egg-fried',
            'gradient' => 'linear-gradient(135deg, #84cc16 0%, #65a30d 100%)',
            'bg_soft' => '#f7fee7',
            'color' => '#65a30d',
            'border' => '#d9f99d',
            'tag' => 'POL-GZI',
            'sub' => 'Konsultasi Gizi & Nutrisi'
        ];
    } else {
        return [
            'icon' => 'bi-clipboard2-pulse-fill',
            'gradient' => 'linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)',
            'bg_soft' => '#eff6ff',
            'color' => '#1d4ed8',
            'border' => '#bfdbfe',
            'tag' => 'POL-' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $nama_poli), 0, 3)),
            'sub' => 'Layanan Poliklinik Terpadu'
        ];
    }
}

// Untuk mode edit via URL (jika diakses langsung)
$editData = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM poli WHERE id_poli = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editData = $stmt->fetch();
}

include '../includes/admin_header.php';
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
.poli-header-card {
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
.poli-header-card::after {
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
.poli-header-title {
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
.poli-header-desc {
    font-size: 0.88rem !important;
    color: #a7f3d0 !important;
    margin: 0 !important;
    max-width: 650px !important;
    line-height: 1.5 !important;
}

/* Stat Grid */
.poli-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.poli-stat-card {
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
.poli-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.05);
}
.poli-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.poli-stat-info .label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 3px;
}
.poli-stat-info .value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.poli-stat-info .sub {
    font-size: 0.72rem;
    color: #94a3b8;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Toolbar & Filter Bar */
.poli-toolbar {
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
.poli-search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 420px;
}
.poli-search-box i.search-ico {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.95rem;
}
.poli-search-input {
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
.poli-search-input:focus {
    background: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.poli-search-clear {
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
.poli-filter-chips {
    display: flex;
    align-items: center;
    gap: 6px;
}
.filter-chip {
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
.filter-chip:hover {
    background: #f1f5f9;
    color: #1e293b;
}
.filter-chip.active {
    background: #16a34a;
    color: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
}

.poli-actions-right {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-left: auto;
}
.view-switch {
    display: flex;
    background: #f1f5f9;
    padding: 3px;
    border-radius: 9px;
    gap: 2px;
}
.view-switch-btn {
    border: none;
    background: none;
    padding: 6px 11px;
    border-radius: 7px;
    font-size: 0.85rem;
    color: #64748b;
    cursor: pointer;
    transition: all 0.15s;
    display: flex;
    align-items: center;
    gap: 5px;
    font-weight: 600;
}
.view-switch-btn.active {
    background: #ffffff;
    color: #0f172a;
    box-shadow: 0 2px 4px rgba(0,0,0,0.06);
}

.btn-tambah-poli {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%) !important;
    color: #04241b !important;
    border: none;
    padding: 10px 22px;
    border-radius: 50px !important;
    font-size: 0.86rem;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 4px 15px rgba(223, 159, 26, 0.35) !important;
    transition: all 0.25s ease;
    text-decoration: none;
}
.btn-tambah-poli:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(223, 159, 26, 0.5) !important;
    color: #000000 !important;
}

/* Poliklinik Table Container */
.poli-table-card {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    overflow: hidden;
}
.poli-table-header {
    padding: 16px 22px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafcfb;
}
.poli-table-header .title {
    font-size: 0.92rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

.table-custom {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.86rem;
}
.table-custom thead th {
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
.table-custom tbody tr {
    transition: background 0.15s ease, transform 0.15s ease;
}
.table-custom tbody tr:hover {
    background: #f8fafc;
}
.table-custom tbody td {
    padding: 15px 18px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.table-custom tbody tr:last-child td {
    border-bottom: none;
}

/* Icon Avatar Styling */
.poli-avatar {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    font-size: 1.25rem;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
    flex-shrink: 0;
}
.poli-name-text {
    font-size: 0.94rem;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
}
.poli-tag {
    font-size: 0.68rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 6px;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

/* Doctor Pill & Roster Stack */
.doctor-badge-stack {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #eff6ff;
    color: #1d4ed8;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 700;
    border: 1px solid #bfdbfe;
    cursor: pointer;
    transition: all 0.2s;
}
.doctor-badge-stack:hover {
    background: #dbeafe;
    transform: translateY(-1px);
}
.doctor-badge-empty {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #f8fafc;
    color: #94a3b8;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 600;
    border: 1px dashed #cbd5e1;
}

/* Activity & Antrean Badge */
.queue-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.75rem;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 8px;
}
.queue-pill.has-queue {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.queue-pill.idle {
    background: #f8fafc;
    color: #94a3b8;
    border: 1px solid #e2e8f0;
}
.queue-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
    display: inline-block;
}

/* Action Button Pills */
.action-btn-group {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-action-edit {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #eff6ff;
    color: #2563eb;
    border: 1px solid #bfdbfe;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
}
.btn-action-edit:hover {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(37, 99, 235, 0.25);
    transform: translateY(-1px);
}
.btn-action-delete {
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
.btn-action-delete:hover {
    background: #e11d48;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(225, 29, 72, 0.25);
    transform: translateY(-1px);
}
.btn-action-detail {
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
    transition: all 0.2s ease;
}
.btn-action-detail:hover {
    background: #f1f5f9;
    color: #0f172a;
}

/* ===== GRID CARD VIEW STYLES ===== */
.poli-grid-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}
.poli-card-item {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    padding: 22px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
    position: relative;
    overflow: hidden;
}
.poli-card-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.07);
    border-color: #cbd5e1;
}
.poli-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 16px;
}
.poli-card-badge {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 6px;
    letter-spacing: 0.04em;
}
.poli-card-content {
    margin-bottom: 18px;
}
.poli-card-name {
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
    margin: 10px 0 6px;
    letter-spacing: -0.01em;
}
.poli-card-desc {
    font-size: 0.82rem;
    color: #64748b;
    line-height: 1.5;
    margin: 0;
    min-height: 38px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.poli-card-stats {
    background: #f8fafc;
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border: 1px solid #f1f5f9;
}
.pcs-item {
    display: flex;
    flex-direction: column;
}
.pcs-item .label {
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 2px;
}
.pcs-item .val {
    font-size: 0.86rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 4px;
}

.poli-card-footer {
    border-top: 1px solid #f1f5f9;
    padding-top: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

/* ===== MODAL DIALOGS ===== */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(15, 23, 42, 0.55);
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
    max-width: 580px;
    border-radius: 20px;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    overflow: hidden;
    transform: translateY(20px) scale(0.97);
    transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.modal-overlay.active .modal-dialog {
    transform: translateY(0) scale(1);
}
.modal-header {
    padding: 22px 26px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.modal-title {
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}
.modal-close-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #f1f5f9;
    border: none;
    color: #64748b;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.15s;
}
.modal-close-btn:hover {
    background: #fee2e2;
    color: #dc2626;
}
.modal-body {
    padding: 24px 26px;
    max-height: 80vh;
    overflow-y: auto;
}
.modal-footer {
    padding: 18px 26px;
    background: #fafcfb;
    border-top: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
}

/* Quick Presets in Add Modal */
.preset-tag-btn {
    border: 1px dashed #cbd5e1;
    background: #f8fafc;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 600;
    padding: 5px 10px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.15s;
}
.preset-tag-btn:hover {
    background: #ecfdf5;
    border-color: #10b981;
    color: #047857;
    transform: translateY(-1px);
}

/* Empty Search Box */
.empty-search-state {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
    display: none;
}
.empty-search-state i {
    font-size: 3rem;
    margin-bottom: 12px;
    display: inline-block;
    color: #cbd5e1;
}

/* Doctor Detail Modal List */
.doctor-detail-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    margin-bottom: 8px;
}

/* Responsive */
@media (max-width: 1200px) {
    .poli-stat-grid { grid-template-columns: repeat(2, 1fr); }
    .poli-grid-cards { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .poli-stat-grid { grid-template-columns: 1fr; }
    .poli-grid-cards { grid-template-columns: 1fr; }
    .poli-toolbar { flex-direction: column; align-items: stretch; }
    .poli-actions-right { margin-left: 0; justify-content: space-between; }
    .table-custom { font-size: 0.8rem; }
}
</style>

<!-- ===== PAGE HEADER BANNER ===== -->
<div class="poli-header-card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:18px;position:relative;z-index:2;">
        <div>
            <div style="display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,0.12);border:1px solid rgba(223,159,26,0.45);padding:4px 14px;border-radius:999px;font-size:0.72rem;font-weight:800;color:#fef08a;letter-spacing:0.05em;margin-bottom:8px;backdrop-filter:blur(4px);">
                <span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#fbbf24;box-shadow:0 0 8px #fbbf24;"></span>
                <span>MASTER DATA KLINIK PUSKESMAS MAKASSAR</span>
            </div>
            <h1 class="poli-header-title">
                <i class="bi bi-hospital" style="color:#df9f1a;"></i> Manajemen Data Poliklinik
            </h1>
            <p class="poli-header-desc">
                Kelola unit layanan poliklinik rawat jalan, kuota antrean harian, penugasan dokter spesialis &amp; umum, serta pantau aktivitas antrean secara real-time.
            </p>
            <div style="display:flex;align-items:center;gap:14px;margin-top:10px;font-size:0.75rem;color:#a7f3d0;font-weight:700;flex-wrap:wrap;">
                <span><i class="bi bi-check-circle-fill" style="color:#34d399;"></i> <?= $totalPoli ?> Unit Poliklinik Terintegrasi Antrean</span>
                <span>&bull;</span>
                <span><i class="bi bi-person-badge-fill" style="color:#df9f1a;"></i> <?= $totalDokter ?> Dokter Spesialis &amp; Umum</span>
            </div>
        </div>
        <div>
            <button onclick="openTambahModal()" class="btn-tambah-poli">
                <i class="bi bi-plus-circle-fill" style="font-size:1rem;"></i> + Tambah Poliklinik Baru
            </button>
        </div>
    </div>
</div>

<!-- ===== FLASH MESSAGES ===== -->
<?php if ($msg_success): ?>
<div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(16,185,129,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-check-circle-fill" style="font-size:1.15rem;color:#10b981;"></i>
        <span><?= $msg_success ?></span>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#065f46;cursor:pointer;font-size:1rem;">&times;</button>
</div>
<?php endif; ?>

<?php if ($msg_error): ?>
<div style="background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(225,29,72,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-exclamation-triangle-fill" style="font-size:1.15rem;color:#e11d48;"></i>
        <span><?= $msg_error ?></span>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#9f1239;cursor:pointer;font-size:1rem;">&times;</button>
</div>
<?php endif; ?>

<!-- ===== STAT CARDS OVERVIEW ===== -->
<div class="poli-stat-grid">
    <!-- Stat 1: Total Poli -->
    <div class="poli-stat-card">
        <div class="poli-stat-icon" style="background:#ecfdf5;color:#10b981;">
            <i class="bi bi-building-check"></i>
        </div>
        <div class="poli-stat-info">
            <div class="label">Total Poliklinik</div>
            <div class="value"><?= $totalPoli ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Unit</span></div>
            <div class="sub"><i class="bi bi-check2-circle" style="color:#10b981;"></i> Seluruh unit aktif melayani</div>
        </div>
    </div>

    <!-- Stat 2: Total Dokter -->
    <div class="poli-stat-card">
        <div class="poli-stat-icon" style="background:#eff6ff;color:#2563eb;">
            <i class="bi bi-person-badge-fill"></i>
        </div>
        <div class="poli-stat-info">
            <div class="label">Tenaga Dokter</div>
            <div class="value"><?= $totalDokter ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Dokter</span></div>
            <div class="sub"><i class="bi bi-people" style="color:#2563eb;"></i> <?= $totalPoli > 0 ? round($totalDokter / $totalPoli, 1) : 0 ?> rata-rata per poli</div>
        </div>
    </div>

    <!-- Stat 3: Antrean Pasien Hari Ini -->
    <div class="poli-stat-card">
        <div class="poli-stat-icon" style="background:#fffbeb;color:#d97706;">
            <i class="bi bi-ticket-perforated-fill"></i>
        </div>
        <div class="poli-stat-info">
            <div class="label">Antrean Hari Ini</div>
            <div class="value"><?= $totalAntreanHariIni ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Pasien</span></div>
            <div class="sub">
                <span style="color:#059669;font-weight:600;"><?= $totalAntreanSelesai ?> selesai</span> &bull; 
                <span><?= max(0, $totalAntreanHariIni - $totalAntreanSelesai) ?> proses</span>
            </div>
        </div>
    </div>

    <!-- Stat 4: Poli Terpopuler -->
    <div class="poli-stat-card">
        <div class="poli-stat-icon" style="background:#f5f3ff;color:#7c3aed;">
            <i class="bi bi-award-fill"></i>
        </div>
        <div class="poli-stat-info">
            <div class="label">Poli Terpopuler</div>
            <div class="value" style="font-size:1.15rem;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:180px;">
                <?= htmlspecialchars($namaPoliPopuler) ?>
            </div>
            <div class="sub"><i class="bi bi-graph-up-arrow" style="color:#7c3aed;"></i> <?= $totalKunjunganPopuler ?></div>
        </div>
    </div>
</div>

<!-- ===== TOOLBAR (SEARCH, FILTER & VIEW TOGGLE) ===== -->
<div class="poli-toolbar">
    <!-- Live Search -->
    <div class="poli-search-box">
        <i class="bi bi-search search-ico"></i>
        <input type="text" id="searchInput" class="poli-search-input" placeholder="Cari nama poli, deskripsi, atau dokter..." onkeyup="filterPoliList()">
        <button id="clearSearchBtn" class="poli-search-clear" onclick="clearSearch()"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- Filter Chips -->
    <div class="poli-filter-chips">
        <div class="filter-chip active" data-filter="all" onclick="applyFilter(this, 'all')">
            Semua (<?= $totalPoli ?>)
        </div>
        <div class="filter-chip" data-filter="with-doctor" onclick="applyFilter(this, 'with-doctor')">
            <i class="bi bi-person-check mr-1"></i> Ada Dokter
        </div>
        <div class="filter-chip" data-filter="with-queue" onclick="applyFilter(this, 'with-queue')">
            <i class="bi bi-activity mr-1"></i> Ada Antrean Hari Ini
        </div>
    </div>

    <!-- Right Actions: View Mode Switcher -->
    <div class="poli-actions-right">
        <div class="view-switch">
            <button id="btnViewTable" class="view-switch-btn active" onclick="switchView('table')" title="Tampilan Tabel">
                <i class="bi bi-list-ul"></i> Tabel
            </button>
            <button id="btnViewGrid" class="view-switch-btn" onclick="switchView('grid')" title="Tampilan Kartu">
                <i class="bi bi-grid-fill"></i> Kartu
            </button>
        </div>
    </div>
</div>

<!-- ===== EMPTY STATE (Jika tidak ada poli sama sekali di DB) ===== -->
<?php if (count($polis) === 0): ?>
<div class="poli-table-card" style="padding:60px 20px;text-align:center;">
    <div style="width:72px;height:72px;background:#f0fdf4;border-radius:20px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;color:#16a34a;font-size:2.2rem;">
        <i class="bi bi-hospital"></i>
    </div>
    <h3 style="font-size:1.15rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Belum Ada Data Poliklinik</h3>
    <p style="font-size:0.85rem;color:#64748b;margin:0 0 20px;max-width:400px;margin-left:auto;margin-right:auto;">
        Mulai tambahkan poliklinik baru seperti Poli Umum, Poli Gigi, atau Poli KIA agar pasien dapat melakukan registrasi antrean.
    </p>
    <button onclick="openTambahModal()" class="btn-tambah-poli">
        <i class="bi bi-plus-circle-fill"></i> Tambah Poliklinik Sekarang
    </button>
</div>
<?php else: ?>

<!-- ===== CONTAINER 1: TABLE VIEW ===== -->
<div id="tableViewContainer" class="poli-table-card">
    <div class="poli-table-header">
        <div class="title">
            <i class="bi bi-hospital" style="color:#16a34a;font-size:1.1rem;"></i>
            <span>Daftar Unit Poliklinik</span>
            <span style="background:#ecfdf5;color:#047857;font-size:0.75rem;font-weight:700;padding:2px 10px;border-radius:999px;border:1px solid #a7f3d0;" id="tableCountBadge">
                <?= count($polis) ?> Poli
            </span>
        </div>
        <div style="font-size:0.76rem;color:#94a3b8;">
            <i class="bi bi-info-circle mr-1"></i> Klik nama dokter atau tombol untuk melihat detail
        </div>
    </div>

    <div style="overflow-x:auto;">
        <table class="table-custom">
            <thead>
                <tr>
                    <th style="width:50px;text-align:center;">#</th>
                    <th style="min-width:220px;">Poliklinik</th>
                    <th style="min-width:240px;">Deskripsi Layanan</th>
                    <th style="min-width:180px;text-align:center;">Dokter Bertugas</th>
                    <th style="min-width:170px;text-align:center;">Aktivitas Hari Ini</th>
                    <th style="min-width:140px;">Terdaftar</th>
                    <th style="width:160px;text-align:center;">Aksi</th>
                </tr>
            </thead>
            <tbody id="poliTableBody">
                <?php foreach ($polis as $i => $p): 
                    $theme = getPoliTheme($p['nama_poli']);
                    $hasDoctor = (int)$p['jumlah_dokter'] > 0;
                    $hasQueue = (int)$p['antrean_hari_ini'] > 0;
                ?>
                <tr class="poli-row" 
                    data-nama="<?= strtolower(htmlspecialchars($p['nama_poli'])) ?>" 
                    data-desk="<?= strtolower(htmlspecialchars($p['deskripsi'] ?? '')) ?>"
                    data-dokter="<?= strtolower(htmlspecialchars($p['dokter_names'] ?? '')) ?>"
                    data-has-doctor="<?= $hasDoctor ? '1' : '0' ?>"
                    data-has-queue="<?= $hasQueue ? '1' : '0' ?>">
                    
                    <!-- Kolom # -->
                    <td style="text-align:center;font-weight:700;color:#94a3b8;font-size:0.8rem;">
                        <?= $i + 1 ?>
                    </td>

                    <!-- Kolom Poliklinik (Icon + Nama + Tag) -->
                    <td>
                        <div style="display:flex;align-items:center;gap:14px;">
                            <div class="poli-avatar" style="background:<?= $theme['gradient'] ?>;">
                                <i class="bi <?= $theme['icon'] ?>"></i>
                            </div>
                            <div>
                                <div class="poli-name-text">
                                    <span><?= htmlspecialchars($p['nama_poli']) ?></span>
                                    <span class="poli-tag" style="background:<?= $theme['bg_soft'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;">
                                        <?= $theme['tag'] ?>
                                    </span>
                                </div>
                                <div style="font-size:0.75rem;color:#64748b;margin-top:2px;">
                                    <?= $theme['sub'] ?>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Kolom Deskripsi -->
                    <td>
                        <div style="color:#475569;line-height:1.45;max-width:320px;font-size:0.84rem;">
                            <?= !empty($p['deskripsi']) ? htmlspecialchars($p['deskripsi']) : '<span style="color:#cbd5e1;font-style:italic;">Tidak ada deskripsi layanan</span>' ?>
                        </div>
                    </td>

                    <!-- Kolom Dokter Bertugas -->
                    <td style="text-align:center;">
                        <?php if ($p['jumlah_dokter'] > 0): ?>
                            <button type="button" class="doctor-badge-stack" 
                                onclick="showDoctorModal('<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($p['dokter_details'] ?? '')) ?>')"
                                title="Klik untuk lihat jadwal & dokter">
                                <i class="bi bi-person-badge-fill" style="color:#2563eb;"></i>
                                <span><?= $p['jumlah_dokter'] ?> Dokter</span>
                                <i class="bi bi-chevron-right" style="font-size:0.7rem;opacity:0.6;"></i>
                            </button>
                        <?php else: ?>
                            <span class="doctor-badge-empty">
                                <i class="bi bi-exclamation-circle"></i> Belum ada dokter
                            </span>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Aktivitas Antrean Hari Ini -->
                    <td style="text-align:center;">
                        <?php if ($p['antrean_hari_ini'] > 0): ?>
                            <div class="queue-pill has-queue">
                                <span class="queue-dot"></span>
                                <span><strong><?= $p['antrean_hari_ini'] ?></strong> Pasien Hari Ini</span>
                            </div>
                            <div style="font-size:0.7rem;color:#64748b;margin-top:3px;">
                                (<?= $p['antrean_selesai'] ?> selesai &bull; <?= $p['antrean_menunggu'] ?> antre)
                            </div>
                        <?php else: ?>
                            <div class="queue-pill idle">
                                <i class="bi bi-dash-circle"></i> Belum ada antrean
                            </div>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Tanggal Terdaftar -->
                    <td>
                        <div style="display:flex;align-items:center;gap:6px;color:#64748b;font-size:0.8rem;">
                            <i class="bi bi-calendar3" style="color:#94a3b8;"></i>
                            <span><?= date('d M Y', strtotime($p['created_at'])) ?></span>
                        </div>
                    </td>

                    <!-- Kolom Aksi -->
                    <td style="text-align:center;">
                        <div class="action-btn-group">
                            <button type="button" class="btn-action-edit"
                                onclick="openEditModal(<?= $p['id_poli'] ?>, '<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($p['deskripsi'] ?? '')) ?>')"
                                title="Edit Poliklinik">
                                <i class="bi bi-pencil-fill"></i> Edit
                            </button>
                            <button type="button" class="btn-action-delete"
                                onclick="confirmDelete(<?= $p['id_poli'] ?>, '<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', <?= (int)$p['jumlah_dokter'] ?>)"
                                title="Hapus Poliklinik">
                                <i class="bi bi-trash3-fill"></i> Hapus
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== CONTAINER 2: GRID CARDS VIEW ===== -->
<div id="gridViewContainer" class="poli-grid-cards" style="display:none;">
    <?php foreach ($polis as $p): 
        $theme = getPoliTheme($p['nama_poli']);
        $hasDoctor = (int)$p['jumlah_dokter'] > 0;
        $hasQueue = (int)$p['antrean_hari_ini'] > 0;
    ?>
    <div class="poli-card-item poli-row"
        data-nama="<?= strtolower(htmlspecialchars($p['nama_poli'])) ?>" 
        data-desk="<?= strtolower(htmlspecialchars($p['deskripsi'] ?? '')) ?>"
        data-dokter="<?= strtolower(htmlspecialchars($p['dokter_names'] ?? '')) ?>"
        data-has-doctor="<?= $hasDoctor ? '1' : '0' ?>"
        data-has-queue="<?= $hasQueue ? '1' : '0' ?>">
        
        <div>
            <!-- Top Row: Icon & Tag -->
            <div class="poli-card-top">
                <div class="poli-avatar" style="background:<?= $theme['gradient'] ?>;width:50px;height:50px;border-radius:14px;font-size:1.4rem;">
                    <i class="bi <?= $theme['icon'] ?>"></i>
                </div>
                <div style="display:flex;align-items:center;gap:6px;">
                    <span class="poli-card-badge" style="background:<?= $theme['bg_soft'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;">
                        <?= $theme['tag'] ?>
                    </span>
                    <span style="display:inline-flex;align-items:center;gap:4px;background:#ecfdf5;color:#047857;font-size:0.68rem;font-weight:700;padding:3px 7px;border-radius:6px;">
                        <span class="queue-dot" style="width:6px;height:6px;"></span> Aktif
                    </span>
                </div>
            </div>

            <!-- Title & Description -->
            <div class="poli-card-content">
                <h3 class="poli-card-name"><?= htmlspecialchars($p['nama_poli']) ?></h3>
                <p class="poli-card-desc">
                    <?= !empty($p['deskripsi']) ? htmlspecialchars($p['deskripsi']) : '<span style="color:#cbd5e1;font-style:italic;">Belum ada deskripsi layanan terdaftar.</span>' ?>
                </p>
            </div>

            <!-- Stats Bar Inside Card -->
            <div class="poli-card-stats">
                <div class="pcs-item">
                    <span class="label">Dokter</span>
                    <span class="val">
                        <i class="bi bi-person-badge" style="color:#2563eb;"></i>
                        <?= $p['jumlah_dokter'] ?> Dokter
                    </span>
                </div>
                <div style="width:1px;height:24px;background:#e2e8f0;"></div>
                <div class="pcs-item">
                    <span class="label">Antrean Hari Ini</span>
                    <span class="val" style="color:<?= $p['antrean_hari_ini'] > 0 ? '#059669' : '#64748b' ?>;">
                        <i class="bi bi-ticket-perforated"></i>
                        <?= $p['antrean_hari_ini'] ?> Pasien
                    </span>
                </div>
                <div style="width:1px;height:24px;background:#e2e8f0;"></div>
                <div class="pcs-item">
                    <span class="label">Terdaftar</span>
                    <span class="val" style="font-size:0.75rem;color:#64748b;">
                        <?= date('d M Y', strtotime($p['created_at'])) ?>
                    </span>
                </div>
            </div>

            <!-- Doctor Stack Preview -->
            <div style="margin-bottom:16px;">
                <?php if ($p['jumlah_dokter'] > 0): ?>
                    <button type="button" class="doctor-badge-stack" style="width:100%;justify-content:space-between;padding:7px 14px;"
                        onclick="showDoctorModal('<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($p['dokter_details'] ?? '')) ?>')">
                        <div style="display:flex;align-items:center;gap:7px;">
                            <i class="bi bi-person-lines-fill"></i>
                            <span>Daftar <?= $p['jumlah_dokter'] ?> Dokter Bertugas</span>
                        </div>
                        <i class="bi bi-arrow-right"></i>
                    </button>
                <?php else: ?>
                    <div class="doctor-badge-empty" style="width:100%;justify-content:center;padding:7px 12px;">
                        <i class="bi bi-info-circle"></i> Belum ada dokter yang ditugaskan
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer Card Actions -->
        <div class="poli-card-footer">
            <button type="button" class="btn-action-edit" style="flex:1;justify-content:center;padding:8px 12px;"
                onclick="openEditModal(<?= $p['id_poli'] ?>, '<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($p['deskripsi'] ?? '')) ?>')">
                <i class="bi bi-pencil-fill"></i> Edit
            </button>
            <button type="button" class="btn-action-delete" style="flex:1;justify-content:center;padding:8px 12px;"
                onclick="confirmDelete(<?= $p['id_poli'] ?>, '<?= addslashes(htmlspecialchars($p['nama_poli'])) ?>', <?= (int)$p['jumlah_dokter'] ?>)">
                <i class="bi bi-trash3-fill"></i> Hapus
            </button>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Empty Filter Result Alert -->
<div id="emptySearchBox" class="empty-search-state">
    <i class="bi bi-search"></i>
    <h3 style="font-size:1.1rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Tidak Ada Poliklinik yang Sesuai</h3>
    <p style="font-size:0.85rem;color:#64748b;margin:0 0 16px;">
        Tidak ditemukan poliklinik dengan kata kunci atau filter yang Anda pilih.
    </p>
    <button onclick="clearSearch()" class="filter-chip active" style="display:inline-block;padding:8px 18px;border-radius:10px;">
        <i class="bi bi-arrow-counterclockwise"></i> Reset Pencarian & Filter
    </button>
</div>

<?php endif; ?>

<!-- ===== MODAL 1: TAMBAH / EDIT POLI ===== -->
<div id="modalPoli" class="modal-overlay">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 id="modalPoliTitle" class="modal-title">
                <i class="bi bi-plus-circle-fill" style="color:#16a34a;"></i>
                <span>Tambah Poliklinik Baru</span>
            </h3>
            <button type="button" class="modal-close-btn" onclick="closePoliModal()">&times;</button>
        </div>

        <form method="POST" id="formPoli">
            <input type="hidden" name="id_poli" id="formIdPoli" value="">
            
            <div class="modal-body">
                <!-- Quick Preset Recommendations -->
                <div id="presetArea" style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">
                        <i class="bi bi-magic" style="color:#16a34a;"></i> Rekomendasi Poliklinik Standar Puskesmas:
                    </label>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;">
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli Umum', 'Layanan kesehatan umum, pemeriksaan keluhan ringan, dan penanganan medis dasar.')">+ Poli Umum</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli Gigi', 'Pemeriksaan kesehatan gigi dan mulut, pencabutan, dan penambalan gigi.')">+ Poli Gigi</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli KIA', 'Kesehatan Ibu dan Anak, pemeriksaan kehamilan, imunisasi balita, dan KB.')">+ Poli KIA</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli Mata', 'Pemeriksaan ketajaman mata, keluhan mata infeksi, dan refraksi dasar.')">+ Poli Mata</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli Lansia', 'Pelayanan kesehatan khusus geriatri, lansia, dan pencegahan penyakit degeneratif.')">+ Poli Lansia</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli Gizi', 'Konsultasi gizi klinis, penanganan stunting, dan penyuluhan nutrisi.')">+ Poli Gizi</button>
                        <button type="button" class="preset-tag-btn" onclick="applyPreset('Poli THT', 'Pemeriksaan keluhan telinga, hidung, dan tenggorokan.')">+ Poli THT</button>
                    </div>
                </div>

                <!-- Input Nama Poli -->
                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.8rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Nama Poliklinik <span style="color:#dc2626;">*</span>
                    </label>
                    <div style="position:relative;">
                        <i class="bi bi-hospital" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:1rem;"></i>
                        <input type="text" name="nama_poli" id="inputNamaPoli" required
                            placeholder="Contoh: Poli Gigi & Mulut"
                            style="width:100%;padding:10px 14px 10px 38px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;transition:border 0.2s;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateModalPreview()">
                    </div>
                </div>

                <!-- Input Deskripsi Layanan -->
                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.8rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Deskripsi Layanan & Lingkup Penanganan
                    </label>
                    <textarea name="deskripsi" id="inputDeskripsi" rows="3"
                        placeholder="Jelaskan jenis penanganan medis, keluhan yang dilayani, atau fasilitas di poli ini..."
                        style="width:100%;padding:10px 14px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;transition:border 0.2s;resize:vertical;"
                        onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                        oninput="updateModalPreview()"></textarea>
                </div>

                <!-- Live Preview Card -->
                <div>
                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">
                        Pratinjau Tampilan Kartu:
                    </label>
                    <div id="modalPreviewBox" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;display:flex;align-items:center;gap:12px;">
                        <div id="previewAvatar" class="poli-avatar" style="background:linear-gradient(135deg, #10b981 0%, #059669 100%);">
                            <i id="previewIcon" class="bi bi-hospital-fill"></i>
                        </div>
                        <div>
                            <div style="font-weight:700;color:#0f172a;font-size:0.92rem;" id="previewTitle">Nama Poliklinik</div>
                            <div style="font-size:0.78rem;color:#64748b;margin-top:2px;" id="previewDesc">Deskripsi poliklinik akan muncul di sini...</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" onclick="closePoliModal()" 
                    style="background:#f1f5f9;color:#475569;border:none;padding:9px 18px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;">
                    Batal
                </button>
                <button type="submit" id="btnSubmitModal" name="tambah"
                    style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 24px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                    <i class="bi bi-check-circle-fill"></i>
                    <span id="btnSubmitText">Simpan Poliklinik</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL 2: DETAIL DAFTAR DOKTER ===== -->
<div id="modalDoctorDetail" class="modal-overlay">
    <div class="modal-dialog" style="max-width:520px;">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="bi bi-person-lines-fill" style="color:#2563eb;"></i>
                <span id="mddPoliName">Daftar Dokter</span>
            </h3>
            <button type="button" class="modal-close-btn" onclick="closeDoctorModal()">&times;</button>
        </div>
        <div class="modal-body">
            <p style="font-size:0.82rem;color:#64748b;margin:0 0 16px;">
                Daftar dokter spesialis/umum yang bertugas di poliklinik ini beserta jadwal praktiknya:
            </p>
            <div id="mddDoctorList">
                <!-- Rendered dynamically via JS -->
            </div>
        </div>
        <div class="modal-footer" style="justify-content:space-between;">
            <a href="dokter_mgmt.php" style="color:#2563eb;text-decoration:none;font-size:0.84rem;font-weight:700;display:inline-flex;align-items:center;gap:5px;">
                <i class="bi bi-gear-fill"></i> Kelola Dokter di Menu Dokter &rarr;
            </a>
            <button type="button" onclick="closeDoctorModal()" 
                style="background:#f1f5f9;color:#475569;border:none;padding:8px 18px;border-radius:9px;font-size:0.84rem;font-weight:600;cursor:pointer;">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- ===== MODAL 3: KONFIRMASI HAPUS ELEGAN ===== -->
<div id="modalDeleteConfirm" class="modal-overlay">
    <div class="modal-dialog" style="max-width:460px;">
        <div class="modal-body" style="padding:28px 24px;text-align:center;">
            <div id="deleteIconBox" style="width:64px;height:64px;background:#fff1f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;color:#e11d48;font-size:1.8rem;">
                <i class="bi bi-trash3-fill"></i>
            </div>
            
            <h3 id="deleteTitle" style="font-size:1.15rem;font-weight:800;color:#0f172a;margin:0 0 8px;">
                Hapus Poliklinik?
            </h3>

            <div id="deleteMessage" style="font-size:0.86rem;color:#64748b;line-height:1.5;margin-bottom:24px;">
                Apakah Anda yakin ingin menghapus poliklinik ini secara permanen?
            </div>

            <div style="display:flex;gap:10px;justify-content:center;">
                <button type="button" onclick="closeDeleteModal()"
                    style="background:#f1f5f9;color:#475569;border:none;padding:10px 22px;border-radius:10px;font-size:0.86rem;font-weight:600;cursor:pointer;">
                    Batalkan
                </button>
                <a id="btnConfirmDelete" href="#"
                    style="background:#e11d48;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:10px;font-size:0.86rem;font-weight:600;display:inline-flex;align-items:center;gap:6px;box-shadow:0 4px 12px rgba(225,29,72,0.3);">
                    <i class="bi bi-trash3-fill"></i> Ya, Hapus Sekarang
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ===== JAVASCRIPT LOGIC ===== -->
<script>
// 1. SWITCH VIEW (TABLE vs GRID)
function switchView(mode) {
    const tableContainer = document.getElementById('tableViewContainer');
    const gridContainer = document.getElementById('gridViewContainer');
    const btnTable = document.getElementById('btnViewTable');
    const btnGrid = document.getElementById('btnViewGrid');

    if (!tableContainer || !gridContainer) return;

    if (mode === 'grid') {
        tableContainer.style.display = 'none';
        gridContainer.style.display = 'grid';
        btnGrid.classList.add('active');
        btnTable.classList.remove('active');
        localStorage.setItem('poli_view_mode', 'grid');
    } else {
        tableContainer.style.display = 'block';
        gridContainer.style.display = 'none';
        btnTable.classList.add('active');
        btnGrid.classList.remove('active');
        localStorage.setItem('poli_view_mode', 'table');
    }
}

// Restore saved view preference
document.addEventListener('DOMContentLoaded', function() {
    const saved = localStorage.getItem('poli_view_mode');
    if (saved === 'grid') {
        switchView('grid');
    }
});

// 2. LIVE SEARCH & FILTER
let currentFilter = 'all';

function applyFilter(el, filter) {
    currentFilter = filter;
    document.querySelectorAll('.filter-chip').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    filterPoliList();
}

function clearSearch() {
    const input = document.getElementById('searchInput');
    input.value = '';
    currentFilter = 'all';
    document.querySelectorAll('.filter-chip').forEach((c, idx) => {
        if (idx === 0) c.classList.add('active');
        else c.classList.remove('active');
    });
    filterPoliList();
}

function filterPoliList() {
    const input = document.getElementById('searchInput');
    const query = input.value.trim().toLowerCase();
    const clearBtn = document.getElementById('clearSearchBtn');
    if (clearBtn) clearBtn.style.display = query ? 'block' : 'none';

    const rows = document.querySelectorAll('.poli-row');
    let visibleCount = 0;

    rows.forEach(r => {
        const nama = r.getAttribute('data-nama') || '';
        const desk = r.getAttribute('data-desk') || '';
        const dokter = r.getAttribute('data-dokter') || '';
        const hasDoctor = r.getAttribute('data-has-doctor') === '1';
        const hasQueue = r.getAttribute('data-has-queue') === '1';

        const matchQuery = !query || nama.includes(query) || desk.includes(query) || dokter.includes(query);
        let matchFilter = true;

        if (currentFilter === 'with-doctor') {
            matchFilter = hasDoctor;
        } else if (currentFilter === 'with-queue') {
            matchFilter = hasQueue;
        }

        if (matchQuery && matchFilter) {
            r.style.display = '';
            visibleCount++;
        } else {
            r.style.display = 'none';
        }
    });

    // Update count badge
    const badge = document.getElementById('tableCountBadge');
    if (badge) {
        // Since there are 2 sets of rows (table and grid), divide visibleCount by 2 if both present
        const gridContainer = document.getElementById('gridViewContainer');
        const count = gridContainer ? Math.ceil(visibleCount / 2) : visibleCount;
        badge.innerText = count + ' Poli';
    }

    // Toggle Empty State
    const emptyBox = document.getElementById('emptySearchBox');
    if (emptyBox) {
        emptyBox.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

// 3. MODAL TAMBAH & EDIT LOGIC
function openTambahModal() {
    document.getElementById('formIdPoli').value = '';
    document.getElementById('inputNamaPoli').value = '';
    document.getElementById('inputDeskripsi').value = '';
    
    document.getElementById('modalPoliTitle').innerHTML = '<i class="bi bi-plus-circle-fill" style="color:#16a34a;"></i> <span>Tambah Poliklinik Baru</span>';
    
    const btnSubmit = document.getElementById('btnSubmitModal');
    btnSubmit.name = 'tambah';
    document.getElementById('btnSubmitText').innerText = 'Simpan Poliklinik';
    
    document.getElementById('presetArea').style.display = 'block';
    updateModalPreview();

    document.getElementById('modalPoli').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaPoli').focus(), 150);
}

function openEditModal(id, nama, deskripsi) {
    document.getElementById('formIdPoli').value = id;
    document.getElementById('inputNamaPoli').value = nama;
    document.getElementById('inputDeskripsi').value = deskripsi;

    document.getElementById('modalPoliTitle').innerHTML = '<i class="bi bi-pencil-square" style="color:#2563eb;"></i> <span>Edit Data Poliklinik</span>';

    const btnSubmit = document.getElementById('btnSubmitModal');
    btnSubmit.name = 'edit';
    document.getElementById('btnSubmitText').innerText = 'Simpan Perubahan';

    document.getElementById('presetArea').style.display = 'none';
    updateModalPreview();

    document.getElementById('modalPoli').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaPoli').focus(), 150);
}

function closePoliModal() {
    document.getElementById('modalPoli').classList.remove('active');
}

function applyPreset(nama, desk) {
    document.getElementById('inputNamaPoli').value = nama;
    document.getElementById('inputDeskripsi').value = desk;
    updateModalPreview();
}

function updateModalPreview() {
    const nama = document.getElementById('inputNamaPoli').value.trim();
    const desk = document.getElementById('inputDeskripsi').value.trim();
    
    const titleEl = document.getElementById('previewTitle');
    const descEl = document.getElementById('previewDesc');
    const iconEl = document.getElementById('previewIcon');
    const avatarEl = document.getElementById('previewAvatar');

    titleEl.innerText = nama ? nama : 'Nama Poliklinik';
    descEl.innerText = desk ? desk : 'Deskripsi poliklinik akan muncul di sini...';

    const lower = nama.toLowerCase();
    if (lower.includes('gigi')) {
        avatarEl.style.background = 'linear-gradient(135deg, #06b6d4, #0891b2)';
        iconEl.className = 'bi bi-emoji-smile-fill';
    } else if (lower.includes('kia') || lower.includes('anak') || lower.includes('ibu')) {
        avatarEl.style.background = 'linear-gradient(135deg, #f43f5e, #e11d48)';
        iconEl.className = 'bi bi-heart-pulse-fill';
    } else if (lower.includes('mata')) {
        avatarEl.style.background = 'linear-gradient(135deg, #6366f1, #4f46e5)';
        iconEl.className = 'bi bi-eye-fill';
    } else if (lower.includes('tht')) {
        avatarEl.style.background = 'linear-gradient(135deg, #f59e0b, #d97706)';
        iconEl.className = 'bi bi-soundwave';
    } else if (lower.includes('lansia')) {
        avatarEl.style.background = 'linear-gradient(135deg, #8b5cf6, #7c3aed)';
        iconEl.className = 'bi bi-person-heart';
    } else if (lower.includes('gizi')) {
        avatarEl.style.background = 'linear-gradient(135deg, #84cc16, #65a30d)';
        iconEl.className = 'bi bi-egg-fried';
    } else {
        avatarEl.style.background = 'linear-gradient(135deg, #10b981, #059669)';
        iconEl.className = 'bi bi-hospital-fill';
    }
}

// 4. MODAL DETAIL DOKTER
function showDoctorModal(poliName, doctorDetailsStr) {
    document.getElementById('mddPoliName').innerText = 'Dokter di ' + poliName;
    const container = document.getElementById('mddDoctorList');
    container.innerHTML = '';

    if (!doctorDetailsStr) {
        container.innerHTML = '<div style="text-align:center;padding:24px;color:#94a3b8;">Belum ada dokter terdaftar di poli ini.</div>';
    } else {
        const items = doctorDetailsStr.split('|||');
        items.forEach((item, idx) => {
            if (!item.trim()) return;
            const parts = item.split(':::');
            const docName = parts[0] || 'dr. Tanpa Nama';
            const docSchedule = parts[1] || 'Jadwal belum diatur';

            const div = document.createElement('div');
            div.className = 'doctor-detail-item';
            div.innerHTML = `
                <div style="display:flex;align-items:center;gap:12px;">
                    <div style="width:38px;height:38px;border-radius:10px;background:#dbeafe;color:#2563eb;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:0.88rem;">
                        ${docName.replace('dr. ', '').substring(0, 2).toUpperCase()}
                    </div>
                    <div>
                        <div style="font-weight:700;color:#0f172a;font-size:0.88rem;">${docName}</div>
                        <div style="font-size:0.75rem;color:#64748b;display:flex;align-items:center;gap:5px;margin-top:2px;">
                            <i class="bi bi-clock"></i> ${docSchedule}
                        </div>
                    </div>
                </div>
                <span style="background:#ecfdf5;color:#047857;font-size:0.7rem;font-weight:700;padding:3px 8px;border-radius:6px;">
                    Aktif
                </span>
            `;
            container.appendChild(div);
        });
    }

    document.getElementById('modalDoctorDetail').classList.add('active');
}

function closeDoctorModal() {
    document.getElementById('modalDoctorDetail').classList.remove('active');
}

// 5. MODAL KONFIRMASI HAPUS
function confirmDelete(id, nama, jmlDokter) {
    const modal = document.getElementById('modalDeleteConfirm');
    const titleEl = document.getElementById('deleteTitle');
    const msgEl = document.getElementById('deleteMessage');
    const btnConfirm = document.getElementById('btnConfirmDelete');
    const iconBox = document.getElementById('deleteIconBox');

    if (jmlDokter > 0) {
        iconBox.style.background = '#fffbeb';
        iconBox.style.color = '#d97706';
        iconBox.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i>';

        titleEl.innerText = 'Tidak Dapat Menghapus Poli';
        msgEl.innerHTML = `
            Poliklinik <strong>${nama}</strong> saat ini masih memiliki <strong>${jmlDokter} dokter</strong> terdaftar.<br>
            Untuk alasan keamanan data medis, silakan alihkan atau hapus dokter terkait terlebih dahulu di menu <strong>Data Dokter</strong>.
        `;
        btnConfirm.style.display = 'inline-flex';
        btnConfirm.href = 'dokter_mgmt.php';
        btnConfirm.style.background = '#2563eb';
        btnConfirm.innerHTML = '<i class="bi bi-person-badge-fill"></i> Kelola Dokter Terkait';
    } else {
        iconBox.style.background = '#fff1f2';
        iconBox.style.color = '#e11d48';
        iconBox.innerHTML = '<i class="bi bi-trash3-fill"></i>';

        titleEl.innerText = 'Hapus Poliklinik?';
        msgEl.innerHTML = `
            Apakah Anda yakin ingin menghapus <strong>${nama}</strong>?<br>
            Tindakan ini permanen dan tidak dapat dibatalkan.
        `;
        btnConfirm.style.display = 'inline-flex';
        btnConfirm.href = `poli.php?hapus=${id}`;
        btnConfirm.style.background = '#e11d48';
        btnConfirm.innerHTML = '<i class="bi bi-trash3-fill"></i> Ya, Hapus Poliklinik';
    }

    modal.classList.add('active');
}

function closeDeleteModal() {
    document.getElementById('modalDeleteConfirm').classList.remove('active');
}

// Close Modals on ESC or backdrop click
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closePoliModal();
        closeDoctorModal();
        closeDeleteModal();
    }
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            closePoliModal();
            closeDoctorModal();
            closeDeleteModal();
        }
    });
});

// Auto-open modal jika mode edit diakses lewat URL (?edit=X)
<?php if ($editData): ?>
openEditModal(<?= $editData['id_poli'] ?>, '<?= addslashes(htmlspecialchars($editData['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($editData['deskripsi'] ?? '')) ?>');
<?php endif; ?>
</script>

<?php include '../includes/admin_footer.php'; ?>
