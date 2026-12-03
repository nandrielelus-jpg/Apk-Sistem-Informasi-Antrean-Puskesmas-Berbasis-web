<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
require_once 'config/koneksi.php';

$dokters = [];
$polis = [];
if (isset($pdo)) {
    try {
        // Fetch data dokter beserta poli-nya untuk jadwal praktik
        $stmtDokter = $pdo->query("
            SELECT d.nama_dokter, d.jadwal, p.nama_poli 
            FROM dokter d 
            LEFT JOIN poli p ON d.id_poli = p.id_poli
            ORDER BY p.nama_poli ASC, d.nama_dokter ASC
        ");
        if ($stmtDokter) {
            $dokters = $stmtDokter->fetchAll();
        }

        // Fetch data poli untuk daftar layanan
        $stmtPoli = $pdo->query("SELECT * FROM poli ORDER BY nama_poli ASC");
        if ($stmtPoli) {
            $polis = $stmtPoli->fetchAll();
        }
    } catch (Exception $e) {
        $dokters = [];
        $polis = [];
    }
}

// Helper untuk URL dashboard sesuai role
function getDashboardUrl($role) {
    switch ($role) {
        case 'admin': return 'admin/index.php';
        case 'dokter': return 'dokter/index.php';
        case 'apoteker': return 'apoteker/index.php';
        default: return 'pasien/index.php';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Puskesmas Makassar — Layanan Kesehatan Paripurna</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="assets/img/logo_puskesmas.svg">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Luxury Institutional Stylesheet (Inspired by Reference) -->
    <link rel="stylesheet" href="assets/css/style-landing.css?v=<?= time() ?>">

    <!-- Tailwind CSS (Configured so Bootstrap navbar, container, and layout are 100% preserved) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            corePlugins: {
                preflight: false,
                container: false,
                visibility: false,
            }
        }
    </script>
    <style>
        /* Pastikan menu navbar Bootstrap selalu tampil sempurna tanpa konflik utility */
        .navbar-expand-lg .navbar-collapse {
            visibility: visible !important;
        }
        @media (min-width: 992px) {
            .navbar-expand-lg .navbar-collapse {
                display: flex !important;
                visibility: visible !important;
            }
        }

        /* ── LUXURY SCROLL REVEAL ANIMATIONS & PROGRESS SYSTEM ── */
        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            width: 0%;
            height: 3.5px;
            background: linear-gradient(90deg, #063b2c 0%, #10b981 45%, #df9f1a 85%, #fde047 100%);
            box-shadow: 0 0 12px rgba(223, 159, 26, 0.65);
            z-index: 99999;
            transition: width 0.08s linear;
            pointer-events: none;
        }

        .scroll-reveal {
            opacity: 0;
            filter: blur(5px);
            transform: translateY(34px) scale(0.97);
            transition: opacity 0.78s cubic-bezier(0.16, 1, 0.3, 1),
                        transform 0.82s cubic-bezier(0.22, 1.15, 0.36, 1),
                        filter 0.68s ease-out;
            will-change: opacity, transform, filter;
        }
        .scroll-reveal.reveal-left {
            transform: translateX(-42px) scale(0.97);
        }
        .scroll-reveal.reveal-right {
            transform: translateX(42px) scale(0.97);
        }
        .scroll-reveal.reveal-pop {
            transform: perspective(900px) rotateX(9deg) translateY(34px) scale(0.94);
        }
        .scroll-reveal.reveal-zoom {
            transform: scale(0.91) translateY(20px);
        }

        .scroll-reveal.is-visible {
            opacity: 1;
            filter: blur(0);
            transform: perspective(900px) rotateX(0deg) translate3d(0, 0, 0) scale(1);
        }

        /* Floating Back-to-Top with Circular Progress Ring */
        #btnBackToTop {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(135deg, #032017 0%, #063b2c 100%);
            color: #fbbf24;
            border: none;
            box-shadow: 0 10px 28px rgba(3, 32, 23, 0.42);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            cursor: pointer;
            z-index: 9990;
            opacity: 0;
            visibility: hidden;
            transform: translateY(18px) scale(0.85);
            transition: all 0.35s cubic-bezier(0.22, 1.25, 0.36, 1);
        }
        #btnBackToTop.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0) scale(1);
        }
        #btnBackToTop:hover {
            background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%);
            color: #032017;
            transform: translateY(-4px) scale(1.06);
        }
        #btnBackToTop svg.progress-ring {
            position: absolute;
            inset: 0;
            width: 48px;
            height: 48px;
            transform: rotate(-90deg);
            pointer-events: none;
        }
        #btnBackToTop svg.progress-ring circle {
            fill: none;
            stroke: #df9f1a;
            stroke-width: 2.5;
            stroke-dasharray: 132;
            stroke-dashoffset: 132;
            transition: stroke-dashoffset 0.08s linear;
        }

        @media (prefers-reduced-motion: reduce) {
            .scroll-reveal {
                opacity: 1 !important;
                filter: none !important;
                transform: none !important;
                transition: none !important;
            }
        }
    </style>
</head>
<body>
    <div id="scrollProgressBar"></div>

    <!-- ====================================================================
         1. TOP BAR (INFO & QUICK LINKS)
         ==================================================================== -->
    <div class="top-bar d-none d-lg-block">
        <div class="container-fluid px-3 px-xl-5" style="max-width: 1440px;">
            <div class="d-flex justify-content-between align-items-center">
                <!-- Kontak Kiri -->
                <div class="d-flex align-items-center">
                    <span class="top-bar-item">
                        <i class="bi bi-telephone-fill"></i> (0411) 852 119
                    </span>
                    <span class="top-bar-item">
                        <i class="bi bi-envelope-fill"></i> info@puskesmas-makassar.go.id
                    </span>
                    <span class="top-bar-item">
                        <i class="bi bi-geo-alt-fill"></i> Jl. Veteran Selatan No. 128, Makassar
                    </span>
                </div>

                <!-- Tautan Cepat Kanan -->
                <div class="d-flex align-items-center">
                    <a href="#jadwal" class="me-3 small">Jadwal Dokter</a>
                    <span class="top-bar-divider">|</span>
                    <a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan" class="mx-3 small">Panduan Berobat</a>
                    <span class="top-bar-divider">|</span>
                    <a href="#galeri" class="mx-3 small">Kegiatan UKM</a>
                    <span class="top-bar-divider me-3">|</span>
                    <a href="tel:0411852999" class="btn-topbar-emergency">
                        <span class="pulse-dot"></span>
                        IGD 24 JAM: (0411) 852 999
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ====================================================================
         2. MAIN NAVBAR
         ==================================================================== -->
    <nav class="navbar navbar-expand-lg main-navbar sticky-top">
        <div class="container-fluid px-3 px-xl-5" style="max-width: 1440px;">
            <!-- Brand Logo with Shield Emblem -->
            <a class="navbar-brand-wrap" href="index.php">
                <div class="navbar-logo-badge">
                    <img src="assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain;">
                </div>
                <div>
                    <div class="navbar-brand-title">PUSKESMAS MAKASSAR</div>
                    <div class="navbar-brand-sub">KOTA MAKASSAR &bull; AKREDITASI PARIPURNA</div>
                </div>
            </a>

            <!-- Mobile Toggle -->
            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbarMenu">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Nav Links & Actions -->
            <div class="collapse navbar-collapse justify-content-end" id="mainNavbarMenu" style="visibility: visible !important;">
                <ul class="navbar-nav align-items-center gap-1 me-lg-3 mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom active" href="#beranda">Beranda</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#tentang">Tentang Kami</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#poliklinik">Poliklinik</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#fasilitas">Fasilitas</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#jadwal">Jadwal Dokter</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#galeri">Galeri</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom" href="#kontak">Kontak</a>
                    </li>
                </ul>

                <!-- Right Action Buttons -->
                <div class="d-flex align-items-center gap-2.5 ms-lg-2">
                    <!-- Search Trigger Icon -->
                    <button class="nav-search-btn" title="Cari Dokter atau Poli" onclick="document.getElementById('jadwal').scrollIntoView({behavior: 'smooth'}); document.getElementById('doctorSearchInput').focus();">
                        <i class="bi bi-search"></i>
                    </button>

                    <?php if (isset($_SESSION['user_id'])) : ?>
                        <a href="<?= getDashboardUrl($_SESSION['role']) ?>" class="btn-nav-dashboard">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                        <a href="logout.php" class="btn btn-outline-danger rounded-pill px-3 py-2 small fw-semibold" title="Keluar">
                            <i class="bi bi-box-arrow-right"></i>
                        </a>
                    <?php else : ?>
                        <a href="login.php" class="btn-nav-login">
                            Masuk
                        </a>
                        <a href="register.php" class="btn-nav-register">
                            Daftar Pasien
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- ====================================================================
         3. HERO SECTION (FOTO TUNGGAL GEDUNG PUSKESMAS)
         ==================================================================== -->
    <header class="hero-slider-section" id="beranda">
        <div class="hero-slider-bg" style="background-image: url('assets/img/gedung_puskesmas.jpg?v=<?= filemtime('assets/img/gedung_puskesmas.jpg') ?>');"></div>
        <div class="hero-gradient-overlay"></div>

        <div class="container position-relative">
            <div class="row align-items-center">
                <div class="col-lg-10">
                    <div class="hero-content-wrap">
                        <div class="hero-badge-tag">
                            <i class="bi bi-patch-check-fill text-gold"></i>
                           sistem informasi pelayanan masyarakat di puskesmas berbasis web
                        </div>
                        <h1 class="hero-main-title">
                            Melayani Sepenuh Hati,<br>
                            Membangun Masa Depan <span class="title-accent">Masyarakat Sehat</span>
                        </h1>
                        <p class="hero-lead-text">
                            Puskesmas Makassar menghadirkan pelayanan kesehatan primer berstandar paripurna, didukung dokter berpengalaman, teknologi antrean digital terintegrasi, dan fasilitas modern ramah keluarga.
                        </p>
                        <div class="hero-actions-wrap">
                            <?php if (isset($_SESSION['user_id'])) : ?>
                                <a href="pasien/index.php" class="btn-hero-primary">
                                    Ambil Antrean Online <i class="bi bi-arrow-right"></i>
                                </a>
                            <?php else : ?>
                                <a href="register.php" class="btn-hero-primary">
                                    Ambil Antrean Online <i class="bi bi-arrow-right"></i>
                                </a>
                            <?php endif; ?>
                            
                            <a href="#poliklinik" class="btn-hero-secondary">
                                Jelajahi Layanan <i class="bi bi-chevron-down ms-1"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- ====================================================================
         4. FLOATING FEATURE DOCK (OVERLAPPING HERO - 1:1 MATCH TO REFERENCE)
         ==================================================================== -->
    <div class="container floating-dock-wrapper">
        <div class="floating-dock-card">
            <div class="row g-0">
                <!-- Fitur 1: Antrean Digital -->
                <div class="col-md-6 col-lg feature-col-item">
                    <div class="feature-col-icon">
                        <i class="bi bi-laptop"></i>
                    </div>
                    <div class="feature-col-title">Antrean Digital</div>
                    <p class="feature-col-desc">Pendaftaran online mandiri &amp; hemat waktu antre</p>
                </div>

                <!-- Fitur 2: Dokter Berpengalaman -->
                <div class="col-md-6 col-lg feature-col-item">
                    <div class="feature-col-icon">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                    <div class="feature-col-title">Dokter Berdedikasi</div>
                    <p class="feature-col-desc">Tenaga medis &amp; perawat tersertifikasi resmi</p>
                </div>

                <!-- Fitur 3: UGD & Ambulans 24 Jam -->
                <div class="col-md-6 col-lg feature-col-item">
                    <div class="feature-col-icon">
                        <i class="bi bi-truck-front-fill"></i>
                    </div>
                    <div class="feature-col-title">UGD &amp; Ambulans 24 Jam</div>
                    <p class="feature-col-desc">Siaga cepat tanggap darurat dan rujukan 24/7</p>
                </div>

                <!-- Fitur 4: Pelayanan Holistik -->
                <div class="col-md-6 col-lg feature-col-item">
                    <div class="feature-col-icon">
                        <i class="bi bi-heart-pulse-fill"></i>
                    </div>
                    <div class="feature-col-title">Pelayanan Holistik</div>
                    <p class="feature-col-desc">Preventif, kuratif, &amp; edukasi hidup sehat</p>
                </div>

                <!-- Fitur 5: Lab & Farmasi Lengkap -->
                <div class="col-md-6 col-lg feature-col-item">
                    <div class="feature-col-icon">
                        <i class="bi bi-prescription2"></i>
                    </div>
                    <div class="feature-col-title">Lab &amp; Farmasi Lengkap</div>
                    <p class="feature-col-desc">Pemeriksaan klinis cepat dan apotek obat gratis BPJS</p>
                </div>
            </div>
        </div>
    </div>

    <!-- ====================================================================
         5. ABOUT SECTION ("WHO WE ARE" / PUSKESMAS MAKASSAR)
         ==================================================================== -->
    <section class="about-section" id="tentang">
        <div class="container">
            <div class="row align-items-center g-5">
                <!-- Kolom Kiri: Foto Fasilitas dengan Frame Elegan -->
                <div class="col-lg-6">
                    <div class="about-image-card">
                        <img src="assets/img/gedung_puskesmas.jpg?v=<?= filemtime('assets/img/gedung_puskesmas.jpg') ?>" alt="Gedung & Pelayanan Puskesmas Makassar">
                        <div class="about-top-badge">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 d-inline-block animate-pulse"></span>
                            <span>Pelayanan 24 Jam Non-Stop</span>
                        </div>
                        <div class="about-floating-badge">
                            <div class="about-badge-icon">
                                <i class="bi bi-patch-check-fill text-amber-400"></i>
                            </div>
                            <div>
                                <div style="font-size: 0.72rem; color: #fef08a; text-transform: uppercase; font-weight: 800; letter-spacing: 0.5px;">Akreditasi Paripurna</div>
                                <div style="font-size: 0.95rem; font-weight: 800; color: #ffffff;">Kementerian Kesehatan RI</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Narasi, Statistik 4 Kotak, & Tombol -->
                <div class="col-lg-6">
                    <span class="section-tag-gold">
                        <i class="bi bi-hospital text-amber-600"></i> Profil &amp; Mutu Layanan
                    </span>
                    <h2 class="about-title">
                        Pelayanan Kesehatan Primer <br class="d-none d-sm-inline">
                        <span class="text-emerald-800">Berstandar Paripurna</span>
                    </h2>
                    <p class="about-paragraph">
                        <strong>Puskesmas Makassar</strong> adalah fasilitas kesehatan tingkat pertama yang mengedepankan mutu terakreditasi, keselamatan pasien, dan kenyamanan keluarga. Berkomitmen menjadi garda terdepan melalui pendekatan promotif, preventif, serta kuratif terpadu yang didukung antrean dan rekam medis digital modern.
                    </p>

                    <!-- Poin Keunggulan Layanan Grid -->
                    <div class="row g-2.5 mb-4">
                        <div class="col-sm-6">
                            <div class="about-feature-box">
                                <div class="about-feature-icon bg-emerald-50 text-emerald-700">
                                    <i class="bi bi-patch-check-fill"></i>
                                </div>
                                <span>Mutu Paripurna Kemenkes</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-feature-box">
                                <div class="about-feature-icon bg-blue-50 text-blue-700">
                                    <i class="bi bi-clock-history"></i>
                                </div>
                                <span>UGD &amp; Ambulans 24 Jam</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-feature-box">
                                <div class="about-feature-icon bg-amber-50 text-amber-700">
                                    <i class="bi bi-hospital"></i>
                                </div>
                                <span>6 Poliklinik &amp; Dokter Ahli</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-feature-box">
                                <div class="about-feature-icon bg-purple-50 text-purple-700">
                                    <i class="bi bi-shield-check"></i>
                                </div>
                                <span>100% Layanan BPJS Terintegrasi</span>
                            </div>
                        </div>
                    </div>

                    <!-- 4 Statistics Counters Grid (Elevated Cards) -->
                    <div class="about-stats-grid">
                        <div class="stat-item">
                            <div class="stat-item-number text-gold">PARIPURNA</div>
                            <div class="stat-item-label">Akreditasi Mutu</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-item-number">1 : 15</div>
                            <div class="stat-item-label">Rasio Dokter</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-item-number">25+</div>
                            <div class="stat-item-label">Thn Pengabdian</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-item-number text-gold">100%</div>
                            <div class="stat-item-label">Layanan BPJS</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <button type="button" class="btn-forest-pill" data-bs-toggle="modal" data-bs-target="#modalPanduan">
                            PANDUAN &amp; ALUR BEROBAT <i class="bi bi-arrow-right"></i>
                        </button>
                        <a href="#jadwal" class="btn-schedule-pill">
                            <i class="bi bi-calendar-week text-emerald-700"></i> Jadwal Praktik Dokter
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ====================================================================
         6. SERVICES SECTION ("EXPLORE, LEARN, EXCEL." -> POLIKLINIK UNGGULAN)
         ==================================================================== -->
    <section class="services-section" id="poliklinik">
        <div class="container">
            <div class="row align-items-end mb-4">
                <div class="col-lg-8">
                    <span class="section-subtitle-tag">Poliklinik &amp; Spesialisasi</span>
                    <h2 class="section-main-heading">Pelayanan Medis Lengkap &amp; Terpercaya</h2>
                </div>
                <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                    <a href="#jadwal" class="btn-view-all-pill">
                        Lihat Jadwal Praktik <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>

            <div class="row g-4 align-items-stretch">
                <!-- Kolom Kiri: 4 Feature Mini Cards Grid (2x2) -->
                <div class="col-lg-8">
                    <div class="row g-4 h-100">
                        <!-- Poli Umum -->
                        <div class="col-md-6">
                            <div class="service-mini-card">
                                <div class="service-card-icon">
                                    <i class="bi bi-heart-pulse"></i>
                                </div>
                                <h3 class="service-card-title">Poli Umum</h3>
                                <p class="service-card-desc">
                                    Pemeriksaan kesehatan umum, diagnosis keluhan harian, penanganan penyakit kronis, serta rujukan medis terpadu BPJS.
                                </p>
                                <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="service-card-link">
                                    Daftar Layanan Ini <i class="bi bi-chevron-right"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Poli Gigi & Mulut -->
                        <div class="col-md-6">
                            <div class="service-mini-card">
                                <div class="service-card-icon">
                                    <i class="bi bi-emoji-smile"></i>
                                </div>
                                <h3 class="service-card-title">Poli Gigi &amp; Mulut</h3>
                                <p class="service-card-desc">
                                    Perawatan gigi menyeluruh, penambalan, pencabutan gigi, pembersihan karang (scaling), dan edukasi kesehatan mulut keluarga.
                                </p>
                                <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="service-card-link">
                                    Daftar Layanan Ini <i class="bi bi-chevron-right"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Poli KIA & KB -->
                        <div class="col-md-6">
                            <div class="service-mini-card">
                                <div class="service-card-icon">
                                    <i class="bi bi-people"></i>
                                </div>
                                <h3 class="service-card-title">Poli KIA, KB &amp; Imunisasi</h3>
                                <p class="service-card-desc">
                                    Pemeriksaan kehamilan (ANC), persalinan, pemantauan tumbuh kembang anak, imunisasi wajib bayi balita, dan program KB.
                                </p>
                                <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="service-card-link">
                                    Daftar Layanan Ini <i class="bi bi-chevron-right"></i>
                                </a>
                            </div>
                        </div>

                        <!-- Laboratorium & Farmasi -->
                        <div class="col-md-6">
                            <div class="service-mini-card">
                                <div class="service-card-icon">
                                    <i class="bi bi-prescription2"></i>
                                </div>
                                <h3 class="service-card-title">Laboratorium &amp; Farmasi</h3>
                                <p class="service-card-desc">
                                    Uji sampel darah rutin, gula darah, kolesterol, asam urat, tes urine lengkap, dan apotek obat yang terstandar Kemenkes RI.
                                </p>
                                <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="service-card-link">
                                    Daftar Layanan Ini <i class="bi bi-chevron-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: The Iconic Arched / Domed Card (1:1 Reference!) -->
                <div class="col-lg-4">
                    <div class="arch-card-wrapper">
                        <img src="assets/img/kegiatan_konsultasi.jpg" alt="Tenaga Medis Peduli Pasien">
                        <div class="arch-card-overlay"></div>
                        <div class="arch-card-badge">
                            <div class="arch-badge-title">Kesehatan Holistik</div>
                            <div class="arch-badge-sub">Raga &bull; Jiwa &bull; Nilai Kemanusiaan</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ====================================================================
         7. FACILITIES SECTION ("WORLD-CLASS INFRASTRUCTURE")
         ==================================================================== -->
    <section class="facilities-section" id="fasilitas">
        <div class="container">
            <div class="text-center mb-5">
                <span class="section-subtitle-tag">Sarana &amp; Prasarana Medis</span>
                <h2 class="section-main-heading">Fasilitas Berstandar Modern &amp; Higienis</h2>
                <p class="text-muted small mx-auto" style="max-width: 600px;">
                    Kebersihan lingkungan, kelengkapan alat diagnosa, dan kenyamanan ruang tunggu adalah prioritas utama kami untuk kesembuhan Anda.
                </p>
            </div>

            <div class="row g-4">
                <!-- Fasilitas 1: Ruang Tunggu -->
                <div class="col-md-6 col-lg-3">
                    <div class="facility-card-item">
                        <div class="facility-img-wrap">
                            <img src="assets/img/fasilitas_ruang_tunggu.jpg" alt="Ruang Tunggu Digital">
                            <div class="facility-overlap-icon">
                                <i class="bi bi-display"></i>
                            </div>
                        </div>
                        <div class="facility-content">
                            <h4 class="facility-title">Ruang Tunggu Digital</h4>
                            <p class="facility-desc">
                                Ruang tunggu ber-AC sejuk dengan monitor nomor antrean realtime, fasilitas ramah lansia, dan Wi-Fi gratis.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Fasilitas 2: Lab Klinis -->
                <div class="col-md-6 col-lg-3">
                    <div class="facility-card-item">
                        <div class="facility-img-wrap">
                            <img src="assets/img/fasilitas_laboratorium.jpg" alt="Laboratorium Medis">
                            <div class="facility-overlap-icon">
                                <i class="bi bi-eyedropper"></i>
                            </div>
                        </div>
                        <div class="facility-content">
                            <h4 class="facility-title">Laboratorium Uji Klinis</h4>
                            <p class="facility-desc">
                                Alat hematologi canggih dan strip reagen akurat untuk hasil uji diagnosa yang cepat dan terpercaya.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Fasilitas 3: Ruang Tindakan & Rawat Observasi -->
                <div class="col-md-6 col-lg-3">
                    <div class="facility-card-item">
                        <div class="facility-img-wrap">
                            <img src="assets/img/fasilitas_bersalin.jpg" alt="Ruang Tindakan & Observasi">
                            <div class="facility-overlap-icon">
                                <i class="bi bi-bandaid"></i>
                            </div>
                        </div>
                        <div class="facility-content">
                            <h4 class="facility-title">Ruang Tindakan &amp; Bersalin</h4>
                            <p class="facility-desc">
                                Tempat tidur observasi pasien berstandar steril, tabung oksigen sentral, dan peralatan persalinan higienis.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Fasilitas 4: Ambulans Siaga -->
                <div class="col-md-6 col-lg-3">
                    <div class="facility-card-item">
                        <div class="facility-img-wrap">
                            <img src="assets/img/fasilitas_ambulans.jpg" alt="Ambulans Siaga 24 Jam">
                            <div class="facility-overlap-icon">
                                <i class="bi bi-truck-front"></i>
                            </div>
                        </div>
                        <div class="facility-content">
                            <h4 class="facility-title">Ambulans Tanggap Darurat</h4>
                            <p class="facility-desc">
                                Armada transportasi darurat dengan peralatan resusitasi medis terpasang, siap mengantar rujukan ke RS rujukan.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tombol Center di bawah Fasilitas -->
            <div class="text-center mt-5">
                <button type="button" class="btn-view-all-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalPanduan">
                    LIHAT SELURUH FASILITAS &amp; SOP LAYANAN <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </section>

    <!-- ====================================================================
         8. ACTIVITIES & COMMUNITY EDUCATION (INTERACTIVE BENTO GRID)
         ==================================================================== -->
    <section class="gallery-strip-section py-12 md:py-16" id="galeri">
        <div class="container">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end mb-8 gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/10 border border-amber-500/30 text-amber-600 text-xs font-bold uppercase tracking-widest font-['Plus_Jakarta_Sans',sans-serif]">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                        <span>PROGRAM &amp; PENGABDIAN</span>
                    </div>
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight font-['Plus_Jakarta_Sans',sans-serif] mt-2 mb-0">
                        Aktivitas &amp; Edukasi Masyarakat
                    </h2>
                    <p class="text-slate-500 text-sm mt-1.5 mb-0 hidden sm:block">
                        Dokumentasi nyata kegiatan promotif, preventif, dan pelayanan kesehatan terpadu Puskesmas Makassar.
                    </p>
                </div>
                <a href="#galeri" onclick="openLightbox(0); return false;" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-slate-300 hover:border-amber-500 text-slate-700 hover:text-emerald-950 font-bold text-xs uppercase tracking-wider transition-all duration-300 hover:bg-amber-50 shadow-sm hover:shadow group no-underline whitespace-nowrap">
                    <span>LIHAT DOKUMENTASI</span>
                    <i class="bi bi-arrow-right transition-transform duration-300 group-hover:translate-x-1 text-amber-600"></i>
                </a>
            </div>

            <!-- Bento / Asymmetric Grid Galeri Interaktif (1 Utama Kiri + 4 Grid Kanan) -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-4 lg:gap-5">
                <!-- KARTU 1: Kartu Utama (Featured Hero Card) -->
                <div class="lg:col-span-5 h-80 sm:h-96 lg:h-full min-h-[380px] lg:min-h-[460px] relative rounded-3xl overflow-hidden group cursor-pointer shadow-md hover:shadow-2xl hover:shadow-emerald-950/25 transition-all duration-500"
                     onclick="openLightbox(0)">
                    <img src="assets/img/kegiatan_bias.jpg" 
                         alt="Bulan Imunisasi Anak Sekolah & Vaksinasi HPV" 
                         class="w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-105">
                    
                    <!-- Gradient Overlay -->
                    <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/95 via-emerald-950/45 to-transparent"></div>

                    <!-- Top Badges -->
                    <div class="absolute top-4 left-4 right-4 flex items-center justify-between z-10">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full backdrop-blur-md bg-white/20 border border-white/30 text-white text-xs font-bold shadow-sm">
                            <i class="bi bi-shield-plus text-amber-400"></i> Imunisasi &amp; BIAS
                        </span>
                        <div class="w-9 h-9 rounded-full backdrop-blur-md bg-white/20 hover:bg-white/30 border border-white/40 flex items-center justify-center text-white text-sm opacity-0 group-hover:opacity-100 transition-all duration-300 scale-95 group-hover:scale-100 shadow-md">
                            <i class="bi bi-arrows-fullscreen"></i>
                        </div>
                    </div>

                    <!-- Bottom Info -->
                    <div class="absolute bottom-0 inset-x-0 p-6 z-10">
                        <div class="flex items-center gap-3 text-xs text-emerald-200 mb-2 font-medium flex-wrap">
                            <span class="flex items-center gap-1.5">
                                <i class="bi bi-calendar3 text-amber-400"></i> 18 Nov 2026
                            </span>
                            <span>&bull;</span>
                            <span class="flex items-center gap-1.5">
                                <i class="bi bi-geo-alt-fill text-amber-400"></i> Wilayah Binaan Puskesmas
                            </span>
                        </div>
                        <h3 class="text-xl sm:text-2xl font-extrabold text-white tracking-tight leading-snug group-hover:text-amber-300 transition-colors font-['Plus_Jakarta_Sans',sans-serif] mb-2">
                            Bulan Imunisasi Anak Sekolah (BIAS) &amp; Vaksinasi HPV Nasional
                        </h3>
                        <p class="text-emerald-100/80 text-xs sm:text-sm line-clamp-2 leading-relaxed mb-0">
                            Pemberian vaksin campak, rubella, dan HPV bagi anak-anak usia sekolah dasar guna membentuk proteksi imunitas komunal generasi penerus bangsa.
                        </p>
                    </div>
                </div>

                <!-- KARTU 2, 3, 4, 5: Grid Kanan 2x2 -->
                <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4 lg:gap-5">
                    <!-- Kartu 2: Penyuluhan Gizi -->
                    <div class="relative h-60 sm:h-56 lg:h-[220px] rounded-2xl overflow-hidden group cursor-pointer shadow-md hover:shadow-xl hover:shadow-emerald-950/20 transition-all duration-300"
                         onclick="openLightbox(1)">
                        <img src="assets/img/kegiatan_stunting.jpg" 
                             alt="Penyuluhan Gizi & Stunting" 
                             class="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/95 via-emerald-950/40 to-transparent"></div>
                        
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between z-10">
                            <span class="backdrop-blur-md bg-white/20 border border-white/30 text-white text-[11px] font-bold px-3 py-1 rounded-full shadow-sm">
                                Penyuluhan Gizi
                            </span>
                            <div class="w-7 h-7 rounded-full backdrop-blur-md bg-white/20 border border-white/30 flex items-center justify-center text-white text-xs opacity-0 group-hover:opacity-100 transition-all duration-300">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </div>
                        </div>

                        <div class="absolute bottom-0 inset-x-0 p-4 z-10">
                            <div class="flex items-center gap-1.5 text-[11px] text-emerald-200 font-medium mb-1">
                                <i class="bi bi-calendar3 text-amber-400"></i> 15 Nov 2026
                            </div>
                            <h4 class="text-sm sm:text-base font-bold text-white tracking-tight group-hover:text-amber-300 transition-colors line-clamp-2 leading-snug mb-0 font-['Plus_Jakarta_Sans',sans-serif]">
                                Edukasi Gizi Seimbang &amp; Intervensi Cegah Stunting Balita
                            </h4>
                        </div>
                    </div>

                    <!-- Kartu 3: Cek Lansia & Prolanis -->
                    <div class="relative h-60 sm:h-56 lg:h-[220px] rounded-2xl overflow-hidden group cursor-pointer shadow-md hover:shadow-xl hover:shadow-emerald-950/20 transition-all duration-300"
                         onclick="openLightbox(2)">
                        <img src="assets/img/kegiatan_vaksin.jpg" 
                             alt="Vaksinasi & Rantai Dingin" 
                             class="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/95 via-emerald-950/40 to-transparent"></div>
                        
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between z-10">
                            <span class="backdrop-blur-md bg-white/20 border border-white/30 text-white text-[11px] font-bold px-3 py-1 rounded-full shadow-sm">
                                Vaksinasi Terpadu
                            </span>
                            <div class="w-7 h-7 rounded-full backdrop-blur-md bg-white/20 border border-white/30 flex items-center justify-center text-white text-xs opacity-0 group-hover:opacity-100 transition-all duration-300">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </div>
                        </div>

                        <div class="absolute bottom-0 inset-x-0 p-4 z-10">
                            <div class="flex items-center gap-1.5 text-[11px] text-emerald-200 font-medium mb-1">
                                <i class="bi bi-calendar3 text-amber-400"></i> 12 Nov 2026
                            </div>
                            <h4 class="text-sm sm:text-base font-bold text-white tracking-tight group-hover:text-amber-300 transition-colors line-clamp-2 leading-snug mb-0 font-['Plus_Jakarta_Sans',sans-serif]">
                                Pengelolaan Vaksin Standar Cold-Chain &amp; Imunisasi Lanjutan
                            </h4>
                        </div>
                    </div>

                    <!-- Kartu 4: Cek Lansia -->
                    <div class="relative h-60 sm:h-56 lg:h-[220px] rounded-2xl overflow-hidden group cursor-pointer shadow-md hover:shadow-xl hover:shadow-emerald-950/20 transition-all duration-300"
                         onclick="openLightbox(3)">
                        <img src="assets/img/kegiatan_lansia.jpg" 
                             alt="Pemeriksaan Rutin & Skrining PTM" 
                             class="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/95 via-emerald-950/40 to-transparent"></div>
                        
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between z-10">
                            <span class="backdrop-blur-md bg-white/20 border border-white/30 text-white text-[11px] font-bold px-3 py-1 rounded-full shadow-sm">
                                Cek Lansia &amp; PTM
                            </span>
                            <div class="w-7 h-7 rounded-full backdrop-blur-md bg-white/20 border border-white/30 flex items-center justify-center text-white text-xs opacity-0 group-hover:opacity-100 transition-all duration-300">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </div>
                        </div>

                        <div class="absolute bottom-0 inset-x-0 p-4 z-10">
                            <div class="flex items-center gap-1.5 text-[11px] text-emerald-200 font-medium mb-1">
                                <i class="bi bi-calendar3 text-amber-400"></i> 09 Nov 2026
                            </div>
                            <h4 class="text-sm sm:text-base font-bold text-white tracking-tight group-hover:text-amber-300 transition-colors line-clamp-2 leading-snug mb-0 font-['Plus_Jakarta_Sans',sans-serif]">
                                Skrining Tekanan Darah &amp; Pemeriksaan Lansia Prolanis
                            </h4>
                        </div>
                    </div>

                    <!-- Kartu 5: Layanan Medis -->
                    <div class="relative h-60 sm:h-56 lg:h-[220px] rounded-2xl overflow-hidden group cursor-pointer shadow-md hover:shadow-xl hover:shadow-emerald-950/20 transition-all duration-300"
                         onclick="openLightbox(4)">
                        <img src="assets/img/kegiatan_konsultasi.jpg" 
                             alt="Layanan Medis & Konsultasi Dokter" 
                             class="w-full h-full object-cover transition-transform duration-500 ease-out group-hover:scale-105">
                        <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/95 via-emerald-950/40 to-transparent"></div>
                        
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between z-10">
                            <span class="backdrop-blur-md bg-white/20 border border-white/30 text-white text-[11px] font-bold px-3 py-1 rounded-full shadow-sm">
                                Layanan Medis
                            </span>
                            <div class="w-7 h-7 rounded-full backdrop-blur-md bg-white/20 border border-white/30 flex items-center justify-center text-white text-xs opacity-0 group-hover:opacity-100 transition-all duration-300">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </div>
                        </div>

                        <div class="absolute bottom-0 inset-x-0 p-4 z-10">
                            <div class="flex items-center gap-1.5 text-[11px] text-emerald-200 font-medium mb-1">
                                <i class="bi bi-calendar3 text-amber-400"></i> 05 Nov 2026
                            </div>
                            <h4 class="text-sm sm:text-base font-bold text-white tracking-tight group-hover:text-amber-300 transition-colors line-clamp-2 leading-snug mb-0 font-['Plus_Jakarta_Sans',sans-serif]">
                                Pemeriksaan Fisik Terstandar &amp; Konsultasi Dokter Spesialis
                            </h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 9. ALUR PELAYANAN PASIEN RAWAT JALAN (PATIENT JOURNEY)
                 ================================================================ -->
            <div class="mt-14 pt-8 border-t border-slate-200/80">
                <!-- Header Section -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end mb-8 gap-4">
                    <div>
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/25 text-emerald-800 text-xs font-bold uppercase tracking-widest font-['Plus_Jakarta_Sans',sans-serif]">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
                            <span>PANDUAN &amp; ALUR LAYANAN</span>
                        </div>
                        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight font-['Plus_Jakarta_Sans',sans-serif] mt-2 mb-0">
                            Alur Pelayanan Pasien Rawat Jalan
                        </h2>
                        <p class="text-slate-500 text-sm mt-1 mb-0 max-w-2xl leading-relaxed">
                            Empat tahapan terstandar, cepat, dan transparan saat berobat di Puskesmas Makassar &mdash; mulai dari registrasi hingga penyerahan obat resep.
                        </p>
                    </div>
                    <button type="button" data-bs-toggle="modal" data-bs-target="#modalPanduan" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-slate-300 hover:border-emerald-600 text-slate-700 hover:text-emerald-950 font-bold text-xs uppercase tracking-wider transition-all duration-300 hover:bg-emerald-50/80 shadow-sm hover:shadow group no-underline whitespace-nowrap bg-white">
                        <i class="bi bi-file-earmark-medical-fill text-emerald-600 group-hover:scale-110 transition-transform"></i>
                        <span>SOP &amp; Syarat Berkas</span>
                        <i class="bi bi-chevron-right text-[10px] text-slate-400 group-hover:translate-x-0.5 transition-transform"></i>
                    </button>
                </div>

                <!-- 4 Steps Interactive Cards Grid with Connected Journey Flow -->
                <div class="relative">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 sm:gap-6">
                        <!-- Step 1: Pendaftaran & Triage -->
                        <div class="relative bg-white rounded-3xl p-6 border border-slate-200/90 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 group flex flex-col justify-between overflow-hidden">
                            <!-- Top Accent Line -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-400 to-amber-500"></div>
                            
                            <!-- Giant Background Numeral Watermark -->
                            <span class="absolute -right-2 -bottom-4 text-7xl font-black text-slate-100/70 select-none pointer-events-none font-['Cinzel',serif] group-hover:text-amber-500/10 transition-colors">
                                01
                            </span>

                            <div class="relative z-10">
                                <div class="flex items-center justify-between mb-5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold tracking-wide uppercase">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Tahap 01
                                    </span>
                                    <div class="w-12 h-12 rounded-2xl bg-amber-500/10 border border-amber-500/25 text-amber-600 flex items-center justify-center text-xl shadow-inner group-hover:scale-110 group-hover:bg-amber-500 group-hover:text-white transition-all duration-300">
                                        <i class="bi bi-person-vcard-fill"></i>
                                    </div>
                                </div>
                                
                                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-2 group-hover:text-emerald-900 transition-colors font-['Plus_Jakarta_Sans',sans-serif]">
                                    Pendaftaran &amp; Triage
                                </h3>
                                <p class="text-slate-600 text-xs sm:text-sm leading-relaxed mb-4">
                                    Ambil antrean mandiri secara online atau mesin tiket fisik, verifikasi identitas (KTP/BPJS), serta skrining awal tanda-tanda vital.
                                </p>
                            </div>

                            <div class="relative z-10 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100/80 text-slate-600 font-semibold text-[11px]">
                                    <i class="bi bi-clock-history text-amber-500"></i>
                                    <span>5 &ndash; 10 Menit</span>
                                </div>
                                <span class="text-[11px] font-semibold text-emerald-700 inline-flex items-center gap-1">
                                    Loket 1-3 <i class="bi bi-arrow-right-short"></i>
                                </span>
                            </div>
                        </div>

                        <!-- Step 2: Pemeriksaan Dokter -->
                        <div class="relative bg-white rounded-3xl p-6 border border-slate-200/90 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 group flex flex-col justify-between overflow-hidden">
                            <!-- Top Accent Line -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>

                            <!-- Giant Background Numeral Watermark -->
                            <span class="absolute -right-2 -bottom-4 text-7xl font-black text-slate-100/70 select-none pointer-events-none font-['Cinzel',serif] group-hover:text-emerald-500/10 transition-colors">
                                02
                            </span>

                            <div class="relative z-10">
                                <div class="flex items-center justify-between mb-5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold tracking-wide uppercase">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                        Tahap 02
                                    </span>
                                    <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 flex items-center justify-center text-xl shadow-inner group-hover:scale-110 group-hover:bg-emerald-600 group-hover:text-white transition-all duration-300">
                                        <!-- Stethoscope / Medical Pulse Icon (Always Renders Cleanly) -->
                                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M4.5 3v5a5.5 5.5 0 0 0 11 0V3"/>
                                            <path d="M6 3h-2a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1h2"/>
                                            <path d="M18 3h-2a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1h2"/>
                                            <path d="M10 13.5V17a4 4 0 0 0 4 4h1a4 4 0 0 0 4-4v-3"/>
                                            <circle cx="19" cy="14" r="2" fill="currentColor"/>
                                        </svg>
                                    </div>
                                </div>

                                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-2 group-hover:text-emerald-900 transition-colors font-['Plus_Jakarta_Sans',sans-serif]">
                                    Pemeriksaan Dokter
                                </h3>
                                <p class="text-slate-600 text-xs sm:text-sm leading-relaxed mb-4">
                                    Anamnesa klinis dan pemeriksaan fisik oleh dokter spesialis / umum di Poliklinik (Umum, Gigi, KIA/KB, Anak, atau Lansia).
                                </p>
                            </div>

                            <div class="relative z-10 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100/80 text-slate-600 font-semibold text-[11px]">
                                    <i class="bi bi-clock-history text-emerald-600"></i>
                                    <span>10 &ndash; 15 Menit</span>
                                </div>
                                <span class="text-[11px] font-semibold text-emerald-700 inline-flex items-center gap-1">
                                    Ruang Poli <i class="bi bi-arrow-right-short"></i>
                                </span>
                            </div>
                        </div>

                        <!-- Step 3: Penunjang / Tindakan Medis -->
                        <div class="relative bg-white rounded-3xl p-6 border border-slate-200/90 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 group flex flex-col justify-between overflow-hidden">
                            <!-- Top Accent Line -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-indigo-500"></div>

                            <!-- Giant Background Numeral Watermark -->
                            <span class="absolute -right-2 -bottom-4 text-7xl font-black text-slate-100/70 select-none pointer-events-none font-['Cinzel',serif] group-hover:text-blue-500/10 transition-colors">
                                03
                            </span>

                            <div class="relative z-10">
                                <div class="flex items-center justify-between mb-5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 border border-blue-200 text-blue-800 text-[11px] font-bold tracking-wide uppercase">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Tahap 03
                                    </span>
                                    <div class="w-12 h-12 rounded-2xl bg-blue-500/10 border border-blue-500/25 text-blue-600 flex items-center justify-center text-xl shadow-inner group-hover:scale-110 group-hover:bg-blue-600 group-hover:text-white transition-all duration-300">
                                        <i class="bi bi-clipboard2-pulse-fill"></i>
                                    </div>
                                </div>

                                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-2 group-hover:text-emerald-900 transition-colors font-['Plus_Jakarta_Sans',sans-serif]">
                                    Penunjang &amp; Laboratorium
                                </h3>
                                <p class="text-slate-600 text-xs sm:text-sm leading-relaxed mb-4">
                                    Bila terindikasi medis, pasien diarahkan ke Laboratorium terpadu (darah rutin, gula, urine) atau Ruang Tindakan Medis/Gawat Darurat.
                                </p>
                            </div>

                            <div class="relative z-10 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100/80 text-slate-600 font-semibold text-[11px]">
                                    <i class="bi bi-shield-check text-blue-500"></i>
                                    <span>Indikasi Klinis</span>
                                </div>
                                <span class="text-[11px] font-semibold text-blue-700 inline-flex items-center gap-1">
                                    Lab &amp; Tindakan <i class="bi bi-arrow-right-short"></i>
                                </span>
                            </div>
                        </div>

                        <!-- Step 4: Farmasi & Edukasi Obat -->
                        <div class="relative bg-white rounded-3xl p-6 border border-slate-200/90 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 group flex flex-col justify-between overflow-hidden">
                            <!-- Top Accent Line -->
                            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-pink-500"></div>

                            <!-- Giant Background Numeral Watermark -->
                            <span class="absolute -right-2 -bottom-4 text-7xl font-black text-slate-100/70 select-none pointer-events-none font-['Cinzel',serif] group-hover:text-purple-500/10 transition-colors">
                                04
                            </span>

                            <div class="relative z-10">
                                <div class="flex items-center justify-between mb-5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-purple-50 border border-purple-200 text-purple-800 text-[11px] font-bold tracking-wide uppercase">
                                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                                        Tahap 04
                                    </span>
                                    <div class="w-12 h-12 rounded-2xl bg-purple-500/10 border border-purple-500/25 text-purple-600 flex items-center justify-center text-xl shadow-inner group-hover:scale-110 group-hover:bg-purple-600 group-hover:text-white transition-all duration-300">
                                        <i class="bi bi-capsule-pill"></i>
                                    </div>
                                </div>

                                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-2 group-hover:text-emerald-900 transition-colors font-['Plus_Jakarta_Sans',sans-serif]">
                                    Farmasi &amp; Edukasi Obat
                                </h3>
                                <p class="text-slate-600 text-xs sm:text-sm leading-relaxed mb-4">
                                    Penyerahan obat resep digital (E-Resep) di loket Apotek disertai edukasi dosis, aturan pakai, serta konsultasi farmasi oleh apoteker.
                                </p>
                            </div>

                            <div class="relative z-10 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100/80 text-slate-600 font-semibold text-[11px]">
                                    <i class="bi bi-clock-history text-purple-500"></i>
                                    <span>5 &ndash; 10 Menit</span>
                                </div>
                                <span class="text-[11px] font-semibold text-purple-700 inline-flex items-center gap-1">
                                    Loket Obat <i class="bi bi-check-circle-fill text-emerald-600"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>


            </div>
        </div>
    </section>

    <!-- ====================================================================
         10. DOCTOR SCHEDULE SECTION (ELEVATED LUXURY TABLE)
         ==================================================================== -->
    <section class="schedule-section" id="jadwal">
        <div class="container">
            <div class="text-center mb-6">
                <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/25 text-emerald-800 text-xs font-bold uppercase tracking-widest font-['Plus_Jakarta_Sans',sans-serif] mb-3">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
                    <span>INFORMASI JADWAL PRAKTIK</span>
                </div>
                <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight font-['Plus_Jakarta_Sans',sans-serif] mb-2">
                    Jadwal Dokter Puskesmas Makassar
                </h2>
                <p class="text-slate-500 text-sm max-w-xl mx-auto leading-relaxed">
                    Cari jadwal dokter spesialis dan dokter umum yang bertugas sebelum berkunjung untuk memastikan ketersediaan layanan poliklinik.
                </p>
            </div>

            <!-- Search & Filter Bar -->
            <div class="row g-3 align-items-center justify-content-between mb-3">
                <div class="col-lg-5 col-md-6">
                    <div class="schedule-search-box">
                        <i class="bi bi-search text-emerald-700 text-base me-2.5"></i>
                        <input type="text" id="doctorSearchInput" class="schedule-search-input" placeholder="Ketik nama dokter atau poli..." onkeyup="filterDoctors()">
                    </div>
                </div>
                <div class="col-lg-7 col-md-6 text-md-end">
                    <div class="d-inline-flex gap-2 flex-wrap" id="poliFilterContainer">
                        <button class="filter-pill-btn active" onclick="filterByPoli('all', this)">
                            <i class="bi bi-grid-fill text-xs me-1"></i> Semua Poli
                        </button>
                        <?php 
                        $uniquePolis = [];
                        foreach ($dokters as $d) {
                            if (!empty($d['nama_poli']) && !in_array($d['nama_poli'], $uniquePolis)) {
                                $uniquePolis[] = $d['nama_poli'];
                            }
                        }
                        foreach ($uniquePolis as $up) : ?>
                            <button class="filter-pill-btn" onclick="filterByPoli('<?= htmlspecialchars(strtolower($up)) ?>', this)">
                                <?= htmlspecialchars($up) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Table Card -->
            <div class="doctor-table-card table-responsive">
                <table class="table doctor-table align-middle" id="doctorTable">
                    <thead>
                        <tr>
                            <th style="min-width: 260px;">Dokter Bertugas</th>
                            <th style="min-width: 170px;">Poliklinik</th>
                            <th style="min-width: 240px;">Hari &amp; Jam Praktik</th>
                            <th class="text-center" style="min-width: 130px;">Status</th>
                            <th class="text-end" style="min-width: 160px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($dokters) > 0) : ?>
                            <?php foreach ($dokters as $d) : 
                                $poliRaw = strtolower($d['nama_poli'] ?? '');
                                $badgeClass = 'umum';
                                $poliIcon = 'bi-hospital-fill';
                                if (str_contains($poliRaw, 'gigi')) {
                                    $badgeClass = 'gigi';
                                    $poliIcon = 'bi-emoji-smile-fill';
                                } elseif (str_contains($poliRaw, 'kia') || str_contains($poliRaw, 'ibu') || str_contains($poliRaw, 'anak')) {
                                    $badgeClass = 'kia';
                                    $poliIcon = 'bi-people-fill';
                                }
                            ?>
                                <tr class="doctor-row" data-name="<?= htmlspecialchars(strtolower($d['nama_dokter'])) ?>" data-poli="<?= htmlspecialchars(strtolower($d['nama_poli'] ?? '')) ?>">
                                    <!-- Nama Dokter & Avatar -->
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="doctor-avatar-circle">
                                                <i class="bi bi-person-heart"></i>
                                            </div>
                                            <div>
                                                <div class="doctor-name-text"><?= htmlspecialchars($d['nama_dokter']) ?></div>
                                                <div class="inline-flex items-center gap-1.5 text-xs text-slate-500">
                                                    <i class="bi bi-patch-check-fill text-emerald-600"></i>
                                                    <span>Tenaga Medis Bersertifikat</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Poliklinik -->
                                    <td>
                                        <span class="doctor-badge-tag <?= $badgeClass ?>">
                                            <i class="bi <?= $poliIcon ?>"></i>
                                            <?= htmlspecialchars($d['nama_poli'] ?? 'Umum') ?>
                                        </span>
                                    </td>

                                    <!-- Hari & Jam -->
                                    <td>
                                        <div class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 bg-slate-50 px-3 py-1.5 rounded-xl border border-slate-200/60">
                                            <i class="bi bi-clock-history text-amber-500"></i>
                                            <span><?= htmlspecialchars($d['jadwal'] ?? 'Senin - Jumat (08:00 - 14:00)') ?></span>
                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="text-center">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200/80 text-emerald-800 text-xs font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
                                            <span>Aktif</span>
                                        </span>
                                    </td>

                                    <!-- Tombol Aksi -->
                                    <td class="text-end">
                                        <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="btn-book-antrean">
                                            <span>Ambil Antrean</span>
                                            <i class="bi bi-arrow-right-short text-base"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="bi bi-calendar-x fs-1 d-block mb-2 text-secondary"></i>
                                    Belum ada data dokter yang bertugas.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Catatan Bawah Jadwal -->
            <div class="mt-4 p-4 rounded-2xl bg-white border border-slate-200/80 shadow-xs flex flex-col sm:flex-row justify-between items-center gap-3 text-xs text-slate-600">
                <div class="flex items-center gap-2">
                    <i class="bi bi-info-circle-fill text-amber-500 text-sm"></i>
                    <span>Jadwal dapat mengalami penyesuaian saat tugas kedaruratan atau operasi lapangan.</span>
                </div>
                <div class="flex items-center gap-2 font-semibold">
                    <span>Layanan UGD &amp; Ambulans:</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-ping"></span> 24 Jam Non-Stop
                    </span>
                </div>
            </div>
        </div>
    </section>

    <!-- ====================================================================
         11. MODAL PANDUAN PASIEN & PENGUNJUNG
         ==================================================================== -->
    <div class="modal fade" id="modalPanduan" tabindex="-1" aria-labelledby="modalPanduanLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, #063b2c 0%, #0a4d3a 100%); padding: 22px 28px; border-bottom: 2px solid #df9f1a;">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width: 44px; height: 44px; background: rgba(255,255,255,0.15); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
                            <i class="bi bi-journal-medical"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="modalPanduanLabel" style="font-family: var(--font-heading);">Panduan Pasien &amp; Pengunjung</h5>
                            <small class="text-white-50">Tata Cara Pendaftaran, Pelayanan BPJS, &amp; Jam Operasional</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4" style="background: #fafbf9;">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-4 bg-white rounded-4 border h-100 shadow-sm">
                                <h6 class="fw-bold mb-3 d-flex align-items-center gap-2" style="color: #063b2c;">
                                    <i class="bi bi-1-circle-fill text-gold"></i> Alur Pendaftaran Pasien
                                </h6>
                                <ol class="ps-3 small text-muted" style="line-height: 2;">
                                    <li>Ambil tiket antrean mandiri secara online melalui website ini.</li>
                                    <li>Tunjukkan NIK / KTP dan Kartu BPJS Kesehatan di loket konfirmasi.</li>
                                    <li>Menunggu di ruang tunggu poliklinik tujuan sesuai panggilan monitor.</li>
                                    <li>Konsultasi dengan dokter bertugas dan ambil obat di loket farmasi.</li>
                                </ol>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-4 bg-white rounded-4 border h-100 shadow-sm">
                                <h6 class="fw-bold mb-3 d-flex align-items-center gap-2" style="color: #063b2c;">
                                    <i class="bi bi-shield-check text-gold"></i> Hak &amp; Tata Tertib Pasien
                                </h6>
                                <ul class="ps-3 small text-muted" style="line-height: 2;">
                                    <li>Dilarang merokok di seluruh area fasilitas pelayanan kesehatan.</li>
                                    <li>Mendapatkan informasi diagnosa medis yang jelas dan transparan.</li>
                                    <li>Menjaga ketenangan dan kebersihan lingkungan puskesmas.</li>
                                    <li>Layanan Unit Gawat Darurat (UGD) siap melayani 24 Jam non-stop.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-white border-top py-3 px-4">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                    <a href="<?= isset($_SESSION['user_id']) ? 'pasien/index.php' : 'register.php' ?>" class="btn-cta-gold">
                        Ambil Antrean Sekarang
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ====================================================================
         12. FOOTER SECTION (5 COLUMNS - 1:1 MATCH TO REFERENCE)
         ==================================================================== -->
    <footer class="main-footer" id="kontak">
        <div class="container">
            <div class="row g-4">
                <!-- Kolom 1: Logo & Deskripsi -->
                <div class="col-lg-3 col-md-6">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <div class="navbar-logo-badge" style="width: 40px; height: 40px; border-width: 1.5px;">
                            <img src="assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain;">
                        </div>
                        <div class="footer-logo-title">PUSKESMAS MAKASSAR</div>
                    </div>
                    <p class="small text-white-50" style="line-height: 1.8;">
                        Fasilitas Pelayanan Kesehatan Tingkat Pertama terakreditasi paripurna yang berdedikasi melayani seluruh masyarakat dengan empati, profesionalisme, dan teknologi digital terpadu.
                    </p>
                    <div class="d-flex mt-3">
                        <a href="#" class="footer-social-btn" title="Facebook"><i class="bi bi-facebook"></i></a>
                        <a href="#" class="footer-social-btn" title="Instagram"><i class="bi bi-instagram"></i></a>
                        <a href="#" class="footer-social-btn" title="Twitter"><i class="bi bi-twitter-x"></i></a>
                        <a href="#" class="footer-social-btn" title="YouTube"><i class="bi bi-youtube"></i></a>
                    </div>
                </div>

                <!-- Kolom 2: Menu Cepat (Quick Links) -->
                <div class="col-lg-2 col-md-6">
                    <div class="footer-col-title">Menu Cepat</div>
                    <ul class="footer-links-list">
                        <li><a href="#beranda">Beranda</a></li>
                        <li><a href="#tentang">Tentang Kami</a></li>
                        <li><a href="#poliklinik">Poliklinik</a></li>
                        <li><a href="#fasilitas">Fasilitas</a></li>
                        <li><a href="#jadwal">Jadwal Dokter</a></li>
                        <li><a href="#galeri">Galeri Kegiatan</a></li>
                    </ul>
                </div>

                <!-- Kolom 3: Informasi Pasien -->
                <div class="col-lg-2 col-md-6">
                    <div class="footer-col-title">Informasi</div>
                    <ul class="footer-links-list">
                        <li><a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan">Alur Pendaftaran</a></li>
                        <li><a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan">Layanan BPJS</a></li>
                        <li><a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan">Hak &amp; Kewajiban</a></li>
                        <li><a href="tel:0411852999">Ambulans 24 Jam</a></li>
                        <li><a href="login.php">Portal Login</a></li>
                    </ul>
                </div>

                <!-- Kolom 4: Kontak Kami -->
                <div class="col-lg-2 col-md-6">
                    <div class="footer-col-title">Kontak Kami</div>
                    <div class="small text-white-50 mb-2">
                        <i class="bi bi-geo-alt-fill text-gold me-1"></i> Jl. Veteran Selatan No. 128, Mariso, Makassar
                    </div>
                    <div class="small text-white-50 mb-2">
                        <i class="bi bi-telephone-fill text-gold me-1"></i> (0411) 852 119
                    </div>
                    <div class="small text-white-50 mb-2">
                        <i class="bi bi-whatsapp text-gold me-1"></i> 0811-4567-890
                    </div>
                    <div class="small text-white-50">
                        <i class="bi bi-envelope-fill text-gold me-1"></i> info@puskesmas-makassar.go.id
                    </div>
                </div>

                <!-- Kolom 5: Buletin Info Sehat (Newsletter) -->
                <div class="col-lg-3 col-md-6">
                    <div class="footer-col-title">Buletin Info Sehat</div>
                    <p class="small text-white-50 mb-3" style="line-height: 1.6;">
                        Dapatkan jadwal imunisasi, informasi donor darah, dan tips pola hidup sehat langsung ke email Anda.
                    </p>
                    <form onsubmit="event.preventDefault(); alert('Terima kasih! Anda telah terdaftar dalam buletin edukasi Puskesmas Makassar.'); this.reset();">
                        <div class="footer-newsletter-wrap">
                            <input type="email" class="footer-newsletter-input" placeholder="Masukkan alamat email..." required>
                            <button type="submit" class="footer-newsletter-btn" title="Kirim">
                                <i class="bi bi-arrow-right-short fs-5"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Sub Footer (Copyright & Legal) -->
            <div class="footer-bottom-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    &copy; <?= date('Y') ?> Puskesmas Makassar. Terakreditasi Paripurna Kemenkes RI. Seluruh Hak Cipta Dilindungi.
                </div>
                <div class="d-flex gap-3 small">
                    <a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan" class="text-secondary text-decoration-none">Kebijakan Privasi</a>
                    <span class="text-secondary">&bull;</span>
                    <a href="#panduan" data-bs-toggle="modal" data-bs-target="#modalPanduan" class="text-secondary text-decoration-none">Syarat &amp; Ketentuan</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom Script for Search, Filter & Sticky Nav -->
    <script>
        // Sticky Navbar shadow on scroll
        window.addEventListener('scroll', () => {
            const nav = document.querySelector('.main-navbar');
            if (window.scrollY > 40) {
                nav?.classList.add('scrolled');
            } else {
                nav?.classList.remove('scrolled');
            }
        });

        // Filter Dokter Berdasarkan Poliklinik & Pencarian Teks
        let currentPoliFilter = 'all';

        function filterByPoli(poliName, btn) {
            currentPoliFilter = poliName;
            document.querySelectorAll('.filter-pill-btn').forEach(b => b.classList.remove('active'));
            if (btn) btn.classList.add('active');
            applyDoctorFilter();
        }

        function filterDoctors() {
            applyDoctorFilter();
        }

        function applyDoctorFilter() {
            const query = (document.getElementById('doctorSearchInput')?.value || '').toLowerCase().trim();
            const rows = document.querySelectorAll('.doctor-row');

            rows.forEach(row => {
                const name = (row.getAttribute('data-name') || '').toLowerCase();
                const poli = (row.getAttribute('data-poli') || '').toLowerCase();

                const matchesQuery = name.includes(query) || poli.includes(query);
                const matchesPoli = (currentPoliFilter === 'all') || poli.includes(currentPoliFilter);

                if (matchesQuery && matchesPoli) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // ====================================================================
        // LIGHTBOX MODAL DOKUMENTASI KEGIATAN PUSKESMAS (VANILLA JS)
        // ====================================================================
        const dokumentasiData = [
            {
                kategori: "Imunisasi & BIAS",
                judul: "Bulan Imunisasi Anak Sekolah (BIAS) & Vaksinasi HPV Nasional",
                tanggal: "18 Nov 2026",
                lokasi: "Wilayah Binaan Puskesmas Makassar",
                gambar: "assets/img/kegiatan_bias.jpg",
                deskripsi: "Pelaksanaan program Bulan Imunisasi Anak Sekolah (BIAS) secara serentak untuk memberikan perlindungan kekebalan tubuh jangka panjang bagi anak-anak usia sekolah dasar terhadap penyakit campak, rubella, dan HPV demi generasi sehat berdaya saing."
            },
            {
                kategori: "Penyuluhan Gizi",
                judul: "Edukasi Gizi Seimbang & Intervensi Cegah Stunting Balita",
                tanggal: "15 Nov 2026",
                lokasi: "Aula Posyandu Melati RW 04",
                gambar: "assets/img/kegiatan_stunting.jpg",
                deskripsi: "Penyuluhan intensif mengenai pentingnya pemberian makanan pendamping ASI (MP-ASI) kaya protein hewani, demonstrasi pengolahan menu bergizi lokal, dan pengukuran kurva KMS balita untuk memastikan target zero new stunting."
            },
            {
                kategori: "Vaksinasi Terpadu",
                judul: "Pengelolaan Vaksin Standar Cold-Chain & Imunisasi Lanjutan",
                tanggal: "12 Nov 2026",
                lokasi: "Ruang Vaksinasi Puskesmas Makassar",
                gambar: "assets/img/kegiatan_vaksin.jpg",
                deskripsi: "Penerapan standar operasional ketat dalam pemeliharaan suhu rantai dingin (cold-chain) vaksinasi serta prosedur injeksi aman steril oleh perawat dan bidan bersertifikat Kemenkes RI."
            },
            {
                kategori: "Cek Lansia & PTM",
                judul: "Skrining Tekanan Darah & Pemeriksaan Lansia Prolanis",
                tanggal: "09 Nov 2026",
                lokasi: "Posbindu PTM Kelurahan Sawerigading",
                gambar: "assets/img/kegiatan_lansia.jpg",
                deskripsi: "Pemeriksaan kesehatan berkala dan skrining Penyakit Tidak Menular (PTM) meliputi tekanan darah, gula darah sewaktu, dan konseling kepatuhan terapi obat kronis bagi peserta program Prolanis Puskesmas."
            },
            {
                kategori: "Layanan Medis",
                judul: "Pemeriksaan Fisik Terstandar & Konsultasi Dokter Spesialis",
                tanggal: "05 Nov 2026",
                lokasi: "Poli Rawat Jalan Terpadu",
                gambar: "assets/img/kegiatan_konsultasi.jpg",
                deskripsi: "Pemeriksaan auskultasi dan diagnostik klinis komprehensif oleh dokter ahli untuk deteksi dini keluhan respirasi, jantung, serta penentuan rujukan terarah berbasis rekam medis terpadu SIMPUS."
            }
        ];

        let currentLbIndex = 0;

        function openLightbox(index) {
            if (index < 0 || index >= dokumentasiData.length) return;
            currentLbIndex = index;
            renderLightboxContent();
            const modal = document.getElementById('lightboxModal');
            if (modal) {
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeLightbox() {
            const modal = document.getElementById('lightboxModal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        }

        function renderLightboxContent() {
            const item = dokumentasiData[currentLbIndex];
            if (!item) return;
            const img = document.getElementById('lbImage');
            const badge = document.getElementById('lbBadge');
            const tgl = document.getElementById('lbTanggal');
            const lok = document.getElementById('lbLokasi');
            const judul = document.getElementById('lbJudul');
            const desk = document.getElementById('lbDeskripsi');

            if (img) { img.src = item.gambar; img.alt = item.judul; }
            if (badge) badge.innerText = item.kategori;
            if (tgl) tgl.innerText = item.tanggal;
            if (lok) lok.innerText = item.lokasi;
            if (judul) judul.innerText = item.judul;
            if (desk) desk.innerText = item.deskripsi;
        }

        function nextLightbox() {
            currentLbIndex = (currentLbIndex + 1) % dokumentasiData.length;
            renderLightboxContent();
        }

        function prevLightbox() {
            currentLbIndex = (currentLbIndex - 1 + dokumentasiData.length) % dokumentasiData.length;
            renderLightboxContent();
        }

        function handleLightboxBackdrop(e) {
            if (e.target.id === 'lightboxModal') {
                closeLightbox();
            }
        }

        window.addEventListener('keydown', function(e) {
            const modal = document.getElementById('lightboxModal');
            if (modal && !modal.classList.contains('hidden')) {
                if (e.key === 'Escape') closeLightbox();
                if (e.key === 'ArrowRight') nextLightbox();
                if (e.key === 'ArrowLeft') prevLightbox();
            }
        });
    </script>

    <!-- ====================================================================
         MODAL LIGHTBOX DETAIL DOKUMENTASI (VANILLA JS LIGHTBOX)
         ==================================================================== -->
    <div id="lightboxModal" 
         class="fixed inset-0 z-[99999] bg-black/85 backdrop-blur-md hidden flex items-center justify-center p-3 sm:p-5 transition-all duration-300"
         onclick="handleLightboxBackdrop(event)">
        <div class="relative w-full max-w-3xl bg-slate-900 border border-slate-700/60 rounded-3xl overflow-hidden shadow-2xl flex flex-col max-h-[92vh]"
             onclick="event.stopPropagation()">
            
            <!-- Floating Navigation & Close Controls -->
            <div class="absolute top-4 right-4 z-20 flex items-center gap-2">
                <button type="button" 
                        onclick="prevLightbox()" 
                        class="w-9 h-9 sm:w-10 sm:h-10 rounded-full backdrop-blur-md bg-black/50 hover:bg-black/80 border border-white/20 text-white flex items-center justify-center transition-all duration-200" 
                        title="Foto Sebelumnya">
                    <i class="bi bi-chevron-left text-base sm:text-lg"></i>
                </button>
                <button type="button" 
                        onclick="nextLightbox()" 
                        class="w-9 h-9 sm:w-10 sm:h-10 rounded-full backdrop-blur-md bg-black/50 hover:bg-black/80 border border-white/20 text-white flex items-center justify-center transition-all duration-200" 
                        title="Foto Berikutnya">
                    <i class="bi bi-chevron-right text-base sm:text-lg"></i>
                </button>
                <button type="button" 
                        onclick="closeLightbox()" 
                        class="w-9 h-9 sm:w-10 sm:h-10 rounded-full backdrop-blur-md bg-black/50 hover:bg-rose-600/90 border border-white/20 text-white flex items-center justify-center transition-all duration-200 text-xl font-bold ml-1" 
                        title="Tutup (Esc)">
                    &times;
                </button>
            </div>

            <!-- Image Area -->
            <div class="relative w-full h-64 sm:h-80 md:h-96 bg-black flex items-center justify-center overflow-hidden flex-shrink-0">
                <img id="lbImage" 
                     src="" 
                     alt="Dokumentasi Kegiatan" 
                     class="w-full h-full object-cover transition-all duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-transparent to-transparent"></div>
            </div>

            <!-- Content Details Area -->
            <div class="p-5 sm:p-7 bg-slate-900 text-white overflow-y-auto">
                <div class="flex items-center gap-3 mb-2.5 flex-wrap">
                    <span id="lbBadge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40"></span>
                    <span class="text-xs text-slate-400 flex items-center gap-1.5">
                        <i class="bi bi-calendar3 text-amber-400"></i>
                        <span id="lbTanggal"></span>
                    </span>
                    <span class="text-slate-600">•</span>
                    <span class="text-xs text-slate-400 flex items-center gap-1.5">
                        <i class="bi bi-geo-alt-fill text-amber-400"></i>
                        <span id="lbLokasi"></span>
                    </span>
                </div>
                <h3 id="lbJudul" class="text-lg sm:text-xl md:text-2xl font-extrabold text-white tracking-tight leading-snug mb-2 font-['Plus_Jakarta_Sans',sans-serif]"></h3>
                <p id="lbDeskripsi" class="text-slate-300 text-xs sm:text-sm md:text-base leading-relaxed mb-0"></p>
            </div>
        </div>
    </div>

    <!-- Floating Back to Top Button with Circular Progress Ring -->
    <button type="button" id="btnBackToTop" title="Kembali ke Atas" onclick="window.scrollTo({top: 0, behavior: 'smooth'})">
        <svg class="progress-ring" viewBox="0 0 48 48">
            <circle id="backToTopCircle" cx="24" cy="24" r="21"></circle>
        </svg>
        <i class="bi bi-arrow-up relative z-10"></i>
    </button>

    <!-- Luxury Scroll Reveal, Parallax & Progress Animation Script -->
    <script>
        (function initScrollAnimations() {
            const progressBar = document.getElementById('scrollProgressBar');
            const backToTop = document.getElementById('btnBackToTop');
            const ringCircle = document.getElementById('backToTopCircle');
            const ringCircumference = 132;
            const heroBg = document.querySelector('.hero-section .carousel-inner, .hero-bg-overlay');

            // 1. Update scroll progress bar, circular ring & subtle hero parallax
            window.addEventListener('scroll', function() {
                const scrollTop = window.scrollY || document.documentElement.scrollTop;
                const docHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;
                const ratio = docHeight > 0 ? Math.min(1, Math.max(0, scrollTop / docHeight)) : 0;

                if (progressBar) progressBar.style.width = (ratio * 100) + '%';
                if (ringCircle) {
                    ringCircle.style.strokeDashoffset = ringCircumference - (ratio * ringCircumference);
                }
                if (backToTop) {
                    if (scrollTop > 360) {
                        backToTop.classList.add('show');
                    } else {
                        backToTop.classList.remove('show');
                    }
                }
                if (heroBg && scrollTop < 700) {
                    heroBg.style.transform = 'translate3d(0, ' + (scrollTop * 0.14) + 'px, 0)';
                }
            }, { passive: true });

            // 2. Apply multi-directional luxury reveal choreography
            const applyReveal = (selector, extraClass, staggerMs) => {
                const els = document.querySelectorAll(selector);
                els.forEach((el, idx) => {
                    el.classList.add('scroll-reveal');
                    if (extraClass) el.classList.add(extraClass);
                    if (staggerMs > 0) {
                        el.style.transitionDelay = (Math.min(idx, 6) * staggerMs) + 'ms';
                    }
                });
                return els;
            };

            const allTargets = [
                ...applyReveal('.about-section .container > .row > div:first-child', 'reveal-left', 0),
                ...applyReveal('.about-section .container > .row > div:last-child', 'reveal-right', 120),
                ...applyReveal('.services-section .section-header-wrap, .facilities-section .section-header-wrap, #jadwal .text-center', 'reveal-zoom', 0),
                ...applyReveal('.services-section .row > div, .facilities-section .row > div', 'reveal-pop', 90),
                ...applyReveal('#galeri .grid > div', 'reveal-pop', 85),
                ...applyReveal('#jadwal .doctor-table-card', 'reveal-zoom', 0),
                ...applyReveal('#jadwal .doctor-row', '', 45),
                ...applyReveal('.main-footer .row > div', 'reveal-pop', 75)
            ];

            if (!('IntersectionObserver' in window)) {
                allTargets.forEach(el => el.classList.add('is-visible'));
                return;
            }

            const observer = new IntersectionObserver((entries, obs) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        obs.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.08,
                rootMargin: '0px 0px -35px 0px'
            });

            allTargets.forEach(el => observer.observe(el));
        })();
    </script>
</body>
</html>
