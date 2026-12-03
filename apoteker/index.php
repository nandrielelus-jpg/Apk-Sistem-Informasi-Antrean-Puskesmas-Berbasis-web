<?php
require_once '../config/koneksi.php';
include '../includes/apoteker_header.php';

// ── Tab Aktif vs Riwayat Selesai ──
$tabApotik = $_GET['tab'] ?? 'aktif';

// ── Query resep sesuai tab ──
if ($tabApotik === 'riwayat') {
    $whereStatus = "dr.status = 'Diberikan' AND DATE(dr.created_at) = CURDATE()";
    $orderClause = "dr.created_at DESC";
} else {
    $whereStatus = "dr.status IN ('Menunggu', 'Diproses')";
    $orderClause = "dr.created_at ASC";
}

$stmt = $pdo->query("
    SELECT 
        dr.id_detail, dr.id_resep, dr.id_rm, dr.jumlah, dr.dosis, dr.aturan_pakai, dr.jenis_resep, dr.status, dr.created_at,
        o.id_obat, o.kode_obat, o.nama_obat, o.satuan, o.stok, o.kategori,
        p.nama AS nama_pasien, p.id_pasien, p.nik, p.tanggal_lahir AS tgl_lahir, p.jenis_kelamin,
        rm.diagnosis, rm.keluhan,
        d.nama_dokter, pol.nama_poli,
        r.id_resep AS id_header_resep, r.status_resep, r.catatan_apoteker,
        (SELECT a.no_antrean 
         FROM antrean a 
         WHERE a.id_pasien = p.id_pasien 
           AND DATE(a.created_at) = DATE(dr.created_at) 
         ORDER BY a.id_antrean DESC LIMIT 1) AS no_antrean
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli pol ON d.id_poli = pol.id_poli
    LEFT JOIN resep r ON dr.id_resep = r.id_resep
    WHERE {$whereStatus}
    ORDER BY {$orderClause}
");
$reseps = $stmt->fetchAll();

// ── Pasien Terdepan yang Menunggu / Mau Diberikan Obat Hari Ini ──
$pasienPanggilanPertama = !empty($reseps) ? $reseps[0] : null;
$panggilanNamaPasien = $pasienPanggilanPertama ? $pasienPanggilanPertama['nama_pasien'] : '';
$panggilanNoAntrean  = $pasienPanggilanPertama && !empty($pasienPanggilanPertama['no_antrean']) 
    ? '#' . str_pad($pasienPanggilanPertama['no_antrean'], 3, '0', STR_PAD_LEFT) 
    : ($pasienPanggilanPertama ? 'RM-' . str_pad($pasienPanggilanPertama['id_pasien'], 4, '0', STR_PAD_LEFT) : 'LOKET');
$panggilanPoli       = $pasienPanggilanPertama ? ($pasienPanggilanPertama['nama_poli'] ?? 'Poli Umum') : 'Poli Umum';

// ── Statistik Apotik Berdasarkan Siklus Flow Obat ──
$totalAntreanAktif = (int)$pdo->query("SELECT COUNT(DISTINCT id_rm) FROM detail_resep WHERE status IN ('Menunggu', 'Diproses')")->fetchColumn();
$totalMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();
$totalDiproses = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Diproses'")->fetchColumn();
$totalHariIni  = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status='Diberikan' AND DATE(created_at)=CURDATE()")->fetchColumn();
$totalSelesai  = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status='Diberikan'")->fetchColumn();
$totalObatKritis = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();

// ── Daftar semua obat (untuk form tambah obat petugas apotik) ──
$stmtObat = $pdo->query("SELECT id_obat, nama_obat, satuan, stok, kategori FROM obat ORDER BY nama_obat ASC");
$daftarObat = $stmtObat->fetchAll();

// ── Salam Dinamis Waktu Makassar (WITA) ──
$jamSekarang = (int)date('H');
if ($jamSekarang < 11) {
    $salamApotik = 'Selamat Pagi';
} elseif ($jamSekarang < 15) {
    $salamApotik = 'Selamat Siang';
} elseif ($jamSekarang < 18) {
    $salamApotik = 'Selamat Sore';
} else {
    $salamApotik = 'Selamat Malam';
}

// ── Flash message dari proses penyerahan ──
$apoMsg = $_SESSION['apotek_msg'] ?? null;
unset($_SESSION['apotek_msg']);
?>

<style>
/* ══════════════════════════════════════════════════════
   APOTIK EXECUTIVE UI STYLES (MODERN MEDICAL SUITE)
   ══════════════════════════════════════════════════════ */

/* ── Hero Banner Apotik ── */
.apotik-hero-banner {
    position: relative;
    background: linear-gradient(135deg, #064e3b 0%, #047857 55%, #059669 100%);
    border-radius: 24px;
    padding: 30px 32px;
    color: #ffffff;
    box-shadow: 0 10px 30px -8px rgba(5, 150, 105, 0.35);
    margin-bottom: 28px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.12);
}
.apotik-hero-banner::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image: radial-gradient(rgba(255, 255, 255, 0.15) 1.5px, transparent 1.5px);
    background-size: 20px 20px;
    opacity: 0.35;
    pointer-events: none;
}
.apotik-hero-banner::after {
    content: '';
    position: absolute;
    right: -60px;
    top: -60px;
    width: 260px;
    height: 260px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(52, 211, 153, 0.35) 0%, transparent 70%);
    pointer-events: none;
}

/* ── Stat KPI Cards Apotik ── */
.apotik-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 28px;
}
.apotik-kpi-card {
    background: #ffffff;
    border-radius: 20px;
    padding: 22px 24px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 18px rgba(15, 23, 42, 0.03);
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.apotik-kpi-card:hover {
    transform: translateY(-3px);
    border-color: #df9f1a;
    box-shadow: 0 12px 28px -6px rgba(6, 78, 59, 0.12);
}
.apotik-kpi-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--kpi-accent, #059669);
}
.apotik-kpi-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}
.apotik-kpi-label {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #64748b;
}
.apotik-kpi-val {
    font-size: 2.1rem;
    font-weight: 900;
    color: #0f172a;
    line-height: 1.1;
    margin-top: 4px;
    letter-spacing: -0.02em;
}
.apotik-kpi-icon {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}

/* ── Filter & Search Toolbar ── */
.apotik-toolbar {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.02);
    flex-wrap: wrap;
}
.apotik-search-box {
    position: relative;
    flex: 1;
    min-width: 260px;
}
.apotik-search-box input {
    width: 100%;
    padding: 10px 16px 10px 42px;
    border-radius: 12px;
    border: 1.5px solid #e2e8f0;
    font-size: 0.85rem;
    font-family: inherit;
    font-weight: 600;
    color: #0f172a;
    background: #f8fafc;
    transition: all 0.2s;
}
.apotik-search-box input:focus {
    outline: none;
    background: #ffffff;
    border-color: #059669;
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
}
.apotik-search-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 1rem;
}
.filter-pills-wrap {
    display: flex;
    align-items: center;
    gap: 6px;
    background: #f1f5f9;
    padding: 4px;
    border-radius: 12px;
}
.filter-pill-btn {
    padding: 7px 14px;
    border-radius: 9px;
    font-size: 0.78rem;
    font-weight: 700;
    border: none;
    background: transparent;
    color: #64748b;
    cursor: pointer;
    transition: all 0.18s;
}
.filter-pill-btn.active {
    background: #ffffff;
    color: #065f46;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
}

/* ── Kartu Resep Pasien ── */
.rx-card {
    background: #ffffff;
    border-radius: 22px;
    box-shadow: 0 4px 20px rgba(15, 23, 42, 0.03);
    border: 1px solid #e2e8f0;
    margin-bottom: 24px;
    overflow: hidden;
    transition: all 0.22s ease;
}
.rx-card:hover {
    box-shadow: 0 8px 30px rgba(15, 23, 42, 0.07);
    border-color: #cbd5e1;
}

/* ── Header Kartu Pasien ── */
.rx-card-header {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border-bottom: 1px solid #e2e8f0;
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.rx-pasien-avatar {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    background: linear-gradient(135deg, #059669, #047857);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
}
.rx-pasien-name {
    font-weight: 900;
    font-size: 1.05rem;
    color: #0f172a;
    letter-spacing: -0.01em;
}
.rx-antrean-badge {
    padding: 3px 10px;
    border-radius: 8px;
    background: #dcfce7;
    color: #15803d;
    font-size: 0.75rem;
    font-weight: 900;
    font-family: monospace;
    border: 1px solid #86efac;
}
.rx-rm-badge {
    padding: 3px 10px;
    border-radius: 8px;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 0.75rem;
    font-weight: 800;
    font-family: monospace;
    border: 1px solid #bae6fd;
}
.rx-poli-badge {
    padding: 3px 10px;
    border-radius: 8px;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 700;
    border: 1px solid #cbd5e1;
}

/* ── Panel Diagnosis & Keluhan ── */
.rx-info-panel {
    padding: 14px 24px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
@media (max-width: 768px) {
    .rx-info-panel { grid-template-columns: 1fr; }
}
.rx-info-box label {
    font-size: 0.68rem;
    font-weight: 800;
    color: #059669;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    display: flex;
    align-items: center;
    gap: 5px;
    margin-bottom: 4px;
}
.rx-info-box p {
    font-size: 0.85rem;
    color: #1e293b;
    font-weight: 600;
    line-height: 1.45;
}

/* ── Rekomendasi Terapi Obat ── */
.rek-panel {
    margin: 0 24px;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
    border: 1px solid #a7f3d0;
    border-top: none;
    border-radius: 0 0 14px 14px;
    padding: 14px 18px;
    display: none;
}
.rek-panel.visible { display: block; }
.rek-panel-title {
    font-size: 0.75rem;
    font-weight: 800;
    color: #065f46;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.rek-drugs-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.rek-drug-chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: #ffffff;
    border: 1.5px solid #a7f3d0;
    border-radius: 10px;
    padding: 7px 12px;
    font-size: 0.74rem;
    color: #065f46;
    cursor: pointer;
    transition: all 0.18s;
    box-shadow: 0 1px 4px rgba(5,150,105,0.08);
}
.rek-drug-chip:hover {
    background: #059669;
    color: #fff;
    border-color: #059669;
    box-shadow: 0 4px 12px rgba(5,150,105,0.25);
    transform: translateY(-1px);
}
.rek-drug-chip.out-stock {
    border-color: #fecaca;
    background: #fef2f2;
    color: #ef4444;
    cursor: not-allowed;
}

/* ── Item Obat di Resep ── */
.rx-item-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 24px;
    border-bottom: 1px solid #f1f5f9;
    gap: 14px;
    transition: background 0.15s;
}
.rx-item-row:hover { background: #f8fafc; }
.rx-item-row:last-child { border-bottom: none; }
.rx-item-name {
    font-weight: 800;
    font-size: 0.92rem;
    color: #0f172a;
}
.rx-item-jumlah {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 800;
    margin-left: 6px;
}
.rx-item-signa {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #fffbeb;
    color: #92400e;
    padding: 3px 9px;
    border-radius: 6px;
    font-size: 0.72rem;
    font-weight: 700;
    border: 1px solid #fde68a;
    margin-top: 4px;
}
.rx-item-stok {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.stok-ok   { background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; }
.stok-warn { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; font-weight:800; }

.btn-serahkan {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 7px 14px;
    border-radius: 10px;
    background: #059669;
    color: #fff;
    font-size: 0.75rem;
    font-weight: 800;
    text-decoration: none;
    transition: all 0.18s;
}
.btn-serahkan:hover {
    background: #047857;
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(5,150,105,0.3);
}

/* ── Footer Kartu ── */
.rx-card-footer {
    padding: 16px 24px;
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
}
.btn-tambah-obat {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    font-size: 0.75rem;
    font-weight: 700;
    color: #475569;
    cursor: pointer;
    transition: all 0.18s;
}
.btn-tambah-obat:hover {
    background: #f8fafc;
    border-color: #cbd5e1;
    color: #0f172a;
}
.btn-bulk {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 18px;
    border-radius: 12px;
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: #ffffff;
    font-size: 0.8rem;
    font-weight: 800;
    text-decoration: none;
    box-shadow: 0 4px 12px rgba(5,150,105,0.25);
    transition: all 0.2s;
}
.btn-bulk:hover {
    background: linear-gradient(135deg, #047857 0%, #064e3b 100%);
    box-shadow: 0 6px 16px rgba(5,150,105,0.35);
    transform: translateY(-1px);
}

/* ── Button Voice Call & Etiket ── */
.btn-voice-call {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 10px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #15803d;
    font-size: 0.74rem;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.18s;
}
.btn-voice-call:hover {
    background: #15803d;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(21,128,61,0.25);
}
.btn-print-etiket {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 10px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
    font-size: 0.74rem;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.18s;
}
.btn-print-etiket:hover {
    background: #1d4ed8;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(29,78,216,0.25);
}

/* ── Form Tambah Obat Ekstra ── */
.tambah-obat-form {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    padding: 16px 24px;
    display: none;
}
.tambah-obat-form.open { display: block; }
.tambah-obat-grid {
    display: grid;
    grid-template-columns: 2fr 100px 1.5fr auto;
    gap: 10px;
    align-items: flex-end;
}
@media (max-width: 768px) {
    .tambah-obat-grid { grid-template-columns: 1fr; }
}
.form-label-sm {
    font-size: 0.7rem;
    font-weight: 800;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    display: block;
    margin-bottom: 4px;
}
.form-input-sm {
    width: 100%;
    padding: 8px 12px;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    font-size: 0.8rem;
    font-family: inherit;
    font-weight: 600;
    background: #fff;
}
.form-input-sm:focus {
    outline: none;
    border-color: #059669;
}
.btn-submit-tambah {
    padding: 9px 18px;
    background: #059669;
    color: #fff;
    border-radius: 10px;
    font-size: 0.76rem;
    font-weight: 800;
    border: none;
    cursor: pointer;
}

/* ── Quick Search Dropdown ── */
.qs-wrapper { position: relative; }
.qs-dropdown {
    position: absolute;
    top: calc(100% + 4px);
    left: 0; right: 0;
    background: #fff;
    border: 1.5px solid #a7f3d0;
    border-radius: 10px;
    z-index: 100;
    max-height: 220px;
    overflow-y: auto;
    box-shadow: 0 8px 24px rgba(0,0,0,0.1);
    display: none;
}
.qs-item {
    padding: 10px 14px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.8rem;
    border-bottom: 1px solid #f0fdf4;
}
.qs-item:hover { background: #f0fdf4; }

/* ── Modal Cetak Etiket ── */
.modal-etiket-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(4px);
    z-index: 999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.modal-etiket-card {
    background: #ffffff;
    border-radius: 24px;
    width: 100%;
    max-width: 640px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 20px 50px rgba(0,0,0,0.25);
    overflow: hidden;
}
.modal-etiket-header {
    padding: 20px 24px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.modal-etiket-body {
    padding: 20px 24px;
    overflow-y: auto;
    flex: 1;
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}
.modal-etiket-footer {
    padding: 16px 24px;
    border-top: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    background: #f8fafc;
}

/* ── Modal Peracikan Obat (Jeda 3 Detik) ── */
.modal-racik-overlay {
    position: fixed;
    inset: 0;
    background: rgba(6, 78, 59, 0.72);
    backdrop-filter: blur(8px);
    z-index: 10000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    animation: fadeIn 0.25s ease-out;
}
.modal-racik-card {
    background: #ffffff;
    border-radius: 28px;
    width: 100%;
    max-width: 480px;
    box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.35);
    overflow: hidden;
    border: 1.5px solid rgba(5, 150, 105, 0.2);
    text-align: center;
    padding: 34px 28px 28px;
    position: relative;
    animation: scaleUpRacik 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes scaleUpRacik {
    from { transform: scale(0.92); opacity: 0; }
    to { transform: scale(1); opacity: 1; }
}
.racik-icon-pulse {
    width: 76px;
    height: 76px;
    border-radius: 24px;
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 2.2rem;
    box-shadow: 0 10px 25px rgba(2, 132, 199, 0.35);
    margin-bottom: 18px;
    position: relative;
    animation: pulseRacikIcon 1.5s infinite;
}
@keyframes pulseRacikIcon {
    0%, 100% { transform: scale(1); box-shadow: 0 10px 25px rgba(2, 132, 199, 0.35); }
    50% { transform: scale(1.08); box-shadow: 0 15px 35px rgba(2, 132, 199, 0.55); }
}
.racik-progress-track {
    width: 100%;
    height: 10px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    margin: 20px 0 14px;
    position: relative;
}
.racik-progress-bar {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, #0284c7 0%, #059669 100%);
    border-radius: 999px;
    transition: width 0.05s linear;
}
.etiket-sticker {
    border: 2px dashed #059669;
    border-radius: 14px;
    padding: 16px;
    background: #ffffff;
    position: relative;
    font-family: 'Plus Jakarta Sans', sans-serif;
}
.etiket-sticker.obat-luar {
    border-color: #2563eb;
    background: #f8fafc;
}
.etiket-badge-jenis {
    position: absolute;
    top: 12px;
    right: 12px;
    font-size: 0.65rem;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: 6px;
    text-transform: uppercase;
}
.etiket-oral { background: #dcfce7; color: #15803d; }
.etiket-luar { background: #dbeafe; color: #1d4ed8; }

/* Responsive Grid */
@media (max-width: 1100px) {
    .apotik-kpi-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .apotik-kpi-grid { grid-template-columns: 1fr; }
    .apotik-hero-banner { padding: 22px 20px; }
}
</style>

<!-- ══════════════════════════════════════════════════════
     1. HERO WELCOME BANNER (APOTIK EXECUTIVE SUITE)
     ══════════════════════════════════════════════════════ -->
<div class="apotik-hero-banner hero-forest-banner">
    <div class="relative z-10 space-y-3 max-w-3xl">
        <div class="hero-badge-tag">
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            <span>SIMPUS MAKASSAR &bull; INSTALASI APOTIK &amp; FARMASI TERPADU</span>
        </div>
        <h1 class="hero-title-text text-2xl sm:text-3xl font-black text-white tracking-tight leading-tight">
            <?= $salamApotik ?>, <span style="color:#df9f1a;"><?= htmlspecialchars($_SESSION['username'] ?? 'Petugas Apotik') ?></span>!
        </h1>
        <p class="hero-desc-text text-xs sm:text-sm text-emerald-100/90 leading-relaxed font-medium">
            Pusat Penyiapan Resep Dokter, Telaah Obat, Etiket Digital, dan Pemanggilan Pasien ke Loket Apotik secara Realtime dan Paperless.
        </p>
        
        <!-- Quick Operational Ticker -->
        <div class="flex items-center gap-3 pt-2 flex-wrap text-xs text-emerald-100 font-bold">
            <span class="flex items-center gap-1.5 bg-black/25 px-3 py-1.5 rounded-xl border border-white/10">
                <i class="bi bi-clock-fill" style="color:#df9f1a;"></i> Jam Layanan: 08:00 - 15:30 WITA
            </span>
            <span class="flex items-center gap-1.5 bg-black/25 px-3 py-1.5 rounded-xl border border-white/10">
                <i class="bi bi-door-open-fill" style="color:#df9f1a;"></i> Loket 3 Apotik Aktif
            </span>
            <button onclick="testVoiceCall()" type="button" class="btn-outline-glass" style="font-size:0.75rem; padding:6px 14px; border-radius:12px; cursor:pointer;" title="<?= $panggilanNamaPasien ? 'Panggil pasien ' . htmlspecialchars($panggilanNamaPasien) . ' ke Loket Apotik' : 'Tes Audio Loket Apotik' ?>">
                <i class="bi bi-volume-up-fill" style="color:#df9f1a;"></i> Tes Panggilan: <span class="font-extrabold" style="color:#fde047;"><?= htmlspecialchars($panggilanNamaPasien ?: 'Antrean Loket') ?></span>
            </button>
            <a href="flow_obat.php" class="btn-gold-action" style="font-size:0.75rem; padding:7px 16px; border-radius:12px;" title="Lihat Alur & Siklus Pelayanan Obat">
                <i class="bi bi-diagram-3-fill"></i> Alur &amp; Flow Obat (SOP)
            </a>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════
     2. APOTIK KPI STAT CARDS
     ══════════════════════════════════════════════════════ -->
<div class="apotik-kpi-grid">
    <!-- Card 1: Menunggu Telaah -->
    <div class="apotik-kpi-card" style="--kpi-accent: #f59e0b;">
        <div class="apotik-kpi-top">
            <div>
                <span class="apotik-kpi-label">Menunggu Telaah</span>
                <div class="apotik-kpi-val text-amber-600"><?= number_format($totalMenunggu) ?></div>
            </div>
            <div class="apotik-kpi-icon bg-amber-50 text-amber-600 border border-amber-200">
                <i class="bi bi-hourglass-top"></i>
            </div>
        </div>
        <p class="text-[11px] text-slate-500 font-medium mt-3">Resep baru menunggu skrining</p>
    </div>

    <!-- Card 2: Sedang Diracik -->
    <div class="apotik-kpi-card" style="--kpi-accent: #0284c7;">
        <div class="apotik-kpi-top">
            <div>
                <span class="apotik-kpi-label">Sedang Diracik</span>
                <div class="apotik-kpi-val text-blue-600"><?= number_format($totalDiproses) ?></div>
            </div>
            <div class="apotik-kpi-icon bg-blue-50 text-blue-600 border border-blue-200">
                <i class="bi bi-capsule-pill animate-pulse"></i>
            </div>
        </div>
        <p class="text-[11px] text-slate-500 font-medium mt-3">Dalam penyiapan &amp; etiket obat</p>
    </div>

    <!-- Card 3: Diserahkan Hari Ini -->
    <div class="apotik-kpi-card" style="--kpi-accent: #059669;">
        <div class="apotik-kpi-top">
            <div>
                <span class="apotik-kpi-label">Diserahkan Hari Ini</span>
                <div class="apotik-kpi-val text-emerald-600"><?= number_format($totalHariIni) ?></div>
            </div>
            <div class="apotik-kpi-icon bg-emerald-50 text-emerald-600 border border-emerald-200">
                <i class="bi bi-check2-circle"></i>
            </div>
        </div>
        <p class="text-[11px] text-slate-500 font-medium mt-3">Obat telah diserahkan &amp; potong stok</p>
    </div>

    <!-- Card 4: Stok Kritis -->
    <a href="stok.php" class="apotik-kpi-card" style="--kpi-accent: <?= $totalObatKritis > 0 ? '#ef4444' : '#0d9488' ?>; text-decoration:none;">
        <div class="apotik-kpi-top">
            <div>
                <span class="apotik-kpi-label">Stok Kritis</span>
                <div class="apotik-kpi-val <?= $totalObatKritis > 0 ? 'text-rose-600' : 'text-teal-600' ?>">
                    <?= number_format($totalObatKritis) ?>
                </div>
            </div>
            <div class="apotik-kpi-icon <?= $totalObatKritis > 0 ? 'bg-rose-50 text-rose-600 border border-rose-200' : 'bg-teal-50 text-teal-600 border border-teal-200' ?>">
                <i class="bi bi-boxes"></i>
            </div>
        </div>
        <p class="text-[11px] text-slate-500 font-medium mt-3 flex items-center justify-between">
            <span>Stok &le; 10 unit</span>
            <span class="font-extrabold text-emerald-700">Cek Inventaris &rarr;</span>
        </p>
    </a>
</div>

<!-- ══════════════════════════════════════════════════════
     3. TOOLBAR: PENCARIAN & FILTER CEPAT
     ══════════════════════════════════════════════════════ -->
<div class="mb-4 flex items-center justify-between gap-3 flex-wrap">
    <!-- Tabs Navigasi Resep Aktif vs Riwayat -->
    <div class="inline-flex p-1 rounded-2xl bg-white border border-slate-200 shadow-xs">
        <a href="index.php?tab=aktif" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-black transition-all <?= $tabApotik === 'aktif' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:text-emerald-700' ?>">
            <i class="bi bi-clock-history"></i> Resep Aktif (<?= $totalAntreanAktif ?>)
        </a>
        <a href="index.php?tab=riwayat" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-black transition-all <?= $tabApotik === 'riwayat' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:text-emerald-700' ?>">
            <i class="bi bi-check2-all"></i> Riwayat Selesai Hari Ini (<?= $totalHariIni ?>)
        </a>
    </div>

    <div class="text-xs text-slate-500 font-semibold flex items-center gap-2">
        <span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
        <span>Mode: <strong><?= $tabApotik === 'riwayat' ? 'Riwayat Penyerahan Obat Selesai' : 'Antrean Pelayanan Resep Farmasi' ?></strong></span>
    </div>
</div>

<div class="apotik-toolbar">
    <div class="apotik-search-box">
        <i class="bi bi-search apotik-search-icon"></i>
        <input type="text" id="searchInput" placeholder="Cari nama pasien, no. RM, atau nama obat..." oninput="filterCards()">
    </div>

    <div class="flex items-center gap-3 flex-wrap">
        <div class="filter-pills-wrap">
            <button type="button" class="filter-pill-btn active" onclick="setFilterMode('semua', this)">
                Semua (<span id="countSemua"><?= count($reseps) ?></span>)
            </button>
            <button type="button" class="filter-pill-btn" onclick="setFilterMode('hanya_jadi', this)" title="Filter pasien yang hanya butuh obat jadi siap serah">
                📦 Hanya Obat Jadi
            </button>
            <button type="button" class="filter-pill-btn" onclick="setFilterMode('ada_racik', this)" title="Filter pasien dengan obat racikan puyer/campuran">
                🧪 Ada Obat Racikan
            </button>
            <button type="button" class="filter-pill-btn" onclick="setFilterMode('aman', this)">
                Stok Lengkap
            </button>
            <button type="button" class="filter-pill-btn" onclick="setFilterMode('kurang', this)">
                Stok Kurang
            </button>
        </div>

        <button onclick="location.reload()" type="button" class="btn-emerald text-xs" style="padding: 9px 14px;">
            <i class="bi bi-arrow-clockwise"></i> Segarkan Data
        </button>
    </div>
</div>

<!-- FLASH MESSAGE -->
<?php if ($apoMsg): ?>
    <?php if (!empty($apoMsg['info'])): ?>
    <div class="flash-msg flash-success">
        <i class="bi bi-plus-circle-fill" style="font-size:1.2rem;"></i>
        <?= htmlspecialchars($apoMsg['info']) ?>
    </div>
    <?php elseif ($apoMsg['success'] > 0): ?>
    <div class="flash-msg flash-success">
        <i class="bi bi-check-circle-fill" style="font-size:1.2rem;"></i>
        <?= $apoMsg['success'] ?> obat berhasil diserahkan ke pasien.
    </div>
    <?php endif; ?>
    <?php foreach ($apoMsg['errors'] as $err): ?>
    <div class="flash-msg flash-error">
        <i class="bi bi-exclamation-triangle-fill" style="font-size:1.1rem;"></i>
        <?= htmlspecialchars($err) ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════
     4. DAFTAR KARTU RESEP PASIEN
     ══════════════════════════════════════════════════════ -->
<?php if (count($reseps) === 0): ?>
<!-- EMPTY STATE -->
<div class="bg-white rounded-3xl p-16 text-center shadow-xs border border-slate-200">
    <div class="w-20 h-20 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-4 text-4xl border border-emerald-100 shadow-xs">
        <i class="bi bi-clipboard2-check"></i>
    </div>
    <h3 class="text-slate-900 font-black text-xl">Semua Resep Telah Selesai Diproses!</h3>
    <p class="text-slate-500 text-sm mt-1.5 max-w-md mx-auto">
        Tidak ada antrean resep yang menunggu saat ini. Resep baru yang diterbitkan dokter akan otomatis muncul secara realtime.
    </p>
    <div class="mt-6 flex items-center justify-center gap-3">
        <a href="riwayat.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all">
            <i class="bi bi-clock-history"></i> Buka Riwayat Penyerahan
        </a>
        <a href="stok.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition-all border border-emerald-200">
            <i class="bi bi-boxes"></i> Kelola Inventaris Obat
        </a>
    </div>
</div>

<?php else:
// ── GROUP berdasarkan Rekam Medis ──
$grouped = [];
foreach ($reseps as $r) {
    $grouped[$r['id_rm']][] = $r;
}
foreach ($grouped as $id_rm => $rows):
    $first   = $rows[0];
    $rmCode  = 'RM-' . str_pad($first['id_pasien'], 4, '0', STR_PAD_LEFT);
    $noAntreanStr = !empty($first['no_antrean']) ? '#' . str_pad($first['no_antrean'], 3, '0', STR_PAD_LEFT) : 'LOKET';
    $adaStokKurang = false;
    $isSedangDiracik = false;
    $idHeaderResep = $first['id_header_resep'] ?? $first['id_resep'] ?? 0;

    $obatJadi = [];
    $obatRacik = [];

    foreach ($rows as $item) {
        if ($item['stok'] < $item['jumlah']) { $adaStokKurang = true; }
        if ($item['status'] === 'Diproses') { $isSedangDiracik = true; }

        $isItemRacik = ($item['jenis_resep'] === 'racikan')
            || stripos($item['aturan_pakai'] ?? '', 'puyer') !== false
            || stripos($item['aturan_pakai'] ?? '', 'racik') !== false
            || stripos($item['dosis'] ?? '', 'puyer') !== false
            || stripos($item['dosis'] ?? '', 'racik') !== false;

        if ($isItemRacik) {
            $obatRacik[] = $item;
        } else {
            $obatJadi[] = $item;
        }
    }

    $hasRacik = !empty($obatRacik);
    $hasJadi  = !empty($obatJadi);

    // Usia pasien
    $tglLahir = $first['tgl_lahir'] ?? null;
    $usia = $tglLahir ? (int)date_diff(date_create($tglLahir), date_create('today'))->y : null;
?>

<!-- KARTU RESEP: <?= htmlspecialchars($first['nama_pasien']) ?> -->
<div class="rx-card" 
     id="rxCard<?= $id_rm ?>"
     data-patient="<?= htmlspecialchars(strtolower($first['nama_pasien'])) ?>"
     data-rm="<?= htmlspecialchars(strtolower($rmCode)) ?>"
     data-stok-kurang="<?= $adaStokKurang ? '1' : '0' ?>"
     data-has-racik="<?= $hasRacik ? '1' : '0' ?>"
     data-only-jadi="<?= (!$hasRacik && $hasJadi) ? '1' : '0' ?>">

    <!-- Header Pasien -->
    <div class="rx-card-header">
        <div class="flex items-center gap-3.5 flex-1 min-w-[280px]">
            <div class="rx-pasien-avatar">
                <i class="bi bi-person-fill"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="rx-pasien-name"><?= htmlspecialchars($first['nama_pasien']) ?></span>
                    <span class="rx-antrean-badge"><i class="bi bi-ticket-perforated mr-1"></i><?= $noAntreanStr ?></span>
                    <span class="rx-rm-badge"><?= $rmCode ?></span>
                    <?php if (!empty($first['nama_poli'])): ?>
                    <span class="rx-poli-badge"><i class="bi bi-hospital mr-1 text-emerald-600"></i><?= htmlspecialchars($first['nama_poli']) ?></span>
                    <?php endif; ?>

                    <!-- Klasifikasi Jenis Resep Obat -->
                    <?php if ($hasRacik && $hasJadi): ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[10px] font-extrabold uppercase tracking-wide border border-indigo-200 inline-flex items-center gap-1">
                        <i class="bi bi-layers-half text-indigo-600"></i> Campuran: <?= count($obatJadi) ?> Jadi + <?= count($obatRacik) ?> Racikan
                    </span>
                    <?php elseif ($hasRacik): ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-extrabold uppercase tracking-wide border border-sky-300 inline-flex items-center gap-1">
                        <i class="bi bi-mortarboard-fill text-sky-600"></i> Resep Racikan (<?= count($obatRacik) ?> Jenis)
                    </span>
                    <?php else: ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase tracking-wide border border-emerald-300 inline-flex items-center gap-1">
                        <i class="bi bi-box-seam-fill text-emerald-600"></i> Resep Obat Jadi (Siap Langsung)
                    </span>
                    <?php endif; ?>

                    <?php if (($first['status_resep'] ?? '') === 'siap_diambil'): ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase tracking-wide border border-emerald-300 inline-flex items-center gap-1 animate-pulse">
                        <i class="bi bi-megaphone-fill text-emerald-600"></i> Obat Siap Diambil di Loket
                    </span>
                    <?php elseif ($isSedangDiracik || ($first['status_resep'] ?? '') === 'diproses'): ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[10px] font-extrabold uppercase tracking-wide border border-blue-200 inline-flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-600 animate-pulse"></span> Sedang Diracik
                    </span>
                    <?php elseif ($tabApotik === 'riwayat'): ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase tracking-wide border border-emerald-300 inline-flex items-center gap-1">
                        <i class="bi bi-check-circle-fill text-emerald-600"></i> Selesai Diserahkan
                    </span>
                    <?php else: ?>
                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase tracking-wide border border-amber-200 inline-flex items-center gap-1">
                        <i class="bi bi-clock"></i> Menunggu Telaah
                    </span>
                    <?php endif; ?>
                </div>
                <div class="text-xs text-slate-500 font-medium mt-1 flex items-center gap-2 flex-wrap">
                    <?php if ($tglLahir): ?>
                    <span><i class="bi bi-calendar3"></i> <?= date('d/m/Y', strtotime($tglLahir)) ?><?php if ($usia !== null): ?> (<?= $usia ?> th)<?php endif; ?></span>
                    <span>&bull;</span>
                    <?php endif; ?>
                    <?php if (!empty($first['jenis_kelamin'])): 
                        $jk = strtoupper($first['jenis_kelamin']);
                        $jkLabel = ($jk === 'P') ? 'Perempuan' : 'Laki-laki';
                        $jkIcon  = ($jk === 'P') ? 'female' : 'male';
                    ?>
                    <span><i class="bi bi-gender-<?= $jkIcon ?>"></i> <?= $jkLabel ?></span>
                    <span>&bull;</span>
                    <?php endif; ?>
                    <span>DPJP: <strong class="text-slate-800"><?= htmlspecialchars($first['nama_dokter']) ?></strong></span>
                </div>
            </div>
        </div>

        <!-- Tombol Aksi Cepat Pasien (Cetak Etiket) -->
        <div class="flex items-center gap-2.5 flex-shrink-0">
            <button type="button"
                    onclick='bukaModalEtiket(<?= json_encode($first['nama_pasien']) ?>, <?= json_encode($rmCode) ?>, <?= json_encode($rows) ?>)'
                    class="btn-print-etiket"
                    title="Cetak stiker etiket aturan pakai obat">
                <i class="bi bi-printer"></i> Cetak Etiket
            </button>

            <div class="text-right pl-2 border-l border-slate-200">
                <p class="text-[10px] text-slate-400 font-extrabold uppercase tracking-wider">Jam Masuk</p>
                <p class="font-mono text-xs font-bold text-slate-700">
                    <i class="bi bi-clock-fill text-emerald-600 mr-0.5"></i>
                    <?= date('H:i', strtotime($first['created_at'])) ?> WITA
                </p>
            </div>
        </div>
    </div>

    <!-- Banner Ringkasan Kategori Flow Obat -->
    <?php if (!$hasRacik): ?>
    <div class="mx-6 mt-3 mb-1 p-3 rounded-2xl bg-emerald-50/90 border border-emerald-200 flex items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2.5 text-emerald-900 font-semibold">
            <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center font-bold text-sm shadow-xs"><i class="bi bi-check-lg"></i></span>
            <div>
                <div class="font-extrabold text-emerald-900">100% Sediaan Obat Jadi (Kemasan Pabrik)</div>
                <div class="text-[11px] text-emerald-700 font-medium">Seluruh <?= count($obatJadi) ?> obat siap diserahkan langsung ke pasien tanpa proses peracikan mortir/puyer.</div>
            </div>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 font-extrabold text-[11px] tracking-wide uppercase border border-emerald-300 flex-shrink-0">
            <i class="bi bi-lightning-charge-fill mr-0.5 text-amber-500"></i> Siap Serah Langsung
        </span>
    </div>
    <?php elseif ($hasRacik && !$hasJadi): ?>
    <div class="mx-6 mt-3 mb-1 p-3 rounded-2xl bg-sky-50/90 border border-sky-200 flex items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2.5 text-sky-900 font-semibold">
            <span class="w-7 h-7 rounded-lg bg-sky-600 text-white flex items-center justify-center font-bold text-sm shadow-xs"><i class="bi bi-mortarboard-fill"></i></span>
            <div>
                <div class="font-extrabold text-sky-900">Perlu Peracikan Obat (Puyer / Salep / Campuran)</div>
                <div class="text-[11px] text-sky-700 font-medium">Terdapat <?= count($obatRacik) ?> obat yang memerlukan penimbangan atau peracikan terlebih dahulu sebelum diserahkan.</div>
            </div>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-sky-100 text-sky-800 font-extrabold text-[11px] tracking-wide uppercase border border-sky-300 flex-shrink-0">
            <i class="bi bi-hourglass-split mr-0.5 text-sky-600"></i> Perlu Diracik
        </span>
    </div>
    <?php else: ?>
    <div class="mx-6 mt-3 mb-1 p-3 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2.5 text-slate-800 font-semibold">
            <span class="w-7 h-7 rounded-lg bg-slate-700 text-white flex items-center justify-center font-bold text-sm shadow-xs"><i class="bi bi-layers-half"></i></span>
            <div>
                <div class="font-extrabold text-slate-900">Kombinasi Obat Jadi &amp; Obat Racikan</div>
                <div class="text-[11px] text-slate-600 font-medium">Terdiri dari <strong><?= count($obatJadi) ?> obat jadi</strong> (siap langsung) dan <strong><?= count($obatRacik) ?> obat racikan</strong> (perlu diracik).</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Panel Info Diagnosis & Keluhan -->
    <div class="rx-info-panel">
        <div class="rx-info-box">
            <label><i class="bi bi-clipboard2-pulse"></i> Keluhan Pasien</label>
            <p><?= !empty($first['keluhan']) ? htmlspecialchars($first['keluhan']) : '<span class="text-slate-400 italic">—</span>' ?></p>
        </div>
        <div class="rx-info-box">
            <label><i class="bi bi-stethoscope"></i> Diagnosis Kerja (ICD-10)</label>
            <p><?= !empty($first['diagnosis']) ? htmlspecialchars($first['diagnosis']) : '<span class="text-slate-400 italic">—</span>' ?></p>
        </div>
    </div>

    <!-- Panel Rekomendasi Terapi Klinis FORNAS -->
    <div class="rek-panel" id="rekPanel<?= $id_rm ?>" data-diag="<?= htmlspecialchars($first['diagnosis'] ?? '') ?>">
        <div class="rek-panel-title">
            <i class="bi bi-stars text-emerald-600"></i>
            <span id="rekTitle<?= $id_rm ?>">Rekomendasi Terapi Obat Standar FORNAS</span>
        </div>
        <div class="rek-drugs-row" id="rekDrugsRow<?= $id_rm ?>">
            <!-- Diisi JavaScript -->
        </div>
        <p class="text-[11px] text-emerald-800 mt-2 font-medium">
            <i class="bi bi-info-circle mr-1"></i> Klik obat untuk menambahkannya langsung ke resep pasien ini. Chip merah menandakan stok habis di gudang.
        </p>
    </div>

    <!-- ══════════════════════════════════════════════════════
         DAFTAR ITEM OBAT (DIBEDAKAN: OBAT JADI VS OBAT RACIKAN)
         ══════════════════════════════════════════════════════ -->
    <div>
        <!-- Table Main Header -->
        <div class="flex items-center px-6 py-2.5 bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">
            <span class="flex-1">Nama Obat &amp; Dosis (Signa)</span>
            <span class="w-32 text-center">Jenis &amp; Tipe</span>
            <span class="w-36 text-center">Status Stok Apotik</span>
            <span class="w-40 text-right">Aksi Penyerahan</span>
        </div>

        <!-- ──────────────────────────────────────────
             SUB-SEKSI A: OBAT JADI / NON-RACIKAN
             ────────────────────────────────────────── -->
        <?php if (!empty($obatJadi)): ?>
        <div class="bg-emerald-50/40 border-b border-emerald-100">
            <div class="flex items-center justify-between px-6 py-2 bg-emerald-100/70 text-emerald-950 font-black text-xs border-b border-emerald-200">
                <div class="flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-emerald-700 text-white flex items-center justify-center text-xs"><i class="bi bi-box-seam-fill"></i></span>
                    <span class="uppercase tracking-wider">OBAT JADI / NON-RACIKAN</span>
                    <span class="text-[11px] text-emerald-700 font-semibold">— Siap diserahkan langsung (kemasan pabrik)</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-200 text-emerald-900 font-extrabold text-[10px]">
                    <?= count($obatJadi) ?> Item Siap Serah
                </span>
            </div>

            <?php foreach ($obatJadi as $res): ?>
            <div class="rx-item-row hover:bg-emerald-50/60">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="rx-item-name text-slate-900"><?= htmlspecialchars($res['nama_obat']) ?></span>
                        <span class="rx-item-jumlah"><?= $res['jumlah'] ?> <?= htmlspecialchars($res['satuan']) ?></span>
                        <span class="text-[11px] text-slate-400 font-semibold">(<?= htmlspecialchars($res['kategori'] ?? 'Obat') ?>)</span>
                    </div>
                    <?php if (!empty($res['dosis']) || !empty($res['aturan_pakai'])): ?>
                    <div class="rx-item-signa">
                        <i class="bi bi-activity"></i> Aturan Pakai: <?= htmlspecialchars($res['aturan_pakai'] ?: $res['dosis']) ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="w-32 text-center">
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase tracking-wide border border-emerald-300 inline-flex items-center gap-1">
                        <i class="bi bi-box-seam text-emerald-600"></i> Obat Jadi
                    </span>
                    <a href="proses_resep.php?action=toggle_racik&id_detail=<?= $res['id_detail'] ?>&ke=racikan"
                       class="text-[10px] text-slate-400 hover:text-sky-600 font-semibold block mt-1 transition-colors"
                       title="Ubah obat ini menjadi sediaan racikan">
                        <i class="bi bi-arrow-left-right"></i> Ubah Racik
                    </a>
                </div>

                <div class="w-36 text-center">
                    <span class="rx-item-stok <?= $res['stok'] >= $res['jumlah'] ? 'stok-ok' : 'stok-warn' ?>">
                        <i class="bi bi-box-seam"></i>
                        Stok: <strong><?= $res['stok'] ?></strong> <?= htmlspecialchars($res['satuan']) ?>
                        <?php if ($res['stok'] < $res['jumlah']): ?>
                        <span class="text-[10px] text-rose-600 block font-bold">Kurang <?= ($res['jumlah'] - $res['stok']) ?></span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="w-40 flex justify-end">
                    <?php if ($res['stok'] >= $res['jumlah']): ?>
                    <a href="proses_resep.php?action=serahkan_item&id_detail=<?= $res['id_detail'] ?>"
                       onclick="return confirm('Serahkan <?= $res['jumlah'] ?> <?= $res['satuan'] ?> <?= htmlspecialchars($res['nama_obat']) ?> langsung kepada <?= htmlspecialchars($first['nama_pasien']) ?>?')"
                       class="btn-serahkan" style="background:#059669; padding:6px 14px; font-size:0.75rem;">
                        <i class="bi bi-check2"></i> Serahkan
                    </a>
                    <?php else: ?>
                    <span class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold">
                        <i class="bi bi-exclamation-circle-fill"></i> Stok Kurang
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ──────────────────────────────────────────
             SUB-SEKSI B: OBAT RACIKAN / PUYER
             ────────────────────────────────────────── -->
        <?php if (!empty($obatRacik)): ?>
        <div class="bg-sky-50/40 border-b border-sky-100">
            <div class="flex items-center justify-between px-6 py-2 bg-sky-100/70 text-sky-950 font-black text-xs border-b border-sky-200">
                <div class="flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-sky-700 text-white flex items-center justify-center text-xs"><i class="bi bi-mortarboard-fill"></i></span>
                    <span class="uppercase tracking-wider">OBAT YANG MAU DIRACIK (PUYER / CAMPURAN)</span>
                    <span class="text-[11px] text-sky-700 font-semibold">— Perlu penimbangan / peracikan mortir apoteker</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-sky-200 text-sky-900 font-extrabold text-[10px]">
                    <?= count($obatRacik) ?> Item Racikan
                </span>
            </div>

            <?php foreach ($obatRacik as $res): ?>
            <div class="rx-item-row hover:bg-sky-50/60" style="background: rgba(240, 249, 255, 0.5);">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="rx-item-name text-sky-950"><?= htmlspecialchars($res['nama_obat']) ?></span>
                        <span class="rx-item-jumlah bg-sky-100 text-sky-900 border border-sky-200 font-extrabold"><?= $res['jumlah'] ?> <?= htmlspecialchars($res['satuan']) ?></span>
                        <span class="text-[11px] text-sky-600 font-semibold">(<?= htmlspecialchars($res['kategori'] ?? 'Racikan') ?>)</span>
                    </div>
                    <?php if (!empty($res['dosis']) || !empty($res['aturan_pakai'])): ?>
                    <div class="rx-item-signa" style="background:#e0f2fe; color:#0369a1; border-color:#bae6fd;">
                        <i class="bi bi-mortarboard"></i> Signa Racikan: <?= htmlspecialchars($res['aturan_pakai'] ?: $res['dosis']) ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="w-32 text-center">
                    <span class="px-2.5 py-1 rounded-lg bg-sky-100 text-sky-900 text-[10px] font-black uppercase tracking-wide border border-sky-300 inline-flex items-center gap-1 shadow-xs">
                        <i class="bi bi-mortarboard-fill text-sky-600"></i> Perlu Diracik
                    </span>
                    <a href="proses_resep.php?action=toggle_racik&id_detail=<?= $res['id_detail'] ?>&ke=non_racikan"
                       class="text-[10px] text-slate-400 hover:text-emerald-600 font-semibold block mt-1 transition-colors"
                       title="Ubah obat ini menjadi sediaan jadi siap serah">
                        <i class="bi bi-arrow-left-right"></i> Ubah Jadi
                    </a>
                </div>

                <div class="w-36 text-center">
                    <span class="rx-item-stok <?= $res['stok'] >= $res['jumlah'] ? 'stok-ok' : 'stok-warn' ?>">
                        <i class="bi bi-box-seam"></i>
                        Stok: <strong><?= $res['stok'] ?></strong> <?= htmlspecialchars($res['satuan']) ?>
                        <?php if ($res['stok'] < $res['jumlah']): ?>
                        <span class="text-[10px] text-rose-600 block font-bold">Kurang <?= ($res['jumlah'] - $res['stok']) ?></span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="w-40 flex justify-end">
                    <?php if ($res['stok'] < $res['jumlah']): ?>
                    <span class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold">
                        <i class="bi bi-exclamation-circle-fill"></i> Stok Kurang
                    </span>
                    <?php elseif ($isSedangDiracik): ?>
                    <a href="proses_resep.php?action=serahkan_item&id_detail=<?= $res['id_detail'] ?>"
                       onclick="return confirm('Serahkan <?= $res['jumlah'] ?> <?= $res['satuan'] ?> <?= htmlspecialchars($res['nama_obat']) ?> racikan kepada <?= htmlspecialchars($first['nama_pasien']) ?>?')"
                       class="btn-serahkan" style="background:#0284c7; padding:6px 14px; font-size:0.75rem;">
                        <i class="bi bi-check2"></i> Serahkan
                    </a>
                    <?php else: ?>
                    <button type="button"
                       onclick="mulaiRacikDenganJeda(<?= $id_rm ?>, '<?= addslashes($first['nama_pasien']) ?>')"
                       class="px-2.5 py-1.5 rounded-lg bg-sky-100 hover:bg-sky-200 text-sky-800 font-bold text-xs border border-sky-300 transition-all cursor-pointer inline-flex items-center gap-1 shadow-xs">
                        <i class="bi bi-play-fill text-sky-600"></i> Racik Dulu
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Form Tambah Obat Ekstra oleh Petugas Apotik -->
    <div class="tambah-obat-form" id="formTambah<?= $id_rm ?>">
        <div class="form-title text-xs font-bold text-slate-800 mb-2 flex items-center gap-1.5">
            <i class="bi bi-plus-circle-fill text-emerald-600"></i>
            Tambah Obat Tambahan oleh Petugas Apotik
            <span class="text-[11px] text-emerald-700 font-medium">(Otomatis dicatat dalam resep pasien)</span>
        </div>
        <form method="POST" action="proses_resep.php" onsubmit="return validateTambahForm(this);">
            <input type="hidden" name="action" value="tambah_obat_apoteker">
            <input type="hidden" name="id_rm" value="<?= $id_rm ?>">
            <input type="hidden" name="id_obat_hidden" id="hiddenObatId<?= $id_rm ?>" value="">
            
            <div class="tambah-obat-grid" style="grid-template-columns: 2fr 130px 100px 1.5fr auto;">
                <div>
                    <label class="form-label-sm"><i class="bi bi-search text-emerald-600"></i> Cari Nama Obat</label>
                    <div class="qs-wrapper">
                        <input type="text"
                               class="form-input-sm"
                               id="searchObat<?= $id_rm ?>"
                               placeholder="Ketik nama obat..."
                               oninput="onQsInput(this, '<?= $id_rm ?>')"
                               autocomplete="off">
                        <div class="qs-dropdown" id="qsDrop<?= $id_rm ?>"></div>
                    </div>
                </div>
                <div>
                    <label class="form-label-sm"><i class="bi bi-layers text-emerald-600"></i> Kategori Tipe</label>
                    <select name="jenis_resep" class="form-input-sm font-bold text-slate-700">
                        <option value="non_racikan">📦 Obat Jadi</option>
                        <option value="racikan">🧪 Racikan</option>
                    </select>
                </div>
                <div>
                    <label class="form-label-sm"><i class="bi bi-123 text-emerald-600"></i> Jumlah</label>
                    <input type="number" name="jumlah" id="jumlahTambah<?= $id_rm ?>"
                           class="form-input-sm" min="1" value="1" placeholder="Jml">
                </div>
                <div>
                    <label class="form-label-sm"><i class="bi bi-activity text-emerald-600"></i> Dosis / Signa</label>
                    <input type="text" name="dosis" id="dosisTambah<?= $id_rm ?>"
                           class="form-input-sm" placeholder="mis: 3x1 tablet sesudah makan">
                </div>
                <div>
                    <button type="submit" class="btn-submit-tambah">
                        <i class="bi bi-plus-circle-fill"></i> Tambahkan
                    </button>
                </div>
            </div>
            <div id="obatSelectedInfo<?= $id_rm ?>" style="margin-top:8px; font-size:0.74rem; color:#059669; display:none;">
                <i class="bi bi-check-circle-fill"></i> <span id="obatSelectedLabel<?= $id_rm ?>"></span>
            </div>
        </form>
    </div>

    <!-- Footer Kartu -->
    <div class="rx-card-footer">
        <div class="flex items-center gap-2.5 flex-wrap">
            <span class="text-xs text-slate-500 font-medium">
                Total <strong><?= count($rows) ?></strong> obat: 
                <span class="font-bold text-emerald-700"><?= count($obatJadi) ?> Jadi</span> &bull; 
                <span class="font-bold text-sky-700"><?= count($obatRacik) ?> Racikan</span>
            </span>
            <button type="button"
                    class="btn-tambah-obat"
                    onclick="toggleTambahForm('<?= $id_rm ?>')">
                <i class="bi bi-plus-lg" id="iconTambah<?= $id_rm ?>"></i>
                <span id="labelTambah<?= $id_rm ?>">+ Tambah Obat Apotik</span>
            </button>
            <button type="button"
                    class="btn-tambah-obat"
                    style="background:#eff6ff; color:#2563eb; border-color:#bfdbfe;"
                    onclick="toggleRekPanel('<?= $id_rm ?>')">
                <i class="bi bi-stars text-blue-600"></i>
                <span>Rekomendasi Terapi</span>
            </button>
        </div>

        <?php if ($tabApotik === 'riwayat'): ?>
            <!-- TAB RIWAYAT: OBAT SUDAH SELESAI DISERAHKAN -->
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-bold shadow-xs">
                    <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i> Obat Selesai Diserahkan &amp; Stok Terpotong
                </span>
            </div>

        <?php elseif (!$adaStokKurang): ?>
            <?php if (($first['status_resep'] ?? '') === 'siap_diambil'): ?>
            <!-- KASUS: OBAT SIAP DIAMBIL (PANGGIL KE LOKET / KONFIRMASI PENYERAHAN) -->
            <div class="flex items-center gap-2">
                <button type="button"
                   onclick="panggilPasien('<?= $noAntreanStr ?>', '<?= addslashes($first['nama_pasien']) ?>', '<?= addslashes($first['nama_poli'] ?? 'Poli Umum') ?>')"
                   class="px-3.5 py-2.5 rounded-xl bg-sky-100 hover:bg-sky-200 text-sky-800 text-xs font-bold border border-sky-300 transition-all inline-flex items-center gap-1.5 cursor-pointer">
                    <i class="bi bi-volume-up-fill text-sky-600"></i> Panggil ke Loket 3
                </button>
                <a href="proses_resep.php?action=konfirmasi_penyerahan&id_rm=<?= $id_rm ?>&id_resep=<?= $idHeaderResep ?>"
                   onclick="return confirm('Konfirmasi penyerahan obat kepada pasien <?= htmlspecialchars($first['nama_pasien']) ?>? Stok obat akan dipotong otomatis dan antrean diselesaikan.')"
                   class="btn-bulk" style="background: linear-gradient(135deg, #059669 0%, #047857 100%); box-shadow: 0 4px 14px rgba(5,150,105,0.4);">
                    <i class="bi bi-check2-all text-base"></i> Konfirmasi Penyerahan Obat
                </a>
            </div>

            <?php elseif (!$hasRacik): ?>
            <!-- KASUS 1: 100% OBAT JADI (SIAP DISERAHKAN LANGSUNG) -->
            <div class="flex items-center gap-2">
                <a href="proses_resep.php?action=konfirmasi_penyerahan&id_rm=<?= $id_rm ?>"
                   onclick="return confirm('Serahkan <?= count($obatJadi) ?> jenis Obat Jadi kepada <?= htmlspecialchars($first['nama_pasien']) ?> langsung tanpa peracikan?')"
                   class="btn-bulk" style="background: linear-gradient(135deg, #059669 0%, #047857 100%); box-shadow: 0 4px 14px rgba(5,150,105,0.35);">
                    <i class="bi bi-check2-all text-base"></i> Serahkan Langsung Semua Obat (<?= count($obatJadi) ?>)
                </a>
            </div>

            <?php elseif ($isSedangDiracik): ?>
            <!-- KASUS 2: SEDANG DIRACIK (BISA SIAP DIAMBIL / BATAL RACIK) -->
            <div class="flex items-center gap-2">
                <a href="proses_resep.php?action=siap_diambil&id_resep=<?= $idHeaderResep ?>&id_rm=<?= $id_rm ?>"
                   class="btn-bulk" style="background: linear-gradient(135deg, #059669 0%, #047857 100%);">
                    <i class="bi bi-megaphone-fill text-base"></i> Selesai Racik &amp; Panggil ke Loket
                </a>
                <a href="proses_resep.php?action=konfirmasi_penyerahan&id_rm=<?= $id_rm ?>"
                   onclick="return confirm('Konfirmasi penyerahan semua obat dan tutup antrean pasien <?= htmlspecialchars($first['nama_pasien']) ?>?')"
                   class="px-3.5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition-all border border-emerald-300">
                    <i class="bi bi-check2-all"></i> Serah &amp; Tutup Antrean
                </a>
                <a href="proses_resep.php?action=batal_racik&id_rm=<?= $id_rm ?>"
                   class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all"
                   title="Kembalikan status ke Menunggu Telaah">
                    <i class="bi bi-arrow-counterclockwise"></i> Batal Racik
                </a>
            </div>

            <?php else: ?>
            <!-- KASUS 3: MEMILIKI OBAT RACIKAN & MASIH MENUNGGU RACIK -->
            <div class="flex items-center gap-2">
                <button type="button"
                   onclick="mulaiRacikDenganJeda(<?= $id_rm ?>, '<?= addslashes($first['nama_pasien']) ?>')"
                   class="btn-bulk" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); cursor:pointer; border:none; box-shadow: 0 4px 14px rgba(2, 132, 199, 0.35);">
                    <i class="bi bi-play-circle-fill text-base"></i> Mulai Racik Obat (<?= count($obatRacik) ?> Racikan)
                </button>
                <a href="proses_resep.php?action=konfirmasi_penyerahan&id_rm=<?= $id_rm ?>"
                   onclick="return confirm('Serahkan SEMUA obat resep pasien <?= htmlspecialchars($first['nama_pasien']) ?> langsung tanpa peracikan?')"
                   class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all border border-slate-200"
                   title="Serah langsung jika obat racikan sudah selesai disiapkan">
                    <i class="bi bi-check2-all"></i> Serah Langsung
                </a>
            </div>
            <?php endif; ?>

        <?php else: ?>
        <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold">
            <i class="bi bi-exclamation-triangle-fill text-amber-600"></i> Restock obat yang kurang sebelum serah massal
        </span>
        <?php endif; ?>
    </div>
</div><!-- end rx-card -->

<?php endforeach; ?>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════
     5. MODAL CETAK ETIKET ATURAN PAKAI OBAT
     ══════════════════════════════════════════════════════ -->
<div id="modalEtiket" class="modal-etiket-overlay" style="display:none;" onclick="if(event.target===this) tutupModalEtiket()">
    <div class="modal-etiket-card">
        <div class="modal-etiket-header">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-800 flex items-center justify-center text-lg font-bold">
                    <i class="bi bi-tag-fill"></i>
                </div>
                <div>
                    <h3 class="font-black text-slate-900 text-base" id="etiketPasienName">Etiket Obat Pasien</h3>
                    <p class="text-xs text-slate-500" id="etiketPasienMeta">Label Farmasi Standar Pelayanan Puskesmas</p>
                </div>
            </div>
            <button type="button" onclick="tutupModalEtiket()" class="text-slate-400 hover:text-slate-600 text-xl font-bold p-1">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="modal-etiket-body" id="etiketContainer">
            <!-- Diisi secara dinamis oleh JavaScript -->
        </div>

        <div class="modal-etiket-footer">
            <button type="button" onclick="tutupModalEtiket()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs">
                Tutup
            </button>
            <button type="button" onclick="cetakEtiketArea()" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-2 shadow-sm">
                <i class="bi bi-printer-fill"></i> Cetak Semua Etiket
            </button>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════
     MODAL PERACIKAN OBAT (JEDA 3 DETIK)
     ══════════════════════════════════════════════════════ -->
<div id="modalRacikObat" class="modal-racik-overlay" style="display:none;" onclick="if(event.target===this) batalRacik()">
    <div class="modal-racik-card">
        <div class="racik-icon-pulse">
            <i class="bi bi-capsule"></i>
        </div>
        <div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-50 text-sky-700 text-[11px] font-extrabold uppercase tracking-wider border border-sky-200">
                <span class="w-2 h-2 rounded-full bg-sky-600 animate-ping"></span> Sedang Meracik Resep
            </span>
        </div>
        <h3 class="text-xl font-black text-slate-900 mt-2.5 mb-1" id="racikModalTitle">Meracik Obat Pasien...</h3>
        <p class="text-xs text-slate-500 font-semibold" id="racikPasienNama">Pasien: Nandri</p>

        <!-- Progress Bar 3 Detik -->
        <div class="racik-progress-track">
            <div id="racikProgressBar" class="racik-progress-bar"></div>
        </div>

        <!-- Waktu & Status Step Realtime -->
        <div class="flex items-center justify-between text-xs font-bold text-slate-600 px-1 mb-2">
            <span id="racikStepText" class="text-sky-700 flex items-center gap-1.5">
                <i class="bi bi-boxes text-sky-600"></i> Memulai peracikan...
            </span>
            <span class="font-mono text-sm font-extrabold text-slate-800"><span id="racikTimerVal" class="text-emerald-600 text-base">3</span>s</span>
        </div>

        <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
            <button type="button" onclick="batalRacik()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-xs transition-colors">
                <i class="bi bi-x-circle mr-1"></i> Batalkan
            </button>
            <span class="text-[11px] text-slate-400 font-medium italic">
                Otomatis dialihkan dalam 3 detik...
            </span>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════
     6. JAVASCRIPT: VOICE ANNOUNCER + ETIKET + FILTER
     ══════════════════════════════════════════════════════ -->
<script>
// ── Data Obat dari Database ──
const DAFTAR_OBAT_APO = <?= json_encode($daftarObat, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// ── Drug Knowledge Base (21 Protokol FORNAS) ──
const DRUG_KNOWLEDGE_BASE_APO = [
    { diagKeywords:['dispepsia','gastritis','k29','maag','mag','ulu hati'], label:'Terapi Dispepsia / Gastritis',
      drugs:[
        {nameKey:'antasida', role:'Antasida', jumlah:30, dosis:'3x1 tablet sebelum makan'},
        {nameKey:'ranitidin', role:'H2 Blocker', jumlah:10, dosis:'2x1 tablet'},
        {nameKey:'omeprazol', role:'PPI', jumlah:10, dosis:'1x1 kapsul pagi sebelum makan'},
      ]},
    { diagKeywords:['gastroenteritis','gea','diare','a09','mencret'], label:'Terapi GEA',
      drugs:[
        {nameKey:'oralit', role:'Rehidrasi', jumlah:20, dosis:'1 sachet/200ml air setiap habis BAB'},
        {nameKey:'zinc', role:'Zinc', jumlah:10, dosis:'1x1 tab/hari selama 10 hari'},
        {nameKey:'paracetamol', role:'Antipiretik', jumlah:10, dosis:'3x1 tablet jika demam'},
      ]},
    { diagKeywords:['kolik','r10','keram perut','kram perut'], label:'Terapi Kolik Abdomen',
      drugs:[
        {nameKey:'antasida', role:'Antispasmodik', jumlah:15, dosis:'3x1 tablet sebelum makan'},
        {nameKey:'paracetamol', role:'Analgesik', jumlah:10, dosis:'3x1 tablet jika nyeri'},
        {nameKey:'ibuprofen', role:'Anti-Inflamasi', jumlah:10, dosis:'3x1 tablet sesudah makan'},
      ]},
    { diagKeywords:['gerd','refluks','k21','heartburn','asam lambung'], label:'Terapi GERD',
      drugs:[
        {nameKey:'omeprazol', role:'PPI', jumlah:14, dosis:'1x1 kapsul pagi 30 menit sebelum makan'},
        {nameKey:'antasida', role:'Antasida simtomatik', jumlah:20, dosis:'3x1 tablet bila gejala'},
      ]},
    { diagKeywords:['ispa','common cold','j00','flu','batuk pilek'], label:'Terapi ISPA / Common Cold',
      drugs:[
        {nameKey:'paracetamol', role:'Antipiretik', jumlah:10, dosis:'3x1 tablet jika demam'},
        {nameKey:'vitamin c', role:'Vitamin C', jumlah:10, dosis:'1x1 tablet/hari'},
        {nameKey:'obh', role:'Sirup Batuk', jumlah:1, dosis:'3x1 sendok teh (5ml)'},
        {nameKey:'cetirizin', role:'Antihistamin', jumlah:7, dosis:'1x1 tablet malam hari'},
      ]},
    { diagKeywords:['faringitis','j02','radang tenggorokan'], label:'Terapi Faringitis Akut',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik', jumlah:15, dosis:'3x1 kapsul 500mg selama 5 hari'},
        {nameKey:'paracetamol', role:'Antipiretik', jumlah:10, dosis:'3x1 tablet jika demam'},
        {nameKey:'vitamin c', role:'Vitamin C', jumlah:7, dosis:'1x1 tablet/hari'},
      ]},
    { diagKeywords:['tonsilitis','amandel','j03'], label:'Terapi Tonsilitis',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik', jumlah:15, dosis:'3x1 kapsul 500mg 5-7 hari'},
        {nameKey:'paracetamol', role:'Antipiretik', jumlah:10, dosis:'3x1 tablet jika demam'},
      ]},
    { diagKeywords:['bronkitis','j20','batuk berdahak'], label:'Terapi Bronkitis Akut',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik', jumlah:15, dosis:'3x1 kapsul 500mg 5 hari'},
        {nameKey:'paracetamol', role:'Antipiretik', jumlah:10, dosis:'3x1 tablet jika demam'},
        {nameKey:'obh', role:'Ekspektoran', jumlah:1, dosis:'3x1 sendok teh sesudah makan'},
      ]},
    { diagKeywords:['febris','demam','r50','badan panas'], label:'Terapi Febris / Demam',
      drugs:[
        {nameKey:'paracetamol', role:'Antipiretik Utama', jumlah:15, dosis:'3x1 tablet (500mg) jika suhu >38°C'},
        {nameKey:'vitamin c', role:'Vitamin C', jumlah:7, dosis:'1x1 tablet/hari'},
      ]},
    { diagKeywords:['hipertensi','i10','darah tinggi','esensial'], label:'Terapi Hipertensi Primer',
      drugs:[
        {nameKey:'amlodipine', role:'CCB Antihipertensi', jumlah:30, dosis:'1x1 tablet 5mg pagi hari'},
      ]},
    { diagKeywords:['cephalgia','sakit kepala','r51','tth','g44'], label:'Terapi Cephalgia',
      drugs:[
        {nameKey:'paracetamol', role:'Analgesik', jumlah:10, dosis:'3x1 tablet jika nyeri kepala'},
        {nameKey:'ibuprofen', role:'NSAID', jumlah:10, dosis:'2x1 tablet sesudah makan'},
      ]},
    { diagKeywords:['myalgia','nyeri otot','m79','pegal','linu'], label:'Terapi Myalgia',
      drugs:[
        {nameKey:'ibuprofen', role:'NSAID Anti-Inflamasi', jumlah:15, dosis:'3x1 tablet sesudah makan'},
        {nameKey:'paracetamol', role:'Analgesik Alternatif', jumlah:10, dosis:'3x1 tablet jika nyeri'},
      ]},
    { diagKeywords:['low back pain','lbp','m54','nyeri pinggang'], label:'Terapi Low Back Pain',
      drugs:[
        {nameKey:'ibuprofen', role:'NSAID Anti-Inflamasi', jumlah:15, dosis:'3x1 tablet sesudah makan'},
        {nameKey:'paracetamol', role:'Analgesik', jumlah:10, dosis:'3x1 tablet jika nyeri'},
      ]},
    { diagKeywords:['vertigo','bppv','h81','keliyengan'], label:'Terapi Vertigo / BPPV',
      drugs:[
        {nameKey:'betahistine', role:'Antivertigo', jumlah:30, dosis:'3x1 tablet 6mg sesudah makan'},
      ]},
    { diagKeywords:['dermatitis','alergi','urtikaria','biduran','l23','l50','gatal'], label:'Terapi Dermatitis / Alergi',
      drugs:[
        {nameKey:'cetirizin', role:'Antihistamin', jumlah:7, dosis:'1x1 tablet 10mg malam hari'},
        {nameKey:'paracetamol', role:'Analgesik', jumlah:10, dosis:'3x1 tablet jika nyeri'},
      ]},
    { diagKeywords:['karies','pulpitis','k02','k04','sakit gigi','gangren pulpa'], label:'Terapi Karies / Pulpitis',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik', jumlah:15, dosis:'3x1 kapsul 500mg 5 hari'},
        {nameKey:'ibuprofen', role:'Analgesik Anti-Inflamasi', jumlah:10, dosis:'3x1 tablet 400mg sesudah makan'},
        {nameKey:'paracetamol', role:'Analgesik Alternatif', jumlah:10, dosis:'3x1 tablet jika nyeri'},
      ]},
    { diagKeywords:['gingivitis','k05','gusi berdarah','gusi bengkak'], label:'Terapi Gingivitis Akut',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik', jumlah:15, dosis:'3x1 kapsul 500mg 5 hari'},
        {nameKey:'ibuprofen', role:'Anti-Inflamasi', jumlah:10, dosis:'3x1 tablet sesudah makan'},
      ]},
    { diagKeywords:['isk','infeksi saluran kemih','n39','sistitis','anyang'], label:'Terapi ISK',
      drugs:[
        {nameKey:'amoxicillin', role:'Antibiotik Lini Pertama', jumlah:15, dosis:'3x1 kapsul 500mg 5 hari'},
        {nameKey:'paracetamol', role:'Analgesik', jumlah:10, dosis:'3x1 tablet jika nyeri'},
      ]},
    { diagKeywords:['diabetes','dm','e11','kencing manis'], label:'Terapi Diabetes Melitus Tipe 2',
      drugs:[
        {nameKey:'metformin', role:'Antidiabetes Oral', jumlah:60, dosis:'2x1 tablet 500mg sesudah makan'},
      ]},
];

// ── 1. Voice Announcer Audio Bell (Web Audio API: 3-Tone Hospital Chime) ──
function playDoorbell() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const now = audioCtx.currentTime;

        // Tone 1: 523.25 Hz (C5)
        const osc1 = audioCtx.createOscillator();
        const gain1 = audioCtx.createGain();
        osc1.type = 'sine';
        osc1.frequency.setValueAtTime(523.25, now);
        gain1.gain.setValueAtTime(0.35, now);
        gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.5);
        osc1.connect(gain1);
        gain1.connect(audioCtx.destination);
        osc1.start(now);
        osc1.stop(now + 0.5);

        // Tone 2: 659.25 Hz (E5)
        const osc2 = audioCtx.createOscillator();
        const gain2 = audioCtx.createGain();
        osc2.type = 'sine';
        osc2.frequency.setValueAtTime(659.25, now + 0.22);
        gain2.gain.setValueAtTime(0.35, now + 0.22);
        gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.8);
        osc2.connect(gain2);
        gain2.connect(audioCtx.destination);
        osc2.start(now + 0.22);
        osc2.stop(now + 0.8);

        // Tone 3: 783.99 Hz (G5) Harmony
        const osc3 = audioCtx.createOscillator();
        const gain3 = audioCtx.createGain();
        osc3.type = 'sine';
        osc3.frequency.setValueAtTime(783.99, now + 0.44);
        gain3.gain.setValueAtTime(0.4, now + 0.44);
        gain3.gain.exponentialRampToValueAtTime(0.001, now + 1.2);
        osc3.connect(gain3);
        gain3.connect(audioCtx.destination);
        osc3.start(now + 0.44);
        osc3.stop(now + 1.2);
    } catch (e) {
        console.warn('Web Audio not supported:', e);
    }
}

// ── Inisialisasi Suara Bahasa Indonesia ──
let indonesianVoice = null;
function initSpeechVoices() {
    if ('speechSynthesis' in window) {
        const voices = window.speechSynthesis.getVoices();
        indonesianVoice = voices.find(v => v.lang === 'id-ID' || v.lang === 'id_ID' || v.lang.toLowerCase().includes('indonesia') || v.lang.startsWith('id'));
    }
}
if ('speechSynthesis' in window) {
    initSpeechVoices();
    window.speechSynthesis.onvoiceschanged = initSpeechVoices;
}

// ── 2. Speech Synthesis Pemanggilan Pasien ke Loket Apotik ──
function panggilPasien(noAntrean, namaPasien, namaPoli) {
    playDoorbell();

    if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel(); // batalkan suara sebelumnya jika ada
        
        const cleanNo = (noAntrean || '').replace('#', '').trim();
        let teks = '';

        // Format kalimat panggilan resmi, jelas, dan santun
        if (cleanNo && !isNaN(cleanNo) && parseInt(cleanNo) > 0) {
            teks = `Panggilan nomor antrean ${parseInt(cleanNo)}, atas nama pasien ${namaPasien}, silakan menuju ke Loket Tiga Apotek untuk penyerahan obat.`;
        } else if (cleanNo && cleanNo.startsWith('RM-')) {
            const noRM = cleanNo.replace('RM-', '');
            teks = `Panggilan kepada pasien ${namaPasien}, nomor rekam medis ${noRM}, silakan menuju ke Loket Tiga Apotek untuk penyerahan obat.`;
        } else {
            teks = `Panggilan kepada pasien ${namaPasien}, silakan menuju ke Loket Tiga Apotek untuk penyerahan obat.`;
        }

        // Siarkan juga ke Layar Display TV Antrean
        try {
            const queueChannel = new BroadcastChannel('puskesmas_antrean_channel');
            queueChannel.postMessage({
                action: 'panggil',
                no_antrean: cleanNo || 'LOKET 3',
                nama_pasien: namaPasien,
                nama_poli: 'Loket 3 Apotek & Farmasi',
                timestamp: Date.now()
            });
            localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify({
                action: 'panggil',
                no_antrean: cleanNo || 'LOKET 3',
                nama_pasien: namaPasien,
                nama_poli: 'Loket 3 Apotek & Farmasi',
                timestamp: Date.now()
            }));
        } catch(e) {}

        setTimeout(() => {
            const utter = new SpeechSynthesisUtterance(teks);
            utter.lang = 'id-ID';
            utter.rate = 0.90; // tempo wajar & artikulatif
            utter.pitch = 1.05;
            
            // Pasang voice Indonesia jika tersedia
            const voices = window.speechSynthesis.getVoices();
            const idVoice = indonesianVoice || voices.find(v => v.lang === 'id-ID' || v.lang === 'id_ID' || v.lang.toLowerCase().includes('indonesia') || v.lang.startsWith('id'));
            if (idVoice) utter.voice = idVoice;

            window.speechSynthesis.speak(utter);
        }, 650);
    }

    // Tampilkan Toast Notifikasi Elegan
    showApotekerToast(
        'Memanggil Pasien ke Loket',
        `Memanggil <strong>${namaPasien}</strong> (${noAntrean || 'Loket Apotek'}) ke Loket 3 untuk penyerahan obat...`,
        'bi-volume-up-fill',
        'info'
    );
}

// ── 3. Tes Voice Call dari Banner (Disesuaikan dengan Nama Pasien yang Mau Diberikan Obat) ──
function testVoiceCall() {
    <?php if ($pasienPanggilanPertama): ?>
    panggilPasien(
        <?= json_encode($panggilanNoAntrean) ?>, 
        <?= json_encode($panggilanNamaPasien) ?>, 
        <?= json_encode($panggilanPoli) ?>
    );
    <?php else: ?>
    panggilPasien('LOKET', 'Pasien Apotek', 'Poli Umum');
    <?php endif; ?>
}

// ── 4. Toast Notifikasi Mengambang Apotik ──
function showApotekerToast(judul, pesan, icon = 'bi-info-circle', tipe = 'info') {
    let container = document.getElementById('apotekToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'apotekToastContainer';
        container.style.position = 'fixed';
        container.style.top = '24px';
        container.style.right = '24px';
        container.style.zIndex = '99999';
        container.style.display = 'flex';
        container.style.flexDirection = 'column';
        container.style.gap = '10px';
        container.style.maxWidth = '400px';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.style.background = 'linear-gradient(135deg, #064e3b 0%, #047857 100%)';
    toast.style.color = '#ffffff';
    toast.style.padding = '14px 18px';
    toast.style.borderRadius = '16px';
    toast.style.boxShadow = '0 12px 32px rgba(6, 78, 59, 0.35)';
    toast.style.border = '1px solid rgba(223, 159, 26, 0.45)';
    toast.style.display = 'flex';
    toast.style.alignItems = 'flex-start';
    toast.style.gap = '12px';
    toast.style.transition = 'all 0.3s cubic-bezier(0.16, 1, 0.3, 1)';
    toast.style.transform = 'translateY(-15px)';
    toast.style.opacity = '0';

    toast.innerHTML = `
        <div style="width:36px; height:36px; border-radius:10px; background:#df9f1a; color:#064e3b; display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:1.15rem; font-weight:bold; box-shadow:0 3px 10px rgba(0,0,0,0.15);">
            <i class="bi ${icon}"></i>
        </div>
        <div style="flex:1;">
            <div style="font-size:0.83rem; font-weight:900; color:#df9f1a; letter-spacing:0.02em;">${judul}</div>
            <div style="font-size:0.77rem; color:#ecfdf5; font-weight:500; margin-top:2px; line-height:1.4;">${pesan}</div>
        </div>
        <button onclick="this.parentElement.remove()" style="background:transparent; border:none; color:rgba(255,255,255,0.7); font-size:1.1rem; cursor:pointer; padding:0; margin-left:4px; line-height:1;">&times;</button>
    `;

    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.style.transform = 'translateY(0)';
        toast.style.opacity = '1';
    });

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-10px)';
        setTimeout(() => toast.remove(), 300);
    }, 4500);
}

// ── 3. Alur Peracikan Obat dengan Jeda 3 Detik ──
let racikInterval = null;
let racikTimeout = null;
let targetRacikIdRm = null;

function playRacikChime() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const now = audioCtx.currentTime;
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(587.33, now); // D5
        osc.frequency.exponentialRampToValueAtTime(880, now + 0.35); // A5
        gain.gain.setValueAtTime(0.3, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.55);
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.start(now);
        osc.stop(now + 0.55);
    } catch(e) {}
}

function mulaiRacikDenganJeda(id_rm, namaPasien) {
    targetRacikIdRm = id_rm;
    const modal = document.getElementById('modalRacikObat');
    const pName = document.getElementById('racikPasienNama');
    const pBar = document.getElementById('racikProgressBar');
    const tVal = document.getElementById('racikTimerVal');
    const sText = document.getElementById('racikStepText');

    if (!modal) {
        window.location.href = `proses_resep.php?action=mulai_racik&id_rm=${id_rm}`;
        return;
    }

    pName.innerHTML = `Pasien: <strong class="text-slate-800">${namaPasien}</strong>`;
    pBar.style.width = '0%';
    tVal.textContent = '3';
    sText.innerHTML = '<i class="bi bi-boxes text-sky-600"></i> Mengambil obat dari rak farmasi...';
    modal.style.display = 'flex';

    const totalMs = 3000;
    const intervalMs = 50;
    let elapsed = 0;

    clearInterval(racikInterval);
    clearTimeout(racikTimeout);

    racikInterval = setInterval(() => {
        elapsed += intervalMs;
        const pct = Math.min(100, Math.round((elapsed / totalMs) * 100));
        pBar.style.width = `${pct}%`;

        const remainingSec = Math.max(0, Math.ceil((totalMs - elapsed) / 1000));
        tVal.textContent = remainingSec;

        if (elapsed < 1000) {
            sText.innerHTML = '<i class="bi bi-boxes text-sky-600"></i> Mengambil sediaan dari rak obat...';
        } else if (elapsed < 2000) {
            sText.innerHTML = '<i class="bi bi-arrow-repeat animate-spin text-amber-600"></i> Meracik & menghomogenkan formula...';
        } else if (elapsed < 2800) {
            sText.innerHTML = '<i class="bi bi-printer text-purple-600"></i> Menyiapkan etiket digital & kemasan...';
        } else {
            sText.innerHTML = '<i class="bi bi-check-circle-fill text-emerald-600"></i> Peracikan selesai! Memperbarui status...';
        }

        if (elapsed >= totalMs) {
            clearInterval(racikInterval);
            playRacikChime();
            // Siarkan juga ke Layar Display TV Antrean
        try {
            const queueChannel = new BroadcastChannel('puskesmas_antrean_channel');
            queueChannel.postMessage({
                action: 'panggil',
                no_antrean: cleanNo || 'LOKET 3',
                nama_pasien: namaPasien,
                nama_poli: 'Loket 3 Apotek & Farmasi',
                timestamp: Date.now()
            });
            localStorage.setItem('puskesmas_panggil_antrean', JSON.stringify({
                action: 'panggil',
                no_antrean: cleanNo || 'LOKET 3',
                nama_pasien: namaPasien,
                nama_poli: 'Loket 3 Apotek & Farmasi',
                timestamp: Date.now()
            }));
        } catch(e) {}

        setTimeout(() => {
                window.location.href = `proses_resep.php?action=mulai_racik&id_rm=${id_rm}`;
            }, 300);
        }
    }, intervalMs);
}

function batalRacik() {
    clearInterval(racikInterval);
    clearTimeout(racikTimeout);
    const modal = document.getElementById('modalRacikObat');
    if (modal) modal.style.display = 'none';
    if (typeof showApotekerToast === 'function') {
        showApotekerToast('Peracikan Dibatalkan', 'Proses peracikan obat telah dibatalkan.', 'bi-x-circle', 'info');
    }
}

// ── 4. Modal Cetak Etiket Obat ──
let currentEtiketData = [];

function bukaModalEtiket(namaPasien, rmCode, rows) {
    const modal = document.getElementById('modalEtiket');
    const nameEl = document.getElementById('etiketPasienName');
    const metaEl = document.getElementById('etiketPasienMeta');
    const container = document.getElementById('etiketContainer');
    
    currentEtiketData = rows;
    nameEl.textContent = `Etiket Obat — ${namaPasien}`;
    metaEl.textContent = `No. Rekam Medis: ${rmCode} • Tanggal: <?= date('d M Y') ?>`;
    
    container.innerHTML = '';
    const tglHariIni = '<?= date('d/m/Y') ?>';

    rows.forEach((row, i) => {
        const isObatLuar = (row.kategori && (row.kategori.toLowerCase().includes('luar') || row.kategori.toLowerCase().includes('salep') || row.kategori.toLowerCase().includes('tetes')));
        const jenisLabel = isObatLuar ? 'Obat Luar (Tidak Ditelan)' : 'Obat Dalam (Oral)';
        const badgeClass = isObatLuar ? 'etiket-luar' : 'etiket-oral';
        const cardClass = isObatLuar ? 'etiket-sticker obat-luar' : 'etiket-sticker';

        const card = document.createElement('div');
        card.className = cardClass;
        card.innerHTML = `
            <span class="etiket-badge-jenis ${badgeClass}">${jenisLabel}</span>
            <div style="text-align:center; border-bottom:1px solid #cbd5e1; padding-bottom:8px; margin-bottom:10px;">
                <div style="font-size:0.78rem; font-weight:900; color:#0f172a; text-transform:uppercase;">PUSKESMAS MAKASSAR &bull; INSTALASI APOTIK</div>
                <div style="font-size:0.65rem; color:#64748b;">Jl. Pelayanan Kesehatan No. 1, Kota Makassar</div>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:0.75rem; margin-bottom:6px; color:#334155;">
                <span><strong>No. RM:</strong> ${rmCode}</span>
                <span><strong>Tgl:</strong> ${tglHariIni}</span>
            </div>
            <div style="font-size:0.85rem; font-weight:800; color:#0f172a; margin-bottom:8px;">
                Pasien: ${namaPasien}
            </div>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px; text-align:center; margin-bottom:8px;">
                <div style="font-size:0.95rem; font-weight:900; color:#065f46;">${row.nama_obat} (${row.jumlah} ${row.satuan})</div>
                <div style="font-size:0.85rem; font-weight:800; color:#92400e; margin-top:4px;">
                    ${row.dosis || 'Aturan Pakai: Sesuai Petunjuk Dokter'}
                </div>
            </div>
            <div style="font-size:0.65rem; color:#64748b; text-align:center;">
                Simpan di tempat kering dan sejuk, jauhkan dari jangkauan anak-anak.
            </div>
        `;
        container.appendChild(card);
    });

    modal.style.display = 'flex';
}

function tutupModalEtiket() {
    document.getElementById('modalEtiket').style.display = 'none';
}

function cetakEtiketArea() {
    const container = document.getElementById('etiketContainer');
    const win = window.open('', '', 'height=700,width=850');
    win.document.write(`
        <html>
        <head>
            <title>Cetak Etiket Obat - Puskesmas Makassar</title>
            <style>
                body { font-family: sans-serif; padding: 20px; }
                .etiket-sticker { border: 2px solid #000; border-radius: 8px; padding: 12px; margin-bottom: 16px; page-break-inside: avoid; }
                .etiket-badge-jenis { float: right; font-weight: bold; font-size: 10px; border: 1px solid #000; padding: 2px 6px; }
            </style>
        </head>
        <body>
            ${container.innerHTML}
            <script>
                window.onload = function() { window.print(); window.close(); }
            <\/script>
        </body>
        </html>
    `);
    win.document.close();
}

// ── 4. Client-side Live Search & Tab Filters ──
let activeFilterMode = 'semua';

function setFilterMode(mode, btn) {
    activeFilterMode = mode;
    document.querySelectorAll('.filter-pill-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    filterCards();
}

function filterCards() {
    const q = (document.getElementById('searchInput').value || '').toLowerCase().trim();
    const cards = document.querySelectorAll('.rx-card');

    cards.forEach(card => {
        const patient = card.getAttribute('data-patient') || '';
        const rm = card.getAttribute('data-rm') || '';
        const text = card.textContent.toLowerCase();
        const stokKurang = card.getAttribute('data-stok-kurang') === '1';

        // Filter tab mode
        let passTab = true;
        if (activeFilterMode === 'aman') passTab = !stokKurang;
        if (activeFilterMode === 'kurang') passTab = stokKurang;
        if (activeFilterMode === 'hanya_jadi') passTab = (card.getAttribute('data-only-jadi') === '1');
        if (activeFilterMode === 'ada_racik') passTab = (card.getAttribute('data-has-racik') === '1');

        // Filter search query
        let passSearch = true;
        if (q.length > 0) {
            passSearch = patient.includes(q) || rm.includes(q) || text.includes(q);
        }

        card.style.display = (passTab && passSearch) ? 'block' : 'none';
    });
}

// ── 5. Helper & Quick Search Obat ──
function getDrugRecsForDiag(diagText) {
    if (!diagText || diagText.trim().length < 3) return null;
    const dl = diagText.toLowerCase();
    let best = null, bestScore = 0;
    DRUG_KNOWLEDGE_BASE_APO.forEach(function(entry) {
        let score = 0;
        entry.diagKeywords.forEach(function(kw) {
            if (dl.includes(kw.toLowerCase())) score += kw.length > 4 ? 10 : 5;
        });
        if (score > bestScore) { bestScore = score; best = entry; }
    });
    return best;
}

function findObatByKey(nameKey) {
    if (!nameKey) return null;
    const kw = nameKey.toLowerCase();
    return DAFTAR_OBAT_APO.find(function(o) {
        return o.nama_obat.toLowerCase().includes(kw);
    }) || null;
}

function escHtml(str) {
    const d = document.createElement('div');
    d.textContent = str || '';
    return d.innerHTML;
}

function toggleRekPanel(id_rm) {
    const panel = document.getElementById('rekPanel' + id_rm);
    if (!panel) return;
    if (panel.classList.contains('visible')) {
        panel.classList.remove('visible');
        return;
    }
    const diagText = panel.getAttribute('data-diag') || '';
    renderRekChips(id_rm, diagText);
    panel.classList.add('visible');
}

function renderRekChips(id_rm, diagText) {
    const row   = document.getElementById('rekDrugsRow' + id_rm);
    const title = document.getElementById('rekTitle' + id_rm);
    if (!row) return;

    const matched = getDrugRecsForDiag(diagText);
    if (!matched) {
        row.innerHTML = '<span style="font-size:0.78rem; color:#64748b; font-style:italic;">Tidak ada rekomendasi spesifik untuk diagnosis ini. Gunakan pencarian manual di bawah.</span>';
        return;
    }

    if (title) title.textContent = matched.label;
    row.innerHTML = '';

    matched.drugs.forEach(function(drug) {
        const ob = findObatByKey(drug.nameKey);
        const inStock = ob && parseInt(ob.stok) > 0;

        const chip = document.createElement('div');
        chip.className = 'rek-drug-chip' + ((!ob || !inStock) ? ' out-stock' : '');
        chip.title = ob ? ('Stok: ' + ob.stok + ' ' + ob.satuan) : 'Habis di gudang';

        chip.innerHTML =
            '<i class="bi bi-' + (inStock ? 'plus-circle-fill' : 'x-circle-fill') + '"></i>' +
            '<div>' +
                '<div class="rek-drug-name">' + escHtml(ob ? ob.nama_obat : drug.nameKey.toUpperCase()) + '</div>' +
                '<div class="rek-drug-dosis">' + escHtml(drug.role) + ' &bull; ' + drug.jumlah + ' ' + escHtml(drug.satuan || (ob ? ob.satuan : '')) + '</div>' +
            '</div>';

        if (ob && inStock) {
            chip.onclick = function() {
                const searchEl = document.getElementById('searchObat' + id_rm);
                const hiddenId = document.getElementById('hiddenObatId' + id_rm);
                const jmlEl    = document.getElementById('jumlahTambah' + id_rm);
                const dosisEl  = document.getElementById('dosisTambah' + id_rm);
                const info     = document.getElementById('obatSelectedInfo' + id_rm);
                const infoLbl  = document.getElementById('obatSelectedLabel' + id_rm);

                if (searchEl) searchEl.value = ob.nama_obat;
                if (hiddenId) hiddenId.value = ob.id_obat;
                if (jmlEl)    jmlEl.value    = drug.jumlah;
                if (dosisEl)  dosisEl.value  = drug.dosis;
                if (info)     info.style.display = 'block';
                if (infoLbl)  infoLbl.textContent = ob.nama_obat + ' — ' + drug.jumlah + ' ' + (ob.satuan || '') + ' dipilih';

                const formEl = document.getElementById('formTambah' + id_rm);
                if (formEl && !formEl.classList.contains('open')) {
                    formEl.classList.add('open');
                    document.getElementById('labelTambah' + id_rm).textContent = '— Tutup Form';
                    document.getElementById('iconTambah' + id_rm).className = 'bi bi-dash-lg';
                }
                formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            };
        }
        row.appendChild(chip);
    });
}

function toggleTambahForm(id_rm) {
    const formEl  = document.getElementById('formTambah' + id_rm);
    const iconEl  = document.getElementById('iconTambah' + id_rm);
    const labelEl = document.getElementById('labelTambah' + id_rm);
    if (!formEl) return;
    const isOpen = formEl.classList.toggle('open');
    if (iconEl)  iconEl.className  = isOpen ? 'bi bi-dash-lg' : 'bi bi-plus-lg';
    if (labelEl) labelEl.textContent = isOpen ? '— Tutup Form' : '+ Tambah Obat Apotik';
}

function onQsInput(inputEl, id_rm) {
    const query    = inputEl.value;
    const dropdown = document.getElementById('qsDrop' + id_rm);
    const hiddenId = document.getElementById('hiddenObatId' + id_rm);
    const info     = document.getElementById('obatSelectedInfo' + id_rm);

    if (hiddenId) hiddenId.value = '';
    if (info) info.style.display = 'none';

    if (!dropdown) return;
    if (query.trim().length < 1) { dropdown.style.display = 'none'; return; }

    const q = query.toLowerCase();
    const matches = DAFTAR_OBAT_APO.filter(function(o) {
        return o.nama_obat.toLowerCase().includes(q);
    }).slice(0, 10);

    if (matches.length === 0) {
        dropdown.innerHTML = '<div style="padding:12px; color:#94a3b8; font-size:0.75rem; text-align:center;">Obat tidak ditemukan.</div>';
        dropdown.style.display = 'block';
        return;
    }

    dropdown.innerHTML = '';
    matches.forEach(function(ob) {
        const inStock = parseInt(ob.stok) > 0;
        const item = document.createElement('div');
        item.className = 'qs-item';
        item.innerHTML =
            '<div>' +
                '<div style="font-weight:700; color:#1e293b;">' + escHtml(ob.nama_obat) + '</div>' +
                '<div style="font-size:0.68rem; color:#64748b;">' + escHtml(ob.kategori || '') + (ob.satuan ? ' &bull; ' + escHtml(ob.satuan) : '') + '</div>' +
            '</div>' +
            '<span style="font-size:0.72rem; font-weight:700; color:' + (inStock ? '#059669' : '#ef4444') + ';">' +
                (inStock ? 'Stok: ' + ob.stok : 'Habis') +
            '</span>';
        item.onclick = function() {
            selectObatQs(ob, id_rm);
        };
        dropdown.appendChild(item);
    });
    dropdown.style.display = 'block';
}

function selectObatQs(ob, id_rm) {
    const searchEl = document.getElementById('searchObat' + id_rm);
    const hiddenId = document.getElementById('hiddenObatId' + id_rm);
    const dropdown = document.getElementById('qsDrop' + id_rm);
    const info     = document.getElementById('obatSelectedInfo' + id_rm);
    const infoLbl  = document.getElementById('obatSelectedLabel' + id_rm);
    const dosisEl  = document.getElementById('dosisTambah' + id_rm);

    if (searchEl) searchEl.value = ob.nama_obat;
    if (hiddenId) hiddenId.value = ob.id_obat;
    if (dropdown) dropdown.style.display = 'none';
    if (info)    info.style.display = 'block';
    if (infoLbl) infoLbl.textContent = ob.nama_obat + ' (Stok: ' + ob.stok + ' ' + ob.satuan + ') dipilih ✓';
    if (dosisEl) dosisEl.focus();
}

function validateTambahForm(form) {
    const hiddenId = form.querySelector('[id^="hiddenObatId"]');
    if (!hiddenId || !hiddenId.value) {
        alert('Pilih obat terlebih dahulu dari daftar pencarian.');
        return false;
    }
    const jumlah = form.querySelector('input[name="jumlah"]');
    if (!jumlah || parseInt(jumlah.value) < 1) {
        alert('Jumlah obat harus minimal 1.');
        return false;
    }
    return true;
}

document.addEventListener('click', function(e) {
    if (!e.target.closest('.qs-wrapper')) {
        document.querySelectorAll('.qs-dropdown').forEach(function(d) { d.style.display = 'none'; });
    }
});

// Set diagnosis text attribute pada panel
document.addEventListener('DOMContentLoaded', function() {
    <?php
    $groupedForJs = [];
    foreach ($reseps as $r) {
        $groupedForJs[$r['id_rm']] = $r['diagnosis'] ?? '';
    }
    foreach ($groupedForJs as $rm_id => $diag_text):
    ?>
    (function() {
        var panel = document.getElementById('rekPanel<?= $rm_id ?>');
        if (panel) {
            panel.setAttribute('data-diag', <?= json_encode($diag_text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
        }
    })();
    <?php endforeach; ?>
});
</script>

<?php include '../includes/apoteker_footer.php'; ?>
