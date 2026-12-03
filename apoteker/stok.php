<?php
require_once '../config/koneksi.php';
include '../includes/apoteker_header.php';

$msg = '';

// ACTION: RESTOCK, UPDATE STOK, ATAU TAMBAH OBAT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        // 1. Tambah Stok Masuk (Restock Cepat)
        if ($_POST['action'] === 'restock') {
            $id_obat = (int)$_POST['id_obat'];
            $tambah  = (int)$_POST['jumlah_masuk'];
            if ($tambah > 0) {
                $stmt = $pdo->prepare("UPDATE obat SET stok = stok + ? WHERE id_obat = ?");
                $stmt->execute([$tambah, $id_obat]);
                $msg = ['type' => 'success', 'text' => "Berhasil menambahkan {$tambah} unit stok obat!"];
            } else {
                $msg = ['type' => 'error', 'text' => "Jumlah restock harus lebih dari 0."];
            }
        }
        // 2. Koreksi/Edit Obat
        elseif ($_POST['action'] === 'edit_obat') {
            $id_obat   = (int)$_POST['id_obat'];
            $kode_obat = trim($_POST['kode_obat'] ?? '');
            $nama_obat = trim($_POST['nama_obat']);
            $kategori  = trim($_POST['kategori']);
            $satuan    = trim($_POST['satuan']);
            $stok      = (int)$_POST['stok'];
            $harga     = (float)$_POST['harga'];

            $stmt = $pdo->prepare("UPDATE obat SET kode_obat=?, nama_obat=?, kategori=?, satuan=?, stok=?, harga=? WHERE id_obat=?");
            $stmt->execute([$kode_obat ?: null, $nama_obat, $kategori, $satuan, $stok, $harga, $id_obat]);
            $msg = ['type' => 'success', 'text' => "Data obat '{$nama_obat}' berhasil diperbarui!"];
        }
        // 3. Tambah Obat Baru
        elseif ($_POST['action'] === 'tambah_obat') {
            $kode_obat = trim($_POST['kode_obat'] ?? '');
            $nama_obat = trim($_POST['nama_obat']);
            $kategori  = trim($_POST['kategori']);
            $satuan    = trim($_POST['satuan']);
            $stok      = (int)$_POST['stok'];
            $harga     = (float)$_POST['harga'];

            if ($nama_obat !== '') {
                if (empty($kode_obat)) {
                    $maxId = (int)$pdo->query("SELECT MAX(id_obat) FROM obat")->fetchColumn() + 1;
                    $kode_obat = 'OBT-' . str_pad($maxId, 3, '0', STR_PAD_LEFT);
                }
                $stmt = $pdo->prepare("INSERT INTO obat (kode_obat, nama_obat, kategori, satuan, stok, harga) VALUES (?,?,?,?,?,?)");
                $stmt->execute([$kode_obat, $nama_obat, $kategori, $satuan, $stok, $harga]);
                $msg = ['type' => 'success', 'text' => "Obat baru '{$nama_obat}' ({$kode_obat}) berhasil ditambahkan ke inventaris!"];
            } else {
                $msg = ['type' => 'error', 'text' => "Nama obat tidak boleh kosong!"];
            }
        }
        // 4. Hapus Obat
        elseif ($_POST['action'] === 'hapus_obat') {
            $id_obat = (int)$_POST['id_obat'];
            // Cek apakah obat digunakan dalam resep yang masih aktif
            $stmtCek = $pdo->prepare("
                SELECT COUNT(*) FROM detail_resep dr 
                LEFT JOIN resep r ON dr.id_resep = r.id_resep 
                WHERE dr.id_obat = ? AND (r.status_resep IN ('menunggu', 'diproses', 'siap_diambil') OR dr.status IN ('Menunggu', 'Diproses'))
            ");
            $stmtCek->execute([$id_obat]);
            if ($stmtCek->fetchColumn() > 0) {
                $msg = ['type' => 'error', 'text' => "Obat tidak dapat dihapus karena masih terdaftar dalam antrean resep aktif yang belum selesai."];
            } else {
                $pdo->prepare("DELETE FROM obat WHERE id_obat = ?")->execute([$id_obat]);
                $msg = ['type' => 'success', 'text' => "Data obat berhasil dihapus dari inventaris farmasi."];
            }
        }
    }
}

// PARAMETER FILTER & PENCARIAN
$search   = isset($_GET['search']) ? trim($_GET['search']) : '';
$kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$statusStok = isset($_GET['status_stok']) ? trim($_GET['status_stok']) : '';

// QUERY DATA
$whereClause = ["1=1"];
$params = [];

if ($search !== '') {
    $whereClause[] = "(kode_obat LIKE ? OR nama_obat LIKE ? OR satuan LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($kategori !== '') {
    $whereClause[] = "kategori = ?";
    $params[] = $kategori;
}

if ($statusStok === 'habis') {
    $whereClause[] = "stok = 0";
} elseif ($statusStok === 'kritis') {
    $whereClause[] = "stok > 0 AND stok <= 20";
} elseif ($statusStok === 'aman') {
    $whereClause[] = "stok > 20";
}

$sqlWhere = implode(" AND ", $whereClause);
$stmt = $pdo->prepare("SELECT * FROM obat WHERE $sqlWhere ORDER BY (stok <= 20) DESC, nama_obat ASC");
$stmt->execute($params);
$obats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// STATISTIK KESELURUHAN INVENTARIS
$allObats = $pdo->query("SELECT * FROM obat")->fetchAll(PDO::FETCH_ASSOC);
$totalJenisObat = count($allObats);
$totalUnitStok  = 0;
$totalKritis    = 0;
$totalHabis     = 0;
$totalNilaiAset = 0;

foreach ($allObats as $o) {
    $totalUnitStok += (int)$o['stok'];
    $totalNilaiAset += ((int)$o['stok'] * (float)$o['harga']);
    if ((int)$o['stok'] === 0) {
        $totalHabis++;
    } elseif ((int)$o['stok'] <= 20) {
        $totalKritis++;
    }
}

$kategoriList = ['Antibiotik', 'Analgesik', 'Vitamin', 'Antihipertensi', 'Antidiabetes', 'Lainnya'];
?>

<!-- HEADER & JUDUL (PRESTISIUS FOREST GREEN & GOLD SESUAI ADMIN) -->
<div class="stok-header-card hero-forest-banner">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6 relative z-10">
        <div class="max-w-3xl">
            <div class="hero-badge-tag">
                <i class="bi bi-boxes" style="color:#df9f1a;"></i>
                <span>INVENTARIS FARMASI &bull; MANAJEMEN STOK OBAT TERPADU</span>
            </div>
            <h1 class="hero-title-text text-2xl md:text-3xl font-black tracking-tight leading-tight">
                Cek &amp; Kelola Stok Obat
            </h1>
            <p class="hero-desc-text text-xs md:text-sm text-emerald-100/90 mt-2 leading-relaxed">
                Pantau ketersediaan obat secara real-time, lakukan restock barang masuk, dan kelola katalog formularium obat apotek secara terintegrasi.
            </p>
        </div>
        <div class="flex items-center gap-3 flex-shrink-0">
            <button onclick="openTambahObatModal()" class="btn-gold-action">
                <i class="bi bi-plus-circle-fill"></i> Tambah Obat Baru
            </button>
            <a href="stok.php" class="btn-outline-glass">
                <i class="bi bi-arrow-clockwise" style="color:#df9f1a;"></i> Refresh
            </a>
        </div>
    </div>
</div>

<!-- NOTIFIKASI PESAN -->
<?php if ($msg): ?>
<div class="mb-6 p-4 rounded-2xl <?= $msg['type'] === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200' ?> flex items-center justify-between">
    <div class="flex items-center gap-3">
        <i class="bi <?= $msg['type'] === 'success' ? 'bi-check-circle-fill text-green-600' : 'bi-exclamation-triangle-fill text-red-600' ?> text-xl"></i>
        <span class="text-sm font-medium"><?= htmlspecialchars($msg['text']) ?></span>
    </div>
    <button onclick="this.parentElement.remove()" class="text-slate-400 hover:text-slate-600 text-lg">&times;</button>
</div>
<?php endif; ?>

<!-- ALERT STOK KRITIS / HABIS -->
<?php if ($totalKritis > 0 || $totalHabis > 0): ?>
<div class="mb-6 bg-gradient-to-r from-amber-500/10 via-amber-50 to-orange-50 border border-amber-200 rounded-2xl p-4 flex items-center justify-between flex-wrap gap-3">
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center text-lg flex-shrink-0">
            <i class="bi bi-exclamation-triangle"></i>
        </div>
        <div>
            <h4 class="text-sm font-bold text-amber-900">Peringatan Ketersediaan Obat!</h4>
            <p class="text-xs text-amber-700">
                Terdapat <strong><?= $totalHabis ?> obat kosong</strong> dan <strong><?= $totalKritis ?> obat stok menipis (&le; 20 unit)</strong>. Segera lakukan restock untuk mencegah kekosongan resep.
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="stok.php?status_stok=kritis" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white text-xs font-bold hover:bg-amber-700 transition-all">
            Lihat Stok Menipis
        </a>
        <?php if ($totalHabis > 0): ?>
        <a href="stok.php?status_stok=habis" class="px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-bold hover:bg-red-700 transition-all">
            Lihat Obat Kosong
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- STATISTIK KARTU (OVER VIEW) -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card bg-white rounded-2xl p-4 shadow-sm border border-slate-200 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center justify-center text-xl flex-shrink-0">
            <i class="bi bi-boxes"></i>
        </div>
        <div>
            <p class="text-slate-400 text-xs font-bold uppercase tracking-wider">Katalog Obat</p>
            <h3 class="text-2xl font-black text-slate-800"><?= number_format($totalJenisObat, 0, ',', '.') ?></h3>
            <p class="text-xs text-emerald-700 font-semibold">Jenis Terdaftar</p>
        </div>
    </div>

    <div class="stat-card bg-white rounded-2xl p-4 shadow-sm border border-slate-200 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-sky-50 text-sky-700 border border-sky-200 flex items-center justify-center text-xl flex-shrink-0">
            <i class="bi bi-capsule-pill"></i>
        </div>
        <div>
            <p class="text-slate-400 text-xs font-bold uppercase tracking-wider">Total Fisik Obat</p>
            <h3 class="text-2xl font-black text-slate-800"><?= number_format($totalUnitStok, 0, ',', '.') ?></h3>
            <p class="text-xs text-sky-700 font-semibold">Unit / Tablet / Botol</p>
        </div>
    </div>

    <div class="stat-card bg-white rounded-2xl p-4 shadow-sm border border-slate-200 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl <?= ($totalKritis + $totalHabis > 0) ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' ?> flex items-center justify-center text-xl flex-shrink-0">
            <i class="bi bi-shield-exclamation"></i>
        </div>
        <div>
            <p class="text-slate-400 text-xs font-bold uppercase tracking-wider">Perlu Restock</p>
            <h3 class="text-2xl font-black <?= ($totalKritis + $totalHabis > 0) ? 'text-amber-700' : 'text-emerald-700' ?>">
                <?= $totalKritis + $totalHabis ?>
            </h3>
            <p class="text-xs text-slate-500 font-medium"><?= $totalHabis ?> Kosong &bull; <?= $totalKritis ?> Kritis</p>
        </div>
    </div>

    <div class="stat-card bg-white rounded-2xl p-4 shadow-sm border border-slate-200 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 flex items-center justify-center text-xl flex-shrink-0">
            <i class="bi bi-wallet2"></i>
        </div>
        <div>
            <p class="text-slate-400 text-xs font-bold uppercase tracking-wider">Nilai Aset Farmasi</p>
            <h3 class="text-xl font-black text-slate-800">Rp <?= number_format($totalNilaiAset, 0, ',', '.') ?></h3>
            <p class="text-xs text-indigo-700 font-semibold">Estimasi Valuasi Stok</p>
        </div>
    </div>
</div>

<!-- FILTER & PENCARIAN -->
<div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 mb-6">
    <form method="GET" action="" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <!-- Pencarian -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 uppercase mb-1.5">Cari Nama Obat / Satuan</label>
                <div class="relative">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                           placeholder="Ketik nama obat (misal: Paracetamol)..." 
                           class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 focus:bg-white transition-all">
                </div>
            </div>

            <!-- Kategori -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 uppercase mb-1.5">Kategori Obat</label>
                <select name="kategori" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 focus:bg-white transition-all">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $kat): ?>
                        <option value="<?= $kat ?>" <?= $kategori === $kat ? 'selected' : '' ?>><?= $kat ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Stok -->
            <div>
                <label class="block text-xs font-semibold text-slate-600 uppercase mb-1.5">Status Ketersediaan</label>
                <select name="status_stok" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 focus:bg-white transition-all">
                    <option value="">Semua Kondisi Stok</option>
                    <option value="aman" <?= $statusStok === 'aman' ? 'selected' : '' ?>>Stok Aman (&gt; 20 Unit)</option>
                    <option value="kritis" <?= $statusStok === 'kritis' ? 'selected' : '' ?>>Stok Kritis / Menipis (&le; 20 Unit)</option>
                    <option value="habis" <?= $statusStok === 'habis' ? 'selected' : '' ?>>Stok Kosong / Habis (0 Unit)</option>
                </select>
            </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-slate-100 flex-wrap gap-2">
            <div class="flex items-center gap-2 text-xs">
                <span class="text-slate-400 font-medium">Filter Kategori Cepat:</span>
                <a href="stok.php" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 hover:bg-green-50 hover:text-green-700 font-medium transition-all">Semua</a>
                <a href="stok.php?kategori=Antibiotik" class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 font-medium transition-all">Antibiotik</a>
                <a href="stok.php?kategori=Analgesik" class="px-2.5 py-1 rounded-lg bg-orange-50 text-orange-700 hover:bg-orange-100 font-medium transition-all">Analgesik</a>
                <a href="stok.php?kategori=Vitamin" class="px-2.5 py-1 rounded-lg bg-green-50 text-green-700 hover:bg-green-100 font-medium transition-all">Vitamin</a>
            </div>

            <div class="flex items-center gap-2">
                <a href="stok.php" class="px-4 py-2 rounded-xl text-slate-500 hover:text-slate-700 text-xs font-semibold transition-all">Reset</a>
                <button type="submit" class="px-5 py-2 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-bold shadow-sm transition-all inline-flex items-center gap-1.5">
                    <i class="bi bi-filter"></i> Saring Data
                </button>
            </div>
        </div>
    </form>
</div>

<!-- TABEL KATALOG & STOK OBAT -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
        <h3 class="font-bold text-slate-800 text-base flex items-center gap-2">
            <i class="bi bi-table text-green-600"></i> Daftar Stok Obat Farmasi (<?= count($obats) ?> Item)
        </h3>
        <span class="text-xs text-slate-400">Diperbarui: <?= date('d M Y, H:i') ?> WITA</span>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100 text-slate-400 text-xs uppercase tracking-wider">
                    <th class="py-3.5 px-4">Kode</th>
                    <th class="py-3.5 px-6">Nama Obat & Sediaan</th>
                    <th class="py-3.5 px-4">Kategori</th>
                    <th class="py-3.5 px-4">Satuan</th>
                    <th class="py-3.5 px-4 text-center">Status & Jumlah Stok</th>
                    <th class="py-3.5 px-4 text-right">Harga Satuan</th>
                    <th class="py-3.5 px-6 text-center">Tindakan Apoteker</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($obats)): ?>
                <tr>
                    <td colspan="7" class="text-center py-12 text-slate-400">
                        <i class="bi bi-inbox text-4xl block mb-2 text-slate-300"></i>
                        Tidak ditemukan data obat yang cocok dengan kriteria pencarian.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($obats as $o): 
                        $badgeColor = [
                            'Antibiotik'     => 'bg-red-100 text-red-700',
                            'Analgesik'      => 'bg-orange-100 text-orange-700',
                            'Vitamin'        => 'bg-green-100 text-green-700',
                            'Antihipertensi' => 'bg-blue-100 text-blue-700',
                            'Antidiabetes'   => 'bg-purple-100 text-purple-700',
                            'Lainnya'        => 'bg-slate-100 text-slate-600',
                        ][$o['kategori']] ?? 'bg-slate-100 text-slate-600';

                        $stokNum = (int)$o['stok'];
                    ?>
                    <tr class="hover:bg-slate-50/70 transition-colors <?= $stokNum <= 0 ? 'bg-red-50/30' : ($stokNum <= 20 ? 'bg-amber-50/20' : '') ?>">
                        <td class="py-3.5 px-4">
                            <span class="inline-block px-2 py-0.5 rounded font-mono font-bold text-xs bg-emerald-50 text-emerald-800 border border-emerald-200">
                                <?= htmlspecialchars($o['kode_obat'] ?: 'OBT-'.$o['id_obat']) ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-6">
                            <div class="font-bold text-slate-800 text-sm"><?= htmlspecialchars($o['nama_obat']) ?></div>
                            <span class="text-[11px] text-slate-400 font-mono">ID: #<?= str_pad($o['id_obat'], 4, '0', STR_PAD_LEFT) ?></span>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badgeColor ?>">
                                <?= htmlspecialchars($o['kategori']) ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-4 text-slate-600 font-medium text-xs">
                            <?= htmlspecialchars($o['satuan']) ?>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <?php if ($stokNum <= 0): ?>
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700">
                                    <i class="bi bi-x-circle-fill"></i> Habis (0)
                                </span>
                            <?php elseif ($stokNum <= 20): ?>
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                                    <i class="bi bi-exclamation-triangle-fill"></i> <?= $stokNum ?> (Menipis)
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-800">
                                    <i class="bi bi-check-circle-fill"></i> <?= $stokNum ?> (Tersedia)
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3.5 px-4 text-right font-medium text-slate-700 text-xs">
                            Rp <?= number_format($o['harga'], 0, ',', '.') ?>
                        </td>
                        <td class="py-3.5 px-6 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <!-- Tombol Restock Cepat -->
                                <button type="button" 
                                        onclick="openRestockModal(<?= $o['id_obat'] ?>, '<?= htmlspecialchars(addslashes($o['nama_obat'])) ?>', <?= $stokNum ?>, '<?= htmlspecialchars(addslashes($o['satuan'])) ?>')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-green-50 text-green-700 hover:bg-green-100 text-xs font-bold transition-all shadow-xs" title="Tambah Stok Masuk">
                                    <i class="bi bi-plus-lg"></i> Restock
                                </button>
                                <!-- Tombol Edit Detail Obat -->
                                <button type="button" 
                                        onclick="openEditModal(<?= htmlspecialchars(json_encode($o)) ?>)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 text-xs font-semibold transition-all" title="Edit Data Obat">
                                    <i class="bi bi-pencil"></i> Edit
                                </button>
                                <!-- Tombol Hapus Obat -->
                                <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin ingin menghapus obat <?= htmlspecialchars(addslashes($o['nama_obat'])) ?>? Tindakan ini tidak dapat dibatalkan.')" style="display:inline;">
                                    <input type="hidden" name="action" value="hapus_obat">
                                    <input type="hidden" name="id_obat" value="<?= $o['id_obat'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 text-xs font-semibold transition-all" title="Hapus Obat">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL RESTOCK CEPAT -->
<div id="restockModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <div class="bg-gradient-to-r from-green-600 to-green-700 text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="bi bi-plus-circle text-lg"></i>
                <h3 class="font-bold text-base">Restock Obat Masuk</h3>
            </div>
            <button onclick="closeRestockModal()" class="text-white/80 hover:text-white text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="restock">
            <input type="hidden" name="id_obat" id="restockIdObat">
            <div class="p-6 space-y-4">
                <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                    <p class="text-xs text-slate-400 uppercase font-semibold">Nama Obat</p>
                    <p class="font-bold text-slate-800 text-base" id="restockNamaObat">-</p>
                    <p class="text-xs text-slate-500 mt-1">Stok saat ini: <strong id="restockStokSaatIni" class="text-slate-800">0</strong> <span id="restockSatuan">Tablet</span></p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Jumlah Tambahan Stok Masuk</label>
                    <input type="number" name="jumlah_masuk" id="restockJumlahInput" min="1" required placeholder="Contoh: 100"
                           class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 font-bold">
                    <p class="text-[11px] text-slate-400 mt-1">Stok baru akan otomatis ditambahkan ke saldo stok saat ini.</p>
                </div>
                <!-- Shortcut Tombol Angka Cepat -->
                <div class="flex items-center gap-2">
                    <span class="text-xs text-slate-400">Tambah Cepat:</span>
                    <button type="button" onclick="setRestock(50)" class="px-2.5 py-1 rounded bg-slate-100 hover:bg-green-50 hover:text-green-700 text-xs font-semibold">+50</button>
                    <button type="button" onclick="setRestock(100)" class="px-2.5 py-1 rounded bg-slate-100 hover:bg-green-50 hover:text-green-700 text-xs font-semibold">+100</button>
                    <button type="button" onclick="setRestock(200)" class="px-2.5 py-1 rounded bg-slate-100 hover:bg-green-50 hover:text-green-700 text-xs font-semibold">+200</button>
                    <button type="button" onclick="setRestock(500)" class="px-2.5 py-1 rounded bg-slate-100 hover:bg-green-50 hover:text-green-700 text-xs font-semibold">+500</button>
                </div>
            </div>
            <div class="bg-slate-50 px-6 py-3 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" onclick="closeRestockModal()" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200 text-xs font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-bold shadow-sm">
                    Konfirmasi Restock
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL TAMBAH OBAT BARU -->
<div id="tambahObatModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <div class="bg-gradient-to-r from-green-600 to-green-700 text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="bi bi-capsule text-lg"></i>
                <h3 class="font-bold text-base">Tambah Obat Baru ke Katalog</h3>
            </div>
            <button onclick="closeTambahObatModal()" class="text-white/80 hover:text-white text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="tambah_obat">
            <div class="p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4">
                    <div class="col-span-1">
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Kode Obat</label>
                        <input type="text" name="kode_obat" placeholder="Otomatis"
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 font-mono">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Nama Obat &amp; Dosis</label>
                        <input type="text" name="nama_obat" required placeholder="Contoh: Amoxicillin 500mg"
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Kategori Obat</label>
                        <select name="kategori" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                            <?php foreach ($kategoriList as $k): ?>
                                <option value="<?= $k ?>"><?= $k ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Bentuk / Satuan</label>
                        <input type="text" name="satuan" required placeholder="Tablet, Kapsul, Botol, Ampul" value="Tablet"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Jumlah Stok Awal</label>
                        <input type="number" name="stok" min="0" required value="100"
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Harga Satuan (Rp)</label>
                        <input type="number" name="harga" min="0" required value="2000"
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 font-bold">
                    </div>
                </div>
            </div>
            <div class="bg-slate-50 px-6 py-3 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" onclick="closeTambahObatModal()" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200 text-xs font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-bold shadow-sm">
                    Simpan Obat Baru
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT OBAT -->
<div id="editObatModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <div class="bg-slate-800 text-white px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="bi bi-pencil-square text-lg"></i>
                <h3 class="font-bold text-base">Edit Data Obat</h3>
            </div>
            <button onclick="closeEditModal()" class="text-white/80 hover:text-white text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="edit_obat">
            <input type="hidden" name="id_obat" id="editIdObat">
            <div class="p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4">
                    <div class="col-span-1">
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Kode Obat</label>
                        <input type="text" name="kode_obat" id="editKodeObat" placeholder="OBT-001"
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500 font-mono">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Nama Obat &amp; Dosis</label>
                        <input type="text" name="nama_obat" id="editNamaObat" required
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Kategori Obat</label>
                        <select name="kategori" id="editKategori" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500">
                            <?php foreach ($kategoriList as $k): ?>
                                <option value="<?= $k ?>"><?= $k ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Satuan</label>
                        <input type="text" name="satuan" id="editSatuan" required
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Koreksi Stok Fisik</label>
                        <input type="number" name="stok" id="editStok" min="0" required
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500 font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase mb-1.5">Harga Satuan (Rp)</label>
                        <input type="number" name="harga" id="editHarga" min="0" required
                               class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500 font-bold">
                    </div>
                </div>
            </div>
            <div class="bg-slate-50 px-6 py-3 border-t border-slate-200 flex items-center justify-end gap-2">
                <button type="button" onclick="closeEditModal()" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200 text-xs font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold shadow-sm">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Restock Modal
function openRestockModal(id, nama, stok, satuan) {
    document.getElementById('restockIdObat').value = id;
    document.getElementById('restockNamaObat').innerText = nama;
    document.getElementById('restockStokSaatIni').innerText = stok;
    document.getElementById('restockSatuan').innerText = satuan;
    document.getElementById('restockJumlahInput').value = '';
    document.getElementById('restockModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('restockJumlahInput').focus(), 100);
}
function closeRestockModal() {
    document.getElementById('restockModal').classList.add('hidden');
}
function setRestock(qty) {
    document.getElementById('restockJumlahInput').value = qty;
}

// Tambah Obat Modal
function openTambahObatModal() {
    document.getElementById('tambahObatModal').classList.remove('hidden');
}
function closeTambahObatModal() {
    document.getElementById('tambahObatModal').classList.add('hidden');
}

// Edit Obat Modal
function openEditModal(obat) {
    document.getElementById('editIdObat').value = obat.id_obat;
    document.getElementById('editKodeObat').value = obat.kode_obat || '';
    document.getElementById('editNamaObat').value = obat.nama_obat;
    document.getElementById('editKategori').value = obat.kategori;
    document.getElementById('editSatuan').value = obat.satuan;
    document.getElementById('editStok').value = obat.stok;
    document.getElementById('editHarga').value = obat.harga;
    document.getElementById('editObatModal').classList.remove('hidden');
}
function closeEditModal() {
    document.getElementById('editObatModal').classList.add('hidden');
}
</script>

<?php include '../includes/apoteker_footer.php'; ?>
