<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Data Dokter';
$pageBreadcrumb = 'Puskesmas &rsaquo; Master Data &rsaquo; Data Dokter';

$msg_success = $msg_error = '';

// ===== PROSES TAMBAH =====
if (isset($_POST['tambah'])) {
    $nama   = trim($_POST['nama_dokter'] ?? '');
    $id_poli= (int)($_POST['id_poli'] ?? 0);
    $jadwal = trim($_POST['jadwal'] ?? '');
    
    // Buat username dokter otomatis
    $cleanName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', str_replace(['dr.', 'drg.', 'sp.'], '', strtolower($nama))));
    $username = ($cleanName ? substr($cleanName, 0, 10) : 'dokter') . '_' . rand(100, 999);
    $password = password_hash('dokter123', PASSWORD_DEFAULT);

    if ($nama === '' || $id_poli === 0) {
        $msg_error = 'Nama dokter dan poliklinik wajib dipilih.';
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'dokter')")
                ->execute([$username, $password]);
            $id_user = $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO dokter (nama_dokter, id_poli, jadwal, id_user) VALUES (?, ?, ?, ?)")
                ->execute([$nama, $id_poli, $jadwal, $id_user]);
            $pdo->commit();
            $msg_success = "Dokter <strong>" . htmlspecialchars($nama) . "</strong> berhasil ditambahkan. Akun login dibuat: <code>$username</code> (password: <code>dokter123</code>)";
        } catch (Exception $e) {
            $pdo->rollBack();
            $msg_error = 'Gagal menambahkan data dokter: ' . $e->getMessage();
        }
    }
}

// ===== PROSES EDIT =====
if (isset($_POST['edit'])) {
    $id     = (int)($_POST['id_dokter'] ?? 0);
    $nama   = trim($_POST['nama_dokter'] ?? '');
    $id_poli= (int)($_POST['id_poli'] ?? 0);
    $jadwal = trim($_POST['jadwal'] ?? '');

    if ($nama === '' || $id_poli === 0 || $id === 0) {
        $msg_error = 'Nama dokter dan poliklinik wajib diisi dengan benar.';
    } else {
        $pdo->prepare("UPDATE dokter SET nama_dokter=?, id_poli=?, jadwal=? WHERE id_dokter=?")
            ->execute([$nama, $id_poli, $jadwal, $id]);
        $msg_success = "Data dokter <strong>" . htmlspecialchars($nama) . "</strong> berhasil diperbarui.";
    }
}

// ===== PROSES RESET PASSWORD =====
if (isset($_GET['reset_pwd'])) {
    $id_dok = (int)$_GET['reset_pwd'];
    $stmtUser = $pdo->prepare("SELECT id_user, nama_dokter FROM dokter WHERE id_dokter = ?");
    $stmtUser->execute([$id_dok]);
    $doc = $stmtUser->fetch();
    if ($doc && $doc['id_user']) {
        $newHash = password_hash('dokter123', PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $doc['id_user']]);
        $msg_success = "Password dokter <strong>" . htmlspecialchars($doc['nama_dokter']) . "</strong> berhasil direset ke: <code>dokter123</code>";
    }
}

// ===== PROSES HAPUS =====
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    // Cek apakah ada rekam medis terkait
    $cek = $pdo->prepare("SELECT COUNT(*) FROM rekam_medis WHERE id_dokter = ?");
    $cek->execute([$id]);
    $totalRM = (int)$cek->fetchColumn();

    if ($totalRM > 0) {
        $msg_error = "Tidak dapat menghapus dokter karena memiliki riwayat <strong>$totalRM rekam medis pasien</strong>. Hapus atau arsipkan data rekam medis terlebih dahulu demi integritas rekam medis.";
    } else {
        $stmt = $pdo->prepare("SELECT id_user, nama_dokter FROM dokter WHERE id_dokter = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $pdo->prepare("DELETE FROM dokter WHERE id_dokter = ?")->execute([$id]);
        if ($row && $row['id_user']) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$row['id_user']]);
        }
        $msg_success = 'Data dokter berhasil dihapus.';
    }
}

// ===== AMBIL SEMUA DATA DOKTER LENGKAP =====
$dokters = $pdo->query("
    SELECT 
        d.*, 
        p.nama_poli, 
        u.username,
        COALESCE(rm.total_rm, 0) AS total_pasien_ditangani,
        COALESCE(rm_today.today_rm, 0) AS pasien_hari_ini
    FROM dokter d
    LEFT JOIN poli p ON d.id_poli = p.id_poli
    LEFT JOIN users u ON d.id_user = u.id
    LEFT JOIN (
        SELECT id_dokter, COUNT(*) AS total_rm
        FROM rekam_medis
        GROUP BY id_dokter
    ) rm ON d.id_dokter = rm.id_dokter
    LEFT JOIN (
        SELECT id_dokter, COUNT(*) AS today_rm
        FROM rekam_medis
        WHERE DATE(tanggal) = CURDATE()
        GROUP BY id_dokter
    ) rm_today ON d.id_dokter = rm_today.id_dokter
    ORDER BY p.nama_poli ASC, d.nama_dokter ASC
")->fetchAll();

$polis = $pdo->query("SELECT * FROM poli ORDER BY nama_poli ASC")->fetchAll();

// Statistik Dokter
$totalDokter = count($dokters);
$poliTerisi = count(array_unique(array_filter(array_column($dokters, 'id_poli'))));
$totalPemeriksaanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM rekam_medis WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
$spesialisCount = 0;
foreach ($dokters as $d) {
    if (stripos($d['nama_dokter'], 'Sp.') !== false) {
        $spesialisCount++;
    }
}
$totalPoli = count($polis);
$dokterSpesialis = $spesialisCount;
$poliTerpenuhi = $poliTerisi;

// Helper Theme per Poliklinik (Konsisten dengan Data Poli)
function getPoliThemeDokter($nama_poli) {
    $nama = strtolower($nama_poli ?? '');
    if (strpos($nama, 'gigi') !== false) {
        return [
            'icon' => 'bi-emoji-smile-fill',
            'bg_soft' => '#ecfeff',
            'color' => '#0891b2',
            'border' => '#a5f3fc',
            'gradient' => 'linear-gradient(135deg, #06b6d4, #0891b2)',
            'tag' => 'Poli Gigi'
        ];
    } elseif (strpos($nama, 'kia') !== false || strpos($nama, 'anak') !== false || strpos($nama, 'ibu') !== false) {
        return [
            'icon' => 'bi-heart-pulse-fill',
            'bg_soft' => '#fff1f2',
            'color' => '#e11d48',
            'border' => '#fecdd3',
            'gradient' => 'linear-gradient(135deg, #f43f5e, #e11d48)',
            'tag' => 'Poli KIA'
        ];
    } elseif (strpos($nama, 'umum') !== false) {
        return [
            'icon' => 'bi-hospital-fill',
            'bg_soft' => '#ecfdf5',
            'color' => '#059669',
            'border' => '#a7f3d0',
            'gradient' => 'linear-gradient(135deg, #10b981, #059669)',
            'tag' => 'Poli Umum'
        ];
    } elseif (strpos($nama, 'mata') !== false) {
        return [
            'icon' => 'bi-eye-fill',
            'bg_soft' => '#eef2ff',
            'color' => '#4f46e5',
            'border' => '#c7d2fe',
            'gradient' => 'linear-gradient(135deg, #6366f1, #4f46e5)',
            'tag' => 'Poli Mata'
        ];
    } elseif (strpos($nama, 'tht') !== false) {
        return [
            'icon' => 'bi-soundwave',
            'bg_soft' => '#fffbeb',
            'color' => '#d97706',
            'border' => '#fde68a',
            'gradient' => 'linear-gradient(135deg, #f59e0b, #d97706)',
            'tag' => 'Poli THT'
        ];
    } else {
        return [
            'icon' => 'bi-clipboard2-pulse-fill',
            'bg_soft' => '#eff6ff',
            'color' => '#1d4ed8',
            'border' => '#bfdbfe',
            'gradient' => 'linear-gradient(135deg, #3b82f6, #1d4ed8)',
            'tag' => $nama_poli ?: 'Umum'
        ];
    }
}

// Untuk mode edit via URL (jika ada)
$editData = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM dokter WHERE id_dokter = ?");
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

/* Page Header Card */
.dokter-header-card {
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
.dokter-header-card::after {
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
.dokter-header-title {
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
.dokter-header-desc {
    color: #d1fae5 !important;
    font-size: 0.86rem !important;
    margin: 0 !important;
    max-width: 680px !important;
    line-height: 1.5 !important;
}

/* Stat Grid */
.dokter-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.dokter-stat-card {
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
.dokter-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.05);
}
.dokter-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.dokter-stat-info .label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 3px;
}
.dokter-stat-info .value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.dokter-stat-info .sub {
    font-size: 0.72rem;
    color: #94a3b8;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Toolbar & Filter Bar */
.dokter-toolbar {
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
.dokter-search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 420px;
}
.dokter-search-box i.search-ico {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.95rem;
}
.dokter-search-input {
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
.dokter-search-input:focus {
    background: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.dokter-search-clear {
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
.dokter-filter-chips {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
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

.dokter-actions-right {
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

.btn-tambah-dokter {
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
.btn-tambah-dokter:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(223, 159, 26, 0.5) !important;
    color: #000000 !important;
}

/* Dokter Table Container */
.dokter-table-card {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    overflow: hidden;
}
.dokter-table-header {
    padding: 16px 22px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafcfb;
}
.dokter-table-header .title {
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
    transition: background 0.15s ease;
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

/* Doctor Avatar & Profile Details */
.doctor-avatar-circle {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 0.95rem;
    flex-shrink: 0;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.06);
}
.doctor-name-text {
    font-size: 0.92rem;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
}
.doctor-id-badge {
    font-size: 0.68rem;
    font-weight: 700;
    color: #94a3b8;
    background: #f1f5f9;
    padding: 2px 6px;
    border-radius: 4px;
    letter-spacing: 0.04em;
}

/* Poli Chip */
.poli-badge-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.78rem;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 999px;
}

/* Schedule Pill */
.schedule-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 5px 11px;
    border-radius: 8px;
    font-size: 0.8rem;
    color: #334155;
    font-weight: 500;
}

/* Username Chip */
.username-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f1f5f9;
    color: #475569;
    padding: 4px 10px;
    border-radius: 6px;
    font-family: monospace;
    font-size: 0.79rem;
    border: 1px solid #e2e8f0;
}
.btn-copy-username {
    background: none;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    padding: 1px 3px;
    border-radius: 4px;
    transition: color 0.15s;
}
.btn-copy-username:hover {
    color: #16a34a;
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
.btn-action-more {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #64748b;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.15s;
}
.btn-action-more:hover {
    background: #e2e8f0;
    color: #1e293b;
}

/* ===== GRID CARD VIEW STYLES ===== */
.dokter-grid-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}
.dokter-card-item {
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
.dokter-card-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.07);
    border-color: #cbd5e1;
}
.dokter-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 14px;
}
.dokter-card-name {
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
    margin: 8px 0 4px;
    letter-spacing: -0.01em;
}

.dokter-card-schedule-box {
    background: #f8fafc;
    border-radius: 12px;
    padding: 12px 14px;
    margin: 14px 0;
    border: 1px solid #f1f5f9;
}
.dcs-label {
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 5px;
}
.dcs-val {
    font-size: 0.82rem;
    font-weight: 600;
    color: #1e293b;
}

.dokter-card-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.75rem;
    color: #64748b;
    margin-bottom: 16px;
    padding: 0 2px;
}

.dokter-card-footer {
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
    max-width: 600px;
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

/* Preset buttons for schedule */
.schedule-preset-btn {
    border: 1px dashed #cbd5e1;
    background: #f8fafc;
    color: #475569;
    font-size: 0.74rem;
    font-weight: 600;
    padding: 4px 9px;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.15s;
}
.schedule-preset-btn:hover {
    background: #ecfdf5;
    border-color: #10b981;
    color: #047857;
}

/* Empty State */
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

/* Responsive */
@media (max-width: 1200px) {
    .dokter-stat-grid { grid-template-columns: repeat(2, 1fr); }
    .dokter-grid-cards { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .dokter-stat-grid { grid-template-columns: 1fr; }
    .dokter-grid-cards { grid-template-columns: 1fr; }
    .dokter-toolbar { flex-direction: column; align-items: stretch; }
    .dokter-actions-right { margin-left: 0; justify-content: space-between; }
    .table-custom { font-size: 0.8rem; }
}
</style>

<!-- ===== PAGE HEADER ===== -->
<div class="dokter-header-card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:18px;position:relative;z-index:2;">
        <div>
            <div style="display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,0.12);border:1px solid rgba(223,159,26,0.45);padding:4px 14px;border-radius:999px;font-size:0.72rem;font-weight:800;color:#fef08a;letter-spacing:0.05em;margin-bottom:8px;backdrop-filter:blur(4px);">
                <span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#fbbf24;box-shadow:0 0 8px #fbbf24;"></span>
                <span>TENAGA MEDIS &amp; SPESIALIS PUSKESMAS MAKASSAR</span>
            </div>
            <h1 class="dokter-header-title">
                <i class="bi bi-people-fill" style="color:#df9f1a;"></i> Manajemen Data Dokter
            </h1>
            <p class="dokter-header-desc">
                Kelola daftar dokter spesialis dan dokter umum, penetapan poliklinik tugas, jadwal praktik harian, serta akun portal pemeriksaan medis terintegrasi.
            </p>
            <div style="display:flex;align-items:center;gap:14px;margin-top:10px;font-size:0.75rem;color:#a7f3d0;font-weight:700;flex-wrap:wrap;">
                <span><i class="bi bi-check-circle-fill" style="color:#34d399;"></i> <?= $totalDokter ?> Tenaga Medis Aktif</span>
                <span>&bull;</span>
                <span><i class="bi bi-star-fill" style="color:#fbbf24;"></i> <?= $spesialisCount ?> Dokter Spesialis</span>
                <span>&bull;</span>
                <span><i class="bi bi-hospital" style="color:#60a5fa;"></i> <?= $poliTerisi ?> / <?= $totalPoli ?> Poli Terisi</span>
            </div>
        </div>
        <div>
            <button onclick="openTambahDokterModal()" class="btn-tambah-dokter">
                <i class="bi bi-person-plus-fill" style="font-size:1rem;"></i> + Tambah Dokter Baru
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
<div class="dokter-stat-grid">
    <!-- Stat 1: Total Dokter -->
    <div class="dokter-stat-card">
        <div class="dokter-stat-icon" style="background:#ecfdf5;color:#10b981;">
            <i class="bi bi-person-badge-fill"></i>
        </div>
        <div class="dokter-stat-info">
            <div class="label">Total Dokter</div>
            <div class="value"><?= $totalDokter ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Orang</span></div>
            <div class="sub"><i class="bi bi-check2-circle" style="color:#10b981;"></i> Semua memiliki akun aktif</div>
        </div>
    </div>

    <!-- Stat 2: Poliklinik Tercover -->
    <div class="dokter-stat-card">
        <div class="dokter-stat-icon" style="background:#eff6ff;color:#2563eb;">
            <i class="bi bi-hospital-fill"></i>
        </div>
        <div class="dokter-stat-info">
            <div class="label">Poli Terpenuhi</div>
            <div class="value"><?= $poliTerisi ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">/ <?= count($polis) ?> Poli</span></div>
            <div class="sub"><i class="bi bi-shield-check" style="color:#2563eb;"></i> Dokter bertugas di setiap poli</div>
        </div>
    </div>

    <!-- Stat 3: Dokter Spesialis -->
    <div class="dokter-stat-card">
        <div class="dokter-stat-icon" style="background:#f5f3ff;color:#7c3aed;">
            <i class="bi bi-award-fill"></i>
        </div>
        <div class="dokter-stat-info">
            <div class="label">Dokter Spesialis</div>
            <div class="value"><?= $spesialisCount ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Spesialis</span></div>
            <div class="sub"><i class="bi bi-star-fill" style="color:#f59e0b;font-size:0.7rem;"></i> Sp.PD, Sp.KG, Sp.OG, Sp.A</div>
        </div>
    </div>

    <!-- Stat 4: Rekam Medis Hari Ini -->
    <div class="dokter-stat-card">
        <div class="dokter-stat-icon" style="background:#fffbeb;color:#d97706;">
            <i class="bi bi-clipboard2-pulse-fill"></i>
        </div>
        <div class="dokter-stat-info">
            <div class="label">Pemeriksaan Hari Ini</div>
            <div class="value"><?= $totalPemeriksaanHariIni ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Pasien</span></div>
            <div class="sub"><i class="bi bi-clock-history" style="color:#d97706;"></i> Rekam medis terinput hari ini</div>
        </div>
    </div>
</div>

<!-- ===== TOOLBAR (SEARCH, FILTER & VIEW TOGGLE) ===== -->
<div class="dokter-toolbar">
    <!-- Live Search -->
    <div class="dokter-search-box">
        <i class="bi bi-search search-ico"></i>
        <input type="text" id="searchInputDokter" class="dokter-search-input" placeholder="Cari nama dokter, spesialisasi, poli, jadwal, atau username..." onkeyup="filterDokterList()">
        <button id="clearSearchBtn" class="dokter-search-clear" onclick="clearSearchDokter()"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- Filter Chips -->
    <div class="dokter-filter-chips">
        <div class="filter-chip active" data-filter="all" onclick="applyFilterDokter(this, 'all')">
            Semua (<?= $totalDokter ?>)
        </div>
        <?php foreach ($polis as $p): ?>
        <div class="filter-chip" data-filter="poli-<?= $p['id_poli'] ?>" onclick="applyFilterDokter(this, 'poli-<?= $p['id_poli'] ?>')">
            <?= htmlspecialchars($p['nama_poli']) ?>
        </div>
        <?php endforeach; ?>
        <div class="filter-chip" data-filter="spesialis" onclick="applyFilterDokter(this, 'spesialis')">
            <i class="bi bi-star mr-1"></i> Dokter Spesialis
        </div>
    </div>

    <!-- Right Actions: View Mode Switcher -->
    <div class="dokter-actions-right">
        <div class="view-switch">
            <button id="btnViewTable" class="view-switch-btn active" onclick="switchDokterView('table')" title="Tampilan Tabel">
                <i class="bi bi-list-ul"></i> Tabel
            </button>
            <button id="btnViewGrid" class="view-switch-btn" onclick="switchDokterView('grid')" title="Tampilan Kartu">
                <i class="bi bi-grid-fill"></i> Kartu
            </button>
        </div>
    </div>
</div>

<!-- ===== EMPTY STATE (Jika database dokter kosong) ===== -->
<?php if (count($dokters) === 0): ?>
<div class="dokter-table-card" style="padding:60px 20px;text-align:center;">
    <div style="width:72px;height:72px;background:#f0fdf4;border-radius:20px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;color:#16a34a;font-size:2.2rem;">
        <i class="bi bi-person-badge"></i>
    </div>
    <h3 style="font-size:1.15rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Belum Ada Data Dokter</h3>
    <p style="font-size:0.85rem;color:#64748b;margin:0 0 20px;max-width:400px;margin-left:auto;margin-right:auto;">
        Tambahkan dokter baru untuk mulai menugaskan dokter ke poliklinik dan membuat akun login pemeriksaan medis.
    </p>
    <button onclick="openTambahDokterModal()" class="btn-tambah-dokter">
        <i class="bi bi-person-plus-fill"></i> Tambah Dokter Sekarang
    </button>
</div>
<?php else: ?>

<!-- ===== CONTAINER 1: TABLE VIEW ===== -->
<div id="tableViewContainer" class="dokter-table-card">
    <div class="dokter-table-header">
        <div class="title">
            <i class="bi bi-person-badge-fill" style="color:#16a34a;font-size:1.1rem;"></i>
            <span>Daftar Tenaga Dokter</span>
            <span style="background:#ecfdf5;color:#047857;font-size:0.75rem;font-weight:700;padding:2px 10px;border-radius:999px;border:1px solid #a7f3d0;" id="tableCountBadge">
                <?= count($dokters) ?> Dokter
            </span>
        </div>
        <div style="font-size:0.76rem;color:#94a3b8;">
            <i class="bi bi-info-circle mr-1"></i> Password default akun dokter adalah <code>dokter123</code>
        </div>
    </div>

    <div style="overflow-x:auto;">
        <table class="table-custom">
            <thead>
                <tr>
                    <th style="width:50px;text-align:center;">#</th>
                    <th style="min-width:240px;">Nama Dokter</th>
                    <th style="min-width:160px;">Poliklinik</th>
                    <th style="min-width:220px;">Jadwal Praktik</th>
                    <th style="min-width:170px;">Username Login</th>
                    <th style="min-width:140px;text-align:center;">Pasien Ditangani</th>
                    <th style="width:160px;text-align:center;">Aksi</th>
                </tr>
            </thead>
            <tbody id="dokterTableBody">
                <?php 
                $avatarThemes = [
                    ['bg' => '#ecfdf5', 'fg' => '#059669', 'grad' => 'linear-gradient(135deg, #10b981, #059669)'],
                    ['bg' => '#eff6ff', 'fg' => '#2563eb', 'grad' => 'linear-gradient(135deg, #3b82f6, #1d4ed8)'],
                    ['bg' => '#fff1f2', 'fg' => '#e11d48', 'grad' => 'linear-gradient(135deg, #f43f5e, #be123c)'],
                    ['bg' => '#f5f3ff', 'fg' => '#7c3aed', 'grad' => 'linear-gradient(135deg, #8b5cf6, #6d28d9)'],
                    ['bg' => '#fffbeb', 'fg' => '#d97706', 'grad' => 'linear-gradient(135deg, #f59e0b, #b45309)'],
                    ['bg' => '#ecfeff', 'fg' => '#0891b2', 'grad' => 'linear-gradient(135deg, #06b6d4, #0e7490)']
                ];

                foreach ($dokters as $i => $d): 
                    $theme = getPoliThemeDokter($d['nama_poli']);
                    $av = $avatarThemes[$i % count($avatarThemes)];
                    $isSpesialis = stripos($d['nama_dokter'], 'Sp.') !== false;
                    $initials = 'DR';
                    $cleanN = trim(str_ireplace(['dr.', 'drg.'], '', $d['nama_dokter']));
                    $words = explode(' ', $cleanN);
                    if (count($words) >= 2) {
                        $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
                    } else {
                        $initials = strtoupper(substr($cleanN, 0, 2));
                    }
                ?>
                <tr class="dokter-row"
                    data-nama="<?= strtolower(htmlspecialchars($d['nama_dokter'])) ?>"
                    data-poli="poli-<?= $d['id_poli'] ?>"
                    data-poliname="<?= strtolower(htmlspecialchars($d['nama_poli'] ?? '')) ?>"
                    data-jadwal="<?= strtolower(htmlspecialchars($d['jadwal'] ?? '')) ?>"
                    data-username="<?= strtolower(htmlspecialchars($d['username'] ?? '')) ?>"
                    data-spesialis="<?= $isSpesialis ? '1' : '0' ?>">

                    <!-- Kolom # -->
                    <td style="text-align:center;font-weight:700;color:#94a3b8;font-size:0.8rem;">
                        <?= $i + 1 ?>
                    </td>

                    <!-- Kolom Nama Dokter -->
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <div class="doctor-avatar-circle" style="background:<?= $av['bg'] ?>;color:<?= $av['fg'] ?>;border:1px solid <?= $av['fg'] ?>22;">
                                <span><?= $initials ?></span>
                            </div>
                            <div>
                                <div class="doctor-name-text">
                                    <span><?= htmlspecialchars($d['nama_dokter']) ?></span>
                                    <?php if ($isSpesialis): ?>
                                        <span style="background:#fef3c7;color:#92400e;font-size:0.68rem;font-weight:700;padding:2px 6px;border-radius:4px;border:1px solid #fde68a;">
                                            SPESIALIS
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex;align-items:center;gap:8px;margin-top:3px;">
                                    <span class="doctor-id-badge">ID: <?= str_pad($d['id_dokter'], 3, '0', STR_PAD_LEFT) ?></span>
                                    <span style="font-size:0.75rem;color:#64748b;">
                                        <?= htmlspecialchars($d['nama_poli'] ? 'Unit ' . $d['nama_poli'] : 'Belum ada poli') ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Kolom Poliklinik -->
                    <td>
                        <span class="poli-badge-pill" style="background:<?= $theme['bg_soft'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;">
                            <i class="bi <?= $theme['icon'] ?>"></i>
                            <span><?= htmlspecialchars($d['nama_poli'] ?? 'Belum Ditentukan') ?></span>
                        </span>
                    </td>

                    <!-- Kolom Jadwal Praktik -->
                    <td>
                        <?php if (!empty($d['jadwal'])): ?>
                            <div class="schedule-pill">
                                <i class="bi bi-clock-fill" style="color:#16a34a;font-size:0.85rem;"></i>
                                <span><?= htmlspecialchars($d['jadwal']) ?></span>
                            </div>
                        <?php else: ?>
                            <span style="color:#cbd5e1;font-size:0.8rem;font-style:italic;">Jadwal belum ditentukan</span>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Username Login -->
                    <td>
                        <div class="username-chip">
                            <i class="bi bi-person-circle" style="color:#94a3b8;"></i>
                            <span><?= htmlspecialchars($d['username'] ?? '-') ?></span>
                            <button type="button" class="btn-copy-username" title="Salin Username" onclick="copyText('<?= htmlspecialchars($d['username'] ?? '') ?>', this)">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </div>
                    </td>

                    <!-- Kolom Pasien Ditangani -->
                    <td style="text-align:center;">
                        <span style="font-size:0.86rem;font-weight:700;color:#0f172a;">
                            <?= $d['total_pasien_ditangani'] ?> Pasien
                        </span>
                        <?php if ($d['pasien_hari_ini'] > 0): ?>
                            <div style="font-size:0.72rem;color:#059669;font-weight:600;margin-top:2px;">
                                +<?= $d['pasien_hari_ini'] ?> hari ini
                            </div>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Aksi -->
                    <td style="text-align:center;">
                        <div class="action-btn-group">
                            <button type="button" class="btn-action-edit"
                                onclick="openEditDokterModal(<?= $d['id_dokter'] ?>, '<?= addslashes(htmlspecialchars($d['nama_dokter'])) ?>', <?= (int)$d['id_poli'] ?>, '<?= addslashes(htmlspecialchars($d['jadwal'] ?? '')) ?>', '<?= addslashes(htmlspecialchars($d['username'] ?? '')) ?>')"
                                title="Edit Data Dokter">
                                <i class="bi bi-pencil-fill"></i> Edit
                            </button>
                            <button type="button" class="btn-action-delete"
                                onclick="confirmDeleteDokter(<?= $d['id_dokter'] ?>, '<?= addslashes(htmlspecialchars($d['nama_dokter'])) ?>', <?= (int)$d['total_pasien_ditangani'] ?>)"
                                title="Hapus Dokter">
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
<div id="gridViewContainer" class="dokter-grid-cards" style="display:none;">
    <?php foreach ($dokters as $i => $d): 
        $theme = getPoliThemeDokter($d['nama_poli']);
        $av = $avatarThemes[$i % count($avatarThemes)];
        $isSpesialis = stripos($d['nama_dokter'], 'Sp.') !== false;
        $cleanN = trim(str_ireplace(['dr.', 'drg.'], '', $d['nama_dokter']));
        $words = explode(' ', $cleanN);
        $initials = (count($words) >= 2) ? strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1)) : strtoupper(substr($cleanN, 0, 2));
    ?>
    <div class="dokter-card-item dokter-row"
        data-nama="<?= strtolower(htmlspecialchars($d['nama_dokter'])) ?>"
        data-poli="poli-<?= $d['id_poli'] ?>"
        data-poliname="<?= strtolower(htmlspecialchars($d['nama_poli'] ?? '')) ?>"
        data-jadwal="<?= strtolower(htmlspecialchars($d['jadwal'] ?? '')) ?>"
        data-username="<?= strtolower(htmlspecialchars($d['username'] ?? '')) ?>"
        data-spesialis="<?= $isSpesialis ? '1' : '0' ?>">
        
        <div>
            <!-- Top Row: Avatar & Poli Badge -->
            <div class="dokter-card-top">
                <div class="doctor-avatar-circle" style="background:<?= $av['bg'] ?>;color:<?= $av['fg'] ?>;width:52px;height:52px;font-size:1.15rem;border:1.5px solid <?= $av['fg'] ?>33;">
                    <span><?= $initials ?></span>
                </div>
                <div style="display:flex;flex-direction:column;align-items:flex-end;gap:5px;">
                    <span class="poli-badge-pill" style="background:<?= $theme['bg_soft'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;">
                        <i class="bi <?= $theme['icon'] ?>"></i>
                        <?= htmlspecialchars($d['nama_poli'] ?? 'Umum') ?>
                    </span>
                    <span class="doctor-id-badge">ID: <?= str_pad($d['id_dokter'], 3, '0', STR_PAD_LEFT) ?></span>
                </div>
            </div>

            <!-- Doctor Name & Title -->
            <div>
                <h3 class="dokter-card-name"><?= htmlspecialchars($d['nama_dokter']) ?></h3>
                <div style="display:flex;align-items:center;gap:6px;">
                    <?php if ($isSpesialis): ?>
                        <span style="background:#fef3c7;color:#92400e;font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:6px;border:1px solid #fde68a;">
                            DOKTER SPESIALIS
                        </span>
                    <?php else: ?>
                        <span style="background:#f1f5f9;color:#475569;font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:6px;">
                            DOKTER UMUM
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Schedule Box -->
            <div class="dokter-card-schedule-box">
                <div class="dcs-label">
                    <i class="bi bi-calendar-week" style="color:#16a34a;"></i> JADWAL PRAKTIK
                </div>
                <div class="dcs-val">
                    <?= !empty($d['jadwal']) ? htmlspecialchars($d['jadwal']) : '<span style="color:#94a3b8;font-style:italic;">Belum ada jadwal diatur</span>' ?>
                </div>
            </div>

            <!-- Meta: Login Account & Total Patients -->
            <div class="dokter-card-meta">
                <div style="display:flex;align-items:center;gap:6px;">
                    <i class="bi bi-person-lock" style="color:#94a3b8;"></i>
                    <code style="background:#f1f5f9;padding:2px 6px;border-radius:4px;font-size:0.75rem;">
                        <?= htmlspecialchars($d['username'] ?? '-') ?>
                    </code>
                </div>
                <div>
                    <i class="bi bi-clipboard2-pulse mr-1" style="color:#16a34a;"></i>
                    <strong><?= $d['total_pasien_ditangani'] ?></strong> Pasien Ditangani
                </div>
            </div>
        </div>

        <!-- Footer Card Actions -->
        <div class="dokter-card-footer">
            <button type="button" class="btn-action-edit" style="flex:1;justify-content:center;padding:8px 12px;"
                onclick="openEditDokterModal(<?= $d['id_dokter'] ?>, '<?= addslashes(htmlspecialchars($d['nama_dokter'])) ?>', <?= (int)$d['id_poli'] ?>, '<?= addslashes(htmlspecialchars($d['jadwal'] ?? '')) ?>', '<?= addslashes(htmlspecialchars($d['username'] ?? '')) ?>')">
                <i class="bi bi-pencil-fill"></i> Edit
            </button>
            <button type="button" class="btn-action-delete" style="flex:1;justify-content:center;padding:8px 12px;"
                onclick="confirmDeleteDokter(<?= $d['id_dokter'] ?>, '<?= addslashes(htmlspecialchars($d['nama_dokter'])) ?>', <?= (int)$d['total_pasien_ditangani'] ?>)">
                <i class="bi bi-trash3-fill"></i> Hapus
            </button>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Empty Filter Result Alert -->
<div id="emptySearchBoxDokter" class="empty-search-state">
    <i class="bi bi-search"></i>
    <h3 style="font-size:1.1rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Tidak Ada Dokter yang Sesuai</h3>
    <p style="font-size:0.85rem;color:#64748b;margin:0 0 16px;">
        Tidak ditemukan dokter dengan kata kunci atau filter poliklinik yang Anda pilih.
    </p>
    <button onclick="clearSearchDokter()" class="filter-chip active" style="display:inline-block;padding:8px 18px;border-radius:10px;">
        <i class="bi bi-arrow-counterclockwise"></i> Reset Pencarian & Filter
    </button>
</div>

<?php endif; ?>

<!-- ===== MODAL 1: TAMBAH / EDIT DOKTER ===== -->
<div id="modalDokter" class="modal-overlay">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 id="modalDokterTitle" class="modal-title">
                <i class="bi bi-person-plus-fill" style="color:#16a34a;"></i>
                <span>Tambah Dokter Baru</span>
            </h3>
            <button type="button" class="modal-close-btn" onclick="closeDokterModal()">&times;</button>
        </div>

        <form method="POST" id="formDokter">
            <input type="hidden" name="id_dokter" id="formIdDokter" value="">
            
            <div class="modal-body">
                <!-- Info Otomatisasi Akun Dokter -->
                <div id="accountInfoBanner" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:12px 16px;font-size:0.8rem;color:#15803d;margin-bottom:18px;display:flex;align-items:flex-start;gap:10px;">
                    <i class="bi bi-shield-check" style="font-size:1.1rem;margin-top:2px;"></i>
                    <div style="line-height:1.45;">
                        <strong>Pembuatan Akun Otomatis:</strong> Username login akan dibuatkan otomatis dan password standar diatur ke <strong><code>dokter123</code></strong>. Dokter dapat langsung login ke portal pemeriksaan.
                    </div>
                </div>

                <!-- Input Nama Dokter -->
                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.8rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Nama Lengkap Beserta Gelar <span style="color:#dc2626;">*</span>
                    </label>
                    <div style="position:relative;">
                        <i class="bi bi-person" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:1.1rem;"></i>
                        <input type="text" name="nama_dokter" id="inputNamaDokter" required
                            placeholder="Contoh: dr. Budi Santoso, Sp.PD"
                            style="width:100%;padding:10px 14px 10px 38px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;transition:border 0.2s;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateDokterModalPreview()">
                    </div>
                </div>

                <!-- Input Poliklinik -->
                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.8rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Poliklinik Tugas <span style="color:#dc2626;">*</span>
                    </label>
                    <div style="position:relative;">
                        <i class="bi bi-hospital" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:1rem;"></i>
                        <select name="id_poli" id="selectPoliDokter" required
                            style="width:100%;padding:10px 14px 10px 38px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;background:#fff;transition:border 0.2s;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            onchange="updateDokterModalPreview()">
                            <option value="">-- Pilih Poliklinik Penugasan --</option>
                            <?php foreach ($polis as $p): ?>
                                <option value="<?= $p['id_poli'] ?>"><?= htmlspecialchars($p['nama_poli']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Input Jadwal Praktik -->
                <div style="margin-bottom:18px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
                        <label style="font-size:0.8rem;font-weight:700;color:#1e293b;">
                            Jadwal Shift Praktik
                        </label>
                        <span style="font-size:0.72rem;color:#64748b;">Preset cepat:</span>
                    </div>

                    <!-- Preset Jam Cepat -->
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;">
                        <button type="button" class="schedule-preset-btn" onclick="applySchedulePreset('Senin - Jumat (08:00 - 14:00)')">Senin - Jumat (Pagi)</button>
                        <button type="button" class="schedule-preset-btn" onclick="applySchedulePreset('Senin, Rabu & Jumat (08:00 - 13:00)')">Senin, Rabu & Jumat</button>
                        <button type="button" class="schedule-preset-btn" onclick="applySchedulePreset('Selasa & Kamis (08:00 - 12:00)')">Selasa & Kamis</button>
                        <button type="button" class="schedule-preset-btn" onclick="applySchedulePreset('Senin - Rabu (13:00 - 18:00)')">Shift Siang (13:00-18:00)</button>
                    </div>

                    <div style="position:relative;">
                        <i class="bi bi-clock" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:1rem;"></i>
                        <input type="text" name="jadwal" id="inputJadwalDokter"
                            placeholder="Contoh: Senin - Jumat (08:00 - 14:00)"
                            style="width:100%;padding:10px 14px 10px 38px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;transition:border 0.2s;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateDokterModalPreview()">
                    </div>
                </div>

                <!-- Pratinjau Kartu -->
                <div>
                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">
                        Pratinjau Kartu Dokter:
                    </label>
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;display:flex;align-items:center;gap:12px;">
                        <div id="previewDokterAvatar" class="doctor-avatar-circle" style="background:#ecfdf5;color:#059669;width:44px;height:44px;">
                            <span id="previewDokterInitials">DR</span>
                        </div>
                        <div style="flex:1;">
                            <div style="font-weight:700;color:#0f172a;font-size:0.92rem;" id="previewDokterNama">dr. Nama Dokter</div>
                            <div style="display:flex;align-items:center;gap:8px;margin-top:3px;">
                                <span id="previewDokterPoli" style="background:#ecfdf5;color:#059669;font-size:0.72rem;font-weight:700;padding:2px 8px;border-radius:6px;">Poli Umum</span>
                                <span id="previewDokterJadwal" style="font-size:0.75rem;color:#64748b;">Jadwal belum ditentukan</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" onclick="closeDokterModal()" 
                    style="background:#f1f5f9;color:#475569;border:none;padding:9px 18px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;">
                    Batal
                </button>
                <button type="submit" id="btnSubmitDokterModal" name="tambah"
                    style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 24px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                    <i class="bi bi-check-circle-fill"></i>
                    <span id="btnSubmitDokterText">Simpan Data Dokter</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL 2: KONFIRMASI HAPUS ELEGAN ===== -->
<div id="modalDeleteDokterConfirm" class="modal-overlay">
    <div class="modal-dialog" style="max-width:460px;">
        <div class="modal-body" style="padding:28px 24px;text-align:center;">
            <div id="deleteDokterIconBox" style="width:64px;height:64px;background:#fff1f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;color:#e11d48;font-size:1.8rem;">
                <i class="bi bi-trash3-fill"></i>
            </div>
            
            <h3 id="deleteDokterTitle" style="font-size:1.15rem;font-weight:800;color:#0f172a;margin:0 0 8px;">
                Hapus Dokter?
            </h3>

            <div id="deleteDokterMessage" style="font-size:0.86rem;color:#64748b;line-height:1.5;margin-bottom:24px;">
                Apakah Anda yakin ingin menghapus data dokter ini?
            </div>

            <div style="display:flex;gap:10px;justify-content:center;">
                <button type="button" onclick="closeDeleteDokterModal()"
                    style="background:#f1f5f9;color:#475569;border:none;padding:10px 22px;border-radius:10px;font-size:0.86rem;font-weight:600;cursor:pointer;">
                    Batalkan
                </button>
                <a id="btnConfirmDeleteDokter" href="#"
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
function switchDokterView(mode) {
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
        localStorage.setItem('dokter_view_mode', 'grid');
    } else {
        tableContainer.style.display = 'block';
        gridContainer.style.display = 'none';
        btnTable.classList.add('active');
        btnGrid.classList.remove('active');
        localStorage.setItem('dokter_view_mode', 'table');
    }
}

// Restore saved view preference
document.addEventListener('DOMContentLoaded', function() {
    const saved = localStorage.getItem('dokter_view_mode');
    if (saved === 'grid') {
        switchDokterView('grid');
    }
});

// 2. LIVE SEARCH & FILTER
let currentDokterFilter = 'all';

function applyFilterDokter(el, filter) {
    currentDokterFilter = filter;
    document.querySelectorAll('.filter-chip').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    filterDokterList();
}

function clearSearchDokter() {
    const input = document.getElementById('searchInputDokter');
    input.value = '';
    currentDokterFilter = 'all';
    document.querySelectorAll('.filter-chip').forEach((c, idx) => {
        if (idx === 0) c.classList.add('active');
        else c.classList.remove('active');
    });
    filterDokterList();
}

function filterDokterList() {
    const input = document.getElementById('searchInputDokter');
    const query = input.value.trim().toLowerCase();
    const clearBtn = document.getElementById('clearSearchBtn');
    if (clearBtn) clearBtn.style.display = query ? 'block' : 'none';

    const rows = document.querySelectorAll('.dokter-row');
    let visibleCount = 0;

    rows.forEach(r => {
        const nama = r.getAttribute('data-nama') || '';
        const poliAttr = r.getAttribute('data-poli') || '';
        const poliName = r.getAttribute('data-poliname') || '';
        const jadwal = r.getAttribute('data-jadwal') || '';
        const username = r.getAttribute('data-username') || '';
        const isSpesialis = r.getAttribute('data-spesialis') === '1';

        const matchQuery = !query || 
            nama.includes(query) || 
            poliName.includes(query) || 
            jadwal.includes(query) || 
            username.includes(query);

        let matchFilter = true;
        if (currentDokterFilter === 'all') {
            matchFilter = true;
        } else if (currentDokterFilter === 'spesialis') {
            matchFilter = isSpesialis;
        } else {
            matchFilter = (poliAttr === currentDokterFilter);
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
        const gridContainer = document.getElementById('gridViewContainer');
        const count = gridContainer ? Math.ceil(visibleCount / 2) : visibleCount;
        badge.innerText = count + ' Dokter';
    }

    // Toggle Empty State
    const emptyBox = document.getElementById('emptySearchBoxDokter');
    if (emptyBox) {
        emptyBox.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

// 3. MODAL TAMBAH & EDIT DOKTER LOGIC
function openTambahDokterModal() {
    document.getElementById('formIdDokter').value = '';
    document.getElementById('inputNamaDokter').value = '';
    document.getElementById('selectPoliDokter').value = '';
    document.getElementById('inputJadwalDokter').value = '';

    document.getElementById('modalDokterTitle').innerHTML = '<i class="bi bi-person-plus-fill" style="color:#16a34a;"></i> <span>Tambah Dokter Baru</span>';

    const btnSubmit = document.getElementById('btnSubmitDokterModal');
    btnSubmit.name = 'tambah';
    document.getElementById('btnSubmitDokterText').innerText = 'Simpan Data Dokter';

    document.getElementById('accountInfoBanner').style.display = 'flex';
    updateDokterModalPreview();

    document.getElementById('modalDokter').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaDokter').focus(), 150);
}

function openEditDokterModal(id, nama, idPoli, jadwal, username) {
    document.getElementById('formIdDokter').value = id;
    document.getElementById('inputNamaDokter').value = nama;
    document.getElementById('selectPoliDokter').value = idPoli;
    document.getElementById('inputJadwalDokter').value = jadwal;

    document.getElementById('modalDokterTitle').innerHTML = '<i class="bi bi-pencil-square" style="color:#2563eb;"></i> <span>Edit Data Dokter</span>';

    const btnSubmit = document.getElementById('btnSubmitDokterModal');
    btnSubmit.name = 'edit';
    document.getElementById('btnSubmitDokterText').innerText = 'Simpan Perubahan';

    document.getElementById('accountInfoBanner').style.display = 'none';
    updateDokterModalPreview();

    document.getElementById('modalDokter').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaDokter').focus(), 150);
}

function closeDokterModal() {
    document.getElementById('modalDokter').classList.remove('active');
}

function applySchedulePreset(val) {
    document.getElementById('inputJadwalDokter').value = val;
    updateDokterModalPreview();
}

function updateDokterModalPreview() {
    const nama = document.getElementById('inputNamaDokter').value.trim();
    const selectPoli = document.getElementById('selectPoliDokter');
    const poliText = selectPoli.options[selectPoli.selectedIndex]?.text || 'Poli Belum Dipilih';
    const jadwal = document.getElementById('inputJadwalDokter').value.trim();

    const titleEl = document.getElementById('previewDokterNama');
    const poliEl = document.getElementById('previewDokterPoli');
    const jadwalEl = document.getElementById('previewDokterJadwal');
    const initialsEl = document.getElementById('previewDokterInitials');

    titleEl.innerText = nama ? nama : 'dr. Nama Dokter';
    poliEl.innerText = selectPoli.value ? poliText : 'Poli Belum Dipilih';
    jadwalEl.innerText = jadwal ? jadwal : 'Jadwal belum ditentukan';

    if (nama) {
        const clean = nama.replace(/dr\.|drg\./gi, '').trim();
        const parts = clean.split(' ');
        if (parts.length >= 2) {
            initialsEl.innerText = (parts[0][0] + parts[1][0]).toUpperCase();
        } else {
            initialsEl.innerText = clean.substring(0, 2).toUpperCase();
        }
    } else {
        initialsEl.innerText = 'DR';
    }
}

// 4. MODAL KONFIRMASI HAPUS
function confirmDeleteDokter(id, nama, totalRM) {
    const modal = document.getElementById('modalDeleteDokterConfirm');
    const titleEl = document.getElementById('deleteDokterTitle');
    const msgEl = document.getElementById('deleteDokterMessage');
    const btnConfirm = document.getElementById('btnConfirmDeleteDokter');
    const iconBox = document.getElementById('deleteDokterIconBox');

    if (totalRM > 0) {
        iconBox.style.background = '#fffbeb';
        iconBox.style.color = '#d97706';
        iconBox.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i>';

        titleEl.innerText = 'Tidak Dapat Menghapus Dokter';
        msgEl.innerHTML = `
            Dokter <strong>${nama}</strong> telah menangani <strong>${totalRM} riwayat rekam medis pasien</strong>.<br>
            Untuk menjaga integritas rekam medis dan hukum kesehatan, dokter dengan riwayat medis tidak dapat dihapus.
        `;
        btnConfirm.style.display = 'none';
    } else {
        iconBox.style.background = '#fff1f2';
        iconBox.style.color = '#e11d48';
        iconBox.innerHTML = '<i class="bi bi-trash3-fill"></i>';

        titleEl.innerText = 'Hapus Dokter?';
        msgEl.innerHTML = `
            Apakah Anda yakin ingin menghapus data dokter <strong>${nama}</strong> beserta akun login terkait?<br>
            Tindakan ini tidak dapat dibatalkan.
        `;
        btnConfirm.style.display = 'inline-flex';
        btnConfirm.href = `dokter_mgmt.php?hapus=${id}`;
        btnConfirm.style.background = '#e11d48';
        btnConfirm.innerHTML = '<i class="bi bi-trash3-fill"></i> Ya, Hapus Dokter';
    }

    modal.classList.add('active');
}

function closeDeleteDokterModal() {
    document.getElementById('modalDeleteDokterConfirm').classList.remove('active');
}

// 5. COPY CLIPBOARD
function copyText(text, btn) {
    if (!text || text === '-') return;
    navigator.clipboard.writeText(text).then(() => {
        const icon = btn.querySelector('i');
        icon.className = 'bi bi-check-lg text-emerald-600';
        setTimeout(() => { icon.className = 'bi bi-clipboard'; }, 1500);
    });
}

// Close Modals on ESC or backdrop click
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeDokterModal();
        closeDeleteDokterModal();
    }
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeDokterModal();
            closeDeleteDokterModal();
        }
    });
});

// Auto-open modal jika URL ?edit=X
<?php if ($editData): ?>
openEditDokterModal(<?= $editData['id_dokter'] ?>, '<?= addslashes(htmlspecialchars($editData['nama_dokter'])) ?>', <?= (int)$editData['id_poli'] ?>, '<?= addslashes(htmlspecialchars($editData['jadwal'] ?? '')) ?>', '');
<?php endif; ?>
</script>

<?php include '../includes/admin_footer.php'; ?>
