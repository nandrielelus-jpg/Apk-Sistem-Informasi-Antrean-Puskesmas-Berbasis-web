<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Manajemen Stok Obat';
$pageBreadcrumb = 'Puskesmas &rsaquo; Farmasi &rsaquo; Stok Obat';

$msg = '';

// CRUD OBAT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $nama   = trim($_POST['nama_obat'] ?? '');
        $kat    = trim($_POST['kategori'] ?? 'Lainnya');
        $satuan = trim($_POST['satuan'] ?? 'Tablet');
        $stok   = (int)($_POST['stok'] ?? 0);
        $harga  = (float)($_POST['harga'] ?? 0);

        if ($nama === '') {
            $msg = ['type' => 'error', 'text' => 'Nama obat wajib diisi.'];
        } else {
            if ($_POST['action'] === 'tambah') {
                $stmt = $pdo->prepare("INSERT INTO obat (nama_obat, kategori, satuan, stok, harga) VALUES (?,?,?,?,?)");
                $stmt->execute([$nama, $kat, $satuan, $stok, $harga]);
                $msg = ['type' => 'success', 'text' => "Obat <strong>$nama</strong> berhasil ditambahkan ke inventaris!"];
            } elseif ($_POST['action'] === 'edit') {
                $id = (int)$_POST['id_obat'];
                $stmt = $pdo->prepare("UPDATE obat SET nama_obat=?, kategori=?, satuan=?, stok=?, harga=? WHERE id_obat=?");
                $stmt->execute([$nama, $kat, $satuan, $stok, $harga, $id]);
                $msg = ['type' => 'success', 'text' => "Data obat <strong>$nama</strong> berhasil diperbarui!"];
            }
        }
    }
}

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM obat WHERE id_obat = ?")->execute([$id]);
    header("Location: obat.php?msg=deleted");
    exit;
}

// Fetch all drugs
$obats = $pdo->query("SELECT * FROM obat ORDER BY nama_obat ASC")->fetchAll();

$editObat = null;
if (isset($_GET['edit'])) {
    $stmtE = $pdo->prepare("SELECT * FROM obat WHERE id_obat = ?");
    $stmtE->execute([(int)$_GET['edit']]);
    $editObat = $stmtE->fetch();
}

$kategoriList = ['Antibiotik', 'Analgesik', 'Vitamin', 'Antihipertensi', 'Antidiabetes', 'Lainnya'];

// Statistik Farmasi
$totalJenisObat = count($obats);
$totalStokFisik = 0;
$totalValuasi = 0;
$stokMenipisCount = 0;

foreach ($obats as $o) {
    $totalStokFisik += (int)$o['stok'];
    $totalValuasi   += ((int)$o['stok'] * (float)$o['harga']);
    if ((int)$o['stok'] <= 50) {
        $stokMenipisCount++;
    }
}

// Helper Theme per Kategori Obat
function getObatTheme($kategori) {
    switch ($kategori) {
        case 'Antibiotik':
            return ['icon' => 'bi-shield-plus', 'bg' => '#fef2f2', 'color' => '#dc2626', 'border' => '#fecdd3', 'grad' => 'linear-gradient(135deg, #ef4444, #b91c1c)'];
        case 'Analgesik':
            return ['icon' => 'bi-bandaid', 'bg' => '#fff7ed', 'color' => '#ea580c', 'border' => '#fed7aa', 'grad' => 'linear-gradient(135deg, #f97316, #c2410c)'];
        case 'Vitamin':
            return ['icon' => 'bi-apple', 'bg' => '#f0fdf4', 'color' => '#16a34a', 'border' => '#bbf7d0', 'grad' => 'linear-gradient(135deg, #22c55e, #15803d)'];
        case 'Antihipertensi':
            return ['icon' => 'bi-heart-pulse', 'bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe', 'grad' => 'linear-gradient(135deg, #3b82f6, #1d4ed8)'];
        case 'Antidiabetes':
            return ['icon' => 'bi-droplet-half', 'bg' => '#faf5ff', 'color' => '#9333ea', 'border' => '#e9d5ff', 'grad' => 'linear-gradient(135deg, #a855f7, #7e22ce)'];
        default:
            return ['icon' => 'bi-capsule', 'bg' => '#f8fafc', 'color' => '#475569', 'border' => '#e2e8f0', 'grad' => 'linear-gradient(135deg, #64748b, #334155)'];
    }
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

/* Page Header Banner */
.obat-header-card {
    background: linear-gradient(135deg, #065f46 0%, #047857 50%, #059669 100%);
    border-radius: 20px;
    padding: 28px 32px;
    color: #ffffff;
    margin-bottom: 24px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 25px -5px rgba(5, 150, 105, 0.25);
}
.obat-header-card::after {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 320px;
    height: 320px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, rgba(255,255,255,0) 70%);
    border-radius: 50%;
    pointer-events: none;
}
.obat-header-title {
    font-size: 1.45rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    margin: 0 0 6px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.obat-header-desc {
    font-size: 0.86rem;
    color: #d1fae5;
    margin: 0;
    max-width: 620px;
    line-height: 1.5;
}

/* Stat Grid */
.obat-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.obat-stat-card {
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
.obat-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.05);
}
.obat-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.obat-stat-info .label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 3px;
}
.obat-stat-info .value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.obat-stat-info .sub {
    font-size: 0.72rem;
    color: #94a3b8;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Toolbar & Filter Bar */
.obat-toolbar {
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
.obat-search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 400px;
}
.obat-search-box i.search-ico {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.95rem;
}
.obat-search-input {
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
.obat-search-input:focus {
    background: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.obat-search-clear {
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

.obat-filter-chips {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.filter-chip-obat {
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
.filter-chip-obat:hover {
    background: #f1f5f9;
    color: #1e293b;
}
.filter-chip-obat.active {
    background: #16a34a;
    color: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
}

.btn-tambah-obat {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
    color: #ffffff;
    border: none;
    padding: 9px 18px;
    border-radius: 10px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(22, 163, 74, 0.25);
    transition: all 0.2s ease;
}
.btn-tambah-obat:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(22, 163, 74, 0.35);
    background: linear-gradient(135deg, #15803d 0%, #166534 100%);
}

/* Obat Table Card */
.obat-table-card {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    overflow: hidden;
}
.obat-table-header {
    padding: 16px 22px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafcfb;
    flex-wrap: wrap;
    gap: 10px;
}
.obat-table-header .title {
    font-size: 0.92rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

.table-custom-obat {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.86rem;
}
.table-custom-obat thead th {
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
.table-custom-obat tbody tr {
    transition: background 0.15s ease;
}
.table-custom-obat tbody tr:hover {
    background: #f8fafc;
}
.table-custom-obat tbody td {
    padding: 15px 18px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.table-custom-obat tbody tr:last-child td {
    border-bottom: none;
}

/* Category Badge */
.cat-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
}

/* Stock Pill */
.stock-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 8px;
    font-weight: 800;
    font-size: 0.86rem;
}
.stock-safe {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.stock-warning {
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}
.stock-critical {
    background: #fff1f2;
    color: #e11d48;
    border: 1px solid #fecdd3;
    animation: pulseCritical 2s infinite;
}
@keyframes pulseCritical {
    0%, 100% { box-shadow: 0 0 0 0 rgba(225, 29, 72, 0.2); }
    50% { box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.2); }
}

/* Action Buttons */
.btn-action-edit-obat {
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
    transition: all 0.2s ease;
}
.btn-action-edit-obat:hover {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(37, 99, 235, 0.25);
    transform: translateY(-1px);
}
.btn-action-del-obat {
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
.btn-action-del-obat:hover {
    background: #e11d48;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(225, 29, 72, 0.25);
    transform: translateY(-1px);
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
    max-width: 560px;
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

/* Preset buttons for units */
.unit-preset-btn {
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
.unit-preset-btn:hover {
    background: #ecfdf5;
    border-color: #10b981;
    color: #047857;
}

/* Responsive */
@media (max-width: 1100px) {
    .obat-stat-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .obat-stat-grid { grid-template-columns: 1fr; }
    .obat-toolbar { flex-direction: column; align-items: stretch; }
    .table-custom-obat { font-size: 0.8rem; }
}
</style>

<!-- ===== PAGE HEADER BANNER ===== -->
<div class="obat-header-card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;position:relative;z-index:2;">
        <div>
            <div style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,0.18);padding:4px 12px;border-radius:999px;font-size:0.75rem;font-weight:700;letter-spacing:0.04em;margin-bottom:10px;backdrop-filter:blur(4px);">
                <i class="bi bi-capsule-pill"></i> INVENTARIS FARMASI &amp; APOTEK PUSKESMAS
            </div>
            <h1 class="obat-header-title">
                <i class="bi bi-capsule"></i> Manajemen Stok Obat
            </h1>
            <p class="obat-header-desc">
                Pantau ketersediaan persediaan farmasi, identifikasi obat dengan batas stok kritis, kelola harga satuan obat, dan perbarui katalog obat puskesmas.
            </p>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <a href="flow_obat.php" class="btn-tambah-obat" style="padding:11px 18px;font-size:0.88rem;border:1px solid rgba(255,255,255,0.25);background:rgba(255,255,255,0.15);color:#ffffff;text-decoration:none;backdrop-filter:blur(4px);">
                <i class="bi bi-diagram-3-fill"></i> Alur / Flow Obat
            </a>
            <button onclick="openTambahObatModal()" class="btn-tambah-obat" style="padding:11px 22px;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);">
                <i class="bi bi-plus-circle-fill" style="font-size:1.05rem;"></i> Tambah Obat Baru
            </button>
        </div>
    </div>
</div>

<!-- ===== FLASH MESSAGES ===== -->
<?php if ($msg): ?>
<div style="background:<?= $msg['type']==='success' ? '#ecfdf5' : '#fff1f2' ?>;border:1px solid <?= $msg['type']==='success' ? '#a7f3d0' : '#fecdd3' ?>;color:<?= $msg['type']==='success' ? '#065f46' : '#9f1239' ?>;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(0,0,0,0.05);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi <?= $msg['type']==='success' ? 'bi-check-circle-fill text-emerald-600' : 'bi-exclamation-triangle-fill text-rose-600' ?>" style="font-size:1.25rem;"></i>
        <div><?= $msg['text'] ?></div>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;cursor:pointer;font-size:1.1rem;color:inherit;">&times;</button>
</div>
<?php endif; ?>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
<div style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;padding:12px 16px;border-radius:12px;font-size:0.85rem;margin-bottom:20px;display:flex;align-items:center;gap:8px;">
    <i class="bi bi-trash3-fill text-amber-600"></i> Data obat berhasil dihapus dari inventaris.
</div>
<?php endif; ?>

<!-- ===== STAT CARDS OVERVIEW ===== -->
<div class="obat-stat-grid">
    <!-- Stat 1: Total Jenis Obat -->
    <div class="obat-stat-card">
        <div class="obat-stat-icon" style="background:#ecfdf5;color:#10b981;">
            <i class="bi bi-capsule"></i>
        </div>
        <div class="obat-stat-info">
            <div class="label">Katalog Obat</div>
            <div class="value"><?= $totalJenisObat ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Jenis</span></div>
            <div class="sub"><i class="bi bi-check2-circle" style="color:#10b981;"></i> Tersebar di <?= count($kategoriList) ?> kategori</div>
        </div>
    </div>

    <!-- Stat 2: Total Stok Fisik -->
    <div class="obat-stat-card">
        <div class="obat-stat-icon" style="background:#eff6ff;color:#2563eb;">
            <i class="bi bi-boxes"></i>
        </div>
        <div class="obat-stat-info">
            <div class="label">Total Unit Fisik</div>
            <div class="value"><?= number_format($totalStokFisik, 0, ',', '.') ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Unit</span></div>
            <div class="sub"><i class="bi bi-box-seam" style="color:#2563eb;"></i> Stok siap disalurkan</div>
        </div>
    </div>

    <!-- Stat 3: Stok Kritis / Menipis -->
    <div class="obat-stat-card">
        <div class="obat-stat-icon" style="background:<?= $stokMenipisCount > 0 ? '#fff1f2' : '#f0fdf4' ?>;color:<?= $stokMenipisCount > 0 ? '#e11d48' : '#16a34a' ?>;">
            <i class="bi <?= $stokMenipisCount > 0 ? 'bi-exclamation-triangle-fill' : 'bi-shield-check' ?>"></i>
        </div>
        <div class="obat-stat-info">
            <div class="label">Stok Kritis (&le; 50)</div>
            <div class="value" style="color:<?= $stokMenipisCount > 0 ? '#e11d48' : '#0f172a' ?>;">
                <?= $stokMenipisCount ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Item</span>
            </div>
            <div class="sub">
                <?php if ($stokMenipisCount > 0): ?>
                    <span style="color:#e11d48;font-weight:600;">Perlu pengadaan ulang</span>
                <?php else: ?>
                    <span style="color:#10b981;font-weight:600;">Persediaan farmasi aman</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stat 4: Valuasi Aset Obat -->
    <div class="obat-stat-card">
        <div class="obat-stat-icon" style="background:#f5f3ff;color:#7c3aed;">
            <i class="bi bi-cash-stack"></i>
        </div>
        <div class="obat-stat-info">
            <div class="label">Valuasi Stok</div>
            <div class="value" style="font-size:1.25rem;font-weight:900;color:#0f172a;">
                Rp <?= number_format($totalValuasi, 0, ',', '.') ?>
            </div>
            <div class="sub"><i class="bi bi-wallet2" style="color:#7c3aed;"></i> Nilai total aset apotek</div>
        </div>
    </div>
</div>

<!-- ===== TOOLBAR (SEARCH & CATEGORY FILTERS) ===== -->
<div class="obat-toolbar">
    <!-- Live Search -->
    <div class="obat-search-box">
        <i class="bi bi-search search-ico"></i>
        <input type="text" id="searchInputObat" class="obat-search-input" placeholder="Cari nama obat, kategori, atau satuan..." onkeyup="filterObatTable()">
        <button id="clearSearchBtnObat" class="obat-search-clear" onclick="clearSearchObat()"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- Category Filter Chips -->
    <div class="obat-filter-chips">
        <div class="filter-chip-obat active" data-cat="all" onclick="applyCatFilter(this, 'all')">
            Semua (<?= $totalJenisObat ?>)
        </div>
        <?php foreach ($kategoriList as $k): ?>
        <div class="filter-chip-obat" data-cat="<?= strtolower($k) ?>" onclick="applyCatFilter(this, '<?= strtolower($k) ?>')">
            <?= $k ?>
        </div>
        <?php endforeach; ?>
        <div class="filter-chip-obat" data-cat="menipis" onclick="applyCatFilter(this, 'menipis')">
            <i class="bi bi-exclamation-circle text-rose-500 mr-1"></i> Stok &le; 50
        </div>
    </div>

    <div style="margin-left:auto;">
        <span style="font-size:0.78rem;color:#64748b;font-weight:600;">
            Total: <strong class="text-slate-800" id="tableCountBadge"><?= $totalJenisObat ?> Obat</strong>
        </span>
    </div>
</div>

<!-- ===== TABLE CARD ===== -->
<div class="obat-table-card">
    <div class="obat-table-header">
        <div class="title">
            <i class="bi bi-capsule-pill text-emerald-600"></i>
            <span>Daftar Stok Persediaan Farmasi</span>
        </div>
        <div style="font-size:0.76rem;color:#94a3b8;">
            <i class="bi bi-info-circle mr-1"></i> Klik 'Edit' untuk menyesuaikan stok atau mengubah harga satuan
        </div>
    </div>

    <div style="overflow-x:auto;">
        <table class="table-custom-obat">
            <thead>
                <tr>
                    <th style="min-width:240px;">Nama Obat &amp; Satuan</th>
                    <th style="min-width:160px;">Kategori</th>
                    <th style="min-width:140px;text-align:center;">Jumlah Stok</th>
                    <th style="min-width:140px;text-align:right;">Harga Satuan</th>
                    <th style="min-width:160px;text-align:right;">Subtotal Nilai</th>
                    <th style="width:160px;text-align:center;">Aksi</th>
                </tr>
            </thead>
            <tbody id="obatTableBody">
                <?php foreach ($obats as $o): 
                    $theme = getObatTheme($o['kategori']);
                    $stokNum = (int)$o['stok'];
                    $subtotal = $stokNum * (float)$o['harga'];

                    $isCritical = ($stokNum <= 20);
                    $isWarning  = ($stokNum > 20 && $stokNum <= 50);
                    $isSafe     = ($stokNum > 50);
                ?>
                <tr class="obat-row"
                    data-nama="<?= strtolower(htmlspecialchars($o['nama_obat'])) ?>"
                    data-cat="<?= strtolower(htmlspecialchars($o['kategori'])) ?>"
                    data-satuan="<?= strtolower(htmlspecialchars($o['satuan'])) ?>"
                    data-stok="<?= $stokNum ?>"
                    data-menipis="<?= ($stokNum <= 50) ? '1' : '0' ?>">

                    <!-- Kolom Nama Obat -->
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <div style="width:42px;height:42px;border-radius:12px;background:<?= $theme['bg'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;display:flex;align-items:center;justify-content:center;font-size:1.25rem;flex-shrink:0;">
                                <i class="bi <?= $theme['icon'] ?>"></i>
                            </div>
                            <div>
                                <div style="font-weight:700;color:#0f172a;font-size:0.92rem;">
                                    <?= htmlspecialchars($o['nama_obat']) ?>
                                </div>
                                <div style="font-size:0.75rem;color:#64748b;margin-top:2px;">
                                    Bentuk: <span style="font-weight:600;color:#334155;"><?= htmlspecialchars($o['satuan']) ?></span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Kolom Kategori -->
                    <td>
                        <span class="cat-badge" style="background:<?= $theme['bg'] ?>;color:<?= $theme['color'] ?>;border:1px solid <?= $theme['border'] ?>;">
                            <i class="bi <?= $theme['icon'] ?>"></i>
                            <?= htmlspecialchars($o['kategori']) ?>
                        </span>
                    </td>

                    <!-- Kolom Stok -->
                    <td style="text-align:center;">
                        <?php if ($isCritical): ?>
                            <span class="stock-pill stock-critical">
                                <i class="bi bi-exclamation-triangle-fill"></i>
                                <?= $stokNum ?> <?= htmlspecialchars($o['satuan']) ?>
                            </span>
                            <div style="font-size:0.68rem;color:#e11d48;font-weight:700;margin-top:3px;">Stok Kritis!</div>
                        <?php elseif ($isWarning): ?>
                            <span class="stock-pill stock-warning">
                                <i class="bi bi-exclamation-circle-fill"></i>
                                <?= $stokNum ?> <?= htmlspecialchars($o['satuan']) ?>
                            </span>
                            <div style="font-size:0.68rem;color:#b45309;font-weight:700;margin-top:3px;">Stok Menipis</div>
                        <?php else: ?>
                            <span class="stock-pill stock-safe">
                                <i class="bi bi-check2-circle"></i>
                                <?= $stokNum ?> <?= htmlspecialchars($o['satuan']) ?>
                            </span>
                        <?php endif; ?>
                    </td>

                    <!-- Kolom Harga Satuan -->
                    <td style="text-align:right;">
                        <div style="font-weight:700;color:#0f172a;font-size:0.88rem;">
                            Rp <?= number_format($o['harga'], 0, ',', '.') ?>
                        </div>
                        <div style="font-size:0.72rem;color:#94a3b8;">/ <?= htmlspecialchars($o['satuan']) ?></div>
                    </td>

                    <!-- Kolom Subtotal Nilai Aset -->
                    <td style="text-align:right;">
                        <div style="font-weight:700;color:#047857;font-size:0.88rem;">
                            Rp <?= number_format($subtotal, 0, ',', '.') ?>
                        </div>
                    </td>

                    <!-- Kolom Aksi -->
                    <td style="text-align:center;">
                        <div style="display:flex;align-items:center;justify-content:center;gap:6px;">
                            <button type="button" class="btn-action-edit-obat"
                                onclick="openEditObatModal(<?= $o['id_obat'] ?>, '<?= addslashes(htmlspecialchars($o['nama_obat'])) ?>', '<?= addslashes(htmlspecialchars($o['kategori'])) ?>', '<?= addslashes(htmlspecialchars($o['satuan'])) ?>', <?= (int)$o['stok'] ?>, <?= (float)$o['harga'] ?>)"
                                title="Edit Obat">
                                <i class="bi bi-pencil-fill"></i> Edit
                            </button>
                            <a href="obat.php?delete=<?= $o['id_obat'] ?>"
                               onclick="return confirm('Hapus obat <?= addslashes($o['nama_obat']) ?> dari katalog?')"
                               class="btn-action-del-obat" title="Hapus Obat">
                                <i class="bi bi-trash3-fill"></i> Hapus
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (count($obats) === 0): ?>
                <tr>
                    <td colspan="6" style="text-align:center;padding:50px 20px;color:#94a3b8;">
                        <div style="width:64px;height:64px;background:#f8fafc;border-radius:18px;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;color:#cbd5e1;font-size:2rem;">
                            <i class="bi bi-capsule"></i>
                        </div>
                        <h4 style="font-size:1.05rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Belum Ada Data Obat</h4>
                        <p style="font-size:0.82rem;color:#64748b;margin:0 0 16px;">
                            Tambahkan obat pertama untuk mengaktifkan katalog farmasi dan resep dokter.
                        </p>
                        <button onclick="openTambahObatModal()" class="btn-tambah-obat">
                            <i class="bi bi-plus-circle-fill"></i> Tambah Obat Sekarang
                        </button>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== MODAL TAMBAH & EDIT OBAT ===== -->
<div id="modalObat" class="modal-overlay">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 id="modalObatTitle" class="modal-title">
                <i class="bi bi-plus-circle-fill text-emerald-600"></i>
                <span>Tambah Obat Baru</span>
            </h3>
            <button type="button" class="modal-close-btn" onclick="closeObatModal()">&times;</button>
        </div>

        <form method="POST">
            <input type="hidden" name="action" id="formObatAction" value="tambah">
            <input type="hidden" name="id_obat" id="formObatId" value="">

            <div class="modal-body">
                <!-- Nama Obat -->
                <div style="margin-bottom:16px;">
                    <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Nama Obat &amp; Dosis <span style="color:#dc2626;">*</span>
                    </label>
                    <input type="text" name="nama_obat" id="inputNamaObat" required placeholder="Contoh: Paracetamol 500mg, Amoxicillin 500mg"
                        style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                        onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                        oninput="updateObatPreview()">
                </div>

                <!-- Kategori & Satuan -->
                <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:14px;margin-bottom:16px;">
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Kategori Obat <span style="color:#dc2626;">*</span>
                        </label>
                        <select name="kategori" id="selectKategoriObat" required
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;background:#fff;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            onchange="updateObatPreview()">
                            <?php foreach ($kategoriList as $k): ?>
                                <option value="<?= $k ?>"><?= $k ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Satuan Bentuk <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="text" name="satuan" id="inputSatuanObat" required value="Tablet"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateObatPreview()">
                    </div>
                </div>

                <!-- Preset Satuan -->
                <div style="margin-bottom:16px;">
                    <div style="font-size:0.72rem;color:#64748b;margin-bottom:4px;font-weight:600;">Preset satuan cepat:</div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Tablet')">Tablet</button>
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Kapsul')">Kapsul</button>
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Sirup / Botol')">Botol Sirup</button>
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Tube / Salep')">Tube Salep</button>
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Ampul')">Ampul</button>
                        <button type="button" class="unit-preset-btn" onclick="setSatuan('Sachet')">Sachet</button>
                    </div>
                </div>

                <!-- Stok & Harga -->
                <div style="display:grid;grid-template-columns:1fr 1.2fr;gap:14px;margin-bottom:18px;">
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Jumlah Stok Fisik <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="number" name="stok" id="inputStokObat" min="0" required value="100"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateObatPreview()">
                    </div>
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Harga Satuan (Rp) <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="number" name="harga" id="inputHargaObat" min="0" step="500" required value="5000"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'"
                            oninput="updateObatPreview()">
                    </div>
                </div>

                <!-- Pratinjau Item Obat -->
                <div>
                    <label style="display:block;font-size:0.74rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:8px;">
                        Pratinjau Item Farmasi:
                    </label>
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div id="prevObatIcon" style="width:38px;height:38px;border-radius:10px;background:#ecfdf5;color:#10b981;display:flex;align-items:center;justify-content:center;font-size:1.15rem;">
                                <i class="bi bi-capsule"></i>
                            </div>
                            <div>
                                <div id="prevObatNama" style="font-weight:700;color:#0f172a;font-size:0.88rem;">Nama Obat</div>
                                <div style="font-size:0.74rem;color:#64748b;display:flex;align-items:center;gap:6px;margin-top:2px;">
                                    <span id="prevObatKat" style="font-weight:700;color:#10b981;">Antibiotik</span>
                                    <span>&bull;</span>
                                    <span id="prevObatSatuan">Tablet</span>
                                </div>
                            </div>
                        </div>
                        <div style="text-align:right;">
                            <div id="prevObatHarga" style="font-weight:800;color:#0f172a;font-size:0.92rem;">Rp 5.000</div>
                            <div id="prevObatStok" style="font-size:0.72rem;color:#047857;font-weight:700;">100 Tersedia</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" onclick="closeObatModal()" 
                    style="background:#f1f5f9;color:#64748b;border:none;padding:9px 18px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;">
                    Batal
                </button>
                <button type="submit" id="btnSubmitObat"
                    style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 24px;border-radius:9px;font-size:0.85rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                    <i class="bi bi-check-circle-fill"></i> <span id="btnSubmitObatText">Simpan Obat</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== JAVASCRIPT LOGIC ===== -->
<script>
// 1. LIVE SEARCH & CATEGORY FILTER
let activeCat = 'all';

function applyCatFilter(el, cat) {
    activeCat = cat;
    document.querySelectorAll('.filter-chip-obat').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    filterObatTable();
}

function clearSearchObat() {
    const input = document.getElementById('searchInputObat');
    input.value = '';
    filterObatTable();
}

function filterObatTable() {
    const input = document.getElementById('searchInputObat');
    const query = input.value.trim().toLowerCase();
    const clearBtn = document.getElementById('clearSearchBtnObat');
    if (clearBtn) clearBtn.style.display = query ? 'block' : 'none';

    const rows = document.querySelectorAll('.obat-row');
    let visible = 0;

    rows.forEach(r => {
        const nama = r.getAttribute('data-nama') || '';
        const cat = r.getAttribute('data-cat') || '';
        const satuan = r.getAttribute('data-satuan') || '';
        const isMenipis = r.getAttribute('data-menipis') === '1';

        const matchQuery = !query || nama.includes(query) || cat.includes(query) || satuan.includes(query);
        let matchCat = true;

        if (activeCat === 'menipis') {
            matchCat = isMenipis;
        } else if (activeCat !== 'all') {
            matchCat = (cat === activeCat);
        }

        if (matchQuery && matchCat) {
            r.style.display = '';
            visible++;
        } else {
            r.style.display = 'none';
        }
    });

    const badge = document.getElementById('tableCountBadge');
    if (badge) badge.innerText = visible + ' Obat';
}

// 2. MODAL CONTROLS
function openTambahObatModal() {
    document.getElementById('formObatAction').value = 'tambah';
    document.getElementById('formObatId').value = '';
    document.getElementById('inputNamaObat').value = '';
    document.getElementById('selectKategoriObat').value = 'Antibiotik';
    document.getElementById('inputSatuanObat').value = 'Tablet';
    document.getElementById('inputStokObat').value = '100';
    document.getElementById('inputHargaObat').value = '5000';

    document.getElementById('modalObatTitle').innerHTML = '<i class="bi bi-plus-circle-fill text-emerald-600"></i> <span>Tambah Obat Baru</span>';
    document.getElementById('btnSubmitObatText').innerText = 'Tambah Obat';

    updateObatPreview();
    document.getElementById('modalObat').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaObat').focus(), 150);
}

function openEditObatModal(id, nama, kat, satuan, stok, harga) {
    document.getElementById('formObatAction').value = 'edit';
    document.getElementById('formObatId').value = id;
    document.getElementById('inputNamaObat').value = nama;
    document.getElementById('selectKategoriObat').value = kat;
    document.getElementById('inputSatuanObat').value = satuan;
    document.getElementById('inputStokObat').value = stok;
    document.getElementById('inputHargaObat').value = harga;

    document.getElementById('modalObatTitle').innerHTML = '<i class="bi bi-pencil-square text-blue-600"></i> <span>Edit Data Obat</span>';
    document.getElementById('btnSubmitObatText').innerText = 'Simpan Perubahan';

    updateObatPreview();
    document.getElementById('modalObat').classList.add('active');
    setTimeout(() => document.getElementById('inputNamaObat').focus(), 150);
}

function closeObatModal() {
    document.getElementById('modalObat').classList.remove('active');
}

function setSatuan(s) {
    document.getElementById('inputSatuanObat').value = s;
    updateObatPreview();
}

function updateObatPreview() {
    const nama = document.getElementById('inputNamaObat').value.trim() || 'Nama Obat';
    const kat = document.getElementById('selectKategoriObat').value;
    const satuan = document.getElementById('inputSatuanObat').value.trim() || 'Unit';
    const stok = parseInt(document.getElementById('inputStokObat').value, 10) || 0;
    const harga = parseFloat(document.getElementById('inputHargaObat').value) || 0;

    document.getElementById('prevObatNama').innerText = nama;
    document.getElementById('prevObatKat').innerText = kat;
    document.getElementById('prevObatSatuan').innerText = satuan;
    document.getElementById('prevObatHarga').innerText = 'Rp ' + Number(harga).toLocaleString('id-ID');
    document.getElementById('prevObatStok').innerText = stok + ' ' + satuan + ' Tersedia';
}

// Close modals on Escape or outside click
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeObatModal();
});
document.getElementById('modalObat')?.addEventListener('click', function(e) {
    if (e.target === this) closeObatModal();
});

// Auto open edit jika URL ?edit=X
<?php if ($editObat): ?>
openEditObatModal(<?= $editObat['id_obat'] ?>, '<?= addslashes(htmlspecialchars($editObat['nama_obat'])) ?>', '<?= addslashes(htmlspecialchars($editObat['kategori'])) ?>', '<?= addslashes(htmlspecialchars($editObat['satuan'])) ?>', <?= (int)$editObat['stok'] ?>, <?= (float)$editObat['harga'] ?>);
<?php endif; ?>
</script>

<?php include '../includes/admin_footer.php'; ?>
