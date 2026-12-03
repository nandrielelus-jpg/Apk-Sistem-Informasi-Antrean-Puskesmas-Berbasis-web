<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

// Ambil Profil Lengkap Dokter yang sedang login berdasarkan user_id session
$currentDokter = null;
if (isset($pdo) && isset($_SESSION['user_id'])) {
    try {
        $stmtCurrentDok = $pdo->prepare("
            SELECT d.id_dokter, d.nama_dokter, d.id_poli, d.jadwal, d.id_user,
                   p.nama_poli, p.deskripsi AS deskripsi_poli
            FROM dokter d 
            LEFT JOIN poli p ON d.id_poli = p.id_poli
            WHERE d.id_user = ?
            LIMIT 1
        ");
        $stmtCurrentDok->execute([$_SESSION['user_id']]);
        $currentDokter = $stmtCurrentDok->fetch();
    } catch(Exception $e) {
        $currentDokter = null;
    }
}

// Hitung antrean KHUSUS DOKTER DAN POLIKLINIK YANG SEDANG LOGIN (Isolasi Antrean)
$_antreanMenunggu = 0;
if (isset($pdo) && $currentDokter && !empty($currentDokter['id_poli'])) {
    try {
        $stmtBadge = $pdo->prepare("
            SELECT COUNT(*) 
            FROM antrean 
            WHERE id_poli = ? 
              AND (id_dokter = ? OR id_dokter IS NULL OR id_dokter = 0)
              AND status IN ('Menunggu', 'Diperiksa') 
              AND tanggal = CURDATE()
        ");
        $stmtBadge->execute([(int)$currentDokter['id_poli'], (int)$currentDokter['id_dokter']]);
        $_antreanMenunggu = (int)$stmtBadge->fetchColumn();
    } catch(Exception $e) { 
        $_antreanMenunggu = 0; 
    }
}

$_currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Dokter SIMRS &mdash; Puskesmas Makassar</title>
    <!-- Google Fonts: Plus Jakarta Sans, Cinzel & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    
    <style>
        :root {
            --primary: #059669;
            --primary-dark: #047857;
            --primary-deeper: #064e3b;
            --primary-light: #ecfdf5;
            --primary-border: #a7f3d0;
            --accent-blue: #0284c7;
            --accent-amber: #d97706;
            --accent-rose: #e11d48;
            --bg-body: #f8fafc;
            --surface-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --text-subtle: #94a3b8;
            --border-light: #e2e8f0;
            --border-subtle: #f1f5f9;
            --sidebar-w: 268px;
            --shadow-subtle: 0 1px 3px rgba(0, 0, 0, 0.04), 0 1px 2px rgba(0, 0, 0, 0.02);
            --shadow-card: 0 4px 6px -1px rgba(0, 0, 0, 0.04), 0 2px 4px -2px rgba(0, 0, 0, 0.03);
            --shadow-hover: 0 12px 24px -4px rgba(15, 23, 42, 0.08), 0 4px 8px -2px rgba(15, 23, 42, 0.03);
            --radius-md: 10px;
            --radius-lg: 14px;
            --radius-xl: 18px;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg-body);
            background-image: 
                radial-gradient(circle at 100% 0%, rgba(5, 150, 105, 0.04) 0%, transparent 35%),
                radial-gradient(circle at 0% 100%, rgba(2, 132, 199, 0.03) 0%, transparent 30%);
            display: flex;
            min-height: 100vh;
            color: var(--text-main);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        /* ── SIDEBAR HIJAU TUA MEDIS PRESTISIUS ── */
        .sidebar {
            width: var(--sidebar-w);
            min-height: 100vh;
            background: linear-gradient(180deg, #032017 0%, #063b2c 50%, #04241b 100%);
            border-right: 1px solid rgba(223, 159, 26, 0.25);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 1000;
            box-shadow: 4px 0 24px rgba(0, 0, 0, 0.2);
            overflow-y: auto;
            overflow-x: hidden;
            transition: transform 0.25s ease;
        }
        .sidebar::-webkit-scrollbar { width: 4px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 99px; }

        /* Sidebar Logo */
        .sidebar-logo {
            padding: 22px 20px 18px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            gap: 12px;
            background: rgba(0, 0, 0, 0.25);
            position: relative;
        }
        .sidebar-logo-img {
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
        .sidebar-logo-img img { width: 100%; height: 100%; object-fit: contain; }
        
        .sidebar-logo-text { min-width: 0; }
        .sidebar-logo-text .title {
            color: #ffffff;
            font-family: 'Cinzel', serif;
            font-weight: 800;
            font-size: 0.98rem;
            line-height: 1.15;
            letter-spacing: 0.5px;
        }
        .sidebar-logo-text .sub {
            color: #df9f1a;
            font-size: 0.65rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-top: 3px;
        }

        /* Profil Singkat Dokter di Sidebar */
        .sidebar-doctor-pill {
            margin: 16px 14px 8px;
            padding: 12px 14px;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(223, 159, 26, 0.3);
            border-radius: 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        .doctor-avatar-wrap {
            position: relative;
            flex-shrink: 0;
        }
        .doctor-avatar {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, #df9f1a 0%, #b88210 100%);
            color: #032017;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 1.15rem;
            box-shadow: 0 4px 12px rgba(223, 159, 26, 0.35);
            border: 1.5px solid rgba(255, 255, 255, 0.4);
        }
        .doctor-status-dot {
            position: absolute;
            bottom: -2px;
            right: -2px;
            width: 11px;
            height: 11px;
            background: #10b981;
            border: 2px solid #063b2c;
            border-radius: 50%;
        }
        .doctor-info-text {
            min-width: 0;
            flex: 1;
        }
        .doctor-info-text .name {
            font-size: 0.85rem;
            font-weight: 800;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
        }
        .doctor-info-text .poli-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-top: 3px;
            background: rgba(223, 159, 26, 0.15);
            color: #df9f1a;
            border: 1px solid rgba(223, 159, 26, 0.35);
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        /* Navigation */
        .sidebar-nav {
            padding: 12px 14px 20px;
            flex: 1;
        }
        .nav-label {
            color: #a7f3d0;
            font-size: 0.65rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 12px 12px 6px;
            margin-top: 4px;
            opacity: 0.85;
        }
        .nav-link {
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
        .nav-link i {
            font-size: 1.15rem;
            width: 22px;
            text-align: center;
            flex-shrink: 0;
            color: #a7f3d0;
            transition: color 0.18s;
        }
        .nav-link:hover {
            background: rgba(223, 159, 26, 0.12);
            color: #ffffff;
            transform: translateX(3px);
        }
        .nav-link:hover i {
            color: #df9f1a;
        }
        .nav-link.active {
            background: #ffffff;
            color: #04241b;
            border-left: 4px solid #df9f1a;
            font-weight: 800;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }
        .nav-link.active i {
            color: #064e3b;
        }

        /* Badge antrean di nav */
        .nav-badge {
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
        .nav-link.active .nav-badge {
            background: #df9f1a;
            color: #04241b;
        }

        /* Sidebar Footer / User Logout Section */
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

        /* ── MAIN WRAPPER ── */
        .main-wrapper {
            margin-left: var(--sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            min-width: 0;
        }

        /* ── TOPBAR ── */
        .topbar {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-light);
            padding: 0 32px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 50;
            gap: 16px;
        }
        .topbar-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .topbar-title {
            font-family: 'Cinzel', serif;
            font-size: 1.18rem;
            font-weight: 800;
            color: #064e3b;
            letter-spacing: 0.3px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .topbar-breadcrumb {
            font-size: 0.75rem;
            color: var(--text-muted);
            margin-top: 2px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .topbar-breadcrumb i { font-size: 0.65rem; color: #cbd5e1; }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        
        /* Badges di topbar */
        .badge-poli-scope {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f0fdf4;
            color: var(--primary-dark);
            border: 1px solid var(--primary-border);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.01em;
        }
        .badge-poli-scope i { font-size: 0.9rem; color: var(--primary); }

        .topbar-clock {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--text-main);
            padding: 6px 14px;
            border-radius: var(--radius-md);
            background: #ffffff;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-subtle);
        }
        .topbar-clock i { color: var(--primary); }

        .badge-live-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ecfdf5;
            color: #065f46;
            font-size: 0.74rem;
            font-weight: 800;
            padding: 6px 13px;
            border-radius: 999px;
            border: 1px solid #a7f3d0;
        }
        .live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulse-ring 2s infinite;
        }
        @keyframes pulse-ring {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { box-shadow: 0 0 0 7px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        /* ── PROGRESS BAR AUTO REFRESH ── */
        .refresh-bar {
            position: fixed;
            top: 72px;
            left: var(--sidebar-w);
            right: 0;
            height: 3px;
            background: #e2e8f0;
            z-index: 48;
            overflow: hidden;
        }
        .refresh-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary) 0%, #34d399 100%);
            width: 0%;
            transition: width 0.5s linear;
        }

        /* ── PAGE CONTENT ── */
        .page-content {
            padding: 28px 32px 48px;
            flex: 1;
        }

        /* ── FOOTER ── */
        .page-footer {
            text-align: center;
            padding: 20px 32px;
            font-size: 0.8rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border-light);
            background: #ffffff;
            margin-top: auto;
        }

        /* ── BUTTON UTILITIES ELEGAN ── */
        .btn-gold-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: linear-gradient(135deg, #df9f1a 0%, #b88210 100%);
            color: #032017 !important;
            font-weight: 800;
            font-size: 0.84rem;
            padding: 9px 20px;
            border-radius: 9999px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(223, 159, 26, 0.35);
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .btn-gold-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(223, 159, 26, 0.55);
            color: #032017 !important;
        }
        .btn-gold-action:active { transform: translateY(0); }

        .btn-dark-glass {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff !important;
            border: 1px solid rgba(223, 159, 26, 0.35);
            padding: 9px 18px;
            border-radius: 9999px;
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            transition: all 0.2s ease;
        }
        .btn-dark-glass:hover {
            background: rgba(255, 255, 255, 0.18);
            border-color: #df9f1a;
            color: #ffffff !important;
            transform: translateY(-1px);
        }

        .btn-modern-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #ffffff;
            border: none;
            padding: 9px 18px;
            border-radius: var(--radius-md);
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .btn-modern-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary-deeper) 100%);
            box-shadow: 0 6px 18px rgba(5, 150, 105, 0.35);
            color: #ffffff;
            transform: translateY(-1px);
        }
        .btn-modern-primary:active { transform: translateY(0); }

        .btn-modern-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: #ffffff;
            color: #334155;
            border: 1px solid var(--border-light);
            padding: 9px 16px;
            border-radius: var(--radius-md);
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            box-shadow: var(--shadow-subtle);
            transition: all 0.2s ease;
        }
        .btn-modern-secondary:hover {
            background: #f8fafc;
            color: var(--text-main);
            border-color: #cbd5e1;
            transform: translateY(-1px);
        }

        /* ── TOAST CONTAINER ── */
        #notif-container {
            position: fixed;
            top: 84px;
            right: 28px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 10px;
            pointer-events: none;
        }
        .notif-toast {
            background: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
            min-width: 300px;
            max-width: 420px;
            pointer-events: all;
            animation: toastEnter 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }
        @keyframes toastEnter {
            from { opacity: 0; transform: translateX(40px) scale(0.95); }
            to { opacity: 1; transform: translateX(0) scale(1); }
        }
        .notif-toast.out {
            animation: toastLeave 0.3s ease both;
        }
        @keyframes toastLeave {
            from { opacity: 1; transform: translateX(0); }
            to { opacity: 0; transform: translateX(40px); }
        }

        /* Responsive */
        @media (max-width: 900px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.3s ease; }
            .sidebar.mobile-open { transform: translateX(0); }
            .main-wrapper { margin-left: 0; }
            .refresh-bar { left: 0; }
            .topbar { padding: 0 16px; }
            .page-content { padding: 20px 16px; }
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

<!-- Container Notifikasi Toast -->
<div id="notif-container"></div>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ══ SIDEBAR DOKTER (ISOLASI AKUN & TAMPILAN ELEGAN) ══ -->
<!-- ══════════════════════════════════════════════════════ -->
<aside class="sidebar" id="sidebar">
    <!-- Logo Puskesmas -->
    <div class="sidebar-logo">
        <div class="sidebar-logo-img">
            <img src="../assets/img/logo_puskesmas.svg" alt="Puskesmas Makassar">
        </div>
        <div class="sidebar-logo-text">
            <div class="title">Puskesmas Makassar</div>
            <div class="sub">SIMRS Rawat Jalan Terpadu</div>
        </div>
    </div>

    <!-- Navigasi Menu Pelayanan Medis -->
    <nav class="sidebar-nav">
        <div class="nav-label">Pelayanan Poliklinik</div>
        
        <a href="index.php" class="nav-link <?= $_currentPage === 'index.php' ? 'active' : '' ?>" title="Antrean Pasien <?= htmlspecialchars($currentDokter['nama_poli'] ?? '') ?>">
            <i class="bi bi-people-fill"></i>
            <span>Antrean Pasien</span>
            <?php if ($_antreanMenunggu > 0): ?>
                <span class="nav-badge" title="<?= $_antreanMenunggu ?> pasien menunggu di poli Anda">
                    <?= $_antreanMenunggu ?>
                </span>
            <?php endif; ?>
        </a>

        <a href="riwayat.php" class="nav-link <?= $_currentPage === 'riwayat.php' ? 'active' : '' ?>" title="Arsip Rekam Medis (RME)">
            <i class="bi bi-journal-medical"></i>
            <span>Rekam Medis (RME)</span>
        </a>

        <div class="nav-label">Akses &amp; Keamanan Akun</div>
        
        <div style="padding: 6px 14px; margin-bottom: 6px;">
            <div style="background:rgba(0, 0, 0, 0.25); border:1px solid rgba(223, 159, 26, 0.25); border-radius:10px; padding:12px; font-size:0.72rem; color:#d1fae5; line-height:1.45;">
                <div style="font-weight:800; color:#df9f1a; margin-bottom:4px; display:flex; align-items:center; gap:6px;">
                    <i class="bi bi-shield-lock-fill" style="color:#df9f1a; font-size:0.85rem;"></i> Akses Terisolasi
                </div>
                Portal ini hanya dapat digunakan oleh <strong style="color:#ffffff;"><?= htmlspecialchars($currentDokter['nama_dokter'] ?? 'Dokter') ?></strong> untuk pelayanan <strong style="color:#df9f1a;"><?= htmlspecialchars($currentDokter['nama_poli'] ?? 'Poli') ?></strong>.
            </div>
        </div>
    </nav>

    <!-- Footer Logout -->
    <div class="sidebar-bottom">
        <a href="../logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Portal Dokter DPJP?')" class="logout-btn-box">
            <span style="display:flex; align-items:center; gap:8px;">
                <i class="bi bi-box-arrow-left" style="font-size:1.1rem;"></i>
                <span>Keluar Sistem</span>
            </span>
            <i class="bi bi-chevron-right" style="font-size:0.75rem; color:#f87171;"></i>
        </a>
    </div>
</aside>

<!-- ══════════════════════════════════════════════════════ -->
<!-- ══ MAIN CONTENT WRAPPER ══ -->
<!-- ══════════════════════════════════════════════════════ -->
<div class="main-wrapper">

    <!-- Topbar Header -->
    <header class="topbar">
        <div class="topbar-left">
            <div>
                <h1 class="topbar-title">
                    <?php
                    $titles = [
                        'index.php'   => 'Antrean Pasien Poliklinik',
                        'periksa.php' => 'Pemeriksaan Klinis &amp; EMR',
                        'riwayat.php' => 'Arsip Rekam Medis Elektronik',
                    ];
                    echo $titles[$_currentPage] ?? 'Portal Dokter SIMRS';
                    ?>
                </h1>
                <div class="topbar-breadcrumb">
                    <span>SIMRS Rawat Jalan</span>
                    <i class="bi bi-chevron-right"></i>
                    <span style="color:var(--primary); font-weight:700;">
                        <?= ['index.php'=>'Daftar Antrean Poli','periksa.php'=>'Tindakan Medis DPJP','riwayat.php'=>'Riwayat Rekam Medis'][$_currentPage] ?? 'Dokter' ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="topbar-right">
            <!-- Badge Ruang Poli Dokter (Terkunci Sesuai Akun) -->
            <div class="badge-poli-scope" title="Poliklinik Tugas Resmi">
                <i class="bi bi-hospital-fill"></i>
                <span>Unit: <strong><?= htmlspecialchars($currentDokter['nama_poli'] ?? 'Poli Spesifik') ?></strong></span>
            </div>

            <!-- Jam Digital WITA -->
            <div class="topbar-clock">
                <i class="bi bi-clock-fill"></i>
                <span id="topbar-clock"><?= date('H:i') ?> WITA</span>
                <span style="color:#94a3b8; font-weight:500;">&bull; <?= date('d M Y') ?></span>
            </div>

            <!-- Live Status -->
            <div class="badge-live-status">
                <span class="live-dot"></span>
                <span>EMR Online</span>
            </div>
        </div>
    </header>

    <!-- Progress Bar Auto Refresh 30 Detik -->
    <div class="refresh-bar" id="refreshBar" title="Auto-refresh antrean berkala">
        <div class="refresh-bar-fill" id="refreshFill"></div>
    </div>

    <!-- Main Content Container -->
    <main class="page-content">
