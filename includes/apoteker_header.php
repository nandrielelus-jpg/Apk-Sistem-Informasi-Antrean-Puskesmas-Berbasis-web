<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['apoteker', 'admin'])) {
    header("Location: ../login.php");
    exit;
}
$currentPage = basename($_SERVER['PHP_SELF']);

// Ambil badge resep menunggu & obat kritis dari database
$_resepMenunggu = 0;
$_obatKritis = 0;
try {
    require_once __DIR__ . '/../config/koneksi.php';
    if (isset($pdo)) {
        $_resepMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();
        $_obatKritis = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Panel Apotek & Farmasi' ?> &mdash; Puskesmas Makassar</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Google Fonts: Cinzel, Plus Jakarta Sans & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root {
            --sidebar-w: 265px;
            --primary-green: #064e3b;
            --primary-dark: #022c22;
            --primary-light: #ecfdf5;
            --accent-green: #10b981;
            --bg-page: #f8fafc;
            --card-border: #e2e8f0;
            --text-dark: #0f172a;
            --text-muted: #64748b;
            --gold: #df9f1a;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background: var(--bg-page);
            display: flex;
            min-height: 100vh;
            color: var(--text-dark);
            -webkit-font-smoothing: antialiased;
        }

        /* ===== SIDEBAR GAYA JOBIE HIJAU TUA MEDIS PRESTISIUS ===== */
        .sidebar {
            width: var(--sidebar-w);
            min-height: 100vh;
            height: 100%;
            background: linear-gradient(180deg, #032017 0%, #063b2c 50%, #04241b 100%);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex-shrink: 0;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 1000;
            box-shadow: 4px 0 24px rgba(0, 0, 0, 0.2);
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
            border-right: none !important;
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .sidebar::-webkit-scrollbar { display: none; width: 0; }

        /* Brand Logo Puskesmas */
        .sidebar-brand-box {
            padding: 22px 20px 18px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.25);
            position: relative;
        }
        .sidebar-brand-logo {
            width: 44px;
            height: 44px;
            background: #ffffff;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border: 2px solid #df9f1a;
            box-shadow: 0 4px 14px rgba(223, 159, 26, 0.35);
            padding: 5px;
        }
        .sidebar-brand-logo img { width: 100%; height: 100%; object-fit: contain; }
        .sidebar-brand-text .title {
            color: #ffffff;
            font-family: 'Cinzel', serif;
            font-weight: 800;
            font-size: 0.98rem;
            line-height: 1.15;
            letter-spacing: 0.5px;
        }
        .sidebar-brand-text .sub {
            color: #df9f1a;
            font-size: 0.65rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-top: 3px;
        }

        /* Nav List */
        .sidebar-nav {
            padding: 14px 0 20px;
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .nav-category {
            color: #a7f3d0;
            font-size: 0.65rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 12px 22px 6px;
            opacity: 0.85;
        }
        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 18px;
            color: rgba(209, 250, 229, 0.85);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            margin-left: 14px;
            margin-right: 0;
            border-radius: 34px 0 0 34px;
            position: relative;
        }
        .nav-link i {
            font-size: 1.15rem;
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            color: #a7f3d0;
            transition: all 0.2s;
            flex-shrink: 0;
        }
        .nav-link:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.08);
        }
        .nav-link:hover i {
            color: #df9f1a;
            background: rgba(223, 159, 26, 0.15);
        }

        /* TAB AKTIF GAYA JOBIE: INVERTED BORDER RADIUS SEAMLESS BRIDGE */
        .nav-link.active {
            background: var(--bg-page) !important;
            color: #04241b !important;
            font-weight: 800 !important;
            box-shadow: none !important;
            border: none !important;
            border-left: none !important;
            z-index: 2 !important;
        }
        .nav-link.active i {
            background: rgba(6, 78, 59, 0.12) !important;
            color: #064e3b !important;
        }
        .nav-link.active::before {
            content: '' !important;
            position: absolute !important;
            top: -26px !important;
            right: 0 !important;
            width: 26px !important;
            height: 26px !important;
            background: radial-gradient(circle at top left, transparent 25.5px, var(--bg-page) 26px) !important;
            pointer-events: none !important;
            z-index: 2 !important;
            display: block !important;
        }
        .nav-link.active::after {
            content: '' !important;
            position: absolute !important;
            bottom: -26px !important;
            right: 0 !important;
            width: 26px !important;
            height: 26px !important;
            background: radial-gradient(circle at bottom left, transparent 25.5px, var(--bg-page) 26px) !important;
            pointer-events: none !important;
            z-index: 2 !important;
            display: block !important;
        }

        .badge-nav-pill,
        .nav-badge {
            margin-left: auto;
            background: #df9f1a;
            color: #04241b;
            font-size: 0.65rem;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 999px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
        }
        .nav-link.active .badge-nav-pill,
        .nav-link.active .nav-badge {
            background: #064e3b !important;
            color: #ffffff !important;
        }
        .badge-nav-green {
            margin-left: auto;
            background: #10b981;
            color: #ffffff;
            font-size: 0.62rem;
            font-weight: 800;
            padding: 2px 6px;
            border-radius: 6px;
        }

        /* Sidebar Footer / User Logout Section (Persis Admin & Dokter) */
        .sidebar-bottom {
            padding: 16px 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.25);
        }
        .sidebar-user-card {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
        }
        .sidebar-user-avatar {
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
            border: 1.5px solid rgba(255, 255, 255, 0.4);
            box-shadow: 0 4px 10px rgba(223, 159, 26, 0.3);
            flex-shrink: 0;
        }
        .sidebar-user-info { min-width: 0; flex: 1; }
        .sidebar-user-info .name {
            font-size: 0.85rem;
            font-weight: 800;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-user-info .role {
            font-size: 0.68rem;
            color: #a7f3d0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .sidebar-user-info .role .dot {
            width: 6px; height: 6px; border-radius: 50%; background: #10b981;
        }
        .logout-btn-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(239, 68, 68, 0.12);
            border: 1px solid rgba(239, 68, 68, 0.25);
            padding: 10px 14px;
            border-radius: 10px;
            text-decoration: none;
            color: #fca5a5;
            font-size: 0.82rem;
            font-weight: 700;
            transition: all 0.2s ease;
        }
        .logout-btn-box:hover {
            background: rgba(239, 68, 68, 0.25);
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* ===== MAIN WRAPPER ===== */
        .main-wrapper {
            margin-left: var(--sidebar-w);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: var(--bg-page);
            width: calc(100% - var(--sidebar-w));
            min-width: 0;
            position: relative;
        }

        /* ===== REALTIME REFRESH PROGRESS BAR ===== */
        #refreshBar {
            position: fixed;
            top: 0;
            left: var(--sidebar-w);
            right: 0;
            height: 3px;
            background: rgba(226, 232, 240, 0.8);
            z-index: 1001;
            overflow: hidden;
        }
        #refreshFill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #df9f1a 0%, #10b981 100%);
            transition: width 0.4s linear;
        }

        /* ===== TOPBAR (MATCHING ADMIN HEADER) ===== */
        .topbar {
            background: rgba(248, 250, 252, 0.95);
            backdrop-filter: blur(8px);
            border-bottom: 1px solid var(--card-border);
            padding: 0 28px;
            min-height: 68px;
            height: 68px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            position: sticky;
            top: 0;
            z-index: 500;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
        }
        .topbar-left-meta {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .btn-sidebar-toggle {
            display: none;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1.3rem;
            color: #064e3b;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-sidebar-toggle:hover {
            border-color: #df9f1a;
            color: #df9f1a;
            background: #fffbeb;
        }
        .topbar-breadcrumb {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.82rem;
            color: #64748b;
            font-weight: 600;
        }
        .topbar-breadcrumb .cur {
            color: #0f172a;
            font-weight: 800;
        }

        /* Topbar Search Bar (Matching Admin) */
        .topbar-search-box {
            position: relative;
            width: 280px;
        }
        .topbar-search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
            pointer-events: none;
        }
        .topbar-search-input {
            width: 100%;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
            border-radius: 50px;
            padding: 8px 16px 8px 36px;
            font-size: 0.82rem;
            font-weight: 600;
            color: #0f172a;
            outline: none;
            transition: all 0.2s ease;
        }
        .topbar-search-input:focus {
            border-color: #df9f1a;
            box-shadow: 0 0 0 3px rgba(223, 159, 26, 0.15);
        }

        .badge-aktif {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ecfdf5;
            color: #047857;
            font-size: 0.74rem;
            font-weight: 800;
            padding: 6px 14px;
            border-radius: 999px;
            border: 1px solid #a7f3d0;
        }
        .badge-aktif .dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #059669;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.2);
            animation: pulse-dot 1.5s infinite;
        }
        @keyframes pulse-dot { 0%,100%{opacity:1; transform:scale(1);} 50%{opacity:.5; transform:scale(1.2);} }

        .clock-widget {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.78rem;
            font-weight: 800;
            color: #334155;
            font-family: monospace;
        }

        .page-content {
            padding: 28px 32px 48px;
            flex: 1;
        }

        /* ===== RESPONSIVE BREAKPOINT ===== */
        @media (max-width: 900px) {
            .btn-sidebar-toggle { display: inline-flex; }
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.open {
                transform: translateX(0);
            }
            .main-wrapper {
                margin-left: 0;
                width: 100%;
            }
            #refreshBar {
                left: 0;
            }
            .topbar { padding: 0 16px; }
            .page-content { padding: 18px 16px 30px; }
            .topbar-search-box { display: none; }
        }

        /* ===== MASTER FOREST GREEN & GOLD BANNER (SESUAI ADMIN) ===== */
        .hero-forest-banner,
        .apotik-hero-banner,
        .flow-hero,
        .page-title-bar,
        .stok-header-card {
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
        .hero-forest-banner::after,
        .apotik-hero-banner::after,
        .flow-hero::after,
        .page-title-bar::after,
        .stok-header-card::after {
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
        .hero-badge-tag {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: rgba(255, 255, 255, 0.12) !important;
            border: 1px solid rgba(223, 159, 26, 0.45) !important;
            padding: 4px 14px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            color: #fef08a !important;
            letter-spacing: 0.05em;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        .hero-title-text,
        .apotik-hero-banner h1,
        .flow-hero h1,
        .page-title-bar h1,
        .stok-header-card h1 {
            font-family: 'Cinzel', serif !important;
            font-size: 1.65rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.5px !important;
            line-height: 1.25 !important;
            color: #ffffff !important;
            margin: 0 0 6px !important;
        }
        .hero-desc-text,
        .apotik-hero-banner p,
        .flow-hero p,
        .page-title-bar p,
        .stok-header-card p {
            font-size: 0.86rem !important;
            color: #d1fae5 !important;
            margin: 0 !important;
            line-height: 1.5 !important;
        }

        /* Tombol Aksi Mewah Gold & Glass (Persis Admin) */
        .btn-gold-action {
            background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%) !important;
            color: #04241b !important;
            font-size: 0.84rem !important;
            font-weight: 800 !important;
            padding: 10px 22px !important;
            border-radius: 50px !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            text-decoration: none !important;
            box-shadow: 0 6px 20px rgba(223, 159, 26, 0.35) !important;
            transition: all 0.25s ease !important;
            white-space: nowrap !important;
            border: none !important;
            cursor: pointer !important;
        }
        .btn-gold-action:hover {
            transform: translateY(-2px) !important;
            box-shadow: 0 8px 25px rgba(223, 159, 26, 0.5) !important;
            background: linear-gradient(135deg, #e5a92a 0%, #df9f1a 100%) !important;
        }
        .btn-outline-glass {
            background: rgba(255, 255, 255, 0.12) !important;
            color: #ffffff !important;
            border: 1.5px solid rgba(255, 255, 255, 0.35) !important;
            font-size: 0.84rem !important;
            font-weight: 700 !important;
            padding: 9px 20px !important;
            border-radius: 50px !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 7px !important;
            text-decoration: none !important;
            transition: all 0.25s !important;
            white-space: nowrap !important;
        }
        .btn-outline-glass:hover {
            background: #ffffff !important;
            color: #063b2c !important;
            border-color: #ffffff !important;
            transform: translateY(-2px) !important;
        }

        /* ===== STAT KPI CARDS (MATCHING ADMIN DASHBOARD OVERVIEW) ===== */
        .stat-card,
        .step-card {
            background: #ffffff;
            border-radius: 20px;
            border: 1.5px solid #e2e8f0;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.02);
        }
        .stat-card:hover,
        .step-card:hover {
            transform: translateY(-3px);
            border-color: #df9f1a;
            box-shadow: 0 12px 28px -4px rgba(6, 78, 59, 0.12);
        }

        /* ===== TOAST NOTIFICATION CONTAINER ===== */
        #notif-container {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 10px;
            pointer-events: none;
        }
        .notif-toast {
            pointer-events: auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
            padding: 12px 18px;
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 280px;
            max-width: 380px;
            animation: slideInToast 0.35s cubic-bezier(0.16, 1, 0.3, 1);
            transition: all 0.3s;
        }
        .notif-toast.out { opacity: 0; transform: translateY(12px) scale(0.95); }
        @keyframes slideInToast { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>

<!-- REALTIME REFRESH PROGRESS BAR -->
<div id="refreshBar"><div id="refreshFill"></div></div>

<!-- TOAST CONTAINER -->
<div id="notif-container"></div>

<!-- ===== 1. SIDEBAR HIJAU TUA MEDIS PRESTISIUS (GAYA JOBIE) ===== -->
<aside class="sidebar" id="apotekerSidebar">
    <div>
        <!-- Brand Logo Area -->
        <div class="sidebar-brand-box">
            <div class="sidebar-brand-logo">
                <img src="../assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/4/4b/Logo_Puskesmas.png'">
            </div>
            <div class="sidebar-brand-text">
                <div class="title">PUSKESMAS MAKASSAR</div>
                <div class="sub">INSTALASI FARMASI & APOTEK</div>
            </div>
        </div>

        <!-- Navigasi Menu Pelayanan Apotek -->
        <nav class="sidebar-nav">
            <div class="nav-category">Pelayanan Farmasi</div>
            
            <a href="index.php" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                <i class="bi bi-clipboard2-pulse-fill"></i>
                <span>Antrean Resep</span>
                <?php if ($_resepMenunggu > 0): ?>
                    <span class="badge-nav-pill"><?= $_resepMenunggu ?></span>
                <?php endif; ?>
            </a>

            <a href="flow_obat.php" class="nav-link <?= $currentPage === 'flow_obat.php' ? 'active' : '' ?>">
                <i class="bi bi-diagram-3-fill"></i>
                <span>Alur / Flow Obat</span>
                <span class="badge-nav-green">SOP</span>
            </a>

            <a href="riwayat.php" class="nav-link <?= $currentPage === 'riwayat.php' ? 'active' : '' ?>">
                <i class="bi bi-journal-medical"></i>
                <span>Riwayat Resep</span>
            </a>

            <a href="stok.php" class="nav-link <?= $currentPage === 'stok.php' ? 'active' : '' ?>">
                <i class="bi bi-boxes"></i>
                <span>Inventaris Obat</span>
                <?php if ($_obatKritis > 0): ?>
                    <span class="badge-nav-pill" style="background:#ef4444;" title="Stok Menipis"><?= $_obatKritis ?></span>
                <?php endif; ?>
            </a>


        </nav>
    </div>

    <!-- Profil Petugas Apotik & Tombol Logout (Persis Admin & Dokter) -->
    <div class="sidebar-bottom">
        <div class="sidebar-user-card">
            <div class="sidebar-user-avatar">
                <?= strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1)) ?>
            </div>
            <div class="sidebar-user-info">
                <div class="name"><?= htmlspecialchars($_SESSION['username'] ?? 'Petugas Farmasi') ?></div>
                <div class="role">
                    <span class="dot"></span>
                    <span>Petugas Apotek</span>
                </div>
            </div>
        </div>

        <a href="../logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Panel Apotek?')" class="logout-btn-box">
            <span style="display:flex; align-items:center; gap:8px;">
                <i class="bi bi-box-arrow-left" style="font-size:1.1rem;"></i>
                <span>Keluar Sistem</span>
            </span>
            <i class="bi bi-chevron-right" style="font-size:0.75rem; color:#f87171;"></i>
        </a>
    </div>
</aside>

<!-- ===== 2. MAIN WRAPPER ===== -->
<div class="main-wrapper">

    <!-- TOP BAR (MATCHING ADMIN HEADER) -->
    <header class="topbar">
        <div class="topbar-left-meta">
            <button type="button" class="btn-sidebar-toggle" onclick="document.getElementById('apotekerSidebar').classList.toggle('open')" title="Toggle Menu">
                <i class="bi bi-list"></i>
            </button>
            <div class="topbar-breadcrumb">
                <i class="bi bi-hospital text-emerald-700"></i>
                <span>SIMPUS &rsaquo; Layanan Apotek &rsaquo;</span>
                <span class="cur">
                    <?php
                    $pageTitles = [
                        'index.php'     => 'Antrean Resep Pasien',
                        'flow_obat.php' => 'Alur & Siklus Pelayanan Obat (Flow Obat)',
                        'riwayat.php'   => 'Riwayat Pengeluaran Obat',
                        'stok.php'      => 'Inventaris & Stok Obat',
                    ];
                    echo $pageTitles[$currentPage] ?? 'Panel Apotek';
                    ?>
                </span>
            </div>
        </div>

        <!-- Form Pencarian Cepat Obat / Resep (Matching Admin Topbar) -->
        <form action="stok.php" method="GET" class="topbar-search-box hidden md:block">
            <i class="bi bi-search topbar-search-icon"></i>
            <input type="text" name="search" class="topbar-search-input" placeholder="Cari obat / formularium..." autocomplete="off">
        </form>

        <!-- Right Quick Actions -->
        <div class="flex items-center gap-3">
            <a href="../display/index.php" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 px-3 py-1.5 rounded-full transition-colors" title="Buka Layar Monitor TV Ruang Tunggu">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <i class="bi bi-tv-fill text-emerald-700"></i>
                <span class="hidden sm:inline">Layar TV Antrean</span>
            </a>

            <div class="clock-widget hidden md:inline-flex">
                <i class="bi bi-clock-fill text-emerald-700"></i>
                <span id="topbar-clock"><?= date('H:i') ?> WITA</span>
            </div>

            <span class="badge-aktif"><span class="dot"></span> Apotek Siap Melayani</span>
        </div>
    </header>

    <!-- PAGE CONTENT CONTAINER -->
    <main class="page-content">
