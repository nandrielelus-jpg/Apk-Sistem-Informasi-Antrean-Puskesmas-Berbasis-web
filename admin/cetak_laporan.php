<?php
session_start();
require_once '../config/koneksi.php';

// Proteksi akses admin
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Parameter Filter Periode
$bulan = isset($_GET['bulan']) ? max(1, min(12, (int)$_GET['bulan'])) : (int)date('m');
$tahun = isset($_GET['tahun']) ? max(2020, min(2099, (int)$_GET['tahun'])) : (int)date('Y');
$tglAwal  = isset($_GET['tgl_awal']) && $_GET['tgl_awal'] !== '' ? trim($_GET['tgl_awal']) : sprintf('%04d-%02d-01', $tahun, $bulan);
$tglAkhir = isset($_GET['tgl_akhir']) && $_GET['tgl_akhir'] !== '' ? trim($_GET['tgl_akhir']) : date('Y-m-t', strtotime($tglAwal));

$namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$namaBulanStr = $namaBulan[$bulan] ?? 'Bulan';

function formatTglIndo($dateStr, $namaBulan) {
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d', $ts) . ' ' . ($namaBulan[(int)date('m', $ts)] ?? '') . ' ' . date('Y', $ts);
}

// 1. Rekapitulasi Kunjungan per Poliklinik
$stmtPoli = $pdo->prepare("
    SELECT pol.id_poli, pol.nama_poli,
           COUNT(a.id_antrean) AS total_kunjungan,
           SUM(CASE WHEN a.status = 'Selesai' THEN 1 ELSE 0 END) AS selesai,
           SUM(CASE WHEN a.status = 'Batal' THEN 1 ELSE 0 END) AS batal,
           SUM(CASE WHEN a.status IN ('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil') THEN 1 ELSE 0 END) AS proses
    FROM antrean a
    JOIN poli pol ON a.id_poli = pol.id_poli
    WHERE a.tanggal BETWEEN ? AND ?
    GROUP BY pol.id_poli, pol.nama_poli
    ORDER BY total_kunjungan DESC
");
$stmtPoli->execute([$tglAwal, $tglAkhir]);
$laporanPoli = $stmtPoli->fetchAll(PDO::FETCH_ASSOC);

$totalSemua   = (int)array_sum(array_column($laporanPoli, 'total_kunjungan'));
$totalSelesai = (int)array_sum(array_column($laporanPoli, 'selesai'));
$totalBatal   = (int)array_sum(array_column($laporanPoli, 'batal'));
$totalProses  = (int)array_sum(array_column($laporanPoli, 'proses'));
$rateSelesai  = $totalSemua > 0 ? round(($totalSelesai / $totalSemua) * 100, 1) : 0;

// 2. Top 10 Morbiditas Penyakit (ICD-10)
$stmtDiag = $pdo->prepare("
    SELECT rm.diagnosis, COUNT(*) AS total
    FROM rekam_medis rm
    WHERE DATE(rm.tanggal) BETWEEN ? AND ?
      AND rm.diagnosis IS NOT NULL
      AND TRIM(rm.diagnosis) != ''
    GROUP BY rm.diagnosis
    ORDER BY total DESC
    LIMIT 10
");
$stmtDiag->execute([$tglAwal, $tglAkhir]);
$topDiagnosa = $stmtDiag->fetchAll(PDO::FETCH_ASSOC);
$totalKasusDiag = (int)array_sum(array_column($topDiagnosa, 'total'));

// 3. Rekap E-Resep & Distribusi Obat Farmasi
$stmtResepStats = $pdo->prepare("
    SELECT 
        COUNT(dr.id_detail) AS total_resep_item,
        SUM(CASE WHEN dr.status = 'Diberikan' THEN 1 ELSE 0 END) AS resep_diberikan,
        SUM(CASE WHEN dr.status = 'Diproses' THEN 1 ELSE 0 END) AS resep_diproses,
        SUM(CASE WHEN dr.status = 'Menunggu' THEN 1 ELSE 0 END) AS resep_menunggu,
        SUM(CASE WHEN dr.jenis_resep = 'racikan' THEN 1 ELSE 0 END) AS total_racikan,
        SUM(CASE WHEN dr.jenis_resep = 'non_racikan' THEN 1 ELSE 0 END) AS total_non_racikan
    FROM detail_resep dr
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
");
$stmtResepStats->execute([$tglAwal, $tglAkhir]);
$statResep = $stmtResepStats->fetch(PDO::FETCH_ASSOC) ?: [
    'total_resep_item' => 0, 'resep_diberikan' => 0, 'resep_diproses' => 0,
    'resep_menunggu' => 0, 'total_racikan' => 0, 'total_non_racikan' => 0
];

$stmtTopObat = $pdo->prepare("
    SELECT o.nama_obat, o.kategori, o.satuan,
           SUM(dr.jumlah) AS total_keluar,
           COUNT(dr.id_detail) AS total_kali_resep
    FROM detail_resep dr
    JOIN obat o ON dr.id_obat = o.id_obat
    WHERE DATE(dr.created_at) BETWEEN ? AND ?
    GROUP BY o.id_obat, o.nama_obat, o.kategori, o.satuan
    ORDER BY total_keluar DESC
    LIMIT 10
");
$stmtTopObat->execute([$tglAwal, $tglAkhir]);
$topObat = $stmtTopObat->fetchAll(PDO::FETCH_ASSOC);

$noSurat  = sprintf('440/%03d/PKM-MKS/%02d/%d', $bulan * 12 + 7, $bulan, $tahun);
$tglCetak = formatTglIndo(date('Y-m-d'), $namaBulan);
$jamCetak = date('H:i') . ' WITA';
$petugasNama = !empty($_SESSION['username']) ? ucwords($_SESSION['username']) : 'Administrator SIMPUS';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Resmi RS/Puskesmas &mdash; <?= htmlspecialchars($namaBulanStr . ' ' . $tahun) ?></title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/logo_puskesmas.svg">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
            background: #cbd5e1;
            color: #0f172a;
            margin: 0;
            padding: 24px 16px 60px;
            line-height: 1.45;
            font-size: 9.5pt;
        }

        /* Floating Print Toolbar */
        .print-toolbar {
            max-width: 210mm;
            margin: 0 auto 18px;
            background: linear-gradient(135deg, #032017 0%, #063b2c 100%);
            color: #ffffff;
            padding: 12px 20px;
            border-radius: 12px;
            border: 1px solid rgba(223, 159, 26, 0.4);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 12px 30px rgba(3, 32, 23, 0.25);
        }

        .toolbar-title {
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-print {
            background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%);
            color: #032017;
            border: none;
            padding: 8px 18px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 4px 12px rgba(223, 159, 26, 0.3);
        }
        .btn-print:hover { filter: brightness(1.06); }

        .btn-back {
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid rgba(255, 255, 255, 0.18);
        }
        .btn-back:hover { background: rgba(255, 255, 255, 0.2); }

        /* Lembar Kertas Laporan Rumah Sakit A4 */
        .hospital-sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 14mm 15mm 16mm;
            box-shadow: 0 18px 50px rgba(15, 23, 42, 0.22);
            position: relative;
            overflow: hidden;
            border-top: 5px solid #063b2c;
        }

        /* Watermark Instansi Halus */
        .sheet-watermark {
            position: absolute;
            top: 52%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 310px;
            height: 310px;
            opacity: 0.04;
            pointer-events: none;
            z-index: 0;
        }

        .sheet-content {
            position: relative;
            z-index: 1;
        }

        /* Header Kop Surat Standar Akreditasi RS / Puskesmas */
        .hospital-header {
            display: flex;
            align-items: stretch;
            justify-content: space-between;
            border: 1.5px solid #063b2c;
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 14px;
        }

        .header-brand {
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
            flex-shrink: 0;
        }

        .kop-info .k-gov {
            font-size: 8.5pt;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #475569;
        }
        .kop-info .k-unit {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 14pt;
            font-weight: 800;
            text-transform: uppercase;
            color: #063b2c;
            line-height: 1.15;
            margin: 1px 0 3px;
        }
        .kop-info .k-accred {
            display: inline-block;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            font-size: 7pt;
            font-weight: 800;
            padding: 1px 7px;
            border-radius: 3px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }
        .kop-info .k-addr {
            font-size: 7.8pt;
            color: #475569;
            line-height: 1.3;
        }

        /* Kotak Kontrol Dokumen Standar RS (Kanan Atas) */
        .doc-control-box {
            width: 195px;
            border-left: 1.5px solid #063b2c;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            font-size: 7.6pt;
        }
        .doc-control-title {
            background: #063b2c;
            color: #ffffff;
            font-weight: 800;
            text-align: center;
            padding: 4px 6px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            font-size: 7.5pt;
        }
        .doc-control-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 8px;
            border-bottom: 1px solid #cbd5e1;
        }
        .doc-control-row:last-child { border-bottom: none; }
        .doc-control-row span:first-child { color: #64748b; font-weight: 600; }
        .doc-control-row span:last-child { color: #0f172a; font-weight: 700; }

        /* Judul & Metadata Dokumen */
        .report-banner {
            text-align: center;
            padding: 8px 12px;
            background: #f0fdf4;
            border-top: 2px solid #063b2c;
            border-bottom: 2px solid #063b2c;
            margin-bottom: 12px;
        }
        .report-banner h1 {
            margin: 0;
            font-size: 11.5pt;
            font-weight: 800;
            text-transform: uppercase;
            color: #063b2c;
            letter-spacing: 0.5px;
        }
        .report-banner .sub {
            font-size: 8.5pt;
            color: #334155;
            font-weight: 600;
            margin-top: 2px;
        }

        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 8.3pt;
        }
        .meta-grid td {
            padding: 4px 8px;
            border: 1px solid #cbd5e1;
        }
        .meta-label {
            background: #f8fafc;
            color: #475569;
            font-weight: 700;
            width: 17%;
        }
        .meta-val {
            color: #0f172a;
            font-weight: 600;
            width: 33%;
        }

        /* KPI Summary Cards (Hospital Style) */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin-bottom: 14px;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-top: 3px solid #063b2c;
            border-radius: 4px;
            padding: 8px 10px;
            background: #ffffff;
        }
        .kpi-card.gold { border-top-color: #df9f1a; }
        .kpi-card.emerald { border-top-color: #059669; }
        .kpi-card.rose { border-top-color: #e11d48; }

        .kpi-title {
            font-size: 7.3pt;
            font-weight: 800;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
        }
        .kpi-number {
            font-size: 15pt;
            font-weight: 800;
            color: #0f172a;
            margin: 2px 0 0;
            line-height: 1.15;
        }
        .kpi-sub {
            font-size: 7.3pt;
            color: #64748b;
            margin-top: 2px;
        }

        /* Section Heading */
        .sec-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f1f5f9;
            border-left: 4px solid #063b2c;
            padding: 5px 10px;
            margin: 14px 0 6px;
            font-size: 9.2pt;
            font-weight: 800;
            color: #063b2c;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .sec-head .sec-note {
            font-size: 7.5pt;
            font-weight: 600;
            color: #475569;
            text-transform: none;
        }

        /* Medical Tables */
        table.med-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            margin-bottom: 10px;
        }
        table.med-table th {
            background: #063b2c;
            color: #ffffff;
            font-weight: 700;
            text-align: center;
            padding: 6px 8px;
            border: 1px solid #04281d;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        table.med-table td {
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            vertical-align: middle;
        }
        table.med-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        table.med-table tr.total-row td {
            background: #ecfdf5;
            font-weight: 800;
            color: #063b2c;
            border-top: 1.5px solid #063b2c;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: 700; }

        /* Pharmacy Inline Summary */
        .pharma-pills {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 6px;
            font-size: 8pt;
        }
        .pharma-pill {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 3px 9px;
            border-radius: 4px;
            font-weight: 600;
            color: #334155;
        }
        .pharma-pill strong { color: #063b2c; }

        /* Tanda Tangan Ganda Standar RS */
        .signature-grid {
            margin-top: 22px;
            display: flex;
            justify-content: space-between;
            gap: 24px;
            page-break-inside: avoid;
        }
        .sig-col {
            width: 44%;
            text-align: center;
            font-size: 8.8pt;
        }
        .sig-role {
            font-weight: 700;
            color: #0f172a;
        }
        .sig-space {
            height: 54px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .stamp-placeholder {
            border: 1px dashed #cbd5e1;
            color: #94a3b8;
            font-size: 7pt;
            padding: 4px 10px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .sig-name {
            font-weight: 800;
            text-decoration: underline;
            color: #0f172a;
        }
        .sig-nip {
            font-size: 8pt;
            color: #475569;
        }

        /* Footer Strip Kertas RS */
        .sheet-footer {
            margin-top: 18px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: 7.2pt;
            color: #64748b;
        }

        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .hospital-sheet {
                width: 100%;
                min-height: auto;
                padding: 0;
                box-shadow: none;
                border-top: none;
            }
            .stamp-placeholder {
                border-color: transparent;
                color: transparent;
            }
        }
    </style>
</head>
<body>

    <!-- Toolbar Layar -->
    <div class="print-toolbar no-print">
        <div class="toolbar-title">
            <i class="bi bi-hospital-fill" style="color:#df9f1a; font-size:1.15rem;"></i>
            <span>Kertas Laporan Resmi Standar Rumah Sakit (A4) &mdash; <?= htmlspecialchars($namaBulanStr . ' ' . $tahun) ?></span>
        </div>
        <div class="toolbar-actions">
            <a href="laporan.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn-back">
                <i class="bi bi-arrow-left"></i> Kembali ke Laporan
            </a>
            <button type="button" onclick="window.print()" class="btn-print">
                <i class="bi bi-printer-fill"></i> Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <!-- Lembar Kertas Laporan RS -->
    <div class="hospital-sheet">
        <img src="../assets/img/logo_puskesmas.svg" alt="" class="sheet-watermark">

        <div class="sheet-content">
            <!-- 1. Kop & Kotak Kontrol Dokumen RS -->
            <div class="hospital-header">
                <div class="header-brand">
                    <img src="../assets/img/logo_puskesmas.svg" alt="Logo" class="kop-logo">
                    <div class="kop-info">
                        <div class="k-gov">Pemerintah Kota Makassar &bull; Dinas Kesehatan</div>
                        <div class="k-unit">UPTD Puskesmas Makassar</div>
                        <span class="k-accred">Terakreditasi Paripurna Kemenkes RI</span>
                        <div class="k-addr">
                            Jl. Veteran Selatan No. 128, Kota Makassar &bull; Telp. (0411) 852 999<br>
                            Email: info@puskesmas-makassar.go.id &bull; IGD Siaga 24 Jam
                        </div>
                    </div>
                </div>
                <div class="doc-control-box">
                    <div class="doc-control-title">Kendali Dokumen</div>
                    <div class="doc-control-row"><span>Kode Form</span><span>FM-SIMPUS-01</span></div>
                    <div class="doc-control-row"><span>Revisi</span><span>02 / 2026</span></div>
                    <div class="doc-control-row"><span>Periode</span><span><?= htmlspecialchars($namaBulanStr . ' ' . $tahun) ?></span></div>
                    <div class="doc-control-row"><span>Halaman</span><span>1 dari 1</span></div>
                </div>
            </div>

            <!-- 2. Judul Laporan -->
            <div class="report-banner">
                <h1>Laporan Bulanan Rekapitulasi Pelayanan Medis, Morbiditas &amp; Farmasi</h1>
                <div class="sub">Nomor Register: <?= htmlspecialchars($noSurat) ?></div>
            </div>

            <!-- 3. Metadata Laporan -->
            <table class="meta-grid">
                <tr>
                    <td class="meta-label">Unit Pelapor</td>
                    <td class="meta-val">Instalasi Rekam Medis, Poli &amp; Farmasi</td>
                    <td class="meta-label">Tanggal Cetak</td>
                    <td class="meta-val"><?= htmlspecialchars($tglCetak . ' (' . $jamCetak . ')') ?></td>
                </tr>
                <tr>
                    <td class="meta-label">Rentang Periode</td>
                    <td class="meta-val"><?= htmlspecialchars(formatTglIndo($tglAwal, $namaBulan) . ' s/d ' . formatTglIndo($tglAkhir, $namaBulan)) ?></td>
                    <td class="meta-label">Sumber Data</td>
                    <td class="meta-val">SIMPUS Terintegrasi (Real-time DB)</td>
                </tr>
            </table>

            <!-- 4. Ringkasan KPI Pelayanan -->
            <div class="kpi-strip">
                <div class="kpi-card">
                    <div class="kpi-title">Total Kunjungan</div>
                    <div class="kpi-number"><?= number_format($totalSemua) ?></div>
                    <div class="kpi-sub">Pasien terdaftar</div>
                </div>
                <div class="kpi-card emerald">
                    <div class="kpi-title">Selesai Dilayani</div>
                    <div class="kpi-number"><?= number_format($totalSelesai) ?></div>
                    <div class="kpi-sub">Capaian tuntas: <?= $rateSelesai ?>%</div>
                </div>
                <div class="kpi-card gold">
                    <div class="kpi-title">Dalam Proses</div>
                    <div class="kpi-number"><?= number_format($totalProses) ?></div>
                    <div class="kpi-sub">Menunggu / Poli / Obat</div>
                </div>
                <div class="kpi-card rose">
                    <div class="kpi-title">Antrean Batal</div>
                    <div class="kpi-number"><?= number_format($totalBatal) ?></div>
                    <div class="kpi-sub">Tidak hadir / dibatalkan</div>
                </div>
            </div>

            <!-- 5. Bagian I: Rekapitulasi Kunjungan per Poliklinik -->
            <div class="sec-head">
                <span>I. Rekapitulasi Kunjungan Rawat Jalan per Poliklinik</span>
                <span class="sec-note">Distribusi Volume Pasien</span>
            </div>
            <table class="med-table">
                <thead>
                    <tr>
                        <th style="width: 36px;">No</th>
                        <th style="text-align: left;">Unit Poliklinik</th>
                        <th style="width: 105px;">Total Pasien</th>
                        <th style="width: 85px;">Selesai</th>
                        <th style="width: 85px;">Proses</th>
                        <th style="width: 85px;">Batal</th>
                        <th style="width: 90px;">Proporsi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($laporanPoli) > 0): ?>
                        <?php foreach ($laporanPoli as $i => $row):
                            $totRow = (int)$row['total_kunjungan'];
                            $prop = $totalSemua > 0 ? round(($totRow / $totalSemua) * 100, 1) : 0;
                        ?>
                            <tr>
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td class="font-bold"><?= htmlspecialchars($row['nama_poli']) ?></td>
                                <td class="text-center font-bold"><?= number_format($totRow) ?></td>
                                <td class="text-center"><?= number_format((int)$row['selesai']) ?></td>
                                <td class="text-center"><?= number_format((int)$row['proses']) ?></td>
                                <td class="text-center"><?= number_format((int)$row['batal']) ?></td>
                                <td class="text-center"><?= $prop ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="2" class="text-right">TOTAL KESELURUHAN</td>
                            <td class="text-center"><?= number_format($totalSemua) ?></td>
                            <td class="text-center"><?= number_format($totalSelesai) ?></td>
                            <td class="text-center"><?= number_format($totalProses) ?></td>
                            <td class="text-center"><?= number_format($totalBatal) ?></td>
                            <td class="text-center">100%</td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center" style="color:#64748b; padding:12px;">
                                Belum ada catatan kunjungan pasien pada periode <?= htmlspecialchars($namaBulanStr . ' ' . $tahun) ?>.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- 6. Bagian II: 10 Besar Morbiditas Penyakit (ICD-10) -->
            <div class="sec-head">
                <span>II. Pola 10 Besar Morbiditas Penyakit (ICD-10)</span>
                <span class="sec-note">Total Kasus Tercatat: <?= number_format($totalKasusDiag) ?></span>
            </div>
            <table class="med-table">
                <thead>
                    <tr>
                        <th style="width: 36px;">No</th>
                        <th style="text-align: left;">Diagnosis Klinis / Kode ICD-10</th>
                        <th style="width: 110px;">Jumlah Kasus</th>
                        <th style="width: 100px;">Persentase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($topDiagnosa) > 0): ?>
                        <?php foreach ($topDiagnosa as $i => $diag):
                            $persen = $totalKasusDiag > 0 ? round(($diag['total'] / $totalKasusDiag) * 100, 1) : 0;
                        ?>
                            <tr>
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td><?= htmlspecialchars($diag['diagnosis']) ?></td>
                                <td class="text-center font-bold"><?= number_format((int)$diag['total']) ?></td>
                                <td class="text-center"><?= $persen ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="text-center" style="color:#64748b; padding:12px;">
                                Belum ada data diagnosis rekam medis pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- 7. Bagian III: Rekapitulasi E-Resep & Farmasi -->
            <div class="sec-head">
                <span>III. Rekapitulasi Pelayanan E-Resep &amp; Distribusi Obat Farmasi</span>
                <span class="sec-note">10 Obat Terbanyak Dikeluarkan</span>
            </div>
            <div class="pharma-pills">
                <span class="pharma-pill">Total Item Resep: <strong><?= number_format((int)$statResep['total_resep_item']) ?></strong></span>
                <span class="pharma-pill">Sudah Diberikan: <strong><?= number_format((int)$statResep['resep_diberikan']) ?></strong></span>
                <span class="pharma-pill">Non-Racikan: <strong><?= number_format((int)$statResep['total_non_racikan']) ?></strong></span>
                <span class="pharma-pill">Racikan: <strong><?= number_format((int)$statResep['total_racikan']) ?></strong></span>
            </div>
            <table class="med-table">
                <thead>
                    <tr>
                        <th style="width: 36px;">No</th>
                        <th style="text-align: left;">Nama Sediaan Obat</th>
                        <th style="width: 130px;">Kategori</th>
                        <th style="width: 95px;">Frekuensi</th>
                        <th style="width: 115px;">Total Keluar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($topObat) > 0): ?>
                        <?php foreach ($topObat as $i => $ob): ?>
                            <tr>
                                <td class="text-center"><?= $i + 1 ?></td>
                                <td class="font-bold"><?= htmlspecialchars($ob['nama_obat']) ?></td>
                                <td class="text-center"><?= htmlspecialchars($ob['kategori'] ?? '-') ?></td>
                                <td class="text-center"><?= number_format((int)$ob['total_kali_resep']) ?>x resep</td>
                                <td class="text-center font-bold"><?= number_format((int)$ob['total_keluar']) ?> <?= htmlspecialchars($ob['satuan'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center" style="color:#64748b; padding:12px;">
                                Belum ada data distribusi obat farmasi pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- 8. Pengesahan Ganda (Standar Kertas Laporan RS) -->
            <div class="signature-grid">
                <div class="sig-col">
                    <div>Mengetahui / Petugas Pelapor,</div>
                    <div class="sig-role">Penanggung Jawab SIMPUS &amp; RM</div>
                    <div class="sig-space"></div>
                    <div class="sig-name"><?= htmlspecialchars($petugasNama) ?></div>
                    <div class="sig-nip">Unit Rekam Medis &amp; Pelaporan</div>
                </div>

                <div class="sig-col">
                    <div>Makassar, <?= htmlspecialchars($tglCetak) ?></div>
                    <div class="sig-role">Kepala UPTD Puskesmas Makassar</div>
                    <div class="sig-space">
                        <span class="stamp-placeholder">Stempel &amp; Tanda Tangan</span>
                    </div>
                    <div class="sig-name">dr. H. Andi Muhammad, M.Kes</div>
                    <div class="sig-nip">NIP. 19780514 200501 1 008</div>
                </div>
            </div>

            <!-- Footer Dokumen -->
            <div class="sheet-footer">
                <span>Dokumen Resmi SIMPUS &bull; UPTD Puskesmas Makassar</span>
                <span>Dicetak otomatis pada <?= htmlspecialchars($tglCetak . ' ' . $jamCetak) ?></span>
            </div>
        </div>
    </div>

</body>
</html>
