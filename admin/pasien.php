<?php
require_once '../config/koneksi.php';

// Konfigurasi Title & Breadcrumb Topbar
$pageTitle = 'Master Data Pasien';
$pageBreadcrumb = 'Puskesmas &rsaquo; Master Data &rsaquo; Data Pasien';

$msg_success = $msg_error = '';

// ===== PROSES TAMBAH PASIEN =====
if (isset($_POST['tambah_pasien'])) {
    $nik           = trim($_POST['nik'] ?? '');
    $nama          = trim($_POST['nama'] ?? '');
    $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? 'L');
    $alamat        = trim($_POST['alamat'] ?? '');
    $daftarkan_poli= (int)($_POST['id_poli'] ?? 0);
    $daftarkan_dok = (int)($_POST['id_dokter'] ?? 0);

    if (strlen($nik) < 8 || $nama === '' || $tanggal_lahir === '') {
        $msg_error = 'NIK, Nama Lengkap, dan Tanggal Lahir wajib diisi dengan benar.';
    } else {
        // Normalisasi & validasi tanggal lahir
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
            }
        }

        if (!$isValidDate) {
            $msg_error = 'Tanggal lahir tidak valid atau melebihi tanggal hari ini!';
        } else {
            // Cek apakah NIK sudah terdaftar
            $cekNik = $pdo->prepare("SELECT id_pasien FROM pasien WHERE nik = ?");
            $cekNik->execute([$nik]);
            if ($cekNik->fetch()) {
                $msg_error = "NIK <strong>$nik</strong> sudah terdaftar pada pasien lain.";
            } else {
                try {
                    $pdo->beginTransaction();

                    // 1. Buat akun login untuk pasien
                    $first_name = explode(' ', $nama)[0];
                    $username   = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $first_name)) . rand(100, 999);
                    $password   = password_hash('123456', PASSWORD_DEFAULT);

                    $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'pasien')")
                        ->execute([$username, $password]);
                    $id_user_baru = $pdo->lastInsertId();

                    // 2. Simpan Data Pasien
                    $stmtPasien = $pdo->prepare("INSERT INTO pasien (nik, nama, tanggal_lahir, jenis_kelamin, alamat, id_user) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmtPasien->execute([$nik, $nama, $tanggal_lahir, $jenis_kelamin, $alamat, $id_user_baru]);
                    $id_pasien_baru = $pdo->lastInsertId();
                    $no_rm = 'RM-' . str_pad($id_pasien_baru, 4, '0', STR_PAD_LEFT);

                    // 3. Jika dipilih untuk langsung masuk antrean poli hari ini
                    $infoAntrean = '';
                    if ($daftarkan_poli > 0) {
                        $stmtLast = $pdo->prepare("SELECT MAX(no_antrean) FROM antrean WHERE id_poli = ? AND tanggal = CURDATE()");
                        $stmtLast->execute([$daftarkan_poli]);
                        $lastNo = $stmtLast->fetchColumn();
                        $nextNo = $lastNo ? $lastNo + 1 : 1;

                        if ($daftarkan_dok > 0) {
                            $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, id_dokter, tanggal, no_antrean, status) VALUES (?, ?, ?, CURDATE(), ?, 'Menunggu')")
                                ->execute([$id_pasien_baru, $daftarkan_poli, $daftarkan_dok, $nextNo]);
                        } else {
                            $pdo->prepare("INSERT INTO antrean (id_pasien, id_poli, tanggal, no_antrean, status) VALUES (?, ?, CURDATE(), ?, 'Menunggu')")
                                ->execute([$id_pasien_baru, $daftarkan_poli, $nextNo]);
                        }

                        $namaPoli = $pdo->query("SELECT nama_poli FROM poli WHERE id_poli = $daftarkan_poli")->fetchColumn();
                        $namaDok  = $daftarkan_dok > 0 ? $pdo->query("SELECT nama_dokter FROM dokter WHERE id_dokter = $daftarkan_dok")->fetchColumn() : '';
                        $infoDok  = $namaDok ? " (Dokter: $namaDok)" : "";
                        $infoAntrean = " &bull; Langsung diterbitkan <strong>Nomor Antrean: #" . str_pad($nextNo, 3, '0', STR_PAD_LEFT) . "</strong> di <strong>$namaPoli</strong>$infoDok.";
                    }

                    $pdo->commit();
                    $msg_success = "Pasien <strong>$nama</strong> ($no_rm) berhasil didaftarkan$infoAntrean Akun portal: <code>$username</code> (pwd: <code>123456</code>).";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $msg_error = "Gagal mendaftarkan pasien: " . $e->getMessage();
                }
            }
        }
    }
}

// ===== PROSES EDIT PASIEN =====
if (isset($_POST['edit_pasien'])) {
    $id_pasien     = (int)($_POST['id_pasien'] ?? 0);
    $nik           = trim($_POST['nik'] ?? '');
    $nama          = trim($_POST['nama'] ?? '');
    $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? 'L');
    $alamat        = trim($_POST['alamat'] ?? '');

    if ($id_pasien <= 0 || strlen($nik) < 8 || $nama === '' || $tanggal_lahir === '') {
        $msg_error = 'Data pasien wajib diisi dengan lengkap dan benar.';
    } else {
        // Cek NIK duplikat di pasien lain
        $cek = $pdo->prepare("SELECT id_pasien FROM pasien WHERE nik = ? AND id_pasien != ?");
        $cek->execute([$nik, $id_pasien]);
        if ($cek->fetch()) {
            $msg_error = "NIK <strong>$nik</strong> sudah terdaftar pada pasien lain.";
        } else {
            $pdo->prepare("UPDATE pasien SET nik=?, nama=?, tanggal_lahir=?, jenis_kelamin=?, alamat=? WHERE id_pasien=?")
                ->execute([$nik, $nama, $tanggal_lahir, $jenis_kelamin, $alamat, $id_pasien]);
            $msg_success = "Data pasien <strong>" . htmlspecialchars($nama) . "</strong> berhasil diperbarui.";
        }
    }
}

// ===== PROSES HAPUS PASIEN =====
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $u = $pdo->prepare("SELECT id_user, nama FROM pasien WHERE id_pasien = ?");
    $u->execute([$id]);
    $row = $u->fetch();
    if ($row && $row['id_user']) {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$row['id_user']]);
    } else {
        $pdo->prepare("DELETE FROM pasien WHERE id_pasien = ?")->execute([$id]);
    }
    header("Location: pasien.php?msg=deleted");
    exit;
}

// Ambil data pasien lengkap beserta riwayat kunjungan / RM (Mendukung parameter pencarian $_GET['cari'])
$cari = trim($_GET['cari'] ?? '');
if ($cari !== '') {
    $stmtPasien = $pdo->prepare("
        SELECT 
            p.*,
            u.username,
            (SELECT COUNT(*) FROM antrean a WHERE a.id_pasien = p.id_pasien) AS total_antrean,
            (SELECT COUNT(*) FROM rekam_medis rm WHERE rm.id_pasien = p.id_pasien) AS total_rm
        FROM pasien p
        LEFT JOIN users u ON p.id_user = u.id
        WHERE p.nama LIKE ? OR p.nik LIKE ? OR p.alamat LIKE ?
        ORDER BY p.id_pasien DESC
    ");
    $paramCari = "%$cari%";
    $stmtPasien->execute([$paramCari, $paramCari, $paramCari]);
    $pasiens = $stmtPasien->fetchAll();
} else {
    $pasiens = $pdo->query("
        SELECT 
            p.*,
            u.username,
            (SELECT COUNT(*) FROM antrean a WHERE a.id_pasien = p.id_pasien) AS total_antrean,
            (SELECT COUNT(*) FROM rekam_medis rm WHERE rm.id_pasien = p.id_pasien) AS total_rm
        FROM pasien p
        LEFT JOIN users u ON p.id_user = u.id
        ORDER BY p.id_pasien DESC
    ")->fetchAll();
}

$polis = $pdo->query("SELECT * FROM poli ORDER BY nama_poli ASC")->fetchAll();

// Data dokter per poli untuk pilihan form antrean instan
$dokterPoliMap = [];
$daftarDokterP = $pdo->query("SELECT d.id_dokter, d.nama_dokter, d.id_poli, d.jadwal FROM dokter d WHERE d.id_poli IS NOT NULL ORDER BY d.nama_dokter ASC")->fetchAll();
foreach ($daftarDokterP as $dp) {
    $dokterPoliMap[$dp['id_poli']][] = [
        'id_dokter'   => $dp['id_dokter'],
        'nama_dokter' => $dp['nama_dokter'],
        'jadwal'      => $dp['jadwal'] ?: ''
    ];
}

// Statistik Pasien
$totalPasien = count($pasiens);
$totalLaki = 0;
$totalPerempuan = 0;
$totalKunjunganSemua = 0;

foreach ($pasiens as $p) {
    if ($p['jenis_kelamin'] === 'L') $totalLaki++;
    else $totalPerempuan++;
    $totalKunjunganSemua += (int)$p['total_antrean'];
}

include '../includes/admin_header.php';
?>

<style>
/* ===== DESIGN SYSTEM & COMPONENT STYLES ===== */
:root {
    --primary: #16a34a;
    --primary-dark: #15803d;
    --primary-light: #dcfce7;
    --slate-800: #1e293b;
    --slate-600: #475569;
    --slate-400: #94a3b8;
    --border: #e2e8f0;
}

/* Page Header Banner */
.pasien-header-card {
    background: linear-gradient(135deg, #065f46 0%, #047857 50%, #059669 100%);
    border-radius: 20px;
    padding: 28px 32px;
    color: #ffffff;
    margin-bottom: 24px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 25px -5px rgba(5, 150, 105, 0.25);
}
.pasien-header-card::after {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 320px;
    height: 320px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, rgba(255,255,255,0) 70%);
    border-radius: 50%;
    pointer-events: none;
}
.pasien-header-title {
    font-size: 1.45rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    margin: 0 0 6px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.pasien-header-desc {
    font-size: 0.86rem;
    color: #d1fae5;
    margin: 0;
    max-width: 620px;
    line-height: 1.5;
}

/* Stat Grid */
.pasien-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.pasien-stat-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 18px 20px;
    border: 1px solid #eef2f6;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.02);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.pasien-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.05);
}
.pasien-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}
.pasien-stat-info .label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    margin-bottom: 3px;
}
.pasien-stat-info .value {
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.pasien-stat-info .sub {
    font-size: 0.72rem;
    color: #94a3b8;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Toolbar & Filter Bar */
.pasien-toolbar {
    background: #ffffff;
    border-radius: 16px;
    padding: 14px 18px;
    border: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
}
.pasien-search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 420px;
}
.pasien-search-box i.search-ico {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.95rem;
}
.pasien-search-input {
    width: 100%;
    padding: 9px 36px 9px 38px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-size: 0.85rem;
    background: #f8fafc;
    color: #0f172a;
    outline: none;
    transition: all 0.2s ease;
}
.pasien-search-input:focus {
    background: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}
.pasien-search-clear {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    font-size: 0.8rem;
    display: none;
}
.pasien-filter-chips {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.filter-chip-pasien {
    padding: 6px 13px;
    border-radius: 999px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #64748b;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    user-select: none;
}
.filter-chip-pasien:hover {
    background: #f1f5f9;
    color: #1e293b;
}
.filter-chip-pasien.active {
    background: #16a34a;
    color: #ffffff;
    border-color: #16a34a;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
}

.pasien-actions-right {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-left: auto;
}
.btn-tambah-pasien {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
    color: #ffffff;
    border: none;
    padding: 9px 18px;
    border-radius: 10px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(22, 163, 74, 0.25);
    transition: all 0.2s ease;
}
.btn-tambah-pasien:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(22, 163, 74, 0.35);
    background: linear-gradient(135deg, #15803d 0%, #166534 100%);
}

/* Pasien Table Card */
.pasien-table-card {
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    overflow: hidden;
}
.pasien-table-header {
    padding: 16px 22px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafcfb;
    flex-wrap: wrap;
    gap: 10px;
}
.pasien-table-header .title {
    font-size: 0.92rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

.table-custom-pasien {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.86rem;
}
.table-custom-pasien thead th {
    background: #f8fafc;
    padding: 13px 18px;
    font-size: 0.72rem;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}
.table-custom-pasien tbody tr {
    transition: background 0.15s ease;
}
.table-custom-pasien tbody tr:hover {
    background: #f8fafc;
}
.table-custom-pasien tbody td {
    padding: 15px 18px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.table-custom-pasien tbody tr:last-child td {
    border-bottom: none;
}

/* RM Badge */
.rm-badge-code {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-family: monospace;
    font-size: 0.78rem;
    font-weight: 800;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    padding: 4px 9px;
    border-radius: 8px;
    letter-spacing: 0.03em;
}

/* Action Buttons */
.btn-action-antrean {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
}
.btn-action-antrean:hover {
    background: #10b981;
    color: #ffffff;
    box-shadow: 0 3px 8px rgba(16, 185, 129, 0.25);
    transform: translateY(-1px);
}
.btn-action-card {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #eff6ff;
    color: #2563eb;
    border: 1px solid #bfdbfe;
    padding: 6px 11px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s;
}
.btn-action-card:hover {
    background: #dbeafe;
    color: #1d4ed8;
}

/* Modal Dialogs */
.modal-overlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(5px);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.25s ease, visibility 0.25s ease;
}
.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}
.modal-dialog {
    background: #ffffff;
    width: 100%;
    max-width: 620px;
    border-radius: 20px;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    overflow: hidden;
    transform: translateY(20px) scale(0.97);
    transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.modal-overlay.active .modal-dialog {
    transform: translateY(0) scale(1);
}
.modal-header {
    padding: 22px 26px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.modal-title {
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}
.modal-close-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #f1f5f9;
    border: none;
    color: #64748b;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.15s;
}
.modal-close-btn:hover {
    background: #fee2e2;
    color: #dc2626;
}
.modal-body {
    padding: 24px 26px;
    max-height: 80vh;
    overflow-y: auto;
}
.modal-footer {
    padding: 18px 26px;
    background: #fafcfb;
    border-top: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
}

/* Patient Digital Card Preview */
.patient-digital-card {
    background: linear-gradient(135deg, #065f46 0%, #047857 50%, #059669 100%);
    border-radius: 18px;
    padding: 24px;
    color: #ffffff;
    position: relative;
    overflow: hidden;
    box-shadow: 0 15px 35px -10px rgba(5, 150, 105, 0.4);
}
.patient-digital-card::after {
    content: '';
    position: absolute;
    top: -40%;
    right: -20%;
    width: 250px;
    height: 250px;
    background: radial-gradient(circle, rgba(255,255,255,0.18) 0%, rgba(255,255,255,0) 70%);
    border-radius: 50%;
}

/* Responsive */
@media (max-width: 1100px) {
    .pasien-stat-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .pasien-stat-grid { grid-template-columns: 1fr; }
    .pasien-toolbar { flex-direction: column; align-items: stretch; }
    .table-custom-pasien { font-size: 0.8rem; }
}
</style>

<!-- ===== PAGE HEADER BANNER ===== -->
<div class="pasien-header-card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;position:relative;z-index:2;">
        <div>
            <div style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,0.18);padding:4px 12px;border-radius:999px;font-size:0.75rem;font-weight:700;letter-spacing:0.04em;margin-bottom:10px;backdrop-filter:blur(4px);">
                <i class="bi bi-people-fill"></i> MASTER DEMOGRAFI &amp; REKAM MEDIS
            </div>
            <h1 class="pasien-header-title">
                <i class="bi bi-person-vcard-fill"></i> Master Data Pasien
            </h1>
            <p class="pasien-header-desc">
                Kelola data identitas pasien, penerbitan nomor rekam medis (RM), pembuatan kartu berobat digital, serta pendaftaran tiket antrean poli terpadu.
            </p>
        </div>
        <div>
            <button onclick="openTambahPasienModal()" class="btn-tambah-pasien" style="padding:11px 22px;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);">
                <i class="bi bi-person-plus-fill" style="font-size:1.05rem;"></i> Tambah Pasien Baru
            </button>
        </div>
    </div>
</div>

<!-- ===== FLASH MESSAGES ===== -->
<?php if ($msg_success): ?>
<div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(16,185,129,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-check-circle-fill" style="font-size:1.25rem;color:#10b981;"></i>
        <div><?= $msg_success ?></div>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#065f46;cursor:pointer;font-size:1.1rem;">&times;</button>
</div>
<?php endif; ?>

<?php if ($msg_error): ?>
<div style="background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;padding:14px 18px;border-radius:14px;font-size:0.86rem;font-weight:500;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 4px 12px rgba(225,29,72,0.08);">
    <div style="display:flex;align-items:center;gap:10px;">
        <i class="bi bi-exclamation-triangle-fill" style="font-size:1.25rem;color:#e11d48;"></i>
        <div><?= $msg_error ?></div>
    </div>
    <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#9f1239;cursor:pointer;font-size:1.1rem;">&times;</button>
</div>
<?php endif; ?>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
<div style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;padding:12px 16px;border-radius:12px;font-size:0.85rem;margin-bottom:20px;display:flex;align-items:center;gap:8px;">
    <i class="bi bi-trash3-fill text-amber-600"></i> Data pasien dan arsip terkait berhasil dihapus.
</div>
<?php endif; ?>

<!-- ===== STAT CARDS OVERVIEW ===== -->
<div class="pasien-stat-grid">
    <!-- Stat 1: Total Pasien -->
    <div class="pasien-stat-card">
        <div class="pasien-stat-icon" style="background:#ecfdf5;color:#10b981;">
            <i class="bi bi-people-fill"></i>
        </div>
        <div class="pasien-stat-info">
            <div class="label">Total Pasien</div>
            <div class="value"><?= $totalPasien ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Orang</span></div>
            <div class="sub"><i class="bi bi-check2-circle" style="color:#10b981;"></i> Terdata di rekam medis</div>
        </div>
    </div>

    <!-- Stat 2: Pasien Laki-laki -->
    <div class="pasien-stat-card">
        <div class="pasien-stat-icon" style="background:#eff6ff;color:#2563eb;">
            <i class="bi bi-gender-male"></i>
        </div>
        <div class="pasien-stat-info">
            <div class="label">Pasien Laki-Laki</div>
            <div class="value"><?= $totalLaki ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">(<?= $totalPasien > 0 ? round(($totalLaki/$totalPasien)*100) : 0 ?>%)</span></div>
            <div class="sub"><i class="bi bi-person-fill" style="color:#2563eb;"></i> Pasien pria terdaftar</div>
        </div>
    </div>

    <!-- Stat 3: Pasien Perempuan -->
    <div class="pasien-stat-card">
        <div class="pasien-stat-icon" style="background:#fdf2f8;color:#db2777;">
            <i class="bi bi-gender-female"></i>
        </div>
        <div class="pasien-stat-info">
            <div class="label">Pasien Perempuan</div>
            <div class="value"><?= $totalPerempuan ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">(<?= $totalPasien > 0 ? round(($totalPerempuan/$totalPasien)*100) : 0 ?>%)</span></div>
            <div class="sub"><i class="bi bi-person-heart" style="color:#db2777;"></i> Pasien wanita terdaftar</div>
        </div>
    </div>

    <!-- Stat 4: Riwayat Kunjungan -->
    <div class="pasien-stat-card">
        <div class="pasien-stat-icon" style="background:#f5f3ff;color:#7c3aed;">
            <i class="bi bi-journal-medical"></i>
        </div>
        <div class="pasien-stat-info">
            <div class="label">Total Kunjungan</div>
            <div class="value"><?= $totalKunjunganSemua ?> <span style="font-size:0.85rem;font-weight:600;color:#64748b;">Kali</span></div>
            <div class="sub"><i class="bi bi-ticket-perforated" style="color:#7c3aed;"></i> Tiket antrean diterbitkan</div>
        </div>
    </div>
</div>

<!-- ===== TOOLBAR (SEARCH & GENDER FILTERS) ===== -->
<div class="pasien-toolbar">
    <!-- Live Search -->
    <div class="pasien-search-box">
        <i class="bi bi-search search-ico"></i>
        <input type="text" id="searchInputPasien" class="pasien-search-input" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari nama lengkap, NIK, No. RM, atau alamat..." onkeyup="filterPasienTable()">
        <button id="clearSearchBtnPasien" class="pasien-search-clear" onclick="clearSearchPasien()"><i class="bi bi-x-lg"></i></button>
    </div>

    <!-- Gender Filter Chips -->
    <div class="pasien-filter-chips">
        <div class="filter-chip-pasien active" data-gender="all" onclick="applyGenderFilter(this, 'all')">
            Semua (<?= $totalPasien ?>)
        </div>
        <div class="filter-chip-pasien" data-gender="L" onclick="applyGenderFilter(this, 'L')">
            <i class="bi bi-gender-male mr-1 text-blue-600"></i> Laki-laki (<?= $totalLaki ?>)
        </div>
        <div class="filter-chip-pasien" data-gender="P" onclick="applyGenderFilter(this, 'P')">
            <i class="bi bi-gender-female mr-1 text-pink-600"></i> Perempuan (<?= $totalPerempuan ?>)
        </div>
    </div>

    <div class="pasien-actions-right">
        <span style="font-size:0.78rem;color:#64748b;font-weight:600;">
            Total: <strong class="text-slate-800" id="tableCountBadge"><?= $totalPasien ?> Pasien</strong>
        </span>
    </div>
</div>

<!-- ===== TABLE CARD ===== -->
<div class="pasien-table-card">
    <div class="pasien-table-header">
        <div class="title">
            <i class="bi bi-person-vcard text-emerald-600"></i>
            <span>Daftar Pasien Terdaftar</span>
        </div>
        <div style="font-size:0.76rem;color:#94a3b8;">
            <i class="bi bi-info-circle mr-1"></i> Klik 'Antrean' untuk mendaftarkan pasien ke antrean poli loket
        </div>
    </div>

    <div style="overflow-x:auto;">
        <table class="table-custom-pasien">
            <thead>
                <tr>
                    <th style="min-width:110px;">No. RM</th>
                    <th style="min-width:220px;">Nama Pasien</th>
                    <th style="min-width:170px;">NIK</th>
                    <th style="min-width:180px;">Tgl Lahir / Usia</th>
                    <th style="min-width:120px;">Gender</th>
                    <th style="min-width:180px;">Alamat</th>
                    <th style="width:180px;text-align:center;">Aksi</th>
                </tr>
            </thead>
            <tbody id="pasienTableBody">
                <?php foreach ($pasiens as $p):
                    $rmStr = 'RM-' . str_pad($p['id_pasien'], 4, '0', STR_PAD_LEFT);
                    $umur = date_diff(date_create($p['tanggal_lahir']), date_create('today'))->y;
                    $isMale = ($p['jenis_kelamin'] === 'L');
                    $initial = strtoupper(substr($p['nama'], 0, 2));

                    $cardData = [
                        'no_rm'        => $rmStr,
                        'nama'         => $p['nama'],
                        'nik'          => $p['nik'],
                        'tanggal_lahir'=> date('d M Y', strtotime($p['tanggal_lahir'])),
                        'umur'         => $umur,
                        'gender'       => $isMale ? 'Laki-laki' : 'Perempuan',
                        'alamat'       => $p['alamat'] ?: 'Tidak ada alamat',
                        'username'     => $p['username'] ?: 'pasien_' . $p['id_pasien']
                    ];
                ?>
                <tr class="pasien-row"
                    data-nama="<?= strtolower(htmlspecialchars($p['nama'])) ?>"
                    data-nik="<?= strtolower(htmlspecialchars($p['nik'])) ?>"
                    data-rm="<?= strtolower($rmStr) ?>"
                    data-alamat="<?= strtolower(htmlspecialchars($p['alamat'] ?? '')) ?>"
                    data-gender="<?= $p['jenis_kelamin'] ?>">

                    <!-- Kolom No. RM -->
                    <td>
                        <span class="rm-badge-code">
                            <i class="bi bi-hash"></i> <?= $rmStr ?>
                        </span>
                    </td>

                    <!-- Kolom Nama Pasien -->
                    <td>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <div style="width:38px;height:38px;border-radius:10px;background:<?= $isMale ? '#eff6ff' : '#fdf2f8' ?>;color:<?= $isMale ? '#2563eb' : '#db2777' ?>;border:1px solid <?= $isMale ? '#bfdbfe' : '#fbcfe8' ?>;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:0.86rem;flex-shrink:0;">
                                <?= $initial ?>
                            </div>
                            <div>
                                <div style="font-weight:700;color:#0f172a;font-size:0.92rem;">
                                    <?= htmlspecialchars($p['nama']) ?>
                                </div>
                                <div style="font-size:0.74rem;color:#64748b;margin-top:2px;display:flex;align-items:center;gap:6px;">
                                    <span><?= $p['total_antrean'] ?>x Kunjungan</span>
                                    <span>&bull;</span>
                                    <span><?= $p['total_rm'] ?> Rekam Medis</span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Kolom NIK -->
                    <td>
                        <code style="background:#f8fafc;padding:3px 8px;border-radius:6px;font-size:0.8rem;border:1px solid #e2e8f0;color:#475569;">
                            <?= htmlspecialchars($p['nik']) ?>
                        </code>
                    </td>

                    <!-- Kolom Tanggal Lahir / Usia -->
                    <td>
                        <div style="font-size:0.82rem;font-weight:600;color:#1e293b;">
                            <?= date('d M Y', strtotime($p['tanggal_lahir'])) ?>
                        </div>
                        <div style="font-size:0.74rem;color:#64748b;margin-top:2px;">
                            <span style="background:#f1f5f9;padding:2px 7px;border-radius:6px;font-weight:700;color:#475569;"><?= $umur ?> Tahun</span>
                        </div>
                    </td>

                    <!-- Kolom Gender -->
                    <td>
                        <span style="display:inline-flex;align-items:center;gap:5px;font-size:0.76rem;font-weight:700;padding:4px 10px;border-radius:999px;background:<?= $isMale ? '#eff6ff' : '#fdf2f8' ?>;color:<?= $isMale ? '#1d4ed8' : '#be185d' ?>;border:1px solid <?= $isMale ? '#bfdbfe' : '#fbcfe8' ?>;">
                            <i class="bi bi-<?= $isMale ? 'gender-male' : 'gender-female' ?>"></i>
                            <?= $isMale ? 'Laki-laki' : 'Perempuan' ?>
                        </span>
                    </td>

                    <!-- Kolom Alamat -->
                    <td>
                        <div style="font-size:0.82rem;color:#475569;max-width:240px;line-height:1.4;">
                            <?= !empty($p['alamat']) ? htmlspecialchars($p['alamat']) : '<span style="color:#cbd5e1;font-style:italic;">Tidak ada alamat</span>' ?>
                        </div>
                    </td>

                    <!-- Kolom Aksi -->
                    <td style="text-align:center;">
                        <div style="display:flex;align-items:center;justify-content:center;gap:6px;">
                            <!-- Daftarkan Antrean -->
                            <a href="antrean.php?pilih_pasien=<?= $p['id_pasien'] ?>" 
                               class="btn-action-antrean" title="Daftarkan Pasien ke Antrean Poli">
                                <i class="bi bi-ticket-perforated-fill"></i> Antrean
                            </a>

                            <!-- Kartu Pasien -->
                            <button type="button" class="btn-action-card"
                                onclick="showPatientCard(<?= htmlspecialchars(json_encode($cardData)) ?>)"
                                title="Lihat Kartu Berobat Digital">
                                <i class="bi bi-card-heading"></i>
                            </button>

                            <!-- Hapus Pasien -->
                            <a href="pasien.php?delete=<?= $p['id_pasien'] ?>"
                               onclick="return confirm('PERINGATAN! Menghapus pasien <?= addslashes($p['nama']) ?> akan menghapus akun login dan seluruh riwayat kunjungan antrean. Lanjutkan?')"
                               style="display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:8px;background:#fff1f2;color:#e11d48;border:1px solid #fecdd3;text-decoration:none;transition:all 0.15s;"
                               onmouseover="this.style.background='#e11d48';this.style.color='#fff';"
                               onmouseout="this.style.background='#fff1f2';this.style.color='#e11d48';"
                               title="Hapus Pasien">
                                <i class="bi bi-trash3-fill" style="font-size:0.85rem;"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (count($pasiens) === 0): ?>
                <tr>
                    <td colspan="7" style="text-align:center;padding:50px 20px;color:#94a3b8;">
                        <div style="width:64px;height:64px;background:#f8fafc;border-radius:18px;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;color:#cbd5e1;font-size:2rem;">
                            <i class="bi bi-person-x"></i>
                        </div>
                        <h4 style="font-size:1.05rem;font-weight:700;color:#1e293b;margin:0 0 6px;">Belum Ada Data Pasien</h4>
                        <p style="font-size:0.82rem;color:#64748b;margin:0 0 16px;">
                            Mulai registrasikan pasien pertama untuk mengaktifkan sistem antrean dan rekam medis.
                        </p>
                        <button onclick="openTambahPasienModal()" class="btn-tambah-pasien">
                            <i class="bi bi-person-plus-fill"></i> Registrasi Pasien Sekarang
                        </button>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== MODAL 1: REGISTRASI PASIEN BARU ===== -->
<div id="modalPasien" class="modal-overlay">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">
                <i class="bi bi-person-plus-fill" style="color:#16a34a;"></i>
                <span>Registrasi Pasien Baru</span>
            </h3>
            <button type="button" class="modal-close-btn" onclick="closePasienModal()">&times;</button>
        </div>

        <form method="POST">
            <div class="modal-body">
                <!-- Baris 1: NIK & Nama -->
                <div style="display:grid;grid-template-columns:1fr 1.5fr;gap:14px;margin-bottom:16px;">
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            NIK (KTP) <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="text" name="nik" required maxlength="16" placeholder="16 digit NIK"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;font-family:monospace;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    </div>
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Nama Lengkap Pasien <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="text" name="nama" required placeholder="Nama lengkap sesuai KTP"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    </div>
                </div>

                <!-- Baris 2: Tanggal Lahir & Gender -->
                <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:14px;margin-bottom:16px;">
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Tanggal Lahir <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="date" name="tanggal_lahir" id="admin_tanggal_lahir" required min="1900-01-01" max="<?= date('Y-m-d') ?>"
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    </div>
                    <div>
                        <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                            Jenis Kelamin <span style="color:#dc2626;">*</span>
                        </label>
                        <select name="jenis_kelamin" required
                            style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;background:#fff;"
                            onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                </div>

                <!-- Baris 3: Alamat Domisili -->
                <div style="margin-bottom:18px;">
                    <label style="display:block;font-size:0.78rem;font-weight:700;color:#1e293b;margin-bottom:6px;">
                        Alamat Domisili
                    </label>
                    <input type="text" name="alamat" placeholder="Jalan, Kelurahan, Kecamatan, Kota"
                        style="width:100%;padding:10px 12px;border:1.5px solid #d1d5db;border-radius:10px;font-size:0.875rem;outline:none;"
                        onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                </div>

                <!-- Opsi Langsung Terbitkan Antrean -->
                <div style="background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:14px;padding:16px;">
                    <div style="font-weight:800;font-size:0.85rem;color:#15803d;display:flex;align-items:center;gap:7px;margin-bottom:10px;">
                        <i class="bi bi-ticket-perforated-fill"></i> Daftarkan Langsung ke Antrean Poli Hari Ini?
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div>
                            <label style="display:block;font-size:0.72rem;font-weight:700;color:#166534;margin-bottom:4px;">Poliklinik Tujuan</label>
                            <select name="id_poli" id="selectPoliPasien" onchange="updateDokterPasien(this.value)"
                                style="width:100%;padding:9px 12px;border:1px solid #86efac;border-radius:8px;font-size:0.82rem;background:#fff;outline:none;font-weight:600;">
                                <option value="0">-- Jangan Daftarkan Antrean --</option>
                                <?php foreach ($polis as $pl): ?>
                                <option value="<?= $pl['id_poli'] ?>"><?= htmlspecialchars($pl['nama_poli']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="wrapDokterPasien" style="display:none;">
                            <label style="display:block;font-size:0.72rem;font-weight:700;color:#166534;margin-bottom:4px;">Dokter Pemeriksa</label>
                            <select name="id_dokter" id="selectDokterPasien"
                                style="width:100%;padding:9px 12px;border:1px solid #86efac;border-radius:8px;font-size:0.82rem;background:#fff;outline:none;font-weight:600;">
                            </select>
                        </div>
                    </div>
                    <div style="font-size:0.72rem;color:#15803d;margin-top:8px;">
                        *Nomor antrean dan akun portal pasien (password: <code>123456</code>) akan digenerate otomatis.
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" onclick="closePasienModal()" 
                    style="background:#f1f5f9;color:#64748b;border:none;padding:9px 18px;border-radius:9px;font-size:0.85rem;font-weight:600;cursor:pointer;">
                    Batal
                </button>
                <button type="submit" name="tambah_pasien"
                    style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 24px;border-radius:9px;font-size:0.85rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;box-shadow:0 3px 10px rgba(22,163,74,0.25);">
                    <i class="bi bi-save-fill"></i> Simpan Data Pasien
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL 2: KARTU BEROBAT DIGITAL PASIEN ===== -->
<div id="modalPatientCard" class="modal-overlay">
    <div class="modal-dialog" style="max-width:440px;">
        <div style="padding:18px 22px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-weight:800;color:#0f172a;font-size:0.95rem;display:flex;align-items:center;gap:7px;">
                <i class="bi bi-card-heading text-emerald-600"></i> Kartu Berobat Digital Pasien
            </div>
            <button type="button" onclick="closePatientCard()" style="border:none;background:none;color:#94a3b8;font-size:1.1rem;cursor:pointer;">&times;</button>
        </div>

        <div style="padding:22px;">
            <div class="patient-digital-card">
                <!-- Top Brand -->
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                    <div>
                        <div style="font-size:0.68rem;letter-spacing:0.08em;font-weight:700;opacity:0.85;text-transform:uppercase;">KARTU PASIEN PUSKESMAS</div>
                        <div style="font-size:1.1rem;font-weight:900;letter-spacing:-0.02em;">PUSKESMAS MAKASSAR</div>
                    </div>
                    <div style="background:rgba(255,255,255,0.2);padding:4px 10px;border-radius:8px;font-size:0.75rem;font-weight:800;">
                        RESMI
                    </div>
                </div>

                <!-- RM Big -->
                <div style="margin-bottom:16px;">
                    <div style="font-size:0.68rem;opacity:0.8;text-transform:uppercase;">NOMOR REKAM MEDIS</div>
                    <div id="cardNoRm" style="font-size:1.75rem;font-weight:900;font-family:monospace;letter-spacing:0.04em;">
                        RM-0000
                    </div>
                </div>

                <!-- Info Grid -->
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:0.78rem;background:rgba(0,0,0,0.15);padding:10px 14px;border-radius:10px;backdrop-filter:blur(4px);margin-bottom:14px;">
                    <div>
                        <div style="opacity:0.75;font-size:0.66rem;text-transform:uppercase;">NAMA LENGKAP</div>
                        <div id="cardNama" style="font-weight:700;">-</div>
                    </div>
                    <div>
                        <div style="opacity:0.75;font-size:0.66rem;text-transform:uppercase;">NIK</div>
                        <div id="cardNik" style="font-weight:700;font-family:monospace;">-</div>
                    </div>
                    <div>
                        <div style="opacity:0.75;font-size:0.66rem;text-transform:uppercase;">GENDER / USIA</div>
                        <div id="cardGenderUmur" style="font-weight:700;">-</div>
                    </div>
                    <div>
                        <div style="opacity:0.75;font-size:0.66rem;text-transform:uppercase;">DOMISILI</div>
                        <div id="cardAlamat" style="font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">-</div>
                    </div>
                </div>

                <!-- Footer Card -->
                <div style="display:flex;align-items:center;justify-content:space-between;font-size:0.7rem;opacity:0.85;">
                    <div>Simpan kartu ini saat berkunjung berobat</div>
                    <div style="font-family:monospace;">AKTIF</div>
                </div>
            </div>
        </div>

        <div style="padding:16px 22px;background:#f8fafc;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">
            <button type="button" onclick="closePatientCard()" 
                style="background:#f1f5f9;color:#64748b;border:none;padding:9px 18px;border-radius:9px;font-size:0.84rem;font-weight:600;cursor:pointer;">
                Tutup
            </button>
            <button type="button" onclick="window.print()"
                style="background:linear-gradient(135deg, #16a34a, #15803d);color:#fff;border:none;padding:9px 20px;border-radius:9px;font-size:0.84rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;">
                <i class="bi bi-printer-fill"></i> Cetak Kartu
            </button>
        </div>
    </div>
</div>

<!-- ===== JAVASCRIPT LOGIC ===== -->
<script>
// 1. LIVE SEARCH & GENDER FILTER
let currentGenderFilter = 'all';

function applyGenderFilter(el, gender) {
    currentGenderFilter = gender;
    document.querySelectorAll('.filter-chip-pasien').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    filterPasienTable();
}

function clearSearchPasien() {
    const input = document.getElementById('searchInputPasien');
    input.value = '';
    filterPasienTable();
}

function filterPasienTable() {
    const input = document.getElementById('searchInputPasien');
    const query = input.value.trim().toLowerCase();
    const clearBtn = document.getElementById('clearSearchBtnPasien');
    if (clearBtn) clearBtn.style.display = query ? 'block' : 'none';

    const rows = document.querySelectorAll('.pasien-row');
    let visible = 0;

    rows.forEach(r => {
        const nama = r.getAttribute('data-nama') || '';
        const nik = r.getAttribute('data-nik') || '';
        const rm = r.getAttribute('data-rm') || '';
        const alamat = r.getAttribute('data-alamat') || '';
        const gender = r.getAttribute('data-gender') || '';

        const matchQuery = !query || nama.includes(query) || nik.includes(query) || rm.includes(query) || alamat.includes(query);
        const matchGender = (currentGenderFilter === 'all') || (gender === currentGenderFilter);

        if (matchQuery && matchGender) {
            r.style.display = '';
            visible++;
        } else {
            r.style.display = 'none';
        }
    });

    const badge = document.getElementById('tableCountBadge');
    if (badge) badge.innerText = visible + ' Pasien';
}

// 2. MODAL TAMBAH PASIEN
function openTambahPasienModal() {
    document.getElementById('modalPasien').classList.add('active');
}

function closePasienModal() {
    document.getElementById('modalPasien').classList.remove('active');
}

// 3. MODAL KARTU PASIEN DIGITAL
function showPatientCard(data) {
    if (!data) return;
    document.getElementById('cardNoRm').innerText = data.no_rm;
    document.getElementById('cardNama').innerText = data.nama;
    document.getElementById('cardNik').innerText = data.nik;
    document.getElementById('cardGenderUmur').innerText = data.gender + ' (' + data.umur + ' Th)';
    document.getElementById('cardAlamat').innerText = data.alamat;

    document.getElementById('modalPatientCard').classList.add('active');
}

function closePatientCard() {
    document.getElementById('modalPatientCard').classList.remove('active');
}

// 4. DOKTER DINAMIS DI FORM PASIEN
const dataDokterPasien = <?= json_encode($dokterPoliMap) ?>;

function updateDokterPasien(idPoli) {
    const wrap = document.getElementById('wrapDokterPasien');
    const sel = document.getElementById('selectDokterPasien');
    sel.innerHTML = '';

    if (!idPoli || idPoli == '0') {
        wrap.style.display = 'none';
        return;
    }

    const doks = dataDokterPasien[idPoli] || [];
    if (doks.length > 0) {
        wrap.style.display = 'block';
        const defOpt = document.createElement('option');
        defOpt.value = '0';
        defOpt.textContent = `-- Pilih Dokter (${doks.length} Tersedia) --`;
        defOpt.selected = true;
        sel.appendChild(defOpt);

        doks.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id_dokter;
            opt.textContent = d.nama_dokter + (d.jadwal ? ' (' + d.jadwal + ')' : '');
            sel.appendChild(opt);
        });
    } else {
        wrap.style.display = 'block';
        const opt = document.createElement('option');
        opt.value = '0';
        opt.textContent = '-- Belum ada dokter di poli ini --';
        sel.appendChild(opt);
    }
}

// Sanitasi tanggal lahir input
const tglAdmin = document.getElementById('admin_tanggal_lahir');
if (tglAdmin) {
    const sanitizeAdminDate = function() {
        if (!tglAdmin.value) return;
        const parts = tglAdmin.value.split('-');
        if (parts.length === 3 && parts[0].length > 4) {
            tglAdmin.value = `${parts[0].slice(-4)}-${parts[1]}-${parts[2]}`;
        }
    };
    tglAdmin.addEventListener('input', sanitizeAdminDate);
    tglAdmin.addEventListener('change', sanitizeAdminDate);
}

// Close modals on Escape or outside click
window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closePasienModal();
        closePatientCard();
    }
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            closePasienModal();
            closePatientCard();
        }
    });
});

// Auto-trigger pencarian jika ada nilai query pencarian di input
document.addEventListener('DOMContentLoaded', function() {
    const sInput = document.getElementById('searchInputPasien');
    if (sInput && sInput.value.trim() !== '') {
        filterPasienTable();
    }
});
</script>

<?php include '../includes/admin_footer.php'; ?>
