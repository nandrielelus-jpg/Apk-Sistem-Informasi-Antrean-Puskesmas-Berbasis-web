<?php
session_start();
date_default_timezone_set('Asia/Makassar');
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'pasien') {
    header("Location: ../login.php");
    exit;
}

// Ambil Data Pasien
$stmtP = $pdo->prepare("SELECT * FROM pasien WHERE id_user = ?");
$stmtP->execute([$_SESSION['user_id']]);
$pasien = $stmtP->fetch();

if (!$pasien) {
    echo "Data pasien tidak ditemukan.";
    exit;
}

$id_pasien = (int)$pasien['id_pasien'];
$msg_error = null;
$msg_success = null;

// Proses Batalkan Antrean
if (isset($_POST['batal_antrean']) && isset($_POST['id_antrean'])) {
    $id_antrean_batal = (int)$_POST['id_antrean'];
    $stmtBatal = $pdo->prepare("UPDATE antrean SET status = 'Batal' WHERE id_antrean = ? AND id_pasien = ? AND status = 'Menunggu'");
    $stmtBatal->execute([$id_antrean_batal, $id_pasien]);
    if ($stmtBatal->rowCount() > 0) {
        $msg_success = "Tiket antrean berhasil dibatalkan. Anda dapat mengambil antrean baru kapan saja.";
    } else {
        $msg_error = "Tiket tidak dapat dibatalkan atau nomor Anda sudah dipanggil oleh dokter.";
    }
}

// Proses Ambil Antrean Baru
if (isset($_POST['ambil_antrean']) && isset($_POST['id_poli'])) {
    $id_poli = (int)$_POST['id_poli'];
    $id_dokter = isset($_POST['id_dokter']) ? (int)$_POST['id_dokter'] : 0;
    
    if ($id_poli <= 0) {
        $msg_error = "Silakan pilih Poliklinik tujuan terlebih dahulu.";
    } elseif ($id_dokter <= 0) {
        $msg_error = "Silakan tentukan Dokter Pemeriksa yang Anda kehendaki.";
    } else {
        // Cek apakah dokter tersebut benar bertugas di poli yang dipilih
        $cekDokPoli = $pdo->prepare("SELECT id_dokter, nama_dokter FROM dokter WHERE id_dokter = ? AND id_poli = ?");
        $cekDokPoli->execute([$id_dokter, $id_poli]);
        $dokRow = $cekDokPoli->fetch();

        if (!$dokRow) {
            $msg_error = "Dokter yang Anda pilih tidak terdaftar di poliklinik tersebut.";
        } else {
            // Cek apakah pasien sudah punya antrean hari ini yang belum selesai/batal
            $cekAntrean = $pdo->prepare("SELECT id_antrean, no_antrean FROM antrean WHERE id_pasien = ? AND tanggal = CURDATE() AND status IN ('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil')");
            $cekAntrean->execute([$id_pasien]);
            $antreanAda = $cekAntrean->fetch();
            if ($antreanAda) {
                $msg_error = "Anda sudah memiliki tiket antrean aktif (#" . str_pad($antreanAda['no_antrean'], 3, '0', STR_PAD_LEFT) . ") untuk hari ini!";
            } else {
                // Ambil nomor urut terakhir hari ini di poli tersebut
                $stmtNo = $pdo->prepare("SELECT MAX(no_antrean) FROM antrean WHERE id_poli = ? AND tanggal = CURDATE()");
                $stmtNo->execute([$id_poli]);
                $last_no = $stmtNo->fetchColumn();
                $next_no = $last_no ? (int)$last_no + 1 : 1;
                
                $stmtInsert = $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, id_dokter, tanggal, no_antrean, status) VALUES (?, ?, ?, CURDATE(), ?, 'Menunggu')");
                $stmtInsert->execute([$id_pasien, $id_poli, $id_dokter, $next_no]);
                $msg_success = "Berhasil mendaftar! Nomor antrean Anda adalah #" . str_pad($next_no, 3, '0', STR_PAD_LEFT) . " di " . htmlspecialchars($dokRow['nama_dokter']);
            }
        }
    }
}

// Fetch Antrean Aktif Hari Ini
$stmtAktif = $pdo->prepare("
    SELECT a.*, p.nama_poli, d.nama_dokter, d.jadwal AS jadwal_dokter
    FROM antrean a
    JOIN poli p ON a.id_poli = p.id_poli
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    WHERE a.id_pasien = ? AND a.tanggal = CURDATE() AND a.status IN ('Menunggu', 'Diperiksa', 'Menunggu Obat', 'Sedang Diracik', 'Siap Diambil')
    ORDER BY a.id_antrean DESC LIMIT 1
");
$stmtAktif->execute([$id_pasien]);
$antreanAktif = $stmtAktif->fetch();

// Hitung info antrean tambahan jika aktif
$antreanSedangDipanggil = 0;
$sisaAntreanDiDepan = 0;
$estimasiTungguMenit = 0;
$totalMenungguPoli = 0;

if ($antreanAktif) {
    // Nomor yang sedang diperiksa di poli yang sama
    $stmtDipanggil = $pdo->prepare("SELECT no_antrean FROM antrean WHERE id_poli = ? AND tanggal = CURDATE() AND status = 'Diperiksa' ORDER BY id_antrean DESC LIMIT 1");
    $stmtDipanggil->execute([$antreanAktif['id_poli']]);
    $antreanSedangDipanggil = (int)$stmtDipanggil->fetchColumn();

    // Sisa antrean sebelum nomor pasien
    $stmtSisa = $pdo->prepare("SELECT COUNT(*) FROM antrean WHERE id_poli = ? AND tanggal = CURDATE() AND status = 'Menunggu' AND no_antrean < ?");
    $stmtSisa->execute([$antreanAktif['id_poli'], $antreanAktif['no_antrean']]);
    $sisaAntreanDiDepan = (int)$stmtSisa->fetchColumn();
    $estimasiTungguMenit = $sisaAntreanDiDepan * 10;

    // Total yang antre di poli ini
    $stmtTotalPoli = $pdo->prepare("SELECT COUNT(*) FROM antrean WHERE id_poli = ? AND tanggal = CURDATE() AND status = 'Menunggu'");
    $stmtTotalPoli->execute([$antreanAktif['id_poli']]);
    $totalMenungguPoli = (int)$stmtTotalPoli->fetchColumn();
}

// Fetch Data Poli dengan info dokter piket
$polis = $pdo->query("
    SELECT p.*, COUNT(d.id_dokter) AS total_dokter
    FROM poli p
    LEFT JOIN dokter d ON p.id_poli = d.id_poli
    GROUP BY p.id_poli
    ORDER BY p.nama_poli ASC
")->fetchAll();

// Fetch Data Dokter per Poli untuk pemilihan dokter dinamis
$stmtDokter = $pdo->query("
    SELECT d.id_dokter, d.nama_dokter, d.jadwal, d.id_poli 
    FROM dokter d 
    ORDER BY d.nama_dokter ASC
");
$dokterPerPoli = [];
while ($row = $stmtDokter->fetch()) {
    $dokterPerPoli[$row['id_poli']][] = $row;
}

// Fetch Riwayat Rekam Medis Pasien
$stmtRM = $pdo->prepare("
    SELECT rm.*, d.nama_dokter, p.nama_poli 
    FROM rekam_medis rm
    JOIN dokter d ON rm.id_dokter = d.id_dokter
    JOIN poli p ON d.id_poli = p.id_poli
    WHERE rm.id_pasien = ?
    ORDER BY rm.tanggal DESC
");
$stmtRM->execute([$id_pasien]);
$riwayats = $stmtRM->fetchAll(PDO::FETCH_ASSOC);

// Fetch Detail Resep Obat untuk semua rekam medis pasien
$resepPerRm = [];
if (!empty($riwayats)) {
    $rmIds = array_column($riwayats, 'id_rm');
    $placeholders = implode(',', array_fill(0, count($rmIds), '?'));
    $stmtDetail = $pdo->prepare("
        SELECT dr.*, o.nama_obat, o.satuan, o.kategori, o.harga
        FROM detail_resep dr
        JOIN obat o ON dr.id_obat = o.id_obat
        WHERE dr.id_rm IN ($placeholders)
        ORDER BY dr.id_resep ASC
    ");
    $stmtDetail->execute($rmIds);
    while ($row = $stmtDetail->fetch(PDO::FETCH_ASSOC)) {
        $resepPerRm[$row['id_rm']][] = $row;
    }
}

// Cek apakah ada antrean hari ini yang sudah selesai (diperiksa dokter)
$stmtSelesaiHariIni = $pdo->prepare("
    SELECT a.*, p.nama_poli, d.nama_dokter 
    FROM antrean a
    JOIN poli p ON a.id_poli = p.id_poli
    LEFT JOIN dokter d ON a.id_dokter = d.id_dokter
    WHERE a.id_pasien = ? AND a.tanggal = CURDATE() AND a.status = 'Selesai'
    ORDER BY a.id_antrean DESC LIMIT 1
");
$stmtSelesaiHariIni->execute([$id_pasien]);
$antreanSelesaiHariIni = $stmtSelesaiHariIni->fetch(PDO::FETCH_ASSOC);

// Tentukan Resep Aktif / Terbaru (termasuk status penebusan di Apotek)
$activeResepRm = null;
$activeResepList = [];
$activeResepStatus = 'Belum Ada'; // Menunggu, Diproses, Diberikan

if (!empty($riwayats)) {
    foreach ($riwayats as $rmItem) {
        if (!empty($resepPerRm[$rmItem['id_rm']])) {
            $activeResepRm = $rmItem;
            $activeResepList = $resepPerRm[$rmItem['id_rm']];
            break;
        }
    }
    
    if ($activeResepRm && !empty($activeResepList)) {
        $jmlMenunggu = 0;
        $jmlDiproses = 0;
        $jmlDiberikan = 0;
        foreach ($activeResepList as $item) {
            if ($item['status'] === 'Diberikan') $jmlDiberikan++;
            elseif ($item['status'] === 'Diproses') $jmlDiproses++;
            else $jmlMenunggu++;
        }
        
        if ($jmlDiberikan === count($activeResepList)) {
            $activeResepStatus = 'Diberikan';
        } elseif ($jmlDiproses > 0) {
            $activeResepStatus = 'Diproses';
        } else {
            $activeResepStatus = 'Menunggu';
        }
    }
}

// Fetch Data Apotek Terdekat & Jejaring (dengan data fallback jika tabel apotek belum ada)
$daftarApotek = [];
try {
    // Coba pastikan tabel apotek tersedia
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `apotek` (
            `id_apotek` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_apotek` VARCHAR(150) NOT NULL,
            `jenis` ENUM('Puskesmas', 'Jejaring BPJS', '24 Jam', 'Apotek Mandiri') DEFAULT 'Jejaring BPJS',
            `alamat` TEXT NOT NULL,
            `kecamatan` VARCHAR(80) NOT NULL,
            `telepon` VARCHAR(30) NULL,
            `whatsapp` VARCHAR(30) NULL,
            `jam_buka` VARCHAR(80) DEFAULT '08:00 - 21:00 WITA',
            `jarak_km` DECIMAL(4,1) DEFAULT 0.0,
            `maps_url` VARCHAR(255) NULL,
            `status_kerjasama` VARCHAR(60) DEFAULT 'Mitra Resmi Jejaring',
            `layanan` VARCHAR(255) DEFAULT 'E-Resep, Konseling Obat, Layanan Farmasi',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    $stmtApo = $pdo->query("SELECT * FROM apotek ORDER BY jarak_km ASC");
    $daftarApotek = $stmtApo->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

if (empty($daftarApotek)) {
    $daftarApotek = [
        [
            'id_apotek' => 1,
            'nama_apotek' => 'Apotek Instalasi Farmasi Puskesmas Makassar',
            'jenis' => 'Puskesmas',
            'alamat' => 'Jl. Balai Kota No. 1, Sawerigading, Kec. Ujung Pandang, Kota Makassar',
            'kecamatan' => 'Ujung Pandang',
            'telepon' => '(0411) 361-2345',
            'whatsapp' => '081242334455',
            'jam_buka' => '07:30 - 15:30 WITA (Senin - Sabtu)',
            'jarak_km' => 0.0,
            'maps_url' => 'https://maps.google.com/?q=Puskesmas+Makassar',
            'status_kerjasama' => 'Instalasi Farmasi Utama (Gratis/BPJS)',
            'layanan' => 'Pelayanan Resep Dokter Puskesmas, Skrining Resep, PIO Gratis',
            'lat' => -5.135399,
            'lng' => 119.423790
        ],
        [
            'id_apotek' => 2,
            'nama_apotek' => 'Apotek Kimia Farma Hasanuddin',
            'jenis' => 'Jejaring BPJS',
            'alamat' => 'Jl. Sultan Hasanuddin No. 42, Sawerigading, Kec. Ujung Pandang, Kota Makassar',
            'kecamatan' => 'Ujung Pandang',
            'telepon' => '(0411) 361-7890',
            'whatsapp' => '08114152637',
            'jam_buka' => 'Buka 24 Jam Setiap Hari',
            'jarak_km' => 0.8,
            'maps_url' => 'https://maps.google.com/?q=Apotek+Kimia+Farma+Hasanuddin+Makassar',
            'status_kerjasama' => 'Apotek Jejaring Resmi BPJS',
            'layanan' => 'Penebusan Resep PRB, Obat Kronis, Buka 24 Jam, Antar Obat',
            'lat' => -5.138541,
            'lng' => 119.412154
        ],
        [
            'id_apotek' => 3,
            'nama_apotek' => 'Apotek K-24 Toddopuli',
            'jenis' => '24 Jam',
            'alamat' => 'Jl. Toddopuli Raya No. 18, Pandang, Kec. Panakkukang, Kota Makassar',
            'kecamatan' => 'Panakkukang',
            'telepon' => '(0411) 456-789',
            'whatsapp' => '082190887766',
            'jam_buka' => 'Buka 24 Jam Setiap Hari',
            'jarak_km' => 1.5,
            'maps_url' => 'https://maps.google.com/?q=Apotek+K-24+Toddopuli+Makassar',
            'status_kerjasama' => 'Apotek Mitra Kerjasama',
            'layanan' => 'Resep Dokter, Obat Bebas/OTC, Buka 24 Jam, Layanan Delivery',
            'lat' => -5.156821,
            'lng' => 119.445211
        ],
        [
            'id_apotek' => 4,
            'nama_apotek' => 'Apotek Kimia Farma Pettarani',
            'jenis' => 'Jejaring BPJS',
            'alamat' => 'Jl. A.P. Pettarani No. 88, Banta-Bantaeng, Kec. Rappocini, Kota Makassar',
            'kecamatan' => 'Rappocini',
            'telepon' => '(0411) 876-543',
            'whatsapp' => '081355443322',
            'jam_buka' => 'Buka 24 Jam Setiap Hari',
            'jarak_km' => 2.1,
            'maps_url' => 'https://maps.google.com/?q=Apotek+Kimia+Farma+Pettarani+Makassar',
            'status_kerjasama' => 'Apotek Jejaring Resmi BPJS',
            'layanan' => 'Lengkap, Obat Resep & Bebas, Konseling Apoteker',
            'lat' => -5.152341,
            'lng' => 119.432890
        ],
        [
            'id_apotek' => 5,
            'nama_apotek' => 'Apotek Sehat Farma Ratulangi',
            'jenis' => 'Apotek Mandiri',
            'alamat' => 'Jl. Dr. Ratulangi No. 102, Mario, Kec. Mariso, Kota Makassar',
            'kecamatan' => 'Mariso',
            'telepon' => '(0411) 852-300',
            'whatsapp' => '085299881122',
            'jam_buka' => '08:00 - 22:00 WITA',
            'jarak_km' => 2.7,
            'maps_url' => 'https://maps.google.com/?q=Apotek+Ratulangi+Makassar',
            'status_kerjasama' => 'Mitra Apotek Komunitas',
            'layanan' => 'Resep Dokter, Konseling Farmasi, Alat Kesehatan',
            'lat' => -5.147812,
            'lng' => 119.414920
        ],
        [
            'id_apotek' => 6,
            'nama_apotek' => 'Apotek Kimia Farma Perintis Kemerdekaan',
            'jenis' => 'Jejaring BPJS',
            'alamat' => 'Jl. Perintis Kemerdekaan KM. 10, Tamalanrea Indah, Kec. Tamalanrea, Kota Makassar',
            'kecamatan' => 'Tamalanrea',
            'telepon' => '(0411) 587-111',
            'whatsapp' => '08114422001',
            'jam_buka' => '07:00 - 23:00 WITA',
            'jarak_km' => 4.2,
            'maps_url' => 'https://maps.google.com/?q=Apotek+Kimia+Farma+Perintis+Makassar',
            'status_kerjasama' => 'Apotek Jejaring Resmi BPJS',
            'layanan' => 'Penebusan Resep Luar, Obat Generik & Paten',
            'lat' => -5.132450,
            'lng' => 119.489120
        ]
    ];
}

// Statistik pasien
$totalKunjungan = count($riwayats);

// Inisial Nama Pasien
$namaWords = explode(' ', trim($pasien['nama']));
$inisial = strtoupper(substr($namaWords[0], 0, 1) . (isset($namaWords[1]) ? substr($namaWords[1], 0, 1) : ''));
if (empty($inisial)) $inisial = 'P';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Pasien Digital &bull; Puskesmas Makassar</title>
    <meta name="description" content="Portal Pasien Digital Resmi Puskesmas Makassar. Pendaftaran antrean online mandiri, pemantauan nomor antrean realtime, kartu berobat digital, dan akses riwayat rekam medis.">

    <!-- Google Fonts: Cinzel, Playfair Display, Plus Jakarta Sans & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800;900&family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&family=JetBrains+Mono:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'system-ui', '-apple-system', 'sans-serif'],
                        serif: ['"Cinzel"', 'serif'],
                        heading: ['"Playfair Display"', 'Georgia', 'serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    },
                    colors: {
                        brand: {
                            50: '#ecfdf5',
                            100: '#d1fae5',
                            200: '#a7f3d0',
                            300: '#6ee7b7',
                            400: '#34d399',
                            500: '#10b981',
                            600: '#059669',
                            700: '#047857',
                            800: '#065f46',
                            900: '#064e3b',
                            950: '#032017',
                        },
                        gold: {
                            300: '#fde047',
                            400: '#facc15',
                            500: '#df9f1a',
                            600: '#c78b10',
                            700: '#b88210',
                        }
                    },
                    boxShadow: {
                        'glow': '0 0 25px -5px rgba(223, 159, 26, 0.4)',
                        'glow-lg': '0 0 40px -10px rgba(223, 159, 26, 0.5)',
                        'card': '0 4px 20px -2px rgba(15, 23, 42, 0.05), 0 2px 6px -1px rgba(15, 23, 42, 0.02)',
                        'card-hover': '0 12px 30px -4px rgba(15, 23, 42, 0.1), 0 4px 12px -2px rgba(15, 23, 42, 0.05)',
                    }
                }
            }
        }
    </script>

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root {
            --brand-darkest: #032017;
            --brand-dark: #063b2c;
            --brand-primary: #0a4d3a;
            --brand-gold: #df9f1a;
            --brand-gold-hover: #c78b10;
            --brand-gold-glow: rgba(223, 159, 26, 0.35);
        }

        .font-serif-brand { font-family: 'Cinzel', serif; }
        .font-heading-brand { font-family: 'Playfair Display', Georgia, serif; }

        /* Custom Modern Web Styles — Latar Belakang Khas Puskesmas Makassar */
        html, body {
            margin: 0;
            padding: 0;
            overflow-x: clip;
            overscroll-behavior-y: none;
        }
        body {
            background-color: #032017;
            background-image: 
                radial-gradient(circle at 12% 18%, rgba(16, 185, 129, 0.16) 0%, transparent 42%),
                radial-gradient(circle at 88% 82%, rgba(223, 159, 26, 0.14) 0%, transparent 42%),
                radial-gradient(circle at 50% 45%, rgba(6, 78, 59, 0.35) 0%, transparent 68%),
                linear-gradient(140deg, #021a13 0%, #063b2c 50%, #032017 100%);
            background-attachment: fixed;
            color: #0f172a;
            position: relative;
            -webkit-font-smoothing: antialiased;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image: 
                radial-gradient(rgba(255, 255, 255, 0.05) 1px, transparent 1px),
                radial-gradient(rgba(223, 159, 26, 0.04) 1px, transparent 1px);
            background-size: 32px 32px;
            background-position: 0 0, 16px 16px;
            pointer-events: none;
            z-index: 0;
        }

        /* Glassmorphism Classes */
        .glass-nav {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(226, 232, 240, 0.9);
            box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.03);
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid #e2e8f0;
        }

        /* ── HERO BANNER FOREST GREEN & GOLD PRESTIGE ── */
        .patient-hero-banner {
            background: linear-gradient(135deg, #04281d 0%, #074433 55%, #032017 100%);
            border: 1.5px solid rgba(223, 159, 26, 0.45);
            border-radius: 26px;
            padding: 32px 36px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 50px -12px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }
        .patient-hero-banner::after {
            content: '';
            position: absolute;
            right: -40px;
            top: -40px;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(223, 159, 26, 0.22) 0%, transparent 70%);
            pointer-events: none;
        }
        .patient-hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(223, 159, 26, 0.45);
            padding: 5px 14px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            color: #fef08a;
            letter-spacing: 0.05em;
        }

        /* 4 Stat Badges inside the banner */
        .hero-stat-card {
            background: rgba(0, 0, 0, 0.32);
            border: 1px solid rgba(223, 159, 26, 0.28);
            border-top: 3.5px solid #df9f1a;
            border-radius: 16px;
            padding: 12px 14px;
            backdrop-filter: blur(8px);
            transition: all 0.25s ease;
        }
        .hero-stat-card:hover {
            transform: translateY(-2px);
            border-color: #df9f1a;
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.35);
        }
        .hero-stat-label {
            font-size: 0.65rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #df9f1a;
        }

        /* Gold Action Button & CTA States */
        .btn-gold-action {
            background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%) !important;
            color: #062C1E !important;
            font-weight: 900 !important;
            border: 1px solid rgba(234, 179, 8, 0.4) !important;
            box-shadow: 0 6px 20px rgba(245, 158, 11, 0.35) !important;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .btn-gold-action:hover:not(:disabled) {
            transform: translateY(-2px) !important;
            box-shadow: 0 10px 28px rgba(245, 158, 11, 0.5) !important;
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%) !important;
        }
        .btn-gold-action:disabled {
            background: #e2e8f0 !important;
            color: #94a3b8 !important;
            border: 1px solid #cbd5e1 !important;
            box-shadow: none !important;
            cursor: not-allowed !important;
            transform: none !important;
            opacity: 0.8 !important;
        }

        /* Interactive Polyclinic Card Radio */
        .poli-card {
            background-color: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 1.25rem;
            transition: all 0.24s cubic-bezier(0.16, 1, 0.3, 1);
            outline: none;
        }
        .poli-card:hover {
            transform: translateY(-2px);
            border-color: #10B981;
            box-shadow: 0 10px 24px -6px rgba(6, 44, 30, 0.12);
        }
        .poli-card:focus-visible {
            ring: 3px solid #10B981;
            outline: 2px solid #062C1E;
        }
        .poli-card:has(input:checked) {
            border-color: #062C1E !important;
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 55%, #ffffff 100%) !important;
            box-shadow: 0 0 0 2px #EAB308, 0 12px 28px -6px rgba(6, 44, 30, 0.16) !important;
            transform: translateY(-2px);
        }
        .poli-card:has(input:checked) .poli-title {
            color: #062C1E !important;
        }
        .poli-card:has(input:checked) .poli-desc {
            color: #064e3b !important;
            font-weight: 500 !important;
        }
        .poli-card:has(input:checked) .check-pill {
            background-color: #062C1E !important;
            color: #EAB308 !important;
            border-color: #EAB308 !important;
        }
        .poli-card:has(input:checked) .poli-badge-doc {
            background-color: #d1fae5 !important;
            color: #064e3b !important;
            border-color: #a7f3d0 !important;
        }

        /* Doctor Selection Card Radio */
        .doctor-card {
            background-color: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 1.25rem;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            outline: none;
        }
        .doctor-card:hover {
            transform: translateY(-2px);
            border-color: #10B981;
            box-shadow: 0 10px 22px -4px rgba(6, 44, 30, 0.12);
        }
        .doctor-card:focus-visible {
            ring: 3px solid #10B981;
            outline: 2px solid #062C1E;
        }
        .doctor-card:has(input:checked) {
            border-color: #062C1E !important;
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 55%, #ffffff 100%) !important;
            box-shadow: 0 0 0 2px #EAB308, 0 10px 25px -4px rgba(6, 44, 30, 0.16) !important;
            transform: translateY(-2px);
        }
        .doctor-card:has(input:checked) .doc-name {
            color: #062C1E !important;
        }
        .doctor-card:has(input:checked) .doc-jadwal {
            color: #064e3b !important;
        }
        .doctor-card:has(input:checked) .doc-avatar {
            background: linear-gradient(135deg, #062C1E 0%, #0B3B2A 100%) !important;
            color: #EAB308 !important;
            border-color: #EAB308 !important;
        }
        .doctor-card:has(input:checked) .doc-radio-dot {
            border-color: #062C1E !important;
            background-color: #062C1E !important;
        }
        .doctor-card:has(input:checked) .doc-radio-inner {
            background-color: #EAB308 !important;
        }

        /* Luxury Digital Smartcard KTA Pasien */
        .kta-card {
            background: linear-gradient(135deg, #032017 0%, #063b2c 50%, #04241b 100%);
            position: relative;
            box-shadow: 0 20px 45px -8px rgba(3, 32, 23, 0.5), 0 4px 12px rgba(0, 0, 0, 0.2);
            border: 1.5px solid rgba(223, 159, 26, 0.45);
            border-radius: 24px;
            overflow: hidden;
        }
        .kta-card::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: 
                radial-gradient(circle at 80% 20%, rgba(223, 159, 26, 0.2) 0%, transparent 40%),
                radial-gradient(circle at 20% 80%, rgba(52, 211, 153, 0.2) 0%, transparent 50%);
            pointer-events: none;
        }
        .kta-card::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(45deg, transparent 40%, rgba(223, 159, 26, 0.12) 50%, transparent 60%);
            background-size: 250% 250%;
            pointer-events: none;
            animation: foilShimmer 7s ease infinite;
        }
        @keyframes foilShimmer {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        /* Gold EMV Chip Graphic */
        .emv-chip {
            width: 44px;
            height: 32px;
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 35%, #d97706 70%, #fef3c7 100%);
            border-radius: 6px;
            position: relative;
            box-shadow: inset 0 1px 1px rgba(255, 255, 255, 0.4), 0 2px 4px rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(180, 83, 9, 0.5);
        }
        .emv-chip::after {
            content: '';
            position: absolute;
            top: 25%;
            left: 15%;
            right: 15%;
            bottom: 25%;
            border: 1px solid rgba(120, 53, 15, 0.35);
            border-radius: 3px;
        }

        /* Boarding Pass Ticket Design */
        .ticket-cutout {
            position: relative;
        }
        .ticket-cutout::before, .ticket-cutout::after {
            content: '';
            position: absolute;
            top: 50%;
            width: 22px;
            height: 22px;
            background: #f8fafc;
            border-radius: 50%;
            transform: translateY(-50%);
            z-index: 10;
        }
        .ticket-cutout::before { left: -11px; }
        .ticket-cutout::after { right: -11px; }

        /* Pulse animations */
        @keyframes softPulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.04); opacity: 0.9; }
        }
        .animate-soft-pulse {
            animation: softPulse 2.4s ease-in-out infinite;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 7px; height: 7px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        /* Print styles */
        @media print {
            body { background: #ffffff !important; }
            header, footer, nav, .no-print { display: none !important; }
            #printableSection, #printableSection * { visibility: visible !important; }
            #printableSection {
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                box-shadow: none !important;
                border: 1px dashed #333 !important;
            }
            .print-only-resep {
                display: block !important;
                visibility: visible !important;
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
            }
        }

        /* Leaflet & Pharmacy Directory Styling */
        #mapApotek {
            border-radius: 20px;
            box-shadow: inset 0 2px 8px rgba(0,0,0,0.06);
            z-index: 10 !important;
        }
        .leaflet-popup-content-wrapper {
            border-radius: 16px !important;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.15) !important;
            padding: 4px !important;
        }
        .apotek-item-card {
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .apotek-item-card:hover {
            transform: translateY(-2px);
            border-color: #059669;
            box-shadow: 0 10px 24px -6px rgba(5, 150, 105, 0.15);
        }
    </style>

    <!-- Leaflet CSS & JS for Interactive Pharmacy Maps -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <!-- QRCode JS for E-Prescription Digital Verification -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body class="min-h-screen flex flex-col font-sans text-slate-800">

    <!-- ══════════════════════════════════════════════════════════════════════════
         TOP NAVIGATION BAR (MODERN PUBLIC HEALTH WEBSITE STANDARD)
    ══════════════════════════════════════════════════════════════════════════ -->
    <header class="glass-nav sticky top-0 z-50 transition-all duration-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between min-h-[72px] py-2.5 gap-3 lg:gap-6">

                <!-- Left: Official Brand & Title with Gold Accent -->
                <div class="flex items-center gap-3 flex-shrink-0">
                    <div class="w-11 h-11 rounded-2xl bg-white p-1 border-2 border-amber-500/80 shadow-md shadow-amber-500/15 flex-shrink-0 flex items-center justify-center">
                        <img src="../assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" class="w-full h-full object-contain">
                    </div>
                    <div class="flex-shrink-0">
                        <div class="flex items-center gap-2">
                            <span class="font-serif-brand font-black text-slate-900 tracking-wide text-sm sm:text-base whitespace-nowrap leading-none">PUSKESMAS MAKASSAR</span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-black bg-emerald-950 text-amber-400 border border-amber-500/40 shadow-xs whitespace-nowrap leading-none">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                PORTAL PASIEN
                            </span>
                        </div>
                        <p class="text-[10px] font-semibold text-slate-500 tracking-wide mt-1.5 flex items-center gap-1.5 whitespace-nowrap leading-none">
                            <span>Dinas Kesehatan Kota Makassar</span>
                            <span class="text-amber-500 font-bold">&bull;</span>
                            <span class="text-emerald-800 font-bold">Akreditasi Paripurna</span>
                        </p>
                    </div>
                </div>


                <!-- Right: Live Clock, Patient Profile & Logout -->
                <div class="flex items-center gap-2 sm:gap-2.5 flex-shrink-0">
                    <!-- Live Digital Clock -->
                    <div class="hidden md:flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100/90 border border-slate-200 text-xs font-extrabold text-slate-700 whitespace-nowrap flex-shrink-0">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                        <span id="liveTimeWidget" class="font-mono leading-none"><?= date('H:i') ?> WITA</span>
                    </div>

                    <!-- Patient Pill (Prestige Green & Gold Avatar) -->
                    <div class="flex items-center gap-2.5 pl-1.5 pr-3 py-1.5 rounded-2xl bg-white border border-slate-200/90 shadow-xs whitespace-nowrap flex-shrink-0">
                        <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-emerald-950 via-emerald-800 to-emerald-900 text-amber-400 border border-amber-500/50 font-black flex items-center justify-center text-xs shadow-xs flex-shrink-0">
                            <?= $inisial ?>
                        </div>
                        <div class="text-left hidden sm:block flex-shrink-0 leading-tight">
                            <div class="text-xs font-extrabold text-slate-800 max-w-[120px] truncate"><?= htmlspecialchars($pasien['nama']) ?></div>
                            <div class="text-[10px] font-mono font-bold text-amber-700 mt-0.5">RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?></div>
                        </div>
                    </div>

                    <!-- Logout Button -->
                    <a href="../logout.php"
                       onclick="return confirm('Apakah Anda yakin ingin keluar dari akun Portal Pasien?')"
                       class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-xs font-bold transition-all shadow-xs whitespace-nowrap flex-shrink-0 cursor-pointer"
                       title="Keluar dari akun">
                        <i class="bi bi-box-arrow-right text-xs"></i>
                        <span class="hidden sm:inline">Keluar</span>
                    </a>
                </div>

            </div>
        </div>
    </header>

    <!-- ══════════════════════════════════════════════════════════════════════════
         MAIN CONTENT AREA
    ══════════════════════════════════════════════════════════════════════════ -->
    <main class="relative z-10 flex-grow max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-3 space-y-6">

        <!-- ── HERO GREETING BANNER (FOREST GREEN & GOLD PRESTIGE) ── -->
        <div class="patient-hero-banner">
            <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <!-- Text Header -->
                <div class="space-y-3 max-w-2xl">
                    <div class="patient-hero-badge">
                        <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                        <span> &amp; ANTREAN RAWAT JALAN MANDIRI</span>
                    </div>
                    <h1 class="font-serif-brand text-2xl sm:text-3xl lg:text-4xl font-black tracking-wide text-white leading-tight">
                        Selamat Datang, <span class="text-amber-400"><?= htmlspecialchars($pasien['nama']) ?></span>
                    </h1>
                    <p class="text-sm text-emerald-100/90 leading-relaxed max-w-xl font-normal">
                        Daftarkan antrean rawat jalan secara mandiri, pantau panggilan tiket realtime dari rumah, serta akses rekam medis digital Anda dengan aman dan cepat.
                    </p>
                    <div class="flex items-center gap-3 pt-2 text-xs text-emerald-200 font-bold flex-wrap">
                        <span class="flex items-center gap-1.5"><i class="bi bi-clock-fill text-amber-400"></i> Loket: 07:30 - 15:30 WITA</span>
                        <span>&bull;</span>
                        <span class="flex items-center gap-1.5"><i class="bi bi-shield-check text-amber-400"></i> Terhubung Rekam Medis Digital</span>
                        <span>&bull;</span>
                        <span class="flex items-center gap-1.5"><i class="bi bi-broadcast text-emerald-400 animate-pulse"></i> Notifikasi Suara Aktif</span>
                    </div>
                </div>

                <!-- 4 Quick Stat Badges with Gold Accent -->
                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-2 gap-3 flex-shrink-0">
                    <!-- Stat 1: Nomor RM -->
                    <div class="hero-stat-card min-w-[140px]">
                        <span class="hero-stat-label block">No. Rekam Medis</span>
                        <div class="font-mono text-base font-black text-amber-300 mt-1">RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?></div>
                        <span class="text-[10px] text-emerald-300 mt-1.5 flex items-center gap-1"><i class="bi bi-check2-circle text-amber-400"></i> Terdaftar Aktif</span>
                    </div>

                    <!-- Stat 2: Antrean Hari Ini -->
                    <div class="hero-stat-card min-w-[140px]">
                        <span class="hero-stat-label block">Tiket Hari Ini</span>
                        <div class="text-base font-black text-white mt-1">
                            <?= $antreanAktif ? '#' . str_pad($antreanAktif['no_antrean'], 3, '0', STR_PAD_LEFT) : 'Belum Ada' ?>
                        </div>
                        <span class="text-[10px] <?= $antreanAktif ? 'text-amber-300 font-extrabold' : 'text-slate-300' ?> mt-1.5 flex items-center gap-1">
                            <i class="bi <?= $antreanAktif ? 'bi-ticket-detailed-fill text-amber-400' : 'bi-dash-circle' ?>"></i>
                            <?= $antreanAktif ? $antreanAktif['status'] : 'Tersedia' ?>
                        </span>
                    </div>

                    <!-- Stat 3: Total Kunjungan -->
                    <div class="hero-stat-card min-w-[140px]">
                        <span class="hero-stat-label block">Riwayat Periksa</span>
                        <div class="text-base font-black text-white mt-1"><?= $totalKunjungan ?> Kali</div>
                        <span class="text-[10px] text-emerald-300 mt-1.5 flex items-center gap-1"><i class="bi bi-archive text-amber-400"></i> Arsip EMR</span>
                    </div>

                    <!-- Stat 4: NIK -->
                    <div class="hero-stat-card min-w-[140px]">
                        <span class="hero-stat-label block">Identitas NIK</span>
                        <div class="font-mono text-xs font-bold text-white mt-1 truncate max-w-[130px]"><?= htmlspecialchars($pasien['nik']) ?></div>
                        <span class="text-[10px] text-emerald-300 mt-1.5 flex items-center gap-1"><i class="bi bi-patch-check-fill text-amber-400"></i> Valid Dukcapil</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── NOTIFICATION ALERTS ── -->
        <?php if ($msg_error): ?>
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start justify-between shadow-xs transition-all">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0 text-lg">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                </div>
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wide text-rose-900">Perhatian</h4>
                    <p class="text-xs font-medium text-rose-700 mt-0.5"><?= htmlspecialchars($msg_error) ?></p>
                </div>
            </div>
            <button onclick="this.parentElement.remove()" class="text-rose-400 hover:text-rose-700 text-lg p-1">&times;</button>
        </div>
        <?php endif; ?>

        <?php if ($msg_success): ?>
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-start justify-between shadow-xs transition-all">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0 text-lg">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
                <div>
                    <h4 class="text-xs font-bold uppercase tracking-wide text-emerald-900">Berhasil</h4>
                    <p class="text-xs font-medium text-emerald-700 mt-0.5"><?= htmlspecialchars($msg_success) ?></p>
                </div>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-emerald-700 text-lg p-1">&times;</button>
        </div>
        <?php endif; ?>

        <!-- ── MAIN SECTION: ANTREAN & KARTU PASIEN ── -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">

            <!-- ══════════════════════════════════════════════════════════════════
                 KOLOM KIRI: TIKET ANTREAN AKTIF ATAU FORM AMBIL ANTREAN
            ══════════════════════════════════════════════════════════════════ -->
            <div class="lg:col-span-7 space-y-6" id="ambilAntreanSec">

                <?php if ($antreanAktif): ?>
                <!-- ── KONDISI 1: PASIEN SUDAH MEMILIKI TIKET HARI INI (DIGITAL BOARDING PASS) ── -->
                <div id="printableSection" class="glass-card rounded-3xl overflow-hidden shadow-card border border-slate-200/80">
                    <!-- Ticket Header Banner -->
                    <div class="bg-gradient-to-r from-[#032017] via-[#063b2c] to-[#04241b] text-white p-6 sm:p-7 relative overflow-hidden border-b border-amber-400/25">
                        <div class="absolute -right-10 -bottom-10 w-36 h-36 rounded-full bg-amber-400/10 blur-2xl"></div>
                        <div class="flex items-center justify-between relative z-10">
                            <div class="flex items-center gap-3.5">
                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-400/20 to-emerald-500/10 backdrop-blur-md flex items-center justify-center text-2xl border border-amber-400/40 text-amber-300 shadow-md">
                                    <i class="bi bi-ticket-detailed-fill"></i>
                                </div>
                                <div>
                                    <span class="text-[10px] font-black uppercase tracking-[0.2em] text-amber-400">Karcis Antrean Poliklinik</span>
                                    <h3 class="text-xl sm:text-2xl font-serif-brand font-black text-white tracking-tight"><?= htmlspecialchars($antreanAktif['nama_poli']) ?></h3>
                                    <p class="text-xs text-emerald-100/80 font-medium mt-0.5">
                                        <i class="bi bi-calendar3 mr-1 text-amber-400"></i> <?= date('d F Y', strtotime($antreanAktif['tanggal'])) ?> &bull; Puskesmas Makassar
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-black bg-gradient-to-r from-amber-400 to-amber-500 text-slate-950 shadow-md shadow-amber-500/20">
                                    <span class="w-2 h-2 rounded-full bg-slate-950 animate-ping"></span>
                                    HARI INI
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Cutout Notch Strip -->
                    <div class="ticket-cutout bg-slate-100 h-4 border-y border-dashed border-slate-200 relative"></div>

                    <!-- Ticket Core Body -->
                    <div class="p-6 sm:p-8 space-y-6 text-center">

                        <!-- Dokter Badge -->
                        <?php if (!empty($antreanAktif['nama_dokter'])): ?>
                        <div class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-slate-50 border border-slate-200/80 text-xs font-bold text-slate-700">
                            <div class="w-5 h-5 rounded-md bg-brand-100 text-brand-700 flex items-center justify-center text-[10px]">
                                <i class="bi bi-person-badge-fill"></i>
                            </div>
                            <span>Dokter DPJP: <strong><?= htmlspecialchars($antreanAktif['nama_dokter']) ?></strong></span>
                            <?php if (!empty($antreanAktif['jadwal_dokter'])): ?>
                            <span class="text-slate-400 font-normal">| <?= htmlspecialchars($antreanAktif['jadwal_dokter']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Big Queue Number Display -->
                        <div class="py-2">
                            <span class="text-[11px] font-extrabold uppercase text-slate-400 tracking-[0.2em] block mb-2">Nomor Antrean Anda</span>
                            <div class="font-mono text-6xl sm:text-7xl font-black text-brand-700 tracking-tight drop-shadow-xs">
                                <?= str_pad($antreanAktif['no_antrean'], 3, '0', STR_PAD_LEFT) ?>
                            </div>
                            <div class="mt-4" id="liveStatusBadgeContainer">
                                <?php if ($antreanAktif['status'] === 'Menunggu'): ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-amber-50 border border-amber-200 text-amber-800 shadow-xs">
                                        <i class="bi bi-hourglass-split text-amber-600 animate-spin" style="animation-duration: 3s;"></i>
                                        Menunggu Giliran Panggilan Poli
                                    </span>
                                <?php elseif ($antreanAktif['status'] === 'Diperiksa'): ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-blue-50 border border-blue-200 text-blue-800 shadow-xs animate-pulse">
                                        <i class="bi bi-broadcast text-blue-600 animate-pulse"></i>
                                        Sedang Dipanggil / Diperiksa di Ruang Poli
                                    </span>
                                <?php elseif ($antreanAktif['status'] === 'Menunggu Obat'): ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-xs">
                                        <i class="bi bi-clipboard2-check text-emerald-600"></i>
                                        Resep Diterima di Farmasi (Menunggu Penyiapan Obat)
                                    </span>
                                <?php elseif ($antreanAktif['status'] === 'Sedang Diracik'): ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-sky-100 border border-sky-300 text-sky-900 shadow-xs animate-pulse">
                                        <i class="bi bi-mortarboard-fill text-sky-600"></i>
                                        Obat Sedang Diracik oleh Petugas Apotik
                                    </span>
                                <?php elseif ($antreanAktif['status'] === 'Siap Diambil'): ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-green-100 border border-green-300 text-green-900 shadow-xs animate-bounce">
                                        <i class="bi bi-megaphone-fill text-green-700"></i>
                                        Obat Siap Diambil di Loket 3 Apotek!
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-slate-100 border border-slate-200 text-slate-800 shadow-xs">
                                        <?= htmlspecialchars($antreanAktif['status']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Real-time Queue Board (4 Stat Boxes) -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-left">
                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Sedang Dilayani</span>
                                <div class="font-mono text-xl sm:text-2xl font-black text-slate-800 mt-1" id="liveSedangDilayani">
                                    <?= $antreanSedangDipanggil > 0 ? '#' . str_pad($antreanSedangDipanggil, 3, '0', STR_PAD_LEFT) : '—' ?>
                                </div>
                                <span class="text-[10px] text-slate-500 mt-0.5 block">Di ruang periksa</span>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200/80">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-brand-700 block">Sisa di Depan</span>
                                <div class="font-mono text-xl sm:text-2xl font-black text-brand-800 mt-1" id="liveSisaDiDepan">
                                    <?= $sisaAntreanDiDepan ?> <span class="text-xs font-normal text-slate-500">orang</span>
                                </div>
                                <span class="text-[10px] text-brand-600 mt-0.5 block">Menunggu giliran</span>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Estimasi Tunggu</span>
                                <div class="font-mono text-xl sm:text-2xl font-black text-slate-800 mt-1" id="liveEstimasiTunggu">
                                    ~<?= $estimasiTungguMenit ?> <span class="text-xs font-normal text-slate-500">mnt</span>
                                </div>
                                <span class="text-[10px] text-slate-500 mt-0.5 block">Berdasarkan rerata</span>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Total Pasien</span>
                                <div class="font-mono text-xl sm:text-2xl font-black text-slate-800 mt-1" id="liveTotalMenunggu">
                                    <?= $totalMenungguPoli ?> <span class="text-xs font-normal text-slate-500">org</span>
                                </div>
                                <span class="text-[10px] text-slate-500 mt-0.5 block">Di <?= htmlspecialchars($antreanAktif['nama_poli']) ?></span>
                            </div>
                        </div>

                        <!-- QR Code Tiket Digital + Barcode Strip -->
                        <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center gap-4">
                            <!-- QR Code -->
                            <div class="flex flex-col items-center gap-1">
                                <div id="qrCodeTicket" class="rounded-xl overflow-hidden border-2 border-slate-200 p-1 bg-white shadow-sm"></div>
                                <span class="text-[9px] text-slate-400 font-bold tracking-widest uppercase">Scan untuk verifikasi</span>
                            </div>
                            <!-- Info Barcode Teks -->
                            <div class="flex-1 text-center sm:text-left">
                                <div class="font-mono text-xs text-slate-300 tracking-[0.3em] font-bold select-none hidden sm:block">
                                    ||||| ||| |||| || ||||||| ||| |||| ||||| |||
                                </div>
                                <span class="font-mono text-[10px] text-slate-400 mt-1 block">
                                    PKM-MKS-<?= date('Ymd') ?>-<?= str_pad($antreanAktif['id_antrean'], 5, '0', STR_PAD_LEFT) ?>
                                </span>
                                <span class="text-[10px] text-slate-400 block mt-1">
                                    <i class="bi bi-shield-check text-emerald-500"></i>
                                    Tiket resmi Puskesmas Makassar — <?= date('d/m/Y H:i') ?> WITA
                                </span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex flex-wrap items-center justify-center gap-3 pt-2 no-print">
                            <button onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-brand-700 to-emerald-600 text-white font-bold text-xs shadow-md shadow-brand-700/20 hover:from-brand-800 hover:to-emerald-700 transition-all flex items-center gap-2">
                                <i class="bi bi-printer-fill"></i> Cetak Tiket Fisik
                            </button>
                            <button onclick="location.reload()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all flex items-center gap-2">
                                <i class="bi bi-arrow-clockwise"></i> Perbarui Status
                            </button>

                            <?php if ($antreanAktif['status'] === 'Menunggu'): ?>
                            <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan nomor antrean ini? Anda dapat mengambil antrean baru setelahnya.');" class="inline">
                                <input type="hidden" name="id_antrean" value="<?= $antreanAktif['id_antrean'] ?>">
                                <button type="submit" name="batal_antrean" class="px-4 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-xs font-bold transition-all flex items-center gap-2">
                                    <i class="bi bi-x-circle-fill"></i> Batalkan Tiket
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>

                <?php else: ?>
                <!-- ── KONDISI 2: PASIEN BELUM MEMILIKI ANTREAN (FORMULIR PENDAFTARAN MODERN) ── -->

                <?php if ($antreanSelesaiHariIni): ?>
                <!-- BANNER NOTIFIKASI PEMERIKSAAN HARI INI SELESAI & RESEP TERSEDIA -->
                <div class="glass-card rounded-3xl p-6 sm:p-7 border border-emerald-300 bg-gradient-to-r from-emerald-600 via-teal-700 to-emerald-800 text-white shadow-xl shadow-emerald-900/15 relative overflow-hidden">
                    <div class="absolute -right-8 -bottom-8 w-32 h-32 rounded-full bg-white/10 blur-xl pointer-events-none"></div>
                    <div class="flex items-start gap-4 relative z-10">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 backdrop-blur-md border border-white/30 flex items-center justify-center text-2xl flex-shrink-0 shadow-md">
                            <i class="bi bi-prescription2"></i>
                        </div>
                        <div class="space-y-2 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-white text-emerald-900 shadow-xs">
                                    <i class="bi bi-check-circle-fill text-emerald-600 mr-1"></i> Pemeriksaan Hari Ini Selesai
                                </span>
                                <span class="text-xs text-emerald-100 font-medium">&bull; <?= htmlspecialchars($antreanSelesaiHariIni['nama_poli']) ?></span>
                            </div>
                            <h3 class="text-base sm:text-lg font-black text-white tracking-tight leading-snug">
                                Resep Obat Elektronik Anda Telah Diterbitkan Dokter!
                            </h3>
                            <p class="text-xs text-emerald-100/90 leading-relaxed">
                                Pemeriksaan oleh <strong><?= htmlspecialchars($antreanSelesaiHariIni['nama_dokter']) ?></strong> telah selesai. Resep Anda otomatis masuk ke antrean <strong>Instalasi Farmasi / Apotek</strong> untuk penyiapan obat.
                            </p>
                            <div class="pt-2 flex flex-wrap items-center gap-2.5">
                                <button type="button" onclick="bukaModalCariApotek()" class="px-4 py-2 rounded-xl bg-white text-emerald-900 font-extrabold text-xs shadow-md hover:bg-emerald-50 transition-all inline-flex items-center gap-1.5 cursor-pointer">
                                    <i class="bi bi-geo-alt-fill text-emerald-700"></i> Cari Apotek Terdekat
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="glass-card rounded-3xl p-6 space-y-5 shadow-card border border-slate-200/80">
                    
                    <!-- Section Title & Badge with Gold Theme -->
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 shadow-xs">
                                <i class="bi bi-ticket-perforated-fill text-[#EAB308]"></i> PENDAFTARAN ONLINE MANDIRI
                            </span>
                            <h2 class="font-serif-brand text-xl sm:text-2xl font-black text-slate-900 mt-2.5 tracking-wide">
                                Ambil Nomor Antrean Hari Ini
                            </h2>
                            <p class="text-xs sm:text-sm text-slate-500 mt-1 leading-relaxed">
                                Silakan pilih Poliklinik tujuan dan Dokter Pemeriksa untuk menerbitkan tiket antrean berobat digital secara instan.
                            </p>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-[#EAB308] to-[#F59E0B] text-[#062C1E] flex items-center justify-center text-xl shadow-md shadow-amber-500/25 flex-shrink-0 font-black">
                            <i class="bi bi-clipboard2-pulse-fill"></i>
                        </div>
                    </div>

                    <!-- Step Tracker (Alur Visual 3 Langkah) -->
                    <div class="p-3.5 sm:p-4 rounded-2xl bg-slate-50/90 border border-slate-200/90 shadow-2xs">
                        <div class="flex items-center justify-between text-xs font-black tracking-wide">
                            <!-- Step 1 -->
                            <div class="flex items-center gap-2" id="stepIndicator1">
                                <span class="w-7 h-7 rounded-xl bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center font-bold text-xs shadow-xs transition-all" id="stepNumber1">1</span>
                                <div class="text-left">
                                    <span class="text-[10px] uppercase font-bold text-emerald-800 tracking-wider block">Langkah 1</span>
                                    <span class="text-xs font-black text-slate-800">Pilih Poli</span>
                                </div>
                            </div>

                            <div class="flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 transition-colors duration-300" id="stepConnector1"></div>

                            <!-- Step 2 -->
                            <div class="flex items-center gap-2 opacity-50 transition-all duration-300" id="stepIndicator2">
                                <span class="w-7 h-7 rounded-xl bg-slate-200 text-slate-600 flex items-center justify-center font-bold text-xs transition-all" id="stepNumber2">2</span>
                                <div class="text-left">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block">Langkah 2</span>
                                    <span class="text-xs font-black text-slate-600" id="stepLabel2">Pilih Dokter</span>
                                </div>
                            </div>

                            <div class="flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 transition-colors duration-300" id="stepConnector2"></div>

                            <!-- Step 3 -->
                            <div class="flex items-center gap-2 opacity-50 transition-all duration-300" id="stepIndicator3">
                                <span class="w-7 h-7 rounded-xl bg-slate-200 text-slate-600 flex items-center justify-center font-bold text-xs transition-all" id="stepNumber3">3</span>
                                <div class="text-left">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block">Langkah 3</span>
                                    <span class="text-xs font-black text-slate-600" id="stepLabel3">Konfirmasi</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="" class="space-y-6" id="formAmbilAntrean">

                        <!-- ═══ LANGKAH 1: PILIH POLIKLINIK TUJUAN ═══ -->
                        <div class="space-y-3.5">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <label class="text-xs font-black uppercase text-slate-800 tracking-wider flex items-center gap-2">
                                    <span class="w-5 h-5 rounded-full bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center text-[10px] font-black">1</span>
                                    <span>Pilih Poliklinik Tujuan</span>
                                    <span class="text-rose-500">*</span>
                                </label>
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-emerald-800 bg-emerald-50 px-3 py-1 rounded-full border border-emerald-200/90 shadow-2xs">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                    3 Poliklinik Siap Melayani
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5" role="radiogroup" aria-label="Pilihan Poliklinik Tujuan">
                                <?php
                                $poliMeta = [
                                    'Poli Gigi' => [
                                        'icon' => 'bi-emoji-smile-fill',
                                        'desc' => 'Perawatan gigi, tambal, scaling & cabut',
                                        'color' => 'text-teal-700',
                                        'bg' => 'bg-teal-50',
                                        'border' => 'border-teal-200',
                                        'default_doc' => '2 Dokter Praktik'
                                    ],
                                    'Poli KIA' => [
                                        'icon' => 'bi-gender-female',
                                        'desc' => 'Kesehatan ibu hamil, balita & imunisasi',
                                        'color' => 'text-rose-700',
                                        'bg' => 'bg-rose-50',
                                        'border' => 'border-rose-200',
                                        'default_doc' => '1 Dokter Praktik'
                                    ],
                                    'Poli KIA/Anak' => [
                                        'icon' => 'bi-gender-female',
                                        'desc' => 'Kesehatan ibu hamil, balita & imunisasi',
                                        'color' => 'text-rose-700',
                                        'bg' => 'bg-rose-50',
                                        'border' => 'border-rose-200',
                                        'default_doc' => '1 Dokter Praktik'
                                    ],
                                    'Poli Umum' => [
                                        'icon' => 'bi-heart-pulse-fill',
                                        'desc' => 'Pemeriksaan kesehatan umum & keluhan harian',
                                        'color' => 'text-emerald-700',
                                        'bg' => 'bg-emerald-50',
                                        'border' => 'border-emerald-200',
                                        'default_doc' => '2 Dokter Praktik'
                                    ],
                                    'Poli Lansia' => [
                                        'icon' => 'bi-person-heart',
                                        'desc' => 'Layanan geriatri khusus usia 60 tahun ke atas',
                                        'color' => 'text-purple-700',
                                        'bg' => 'bg-purple-50',
                                        'border' => 'border-purple-200',
                                        'default_doc' => '1 Dokter Praktik'
                                    ],
                                    'Poli Gizi' => [
                                        'icon' => 'bi-apple',
                                        'desc' => 'Konsultasi gizi, diet klinis & stunting',
                                        'color' => 'text-amber-700',
                                        'bg' => 'bg-amber-50',
                                        'border' => 'border-amber-200',
                                        'default_doc' => '1 Dokter Praktik'
                                    ],
                                ];

                                foreach ($polis as $pl):
                                    $meta = $poliMeta[$pl['nama_poli']] ?? [
                                        'icon' => 'bi-hospital-fill',
                                        'desc' => 'Pemeriksaan kesehatan umum & keluhan harian',
                                        'color' => 'text-emerald-700',
                                        'bg' => 'bg-emerald-50',
                                        'border' => 'border-emerald-200',
                                        'default_doc' => '2 Dokter Praktik'
                                    ];
                                    $jmlDok = !empty($pl['total_dokter']) ? $pl['total_dokter'] . ' Dokter Praktik' : ($meta['default_doc'] ?? '2 Dokter Praktik');
                                ?>
                                <label class="poli-card relative flex flex-col justify-between p-4 cursor-pointer select-none group"
                                       role="radio"
                                       tabindex="0"
                                       aria-checked="false"
                                       onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault(); const inp=this.querySelector('input'); inp.checked=true; inp.dispatchEvent(new Event('change'));}">
                                    <input type="radio" name="id_poli" value="<?= $pl['id_poli'] ?>" required class="sr-only" onchange="handlePilihPoli(<?= $pl['id_poli'] ?>, '<?= htmlspecialchars(addslashes($pl['nama_poli'])) ?>')">
                                    <div>
                                        <div class="flex items-start justify-between gap-3 mb-2.5">
                                            <div class="w-11 h-11 rounded-2xl <?= $meta['bg'] ?> <?= $meta['border'] ?> border flex items-center justify-center text-xl <?= $meta['color'] ?> flex-shrink-0 shadow-2xs group-hover:scale-105 transition-transform">
                                                <i class="bi <?= $meta['icon'] ?>"></i>
                                            </div>
                                            <div class="check-pill w-6 h-6 rounded-full border-2 border-slate-300 text-transparent flex items-center justify-center text-xs transition-all flex-shrink-0">
                                                <i class="bi bi-check-lg font-black"></i>
                                            </div>
                                        </div>
                                        <h4 class="poli-title font-black text-slate-900 text-sm tracking-tight transition-colors"><?= htmlspecialchars($pl['nama_poli']) ?></h4>
                                        <!-- Teks deskripsi penuh tanpa terpotong "..." -->
                                        <p class="poli-desc text-xs text-slate-500 mt-1 leading-relaxed font-normal transition-colors"><?= $meta['desc'] ?></p>
                                    </div>
                                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-1.5 text-[10.5px]">
                                        <span class="poli-badge-doc inline-flex items-center gap-1 font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200/80 transition-colors whitespace-nowrap">
                                            <i class="bi bi-person-badge-fill text-amber-500"></i>
                                            <span class="tabular-nums font-semibold"><?= $jmlDok ?></span>
                                        </span>
                                        <span class="text-[10px] font-bold text-emerald-700 flex items-center gap-1 whitespace-nowrap flex-shrink-0">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Buka
                                        </span>
                                    </div>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- ═══ LANGKAH 2: PILIH DOKTER PEMERIKSA (DPJP) ═══ -->
                        <div id="sectionPilihDokter" class="hidden space-y-3.5 pt-4 border-t border-slate-100">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <label class="text-xs font-black uppercase text-slate-800 tracking-wider flex items-center gap-2">
                                    <span class="w-5 h-5 rounded-full bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center text-[10px] font-black">2</span>
                                    <span>Pilih Dokter Praktik (DPJP)</span>
                                    <span class="text-rose-500">*</span>
                                </label>
                                <span id="badgeJumlahDokter" class="text-[11px] font-extrabold px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 shadow-2xs"></span>
                            </div>

                            <!-- Kotak Panduan Pemilihan Dokter (Terpisah Visual) -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 text-xs text-slate-600 flex items-center gap-2.5 shadow-2xs">
                                <div class="w-7 h-7 rounded-xl bg-emerald-100 text-[#062C1E] flex items-center justify-center flex-shrink-0 text-sm">
                                    <i class="bi bi-info-circle-fill text-emerald-700"></i>
                                </div>
                                <span class="leading-relaxed">Pilih salah satu dokter DPJP di bawah ini yang akan melayani konsultasi dan pemeriksaan Anda di ruang poliklinik.</span>
                            </div>

                            <!-- List dokter dinamis via JS -->
                            <div id="containerListDokter" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5" role="radiogroup" aria-label="Pilihan Dokter Praktik"></div>
                        </div>

                        <!-- Hint jika belum memilih poli -->
                        <div id="hintPilihPoliDulu" class="p-4 rounded-2xl bg-emerald-50/60 border border-emerald-200/80 text-slate-700 text-xs flex items-center gap-3.5 shadow-2xs">
                            <div class="w-10 h-10 rounded-2xl bg-emerald-100 text-[#062C1E] flex items-center justify-center flex-shrink-0 text-lg font-bold shadow-2xs">
                                <i class="bi bi-arrow-up-circle-fill text-emerald-700"></i>
                            </div>
                            <div class="leading-relaxed">
                                <strong class="text-emerald-950 font-bold block mb-0.5">Langkah Berikutnya:</strong>
                                Silakan klik salah satu <strong>Poliklinik Tujuan</strong> di atas untuk memunculkan jadwal dan dokter yang bertugas hari ini.
                            </div>
                        </div>

                        <!-- ═══ LANGKAH 3: RINGKASAN & KONFIRMASI ═══ -->
                        <div id="sectionKonfirmasi" class="hidden space-y-4 pt-4 border-t border-slate-100">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-black uppercase text-slate-800 tracking-wider flex items-center gap-2">
                                    <span class="w-5 h-5 rounded-full bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center text-[10px] font-black">3</span>
                                    <span>Ringkasan &amp; Konfirmasi Pendaftaran</span>
                                </label>
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-amber-800 bg-amber-50 px-3 py-1 rounded-full border border-amber-200 shadow-2xs">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Siap Diterbitkan
                                </span>
                            </div>

                            <!-- Ringkasan Pilihan Card Deep Forest Green & Gold -->
                            <div class="p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-[#062C1E] via-[#0B3B2A] to-[#04241b] text-white border border-[#EAB308]/50 shadow-md space-y-3 relative overflow-hidden">
                                <div class="absolute -right-6 -bottom-6 w-28 h-28 rounded-full bg-amber-400/10 blur-xl pointer-events-none"></div>
                                <div class="flex items-start justify-between flex-wrap gap-3 relative z-10">
                                    <div>
                                        <span class="text-[10px] font-black uppercase tracking-[0.16em] text-[#EAB308] block">RINGKASAN TUJUAN LAYANAN</span>
                                        <div class="font-serif-brand text-base sm:text-lg font-black text-white mt-0.5" id="summaryTujuanText">Poli Umum &bull; dr. Budi Santoso</div>
                                        <div class="text-xs text-emerald-200 mt-1 flex items-center gap-2 flex-wrap">
                                            <span><i class="bi bi-calendar-check mr-1 text-[#EAB308]"></i> Hari Ini: <strong>21 November 2026</strong></span>
                                            <span>&bull;</span>
                                            <span id="summaryJadwalText"><i class="bi bi-clock-history mr-1 text-[#EAB308]"></i> 08:00 - 14:00 WITA</span>
                                        </div>
                                    </div>
                                    <div class="px-3 py-1.5 rounded-xl bg-gradient-to-r from-[#EAB308] to-[#F59E0B] text-[#062C1E] text-xs font-black flex items-center gap-1.5 shadow-sm">
                                        <span class="w-2 h-2 rounded-full bg-[#062C1E] animate-ping"></span>
                                        <span>Loket Buka 07:30 - 14:00</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kotak Informasi & Ketentuan Kedatangan (Terpisah Visual) -->
                        <div class="p-4 sm:p-4.5 rounded-2xl bg-amber-50/90 border border-amber-200/90 flex items-start gap-3.5 shadow-2xs">
                            <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center flex-shrink-0 text-base mt-0.5">
                                <i class="bi bi-shield-exclamation text-amber-700"></i>
                            </div>
                            <div class="text-xs text-amber-950 leading-relaxed">
                                <strong class="font-black text-amber-900 block mb-0.5">Ketentuan Layanan Antrean:</strong>
                                Pastikan Anda tiba di Puskesmas sebelum jam loket selesai. Nomor tiket hanya berlaku untuk hari ini (<strong>21 November 2026</strong>). Harap bawa Kartu Identitas (KTP/KK) atau tunjukkan <strong>Kartu Pasien Digital</strong> Anda saat dipanggil.
                            </div>
                        </div>

                        <!-- Submit Button Gold Prestige dengan State Disabled / Active -->
                        <button type="submit" name="ambil_antrean" id="btnSubmitAntrean" disabled
                                class="btn-gold-action w-full py-4 rounded-2xl font-black text-sm sm:text-base tracking-wide flex items-center justify-center gap-2.5 transition-all duration-200 active:scale-[0.99]">
                            <i class="bi bi-ticket-detailed-fill text-lg"></i>
                            <span id="btnSubmitText">Pilih Poliklinik &amp; Dokter Terlebih Dahulu</span>
                        </button>

                    </form>
                </div>
                <?php endif; ?>

            </div>

            <!-- ══════════════════════════════════════════════════════════════════
                 KOLOM KANAN: KARTU PASIEN DIGITAL (KTA) & JAM OPERASIONAL
            ══════════════════════════════════════════════════════════════════ -->
            <div class="lg:col-span-5 space-y-6" id="kartuPasienSec">

                <!-- ── KARTU IDENTITAS PASIEN ELEKTRONIK (KTA DIGITAL) ── -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between px-1">
                        <div class="flex items-center gap-2">
                            <i class="bi bi-person-vcard-fill text-amber-400 text-base"></i>
                            <h3 class="text-sm font-extrabold uppercase tracking-wider text-white">Kartu Pasien Digital (KTA)</h3>
                        </div>
                        <button onclick="cetakKTA()" class="text-xs font-bold text-amber-300 hover:text-amber-200 hover:underline flex items-center gap-1 cursor-pointer">
                            <i class="bi bi-printer"></i> Cetak Kartu
                        </button>
                    </div>

                    <!-- Authentic Luxury Health ID Card -->
                    <div id="ktaCardToPrint" class="kta-card p-6 sm:p-7 text-white select-none relative overflow-hidden border border-amber-400/40 shadow-2xl">
                        <!-- Top Header: Puskesmas Seal & Chip -->
                        <div class="flex items-center justify-between mb-5 relative z-10">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-amber-400/20 to-emerald-500/10 backdrop-blur-md border border-amber-400/40 p-1.5 flex items-center justify-center shadow-xs">
                                    <img src="../assets/img/logo_puskesmas.svg" alt="Seal" class="w-full h-full object-contain brightness-0 invert">
                                </div>
                                <div>
                                    <div class="text-[11px] font-serif-brand font-black uppercase tracking-[0.16em] text-white">PUSKESMAS MAKASSAR</div>
                                    <div class="text-[9px] font-bold text-amber-400/90 tracking-wider">KARTU TANDA PASIEN ELEKTRONIK</div>
                                </div>
                            </div>
                            <!-- Gold EMV Smart Chip -->
                            <div class="emv-chip flex items-center justify-center shadow-md">
                                <i class="bi bi-reception-4 text-amber-950/50 text-[10px]"></i>
                            </div>
                        </div>

                        <!-- Card Decorative Horizontal Foil Line -->
                        <div class="h-[1.5px] w-full bg-gradient-to-r from-transparent via-amber-400/60 to-transparent mb-5 relative z-10"></div>

                        <!-- Patient Name & Rekam Medis -->
                        <div class="relative z-10 space-y-1 mb-4">
                            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-amber-400/90">NAMA LENGKAP PASIEN</span>
                            <h2 class="text-xl sm:text-2xl font-serif-brand font-black tracking-tight text-white uppercase drop-shadow-md">
                                <?= htmlspecialchars($pasien['nama']) ?>
                            </h2>
                        </div>

                        <!-- Grid Data Pasien -->
                        <div class="grid grid-cols-2 gap-3 relative z-10 text-xs">
                            <div>
                                <span class="text-[9px] font-bold uppercase tracking-wider text-emerald-200/80 block">No. Rekam Medis</span>
                                <div class="font-mono text-sm sm:text-base font-black text-amber-300 mt-0.5 tracking-wider">
                                    RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?>
                                </div>
                            </div>

                            <div>
                                <span class="text-[9px] font-bold uppercase tracking-wider text-emerald-200/80 block">NIK (KTP)</span>
                                <div class="font-mono text-xs font-bold text-white mt-0.5 truncate">
                                    <?= htmlspecialchars($pasien['nik']) ?>
                                </div>
                            </div>

                            <div>
                                <span class="text-[9px] font-bold uppercase tracking-wider text-emerald-200/80 block">Tanggal Lahir</span>
                                <div class="font-semibold text-white mt-0.5">
                                    <?= date('d M Y', strtotime($pasien['tanggal_lahir'])) ?>
                                </div>
                            </div>

                            <div>
                                <span class="text-[9px] font-bold uppercase tracking-wider text-emerald-200/80 block">Jenis Kelamin</span>
                                <div class="font-semibold text-white mt-0.5">
                                    <?= $pasien['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                </div>
                            </div>

                            <div class="col-span-2">
                                <span class="text-[9px] font-bold uppercase tracking-wider text-emerald-200/80 block">Alamat Domisili</span>
                                <p class="text-emerald-100 text-[11px] mt-0.5 line-clamp-1 leading-relaxed">
                                    <?= htmlspecialchars($pasien['alamat'] ?: 'Kota Makassar, Sulawesi Selatan') ?>
                                </p>
                            </div>
                        </div>

                        <!-- Card Footer Bar: Status & QR Badge -->
                        <div class="mt-5 pt-3.5 border-t border-white/15 flex items-center justify-between relative z-10 text-[10px]">
                            <div class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                <span class="text-emerald-100 font-semibold">Status: <strong class="text-white">Terdaftar Aktif</strong></span>
                            </div>
                            <div class="font-mono text-amber-300/90 tracking-wider flex items-center gap-1">
                                <i class="bi bi-shield-lock-fill text-amber-400"></i> SUL-SEL &bull; MKS
                            </div>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="grid grid-cols-2 gap-2 text-xs font-bold">
                        <button onclick="salinNoRM('RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?>')" class="p-2.5 rounded-xl bg-white hover:bg-amber-50/50 hover:border-amber-300 border border-slate-200 text-slate-800 flex items-center justify-center gap-1.5 shadow-xs transition-all cursor-pointer">
                            <i class="bi bi-clipboard text-amber-600"></i> Salin No. RM
                        </button>
                        <button onclick="cetakKTA()" class="p-2.5 rounded-xl bg-white hover:bg-emerald-50/50 hover:border-emerald-300 border border-slate-200 text-slate-800 flex items-center justify-center gap-1.5 shadow-xs transition-all cursor-pointer">
                            <i class="bi bi-printer text-emerald-700"></i> Cetak Kartu
                        </button>
                    </div>
                </div>

                <!-- ── JAM OPERASIONAL & LAYANAN PUSKESMAS ── -->
                <div class="glass-card rounded-3xl p-6 space-y-4 shadow-card border border-slate-200/80" id="jadwalPelayananSec">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-brand-50 border border-brand-200 text-brand-700 flex items-center justify-center text-lg">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <div>
                            <h4 class="font-extrabold text-slate-900 text-sm">Jam Operasional Pelayanan</h4>
                            <p class="text-slate-400 text-xs">Loket Pendaftaran &amp; Poliklinik Rawat Jalan</p>
                        </div>
                    </div>

                    <div class="space-y-0 divide-y divide-slate-100 text-xs">
                        <div class="flex items-center justify-between py-2.5">
                            <span class="flex items-center gap-2 text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Senin &ndash; Kamis
                            </span>
                            <strong class="font-mono text-slate-800">08:00 &ndash; 14:00 WITA</strong>
                        </div>
                        <div class="flex items-center justify-between py-2.5">
                            <span class="flex items-center gap-2 text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Jumat
                            </span>
                            <strong class="font-mono text-slate-800">08:00 &ndash; 11:30 WITA</strong>
                        </div>
                        <div class="flex items-center justify-between py-2.5">
                            <span class="flex items-center gap-2 text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-amber-500"></span> Sabtu
                            </span>
                            <strong class="font-mono text-slate-800">08:00 &ndash; 12:30 WITA</strong>
                        </div>
                        <div class="flex items-center justify-between py-2.5 text-slate-400">
                            <span class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-rose-400"></span> Minggu &amp; Libur Nasional
                            </span>
                            <span class="font-semibold text-rose-500">Tutup (Layanan IGD 24 Jam)</span>
                        </div>
                    </div>

                    <!-- Call Center & Emergency -->
                    <div class="pt-2 space-y-2">
                        <a href="tel:119" class="w-full py-3 px-4 rounded-2xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 text-white font-extrabold text-xs flex items-center justify-center gap-2 shadow-md shadow-rose-600/20 transition-all">
                            <i class="bi bi-telephone-fill animate-pulse"></i>
                            Panggilan Darurat Medis &bull; Tekan 119
                        </a>
                        <a href="https://wa.me/628114000000?text=Halo%20Admin%20Puskesmas%20Makassar" target="_blank" class="w-full py-2.5 px-4 rounded-2xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200/80 font-bold text-xs flex items-center justify-center gap-2 transition-all">
                            <i class="bi bi-whatsapp text-emerald-600"></i>
                            Hubungi Helpdesk WhatsApp
                        </a>
                    </div>
                </div>

            </div>

        </div>




    </main>

    <!-- ══════════════════════════════════════════════════════════════════════════
         FOOTER (MODERN GOVERNMENT & PUBLIC HEALTH STYLE)
    ══════════════════════════════════════════════════════════════════════════ -->
    <footer class="relative z-10 mt-4 bg-white border-t border-slate-200/80 py-5 no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <div class="flex items-center gap-2.5">
                    <div class="w-7 h-7 rounded-lg bg-brand-50 border border-brand-200 p-1 flex items-center justify-center">
                        <img src="../assets/img/logo_puskesmas.svg" alt="Puskesmas" class="w-full h-full object-contain">
                    </div>
                    <div>
                        <span class="font-bold text-slate-800">Puskesmas Makassar</span> &bull; Layanan Kesehatan Masyarakat Terpadu
                    </div>
                </div>
                <div>
                    &copy; <?= date('Y') ?> Dinas Kesehatan Pemerintah Kota Makassar. Hak Cipta Dilindungi.
                </div>
            </div>
        </div>
    </footer>

    <!-- ══════════════════════════════════════════════════════════════════════════
         MODAL CETAK KARTU IDENTITAS PASIEN (KTA)
    ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modalCetakKTA" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 space-y-5 shadow-2xl border border-slate-100">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-brand-100 text-brand-700 flex items-center justify-center text-sm">
                        <i class="bi bi-printer-fill"></i>
                    </div>
                    <h3 class="font-extrabold text-slate-900 text-base">Cetak Kartu Berobat Pasien</h3>
                </div>
                <button onclick="tutupModalKTA()" class="text-slate-400 hover:text-slate-700 text-xl font-bold p-1">&times;</button>
            </div>

            <!-- Print Preview Container -->
            <div id="ktaPrintPreview" class="border border-slate-200 rounded-2xl p-4 bg-slate-50">
                <!-- Clone of KTA content will be dynamically viewed here -->
                <div class="kta-card p-5 rounded-2xl text-white relative overflow-hidden border border-amber-400/40">
                    <div class="flex items-center justify-between mb-3 relative z-10">
                        <span class="text-[9px] font-serif-brand font-black tracking-widest uppercase text-white">PUSKESMAS MAKASSAR</span>
                        <div class="emv-chip scale-75 origin-right"></div>
                    </div>
                    <div class="h-[1px] w-full bg-gradient-to-r from-transparent via-amber-400/50 to-transparent mb-3 relative z-10"></div>
                    <div class="text-base font-serif-brand font-black uppercase text-white truncate relative z-10"><?= htmlspecialchars($pasien['nama']) ?></div>
                    <div class="font-mono text-xs font-black text-amber-300 mt-1 relative z-10">RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?></div>
                    <div class="text-[10px] text-emerald-100 mt-2 relative z-10">NIK: <?= htmlspecialchars($pasien['nik']) ?></div>
                    <div class="text-[10px] text-emerald-100 relative z-10">Lahir: <?= date('d M Y', strtotime($pasien['tanggal_lahir'])) ?> &bull; <?= $pasien['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></div>
                </div>
            </div>

            <p class="text-xs text-slate-500 leading-relaxed">
                Tunjukkan kartu ini kepada petugas loket saat berkunjung ke Puskesmas Makassar untuk verifikasi berkas rekam medis.
            </p>

            <div class="flex items-center justify-end gap-2.5">
                <button onclick="tutupModalKTA()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer">
                    Tutup
                </button>
                <button onclick="window.print()" class="px-5 py-2 rounded-xl bg-gradient-to-r from-amber-400 to-amber-500 hover:from-amber-500 hover:to-amber-600 text-slate-950 font-black text-xs shadow-md shadow-amber-500/20 cursor-pointer">
                    <i class="bi bi-printer-fill mr-1"></i> Cetak Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════
         MODAL 1: DIREKTORI & PENCARIAN APOTEK TERDEKAT (MAPS & JEJARING BPJS)
    ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modalCariApotek" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-5 no-print overflow-y-auto">
        <div class="bg-white rounded-3xl max-w-4xl w-full p-5 sm:p-7 space-y-5 shadow-2xl border border-slate-100 my-auto max-h-[92vh] flex flex-col">
            <!-- Header Modal -->
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-4 flex-shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-2xl bg-emerald-100 text-emerald-800 flex items-center justify-center text-xl flex-shrink-0 shadow-xs">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-extrabold text-slate-900 text-base sm:text-lg">Direktori &amp; Pencarian Apotek Terdekat</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <?= count($daftarApotek) ?> Apotek Terdaftar
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Temukan lokasi Apotek Puskesmas Makassar, Apotek Jejaring BPJS, dan Apotek 24 Jam terdekat untuk penebusan obat Anda.
                        </p>
                    </div>
                </div>
                <button type="button" onclick="tutupModalCariApotek()" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center text-lg font-bold transition-colors cursor-pointer flex-shrink-0">
                    &times;
                </button>
            </div>

            <!-- Bilah Pencarian & Filter Cepat -->
            <div class="space-y-3 flex-shrink-0">
                <div class="relative">
                    <input type="text" id="inputCariApotek" oninput="filterApotekLive()" placeholder="Ketik nama apotek, jalan, atau kecamatan (contoh: Hasanuddin, Toddopuli, Panakkukang, Kimia Farma)..."
                           class="w-full pl-10 pr-4 py-2.5 rounded-2xl bg-slate-50 border border-slate-200 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 text-xs sm:text-sm font-medium shadow-xs">
                    <i class="bi bi-search absolute left-3.5 top-3 text-slate-400 text-sm"></i>
                </div>

                <!-- Filter Chips -->
                <div class="flex items-center gap-2 overflow-x-auto pb-1 text-xs">
                    <button type="button" onclick="filterKategoriApotek('semua', this)" class="btn-filter-apo active px-3.5 py-1.5 rounded-xl bg-emerald-700 text-white font-extrabold shadow-xs transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i class="bi bi-grid-fill"></i> Semua Apotek (<?= count($daftarApotek) ?>)
                    </button>
                    <button type="button" onclick="filterKategoriApotek('Puskesmas', this)" class="btn-filter-apo px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i class="bi bi-hospital text-emerald-600"></i> Apotek Puskesmas
                    </button>
                    <button type="button" onclick="filterKategoriApotek('24 Jam', this)" class="btn-filter-apo px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i class="bi bi-clock-history text-amber-600"></i> Buka 24 Jam
                    </button>
                    <button type="button" onclick="filterKategoriApotek('Jejaring BPJS', this)" class="btn-filter-apo px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i class="bi bi-shield-check text-sky-600"></i> Jejaring BPJS
                    </button>
                </div>
            </div>

            <!-- Content Area (Split: Peta Interaktif & Daftar Kartu Apotek) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 overflow-y-auto flex-1 pr-1" style="min-height: 380px;">
                <!-- Peta Interaktif (Leaflet) -->
                <div class="lg:col-span-5 flex flex-col space-y-2">
                    <div class="flex items-center justify-between text-xs text-slate-500 font-bold">
                        <span class="flex items-center gap-1.5 text-emerald-800">
                            <i class="bi bi-map-fill text-emerald-600"></i> Peta Lokasi Apotek
                        </span>
                        <span class="text-[10px] text-slate-400">Pusat: Kota Makassar</span>
                    </div>
                    <div id="mapApotek" style="height: 280px; width: 100%;" class="border border-slate-200"></div>
                    <div class="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200 text-[11px] text-emerald-900 flex items-center gap-2">
                        <i class="bi bi-info-circle-fill text-emerald-600 text-sm flex-shrink-0"></i>
                        <span>Klik pin pada peta atau tombol <strong>"Lihat di Peta"</strong> pada kartu apotek untuk melihat rute jalan.</span>
                    </div>
                </div>

                <!-- List Kartu Apotek -->
                <div class="lg:col-span-7 space-y-3 overflow-y-auto max-h-[380px] pr-1" id="containerDaftarApotek">
                    <?php foreach ($daftarApotek as $idx => $apo): ?>
                    <div class="apotek-item-card p-4 rounded-2xl bg-white border border-slate-200 shadow-xs space-y-3"
                         data-nama="<?= strtolower(htmlspecialchars($apo['nama_apotek'])) ?>"
                         data-kecamatan="<?= strtolower(htmlspecialchars($apo['kecamatan'])) ?>"
                         data-alamat="<?= strtolower(htmlspecialchars($apo['alamat'])) ?>"
                         data-jenis="<?= htmlspecialchars($apo['jenis']) ?>"
                         data-lat="<?= $apo['lat'] ?? -5.135399 ?>"
                         data-lng="<?= $apo['lng'] ?? 119.423790 ?>">
                        
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h4 class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($apo['nama_apotek']) ?></h4>
                                    <?php if ($apo['jenis'] === 'Puskesmas'): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">UTAMA PUSKESMAS</span>
                                    <?php elseif ($apo['jenis'] === '24 Jam'): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black bg-amber-100 text-amber-800 border border-amber-200">24 JAM</span>
                                    <?php elseif ($apo['jenis'] === 'Jejaring BPJS'): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black bg-sky-100 text-sky-800 border border-sky-200">JEJARING BPJS</span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black bg-slate-100 text-slate-700 border border-slate-200">MITRA RESMI</span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-xs text-slate-500 mt-1 flex items-start gap-1">
                                    <i class="bi bi-geo-alt text-slate-400 mt-0.5 flex-shrink-0"></i>
                                    <span><?= htmlspecialchars($apo['alamat']) ?></span>
                                </p>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <span class="px-2.5 py-1 rounded-xl text-xs font-black bg-emerald-50 text-emerald-700 border border-emerald-200 block">
                                    <?= number_format($apo['jarak_km'], 1) ?> km
                                </span>
                                <span class="text-[10px] text-slate-400 mt-0.5 block">dari Puskesmas</span>
                            </div>
                        </div>

                        <!-- Jam & Kontak -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px] text-slate-600 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                            <div class="flex items-center gap-1.5">
                                <i class="bi bi-clock-fill text-brand-600"></i>
                                <span class="font-medium"><?= htmlspecialchars($apo['jam_buka']) ?></span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <i class="bi bi-telephone-fill text-brand-600"></i>
                                <span class="font-medium"><?= htmlspecialchars($apo['telepon'] ?: '(0411) 361-2345') ?></span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center gap-2 flex-wrap pt-1">
                            <button type="button" onclick="fokusPetaApotek(<?= $apo['lat'] ?? -5.135399 ?>, <?= $apo['lng'] ?? 119.423790 ?>, '<?= addslashes($apo['nama_apotek']) ?>')" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs flex items-center gap-1.5 transition-colors cursor-pointer">
                                <i class="bi bi-pin-map-fill text-emerald-600"></i> Lihat di Peta
                            </button>
                            <a href="<?= htmlspecialchars($apo['maps_url'] ?? 'https://maps.google.com') ?>" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-xs flex items-center gap-1.5 transition-colors">
                                <i class="bi bi-cursor-fill text-emerald-600"></i> Petunjuk Arah
                            </a>
                            <?php if (!empty($apo['whatsapp'])): ?>
                            <a href="https://wa.me/62<?= ltrim(preg_replace('/[^0-9]/', '', $apo['whatsapp']), '0') ?>?text=Halo%20<?= urlencode($apo['nama_apotek']) ?>%2C%20saya%20pasien%20Puskesmas%20Makassar%20ingin%20menanyakan%20penebusan%20resep%20obat." target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-1.5 transition-colors">
                                <i class="bi bi-whatsapp"></i> Chat WA
                            </a>
                            <?php endif; ?>
                            <button type="button" onclick="tebusDiApotekIni('<?= addslashes($apo['nama_apotek']) ?>')" class="ml-auto px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-black text-white font-extrabold text-xs flex items-center gap-1.5 transition-colors cursor-pointer">
                                <i class="bi bi-check2-circle text-emerald-400"></i> Tebus di Sini
                            </button>
                        </div>

                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Footer Modal -->
            <div class="border-t border-slate-100 pt-3 flex items-center justify-between text-xs text-slate-500 flex-shrink-0">
                <span class="flex items-center gap-1.5">
                    <i class="bi bi-patch-check-fill text-emerald-600"></i> Terintegrasi dengan Sistem Informasi Kefarmasian Kota Makassar
                </span>
                <button type="button" onclick="tutupModalCariApotek()" class="px-5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-extrabold text-xs cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════
         MODAL 2: LEMBAR E-RESEP DIGITAL (E-PRESCRIPTION) RESMI BER-QR CODE
    ══════════════════════════════════════════════════════════════════════════ -->
    <div id="modalEResep" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-5 no-print overflow-y-auto">
        <div class="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-8 space-y-6 shadow-2xl border border-slate-100 my-auto max-h-[92vh] overflow-y-auto">
            <!-- Modal Header -->
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center text-lg">
                        <i class="bi bi-prescription2"></i>
                    </div>
                    <div>
                        <h3 class="font-extrabold text-slate-900 text-base">Lembar E-Resep Digital (E-Prescription)</h3>
                        <p class="text-xs text-slate-400">Salinan digital resep resmi untuk verifikasi di loket apotek</p>
                    </div>
                </div>
                <button type="button" onclick="tutupModalEResep()" class="text-slate-400 hover:text-slate-700 text-xl font-bold p-1">&times;</button>
            </div>

            <!-- Kertas Resep Fisik (Authentic Prescription Slip) -->
            <div id="resepPrintSlip" class="p-6 sm:p-7 rounded-2xl bg-white border-2 border-slate-200 shadow-sm space-y-5 font-sans relative">
                <!-- Watermark Logo -->
                <div class="absolute inset-0 flex items-center justify-center opacity-5 pointer-events-none">
                    <img src="../assets/img/logo_puskesmas.svg" alt="Watermark" class="w-64 h-64 object-contain">
                </div>

                <!-- KOP RESEP DOKTER PUSKESMAS -->
                <div class="border-b-2 border-slate-800 pb-4 text-center space-y-1 relative z-10">
                    <div class="flex items-center justify-center gap-3">
                        <img src="../assets/img/logo_puskesmas.svg" alt="Puskesmas" class="w-12 h-12 object-contain">
                        <div>
                            <div class="text-[11px] font-extrabold uppercase tracking-widest text-slate-600">PEMERINTAH KOTA MAKASSAR &bull; DINAS KESEHATAN</div>
                            <div class="text-base sm:text-lg font-black text-slate-900 tracking-tight">UPTD PUSKESMAS MAKASSAR</div>
                            <div class="text-[10px] text-slate-500">Jl. Balai Kota No. 1, Sawerigading, Kota Makassar &bull; Telp: (0411) 361-2345</div>
                        </div>
                    </div>
                </div>

                <!-- Metadata Resep -->
                <div class="grid grid-cols-2 gap-3 text-xs border-b border-slate-200 pb-3 relative z-10">
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase">Dokter Pemeriksa:</span>
                        <strong class="text-slate-900 font-extrabold" id="modalDocName">dr. Pemeriksa</strong>
                        <div class="text-[11px] text-emerald-700 font-semibold" id="modalPoliName">Poli Umum</div>
                    </div>
                    <div class="text-right">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase">No. Resep Digital &amp; Tgl:</span>
                        <div class="font-mono font-bold text-slate-900" id="modalRxNumber">ERX-20261107-0001</div>
                        <div class="text-[11px] text-slate-500" id="modalRxDate"><?= date('d F Y, H:i') ?> WITA</div>
                    </div>
                </div>

                <!-- Data Pasien -->
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1 relative z-10">
                    <div class="grid grid-cols-2 gap-2">
                        <div>Nama Pasien: <strong class="text-slate-900"><?= htmlspecialchars($pasien['nama']) ?></strong></div>
                        <div>No. RM: <strong class="font-mono text-emerald-800">RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?></strong></div>
                        <div>NIK: <span class="font-mono text-slate-600"><?= htmlspecialchars($pasien['nik']) ?></span></div>
                        <div>Lahir / JK: <span class="text-slate-600"><?= date('d/m/Y', strtotime($pasien['tanggal_lahir'])) ?> (<?= $pasien['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?>)</span></div>
                    </div>
                </div>

                <!-- Tanda R/ & Daftar Obat -->
                <div class="space-y-3 relative z-10">
                    <div class="flex items-center gap-2">
                        <span class="font-serif italic font-black text-2xl text-emerald-900">R/</span>
                        <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Formula Terapi Obat</span>
                    </div>

                    <div id="modalContainerRxDrugs" class="space-y-2.5 pl-6 border-l-2 border-emerald-500">
                        <!-- Drug items will be injected by JS -->
                    </div>
                </div>

                <!-- Catatan Khusus & Validasi Digital -->
                <div class="pt-4 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-4 items-center relative z-10">
                    <!-- QR Code Validasi -->
                    <div class="flex items-center gap-3">
                        <div id="qrcodeBox" class="w-20 h-20 bg-white border border-slate-300 p-1 rounded-xl flex items-center justify-center flex-shrink-0 shadow-xs">
                            <img id="qrCodeImg" src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=PKM-MKS-RX-PASIEN-<?= $pasien['id_pasien'] ?>" alt="QR Code Resep" class="w-full h-full object-contain">
                        </div>
                        <div class="text-[10px] text-slate-500 leading-relaxed">
                            <span class="font-bold text-slate-800 block">Digital Verification QR</span>
                            Pindai QR ini di loket apotek untuk validasi keaslian resep dan penyerahan obat resmi.
                        </div>
                    </div>

                    <!-- Cap & Tanda Tangan -->
                    <div class="text-right text-xs">
                        <div class="text-[10px] text-slate-400">Makassar, <?= date('d F Y') ?></div>
                        <div class="my-1.5 font-serif italic text-emerald-800 font-bold text-xs">[Tanda Tangan Digital Tersertifikasi]</div>
                        <div class="font-extrabold text-slate-900" id="modalDocSignName">dr. Pemeriksa</div>
                        <div class="text-[10px] text-slate-500">SIP: 503/SIP-D/DKS/MKS/<?= date('Y') ?></div>
                    </div>
                </div>

            </div>

            <!-- Tombol Aksi Modal E-Resep -->
            <div class="flex items-center justify-between gap-3 pt-2">
                <button type="button" onclick="bukaModalCariApotek()" class="px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-extrabold text-xs transition-colors flex items-center gap-1.5 cursor-pointer">
                    <i class="bi bi-geo-alt-fill text-emerald-600"></i> Cari Apotek untuk Tebus Resep Ini
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="tutupModalEResep()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer">
                        Tutup
                    </button>
                    <button type="button" onclick="cetakResepSlip()" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-700 to-teal-700 hover:from-emerald-800 hover:to-teal-800 text-white font-extrabold text-xs shadow-md shadow-emerald-700/20 transition-all flex items-center gap-1.5 cursor-pointer">
                        <i class="bi bi-printer-fill"></i> Cetak / Simpan E-Resep
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════════════
         JAVASCRIPT LOGIC
    ══════════════════════════════════════════════════════════════════════════ -->
    <script>
        // ── Data Apotek dari PHP ──
        const daftarApotekData = <?= json_encode($daftarApotek, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        let leafletMapInstance = null;
        let mapMarkers = [];

        // ── Modal Cari Apotek ──
        function bukaModalCariApotek() {
            const modal = document.getElementById('modalCariApotek');
            if (!modal) return;
            modal.classList.remove('hidden');

            // Inisialisasi peta setelah modal terbuka
            setTimeout(initMapApotek, 200);
        }

        function tutupModalCariApotek() {
            const modal = document.getElementById('modalCariApotek');
            if (modal) modal.classList.add('hidden');
        }

        function initMapApotek() {
            const mapContainer = document.getElementById('mapApotek');
            if (!mapContainer || typeof L === 'undefined') return;

            if (!leafletMapInstance) {
                // Pusatkan di Puskesmas Makassar (Sawerigading / Balai Kota)
                leafletMapInstance = L.map('mapApotek').setView([-5.135399, 119.423790], 13);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; OpenStreetMap contributors'
                }).addTo(leafletMapInstance);

                // Tambahkan marker untuk tiap apotek
                daftarApotekData.forEach(apo => {
                    const lat = parseFloat(apo.lat) || -5.135399;
                    const lng = parseFloat(apo.lng) || 119.423790;
                    const isPkm = apo.jenis === 'Puskesmas';

                    const marker = L.marker([lat, lng]).addTo(leafletMapInstance);
                    marker.bindPopup(`
                        <div style="font-family:'Plus Jakarta Sans',sans-serif; padding:4px; max-width:200px;">
                            <strong style="font-size:12px; color:#0f172a; display:block;">${escapeHtml(apo.nama_apotek)}</strong>
                            <div style="font-size:11px; color:#059669; font-weight:700; margin-top:2px;">${escapeHtml(apo.jenis)} &bull; ${apo.jarak_km} km</div>
                            <div style="font-size:10px; color:#64748b; margin-top:3px;">${escapeHtml(apo.alamat)}</div>
                            <div style="font-size:10px; color:#0284c7; font-weight:600; margin-top:3px;">${escapeHtml(apo.jam_buka)}</div>
                            <div style="margin-top:6px;">
                                <a href="${escapeHtml(apo.maps_url || 'https://maps.google.com')}" target="_blank" style="display:inline-block; font-size:10px; padding:3px 8px; background:#059669; color:#fff; border-radius:6px; text-decoration:none; font-weight:bold;">Petunjuk Arah</a>
                            </div>
                        </div>
                    `);
                    mapMarkers.push({ id: apo.id_apotek, marker: marker, lat: lat, lng: lng });
                });
            } else {
                leafletMapInstance.invalidateSize();
            }
        }

        function fokusPetaApotek(lat, lng, nama) {
            if (!leafletMapInstance) return;
            leafletMapInstance.setView([lat, lng], 15, { animate: true });
            const mObj = mapMarkers.find(m => Math.abs(m.lat - lat) < 0.0001 && Math.abs(m.lng - lng) < 0.0001);
            if (mObj && mObj.marker) {
                mObj.marker.openPopup();
            }
        }

        // ── Filter Apotek Live Search ──
        function filterApotekLive() {
            const query = (document.getElementById('inputCariApotek').value || '').toLowerCase().trim();
            const cards = document.querySelectorAll('.apotek-item-card');
            cards.forEach(card => {
                const nama = card.dataset.nama || '';
                const kec = card.dataset.kecamatan || '';
                const alm = card.dataset.alamat || '';
                const match = nama.includes(query) || kec.includes(query) || alm.includes(query);
                card.style.display = match ? '' : 'none';
            });
        }

        function filterKategoriApotek(kat, btn) {
            // Update active styling
            document.querySelectorAll('.btn-filter-apo').forEach(b => {
                b.classList.remove('bg-emerald-700', 'text-white', 'active');
                b.classList.add('bg-slate-100', 'text-slate-700');
            });
            btn.classList.remove('bg-slate-100', 'text-slate-700');
            btn.classList.add('bg-emerald-700', 'text-white', 'active');

            const cards = document.querySelectorAll('.apotek-item-card');
            cards.forEach(card => {
                const jenis = card.dataset.jenis || '';
                if (kat === 'semua' || jenis === kat) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        function tebusDiApotekIni(namaApotek) {
            alert(`Penebusan Resep Terpilih: ${namaApotek}\n\nSilakan bawa E-Resep & QR Code Anda ke loket ${namaApotek}. Petugas apoteker akan melayani verifikasi resep Anda.`);
        }

        // ── Modal E-Resep Digital ──
        function bukaModalEResep(rmData, obatList) {
            const modal = document.getElementById('modalEResep');
            if (!modal) return;

            document.getElementById('modalDocName').textContent = rmData.nama_dokter || 'Dokter Pemeriksa';
            document.getElementById('modalDocSignName').textContent = rmData.nama_dokter || 'Dokter Pemeriksa';
            document.getElementById('modalPoliName').textContent = rmData.nama_poli || 'Poliklinik';
            
            const rxId = 'ERX-' + (rmData.tanggal ? rmData.tanggal.substring(0, 10).replace(/-/g, '') : '20261107') + '-' + String(rmData.id_rm).padStart(4, '0');
            document.getElementById('modalRxNumber').textContent = rxId;
            document.getElementById('modalRxDate').textContent = (rmData.tanggal ? rmData.tanggal : 'Hari ini') + ' WITA';

            // Render obat list
            const container = document.getElementById('modalContainerRxDrugs');
            container.innerHTML = '';

            if (obatList && obatList.length > 0) {
                obatList.forEach((ob, i) => {
                    const row = document.createElement('div');
                    row.className = 'text-xs text-slate-800 space-y-0.5';
                    row.innerHTML = `
                        <div class="font-extrabold flex items-center justify-between">
                            <span>${i + 1}. ${escapeHtml(ob.nama_obat)}</span>
                            <span class="font-mono text-emerald-800 font-black">No. ${ob.jumlah} (${escapeHtml(ob.satuan || 'Tab')})</span>
                        </div>
                        <div class="text-[11px] text-slate-600 font-serif italic pl-3">
                            &sect; ${escapeHtml(ob.dosis || '3x1 tablet sesudah makan')}
                        </div>
                    `;
                    container.appendChild(row);
                });
            } else if (rmData.resep) {
                container.innerHTML = `<div class="text-xs text-slate-700 whitespace-pre-line">${escapeHtml(rmData.resep)}</div>`;
            } else {
                container.innerHTML = `<div class="text-xs text-slate-400 italic">Tidak ada rincian resep obat.</div>`;
            }

            // Generate QR Code URL
            const qrImg = document.getElementById('qrCodeImg');
            if (qrImg) {
                qrImg.src = `https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=PKM-MKS-RX-${rmData.id_rm}-${rxId}`;
            }

            modal.classList.remove('hidden');
        }

        function tutupModalEResep() {
            const modal = document.getElementById('modalEResep');
            if (modal) modal.classList.add('hidden');
        }

        function cetakResepSlip() {
            window.print();
        }
        // ── Realtime Clock Widget ──
        function updateLiveTime() {
            const now = new Date();
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const el = document.getElementById('liveTimeWidget');
            if (el) el.textContent = `${hh}:${mm} WITA`;
        }
        setInterval(updateLiveTime, 10000);

        // ── Data Dokter per Poli dari PHP ──
        const dokterPerPoliData = <?= json_encode($dokterPerPoli, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        let selectedPoliName = '';
        let selectedDoctorName = '';

        function handlePilihPoli(idPoli, namaPoli) {
            selectedPoliName = namaPoli;
            selectedDoctorName = '';

            const secDokter = document.getElementById('sectionPilihDokter');
            const container = document.getElementById('containerListDokter');
            const badge = document.getElementById('badgeJumlahDokter');
            const hint = document.getElementById('hintPilihPoliDulu');
            const secKonfirmasi = document.getElementById('sectionKonfirmasi');
            const btnSubmit = document.getElementById('btnSubmitAntrean');
            const btnText = document.getElementById('btnSubmitText');

            // ── Update Step Tracker: Step 1 Selesai, Step 2 Aktif ──
            const stepNumber1 = document.getElementById('stepNumber1');
            const stepConnector1 = document.getElementById('stepConnector1');
            const stepIndicator2 = document.getElementById('stepIndicator2');
            const stepNumber2 = document.getElementById('stepNumber2');
            const stepLabel2 = document.getElementById('stepLabel2');
            const stepConnector2 = document.getElementById('stepConnector2');
            const stepIndicator3 = document.getElementById('stepIndicator3');
            const stepNumber3 = document.getElementById('stepNumber3');

            if (stepNumber1) {
                stepNumber1.innerHTML = '<i class="bi bi-check-lg text-sm font-black"></i>';
                stepNumber1.className = 'w-7 h-7 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-xs shadow-xs transition-all';
            }
            if (stepConnector1) {
                stepConnector1.className = 'flex-1 h-0.5 bg-emerald-600 mx-2 sm:mx-4 transition-colors duration-300';
            }
            if (stepIndicator2) {
                stepIndicator2.classList.remove('opacity-50');
            }
            if (stepNumber2) {
                stepNumber2.innerHTML = '2';
                stepNumber2.className = 'w-7 h-7 rounded-xl bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center font-bold text-xs shadow-xs transition-all';
            }
            if (stepLabel2) {
                stepLabel2.className = 'text-xs font-black text-slate-800';
            }

            // Reset Step 3
            if (stepConnector2) {
                stepConnector2.className = 'flex-1 h-0.5 bg-slate-200 mx-2 sm:mx-4 transition-colors duration-300';
            }
            if (stepIndicator3) {
                stepIndicator3.classList.add('opacity-50');
            }
            if (stepNumber3) {
                stepNumber3.innerHTML = '3';
                stepNumber3.className = 'w-7 h-7 rounded-xl bg-slate-200 text-slate-600 flex items-center justify-center font-bold text-xs transition-all';
            }

            // ── Update ARIA Radio Checked State pada Poli ──
            document.querySelectorAll('.poli-card').forEach(card => {
                const inp = card.querySelector('input[type="radio"]');
                const isChecked = inp && inp.checked;
                card.setAttribute('aria-checked', isChecked ? 'true' : 'false');
            });

            if (!secDokter || !container) return;

            const listDokter = dokterPerPoliData[idPoli] || [];
            container.innerHTML = '';

            if (hint) hint.classList.add('hidden');
            secDokter.classList.remove('hidden');

            // Reset konfirmasi & disable submit button sampai dokter dipilih
            if (secKonfirmasi) secKonfirmasi.classList.add('hidden');
            if (btnSubmit) {
                btnSubmit.disabled = true;
            }
            if (btnText) {
                btnText.textContent = 'Pilih Dokter Pemeriksa untuk Melanjutkan';
            }

            if (listDokter.length === 0) {
                if (badge) badge.textContent = '0 Dokter';
                container.innerHTML = `
                    <div class="col-span-1 sm:col-span-2 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2.5 shadow-2xs">
                        <i class="bi bi-exclamation-triangle-fill text-amber-600 text-base flex-shrink-0"></i>
                        <span>Saat ini belum ada dokter yang terdaftar pada ${escapeHtml(namaPoli)}. Silakan pilih poliklinik lain.</span>
                    </div>
                `;
                return;
            }

            if (badge) badge.textContent = listDokter.length + ' Dokter Bertugas Hari Ini';

            // ── Render Kartu Dokter Dinamis ──
            listDokter.forEach(d => {
                const jadwalTxt = d.jadwal || 'Senin - Jumat (08:00 - 14:00 WITA)';
                const card = document.createElement('label');
                card.className = 'doctor-card relative flex items-start gap-3.5 p-3.5 sm:p-4 cursor-pointer select-none group';
                card.setAttribute('role', 'radio');
                card.setAttribute('tabindex', '0');
                card.setAttribute('aria-checked', 'false');
                card.onkeydown = function(e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        const r = this.querySelector('input[type="radio"]');
                        if (r) { r.checked = true; r.dispatchEvent(new Event('change')); }
                    }
                };

                card.innerHTML = `
                    <input type="radio" name="id_dokter" value="${d.id_dokter}" required class="sr-only" onchange="handlePilihDokter('${escapeHtml(d.nama_dokter)}', '${escapeHtml(jadwalTxt)}')">
                    <div class="doc-avatar w-11 h-11 rounded-2xl bg-emerald-50 border border-emerald-200 text-[#062C1E] flex items-center justify-center font-bold text-sm flex-shrink-0 transition-all shadow-2xs group-hover:scale-105">
                        ${escapeHtml(d.nama_dokter.charAt(0))}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <div class="doc-name font-black text-slate-900 text-xs sm:text-sm truncate transition-colors">${escapeHtml(d.nama_dokter)}</div>
                            <div class="doc-radio-dot w-5 h-5 rounded-full border-2 border-slate-300 flex items-center justify-center flex-shrink-0 transition-colors">
                                <div class="doc-radio-inner w-2 h-2 rounded-full bg-white transition-colors"></div>
                            </div>
                        </div>
                        <div class="doc-jadwal text-[11px] text-slate-500 mt-1 flex items-center gap-1.5 transition-colors">
                            <i class="bi bi-clock-fill text-amber-500 text-[10px]"></i>
                            <span>${escapeHtml(jadwalTxt)}</span>
                        </div>
                        <div class="mt-2 flex items-center gap-1.5">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-800 bg-emerald-100/90 px-2.5 py-0.5 rounded-full border border-emerald-200 shadow-2xs">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Praktik Hari Ini
                            </span>
                        </div>
                    </div>
                `;
                container.appendChild(card);
            });
        }

        function handlePilihDokter(namaDokter, jadwal) {
            selectedDoctorName = namaDokter;
            const secKonfirmasi = document.getElementById('sectionKonfirmasi');
            const summaryText = document.getElementById('summaryTujuanText');
            const summaryJadwal = document.getElementById('summaryJadwalText');
            const btnSubmit = document.getElementById('btnSubmitAntrean');
            const btnText = document.getElementById('btnSubmitText');

            // ── Update Step Tracker: Step 2 Selesai, Step 3 Aktif ──
            const stepNumber2 = document.getElementById('stepNumber2');
            const stepConnector2 = document.getElementById('stepConnector2');
            const stepIndicator3 = document.getElementById('stepIndicator3');
            const stepNumber3 = document.getElementById('stepNumber3');
            const stepLabel3 = document.getElementById('stepLabel3');

            if (stepNumber2) {
                stepNumber2.innerHTML = '<i class="bi bi-check-lg text-sm font-black"></i>';
                stepNumber2.className = 'w-7 h-7 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-xs shadow-xs transition-all';
            }
            if (stepConnector2) {
                stepConnector2.className = 'flex-1 h-0.5 bg-emerald-600 mx-2 sm:mx-4 transition-colors duration-300';
            }
            if (stepIndicator3) {
                stepIndicator3.classList.remove('opacity-50');
            }
            if (stepNumber3) {
                stepNumber3.innerHTML = '3';
                stepNumber3.className = 'w-7 h-7 rounded-xl bg-[#062C1E] text-[#EAB308] border border-[#EAB308]/40 flex items-center justify-center font-bold text-xs shadow-xs transition-all';
            }
            if (stepLabel3) {
                stepLabel3.className = 'text-xs font-black text-slate-800';
            }

            // ── Update ARIA Radio Checked State pada Dokter ──
            document.querySelectorAll('.doctor-card').forEach(card => {
                const inp = card.querySelector('input[type="radio"]');
                const isChecked = inp && inp.checked;
                card.setAttribute('aria-checked', isChecked ? 'true' : 'false');
            });

            if (secKonfirmasi) secKonfirmasi.classList.remove('hidden');
            if (summaryText) summaryText.textContent = `${selectedPoliName} • ${namaDokter}`;
            if (summaryJadwal && jadwal) {
                summaryJadwal.innerHTML = `<i class="bi bi-clock-history mr-1 text-[#EAB308]"></i> ${escapeHtml(jadwal)}`;
            }

            // ── Aktifkan Tombol CTA Utama ──
            if (btnSubmit) {
                btnSubmit.disabled = false;
            }
            if (btnText) {
                btnText.innerHTML = 'Konfirmasi &amp; Ambil Nomor Antrean &rarr;';
            }
        }

        function escapeHtml(text) {
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
            return text.replace(/[&<>"']/g, m => map[m]);
        }

        // ── Salin Nomor RM ke Clipboard ──
        function salinNoRM(teks) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(teks).then(() => {
                    alert('Nomor Rekam Medis (' + teks + ') berhasil disalin!');
                });
            } else {
                alert('No. RM: ' + teks);
            }
        }

        // ── Cetak KTA Pasien ──
        function cetakKTA() {
            const modal = document.getElementById('modalCetakKTA');
            if (modal) modal.classList.remove('hidden');
        }

        function tutupModalKTA() {
            const modal = document.getElementById('modalCetakKTA');
            if (modal) modal.classList.add('hidden');
        }

        // ── Filter Riwayat Rekam Medis ──
        function filterRekamMedis() {
            const q = document.getElementById('cariRekamMedis').value.toLowerCase();
            const items = document.querySelectorAll('.rm-item');
            items.forEach(el => {
                const text = el.textContent.toLowerCase();
                el.style.display = text.includes(q) ? '' : 'none';
            });
        }

        // ── REAL-TIME QUEUE MONITORING & CALL NOTIFICATION ──
        <?php if ($antreanAktif): ?>
        let currentQueueStatus = '<?= $antreanAktif['status'] ?>';
        let hasAlertedCall = false;

        function playHospitalChime() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const notes = [523.25, 659.25, 783.99, 1046.50]; // C5, E5, G5, C6
                notes.forEach((freq, idx) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.value = freq;
                    const startTime = ctx.currentTime + (idx * 0.16);
                    gain.gain.setValueAtTime(0, startTime);
                    gain.gain.linearRampToValueAtTime(0.28, startTime + 0.04);
                    gain.gain.exponentialRampToValueAtTime(0.001, startTime + 0.6);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(startTime);
                    osc.stop(startTime + 0.65);
                });
            } catch(e) {
                console.log('AudioContext not allowed or not supported', e);
            }
        }

        function speakPatientCall(text) {
            if ('speechSynthesis' in window) {
                try {
                    window.speechSynthesis.cancel();
                    const utter = new SpeechSynthesisUtterance(text);
                    utter.lang = 'id-ID';
                    utter.rate = 0.95;
                    const voices = window.speechSynthesis.getVoices();
                    const idVoice = voices.find(v => v.lang && (v.lang.includes('id') || v.lang.includes('ID')));
                    if (idVoice) utter.voice = idVoice;
                    window.speechSynthesis.speak(utter);
                } catch(e) {}
            }
        }

        function tutupModalPanggilan() {
            const m = document.getElementById('modalPanggilanPasien');
            if (m) m.classList.add('hidden');
        }

        function checkQueueRealtime() {
            fetch('../api/status_antrean.php?id_pasien=<?= $id_pasien ?>')
                .then(r => r.json())
                .then(data => {
                    if (!data) return;

                    // Jika antrean sudah selesai/batal, reload agar melihat resep/status baru
                    if (!data.has_antrean) {
                        if (currentQueueStatus === 'Diperiksa' || currentQueueStatus === 'Menunggu') {
                            location.reload();
                        }
                        return;
                    }

                    // Update live statistik di kartu tiket
                    const elSedang = document.getElementById('liveSedangDilayani');
                    const elSisa   = document.getElementById('liveSisaDiDepan');
                    const elEst    = document.getElementById('liveEstimasiTunggu');
                    const elTot    = document.getElementById('liveTotalMenunggu');

                    if (elSedang && data.sedang_dilayani) elSedang.textContent = data.sedang_dilayani;
                    if (elSisa && typeof data.posisi_depan !== 'undefined') elSisa.innerHTML = `${data.posisi_depan} <span class="text-xs font-normal text-slate-500">orang</span>`;
                    if (elEst && typeof data.estimasi_menit !== 'undefined') elEst.innerHTML = `~${data.estimasi_menit} <span class="text-xs font-normal text-slate-500">mnt</span>`;
                    if (elTot && typeof data.total_menunggu !== 'undefined') elTot.innerHTML = `${data.total_menunggu} <span class="text-xs font-normal text-slate-500">org</span>`;

                    // Jika status berubah menjadi Diperiksa (Dipanggil Dokter/Loket)
                    if (data.status === 'Diperiksa' && (!hasAlertedCall || currentQueueStatus !== 'Diperiksa')) {
                        hasAlertedCall = true;
                        currentQueueStatus = 'Diperiksa';

                        // Update badge status
                        const badgeContainer = document.getElementById('liveStatusBadgeContainer');
                        if (badgeContainer) {
                            badgeContainer.innerHTML = `
                                <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-extrabold bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-xs animate-pulse">
                                    <i class="bi bi-broadcast text-emerald-600 animate-pulse"></i>
                                    Sedang Dipanggil / Diperiksa di Ruang Poli
                                </span>
                            `;
                        }

                        // Munculkan Modal Notifikasi
                        const modalPanggilan = document.getElementById('modalPanggilanPasien');
                        if (modalPanggilan) {
                            document.getElementById('modalPanggilanNo').textContent = '#' + data.no_antrean;
                            document.getElementById('modalPanggilanPoli').textContent = data.nama_poli;
                            document.getElementById('modalPanggilanDokter').textContent = data.nama_dokter || 'Dokter Pemeriksa';
                            modalPanggilan.classList.remove('hidden');
                        }

                        // Bunyikan Suara Chime & TTS Suara Bahasa Indonesia
                        playHospitalChime();
                        setTimeout(() => {
                            const namaDokter = data.nama_dokter ? `, ruangan dokter, ${data.nama_dokter}` : '';
                            const ttsText = `Perhatian, nomor antrean ${parseInt(data.no_antrean, 10)}. Pasien dipersilakan ke ${data.nama_poli}${namaDokter}.`;
                            speakPatientCall(ttsText);
                        }, 800);
                    }
                })
                .catch(err => console.log('Poll queue error:', err));
        }

        // Jalankan polling setiap 5 detik
        setInterval(checkQueueRealtime, 5000);
        <?php endif; ?>
    </script>

    <!-- Modal Alert Panggilan Antrean Pasien Real-time -->
    <div id="modalPanggilanPasien" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/75 backdrop-blur-sm hidden" style="animation: fadeIn 0.3s ease;">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-8 shadow-2xl border-2 border-emerald-500 text-center relative overflow-hidden" style="animation: scaleUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);">
            <div class="w-20 h-20 rounded-2xl bg-emerald-100 text-emerald-600 mx-auto flex items-center justify-center text-4xl shadow-inner mb-4 animate-bounce" style="animation-duration: 2s;">
                <i class="bi bi-megaphone-fill"></i>
            </div>
            <span class="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-widest bg-emerald-50 text-emerald-800 border border-emerald-200">
                Panggilan Aktif Loket / Poli
            </span>
            <h3 class="text-2xl font-black text-slate-900 mt-2 tracking-tight">Nomor Anda Sedang Dipanggil!</h3>
            <div class="my-4 py-3 px-4 rounded-2xl bg-emerald-50 border border-emerald-200 font-mono text-4xl font-black text-emerald-700 tracking-tight" id="modalPanggilanNo">
                #---
            </div>
            <p class="text-xs sm:text-sm text-slate-600 mb-6 leading-relaxed">
                Silakan langsung menuju ke <strong class="text-slate-900" id="modalPanggilanPoli">Poliklinik</strong><br>
                <span class="text-slate-500">Dokter:</span> <strong class="text-emerald-700" id="modalPanggilanDokter">Dokter Pemeriksa</strong>
            </p>
            <button type="button" onclick="tutupModalPanggilan()" class="w-full py-3.5 rounded-2xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-extrabold text-sm shadow-lg shadow-emerald-600/25 transition-all flex items-center justify-center gap-2 cursor-pointer">
                <i class="bi bi-check2-circle text-lg"></i> Saya Mengerti, Masuk Ruang Periksa
            </button>
        </div>
    </div>

    <?php if ($antreanAktif): ?>
    <!-- QR Code Tiket Antrean Digital -->
    <script>
    (function generateTicketQR() {
        const qrContainer = document.getElementById('qrCodeTicket');
        if (!qrContainer || typeof QRCode === 'undefined') return;
        const ticketData = [
            'PUSKESMAS MAKASSAR',
            'NO: <?= str_pad($antreanAktif['no_antrean'], 3, '0', STR_PAD_LEFT) ?>',
            'POLI: <?= addslashes($antreanAktif['nama_poli']) ?>',
            'TGL: <?= $antreanAktif['tanggal'] ?>',
            'ID: PKM-MKS-<?= date('Ymd') ?>-<?= str_pad($antreanAktif['id_antrean'], 5, '0', STR_PAD_LEFT) ?>'
        ].join('\n');
        new QRCode(qrContainer, {
            text: ticketData,
            width: 100,
            height: 100,
            colorDark: '#0f172a',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
