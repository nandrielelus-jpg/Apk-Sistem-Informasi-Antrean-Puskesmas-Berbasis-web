<?php
require_once __DIR__ . '/../config/koneksi.php';
include __DIR__ . '/../includes/apoteker_header.php';

// ══════════════════════════════════════════════════════════
// 1. DATA REALTIME STATUS ALUR OBAT DARI DATABASE
// ══════════════════════════════════════════════════════════
$cntMenunggu  = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();
$cntDiproses  = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Diproses'")->fetchColumn();
$cntDiberikanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Diberikan' AND DATE(created_at) = CURDATE()")->fetchColumn();
$cntTotalDiberikan   = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Diberikan'")->fetchColumn();

// Total obat & stok menipis
$cntTotalObat = (int)$pdo->query("SELECT COUNT(*) FROM obat")->fetchColumn();
$cntStokAman  = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok > 10")->fetchColumn();
$cntStokKritis = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();

// 10 Resep Terkini yang Melintasi Flow
$stmtFlow = $pdo->query("
    SELECT 
        dr.id_resep, dr.id_rm, dr.jumlah, dr.dosis, dr.status, dr.created_at,
        o.nama_obat, o.satuan, o.stok, o.kategori,
        p.nama AS nama_pasien, p.nik, p.id_pasien,
        rm.diagnosis, rm.keluhan,
        d.nama_dokter, pol.nama_poli
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    JOIN rekam_medis rm ON dr.id_rm = rm.id_rm
    JOIN pasien p ON rm.id_pasien = p.id_pasien
    JOIN dokter d ON rm.id_dokter = d.id_dokter
    LEFT JOIN poli pol ON d.id_poli = pol.id_poli
    ORDER BY dr.created_at DESC
    LIMIT 10
");
$recentFlow = $stmtFlow->fetchAll(PDO::FETCH_ASSOC);
?>

<style>
/* ══════════════════════════════════════════════════════════
   FLOW OBAT EXECUTIVE PRESENTATION STYLES
   ══════════════════════════════════════════════════════════ */
.flow-hero {
    background: linear-gradient(135deg, #064e3b 0%, #043829 60%, #022419 100%);
    border-radius: 24px;
    padding: 30px 34px;
    color: #ffffff;
    box-shadow: 0 10px 30px -6px rgba(6, 78, 59, 0.35);
    margin-bottom: 28px;
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.12);
}
.flow-hero::after {
    content: '';
    position: absolute;
    right: -40px; top: -40px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.25) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.badge-sop {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.22);
    padding: 4px 14px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 800;
    color: #a7f3d0;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    margin-bottom: 8px;
}

/* 5 Phase Stepper Grid */
.stepper-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 16px;
    margin-bottom: 28px;
}
@media (max-width: 1024px) {
    .stepper-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .stepper-grid { grid-template-columns: 1fr; }
}

.step-card {
    background: #ffffff;
    border-radius: 20px;
    padding: 22px 20px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    cursor: pointer;
}
.step-card:hover {
    transform: translateY(-4px);
    border-color: #a7f3d0;
    box-shadow: 0 12px 28px -6px rgba(6, 78, 59, 0.12);
}
.step-card.active-step {
    border-color: #059669;
    background: #f0fdf4;
    box-shadow: 0 0 0 2px #10b981;
}

.step-number {
    width: 32px; height: 32px;
    border-radius: 10px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #064e3b;
    font-weight: 900;
    font-size: 0.85rem;
    display: flex; align-items: center; justify-content: center;
    margin-bottom: 12px;
}
.step-card.active-step .step-number {
    background: #059669;
    color: #ffffff;
    border-color: #047857;
}

.step-title {
    font-size: 0.95rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.25;
    margin-bottom: 6px;
}
.step-actor {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.7rem;
    font-weight: 800;
    color: #047857;
    background: #d1fae5;
    padding: 2px 8px;
    border-radius: 6px;
    margin-bottom: 10px;
    width: fit-content;
}
.step-desc {
    font-size: 0.76rem;
    color: #475569;
    line-height: 1.45;
}

/* White Box Card Container */
.dash-white-card {
    background: #ffffff;
    border-radius: 20px;
    padding: 24px 26px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.02);
    margin-bottom: 24px;
}
.dash-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 18px;
    gap: 12px;
}
.dash-card-title {
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 9px;
    letter-spacing: -0.2px;
}

/* Status Pill Flow */
.pill-flow-menunggu {
    background: #fef3c7;
    color: #b45309;
    border: 1px solid #fde68a;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.pill-flow-proses {
    background: #e0f2fe;
    color: #0369a1;
    border: 1px solid #bae6fd;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.pill-flow-selesai {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

/* 5 Benar Checklist Grid */
.lima-benar-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
    margin-top: 14px;
}
@media (max-width: 900px) {
    .lima-benar-grid { grid-template-columns: repeat(2, 1fr); }
}
.benar-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 14px 16px;
    transition: all 0.2s;
}
.benar-card:hover {
    background: #f0fdf4;
    border-color: #86efac;
    transform: translateY(-2px);
}
.benar-title {
    font-weight: 900;
    font-size: 0.85rem;
    color: #064e3b;
    display: flex;
    align-items: center;
    gap: 6px;
}
.benar-desc {
    font-size: 0.72rem;
    color: #64748b;
    margin-top: 4px;
    line-height: 1.35;
}

/* Swimlane Diagram */
.swimlane-container {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 24px;
    overflow-x: auto;
}
.swimlane-row {
    display: flex;
    align-items: stretch;
    gap: 14px;
    min-width: 860px;
}
.swimlane-lane {
    flex: 1;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    padding: 16px;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
}
.lane-header {
    font-weight: 900;
    font-size: 0.82rem;
    padding-bottom: 8px;
    border-bottom: 2px solid;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.lane-node {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 0.74rem;
    color: #1e293b;
    margin-bottom: 8px;
    line-height: 1.35;
}
.lane-node strong {
    color: #0f172a;
    display: block;
    font-size: 0.78rem;
    margin-bottom: 2px;
}
.lane-arrow {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #059669;
    font-size: 1.2rem;
    padding: 4px 0;
}
</style>

<div class="p-6 max-w-7xl mx-auto">

    <!-- ══════════════════════════════════════════════════════
         1. HERO HEADER: ALUR & SIKLUS PELAYANAN OBAT (FLOW OBAT)
         ══════════════════════════════════════════════════════ -->
    <div class="flow-hero hero-forest-banner">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 relative z-10">
            <div class="max-w-3xl">
                <div class="hero-badge-tag">
                    <i class="bi bi-shield-check" style="color:#df9f1a;"></i>
                    <span>STANDAR PELAYANAN KEFARMASIAN PUSKESMAS &bull; PERMENKES RI NO. 74/2016</span>
                </div>
                <h1 class="hero-title-text text-2xl md:text-3xl font-black tracking-tight leading-tight">
                    Siklus &amp; Alur Pelayanan Obat Terpadu (<span style="color:#df9f1a;">Flow Obat</span>)
                </h1>
                <p class="hero-desc-text text-xs md:text-sm text-emerald-100/90 mt-2 leading-relaxed">
                    Sistem kendali obat terintegrasi dari hulu ke hilir: peresepan digital oleh dokter (CPOE), telaah administratif-farmasetis-klinis oleh apoteker, peracikan obat, verifikasi 5 benar, penyerahan obat disertai KIE, hingga rekonsiliasi pemotongan stok otomatis di database.
                </p>
                <div class="flex items-center gap-4 mt-4 text-xs font-bold text-emerald-200 flex-wrap">
                    <span class="flex items-center gap-1.5"><i class="bi bi-clock-history" style="color:#df9f1a;"></i> Realtime Sync</span>
                    <span>&bull;</span>
                    <span class="flex items-center gap-1.5"><i class="bi bi-database-check" style="color:#df9f1a;"></i> Auto Stock Deduction (FIFO)</span>
                    <span>&bull;</span>
                    <span class="flex items-center gap-1.5"><i class="bi bi-check-all" style="color:#df9f1a;"></i> 100% Validasi 5 Benar</span>
                </div>
            </div>

            <!-- Quick Action Buttons -->
            <div class="flex flex-col sm:flex-row md:flex-col gap-2.5 flex-shrink-0">
                <a href="index.php" class="btn-gold-action">
                    <i class="bi bi-clipboard2-pulse-fill"></i>
                    <span>Buka Antrean Resep</span>
                </a>
                <a href="stok.php" class="btn-outline-glass">
                    <i class="bi bi-boxes" style="color:#df9f1a;"></i>
                    <span>Cek Inventaris Obat</span>
                </a>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         2. KPI METRICS REALTIME FLOW RESEP HARI INI
         ══════════════════════════════════════════════════════ -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-7">
        <!-- 1. Menunggu Telaah -->
        <div class="stat-card bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-600 block">1. Menunggu Telaah</span>
                <div class="text-2xl font-black text-slate-900 mt-1"><?= $cntMenunggu ?> Resep</div>
                <span class="text-[11px] text-slate-400 font-medium">Antrean baru masuk</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center text-xl font-black">
                <i class="bi bi-hourglass-top"></i>
            </div>
        </div>

        <!-- 2. Sedang Diracik -->
        <div class="stat-card bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-blue-600 block">2. Sedang Diracik</span>
                <div class="text-2xl font-black text-slate-900 mt-1"><?= $cntDiproses ?> Resep</div>
                <span class="text-[11px] text-slate-400 font-medium">Dalam penyiapan etiket</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 border border-blue-200 flex items-center justify-center text-xl font-black">
                <i class="bi bi-capsule-pill animate-pulse"></i>
            </div>
        </div>

        <!-- 3. Diserahkan Hari Ini -->
        <div class="stat-card bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-600 block">3. Diserahkan Hari Ini</span>
                <div class="text-2xl font-black text-slate-900 mt-1"><?= $cntDiberikanHariIni ?> Resep</div>
                <span class="text-[11px] text-slate-400 font-medium">Selesai &amp; potong stok</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center text-xl font-black">
                <i class="bi bi-check-circle-fill"></i>
            </div>
        </div>

        <!-- 4. Kesiapan Stok Obat -->
        <div class="stat-card bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-teal-600 block">4. Total Formularium</span>
                <div class="text-2xl font-black text-slate-900 mt-1"><?= $cntTotalObat ?> Obat</div>
                <span class="text-[11px] <?= $cntStokKritis > 0 ? 'text-rose-600 font-bold' : 'text-emerald-600' ?>">
                    <?= $cntStokKritis > 0 ? "$cntStokKritis obat stok menipis" : "Semua stok obat aman" ?>
                </span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-600 border border-teal-200 flex items-center justify-center text-xl font-black">
                <i class="bi bi-boxes"></i>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         3. STEPPER 5 FASE FLOW OBAT (INTERAKTIF)
         ══════════════════════════════════════════════════════ -->
    <div class="dash-white-card">
        <div class="dash-card-header">
            <div>
                <h3 class="dash-card-title">
                    <i class="bi bi-diagram-3-fill text-emerald-700"></i>
                    <span>5 Tahapan Siklus Pelayanan Obat (Permenkes 74/2016)</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Klik salah satu tahap untuk melihat deskripsi klinis, audit data, dan aksi sistem</p>
            </div>
            <span class="text-xs font-bold text-emerald-800 bg-emerald-50 px-3 py-1 rounded-lg border border-emerald-200">
                Alur Berjalan Tertib &amp; Teruji
            </span>
        </div>

        <div class="stepper-grid">
            <!-- Step 1 -->
            <div class="step-card active-step" onclick="selectStep(1, this)">
                <div>
                    <div class="step-number">1</div>
                    <div class="step-actor"><i class="bi bi-person-badge"></i> Dokter Poli</div>
                    <h4 class="step-title">Peresepan Digital (e-Prescribing)</h4>
                </div>
                <p class="step-desc">
                    Dokter memilih obat dari formularium puskesmas, menentukan dosis (signa), jumlah obat, dan diagnosa ICD-10. Resep langsung terkirim realtime ke loket farmasi.
                </p>
            </div>

            <!-- Step 2 -->
            <div class="step-card" onclick="selectStep(2, this)">
                <div>
                    <div class="step-number">2</div>
                    <div class="step-actor"><i class="bi bi-clipboard2-check"></i> Apoteker</div>
                    <h4 class="step-title">Telaah Resep (Screening)</h4>
                </div>
                <p class="step-desc">
                    Skrining administratif (identitas pasien), farmasetik (bentuk sediaan, dosis), dan klinis (duplikasi, kontraindikasi, alergi). Status resep: <strong>Menunggu</strong>.
                </p>
            </div>

            <!-- Step 3 -->
            <div class="step-card" onclick="selectStep(3, this)">
                <div>
                    <div class="step-number">3</div>
                    <div class="step-actor"><i class="bi bi-capsule"></i> Petugas Farmasi</div>
                    <h4 class="step-title">Peracikan &amp; Etiket Obat</h4>
                </div>
                <p class="step-desc">
                    Apoteker menekan <em>"Mulai Racik"</em>. Status resep berubah menjadi <strong>Diproses</strong>. Pengambilan obat sistem FIFO/FEFO, peracikan puyer/kapsul, dan cetak stiker etiket.
                </p>
            </div>

            <!-- Step 4 -->
            <div class="step-card" onclick="selectStep(4, this)">
                <div>
                    <div class="step-number">4</div>
                    <div class="step-actor"><i class="bi bi-shield-check"></i> Quality Control</div>
                    <h4 class="step-title">Kendali Mutu 5 Benar</h4>
                </div>
                <p class="step-desc">
                    Verifikasi double-check sebelum obat keluar loket: Benar Pasien, Benar Obat, Benar Dosis, Benar Cara Pemberian, dan Benar Waktu Minum.
                </p>
            </div>

            <!-- Step 5 -->
            <div class="step-card" onclick="selectStep(5, this)">
                <div>
                    <div class="step-number">5</div>
                    <div class="step-actor"><i class="bi bi-box2-heart"></i> Apoteker &amp; Pasien</div>
                    <h4 class="step-title">Penyerahan &amp; Potong Stok</h4>
                </div>
                <p class="step-desc">
                    Pemanggilan suara TTS ke loket 3 apotek. Penyerahan obat disertai edukasi KIE. Status menjadi <strong>Diberikan</strong> dan <strong>stok otomatis terpotong di DB</strong>.
                </p>
            </div>
        </div>

        <!-- Detail Box Interaktif untuk Tahapan yang Dipilih -->
        <div id="stepDetailBox" class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs">
            <!-- Diisi secara dinamis oleh JavaScript -->
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         4. PRINSIP 5 BENAR KESELAMATAN PASIEN KEFARMASIAN
         ══════════════════════════════════════════════════════ -->
    <div class="dash-white-card">
        <div class="dash-card-header">
            <div>
                <h3 class="dash-card-title">
                    <i class="bi bi-patch-check-fill text-emerald-700"></i>
                    <span>Prinsip 5 Benar Pemberian Obat (Patient Safety Standard)</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">SOP verifikasi keselamatan pasien sebelum obat diserahkan di loket farmasi</p>
            </div>
            <span class="text-xs font-mono font-bold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-md">
                SOP-FARMASI-05B
            </span>
        </div>

        <div class="lima-benar-grid">
            <div class="benar-card">
                <div class="benar-title"><i class="bi bi-check2-circle text-emerald-600 text-lg"></i> 1. Benar Pasien</div>
                <p class="benar-desc">Kesesuaian nama lengkap, tanggal lahir/usia, NIK, dan Nomor Rekam Medis pasien di resep &amp; etiket.</p>
            </div>
            <div class="benar-card">
                <div class="benar-title"><i class="bi bi-check2-circle text-emerald-600 text-lg"></i> 2. Benar Obat</div>
                <p class="benar-desc">Mencocokkan nama generik/paten, kekuatan sediaan, dan bentuk obat (tablet, sirup, salep) sesuai resep DPJP.</p>
            </div>
            <div class="benar-card">
                <div class="benar-title"><i class="bi bi-check2-circle text-emerald-600 text-lg"></i> 3. Benar Dosis</div>
                <p class="benar-desc">Memastikan dosis aman untuk berat badan, umur, dan kondisi klinis pasien (misal: 500mg, 3x1 hari).</p>
            </div>
            <div class="benar-card">
                <div class="benar-title"><i class="bi bi-check2-circle text-emerald-600 text-lg"></i> 4. Benar Rute / Cara</div>
                <p class="benar-desc">Rute pemberian obat: Oral (diminum), Topikal (oles kulit), Tetes (mata/telinga), atau Rektal.</p>
            </div>
            <div class="benar-card">
                <div class="benar-title"><i class="bi bi-check2-circle text-emerald-600 text-lg"></i> 5. Benar Waktu</div>
                <p class="benar-desc">Waktu konsumsi: Sebelum makan (ac), sesudah makan (dc), saat makan, pagi hari, atau malam sebelum tidur.</p>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         5. SWIMLANE DIAGRAM: ALIRAN FISIK & DATA OBAT
         ══════════════════════════════════════════════════════ -->
    <div class="dash-white-card">
        <div class="dash-card-header">
            <div>
                <h3 class="dash-card-title">
                    <i class="bi bi-arrow-left-right text-emerald-700"></i>
                    <span>Diagram Swimlane Aliran Data &amp; Fisik Obat</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Visualisasi interaksi antar-aktor dari poliklinik hingga loket penyerahan farmasi</p>
            </div>
            <button type="button" onclick="window.print()" class="text-xs font-bold text-slate-600 hover:text-emerald-700 bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
                <i class="bi bi-printer"></i> Cetak Diagram Alur
            </button>
        </div>

        <div class="swimlane-container">
            <div class="swimlane-row">
                <!-- Lane 1: Pasien -->
                <div class="swimlane-lane" style="border-top: 3.5px solid #0284c7;">
                    <div class="lane-header text-blue-700" style="border-color: #bae6fd;">
                        <i class="bi bi-person-fill"></i>
                        <span>1. Pasien</span>
                    </div>
                    <div class="lane-node">
                        <strong>Keluhan Medis</strong>
                        Menyampaikan keluhan penyakit kepada dokter di ruang periksa.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node">
                        <strong>Ruang Tunggu Apotek</strong>
                        Menunggu panggilan di ruang tunggu loket 3 farmasi.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node" style="background:#ecfdf5; border-color:#86efac;">
                        <strong>Terima Obat &amp; KIE</strong>
                        Menerima obat beretiket dan edukasi cara minum dari apoteker.
                    </div>
                </div>

                <!-- Lane 2: Dokter Poli -->
                <div class="swimlane-lane" style="border-top: 3.5px solid #8b5cf6;">
                    <div class="lane-header text-purple-700" style="border-color: #ddd6fe;">
                        <i class="bi bi-heart-pulse-fill"></i>
                        <span>2. Dokter Poliklinik</span>
                    </div>
                    <div class="lane-node">
                        <strong>Pemeriksaan Fisik</strong>
                        Menegakkan diagnosis ICD-10 berdasarkan anamnesis &amp; fisik.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node" style="background:#f5f3ff; border-color:#c4b5fd;">
                        <strong>Input e-Resep (CPOE)</strong>
                        Pilih obat formularium, tentukan jumlah &amp; signa aturan minum.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-right"></i></div>
                    <div class="lane-node">
                        <strong>Terbitkan Resep</strong>
                        Data tersimpan ke tabel <code>detail_resep</code> (Status: Menunggu).
                    </div>
                </div>

                <!-- Lane 3: Apoteker / Farmasi -->
                <div class="swimlane-lane" style="border-top: 3.5px solid #059669;">
                    <div class="lane-header text-emerald-800" style="border-color: #a7f3d0;">
                        <i class="bi bi-capsule-pill"></i>
                        <span>3. Petugas Apotik</span>
                    </div>
                    <div class="lane-node">
                        <strong>Telaah Resep Masuk</strong>
                        Cek kelengkapan administratif, dosis &amp; interaksi obat.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node" style="background:#fef3c7; border-color:#fde68a;">
                        <strong>Klik "Mulai Racik"</strong>
                        Status update &rarr; <code>Diproses</code>. Ambil obat rak &amp; cetak etiket.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node">
                        <strong>Panggil Pasien (Audio TTS)</strong>
                        Suara panggilan speaker memanggil nomor antrean ke Loket 3.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node" style="background:#ecfdf5; border-color:#86efac;">
                        <strong>Klik "Serahkan Obat"</strong>
                        Status update &rarr; <code>Diberikan</code>. Penyerahan fisik obat.
                    </div>
                </div>

                <!-- Lane 4: Database & Sistem Inventaris -->
                <div class="swimlane-lane" style="border-top: 3.5px solid #d97706;">
                    <div class="lane-header text-amber-800" style="border-color: #fde68a;">
                        <i class="bi bi-database-fill-gear"></i>
                        <span>4. Server &amp; Database</span>
                    </div>
                    <div class="lane-node">
                        <strong>INSERT detail_resep</strong>
                        Record obat tersimpan dengan status awal <code>Menunggu</code>.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node">
                        <strong>Realtime Notification</strong>
                        Websocket/Polling memperbarui dashboard farmasi &amp; pasien.
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node" style="background:#f0fdf4; border-color:#86efac;">
                        <strong>Pemotongan Stok Otomatis</strong>
                        <code>UPDATE obat SET stok = stok - ?</code> secara transaksional (ACID).
                    </div>
                    <div class="lane-arrow"><i class="bi bi-arrow-down"></i></div>
                    <div class="lane-node">
                        <strong>Kartu Stok &amp; Laporan LPLPO</strong>
                        Pencatatan mutasi pengeluaran obat untuk audit Dinkes.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         6. TABEL AUDIT TRAIL 10 RESEP TERKINI (LIVE DATABASE)
         ══════════════════════════════════════════════════════ -->
    <div class="dash-white-card">
        <div class="dash-card-header">
            <div>
                <h3 class="dash-card-title">
                    <i class="bi bi-activity text-emerald-700"></i>
                    <span>Audit Trail Pelacakan Resep Terkini di Database</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Memantau perjalanan status tiap obat dari peresepan hingga penyerahan</p>
            </div>
            <a href="index.php" class="text-xs font-extrabold text-emerald-700 hover:text-emerald-800 flex items-center gap-1">
                <span>Kelola Semua di Antrean Resep</span>
                <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-3">No. RM &amp; Pasien</th>
                        <th class="py-3 px-3">Dokter &amp; Poli</th>
                        <th class="py-3 px-3">Obat &amp; Dosis</th>
                        <th class="py-3 px-3">Waktu Masuk</th>
                        <th class="py-3 px-3 text-center">Status Alur</th>
                        <th class="py-3 px-3 text-right">Aksi Alur</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php if (empty($recentFlow)): ?>
                    <tr>
                        <td colspan="6" class="py-8 text-center text-slate-400">
                            Belum ada resep obat yang tercatat di database.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($recentFlow as $rf): 
                        $st = $rf['status'];
                        if ($st === 'Diberikan') {
                            $pill = '<span class="pill-flow-selesai"><i class="bi bi-check-circle-fill"></i> Diserahkan</span>';
                        } elseif ($st === 'Diproses') {
                            $pill = '<span class="pill-flow-proses"><i class="bi bi-hourglass-split animate-spin"></i> Sedang Diracik</span>';
                        } else {
                            $pill = '<span class="pill-flow-menunggu"><i class="bi bi-clock"></i> Menunggu Telaah</span>';
                        }
                    ?>
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="py-3 px-3">
                            <div class="font-extrabold text-slate-900"><?= htmlspecialchars($rf['nama_pasien']) ?></div>
                            <span class="text-[10px] text-slate-400 font-mono">RM-<?= str_pad($rf['id_pasien'], 4, '0', STR_PAD_LEFT) ?></span>
                        </td>
                        <td class="py-3 px-3">
                            <div class="font-bold text-slate-800"><?= htmlspecialchars($rf['nama_dokter']) ?></div>
                            <span class="text-[10px] text-emerald-700 font-semibold"><?= htmlspecialchars($rf['nama_poli'] ?? 'Poliklinik') ?></span>
                        </td>
                        <td class="py-3 px-3">
                            <div class="font-bold text-slate-900">
                                <?= htmlspecialchars($rf['nama_obat']) ?> 
                                <span class="text-emerald-700">(<?= $rf['jumlah'] ?> <?= htmlspecialchars($rf['satuan']) ?>)</span>
                            </div>
                            <div class="text-[11px] text-slate-500 italic"><?= htmlspecialchars($rf['dosis'] ?: 'Sesuai anjuran') ?></div>
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap text-slate-500 font-mono text-[11px]">
                            <?= date('d M, H:i', strtotime($rf['created_at'])) ?> WITA
                        </td>
                        <td class="py-3 px-3 text-center whitespace-nowrap">
                            <?= $pill ?>
                        </td>
                        <td class="py-3 px-3 text-right whitespace-nowrap">
                            <?php if ($st === 'Menunggu'): ?>
                            <a href="proses_resep.php?action=mulai_racik&id_rm=<?= $rf['id_rm'] ?>&ref=flow_obat" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 font-bold text-[11px] transition-colors" title="Mulai racik resep ini">
                                <i class="bi bi-play-circle-fill"></i> Mulai Racik
                            </a>
                            <?php elseif ($st === 'Diproses'): ?>
                            <a href="proses_resep.php?id=<?= $rf['id_resep'] ?>&ref=flow_obat" onclick="return confirm('Serahkan obat ini dan potong stok?')" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-bold text-[11px] transition-colors" title="Serahkan obat & potong stok">
                                <i class="bi bi-check2-circle"></i> Serahkan Obat
                            </a>
                            <?php else: ?>
                            <span class="text-[11px] font-bold text-slate-400">
                                <i class="bi bi-check-all text-emerald-600"></i> Selesai
                            </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ══════════════════════════════════════════════════════
     7. JAVASCRIPT LOGIC INTERAKTIF STEPPER FLOW OBAT
     ══════════════════════════════════════════════════════ -->
<script>
const stepDetails = {
    1: {
        title: "Fase 1: Peresepan Elektronik (e-Prescribing) oleh Dokter di Poliklinik",
        actor: "Dokter Penanggung Jawab Pelayanan (DPJP)",
        input: "Diagnosa pasien (ICD-10), Formularium Nasional (FORNAS), Riwayat Alergi Pasien.",
        backend: "Dokter submit form periksa.php &rarr; Transaksi SQL ACID memulai INSERT ke tabel rekam_medis dan INSERT ke detail_resep dengan status = 'Menunggu'.",
        output: "ID Rekam Medis terbit, nomor antrean status Selesai periksa, notifikasi resep masuk di layar farmasi.",
        safety: "Validasi stok obat di gudang sebelum resep disetujui untuk mencegah peresepan obat kosong."
    },
    2: {
        title: "Fase 2: Telaah Resep Administratif, Farmasetik, & Klinis oleh Apoteker",
        actor: "Apoteker / Tenaga Teknis Kefarmasian (TTK)",
        input: "Resep digital masuk pada antrean apoteker/index.php, data demografi pasien, signa aturan pakai.",
        backend: "Query SELECT * FROM detail_resep WHERE status IN ('Menunggu', 'Diproses') JOIN pasien, dokter, obat.",
        output: "Resep terverifikasi layak dilayani atau memerlukan konfirmasi ulang kepada dokter jika terjadi diskrepansi.",
        safety: "Skrining 3 dimensi: Administratif (nama, umur, jenis kelamin), Farmasetis (bentuk sediaan, potensi), Klinis (duplikasi, kontraindikasi)."
    },
    3: {
        title: "Fase 3: Penyiapan, Peracikan, dan Pembuatan Stiker Etiket Aturan Pakai",
        actor: "Petugas Farmasi / Asisten Apoteker",
        input: "Apoteker klik tombol 'Mulai Racik' &rarr; Status berubah menjadi 'Diproses'.",
        backend: "UPDATE detail_resep SET status = 'Diproses' WHERE id_rm = ? &rarr; Pasien di ruang tunggu dapat melihat status live 'Sedang Diracik'.",
        output: "Obat diambil dari rak sistem FIFO/FEFO, obat racikan (puyer/kapsul/sirup) dibuat, stiker etiket aturan minum dicetak.",
        safety: "Etiket Putih untuk obat dalam (oral), Etiket Biru untuk obat luar (salep/tetes). Tanggal ED (kadaluwarsa) wajib dicek."
    },
    4: {
        title: "Fase 4: Verifikasi Akhir & Kendali Mutu 5 Benar (Patient Safety Check)",
        actor: "Apoteker Verifikator",
        input: "Fisik obat yang sudah selesai diracik + Stiker etiket terpasang + Data e-Resep di layar komputer.",
        backend: "Pengecekan silang terhadap 5 parameter: Benar Pasien, Benar Obat, Benar Dosis, Benar Rute, Benar Waktu.",
        output: "Obat ditaruh di nampan loket penyerahan siap dipanggil melalui speaker otomatis.",
        safety: "Zero Medication Error policy. Bila ada ketidakcocokan sekecil apa pun, obat ditahan dan diracik ulang."
    },
    5: {
        title: "Fase 5: Penyerahan Fisik Obat, Edukasi KIE, & Pemotongan Stok Otomatis",
        actor: "Apoteker & Pasien / Keluarga Pasien",
        input: "Pasien dipanggil menggunakan audio Text-to-Speech (TTS) ke Loket 3 Apotek Puskesmas.",
        backend: "Apoteker klik 'Serahkan Obat' &rarr; UPDATE obat SET stok = stok - ? WHERE id_obat = ? AND UPDATE detail_resep SET status = 'Diberikan'.",
        output: "Pasien membawa pulang obat disertai pemahaman cara minum. Stok di database berkurang secara akurat.",
        safety: "Edukasi KIE: cara penyimpanan obat, kemungkinan efek samping wajar (misal: kantuk, urine kuning), dan anjuran habiskan antibiotik."
    }
};

function selectStep(stepNum, el) {
    document.querySelectorAll('.step-card').forEach(c => c.classList.remove('active-step'));
    if (el) el.classList.add('active-step');

    const dt = stepDetails[stepNum];
    if (!dt) return;

    const box = document.getElementById('stepDetailBox');
    box.innerHTML = `
        <div class="flex items-start justify-between gap-4">
            <div>
                <h4 class="font-extrabold text-sm text-slate-900 mb-1 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full bg-emerald-600 text-white inline-flex items-center justify-center text-xs font-black">${stepNum}</span>
                    <span>${dt.title}</span>
                </h4>
                <p class="text-xs text-emerald-800 font-bold mb-2">Penanggung Jawab: <span class="text-slate-800">${dt.actor}</span></p>
            </div>
            <span class="text-[10px] font-extrabold bg-emerald-100 text-emerald-800 px-2.5 py-1 rounded-full uppercase tracking-wider">
                SOP AKTIF
            </span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-2">
            <div class="p-3 rounded-lg bg-white border border-slate-200">
                <strong class="text-slate-800 block mb-1"><i class="bi bi-box-arrow-in-right text-emerald-600"></i> Input &amp; Data:</strong>
                <span class="text-slate-600">${dt.input}</span>
            </div>
            <div class="p-3 rounded-lg bg-white border border-slate-200">
                <strong class="text-slate-800 block mb-1"><i class="bi bi-cpu text-blue-600"></i> Proses Backend &amp; Database:</strong>
                <span class="text-slate-600 font-mono text-[11px]">${dt.backend}</span>
            </div>
            <div class="p-3 rounded-lg bg-white border border-slate-200">
                <strong class="text-slate-800 block mb-1"><i class="bi bi-box-arrow-up-right text-amber-600"></i> Output Sistem:</strong>
                <span class="text-slate-600">${dt.output}</span>
            </div>
            <div class="p-3 rounded-lg bg-white border border-slate-200">
                <strong class="text-slate-800 block mb-1"><i class="bi bi-shield-lock-fill text-rose-600"></i> Patient Safety &amp; Kendali Mutu:</strong>
                <span class="text-slate-600">${dt.safety}</span>
            </div>
        </div>
    `;
}

// Inisialisasi step 1 saat halaman dimuat
document.addEventListener('DOMContentLoaded', function() {
    selectStep(1, document.querySelector('.step-card.active-step'));
});
</script>

<?php include __DIR__ . '/../includes/apoteker_footer.php'; ?>
