<?php
session_start();
require_once 'config/koneksi.php';

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error   = '';
$success = '';
$old     = $_POST ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username      = trim($_POST['username'] ?? '');
    $password      = trim($_POST['password'] ?? '');
    $nik           = trim($_POST['nik'] ?? '');
    $nama          = trim($_POST['nama'] ?? '');
    $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
    $alamat        = trim($_POST['alamat'] ?? '');

    if (empty($username) || empty($password) || empty($nik) || empty($nama) || empty($tanggal_lahir)) {
        $error = 'Harap isi semua field yang wajib!';
    } elseif (strlen($nik) < 8 || !ctype_digit($nik)) {
        $error = 'NIK harus berupa angka (minimal 8 digit, standar 16 digit)!';
    } else {
        // Normalisasi & validasi tanggal lahir (menangani salah ketik tahun 5 digit seperti 72006)
        $tgl_clean = $tanggal_lahir;
        if (preg_match('/^(\d+)-(\d{1,2})-(\d{1,2})$/', $tanggal_lahir, $m)) {
            $y  = $m[1];
            $mo = (int)$m[2];
            $d  = (int)$m[3];
            if (strlen($y) > 4) {
                $last4 = substr($y, -4);
                if ((int)$last4 >= 1900 && (int)$last4 <= (int)date('Y')) {
                    $y = $last4;
                }
            }
            $tgl_clean = sprintf('%04d-%02d-%02d', (int)$y, $mo, $d);
        }

        $parts = explode('-', $tgl_clean);
        $isValidDate = false;
        if (count($parts) === 3) {
            $year  = (int)$parts[0];
            $month = (int)$parts[1];
            $day   = (int)$parts[2];
            if (checkdate($month, $day, $year) && $year >= 1900 && $year <= (int)date('Y') && $tgl_clean <= date('Y-m-d')) {
                $isValidDate = true;
                $tanggal_lahir = $tgl_clean;
                $old['tanggal_lahir'] = $tgl_clean;
            }
        }

        if (!$isValidDate) {
            $error = 'Format tanggal lahir tidak valid atau melebihi tanggal hari ini!';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $error = 'Username sudah digunakan, silakan pilih yang lain!';
            } else {
                $stmt = $pdo->prepare("SELECT id_pasien FROM pasien WHERE nik = ?");
                $stmt->execute([$nik]);
                if ($stmt->fetch()) {
                    $error = 'NIK sudah terdaftar di sistem!';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'pasien')")->execute([$username, $hashed]);
                        $id_user = $pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO pasien (nik, nama, tanggal_lahir, jenis_kelamin, alamat, id_user) VALUES (?, ?, ?, ?, ?, ?)")
                            ->execute([$nik, $nama, $tanggal_lahir, $jenis_kelamin, $alamat, $id_user]);
                        $pdo->commit();
                        $success = 'Pendaftaran berhasil! Akun Anda telah aktif, silakan masuk.';
                        $old = []; // kosongkan form setelah berhasil
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $error = 'Terjadi kesalahan: ' . $e->getMessage();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Pasien Baru — SIMPUS Puskesmas Makassar</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="assets/img/logo_puskesmas.svg">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Luxury Institutional Stylesheet (Identik dengan Beranda Utama) -->
    <link rel="stylesheet" href="assets/css/style-landing.css?v=<?= time() ?>">

    <!-- Google Fonts: Playfair Display & Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS (Konfigurasi aman tanpa konflik Bootstrap) -->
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
        body {
            /* Latar Belakang Eksekutif Institusional Khas Puskesmas Makassar (Tanpa Gambar Foto) */
            background: 
                radial-gradient(circle at 12% 18%, rgba(16, 185, 129, 0.15) 0%, transparent 40%),
                radial-gradient(circle at 88% 82%, rgba(223, 159, 26, 0.12) 0%, transparent 40%),
                radial-gradient(circle at 50% 50%, rgba(6, 78, 59, 0.35) 0%, transparent 65%),
                linear-gradient(140deg, #021a13 0%, #063b2c 50%, #032017 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-family: var(--font-sans, 'Plus Jakarta Sans', sans-serif);
            margin: 0;
            padding: 0;
            position: relative;
        }

        /* Subtle Medical Hex / Grid Pattern Overlay (Bersih, Tajam & Sangat Profesional) */
        body::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: 
                radial-gradient(rgba(255, 255, 255, 0.05) 1px, transparent 1px),
                radial-gradient(rgba(223, 159, 26, 0.04) 1px, transparent 1px);
            background-size: 32px 32px;
            background-position: 0 0, 16px 16px;
            pointer-events: none;
            z-index: 0;
        }

        /* 1 Layar Penuh di Desktop & Laptop Tanpa Sisa Layar / Scroll Kosong */
        @media (min-width: 992px) and (min-height: 560px) {
            body {
                height: 100vh;
                max-height: 100vh;
                overflow: hidden !important; /* Pas 1 layar penuh tanpa sisa scroll di desktop */
            }
            .auth-main-wrapper {
                overflow: hidden !important;
            }
        }

        @media (max-width: 991px), (max-height: 559px) {
            body {
                height: auto;
                min-height: 100vh;
                overflow-y: auto;
            }
            .auth-main-wrapper {
                padding-top: 1rem !important;
                padding-bottom: 1rem !important;
            }
        }

        .font-heading-playfair {
            font-family: var(--font-heading, 'Playfair Display', Georgia, serif);
        }

        /* Main Navbar Solid Bersih Sesuai Beranda Utama */
        .main-navbar-solid {
            background: #ffffff !important;
            border-bottom: 1px solid #e2e8f0 !important;
            box-shadow: 0 2px 14px rgba(0, 0, 0, 0.04);
            padding-top: 8px !important;
            padding-bottom: 8px !important;
            position: relative;
            z-index: 10;
        }

        /* Main Executive Card Container (Solid, Kokoh & Mewah) */
        .register-executive-card {
            background: #ffffff;
            border-radius: 24px;
            border: 1.5px solid rgba(223, 159, 26, 0.30);
            box-shadow: 0 25px 70px -10px rgba(0, 0, 0, 0.55), 0 0 35px rgba(16, 185, 129, 0.10);
            overflow: hidden;
            width: 100%;
            max-width: 960px;
            position: relative;
            z-index: 5;
        }

        /* Branding Panel matching Main Dashboard Hero Section (Deep Royal Forest) */
        .register-brand-side {
            position: relative;
            background: linear-gradient(160deg, #032219 0%, #064534 50%, #021e16 100%);
            color: #ffffff;
            border-radius: 24px 0 0 24px;
            overflow: hidden;
            border-right: 1px solid rgba(255, 255, 255, 0.08);
        }

        .register-form-side {
            background: #ffffff;
        }

        @media (max-width: 991px) {
            .register-brand-side {
                border-radius: 24px 24px 0 0;
                border-right: none;
                border-bottom: 1px solid rgba(255, 255, 255, 0.18);
            }
            .register-form-side {
                border-radius: 0 0 24px 24px;
            }
        }

        @media (min-width: 992px) {
            .register-form-side {
                border-radius: 0 24px 24px 0;
            }
        }
                border-radius: 0 24px 24px 0;
            }
        }

        /* Luxury Logo Emblem */
        .register-logo-emblem {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(6, 59, 44, 0.95), rgba(10, 77, 58, 0.95));
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1.5px solid var(--brand-gold, #df9f1a);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.35);
            padding: 6px;
        }

        /* Main Gold Action Button matching Main Dashboard */
        .btn-luxury-gold {
            background: linear-gradient(135deg, var(--brand-gold, #df9f1a) 0%, #c78b10 100%);
            color: #04241b !important;
            font-weight: 800;
            font-size: 0.9rem;
            letter-spacing: 0.4px;
            border-radius: 50px;
            padding: 9px 24px;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 18px rgba(223, 159, 26, 0.4);
            transition: all 0.25s ease;
            width: 100%;
            cursor: pointer;
        }
        .btn-luxury-gold:hover {
            background: linear-gradient(135deg, #e5a92a 0%, var(--brand-gold, #df9f1a) 100%);
            box-shadow: 0 8px 24px rgba(223, 159, 26, 0.55);
            transform: translateY(-2px);
        }
        .btn-luxury-gold:active {
            transform: translateY(0);
        }

        /* Form Input Box & Total Reset (Mencegah style bawaan browser) */
        .reg-input-box {
            position: relative;
            display: flex;
            align-items: center;
            border: 1.5px solid #cbd5e1;
            border-radius: 11px;
            background-color: #ffffff;
            transition: all 0.2s ease;
            overflow: hidden;
            height: 38px;
        }

        .reg-input-box:focus-within {
            border-color: #064e3b !important;
            box-shadow: 0 0 0 3px rgba(6, 78, 59, 0.15) !important;
            background-color: #ffffff !important;
        }

        .reg-input-box input,
        .reg-input-box select {
            flex: 1;
            width: 100%;
            height: 100%;
            padding: 8px 10px 8px 34px !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            background: transparent !important;
            font-size: 0.85rem;
            font-weight: 600;
            color: #1e293b;
        }

        .reg-input-box input.no-icon,
        .reg-input-box select.no-icon {
            padding-left: 10px !important;
        }

        .reg-input-box textarea {
            width: 100%;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            background: transparent !important;
            font-size: 0.85rem;
            font-weight: 600;
            color: #1e293b;
            padding: 6px 10px !important;
        }

        .reg-input-box input::placeholder,
        .reg-input-box textarea::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .reg-input-box .input-icon-left {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.2s;
        }

        .reg-input-box:focus-within .input-icon-left {
            color: #064e3b;
        }

        /* Button Eye Toggle: Reset total style bawaan browser */
        .reg-input-box .btn-toggle-eye {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent !important;
            background-color: transparent !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            padding: 3px !important;
            margin: 0 !important;
            cursor: pointer;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            transition: color 0.2s ease;
        }

        .reg-input-box .btn-toggle-eye:hover {
            color: #064e3b;
        }

        /* Stats Strip */
        .stat-item-badge {
            border-right: 1px solid rgba(255, 255, 255, 0.18);
            padding-right: 10px;
        }
        .stat-item-badge:last-child {
            border-right: none;
            padding-right: 0;
        }

        .pulse-dot-sm {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background-color: #34d399;
            box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.7);
            animation: pulseGlow 2s infinite;
        }
        @keyframes pulseGlow {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 7px rgba(52, 211, 153, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(52, 211, 153, 0); }
        }
    </style>
</head>
<body>

    <!-- ====================================================================
         1. MAIN NAVBAR (SOLID BERSIH SESUAI BERANDA UTAMA)
         ==================================================================== -->
    <nav class="navbar navbar-expand-lg main-navbar shadow-sm main-navbar-solid flex-shrink-0">
        <div class="container-fluid px-3 px-xl-5" style="max-width: 1440px;">
            <!-- Brand Logo with Shield Emblem -->
            <a class="navbar-brand-wrap text-decoration-none" href="index.php">
                <div class="navbar-logo-badge" style="width: 40px; height: 40px; border-radius: 10px; padding: 5px;">
                    <img src="assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain;">
                </div>
                <div>
                    <div class="navbar-brand-title" style="font-size: 1.05rem;">PUSKESMAS MAKASSAR</div>
                    <div class="navbar-brand-sub" style="font-size: 0.68rem;">KOTA MAKASSAR &bull; AKREDITASI PARIPURNA</div>
                </div>
            </a>

            <!-- Right Action Links -->
            <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-secondary rounded-pill px-3 py-1 small fw-semibold text-decoration-none bg-white hover:bg-slate-50 text-slate-700" style="font-size: 0.8rem; border-color: #cbd5e1;">
                    <i class="bi bi-arrow-left me-1"></i> Beranda Utama
                </a>
                <a href="login.php" class="btn-nav-login text-decoration-none" style="font-size: 0.8rem; padding: 6px 18px;">
                    Masuk ke Akun
                </a>
            </div>
        </div>
    </nav>


    <!-- ====================================================================
         2. KONTEN UTAMA: EXECUTIVE SPLIT-SCREEN CARD (PAS 1 LAYAR PENUH)
         ==================================================================== -->
    <main class="auth-main-wrapper flex-grow-1 flex items-center justify-center py-2 px-3 sm:px-6 relative z-10">
        
        <div class="register-executive-card my-auto">
            
            <div class="grid grid-cols-1 lg:grid-cols-12">
                
                <!-- ==============================================================
                     KOLOM KIRI: BRANDING, LOGO DI ATAS, & NAMA WEB SESUAI BERANDA
                     ============================================================== -->
                <div class="register-brand-side lg:col-span-5 p-6 sm:p-7 flex flex-col justify-between">
                    
                    <!-- Area Atas: Logo Web di Atas & Nama Web -->
                    <div>
                        <!-- Header Branding: Logo di Kiri & Chip di Kanan (Rapi & Sejajar) -->
                        <div class="flex items-center justify-between mb-3">
                            <div class="register-logo-emblem">
                                <img src="assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-black/40 border border-[#df9f1a]/50 text-amber-300 text-[10px] font-bold uppercase tracking-wider backdrop-blur-md">
                                <span class="pulse-dot-sm"></span>
                                <span>Pendaftaran Mandiri</span>
                            </div>
                        </div>

                        <!-- Nama Web Resmi di Bawah Logo -->
                        <div class="mb-2">
                            <h1 class="font-heading-playfair text-2xl sm:text-3xl font-bold text-white leading-tight">
                                Puskesmas Makassar
                            </h1>
                            <div class="text-amber-300 font-bold text-xs tracking-wide mt-1 flex items-center gap-1.5">
                                <i class="bi bi-patch-check-fill text-amber-400"></i>
                                <span>KOTA MAKASSAR &bull; AKREDITASI PARIPURNA</span>
                            </div>
                        </div>

                        <!-- Deskripsi Pendaftaran -->
                        <p class="text-white/85 text-xs leading-relaxed mt-2">
                            Daftarkan data diri Anda secara mandiri untuk kemudahan pendaftaran antrean rawat jalan online, pengecekan riwayat rekam medis, dan layanan E-Resep apotik tanpa perlu menunggu lama.
                        </p>

                        <!-- Stats Ringkasan -->
                        <div class="mt-4 pt-3 border-t border-white/15 grid grid-cols-3 gap-2">
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-amber-300">GRATIS</div>
                                <div class="text-[10px] text-white/70">Warga BPJS</div>
                            </div>
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-white">4 Poli</div>
                                <div class="text-[10px] text-white/70">Rawat Jalan</div>
                            </div>
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-emerald-300">Paperless</div>
                                <div class="text-[10px] text-white/70">E-Resep</div>
                            </div>
                        </div>

                        <!-- Manfaat Pendaftaran -->
                        <div class="mt-3.5 space-y-1.5 text-xs">
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Nomor Rekam Medis Otomatis Diterbitkan</span>
                            </div>
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Pilih Poli & Dokter Langsung dari Rumah</span>
                            </div>
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Pantau Antrean Obat & Farmasi Realtime</span>
                            </div>
                        </div>
                    </div>

                    <!-- Area Bawah Branding -->
                    <div class="pt-3 mt-3 border-t border-white/15 flex items-center justify-between text-[11px] text-white/75">
                        <div class="flex items-center gap-1.5">
                            <i class="bi bi-shield-check text-emerald-300"></i>
                            <span>Data Terenkripsi Medis Aman</span>
                        </div>
                    </div>

                </div>


                <!-- ==============================================================
                     KOLOM KANAN: FORM PENDAFTARAN PASIEN BARU
                     ============================================================== -->
                <div class="register-form-side lg:col-span-7 p-6 sm:p-7 flex flex-col justify-between bg-white">
                    
                    <div>
                        <!-- Header Form -->
                        <div class="flex items-center justify-between mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#fef7e7] text-[#c78b10] border border-[#df9f1a]/40">
                                <i class="bi bi-person-plus-fill"></i> Formulir Pasien Baru
                            </span>
                            <a href="login.php" class="text-xs font-bold text-[#063b2c] hover:underline">
                                Sudah punya akun? Masuk
                            </a>
                        </div>

                        <h2 class="font-heading-playfair text-2xl sm:text-3xl font-bold text-[#07261d] tracking-tight mt-0.5">
                            Pendaftaran <span class="italic text-[#063b2c]">Pasien Baru</span>
                        </h2>
                        <p class="text-xs text-gray-500 mt-0.5 leading-relaxed">
                            Lengkapi data di bawah ini sesuai KTP / identitas resmi Anda.
                        </p>

                        <!-- Alert Error -->
                        <?php if (!empty($error)) : ?>
                        <div class="mt-3 p-2.5 bg-red-50 border-l-4 border-red-500 rounded-r-xl text-red-800 text-xs flex items-start gap-2 shadow-sm">
                            <i class="bi bi-exclamation-triangle-fill text-red-600 text-sm mt-0.5 flex-shrink-0"></i>
                            <div>
                                <span class="font-bold block">Pendaftaran Gagal</span>
                                <span><?= htmlspecialchars($error) ?></span>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Alert Success -->
                        <?php if (!empty($success)) : ?>
                        <div class="mt-3 p-3 bg-emerald-50 border-l-4 border-emerald-500 rounded-r-xl text-emerald-900 text-xs flex items-center justify-between gap-3 shadow-sm">
                            <div class="flex items-center gap-2">
                                <i class="bi bi-check-circle-fill text-emerald-600 text-base flex-shrink-0"></i>
                                <span><?= htmlspecialchars($success) ?></span>
                            </div>
                            <a href="login.php" class="btn btn-sm btn-success rounded-pill px-3 py-1 font-bold text-xs whitespace-nowrap text-decoration-none">
                                Masuk Sekarang &rarr;
                            </a>
                        </div>
                        <?php endif; ?>

                        <!-- Form Register -->
                        <form method="POST" action="" autocomplete="off" class="mt-3.5 space-y-2.5">
                            
                            <!-- Username & Password -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label for="username" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        Username <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <span class="input-icon-left">
                                            <i class="bi bi-person text-base"></i>
                                        </span>
                                        <input
                                            type="text"
                                            id="username"
                                            name="username"
                                            required
                                            placeholder="Buat username"
                                            value="<?= htmlspecialchars($old['username'] ?? '') ?>"
                                            autocomplete="username"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label for="password" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        Password <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <span class="input-icon-left">
                                            <i class="bi bi-lock text-base"></i>
                                        </span>
                                        <input
                                            type="password"
                                            id="password"
                                            name="password"
                                            required
                                            placeholder="Min. 6 karakter"
                                            autocomplete="new-password"
                                        >
                                        <button
                                            type="button"
                                            onclick="toggleRegPassword()"
                                            class="btn-toggle-eye"
                                            title="Lihat / Sembunyikan Password"
                                        >
                                            <i class="bi bi-eye-slash text-base" id="regPwdIcon"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- NIK & Nama Lengkap -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label for="nik" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        NIK KTP (16 Digit) <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <span class="input-icon-left">
                                            <i class="bi bi-credit-card-2-front text-base"></i>
                                        </span>
                                        <input
                                            type="text"
                                            id="nik"
                                            name="nik"
                                            required
                                            maxlength="16"
                                            inputmode="numeric"
                                            placeholder="Contoh: 737112..."
                                            value="<?= htmlspecialchars($old['nik'] ?? '') ?>"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label for="nama" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        Nama Lengkap <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <span class="input-icon-left">
                                            <i class="bi bi-person-badge text-base"></i>
                                        </span>
                                        <input
                                            type="text"
                                            id="nama"
                                            name="nama"
                                            required
                                            placeholder="Sesuai KTP"
                                            value="<?= htmlspecialchars($old['nama'] ?? '') ?>"
                                        >
                                    </div>
                                </div>
                            </div>

                            <!-- Tanggal Lahir & Jenis Kelamin -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label for="tanggal_lahir" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        Tanggal Lahir <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <input
                                            type="date"
                                            id="tanggal_lahir"
                                            name="tanggal_lahir"
                                            required
                                            min="1900-01-01"
                                            max="<?= date('Y-m-d') ?>"
                                            value="<?= htmlspecialchars($old['tanggal_lahir'] ?? '') ?>"
                                            class="no-icon"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label for="jenis_kelamin" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                        Jenis Kelamin <span class="text-red-500">*</span>
                                    </label>
                                    <div class="reg-input-box">
                                        <select
                                            id="jenis_kelamin"
                                            name="jenis_kelamin"
                                            required
                                            class="no-icon cursor-pointer"
                                        >
                                            <option value="L" <?= (($old['jenis_kelamin'] ?? '') === 'L') ? 'selected' : '' ?>>Laki-Laki</option>
                                            <option value="P" <?= (($old['jenis_kelamin'] ?? '') === 'P') ? 'selected' : '' ?>>Perempuan</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Alamat -->
                            <div>
                                <label for="alamat" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-0.5">
                                    Alamat Lengkap (Domisili) <span class="text-red-500">*</span>
                                </label>
                                <div class="reg-input-box" style="height:auto; min-height:48px;">
                                    <textarea
                                        id="alamat"
                                        name="alamat"
                                        rows="2"
                                        required
                                        placeholder="Tuliskan nama jalan, RT/RW, kelurahan, dan kecamatan..."
                                    ><?= htmlspecialchars($old['alamat'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <!-- Tombol Submit -->
                            <div class="pt-1">
                                <button type="submit" class="btn-luxury-gold">
                                    <i class="bi bi-person-check-fill"></i>
                                    <span>Daftarkan Akun Pasien Baru</span>
                                </button>
                            </div>

                        </form>

                    </div>

                    <!-- Footer Link Kembali -->
                    <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-xs text-gray-400">
                        <a href="login.php" class="inline-flex items-center gap-1.5 text-gray-600 hover:text-[#063b2c] font-semibold text-decoration-none transition">
                            <i class="bi bi-arrow-left"></i>
                            <span>Sudah punya akun? Masuk</span>
                        </a>
                        <span>&copy; 2026 Puskesmas Makassar</span>
                    </div>

                </div>

            </div>

        </div>

    </main>

    <!-- ====================================================================
         3. FOOTER INSTITUSIONAL EKSEKUTIF (PINNED DI DASAR LAYAR)
         ==================================================================== -->
    <footer class="py-2.5 bg-[#021811] text-white/70 text-[11px] text-center border-t border-white/10 flex-shrink-0 w-full relative z-10">
        <div class="container">
            <p class="mb-0">
                Puskesmas Makassar &bull; Pemerintah Kota Makassar &bull; Terakreditasi Paripurna Kemenkes RI.
            </p>
        </div>
    </footer>

    <!-- Interactive Scripts -->
    <script>
        // Toggle password show/hide
        function toggleRegPassword() {
            const pwd  = document.getElementById('password');
            const icon = document.getElementById('regPwdIcon');
            if (pwd.type === 'password') {
                pwd.type = 'text';
                icon.className = 'bi bi-eye text-base text-emerald-600';
            } else {
                pwd.type = 'password';
                icon.className = 'bi bi-eye-slash text-base';
            }
        }

        // Auto-koreksi & sanitasi tanggal lahir
        const tglInput = document.getElementById('tanggal_lahir');
        if (tglInput) {
            const sanitizeDate = function() {
                if (!tglInput.value) return;
                const parts = tglInput.value.split('-');
                if (parts.length === 3 && parts[0].length > 4) {
                    const fixedYear = parts[0].slice(-4);
                    tglInput.value = `${fixedYear}-${parts[1]}-${parts[2]}`;
                }
            };
            tglInput.addEventListener('input', sanitizeDate);
            tglInput.addEventListener('change', sanitizeDate);
            tglInput.addEventListener('blur', sanitizeDate);
            const form = tglInput.closest('form');
            if (form) form.addEventListener('submit', sanitizeDate);
        }
    </script>

</body>
</html>
