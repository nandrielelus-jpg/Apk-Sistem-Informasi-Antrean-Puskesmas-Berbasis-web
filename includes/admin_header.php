<?php

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {

    header("Location: ../login.php");

    exit;

}

// Ambil data badge antrean aktif, obat kritis, dan resep menunggu

$_adminAntreanHariIni = 0;

$_adminObatKritis = 0;

$_adminResepMenunggu = 0;

try {

    require_once __DIR__ . '/../config/koneksi.php';

    if (isset($pdo)) {

        $_adminAntreanHariIni = (int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE tanggal = CURDATE() AND status IN ('Menunggu', 'Diperiksa')")->fetchColumn();

        $_adminObatKritis = (int)$pdo->query("SELECT COUNT(*) FROM obat WHERE stok <= 10")->fetchColumn();

        $_adminResepMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM detail_resep WHERE status = 'Menunggu'")->fetchColumn();

    }

} catch (Exception $e) {}

$currentPage = basename($_SERVER['PHP_SELF']);

?>

<!DOCTYPE html>

<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $pageTitle ?? 'Panel Administrator' ?> &mdash; Puskesmas Makassar</title>

    <!-- Tailwind CSS -->

    <script src="https://cdn.tailwindcss.com"></script>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Google Fonts: Plus Jakarta Sans, Cinzel & Inter -->

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800;900&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap Icons -->

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>

        :root {

            /* Tema Hijau Tua Medis Khas Puskesmas (Konsisten Sesuai Sidebar Dokter) */

            --sidebar-w: 260px;

            --primary-green: #064e3b;       /* Forest / Deep Emerald Green */

            --primary-dark: #022c22;        /* Darker Green */

            --primary-light: #ecfdf5;       /* Mint Background */

            --accent-green: #10b981;        /* Emerald Accent */

            --bg-page: #f8fafc;             /* Soft Clean Canvas */

            --card-border: #e2e8f0;

            --text-dark: #0f172a;

            --text-muted: #64748b;

            --gold: #df9f1a;

        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {

            width: 100%;

            min-height: 100vh;

            background: var(--bg-page);

            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;

            color: var(--text-dark);

            -webkit-font-smoothing: antialiased;

        }

        /* ===== SIDEBAR HIJAU TUA MEDIS PRESTISIUS (SESUAI DOKTER) ===== */

        .sidebar-puskesmas {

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

            overflow-x: hidden;

            border-right: 1px solid rgba(223, 159, 26, 0.25);

            transition: transform 0.25s ease;

        }

        .sidebar-puskesmas::-webkit-scrollbar { width: 4px; }

        .sidebar-puskesmas::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 99px; }

        /* Brand Logo Area */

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

            width: 44px; height: 44px;

            background: #ffffff;

            border-radius: 12px;

            display: flex; align-items: center; justify-content: center;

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

        /* Nav Links (Persis Gaya Sidebar Dokter) */

        .sidebar-nav {

            padding: 12px 14px 20px;

            flex: 1;

        }

        .nav-category {

            color: #a7f3d0;

            font-size: 0.65rem;

            font-weight: 800;

            letter-spacing: 0.1em;

            text-transform: uppercase;

            padding: 12px 12px 6px;

            margin-top: 4px;

            opacity: 0.85;

        }

        .nav-item-link {

            display: flex;

            align-items: center;

            gap: 12px;

            padding: 10px 14px;

            border-radius: 10px;

            color: #d1fae5;

            text-decoration: none;

            font-size: 0.85rem;

            font-weight: 700;

            transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);

            margin-bottom: 4px;

            position: relative;

        }

        .nav-item-link i {

            font-size: 1.15rem;

            width: 22px;

            text-align: center;

            flex-shrink: 0;

            color: #a7f3d0;

            transition: color 0.18s;

        }

        .nav-item-link:hover {

            background: rgba(223, 159, 26, 0.12);

            color: #ffffff;

            transform: translateX(3px);

        }

        .nav-item-link:hover i {

            color: #df9f1a;

        }

        

        .badge-nav-pill {

            margin-left: auto;

            background: #df9f1a;

            color: #04241b;

            font-size: 0.66rem;

            font-weight: 800;

            min-width: 20px;

            height: 20px;

            border-radius: 999px;

            display: flex;

            align-items: center;

            justify-content: center;

            padding: 0 6px;

            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);

        }

        .nav-item-link.active .badge-nav-pill {

            background: #df9f1a;

            color: #04241b;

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

        /* Sidebar Footer / User Logout Section (Persis Sidebar Dokter) */

        .sidebar-bottom {

            padding: 14px 14px;

            border-top: 1px solid rgba(255, 255, 255, 0.1);

            background: rgba(0, 0, 0, 0.25);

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

        /* ===== MAIN CONTENT WRAPPER ===== */

        .main-wrapper-puskesmas {

            margin-left: var(--sidebar-w);

            min-height: 100vh;

            display: flex;

            flex-direction: column;

            background: var(--bg-page);

            width: calc(100% - var(--sidebar-w));

            min-width: 0;

        }

        /* Topbar Header */

        .topbar-puskesmas {

            background: rgba(248, 250, 252, 0.92);

            backdrop-filter: blur(8px);

            border-bottom: 1px solid var(--card-border);

            padding: 0 28px;

            min-height: 68px;

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 16px;

            position: sticky;

            top: 0;

            z-index: 500;

            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);

        }

        .btn-sidebar-toggle {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            width: 42px;

            height: 42px;

            background: #ffffff;

            border: 1.5px solid #e2e8f0;

            border-radius: 12px;

            font-size: 1.25rem;

            color: #064e3b;

            cursor: pointer;

            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);

            transition: all 0.2s;

        }

        .btn-sidebar-toggle:hover {

            background: #ecfdf5;

            border-color: #a7f3d0;

            color: #04241b;

        }

        .topbar-left-meta {

            display: flex;

            align-items: center;

            gap: 12px;

        }

        .topbar-page-title {

            font-size: 1.15rem;

            font-weight: 800;

            color: #0f172a;

            line-height: 1.2;

        }

        .topbar-breadcrumb {

            font-size: 0.72rem;

            color: #64748b;

            font-weight: 600;

            display: flex;

            align-items: center;

            gap: 5px;

        }

        .topbar-search-box {

            position: relative;

            flex: 1;

            max-width: 380px;

        }

        .topbar-search-input {

            width: 100%;

            background: #f8fafc;

            border: 1.5px solid #e2e8f0;

            border-radius: 999px;

            padding: 7px 16px 7px 36px;

            font-size: 0.8rem;

            color: #0f172a;

            outline: none;

            transition: all 0.2s;

        }

        .topbar-search-input:focus {

            background: #ffffff;

            border-color: #059669;

            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);

        }

        .topbar-search-icon {

            position: absolute;

            left: 12px;

            top: 50%;

            transform: translateY(-50%);

            color: #94a3b8;

            font-size: 0.88rem;

            pointer-events: none;

        }

        .page-content-area {

            padding: 24px 28px 40px;

            flex: 1;

        }

        @media (max-width: 1024px) {

            .btn-sidebar-toggle { display: inline-flex; }

            .sidebar-puskesmas {

                transform: translateX(-100%);

            }

            .sidebar-puskesmas.open {

                transform: translateX(0);

            }

            .main-wrapper-puskesmas {

                margin-left: 0;

                width: 100%;

            }

            .topbar-puskesmas { padding: 0 16px; }

            .page-content-area { padding: 18px 16px 30px; }

        }

        /* ══════════════════════════════════════════════════════════════

           MASTER THEME OVERRIDE: FOREST GREEN & GOLD (ALL ADMIN PAGES)

           Menyelaraskan seluruh halaman admin dengan Dashboard Antrean

           ══════════════════════════════════════════════════════════════ */

        

        /* 1. Header Banners across all admin pages */

        .antrean-header-card,

        .poli-header-card,

        .dokter-header-card,

        .pasien-header-card,

        .obat-header-card,

        .hero-antrean-banner,

        .page-header-card,

        .stats-header-banner {

            background: linear-gradient(135deg, #032017 0%, #063b2c 55%, #04241b 100%) !important;

            border-radius: 22px !important;

            border: 1.5px solid rgba(223, 159, 26, 0.35) !important;

            box-shadow: 0 12px 30px -6px rgba(6, 59, 44, 0.4) !important;

            color: #ffffff !important;

            position: relative !important;

            overflow: hidden !important;

        }

        .antrean-header-card::after,

        .poli-header-card::after,

        .dokter-header-card::after,

        .pasien-header-card::after,

        .obat-header-card::after,

        .hero-antrean-banner::after,

        .stats-header-banner::after {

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

        /* 2. Banner Titles & Subtitles */

        .antrean-header-title,

        .poli-header-title,

        .dokter-header-title,

        .pasien-header-title,

        .obat-header-title,

        .hero-title-text {

            font-family: 'Cinzel', serif !important;

            font-size: 1.55rem !important;

            font-weight: 800 !important;

            letter-spacing: 0.5px !important;

            color: #ffffff !important;

        }

        .antrean-header-desc,

        .poli-header-desc,

        .dokter-header-desc,

        .pasien-header-desc,

        .obat-header-desc {

            color: #d1fae5 !important;

            font-size: 0.86rem !important;

            line-height: 1.5 !important;

        }

        /* 3. Banner Badge Tag */

        .antrean-header-card div[style*="background:rgba(255,255,255"],

        .poli-header-card div[style*="background:rgba(255,255,255"],

        .dokter-header-card div[style*="background:rgba(255,255,255"],

        .pasien-header-card div[style*="background:rgba(255,255,255"],

        .obat-header-card div[style*="background:rgba(255,255,255"],

        .hero-badge-tag {

            background: rgba(255, 255, 255, 0.12) !important;

            border: 1px solid rgba(223, 159, 26, 0.45) !important;

            color: #fef08a !important;

            border-radius: 999px !important;

        }

        /* 4. Action Buttons inside banners (Gold Pill) */

        .btn-tambah-poli,

        .btn-tambah-dokter,

        .btn-tambah-pasien,

        .btn-tambah-obat,

        .btn-header-action,

        .btn-gold-action,

        .btn-hero-action {

            background: linear-gradient(135deg, #df9f1a 0%, #c78b10 100%) !important;

            color: #04241b !important;

            font-weight: 800 !important;

            border: none !important;

            padding: 10px 22px !important;

            border-radius: 50px !important;

            box-shadow: 0 6px 20px rgba(223, 159, 26, 0.35) !important;

            transition: all 0.25s ease !important;

            display: inline-flex !important;

            align-items: center !important;

            gap: 8px !important;

            text-decoration: none !important;

            cursor: pointer !important;

        }

        .btn-tambah-poli:hover,

        .btn-tambah-dokter:hover,

        .btn-tambah-pasien:hover,

        .btn-tambah-obat:hover,

        .btn-header-action:hover,

        .btn-gold-action:hover,

        .btn-hero-action:hover {

            transform: translateY(-2px) !important;

            box-shadow: 0 8px 25px rgba(223, 159, 26, 0.5) !important;

            background: linear-gradient(135deg, #e5a92a 0%, #df9f1a 100%) !important;

        }

        /* 5. 4 Stat Cards across all pages */

        .antrean-stat-card,

        .poli-stat-card,

        .dokter-stat-card,

        .pasien-stat-card,

        .obat-stat-card,

        .kpi-medis-card,

        .kpi-card {

            background: #ffffff !important;

            border-radius: 18px !important;

            border: 1.5px solid #e2e8f0 !important;

            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02) !important;

            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;

        }

        .antrean-stat-card:hover,

        .poli-stat-card:hover,

        .dokter-stat-card:hover,

        .pasien-stat-card:hover,

        .obat-stat-card:hover,

        .kpi-medis-card:hover,

        .kpi-card:hover {

            transform: translateY(-3px) !important;

            border-color: #df9f1a !important;

            box-shadow: 0 10px 25px rgba(6, 59, 44, 0.08) !important;

        }

        /* 6. Active Filter Buttons (Semua, Menunggu, dll) */

        .filter-btn.active,

        .filter-pill.active,

        .filter-tab.active,

        .btn-filter-active,

        .toolbar-filter-btn.active,

        button.active {

            background: linear-gradient(135deg, #064e3b 0%, #04241b 100%) !important;

            color: #ffffff !important;

            border-color: #df9f1a !important;

            box-shadow: 0 4px 12px rgba(6, 78, 59, 0.2) !important;

        }

        /* 7. Tables & Grid Containers */

        .antrean-table-card,

        .poli-table-card,

        .dokter-table-card,

        .pasien-table-card,

        .obat-table-card,

        .dash-white-box {

            border-radius: 20px !important;

            border: 1.5px solid #e2e8f0 !important;

            box-shadow: 0 4px 20px rgba(6, 59, 44, 0.04) !important;

            overflow: hidden !important;

        }

    
        /* ══════════════════════════════════════════════════════════════
           GAYA SIDEBAR JOBIE HIJAU TUA MEDIS PUSKESMAS MAKASSAR
           ══════════════════════════════════════════════════════════════ */
        :root {
            --sidebar-w: 265px;
            --primary-green: #064e3b;
            --primary-dark: #022c22;
            --primary-light: #ecfdf5;
            --accent-green: #10b981;
            --bg-page: #f8fafc;
            --bg-body: #f8fafc;
            --card-border: #e2e8f0;
            --text-dark: #0f172a;
            --text-muted: #64748b;
            --gold: #df9f1a;
        }

        .sidebar,
        .sidebar-puskesmas {
            width: var(--sidebar-w) !important;
            min-height: 100vh !important;
            height: 100% !important;
            background: linear-gradient(180deg, #032017 0%, #063b2c 50%, #04241b 100%) !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            flex-shrink: 0 !important;
            position: fixed !important;
            top: 0 !important; left: 0 !important; bottom: 0 !important;
            z-index: 1000 !important;
            box-shadow: 4px 0 24px rgba(0, 0, 0, 0.15) !important;
            overflow-y: auto !important;
            scrollbar-width: none !important;
            -ms-overflow-style: none !important;
            border-right: none !important;
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .sidebar::-webkit-scrollbar,
        .sidebar-puskesmas::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
        }

        /* Brand Logo Area */
        .sidebar-brand-box,
        .sidebar-logo {
            padding: 24px 20px 18px !important;
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            background: transparent !important;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
        }
        .sidebar-brand-logo,
        .sidebar-logo-img {
            width: 44px !important;
            height: 44px !important;
            background: #ffffff !important;
            border-radius: 14px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            flex-shrink: 0 !important;
            border: 2px solid #df9f1a !important;
            box-shadow: 0 4px 14px rgba(223, 159, 26, 0.35) !important;
            padding: 5px !important;
        }
        .sidebar-brand-logo img,
        .sidebar-logo-img img {
            width: 100% !important;
            height: 100% !important;
            object-fit: contain !important;
        }
        .sidebar-brand-text .title,
        .sidebar-logo-text .title {
            color: #ffffff !important;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif !important;
            font-weight: 800 !important;
            font-size: 1.05rem !important;
            line-height: 1.15 !important;
            letter-spacing: -0.01em !important;
        }
        .sidebar-brand-text .sub,
        .sidebar-logo-text .sub {
            color: #df9f1a !important;
            font-size: 0.65rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.1em !important;
            text-transform: uppercase !important;
            margin-top: 2px !important;
        }

        /* Nav List */
        .sidebar-nav {
            padding: 14px 0 20px !important;
            flex: 1 !important;
            display: flex !important;
            flex-direction: column !important;
            gap: 4px !important;
        }
        .nav-category,
        .nav-label {
            color: #a7f3d0 !important;
            font-size: 0.64rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.1em !important;
            text-transform: uppercase !important;
            padding: 12px 22px 6px !important;
            opacity: 0.75 !important;
        }
        .nav-item-link,
        .nav-link {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            padding: 12px 18px !important;
            color: rgba(209, 250, 229, 0.8) !important;
            text-decoration: none !important;
            font-size: 0.88rem !important;
            font-weight: 600 !important;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
            margin-left: 14px !important;
            margin-right: 0 !important;
            border-radius: 34px 0 0 34px !important;
            position: relative !important;
        }
        .nav-item-link i,
        .nav-link i {
            font-size: 1.15rem !important;
            width: 32px !important;
            height: 32px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            border-radius: 10px !important;
            color: #a7f3d0 !important;
            transition: all 0.2s !important;
            flex-shrink: 0 !important;
        }
        .nav-item-link:hover,
        .nav-link:hover {
            color: #ffffff !important;
            background: rgba(255, 255, 255, 0.08) !important;
        }
        .nav-item-link:hover i,
        .nav-link:hover i {
            color: #df9f1a !important;
            background: rgba(223, 159, 26, 0.15) !important;
        }

        /* TAB AKTIF GAYA JOBIE: INVERTED BORDER RADIUS SEAMLESS BRIDGE */
        .nav-item-link.active,
        .nav-link.active {
            background: #f8fafc !important;
            color: #04241b !important;
            font-weight: 800 !important;
            box-shadow: none !important;
            border: none !important;
            border-left: none !important;
            z-index: 2 !important;
        }
        .nav-item-link.active i,
        .nav-link.active i {
            background: rgba(6, 78, 59, 0.12) !important;
            color: #064e3b !important;
        }
        .nav-item-link.active::before,
        .nav-link.active::before {
            content: '' !important;
            position: absolute !important;
            top: -26px !important;
            right: 0 !important;
            width: 26px !important;
            height: 26px !important;
            background: radial-gradient(circle at top left, transparent 25.5px, #f8fafc 26px) !important;
            pointer-events: none !important;
            z-index: 2 !important;
            display: block !important;
        }
        .nav-item-link.active::after,
        .nav-link.active::after {
            content: '' !important;
            position: absolute !important;
            bottom: -26px !important;
            right: 0 !important;
            width: 26px !important;
            height: 26px !important;
            background: radial-gradient(circle at bottom left, transparent 25.5px, #f8fafc 26px) !important;
            pointer-events: none !important;
            z-index: 2 !important;
            display: block !important;
        }

        .badge-nav-pill,
        .nav-badge {
            margin-left: auto !important;
            background: #df9f1a !important;
            color: #04241b !important;
            font-size: 0.65rem !important;
            font-weight: 800 !important;
            padding: 2px 8px !important;
            border-radius: 999px !important;
        }
        .nav-item-link.active .badge-nav-pill,
        .nav-link.active .nav-badge {
            background: #064e3b !important;
            color: #ffffff !important;
        }
        .badge-nav-green,
        .nav-badge-green {
            margin-left: auto !important;
            background: #10b981 !important;
            color: #ffffff !important;
            font-size: 0.62rem !important;
            font-weight: 800 !important;
            padding: 2px 6px !important;
            border-radius: 6px !important;
        }

        /* Sidebar Footer & Profile (Jobie Style) */
        .sidebar-footer-jobie,
        .sidebar-bottom {
            padding: 16px 18px !important;
            border-top: 1px solid rgba(255, 255, 255, 0.08) !important;
            background: rgba(0, 0, 0, 0.18) !important;
        }
        .sidebar-profile,
        .sidebar-user {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            margin-bottom: 10px !important;
            background: transparent !important;
            border: none !important;
            padding: 0 !important;
        }
        .profile-avatar-circle,
        .sidebar-avatar {
            width: 36px !important;
            height: 36px !important;
            border-radius: 50% !important;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-weight: 800 !important;
            font-size: 0.9rem !important;
            border: 2px solid rgba(255, 255, 255, 0.2) !important;
            flex-shrink: 0 !important;
        }
        .profile-meta,
        .sidebar-user-info {
            flex: 1 !important;
            min-width: 0 !important;
            overflow: hidden !important;
        }
        .profile-meta .name,
        .sidebar-user-info .name {
            color: #ffffff !important;
            font-size: 0.82rem !important;
            font-weight: 800 !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }
        .profile-meta .role,
        .sidebar-user-info .role {
            color: #a7f3d0 !important;
            font-size: 0.66rem !important;
            font-weight: 600 !important;
            display: flex !important;
            align-items: center !important;
            gap: 4px !important;
        }
        .profile-meta .role .online-dot,
        .sidebar-user-info .role .online-dot,
        .dot {
            width: 6px !important;
            height: 6px !important;
            border-radius: 50% !important;
            background: #34d399 !important;
        }
        .btn-profile-logout,
        .logout-link,
        .logout-btn-box {
            color: #fca5a5 !important;
            font-size: 1.15rem !important;
            padding: 5px !important;
            border-radius: 8px !important;
            transition: all 0.2s !important;
            text-decoration: none !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            background: transparent !important;
            border: none !important;
        }
        .btn-profile-logout:hover,
        .logout-link:hover,
        .logout-btn-box:hover {
            background: rgba(239, 68, 68, 0.25) !important;
            color: #ffffff !important;
        }
        .sfj-copy {
            font-size: 0.68rem !important;
            color: rgba(167, 243, 208, 0.55) !important;
            line-height: 1.4 !important;
        }

    </style>

</head>

<body>

<!-- ===== 1. SIDEBAR HIJAU TUA MEDIS (SESUAI DOKTER) ===== -->

<aside class="sidebar-puskesmas" id="mainSidebar">

    <div>

        <!-- Brand Logo Puskesmas -->

        <div class="sidebar-brand-box">

            <div class="sidebar-brand-logo">

                <img src="../assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/4/4b/Logo_Puskesmas.png'">

            </div>

            <div class="sidebar-brand-text">

                <div class="title">PUSKESMAS MAKASSAR</div>

                <div class="sub">SIMPUS RAWAT JALAN</div>

            </div>

        </div>

        <!-- Navigasi Menu Pelayanan Administrator -->

        <nav class="sidebar-nav">

            <div class="nav-category">Menu Utama</div>

            <a href="index.php" class="nav-item-link <?= $currentPage == 'index.php' ? 'active' : '' ?>">

                <i class="bi bi-grid-fill"></i>

                <span>Dashboard</span>

            </a>

            <a href="antrean.php" class="nav-item-link <?= $currentPage == 'antrean.php' ? 'active' : '' ?>">

                <i class="bi bi-people-fill"></i>

                <span>Live Antrean Loket</span>

                <?php if ($_adminAntreanHariIni > 0): ?>

                    <span class="badge-nav-pill"><?= $_adminAntreanHariIni ?></span>

                <?php endif; ?>

            </a>

            <a href="../display/index.php" target="_blank" class="nav-item-link" title="Buka Layar Display TV Ruang Tunggu">

                <i class="bi bi-tv-fill" style="color:#34d399;"></i>

                <span>Layar TV Antrean</span>

                <span class="badge-nav-green">LIVE</span>

            </a>

            <div class="nav-category">Master Data Medis</div>

            <a href="poli.php" class="nav-item-link <?= $currentPage == 'poli.php' ? 'active' : '' ?>">

                <i class="bi bi-hospital-fill"></i>

                <span>Data Poliklinik</span>

            </a>

            <a href="dokter_mgmt.php" class="nav-item-link <?= $currentPage == 'dokter_mgmt.php' ? 'active' : '' ?>">

                <i class="bi bi-heart-pulse-fill"></i>

                <span>Data Dokter</span>

            </a>

            <a href="pasien.php" class="nav-item-link <?= $currentPage == 'pasien.php' ? 'active' : '' ?>">

                <i class="bi bi-person-lines-fill"></i>

                <span>Data Pasien</span>

            </a>

            <a href="obat.php" class="nav-item-link <?= $currentPage == 'obat.php' ? 'active' : '' ?>">

                <i class="bi bi-capsule-pill"></i>

                <span>Data Obat &amp; Apotek</span>

                <?php if ($_adminObatKritis > 0): ?>

                    <span class="badge-nav-pill" style="background:#ef4444;" title="Stok Menipis"><?= $_adminObatKritis ?></span>

                <?php endif; ?>

            </a>

            <a href="flow_obat.php" class="nav-item-link <?= $currentPage == 'flow_obat.php' ? 'active' : '' ?>" title="Alur & SOP Pelayanan Obat">

                <i class="bi bi-diagram-3-fill"></i>

                <span>Alur / Flow Obat</span>

                <span class="badge-nav-green">SOP</span>

            </a>

            <div class="nav-category">Laporan &amp; Layanan</div>

            <a href="statistik.php" class="nav-item-link <?= $currentPage == 'statistik.php' ? 'active' : '' ?>">

                <i class="bi bi-pie-chart-fill"></i>

                <span>Statistik Antrean</span>

            </a>

            <a href="laporan.php" class="nav-item-link <?= in_array($currentPage, ['laporan.php', 'cetak_laporan.php']) ? 'active' : '' ?>">

                <i class="bi bi-file-earmark-bar-graph-fill"></i>

                <span>Laporan &amp; Rekap Medis</span>

            </a>

            <!-- Akses & Keamanan Akun (Persis Gaya Sidebar Dokter) -->

            <div class="nav-category">Akses &amp; Keamanan Akun</div>

            <div style="padding: 6px 4px; margin-bottom: 6px;">

                <div style="background:rgba(0, 0, 0, 0.25); border:1px solid rgba(223, 159, 26, 0.25); border-radius:10px; padding:12px; font-size:0.72rem; color:#d1fae5; line-height:1.45;">

                    <div style="font-weight:800; color:#df9f1a; margin-bottom:4px; display:flex; align-items:center; gap:6px;">

                        <i class="bi bi-shield-lock-fill" style="color:#df9f1a; font-size:0.85rem;"></i> Akses Administrator

                    </div>

                    Portal ini mengelola seluruh master data, loket antrean, dan layanan medis terintegrasi Puskesmas Makassar.

                </div>

            </div>

        </nav>

    </div>

    <!-- Profil Administrator & Tombol Logout (Persis Gaya Sidebar Dokter) -->

    <div class="sidebar-bottom">

        <div style="display:flex; align-items:center; gap:10px; margin-bottom:12px;">

            <div style="width:38px; height:38px; border-radius:10px; background:linear-gradient(135deg, #df9f1a 0%, #b88210 100%); color:#032017; display:flex; align-items:center; justify-content:center; font-weight:900; font-size:1.05rem; border:1.5px solid rgba(255,255,255,0.4); box-shadow:0 4px 10px rgba(223,159,26,0.3); flex-shrink:0;">

                <?= strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1)) ?>

            </div>

            <div style="min-width:0; flex:1;">

                <div style="font-size:0.85rem; font-weight:800; color:#ffffff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">

                    <?= htmlspecialchars($_SESSION['username'] ?? 'Administrator') ?>

                </div>

                <div style="font-size:0.68rem; color:#a7f3d0; font-weight:700; display:flex; align-items:center; gap:5px;">

                    <span style="width:6px; height:6px; border-radius:50%; background:#10b981;"></span>

                    <span>Admin Utama</span>

                </div>

            </div>

        </div>

        <a href="../logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Panel Administrator?')" class="logout-btn-box">

            <span style="display:flex; align-items:center; gap:8px;">

                <i class="bi bi-box-arrow-left" style="font-size:1.1rem;"></i>

                <span>Keluar Sistem</span>

            </span>

            <i class="bi bi-chevron-right" style="font-size:0.75rem; color:#f87171;"></i>

        </a>

    </div>

</aside>

<!-- ===== 2. MAIN CONTENT WRAPPER ===== -->

<div class="main-wrapper-puskesmas">

    <!-- Topbar Header -->

    <header class="topbar-puskesmas">

        <div class="topbar-left-meta">

            <!-- Mobile Toggle -->

            <button type="button" class="btn-sidebar-toggle" onclick="document.getElementById('mainSidebar').classList.toggle('open')">

                <i class="bi bi-list"></i>

            </button>

            <div>

                <div class="topbar-page-title"><?= $pageTitle ?? 'Dashboard Administrator' ?></div>

                <div class="topbar-breadcrumb">

                    <i class="bi bi-hospital text-emerald-700"></i>

                    <span>SIMPUS &rsaquo; Panel Administrator</span>

                </div>

            </div>

        </div>

        <!-- Form Pencarian Langsung Berfungsi (Search Bar) -->

        <form action="pasien.php" method="GET" class="topbar-search-box hidden md:block">

            <i class="bi bi-search topbar-search-icon"></i>

            <input type="text" name="cari" class="topbar-search-input" id="globalAdminSearch" placeholder="Cari nama pasien atau NIK lalu tekan Enter..." autocomplete="off">

        </form>

        <!-- Right Quick Actions -->

        <div class="flex items-center gap-3">

            <a href="cetak_laporan.php" class="hidden sm:inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 hover:text-emerald-800 bg-slate-50 hover:bg-slate-100 border border-slate-200 px-3 py-1.5 rounded-lg transition-colors" title="Cetak Rekap">

                <i class="bi bi-printer text-emerald-700"></i>

                <span>Cetak Laporan</span>

            </a>

            <a href="../display/index.php" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 px-3 py-1.5 rounded-full transition-colors" title="Buka Layar Monitor TV Ruang Tunggu">

                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>

                <i class="bi bi-tv-fill text-emerald-700"></i>

                <span class="hidden sm:inline">Layar TV Antrean</span>

            </a>

            <div class="hidden lg:inline-flex items-center gap-1.5 bg-slate-100 text-slate-700 text-xs font-extrabold px-3 py-1.5 rounded-lg border border-slate-200 font-mono" id="topbar-clock">

                <?= date('H:i:s') ?> WITA

            </div>

            <span class="inline-flex items-center gap-1.5 bg-emerald-50 text-emerald-800 text-xs font-extrabold px-2.5 py-1 rounded-full border border-emerald-200">

                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>

                <span class="hidden sm:inline">Online</span>

            </span>

        </div>

    </header>

    <!-- Main Content injected here -->

    <main class="page-content-area">

