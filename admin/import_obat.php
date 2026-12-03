<?php
// ============================================================
// ADMIN TOOL: Import Obat Lengkap ke Database
// Akses: admin saja | URL: /admin/import_obat.php
// ============================================================
session_start();
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$result  = null;
$errors  = [];
$inserted = 0;

// Daftar obat yang perlu ditambahkan (INSERT IGNORE = skip jika sudah ada)
$obatBaru = [
    // Rehidrasi & Elektrolit
    ['Oralit Sachet',              'Lainnya',        'Sachet', 500,   800],
    ['Zinc 20mg',                  'Vitamin',         'Tablet', 300,  1500],
    // Antagonis H2 / PPI
    ['Ranitidin 150mg',            'Lainnya',         'Tablet', 200,  2000],
    ['Omeprazol 20mg',             'Lainnya',         'Kapsul', 150,  3500],
    // Antibiotik Tambahan
    ['Amoxicillin 250mg Sirup',    'Antibiotik',      'Botol',   50, 18000],
    ['Kotrimoksazol 480mg',        'Antibiotik',      'Tablet', 100,  1800],
    ['Doksisiklin 100mg',          'Antibiotik',      'Kapsul',  80,  2500],
    // Analgesik / NSAID
    ['Asam Mefenamat 500mg',       'Analgesik',       'Tablet', 200,  2200],
    ['Natrium Diklofenak 50mg',    'Analgesik',       'Tablet', 150,  2800],
    // Antihistamin
    ['Loratadin 10mg',             'Lainnya',         'Tablet', 200,  1800],
    ['Deksametason 0.5mg',         'Lainnya',         'Tablet', 150,  1500],
    ['CTM Klorfeniramin 4mg',      'Lainnya',         'Tablet', 300,  1200],
    // Antihipertensi
    ['Captopril 25mg',             'Antihipertensi',  'Tablet', 200,  2000],
    ['Nifedipin 10mg',             'Antihipertensi',  'Tablet', 150,  2500],
    ['Bisoprolol 5mg',             'Antihipertensi',  'Tablet', 100,  5500],
    // Antidiabetes
    ['Glibenklamid 5mg',           'Antidiabetes',    'Tablet', 200,  1500],
    ['Glimepirid 2mg',             'Antidiabetes',    'Tablet', 100,  4500],
    // Antivertigo
    ['Dimenhidrinat 50mg',         'Lainnya',         'Tablet', 150,  2000],
    // Ekspektoran / Batuk
    ['Bromhexin 8mg',              'Lainnya',         'Tablet', 200,  1800],
    ['Dextromethorphan 15mg',      'Lainnya',         'Tablet', 200,  1500],
    ['Gliseril Guaiakolat 100mg',  'Lainnya',         'Tablet', 250,  1200],
    // Antiemetik
    ['Metoklopramid 10mg',         'Lainnya',         'Tablet', 150,  1800],
    ['Domperidon 10mg',            'Lainnya',         'Tablet', 120,  2500],
    // Antispasmodik
    ['Hiosin-N-Butilbromida 10mg', 'Lainnya',         'Tablet', 150,  3000],
    // Antijamur
    ['Ketokonazol 200mg',          'Lainnya',         'Tablet', 100,  5000],
    ['Mikonazol Krim 2%',          'Lainnya',         'Tube',    50, 12000],
    // Vitamin & Suplemen
    ['Vitamin B Kompleks',         'Vitamin',         'Tablet', 400,  1500],
    ['Vitamin B12 500mcg',         'Vitamin',         'Tablet', 200,  3000],
    ['Asam Folat 0.4mg',           'Vitamin',         'Tablet', 300,  1200],
    ['Vitamin D3 1000IU',          'Vitamin',         'Tablet', 200,  4500],
    ['Kalsium Karbonat 500mg',     'Vitamin',         'Tablet', 200,  2500],
    ['Zat Besi SF 300mg',          'Vitamin',         'Tablet', 250,  1800],
    // Mata
    ['Kloramfenikol Tetes Mata',   'Lainnya',         'Botol',   60,  8000],
    // Topikal
    ['Hidrokortison Krim 1%',      'Lainnya',         'Tube',    80, 10000],
    ['Betametason Krim 0.1%',      'Lainnya',         'Tube',    60, 12000],
    // Laksatif
    ['Bisakodil 5mg',              'Lainnya',         'Tablet', 150,  1500],
    // Antidiare
    ['Loperamid 2mg',              'Lainnya',         'Kapsul', 150,  2000],
    ['Attapulgit 630mg',           'Lainnya',         'Tablet', 200,  1200],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import') {
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            INSERT INTO obat (nama_obat, kategori, satuan, stok, harga)
            SELECT ?, ?, ?, ?, ?
            WHERE NOT EXISTS (
                SELECT 1 FROM obat WHERE nama_obat = ?
            )
        ");
        foreach ($obatBaru as $ob) {
            $stmt->execute([$ob[0], $ob[1], $ob[2], $ob[3], $ob[4], $ob[0]]);
            if ($stmt->rowCount() > 0) $inserted++;
        }
        $pdo->commit();
        $result = 'success';
    } catch (Exception $e) {
        $pdo->rollBack();
        $errors[] = $e->getMessage();
        $result = 'error';
    }
}

// Ambil data obat saat ini
$stmtAll = $pdo->query("SELECT id_obat, nama_obat, kategori, satuan, stok FROM obat ORDER BY nama_obat ASC");
$allObat = $stmtAll->fetchAll();
$totalObat = count($allObat);

include '../includes/admin_header.php';
?>

<div style="max-width:900px; margin:0 auto;">
    <div style="display:flex; align-items:center; gap:14px; margin-bottom:28px;">
        <div style="width:52px;height:52px;border-radius:16px;background:linear-gradient(135deg,#059669,#047857);color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.5rem;box-shadow:0 4px 14px rgba(5,150,105,0.3);">
            <i class="bi bi-capsule-pill"></i>
        </div>
        <div>
            <h1 style="font-size:1.4rem;font-weight:900;color:#0f172a;margin:0;">Import Data Obat Lengkap</h1>
            <p style="font-size:0.82rem;color:#64748b;margin:4px 0 0;">Tambahkan obat-obat standar Formularium Nasional ke database apotek</p>
        </div>
    </div>

    <?php if ($result === 'success'): ?>
    <div style="background:#f0fdf4;border:1.5px solid #a7f3d0;border-radius:14px;padding:16px 20px;margin-bottom:20px;display:flex;align-items:center;gap:12px;">
        <i class="bi bi-check-circle-fill" style="color:#059669;font-size:1.4rem;"></i>
        <div>
            <div style="font-weight:800;color:#065f46;font-size:0.9rem;">Import Berhasil!</div>
            <div style="font-size:0.8rem;color:#059669;margin-top:2px;">
                <?= $inserted ?> obat baru berhasil ditambahkan ke database apotek.
                <?= ($inserted === 0) ? 'Semua obat sudah ada sebelumnya.' : '' ?>
            </div>
        </div>
    </div>
    <?php elseif ($result === 'error'): ?>
    <div style="background:#fef2f2;border:1.5px solid #fecaca;border-radius:14px;padding:16px 20px;margin-bottom:20px;">
        <div style="font-weight:800;color:#991b1b;">Gagal Import:</div>
        <?php foreach ($errors as $e): ?>
        <div style="font-size:0.8rem;color:#dc2626;"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Kartu Info -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px;">
        <div style="background:#fff;border-radius:16px;padding:20px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
            <div style="font-size:0.68rem;font-weight:800;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;">Obat di Database Saat Ini</div>
            <div style="font-size:2.2rem;font-weight:900;color:#0f172a;margin-top:4px;"><?= $totalObat ?></div>
            <div style="font-size:0.76rem;color:#64748b;">jenis obat terdaftar</div>
        </div>
        <div style="background:#fff;border-radius:16px;padding:20px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(0,0,0,0.04);">
            <div style="font-size:0.68rem;font-weight:800;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;">Obat Siap Diimport</div>
            <div style="font-size:2.2rem;font-weight:900;color:#059669;margin-top:4px;"><?= count($obatBaru) ?></div>
            <div style="font-size:0.76rem;color:#64748b;">obat baru dari Formularium Nasional</div>
        </div>
    </div>

    <!-- Preview Obat yang Akan Diimport -->
    <div style="background:#fff;border-radius:16px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(0,0,0,0.04);overflow:hidden;margin-bottom:20px;">
        <div style="padding:16px 20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:0.76rem;font-weight:800;color:#334155;text-transform:uppercase;letter-spacing:0.05em;">
            <i class="bi bi-list-ul" style="color:#059669;"></i> Daftar Obat yang Akan Diimport (<?= count($obatBaru) ?> item)
        </div>
        <div style="max-height:300px;overflow-y:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
                <thead>
                    <tr style="background:#f1f5f9;position:sticky;top:0;">
                        <th style="padding:8px 16px;text-align:left;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Nama Obat</th>
                        <th style="padding:8px 16px;text-align:left;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Kategori</th>
                        <th style="padding:8px 16px;text-align:center;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Satuan</th>
                        <th style="padding:8px 16px;text-align:center;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Stok Awal</th>
                        <th style="padding:8px 16px;text-align:right;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $existingNames = array_column($allObat, 'nama_obat');
                    foreach ($obatBaru as $ob):
                        $exists = in_array($ob[0], $existingNames);
                    ?>
                    <tr style="border-bottom:1px solid #f1f5f9;<?= $exists ? 'opacity:0.5;' : '' ?>">
                        <td style="padding:9px 16px;font-weight:700;color:#1e293b;"><?= htmlspecialchars($ob[0]) ?></td>
                        <td style="padding:9px 16px;color:#64748b;"><?= htmlspecialchars($ob[1]) ?></td>
                        <td style="padding:9px 16px;text-align:center;color:#64748b;"><?= htmlspecialchars($ob[2]) ?></td>
                        <td style="padding:9px 16px;text-align:center;color:#059669;font-weight:700;"><?= $ob[3] ?></td>
                        <td style="padding:9px 16px;text-align:right;">
                            <?php if ($exists): ?>
                            <span style="font-size:0.68rem;background:#f0fdf4;color:#059669;padding:2px 8px;border-radius:6px;font-weight:800;border:1px solid #a7f3d0;">Sudah Ada</span>
                            <?php else: ?>
                            <span style="font-size:0.68rem;background:#eff6ff;color:#2563eb;padding:2px 8px;border-radius:6px;font-weight:800;border:1px solid #bfdbfe;">Akan Ditambah</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tombol Import -->
    <form method="POST">
        <input type="hidden" name="action" value="import">
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
            <button type="submit"
                    onclick="return confirm('Tambahkan <?= count($obatBaru) ?> obat ke database apotek? Obat yang sudah ada akan dilewati.')"
                    style="display:inline-flex;align-items:center;gap:8px;padding:12px 28px;border-radius:14px;background:linear-gradient(135deg,#059669,#047857);color:#fff;border:none;font-size:0.88rem;font-weight:800;cursor:pointer;box-shadow:0 4px 14px rgba(5,150,105,0.3);font-family:inherit;">
                <i class="bi bi-database-add"></i>
                Import Obat ke Database Apotek
            </button>
            <a href="obat.php" style="display:inline-flex;align-items:center;gap:6px;padding:11px 20px;border-radius:12px;background:#f1f5f9;color:#334155;border:1px solid #e2e8f0;font-size:0.84rem;font-weight:700;text-decoration:none;">
                <i class="bi bi-box-seam"></i> Kelola Stok Obat
            </a>
            <a href="index.php" style="display:inline-flex;align-items:center;gap:6px;padding:11px 20px;border-radius:12px;background:#f1f5f9;color:#334155;border:1px solid #e2e8f0;font-size:0.84rem;font-weight:700;text-decoration:none;">
                <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
            </a>
        </div>
    </form>

    <!-- Database Obat Saat Ini -->
    <div style="background:#fff;border-radius:16px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(0,0,0,0.04);overflow:hidden;margin-top:28px;">
        <div style="padding:16px 20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:0.76rem;font-weight:800;color:#334155;text-transform:uppercase;letter-spacing:0.05em;">
            <i class="bi bi-database" style="color:#2563eb;"></i> Database Obat Saat Ini (<?= $totalObat ?> jenis)
        </div>
        <div style="max-height:400px;overflow-y:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
                <thead>
                    <tr style="background:#f1f5f9;position:sticky;top:0;">
                        <th style="padding:8px 16px;text-align:left;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">#</th>
                        <th style="padding:8px 16px;text-align:left;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Nama Obat</th>
                        <th style="padding:8px 16px;text-align:left;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Kategori</th>
                        <th style="padding:8px 16px;text-align:center;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Satuan</th>
                        <th style="padding:8px 16px;text-align:center;font-weight:800;color:#475569;font-size:0.68rem;text-transform:uppercase;">Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allObat as $i => $ob): ?>
                    <tr style="border-bottom:1px solid #f8fafc;">
                        <td style="padding:8px 16px;color:#94a3b8;font-size:0.72rem;"><?= $i + 1 ?></td>
                        <td style="padding:8px 16px;font-weight:700;color:#1e293b;"><?= htmlspecialchars($ob['nama_obat']) ?></td>
                        <td style="padding:8px 16px;color:#64748b;"><?= htmlspecialchars($ob['kategori']) ?></td>
                        <td style="padding:8px 16px;text-align:center;color:#64748b;"><?= htmlspecialchars($ob['satuan']) ?></td>
                        <td style="padding:8px 16px;text-align:center;">
                            <span style="font-weight:700;color:<?= $ob['stok'] > 10 ? '#059669' : ($ob['stok'] > 0 ? '#d97706' : '#dc2626') ?>;">
                                <?= $ob['stok'] ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../includes/admin_footer.php'; ?>

