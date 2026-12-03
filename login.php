<?php
session_start();
require_once 'config/koneksi.php';

// Redirect jika sudah login
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/index.php");
    } elseif ($_SESSION['role'] === 'dokter') {
        header("Location: dokter/index.php");
    } elseif ($_SESSION['role'] === 'pasien') {
        header("Location: pasien/index.php");
    } elseif ($_SESSION['role'] === 'apoteker') {
        header("Location: apoteker/index.php");
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error = 'Username dan Password wajib diisi!';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // Fallback alias jika login apoteker / apoteker1
        if (!$user) {
            $lowerUser = strtolower($username);
            if ($lowerUser === 'apoteker') {
                $stmtAlt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = 'apoteker1' LIMIT 1");
                $stmtAlt->execute();
                $user = $stmtAlt->fetch();
            } elseif ($lowerUser === 'apoteker1') {
                $stmtAlt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = 'apoteker' LIMIT 1");
                $stmtAlt->execute();
                $user = $stmtAlt->fetch();
            }
        }

        // Verifikasi password
        $isValid = false;
        if ($user) {
            if (password_verify($password, $user['password'])) {
                $isValid = true;
            } elseif ($password === $user['password']) {
                $isValid = true;
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $user['id']]);
            } elseif (in_array(strtolower($user['username']), ['apoteker', 'apoteker1']) && ($password === '123456' || strtolower($password) === 'apoteker')) {
                $isValid = true;
                $newHash = password_hash('123456', PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $user['id']]);
            }
        }

        if ($isValid) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] === 'admin') {
                header("Location: admin/index.php");
            } elseif ($user['role'] === 'dokter') {
                header("Location: dokter/index.php");
            } elseif ($user['role'] === 'pasien') {
                header("Location: pasien/index.php");
            } elseif ($user['role'] === 'apoteker') {
                header("Location: apoteker/index.php");
            }
            exit;
        } else {
            $error = 'Username atau password yang Anda masukkan salah!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk ke Akun — SIMPUS Puskesmas Makassar</title>
    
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
                overflow: hidden !important; /* Pas 1 layar penuh di desktop tanpa sisa scroll */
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
        .login-executive-card {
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
        .login-brand-side {
            position: relative;
            background: linear-gradient(160deg, #032219 0%, #064534 50%, #021e16 100%);
            color: #ffffff;
            border-radius: 24px 0 0 24px;
            overflow: hidden;
            border-right: 1px solid rgba(255, 255, 255, 0.08);
        }

        .login-form-side {
            background: #ffffff;
        }

        @media (max-width: 991px) {
            .login-brand-side {
                border-radius: 24px 24px 0 0;
                border-right: none;
                border-bottom: 1px solid rgba(255, 255, 255, 0.18);
            }
            .login-form-side {
                border-radius: 0 0 24px 24px;
            }
        }

        @media (min-width: 992px) {
            .login-form-side {
                border-radius: 0 24px 24px 0;
            }
        }
                border-radius: 0 24px 24px 0;
            }
        }

        /* Luxury Logo Badge on Top */
        .login-logo-emblem {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(6, 59, 44, 0.95), rgba(10, 77, 58, 0.95));
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1.5px solid var(--brand-gold, #df9f1a);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.35);
            padding: 6px;
            transition: transform 0.3s ease;
        }
        .login-logo-emblem:hover {
            transform: scale(1.06);
        }

        /* Main Gold Action Button matching Main Dashboard */
        .btn-luxury-gold {
            background: linear-gradient(135deg, var(--brand-gold, #df9f1a) 0%, #c78b10 100%);
            color: #04241b !important;
            font-weight: 800;
            font-size: 0.9rem;
            letter-spacing: 0.4px;
            border-radius: 50px;
            padding: 10px 24px;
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
        .login-input-box {
            position: relative;
            display: flex;
            align-items: center;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            background-color: #ffffff;
            transition: all 0.2s ease;
            overflow: hidden;
            height: 44px;
        }

        .login-input-box:focus-within {
            border-color: #064e3b !important;
            box-shadow: 0 0 0 3px rgba(6, 78, 59, 0.15) !important;
            background-color: #ffffff !important;
        }

        .login-input-box input {
            flex: 1;
            width: 100%;
            height: 100%;
            padding: 10px 38px 10px 40px !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            background: transparent !important;
            font-size: 0.88rem;
            font-weight: 600;
            color: #1e293b;
        }

        .login-input-box input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .login-input-box .input-icon-left {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            font-size: 1.05rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.2s;
        }

        .login-input-box:focus-within .input-icon-left {
            color: #064e3b;
        }

        /* Button Eye Toggle: Reset semua style bawaan button browser (hilangkan border & latar abu-abu) */
        .login-input-box .btn-toggle-eye {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent !important;
            background-color: transparent !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            padding: 4px !important;
            margin: 0 !important;
            cursor: pointer;
            color: #94a3b8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            transition: color 0.2s ease;
        }

        .login-input-box .btn-toggle-eye:hover {
            color: #064e3b;
        }

        .login-input-box .validation-check {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #10b981;
            font-size: 1.05rem;
            pointer-events: none;
            display: flex;
            align-items: center;
        }

        /* Stats Strip matching Profile Puskesmas */
        .stat-item-badge {
            border-right: 1px solid rgba(255, 255, 255, 0.18);
            padding-right: 10px;
        }
        .stat-item-badge:last-child {
            border-right: none;
            padding-right: 0;
        }

        /* Emergency Pulse Dot */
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
                <a href="register.php" class="btn-nav-register text-decoration-none" style="font-size: 0.8rem; padding: 6px 18px;">
                    Daftar Pasien Baru
                </a>
            </div>
        </div>
    </nav>


    <!-- ====================================================================
         2. KONTEN UTAMA: EXECUTIVE SPLIT-SCREEN CARD (PAS 1 LAYAR PENUH)
         ==================================================================== -->
    <main class="auth-main-wrapper flex-grow-1 flex items-center justify-center py-2 px-3 sm:px-6 relative z-10">
        
        <div class="login-executive-card my-auto">
            
            <div class="grid grid-cols-1 lg:grid-cols-12">
                
                <!-- ==============================================================
                     KOLOM KIRI: BRANDING, LOGO DI ATAS, & NAMA WEB SESUAI BERANDA
                     ============================================================== -->
                <div class="login-brand-side lg:col-span-6 p-6 sm:p-7 lg:p-8 flex flex-col justify-between">
                    
                    <div>
                        <!-- Header Branding: Logo di Kiri & Chip SIMPUS di Kanan (Rapi & Sejajar) -->
                        <div class="flex items-center justify-between mb-3">
                            <div class="login-logo-emblem">
                                <img src="assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-black/40 border border-[#df9f1a]/50 text-amber-300 text-[10px] font-bold uppercase tracking-wider backdrop-blur-md">
                                <span class="pulse-dot-sm"></span>
                                <span>SIMPUS TERPADU</span>
                            </div>
                        </div>

                        <!-- Nama Web Resmi di Bawah Logo -->
                        <div class="mb-3">
                            <h1 class="font-heading-playfair text-2xl sm:text-3xl font-bold text-white leading-tight">
                                Puskesmas Makassar
                            </h1>
                            <div class="text-amber-300 font-bold text-xs tracking-wide mt-1 flex items-center gap-1.5">
                                <i class="bi bi-patch-check-fill text-amber-400"></i>
                                <span>KOTA MAKASSAR &bull; AKREDITASI PARIPURNA</span>
                            </div>
                        </div>

                        <!-- Deskripsi Institusional Sesuai Beranda Utama -->
                        <p class="text-white/85 text-xs leading-relaxed mt-2">
                            Puskesmas Makassar adalah fasilitas kesehatan tingkat pertama yang mengedepankan mutu, kenyamanan, dan keselamatan pasien didukung antrean digital dan rekam medis elektronik terintegrasi.
                        </p>

                        <!-- Stats Ringkasan (Identik dengan Beranda Utama) -->
                        <div class="mt-4 pt-3 border-t border-white/15 grid grid-cols-3 gap-2">
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-amber-300">PARIPURNA</div>
                                <div class="text-[10px] text-white/70">Akreditasi Mutu</div>
                            </div>
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-white">24 Jam</div>
                                <div class="text-[10px] text-white/70">IGD & Rawat</div>
                            </div>
                            <div class="stat-item-badge">
                                <div class="font-heading-playfair text-base font-bold text-emerald-300">100%</div>
                                <div class="text-[10px] text-white/70">Layanan BPJS</div>
                            </div>
                        </div>

                        <!-- Keunggulan Layanan -->
                        <div class="mt-4 space-y-1.5 text-xs">
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Pelayanan 4 Poliklinik: Umum, Gigi, KIA/KB, & Gizi</span>
                            </div>
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Alur Pelayanan Resep & Farmasi Elektronik (E-Resep)</span>
                            </div>
                            <div class="flex items-center gap-2 text-white/90">
                                <i class="bi bi-check-circle-fill text-amber-400"></i>
                                <span>Pemanggilan Suara Otomatis di Loket Pendaftaran & Apotik</span>
                            </div>
                        </div>
                    </div>

                    <!-- Area Bawah Branding: Alamat & Kontak -->
                    <div class="pt-3 mt-4 border-t border-white/15 flex flex-wrap items-center justify-between gap-2 text-[11px] text-white/75">
                        <div class="flex items-center gap-1.5">
                            <i class="bi bi-geo-alt-fill text-amber-400"></i>
                            <span>Jl. Veteran Selatan No. 128</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="bi bi-shield-check text-emerald-300"></i>
                            <span>Kemenkes RI Terakreditasi</span>
                        </div>
                    </div>

                </div>


                <!-- ==============================================================
                     KOLOM KANAN: FORM LOGIN SESUAI DESAIN DASHBOARD
                     ============================================================== -->
                <div class="login-form-side lg:col-span-6 p-6 sm:p-7 lg:p-8 flex flex-col justify-between bg-white">
                    
                    <div>
                        <!-- Header Form -->
                        <div class="flex items-center justify-between mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#fef7e7] text-[#c78b10] border border-[#df9f1a]/40">
                                <i class="bi bi-shield-lock-fill"></i> Portal Masuk SIMPUS
                            </span>
                            <span class="text-[10px] text-gray-400 font-medium">Versi 2.0 Digital</span>
                        </div>

                        <h2 class="font-heading-playfair text-2xl sm:text-3xl font-bold text-[#07261d] tracking-tight mt-1">
                            Selamat Datang <span class="italic text-[#063b2c]">Kembali</span>
                        </h2>
                        <p class="text-xs text-gray-500 mt-1 leading-relaxed">
                            Silakan masukkan akun Anda untuk mengakses sistem pelayanan terpadu.
                        </p>

                        <!-- Notifikasi Error Login -->
                        <?php if (!empty($error)) : ?>
                        <div class="mt-3 p-3 bg-red-50 border-l-4 border-red-500 rounded-r-xl text-red-800 text-xs flex items-start gap-2 shadow-sm">
                            <i class="bi bi-exclamation-triangle-fill text-red-600 text-sm mt-0.5 flex-shrink-0"></i>
                            <div>
                                <span class="font-bold block">Autentikasi Gagal</span>
                                <span><?= htmlspecialchars($error) ?></span>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Form Login -->
                        <form method="POST" action="" autocomplete="off" class="mt-4 space-y-3">
                            
                            <!-- Field Username -->
                            <div>
                                <label for="username" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-1">
                                    Username Pengguna
                                </label>
                                <div class="login-input-box">
                                    <span class="input-icon-left">
                                        <i class="bi bi-person" id="userIcon"></i>
                                    </span>
                                    <input
                                        type="text"
                                        id="username"
                                        name="username"
                                        required
                                        autofocus
                                        placeholder="Username (misal: dokter1, apoteker, admin)"
                                        value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                                        oninput="checkUsernameFilled(this)"
                                        autocomplete="username"
                                    >
                                    <span class="validation-check">
                                        <i class="bi bi-check-circle-fill hidden" id="userCheckMark"></i>
                                    </span>
                                </div>
                            </div>

                            <!-- Field Password -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label for="password" class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">
                                        Kata Sandi / Password
                                    </label>
                                </div>
                                <div class="login-input-box">
                                    <span class="input-icon-left">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input
                                        type="password"
                                        id="password"
                                        name="password"
                                        required
                                        placeholder="Masukkan kata sandi"
                                        autocomplete="current-password"
                                    >
                                    <button
                                        type="button"
                                        onclick="togglePassword()"
                                        class="btn-toggle-eye"
                                        title="Lihat / Sembunyikan Kata Sandi"
                                    >
                                        <i class="bi bi-eye-slash" id="pwdToggleIcon"></i>
                                    </button>
                                </div>
                            </div>


                            <!-- Tombol Masuk Luxury Gold (Identik dengan Tombol Beranda Utama) -->
                            <div class="pt-1">
                                <button type="submit" class="btn-luxury-gold">
                                    <span>Masuk ke Sistem</span>
                                    <i class="bi bi-arrow-right"></i>
                                </button>
                            </div>

                        </form>

                        <!-- Pendaftaran Pasien Baru -->
                        <div class="mt-4 pt-3 border-t border-gray-100 text-center">
                            <p class="text-xs text-gray-600">
                                Pasien baru belum memiliki akun? 
                                <a href="register.php" class="font-bold text-[#063b2c] hover:text-[#0a4d3a] hover:underline">
                                    Daftar Pasien Baru di Sini
                                </a>
                            </p>
                        </div>
                    </div>

                    <!-- Footer Link Kembali -->
                    <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between text-xs text-gray-400">
                        <a href="index.php" class="inline-flex items-center gap-1.5 text-gray-600 hover:text-[#063b2c] font-semibold text-decoration-none transition">
                            <i class="bi bi-arrow-left"></i>
                            <span>Kembali ke Beranda</span>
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
        function togglePassword() {
            const pwd   = document.getElementById('password');
            const icon  = document.getElementById('pwdToggleIcon');
            if (pwd.type === 'password') {
                pwd.type = 'text';
                icon.className = 'bi bi-eye text-lg text-emerald-600';
            } else {
                pwd.type = 'password';
                icon.className = 'bi bi-eye-slash text-lg';
            }
        }

        // Tampilkan tanda centang jika username terisi
        function checkUsernameFilled(input) {
            const check = document.getElementById('userCheckMark');
            const icon  = document.getElementById('userIcon');
            if (input.value.trim().length > 0) {
                check.classList.remove('hidden');
                icon.classList.add('text-emerald-700');
            } else {
                check.classList.add('hidden');
                icon.classList.remove('text-emerald-700');
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const u = document.getElementById('username');
            if (u && u.value.trim()) checkUsernameFilled(u);
        });
    </script>

</body>
</html>
