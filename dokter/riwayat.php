<?php
require_once '../config/koneksi.php';
include '../includes/dokter_header.php';

// Ambil profil dokter dan polikliniknya
$stmtDokter = $pdo->prepare("
    SELECT d.id_dokter, d.nama_dokter, p.nama_poli 
    FROM dokter d 
    LEFT JOIN poli p ON d.id_poli = p.id_poli 
    WHERE d.id_user = ?
");
$stmtDokter->execute([$_SESSION['user_id']]);
$dokter = $stmtDokter->fetch();

if (!$dokter) {
    echo "<div style='background:#fee2e2;border:1px solid #fca5a5;color:#dc2626;padding:16px 20px;border-radius:10px;font-size:0.9rem;margin:20px;display:flex;align-items:center;gap:12px;'>
            <i class='bi bi-shield-lock-fill' style='font-size:1.4rem;'></i>
            <div>
                <strong style='display:block;font-size:0.95rem;'>Otorisasi Gagal:</strong>
                Akun Anda belum terdaftar sebagai Dokter DPJP yang sah. Harap hubungi Bagian SIMRS / Administrasi.
            </div>
          </div>";
    include '../includes/dokter_footer.php';
    exit;
}

// ══════════════════════════════════════════════════════════════════════════
// 🔒 STRICT ACCESS ISOLATION:
// Dokter HANYA BISA MENGAKSES berkas rekam medis yang diperiksanya sendiri!
// ══════════════════════════════════════════════════════════════════════════
$stmtRM = $pdo->prepare("
    SELECT rm.*, 
           p.nama AS nama_pasien, 
           p.nik, 
           p.jenis_kelamin, 
           p.tanggal_lahir, 
           p.alamat,
           COALESCE(d.nama_dokter, ?) AS nama_dokter_rm,
           COALESCE(pol.nama_poli, ?) AS nama_poli_rm
    FROM rekam_medis rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    LEFT JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli pol ON d.id_poli = pol.id_poli
    WHERE rm.id_dokter = ?
    ORDER BY rm.tanggal DESC
");
$stmtRM->execute([$dokter['nama_dokter'], $dokter['nama_poli'] ?? 'Poli Umum', $dokter['id_dokter']]);
$riwayats = $stmtRM->fetchAll();

// Fetch detail resep obat dari tabel detail_resep
$resepDetailMap = [];
$rmIds = array_column($riwayats, 'id_rm');
if (!empty($rmIds)) {
    try {
        $inClause = implode(',', array_fill(0, count($rmIds), '?'));
        $stmtObat = $pdo->prepare("
            SELECT dr.*, o.nama_obat, o.satuan
            FROM detail_resep dr
            JOIN obat o ON dr.id_obat = o.id_obat
            WHERE dr.id_rm IN ($inClause)
            ORDER BY dr.id_resep ASC
        ");
        $stmtObat->execute($rmIds);
        while ($row = $stmtObat->fetch()) {
            $resepDetailMap[$row['id_rm']][] = $row;
        }
    } catch (Exception $e) {
        $resepDetailMap = [];
    }
}

// Statistik Klinis SIMRS
$totalRiwayat = count($riwayats);
$todayDate    = date('Y-m-d');
$currentMonth = date('Y-m');
$hariIniCount = 0;
$bulanIniCount = 0;

foreach ($riwayats as $r) {
    $tglHanya = substr($r['tanggal'], 0, 10);
    if ($tglHanya === $todayDate) {
        $hariIniCount++;
    }
    if (substr($r['tanggal'], 0, 7) === $currentMonth) {
        $bulanIniCount++;
    }
}
$pasienUnik = count(array_unique(array_column($riwayats, 'id_pasien')));
?>

<!-- STYLE KHUSUS TAMPILAN SIMRS (SISTEM INFORMASI MANAJEMEN RUMAH SAKIT) -->
<style>
    /* Styling Dasar Rumah Sakit / SIMRS */
    :root {
        --hospital-navy: #14532d;
        --hospital-blue: #16a34a;
        --hospital-teal: #16a34a;
        --hospital-border: #cbd5e1;
        --hospital-bg-soft: #f8fafc;
    }

    /* Hospital Top Banner - Forest Green & Gold Heritage */
    .hospital-banner {
        background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%);
        border: 1.5px solid rgba(223, 159, 26, 0.35);
        border-radius: 20px;
        padding: 24px 28px;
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
    .hospital-banner::after {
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
    .hospital-title-wrap {
        display: flex;
        align-items: center;
        gap: 16px;
    }
    .hospital-emr-icon {
        width: 58px;
        height: 58px;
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
    .hospital-heading {
        font-family: 'Cinzel', serif;
        font-size: 1.35rem;
        font-weight: 800;
        color: #ffffff;
        margin: 0;
        letter-spacing: 0.3px;
    }
    .hospital-subheading {
        font-size: 0.8rem;
        color: #d1fae5;
        margin-top: 5px;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .hospital-subheading strong {
        color: #ffffff;
    }
    .badge-faskes {
        background: rgba(255, 255, 255, 0.12);
        color: #ffffff;
        font-size: 0.72rem;
        font-weight: 800;
        padding: 3px 10px;
        border-radius: 6px;
        border: 1px solid rgba(255, 255, 255, 0.25);
    }
    .badge-satusehat {
        background: rgba(223, 159, 26, 0.2);
        color: #df9f1a;
        font-size: 0.72rem;
        font-weight: 800;
        padding: 3px 10px;
        border-radius: 6px;
        border: 1px solid rgba(223, 159, 26, 0.4);
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    /* Dokter DPJP Info Bar */
    .dpjp-card {
        display: flex;
        align-items: center;
        gap: 12px;
        background: rgba(0, 0, 0, 0.25);
        border: 1px solid rgba(223, 159, 26, 0.35);
        padding: 8px 14px;
        border-radius: 12px;
    }
    .dpjp-avatar {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: linear-gradient(135deg, #df9f1a 0%, #b88210 100%);
        color: #032017;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 900;
        font-size: 1.05rem;
    }
    .dpjp-name {
        font-size: 0.84rem;
        font-weight: 800;
        color: #ffffff;
    }
    .dpjp-role {
        font-size: 0.7rem;
        font-weight: 700;
        color: #df9f1a;
    }

    /* Hospital KPI Widgets */
    .simrs-stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        margin-bottom: 24px;
    }
    @media (max-width: 1024px) {
        .simrs-stats-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 640px) {
        .simrs-stats-grid { grid-template-columns: 1fr; }
    }
    .simrs-widget {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        position: relative;
        overflow: hidden;
    }
    .simrs-widget:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 28px rgba(3, 32, 23, 0.08);
        border-color: rgba(223, 159, 26, 0.45);
    }
    .simrs-widget::before {
        content: '';
        position: absolute;
        left: 0; top: 0; bottom: 0;
        width: 4px;
    }
    .simrs-widget.teal::before   { background: #10b981; }
    .simrs-widget.blue::before   { background: #0284c7; }
    .simrs-widget.indigo::before { background: #6366f1; }
    .simrs-widget.amber::before  { background: #df9f1a; }

    .widget-meta .w-label {
        font-size: 0.72rem;
        color: #64748b;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .06em;
    }
    .widget-meta .w-value {
        font-size: 2.15rem;
        font-weight: 900;
        color: #0f172a;
        line-height: 1.1;
        margin-top: 4px;
        letter-spacing: -0.03em;
    }
    .widget-meta .w-sub {
        font-size: 0.72rem;
        color: #94a3b8;
        margin-top: 4px;
    }
    .widget-icon {
        width: 50px;
        height: 50px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.45rem;
        flex-shrink: 0;
    }
    }

    /* Main Table Container */
    .simrs-table-card {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        box-shadow: 0 1px 6px rgba(0,0,0,0.04);
        overflow: hidden;
    }
    .simrs-toolbar {
        padding: 14px 20px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
    }
    .tab-filter-group {
        display: inline-flex;
        background: #e2e8f0;
        padding: 3px;
        border-radius: 8px;
        gap: 2px;
    }
    .tab-btn {
        background: none;
        border: none;
        padding: 6px 14px;
        font-size: 0.76rem;
        font-weight: 700;
        color: #475569;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.15s;
    }
    .tab-btn.active {
        background: #ffffff;
        color: #16a34a;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }
    .search-box-simrs {
        position: relative;
        min-width: 280px;
        flex: 1;
        max-width: 480px;
    }
    .search-box-simrs i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.9rem;
    }
    .search-box-simrs input {
        width: 100%;
        padding: 8px 34px 8px 36px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.82rem;
        font-family: inherit;
        outline: none;
        background: #ffffff;
        transition: border 0.18s, box-shadow 0.18s;
    }
    .search-box-simrs input:focus {
        border-color: #16a34a;
        box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
    }
    .search-clear-btn {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #94a3b8;
        cursor: pointer;
        font-size: 0.85rem;
        display: none;
    }

    /* Tabel SIMRS Clinical Format */
    .simrs-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.83rem;
        text-align: left;
    }
    .simrs-table thead th {
        background: #f1f5f9;
        color: #334155;
        font-size: 0.71rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .06em;
        padding: 12px 14px;
        border-bottom: 2px solid #cbd5e1;
        border-right: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .simrs-table thead th:last-child {
        border-right: none;
    }
    .simrs-table tbody td {
        padding: 12px 14px;
        vertical-align: top;
        border-bottom: 1px solid #e2e8f0;
        border-right: 1px solid #f1f5f9;
        color: #1e293b;
    }
    .simrs-table tbody td:last-child {
        border-right: none;
    }
    .simrs-table tbody tr.row-pasien:hover {
        background: #f8fafc;
    }
    .simrs-table tbody tr.row-pasien:nth-child(even) {
        background: #fcfdfe;
    }
    .simrs-table tbody tr.row-pasien:nth-child(even):hover {
        background: #f8fafc;
    }

    /* Elemen Identitas Pasien */
    .badge-rm {
        display: inline-block;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-weight: 800;
        font-size: 0.74rem;
        background: #eff6ff;
        color: #0369a1;
        border: 1px solid #bae6fd;
        padding: 2px 7px;
        border-radius: 4px;
        letter-spacing: 0.04em;
    }
    .pasien-name-text {
        font-weight: 800;
        color: #0f172a;
        font-size: 0.88rem;
        margin-top: 3px;
        line-height: 1.25;
    }
    .pasien-meta-line {
        font-size: 0.72rem;
        color: #64748b;
        margin-top: 3px;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .badge-demografi {
        background: #f1f5f9;
        color: #475569;
        font-size: 0.68rem;
        font-weight: 600;
        padding: 1px 6px;
        border-radius: 4px;
    }

    /* Kotak Keluhan & Diagnosis Klinis */
    .clinical-quote {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-left: 3px solid #16a34a;
        padding: 7px 10px;
        border-radius: 4px;
        font-size: 0.79rem;
        color: #334155;
        line-height: 1.4;
    }
    .clinical-diag-tag {
        display: inline-flex;
        align-items: flex-start;
        gap: 6px;
        background: #f0fdf4;
        color: #166534;
        border: 1px solid #bbf7d0;
        padding: 5px 9px;
        border-radius: 6px;
        font-weight: 700;
        font-size: 0.79rem;
        line-height: 1.35;
    }

    /* Format Resep Farmasi R/ */
    .resep-rx-wrap {
        font-size: 0.79rem;
        line-height: 1.4;
    }
    .rx-symbol {
        font-family: serif;
        font-weight: 900;
        font-style: italic;
        color: #16a34a;
        font-size: 0.95rem;
        margin-right: 4px;
    }
    .obat-rx-item {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 5px;
        padding: 4px 8px;
        margin-bottom: 4px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.74rem;
        font-weight: 600;
        color: #92400e;
    }
    .resep-catatan-box {
        font-size: 0.76rem;
        color: #475569;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        padding: 5px 8px;
        border-radius: 5px;
        margin-top: 4px;
    }

    /* Tombol Aksi Medis */
    .btn-rme-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        background: #16a34a;
        color: #ffffff;
        border: none;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.76rem;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.15s;
        width: 100%;
        margin-bottom: 4px;
    }
    .btn-rme-action:hover {
        background: #15803d;
        box-shadow: 0 2px 6px rgba(22, 163, 74, 0.3);
    }
    .btn-rme-print {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 0.73rem;
        font-weight: 600;
        cursor: pointer;
        width: 100%;
        transition: all 0.15s;
    }
    .btn-rme-print:hover {
        background: #e2e8f0;
        color: #0f172a;
    }

    /* Modal Form Resume Medis Resmi (Kemenkes / Hospital Standard) */
    .rme-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(3, 32, 23, 0.72);
        backdrop-filter: blur(5px);
        z-index: 99999;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .rme-modal-overlay.active {
        display: flex;
    }
    .rme-modal-sheet {
        background: #ffffff;
        border-radius: 16px;
        width: 100%;
        max-width: 800px;
        max-height: 92vh;
        overflow-y: auto;
        box-shadow: 0 28px 60px -12px rgba(0, 0, 0, 0.45);
        border: 1.5px solid rgba(223, 159, 26, 0.35);
    }
    .sheet-header {
        padding: 16px 24px;
        background: linear-gradient(135deg, #032017 0%, #063b2c 100%);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 2.5px solid #df9f1a;
    }
    .sheet-body {
        padding: 26px 28px;
        background: #ffffff;
        position: relative;
        overflow: hidden;
    }
    .rme-watermark {
        position: absolute;
        top: 54%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 280px;
        height: 280px;
        opacity: 0.035;
        pointer-events: none;
        z-index: 0;
    }
    .sheet-body-inner {
        position: relative;
        z-index: 1;
    }
    .sheet-footer {
        padding: 14px 24px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
    }

    /* Kop Dokumen Resmi Standar Rumah Sakit (Kotak Grid Tegas Tanpa Rounded Web) */
    .kop-hospital {
        border: 2px solid #0f172a;
        border-radius: 0;
        margin-bottom: 12px;
        display: flex;
        align-items: stretch;
        justify-content: space-between;
        background: #ffffff;
    }
    .kop-brand-left {
        flex: 1;
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 10px 14px;
        background: #ffffff;
    }
    .kop-logo {
        width: 58px;
        height: 58px;
        object-fit: contain;
        flex-shrink: 0;
    }
    .kop-text-wrap {
        flex: 1;
        text-align: left;
    }
    .kop-instansi {
        font-size: 0.7rem;
        font-weight: 700;
        color: #1e293b;
        text-transform: uppercase;
        letter-spacing: .05em;
    }
    .kop-rs-name {
        font-size: 1.18rem;
        font-weight: 900;
        color: #063b2c;
        text-transform: uppercase;
        margin: 1px 0 2px;
        letter-spacing: 0.02em;
    }
    .kop-sub {
        font-size: 0.67rem;
        color: #334155;
        line-height: 1.35;
    }
    .kop-doc-ctrl {
        width: 215px;
        border-left: 2px solid #0f172a;
        background: #ffffff;
        display: flex;
        flex-direction: column;
        font-size: 0.68rem;
        flex-shrink: 0;
    }
    .kop-doc-ctrl-head {
        background: #063b2c;
        color: #ffffff;
        font-weight: 800;
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 4px 8px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        font-size: 0.64rem;
        border-bottom: 1.5px solid #0f172a;
    }
    .kop-doc-ctrl-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 4px 8px;
        border-bottom: 1px solid #94a3b8;
        flex: 1;
    }
    .kop-doc-ctrl-row:last-child { border-bottom: none; }
    .kop-doc-ctrl-row span:first-child { color: #475569; font-weight: 600; }
    .kop-doc-ctrl-row span:last-child { color: #0f172a; font-weight: 800; }

    .rme-title-banner {
        text-align: center;
        padding: 8px 12px;
        background: #f0fdf4;
        border-top: 2px solid #063b2c;
        border-bottom: 2px solid #063b2c;
        margin-bottom: 14px;
    }

    /* Form Grid Resume Medis */
    .emr-form-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.8rem;
        margin-bottom: 14px;
    }
    .emr-form-table th, .emr-form-table td {
        border: 1px solid #cbd5e1;
        padding: 7px 10px;
        vertical-align: top;
    }
    .emr-form-table td:first-child,
    .emr-form-table td:nth-child(3) {
        background: #f8fafc;
        color: #334155;
    }
    .emr-form-table th {
        background: #f1f5f9;
        color: #334155;
        font-weight: 700;
        text-align: left;
    }
    .emr-sec-title {
        background: #063b2c !important;
        color: #ffffff !important;
        font-weight: 800 !important;
        font-size: 0.72rem !important;
        text-transform: uppercase;
        letter-spacing: .06em;
        border-color: #04281d !important;
    }

    /* Mode Print A4 Standar Rumah Sakit */
    @media print {
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body * { visibility: hidden !important; }
        #printableRecordSheet, #printableRecordSheet * { visibility: visible !important; }
        #printableRecordSheet {
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            max-height: none !important;
            overflow: visible !important;
            padding: 10px 14px !important;
            box-shadow: none !important;
            border: none !important;
        }
        .no-print { display: none !important; }
    }
</style>

<!-- ===== HOSPITAL EMR HEADER BANNER ===== -->
<div class="hospital-banner">
    <div class="hospital-title-wrap">
        <div class="hospital-emr-icon">
            <i class="bi bi-hospital"></i>
        </div>
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <h1 class="hospital-heading">Arsip Rekam Medis Elektronik (RME)</h1>
                <span class="badge-faskes">Instalasi Rawat Jalan</span>
                <span class="badge-satusehat"><i class="bi bi-check-circle-fill"></i> Terhubung SATUSEHAT</span>
            </div>
            <div class="hospital-subheading">
                <span>Pelayanan Poliklinik &mdash; UPTD Puskesmas / Rumah Sakit</span>
                <span>&bull;</span>
                <span style="font-weight:600;color:#16a34a;"><i class="bi bi-building"></i> <?= htmlspecialchars($dokter['nama_poli'] ?? 'Poli Umum') ?></span>
                <span>&bull;</span>
                <span>Dokter DPJP: <strong><?= htmlspecialchars($dokter['nama_dokter']) ?></strong></span>
            </div>
        </div>
    </div>

    <!-- Info Profil DPJP & Tombol Refresh -->
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <div class="dpjp-card">
            <div class="dpjp-avatar">
                <i class="bi bi-person-fill"></i>
            </div>
            <div>
                <div class="dpjp-name"><?= htmlspecialchars($dokter['nama_dokter']) ?></div>
                <div class="dpjp-role">DPJP &bull; <?= htmlspecialchars($dokter['nama_poli'] ?? 'Poli Umum') ?></div>
            </div>
        </div>

        <button onclick="window.print()" title="Cetak Rekap Kunjungan" class="btn-dark-glass">
            <i class="bi bi-printer" style="color:#df9f1a;"></i> Cetak Rekap
        </button>
        <button onclick="location.reload()" title="Refresh Database" class="btn-gold-action">
            <i class="bi bi-arrow-clockwise"></i> Segarkan
        </button>
    </div>
</div>

<!-- ===== SIMRS CLINICAL METRICS (KPI WIDGETS) ===== -->
<div class="simrs-stats-grid">
    <div class="simrs-widget blue">
        <div class="widget-meta">
            <div class="w-label">Total Arsip Berkas RME</div>
            <div class="w-value"><?= number_format($totalRiwayat) ?> <span style="font-size:0.8rem;font-weight:600;color:#64748b;">Berkas</span></div>
            <div class="w-sub"><i class="bi bi-check2-all text-green-600"></i> Terverifikasi DPJP Pelayanan</div>
        </div>
        <div class="widget-icon" style="background:#dcfce7;color:#16a34a;">
            <i class="bi bi-folder2-open"></i>
        </div>
    </div>

    <div class="simrs-widget teal">
        <div class="widget-meta">
            <div class="w-label">Pelayanan Hari Ini</div>
            <div class="w-value"><?= number_format($hariIniCount) ?> <span style="font-size:0.8rem;font-weight:600;color:#64748b;">Pasien</span></div>
            <div class="w-sub"><i class="bi bi-calendar-check text-green-600"></i> Tanggal <?= date('d M Y') ?></div>
        </div>
        <div class="widget-icon" style="background:#dcfce7;color:#16a34a;">
            <i class="bi bi-calendar2-day"></i>
        </div>
    </div>

    <div class="simrs-widget indigo">
        <div class="widget-meta">
            <div class="w-label">Kunjungan Bulan Ini</div>
            <div class="w-value"><?= number_format($bulanIniCount) ?> <span style="font-size:0.8rem;font-weight:600;color:#64748b;">Pasien</span></div>
            <div class="w-sub"><i class="bi bi-graph-up text-indigo-600"></i> Periode <?= date('F Y') ?></div>
        </div>
        <div class="widget-icon" style="background:#e0e7ff;color:#4338ca;">
            <i class="bi bi-clipboard2-pulse"></i>
        </div>
    </div>

    <div class="simrs-widget amber">
        <div class="widget-meta">
            <div class="w-label">Individu Pasien Unik</div>
            <div class="w-value"><?= number_format($pasienUnik) ?> <span style="font-size:0.8rem;font-weight:600;color:#64748b;">Jiwa</span></div>
            <div class="w-sub"><i class="bi bi-people text-amber-600"></i> Pasien terdaftar poli ini</div>
        </div>
        <div class="widget-icon" style="background:#fef3c7;color:#b45309;">
            <i class="bi bi-person-lines-fill"></i>
        </div>
    </div>
</div>

<!-- ===== CARD UTAMA: TABEL BERKAS REKAM MEDIS SIMRS ===== -->
<div class="simrs-table-card">

    <!-- SIMRS Toolbar & Filter Bar -->
    <div class="simrs-toolbar">
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <!-- Status Isolasi Berkas Dokter DPJP -->
            <div style="display:inline-flex; align-items:center; gap:8px; background:#f0fdf4; border:1px solid #bbf7d0; padding:6px 14px; border-radius:8px; font-size:0.76rem; font-weight:800; color:#166534;">
                <i class="bi bi-shield-check" style="color:#16a34a; font-size:0.9rem;"></i>
                <span>Arsip Pelayanan: <?= htmlspecialchars($dokter['nama_dokter']) ?> &bull; <?= htmlspecialchars($dokter['nama_poli']) ?></span>
            </div>

            <!-- Tab Filter Periode -->
            <div class="tab-filter-group">
                <button type="button" class="tab-btn active" onclick="setPeriodeFilter('semua', this)">
                    Semua Periode (<?= $totalRiwayat ?>)
                </button>
                <button type="button" class="tab-btn" onclick="setPeriodeFilter('hari_ini', this)">
                    Hari Ini (<?= $hariIniCount ?>)
                </button>
                <button type="button" class="tab-btn" onclick="setPeriodeFilter('bulan_ini', this)">
                    Bulan Ini (<?= $bulanIniCount ?>)
                </button>
            </div>

            <span id="labelCounter" style="font-size:0.75rem;font-weight:700;color:#475569;background:#f1f5f9;border:1px solid #e2e8f0;padding:4px 10px;border-radius:6px;">
                Menampilkan <strong id="visibleCount" style="color:#16a34a;"><?= $totalRiwayat ?></strong> berkas
            </span>
        </div>

        <!-- Kolom Pencarian Klinis -->
        <div class="search-box-simrs">
            <i class="bi bi-search"></i>
            <input type="text" id="simrsSearch" placeholder="Cari No. RM (mis: RM-0005), Nama Pasien, NIK, Keluhan, Diagnosa..." autocomplete="off">
            <button type="button" class="search-clear-btn" id="btnClearSearch" title="Hapus filter">
                <i class="bi bi-x-circle-fill"></i>
            </button>
        </div>
    </div>

    <?php if (count($riwayats) === 0): ?>
    <div style="text-align:center;padding:64px 20px;color:#94a3b8;">
        <i class="bi bi-folder-x" style="font-size:3.5rem;display:block;margin-bottom:12px;color:#cbd5e1;"></i>
        <h4 style="font-size:1.05rem;font-weight:800;color:#334155;margin-bottom:4px;">Tidak Ada Berkas Rekam Medis</h4>
        <p style="font-size:0.8rem;color:#64748b;max-width:440px;margin:0 auto;">
            Belum ada rekam medis yang dicatat oleh Anda pada poliklinik tugas ini. Pasien yang selesai diperiksa akan otomatis tercatat di sini.
        </p>
    </div>
    <?php else: ?>

    <div style="overflow-x:auto;">
        <table class="simrs-table" id="tableSimrs">
            <thead>
                <tr>
                    <th style="width:45px;text-align:center;">No.</th>
                    <th style="width:260px;">Data Pasien &amp; No. Rekam Medis</th>
                    <th style="width:160px;">Tgl / Waktu Layanan</th>
                    <th style="width:210px;">Anamnesa (Keluhan Utama)</th>
                    <th style="width:220px;">Diagnosis Klinis</th>
                    <th>Terapi &amp; Resep Farmasi (R/)</th>
                    <th style="width:130px;text-align:center;">Berkas RME</th>
                </tr>
            </thead>
            <tbody id="simrsBody">
                <?php 
                foreach ($riwayats as $idx => $rm): 
                    $tglPeriksa = strtotime($rm['tanggal']);
                    $tglHanya = date('Y-m-d', $tglPeriksa);
                    $bulanHanya = date('Y-m', $tglPeriksa);
                    $umur = (!empty($rm['tanggal_lahir'])) ? date_diff(date_create($rm['tanggal_lahir']), date_create('today'))->y : null;
                    $gender = ($rm['jenis_kelamin'] === 'L') ? 'Laki-laki' : 'Perempuan';
                    $rmCode = 'RM-' . str_pad($rm['id_pasien'], 4, '0', STR_PAD_LEFT);
                    $obatList = $resepDetailMap[$rm['id_rm']] ?? [];

                    // Payload JSON untuk Modal Resume Medis
                    $sheetPayload = [
                        'id_rm'        => $rm['id_rm'],
                        'no_rm'        => $rmCode,
                        'nama_pasien'  => $rm['nama_pasien'],
                        'nik'          => $rm['nik'],
                        'gender'       => $gender,
                        'umur'         => $umur !== null ? $umur . ' Tahun' : '-',
                        'tgl_lahir'    => !empty($rm['tanggal_lahir']) ? date('d/m/Y', strtotime($rm['tanggal_lahir'])) : '-',
                        'alamat'       => $rm['alamat'] ?: 'Alamat tidak terdata.',
                        'tgl_layanan'  => date('d F Y', $tglPeriksa),
                        'jam_layanan'  => date('H:i', $tglPeriksa) . ' WIB',
                        'dokter_dpjp'  => $rm['nama_dokter_rm'] ?? $dokter['nama_dokter'],
                        'poli_layanan' => $rm['nama_poli_rm'] ?? ($dokter['nama_poli'] ?? 'Poliklinik Umum'),
                        'keluhan'      => $rm['keluhan'],
                        'diagnosis'    => $rm['diagnosis'],
                        'resep_teks'   => $rm['resep'],
                        'obat_list'    => $obatList
                    ];
                    $jsonPayload = htmlspecialchars(json_encode($sheetPayload), ENT_QUOTES, 'UTF-8');
                ?>
                <tr class="row-pasien"
                    data-tgl="<?= $tglHanya ?>"
                    data-bln="<?= $bulanHanya ?>"
                    data-search="<?= strtolower(htmlspecialchars($rm['nama_pasien'] . ' ' . $rmCode . ' ' . $rm['nik'] . ' ' . $rm['keluhan'] . ' ' . $rm['diagnosis'] . ' ' . $rm['resep'])) ?>">

                    <!-- Kolom No -->
                    <td style="text-align:center;font-family:monospace;font-weight:700;color:#94a3b8;">
                        <?= $idx + 1 ?>
                    </td>

                    <!-- Kolom Pasien & No RM (Gaya SIMRS) -->
                    <td>
                        <div style="display:flex;align-items:center;gap:7px;">
                            <span class="badge-rm"><?= $rmCode ?></span>
                            <span style="font-size:0.68rem;background:#ecfdf5;color:#15803d;font-weight:700;padding:1px 6px;border-radius:4px;border:1px solid #bbf7d0;">
                                RAWAT JALAN
                            </span>
                        </div>
                        <div class="pasien-name-text">
                            <?= htmlspecialchars($rm['nama_pasien']) ?>
                        </div>
                        <div class="pasien-meta-line">
                            <span class="badge-demografi">
                                <?= $rm['jenis_kelamin'] === 'L' ? '<i class="bi bi-gender-male text-blue-600"></i> Laki-laki' : '<i class="bi bi-gender-female text-pink-600"></i> Perempuan' ?>
                                <?= $umur !== null ? '&bull; ' . $umur . ' th' : '' ?>
                            </span>
                            <span style="font-family:monospace;font-size:0.7rem;color:#64748b;">
                                NIK: <?= htmlspecialchars($rm['nik']) ?>
                            </span>
                        </div>
                    </td>

                    <!-- Kolom Waktu Pelayanan -->
                    <td>
                        <div style="font-weight:700;color:#0f172a;display:flex;align-items:center;gap:5px;">
                            <i class="bi bi-calendar3" style="color:#16a34a;font-size:0.8rem;"></i>
                            <?= date('d M Y', $tglPeriksa) ?>
                        </div>
                        <div style="margin-top:3px;font-size:0.73rem;color:#475569;font-weight:600;">
                            <i class="bi bi-clock"></i> <?= date('H:i', $tglPeriksa) ?> WIB
                        </div>
                        <div style="margin-top:2px;font-size:0.7rem;color:#64748b;">
                            <?= htmlspecialchars($rm['nama_poli_rm'] ?? ($dokter['nama_poli'] ?? 'Poli Umum')) ?> &bull; <strong style="color:#16a34a;"><?= htmlspecialchars($rm['nama_dokter_rm'] ?? $dokter['nama_dokter']) ?></strong>
                        </div>
                    </td>

                    <!-- Kolom Anamnesa (Keluhan) -->
                    <td>
                        <div style="font-size:0.69rem;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:3px;">
                            Keluhan Utama:
                        </div>
                        <div class="clinical-quote">
                            <?= nl2br(htmlspecialchars($rm['keluhan'])) ?>
                        </div>
                    </td>

                    <!-- Kolom Diagnosis Klinis -->
                    <td>
                        <div style="font-size:0.69rem;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:3px;">
                            Diagnosis Medis:
                        </div>
                        <div class="clinical-diag-tag">
                            <i class="bi bi-heart-pulse-fill" style="color:#16a34a;margin-top:1px;flex-shrink:0;"></i>
                            <span><?= nl2br(htmlspecialchars($rm['diagnosis'])) ?></span>
                        </div>
                    </td>

                    <!-- Kolom Resep & Terapi Farmasi R/ -->
                    <td>
                        <div class="resep-rx-wrap">
                            <div style="font-size:0.69rem;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px;">
                                <span class="rx-symbol">R/</span> Terapi &amp; Resep Dokter:
                            </div>

                            <?php if (!empty($obatList)): ?>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:4px;">
                                    <?php foreach ($obatList as $ob): ?>
                                    <div class="obat-rx-item">
                                        <i class="bi bi-capsule"></i>
                                        <strong><?= htmlspecialchars($ob['nama_obat']) ?></strong>
                                        <span>(<?= $ob['jumlah'] ?> <?= htmlspecialchars($ob['satuan']) ?>)</span>
                                        <?php if (!empty($ob['dosis'])): ?>
                                            <span style="border-left:1px solid #fde68a;padding-left:4px;color:#b45309;">
                                                S. <?= htmlspecialchars($ob['dosis']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty(trim($rm['resep']))): ?>
                                <div class="resep-catatan-box">
                                    <i class="bi bi-info-circle-fill" style="color:#16a34a;margin-right:3px;"></i>
                                    <strong>Instruksi:</strong> <?= nl2br(htmlspecialchars($rm['resep'])) ?>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($obatList) && empty(trim($rm['resep']))): ?>
                                <span style="font-size:0.75rem;color:#94a3b8;font-style:italic;">Tidak ada terapi farmakologi</span>
                            <?php endif; ?>
                        </div>
                    </td>

                    <!-- Kolom Aksi / Berkas RME -->
                    <td style="text-align:center;">
                        <button type="button" class="btn-rme-action" onclick="openRmeSheet(this)" data-payload='<?= $jsonPayload ?>'>
                            <i class="bi bi-file-earmark-medical"></i> Berkas RME
                        </button>
                        <button type="button" class="btn-rme-print" onclick="printSingleRme(this)" data-payload='<?= $jsonPayload ?>'>
                            <i class="bi bi-printer"></i> Cetak Lembar
                        </button>
                    </td>

                </tr>
                <?php endforeach; ?>

                <!-- Baris Kosong Filter -->
                <tr id="simrsEmptyRow" style="display:none;">
                    <td colspan="7" style="text-align:center;padding:48px 20px;color:#94a3b8;">
                        <i class="bi bi-search" style="font-size:2rem;display:block;margin-bottom:8px;color:#cbd5e1;"></i>
                        <div style="font-weight:800;color:#475569;font-size:0.92rem;">Tidak Ditemukan Berkas Rekam Medis</div>
                        <div style="font-size:0.78rem;margin-top:2px;">Silakan sesuaikan kata kunci pencarian atau tab filter periode waktu Anda.</div>
                    </td>
                </tr>

            </tbody>
        </table>
    </div>

    <?php endif; ?>

</div>

<!-- ===== MODAL DOKUMEN RESMI RESUME REKAM MEDIS ELEKTRONIK (RME) STANDAR RS ===== -->
<div class="rme-modal-overlay" id="rmeModalOverlay" onclick="closeRmeModalOnBackdrop(event)">
    <div class="rme-modal-sheet" id="printableRecordSheet">

        <!-- Header Modal (Non-Printable) -->
        <div class="sheet-header no-print">
            <div style="display:flex;align-items:center;gap:12px;">
                <div style="width:38px;height:38px;border-radius:10px;background:rgba(223,159,26,0.18);border:1px solid rgba(223,159,26,0.45);display:flex;align-items:center;justify-content:center;color:#fbbf24;font-size:1.15rem;">
                    <i class="bi bi-file-earmark-medical-fill"></i>
                </div>
                <div>
                    <h3 style="font-size:0.95rem;font-weight:800;margin:0;color:#ffffff;">Berkas Resume Rekam Medis Elektronik (RME)</h3>
                    <div style="font-size:0.72rem;color:#a7f3d0;">Format Standar Ringkasan Pelayanan Medis Rawat Jalan (Discharge Summary)</div>
                </div>
            </div>
            <button type="button" onclick="closeRmeModal()" 
                style="background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.2);border-radius:8px;color:#e2e8f0;font-size:1.1rem;cursor:pointer;line-height:1;padding:6px 8px;"
                onmouseover="this.style.background='rgba(255,255,255,0.2)';this.style.color='#fff'" onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.color='#e2e8f0'">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <!-- Lembar Resume Medis (Printable Sheet) -->
        <div class="sheet-body">
            <img src="../assets/img/logo_puskesmas.svg" alt="" class="rme-watermark">
            <div class="sheet-body-inner">

            <!-- KOP SURAT RESMI RUMAH SAKIT / PUSKESMAS -->
            <div class="kop-hospital">
                <div class="kop-brand-left">
                    <img src="../assets/img/logo_puskesmas.svg" alt="Logo Fasyankes" class="kop-logo">
                    <div class="kop-text-wrap">
                        <div class="kop-instansi">Pemerintah Kota Makassar &bull; Dinas Kesehatan</div>
                        <div class="kop-rs-name">UPTD PUSKESMAS MAKASSAR</div>
                        <div class="kop-sub">
                            Jl. Veteran Selatan No. 128, Kota Makassar &bull; Telp. (0411) 852 999<br>
                            Email: info@puskesmas-makassar.go.id &bull; <strong>Terakreditasi Paripurna Kemenkes RI</strong>
                        </div>
                    </div>
                </div>
                <div class="kop-doc-ctrl">
                    <div class="kop-doc-ctrl-head">
                        <span>Formulir Rekam Medis</span>
                        <span style="color:#fbbf24;">RM-RJ-01</span>
                    </div>
                    <div class="kop-doc-ctrl-row">
                        <span>No. Rekam Medis</span>
                        <span id="kopRmCode" style="font-family:monospace;color:#063b2c;">-</span>
                    </div>
                    <div class="kop-doc-ctrl-row">
                        <span>Tgl. Lahir</span>
                        <span id="kopTglLahir">-</span>
                    </div>
                    <div class="kop-doc-ctrl-row">
                        <span>Klasifikasi</span>
                        <span>RAHASIA MEDIS</span>
                    </div>
                </div>
            </div>

            <!-- JUDUL FORMULIR -->
            <div class="rme-title-banner">
                <h4 style="font-size:0.96rem;font-weight:900;text-transform:uppercase;color:#063b2c;letter-spacing:.04em;margin:0;">
                    RINGKASAN PELAYANAN RAWAT JALAN (RESUME MEDIS)
                </h4>
                <div style="font-size:0.74rem;color:#334155;font-family:monospace;font-weight:700;margin-top:2px;">
                    NOMOR DOKUMEN: RME/<span id="docNoRm">0000</span>/<span id="docYear"><?= date('Y') ?></span>
                </div>
            </div>

            <!-- TABEL 1: IDENTITAS PASIEN -->
            <table class="emr-form-table">
                <tr>
                    <th colspan="4" class="emr-sec-title">I. IDENTITAS PASIEN</th>
                </tr>
                <tr>
                    <td style="width:20%;font-weight:700;">No. Rekam Medis (RM)</td>
                    <td style="width:30%;font-family:monospace;font-weight:800;color:#15803d;" id="docRmCode">-</td>
                    <td style="width:20%;font-weight:700;">NIK Pasien</td>
                    <td style="width:30%;font-family:monospace;" id="docNik">-</td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Nama Lengkap Pasien</td>
                    <td style="font-weight:800;text-transform:uppercase;" id="docNamaPasien">-</td>
                    <td style="font-weight:700;">Jenis Kelamin / Usia</td>
                    <td id="docGenderUmur">-</td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Tanggal Lahir</td>
                    <td id="docTglLahir">-</td>
                    <td style="font-weight:700;">Status Penjamin</td>
                    <td><span style="font-weight:700;color:#15803d;">BPJS KESEHATAN / UMUM</span></td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Alamat Domisili</td>
                    <td colspan="3" id="docAlamat">-</td>
                </tr>
            </table>

            <!-- TABEL 2: KUNJUNGAN & DPJP -->
            <table class="emr-form-table">
                <tr>
                    <th colspan="4" class="emr-sec-title">II. PELAYANAN &amp; DOKTER PENANGGUNG JAWAB (DPJP)</th>
                </tr>
                <tr>
                    <td style="width:20%;font-weight:700;">Tanggal Pelayanan</td>
                    <td style="width:30%;font-weight:700;" id="docTglPelayanan">-</td>
                    <td style="width:20%;font-weight:700;">Waktu / Jam Kunjungan</td>
                    <td style="width:30%;" id="docJamPelayanan">-</td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Poliklinik Tujuan</td>
                    <td style="font-weight:700;color:#16a34a;" id="docPoli">-</td>
                    <td style="font-weight:700;">Dokter DPJP</td>
                    <td style="font-weight:800;color:#0f172a;" id="docDpjp">-</td>
                </tr>
            </table>

            <!-- TABEL 3: HASIL PEMERIKSAAN MEDIS -->
            <table class="emr-form-table">
                <tr>
                    <th colspan="2" class="emr-sec-title">III. HASIL PEMERIKSAAN, ANAMNESA &amp; DIAGNOSIS</th>
                </tr>
                <tr>
                    <td style="width:30%;font-weight:700;">Anamnesa (Keluhan Utama)</td>
                    <td style="white-space:pre-wrap;line-height:1.5;" id="docKeluhan">-</td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Hasil Diagnosis Medis (ICD-10)</td>
                    <td style="white-space:pre-wrap;font-weight:800;color:#15803d;" id="docDiagnosis">-</td>
                </tr>
            </table>

            <!-- TABEL 4: TERAPI & RESEP FARMASI -->
            <table class="emr-form-table">
                <tr>
                    <th colspan="2" class="emr-sec-title">IV. TERAPI FARMAKA (RESEP DOKTER) &amp; TINDAK LANJUT</th>
                </tr>
                <tr>
                    <td style="width:30%;font-weight:700;">Rencana Terapi / Resep (R/)</td>
                    <td>
                        <div id="docObatList" style="margin-bottom:6px;"></div>
                        <div id="docResepTeks" style="font-size:0.78rem;color:#334155;white-space:pre-wrap;">-</div>
                    </td>
                </tr>
                <tr>
                    <td style="font-weight:700;">Instruksi / Edukasi Pasien</td>
                    <td style="font-size:0.78rem;color:#475569;">
                        Pasien dianjurkan mematuhi aturan minum obat, menjaga pola istirahat, dan kontrol kembali bila keluhan berlanjut.
                    </td>
                </tr>
            </table>

            <!-- TANDA TANGAN & PENGESAHAN DOKTER DPJP -->
            <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-top:22px;padding-top:12px;border-top:1px solid #cbd5e1;">
                <div style="font-size:0.68rem;color:#64748b;max-width:260px;line-height:1.45;">
                    <strong style="color:#063b2c;">Catatan Kerahasiaan Medis:</strong><br>
                    Dokumen ini diterbitkan secara elektronik oleh SIMPUS UPTD Puskesmas Makassar dan sah tanpa tanda tangan basah.
                </div>
                <div style="width:250px;text-align:center;">
                    <div style="font-size:0.75rem;color:#475569;" id="docTtdTanggal">Makassar, <?= date('d F Y') ?></div>
                    <div style="font-size:0.75rem;font-weight:700;color:#0f172a;margin-top:2px;">Dokter Penanggung Jawab Pelayanan (DPJP)</div>
                    
                    <!-- Stempel / QR Tanda Tangan Digital RME -->
                    <div style="margin:10px auto;width:86px;height:86px;border:1.5px dashed #063b2c;border-radius:8px;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#063b2c;background:#f0fdf4;">
                        <i class="bi bi-qr-code" style="font-size:2.3rem;"></i>
                        <span style="font-size:0.55rem;font-weight:800;letter-spacing:.06em;margin-top:2px;color:#065f46;">VERIFIKASI RME</span>
                    </div>

                    <div style="font-size:0.86rem;font-weight:900;color:#0f172a;text-decoration:underline;" id="docTtdNama">
                        <?= htmlspecialchars($dokter['nama_dokter']) ?>
                    </div>
                    <div style="font-size:0.68rem;color:#64748b;">SIP: Terdaftar di Sistem Informasi Manajemen Puskesmas</div>
                </div>
            </div>

            </div><!-- /.sheet-body-inner -->
        </div>

        <!-- Footer Modal (Non-Printable) -->
        <div class="sheet-footer no-print">
            <button type="button" onclick="window.print()"
                style="display:inline-flex;align-items:center;gap:7px;background:linear-gradient(135deg,#063b2c 0%,#0a4d3a 100%);color:#fff;border:1px solid rgba(223,159,26,0.45);padding:9px 20px;border-radius:8px;font-size:0.82rem;font-weight:700;cursor:pointer;box-shadow:0 4px 12px rgba(6,59,44,0.22);">
                <i class="bi bi-printer-fill" style="color:#fbbf24;"></i> Cetak Lembar Resume (A4)
            </button>
            <button type="button" onclick="closeRmeModal()"
                style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;padding:9px 18px;border-radius:8px;font-size:0.82rem;font-weight:700;cursor:pointer;">
                Tutup Berkas
            </button>
        </div>

    </div>
</div>

<!-- ===== SCRIPT INTERAKTIF LOGIKA SIMRS ===== -->
<script>
// Filter & Pencarian SIMRS
const searchInput = document.getElementById('simrsSearch');
const btnClearSearch = document.getElementById('btnClearSearch');
const tableRows = document.querySelectorAll('#simrsBody tr.row-pasien');
const emptyRow = document.getElementById('simrsEmptyRow');
const visibleCountEl = document.getElementById('visibleCount');

let currentTab = 'semua';
const TODAY_STR = '<?= $todayDate ?>';
const MONTH_STR = '<?= $currentMonth ?>';

function setPeriodeFilter(tab, btn) {
    currentTab = tab;
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    applyFilters();
}

function applyFilters() {
    const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    let visible = 0;

    tableRows.forEach(row => {
        const rowSearch = row.getAttribute('data-search') || '';
        const rowTgl = row.getAttribute('data-tgl') || '';
        const rowBln = row.getAttribute('data-bln') || '';

        let matchTab = true;
        if (currentTab === 'hari_ini') {
            matchTab = (rowTgl === TODAY_STR);
        } else if (currentTab === 'bulan_ini') {
            matchTab = (rowBln === MONTH_STR);
        }

        const matchQuery = (query === '' || rowSearch.includes(query));

        if (matchTab && matchQuery) {
            row.style.display = '';
            visible++;
        } else {
            row.style.display = 'none';
        }
    });

    if (visibleCountEl) visibleCountEl.textContent = visible;

    if (emptyRow) {
        emptyRow.style.display = (visible === 0 && tableRows.length > 0) ? '' : 'none';
    }
}

if (searchInput) {
    searchInput.addEventListener('input', function() {
        if (this.value.trim().length > 0) {
            btnClearSearch.style.display = 'block';
        } else {
            btnClearSearch.style.display = 'none';
        }
        applyFilters();
    });

    btnClearSearch.addEventListener('click', function() {
        searchInput.value = '';
        btnClearSearch.style.display = 'none';
        applyFilters();
        searchInput.focus();
    });
}

// Modal Lembar Resume RME
const modalOverlay = document.getElementById('rmeModalOverlay');

function openRmeSheet(btn) {
    try {
        const raw = btn.getAttribute('data-payload');
        const data = JSON.parse(raw);
        populateSheet(data);
        modalOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    } catch (e) {
        console.error('Gagal membuka lembar RME:', e);
    }
}

function printSingleRme(btn) {
    openRmeSheet(btn);
    setTimeout(() => {
        window.print();
    }, 250);
}

function populateSheet(data) {
    document.getElementById('docNoRm').textContent = data.no_rm ? data.no_rm.replace('RM-', '') : '0000';
    document.getElementById('docRmCode').textContent = data.no_rm || '-';
    document.getElementById('kopRmCode').textContent = data.no_rm || '-';
    document.getElementById('docNik').textContent = data.nik || '-';
    document.getElementById('docNamaPasien').textContent = data.nama_pasien || '-';
    document.getElementById('docGenderUmur').textContent = (data.gender || '-') + (data.umur ? ' / ' + data.umur : '');
    document.getElementById('docTglLahir').textContent = data.tgl_lahir || '-';
    document.getElementById('kopTglLahir').textContent = data.tgl_lahir || '-';
    document.getElementById('docAlamat').textContent = data.alamat || 'Tidak ada keterangan alamat.';
    
    document.getElementById('docTglPelayanan').textContent = data.tgl_layanan || '-';
    document.getElementById('docJamPelayanan').textContent = data.jam_layanan || '-';
    document.getElementById('docPoli').textContent = data.poli_layanan || 'Poli Umum';
    document.getElementById('docDpjp').textContent = data.dokter_dpjp || '-';
    
    document.getElementById('docKeluhan').textContent = data.keluhan || '-';
    document.getElementById('docDiagnosis').textContent = data.diagnosis || '-';
    
    // Render Obat
    const obatWrap = document.getElementById('docObatList');
    obatWrap.innerHTML = '';
    if (data.obat_list && data.obat_list.length > 0) {
        data.obat_list.forEach((ob, i) => {
            const row = document.createElement('div');
            row.style.cssText = 'padding:3px 0;font-weight:700;color:#0f172a;';
            row.innerHTML = `<span style="font-family:serif;font-style:italic;color:#16a34a;font-weight:900;">R/</span> ${i+1}. ${escapeHtml(ob.nama_obat)} No. ${ob.jumlah} ${escapeHtml(ob.satuan)} &mdash; <span style="color:#b45309;font-weight:600;">S. ${ob.dosis ? escapeHtml(ob.dosis) : 'Sesuai Petunjuk Dokter'}</span>`;
            obatWrap.appendChild(row);
        });
    }

    const resepTeksEl = document.getElementById('docResepTeks');
    if (data.resep_teks && data.resep_teks.trim().length > 0) {
        resepTeksEl.textContent = 'Catatan Farmakologis: ' + data.resep_teks;
        resepTeksEl.style.display = 'block';
    } else {
        if (!data.obat_list || data.obat_list.length === 0) {
            resepTeksEl.textContent = 'Tidak ada catatan resep obat khusus.';
            resepTeksEl.style.display = 'block';
        } else {
            resepTeksEl.style.display = 'none';
        }
    }

    document.getElementById('docTtdTanggal').textContent = 'Makassar, ' + (data.tgl_layanan || '<?= date("d F Y") ?>');
    document.getElementById('docTtdNama').textContent = data.dokter_dpjp || '<?= htmlspecialchars($dokter["nama_dokter"]) ?>';
}

function closeRmeModal() {
    modalOverlay.classList.remove('active');
    document.body.style.overflow = '';
}

function closeRmeModalOnBackdrop(e) {
    if (e.target === modalOverlay) {
        closeRmeModal();
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && modalOverlay.classList.contains('active')) {
        closeRmeModal();
    }
});

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/[&<>"']/g, function(m) {
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[m];
    });
}
</script>

<?php include '../includes/dokter_footer.php'; ?>
