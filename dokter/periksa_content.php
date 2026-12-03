<?php
require_once '../config/koneksi.php';

// Ambil Data Pasien
$stmtP = $pdo->prepare("SELECT * FROM pasien WHERE id_pasien = ?");
$stmtP->execute([$id_pasien]);
$pasien = $stmtP->fetch();

$tgl    = !empty($pasien['tanggal_lahir']) ? $pasien['tanggal_lahir'] : date('Y-m-d');
$umur   = date_diff(date_create($tgl), date_create('today'))->y;

// Ambil daftar obat untuk dropdown (termasuk yang stok habis untuk ditampilkan disabled)
$daftarObat = $pdo->query("SELECT id_obat, kode_obat, nama_obat, satuan, stok FROM obat ORDER BY nama_obat ASC")->fetchAll();

// ===== PROSES SIMPAN REKAM MEDIS =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keluhan    = trim($_POST['keluhan']);
    $diagnosis  = trim($_POST['diagnosis']);
    $resep_txt  = trim($_POST['resep']);
    $mode_resep = $_POST['mode_resep'] ?? 'dengan_resep';
    $obat_ids   = $_POST['obat_id']   ?? [];
    $jumlahs    = $_POST['jumlah']    ?? [];
    $dosis_arr  = $_POST['aturan_pakai'] ?? $_POST['dosis'] ?? [];
    $jenis_arr  = $_POST['jenis_resep'] ?? [];

    try {
        $pdo->beginTransaction();

        // 1. Simpan Rekam Medis utama
        $stmtRm = $pdo->prepare("INSERT INTO rekam_medis (id_pasien, id_dokter, keluhan, diagnosis, resep) VALUES (?,?,?,?,?)");
        $stmtRm->execute([$id_pasien, $id_dokter, $keluhan, $diagnosis, $resep_txt]);
        $id_rm = $pdo->lastInsertId();

        $validObats = [];
        if ($mode_resep === 'dengan_resep' && !empty($obat_ids)) {
            foreach ($obat_ids as $idx => $id_obat) {
                if (!empty($id_obat) && isset($jumlahs[$idx]) && (int)$jumlahs[$idx] > 0) {
                    $aturan = trim($dosis_arr[$idx] ?? '');
                    $jenis  = $jenis_arr[$idx] ?? 'non_racikan';
                    if (!in_array($jenis, ['non_racikan', 'racikan'])) {
                        $jenis = (stripos($aturan, 'puyer') !== false || stripos($aturan, 'racik') !== false) ? 'racikan' : 'non_racikan';
                    }
                    $validObats[] = [
                        'id_obat'     => (int)$id_obat,
                        'jumlah'      => (int)$jumlahs[$idx],
                        'aturan'      => $aturan,
                        'jenis_resep' => $jenis
                    ];
                }
            }
        }

        // 2. Simpan Header Resep & Detail Resep
        if (!empty($validObats)) {
            $stmtResep = $pdo->prepare("
                INSERT INTO resep (id_antrean, id_kunjungan, id_rm, id_pasien, id_dokter, tanggal_resep, status_resep)
                VALUES (?, ?, ?, ?, ?, NOW(), 'menunggu')
            ");
            $stmtResep->execute([$id_antrean, $id_antrean, $id_rm, $id_pasien, $id_dokter]);
            $id_resep = $pdo->lastInsertId();

            $stmtDr = $pdo->prepare("INSERT INTO detail_resep (id_resep, id_rm, id_obat, jumlah, aturan_pakai, dosis, jenis_resep, status) VALUES (?,?,?,?,?,?,?,'Menunggu')");
            foreach ($validObats as $item) {
                $stmtDr->execute([$id_resep, $id_rm, $item['id_obat'], $item['jumlah'], $item['aturan'], $item['aturan'], $item['jenis_resep']]);
            }

            // 3. Update status antrean → Menunggu Obat
            $pdo->prepare("UPDATE antrean SET status='Menunggu Obat' WHERE id_antrean=?")->execute([$id_antrean]);
            $msg = 'Rekam Medis & E-Resep berhasil diterbitkan! Pasien dialihkan ke antrean Apotek (Menunggu Obat).';
        } else {
            // Tanpa resep -> Status antrean langsung Selesai
            $pdo->prepare("UPDATE antrean SET status='Selesai' WHERE id_antrean=?")->execute([$id_antrean]);
            $msg = 'Rekam Medis berhasil disimpan (Tanpa Resep). Pelayanan pasien Selesai.';
        }

        $pdo->commit();
        echo "<script>alert('{$msg}'); window.location='index.php';</script>";
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Gagal menyimpan: " . $e->getMessage();
    }
}
?>

<div class="mb-6">
    <a href="index.php" class="inline-flex items-center gap-2 text-sm text-slate-500 hover:text-slate-800 transition-colors mb-4">
        <i class="bi bi-arrow-left"></i> Kembali ke Daftar Antrean
    </a>
    <h2 class="text-xl font-bold text-slate-800">Tindakan Pemeriksaan Medis</h2>
</div>

<?php if (isset($error)): ?>
<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-700 text-sm border border-red-100"><?= $error ?></div>
<?php endif; ?>

<form method="POST">
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

    <!-- PROFIL PASIEN -->
    <div class="xl:col-span-1 space-y-5">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <h3 class="font-bold text-slate-800 border-b border-slate-100 pb-3 mb-4">
                <i class="bi bi-person-lines-fill text-sky-500 mr-2"></i>Informasi Pasien
            </h3>
            <div class="space-y-3">
                <div>
                    <p class="text-xs text-slate-400 uppercase tracking-wide">No. Rekam Medis</p>
                    <p class="font-bold text-slate-700 text-sm">RM-<?= str_pad($pasien['id_pasien'], 4, '0', STR_PAD_LEFT) ?></p>
                </div>
                <div>
                    <p class="text-xs text-slate-400 uppercase tracking-wide">Nama Pasien</p>
                    <p class="font-bold text-slate-700 text-sm"><?= htmlspecialchars($pasien['nama']) ?></p>
                </div>
                <div>
                    <p class="text-xs text-slate-400 uppercase tracking-wide">Umur / Gender</p>
                    <p class="font-bold text-slate-700 text-sm"><?= $umur ?> Tahun / <?= $pasien['jenis_kelamin']==='L' ? 'Laki-laki' : 'Perempuan' ?></p>
                </div>
                <div>
                    <p class="text-xs text-slate-400 uppercase tracking-wide">NIK</p>
                    <p class="font-mono text-slate-600 text-sm"><?= htmlspecialchars($pasien['nik']) ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- FORM EMR -->
    <div class="xl:col-span-2 space-y-5">

        <!-- Anamnesa & Diagnosis -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <h3 class="font-bold text-slate-800 border-b border-slate-100 pb-3 mb-4">
                <i class="bi bi-clipboard2-pulse text-green-500 mr-2"></i>Form Rekam Medis (EMR)
            </h3>
            <div class="space-y-4">
                <div>
                    <label class="text-xs font-semibold text-slate-500 uppercase tracking-wide block mb-1.5">Keluhan Utama (Anamnesa)</label>
                    <textarea name="keluhan" rows="3" required
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-sky-400 transition-all resize-none"
                        placeholder="Catat keluhan pasien di sini..."></textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 uppercase tracking-wide block mb-1.5">Hasil Diagnosis</label>
                    <textarea name="diagnosis" rows="3" required
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-sky-400 transition-all resize-none"
                        placeholder="Diagnosis dari hasil pemeriksaan..."></textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-slate-500 uppercase tracking-wide block mb-1.5">Catatan Resep / Tindakan (Teks Bebas)</label>
                    <textarea name="resep" rows="2"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-sky-400 transition-all resize-none"
                        placeholder="Instruksi / catatan tambahan..."></textarea>
                </div>
            </div>
        </div>

        <!-- Pilih Resep Obat -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <h3 class="font-bold text-slate-800">
                    <i class="bi bi-capsule text-amber-500 mr-2"></i>E-Resep &amp; Tindakan Obat
                </h3>
                <button type="button" id="btnTambahObatContent" onclick="tambahBaris()"
                    class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg bg-sky-50 text-sky-700 hover:bg-sky-100 transition-colors">
                    <i class="bi bi-plus-lg"></i> Tambah Obat
                </button>
            </div>

            <!-- OPSI PILIHAN RESEP -->
            <div class="mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-4 flex-wrap text-xs font-bold">
                <label class="flex items-center gap-2 cursor-pointer text-emerald-800">
                    <input type="radio" name="mode_resep" value="dengan_resep" checked onchange="toggleContentResep(this.value)" class="text-emerald-600 focus:ring-emerald-500">
                    <span><i class="bi bi-prescription2"></i> Berikan E-Resep Obat (Pasien ke Apotek)</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer text-slate-600">
                    <input type="radio" name="mode_resep" value="tanpa_resep" onchange="toggleContentResep(this.value)" class="text-slate-600 focus:ring-slate-500">
                    <span><i class="bi bi-check2-circle"></i> Tanpa Resep (Pelayanan Selesai)</span>
                </label>
            </div>

            <div id="contentObatSection">
                <div id="obat-container" class="space-y-3">
                    <!-- Baris Obat 1 (default) -->
                    <div class="obat-baris grid grid-cols-12 gap-2 items-center">
                        <div class="col-span-4">
                            <select name="obat_id[]" onchange="onContentObatChange(this)" class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none">
                                <option value="">-- Pilih Obat --</option>
                                <?php foreach ($daftarObat as $ob): ?>
                                <option value="<?= $ob['id_obat'] ?>" data-stok="<?= $ob['stok'] ?>" <?= $ob['stok'] <= 0 ? 'disabled style="color:#94a3b8;"' : '' ?>>
                                    <?= htmlspecialchars($ob['nama_obat']) ?> (Stok: <?= $ob['stok'] ?> <?= htmlspecialchars($ob['satuan']) ?>) <?= $ob['stok'] <= 0 ? '- Habis' : '' ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <select name="jenis_resep[]" class="w-full px-2 py-2 rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-sky-400 focus:outline-none">
                                <option value="non_racikan">📦 Obat Jadi</option>
                                <option value="racikan">🧪 Racikan / Puyer</option>
                            </select>
                        </div>
                        <div class="col-span-1">
                            <input type="number" name="jumlah[]" min="1" placeholder="Jml" value="1" oninput="validateContentStok(this)" onchange="validateContentStok(this)"
                                class="w-full px-2 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none text-center font-bold">
                        </div>
                        <div class="col-span-4">
                            <input type="text" name="aturan_pakai[]" placeholder="Aturan pakai (mis: 3x1 sesudah makan)"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none">
                        </div>
                        <div class="col-span-1 text-center">
                            <button type="button" onclick="this.closest('.obat-baris').remove()" class="text-red-400 hover:text-red-600 text-lg leading-none" title="Hapus obat">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-3">* Obat yang dipilih akan otomatis masuk ke antrean Apoteker dan status pasien berubah menjadi <strong>Menunggu Obat</strong>.</p>
            </div>
        </div>

        <!-- Tombol Simpan -->
        <button type="submit" id="btnSubmitContent"
            onclick="return confirm('Apakah diagnosis dan resep sudah benar? Data tidak dapat diubah setelah disimpan.')"
            class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3.5 rounded-xl transition-colors flex items-center justify-center gap-2 text-sm shadow-md">
            <i class="bi bi-send-check-fill"></i> Simpan Rekam Medis &amp; Terbitkan E-Resep
        </button>
    </div>

</div>
</form>

<script>
function toggleContentResep(mode) {
    const sec = document.getElementById('contentObatSection');
    const btnAdd = document.getElementById('btnTambahObatContent');
    const btnSubmit = document.getElementById('btnSubmitContent');
    if (mode === 'tanpa_resep') {
        if (sec) sec.style.display = 'none';
        if (btnAdd) btnAdd.style.display = 'none';
        if (btnSubmit) {
            btnSubmit.innerHTML = '<i class="bi bi-check-circle-fill"></i> Simpan Rekam Medis (Tanpa Resep & Antrean Selesai)';
            btnSubmit.className = 'w-full bg-slate-700 hover:bg-slate-800 text-white font-bold py-3.5 rounded-xl transition-colors flex items-center justify-center gap-2 text-sm shadow-md';
        }
    } else {
        if (sec) sec.style.display = 'block';
        if (btnAdd) btnAdd.style.display = 'inline-flex';
        if (btnSubmit) {
            btnSubmit.innerHTML = '<i class="bi bi-send-check-fill"></i> Simpan Rekam Medis & Terbitkan E-Resep';
            btnSubmit.className = 'w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3.5 rounded-xl transition-colors flex items-center justify-center gap-2 text-sm shadow-md';
        }
    }
}

function onContentObatChange(select) {
    const row = select.closest('.obat-baris');
    if (!row) return;
    const opt = select.selectedOptions[0];
    const stok = opt ? parseInt(opt.getAttribute('data-stok') || '0') : 0;
    const jmlInput = row.querySelector('input[name="jumlah[]"]');
    if (jmlInput) {
        jmlInput.max = stok;
        if (stok <= 0 && select.value !== '') {
            alert('Perhatian: Stok obat ini habis (0 unit). Silakan pilih obat lain.');
            select.value = '';
            jmlInput.value = 1;
        } else if (parseInt(jmlInput.value) > stok) {
            jmlInput.value = Math.max(1, stok);
        }
    }
}

function validateContentStok(input) {
    const row = input.closest('.obat-baris');
    if (!row) return;
    const sel = row.querySelector('select[name="obat_id[]"]');
    const opt = sel ? sel.selectedOptions[0] : null;
    const stok = opt ? parseInt(opt.getAttribute('data-stok') || '9999') : 9999;
    const val = parseInt(input.value) || 0;
    if (val < 1) input.value = 1;
    else if (val > stok) {
        alert(`Jumlah resep (${val}) melebihi stok yang tersedia (${stok}). Nilai disesuaikan.`);
        input.value = stok;
    }
}

// Template baris obat baru
function tambahBaris() {
    const options = `<?php
        $opts = '<option value="">-- Pilih Obat --<\/option>';
        foreach ($daftarObat as $ob) {
            $disabled = ($ob['stok'] <= 0) ? ' disabled style="color:#94a3b8;"' : '';
            $stokText = ($ob['stok'] <= 0) ? '- Habis' : '(Stok: ' . $ob['stok'] . ' ' . htmlspecialchars($ob['satuan'], ENT_QUOTES) . ')';
            $opts .= '<option value="'.$ob['id_obat'].'" data-stok="'.$ob['stok'].'"'.$disabled.'>'
                   . htmlspecialchars($ob['nama_obat'], ENT_QUOTES) . ' ' . $stokText . '<\/option>';
        }
        echo addslashes($opts);
    ?>`;

    const baris = document.createElement('div');
    baris.className = 'obat-baris grid grid-cols-12 gap-2 items-center';
    baris.innerHTML = `
        <div class="col-span-4"><select name="obat_id[]" onchange="onContentObatChange(this)" class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none">${options}</select></div>
        <div class="col-span-2">
            <select name="jenis_resep[]" class="w-full px-2 py-2 rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-sky-400 focus:outline-none">
                <option value="non_racikan">📦 Obat Jadi</option>
                <option value="racikan">🧪 Racikan / Puyer</option>
            </select>
        </div>
        <div class="col-span-1"><input type="number" name="jumlah[]" min="1" placeholder="Jml" value="1" oninput="validateContentStok(this)" onchange="validateContentStok(this)" class="w-full px-2 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none text-center font-bold"></div>
        <div class="col-span-4"><input type="text" name="aturan_pakai[]" placeholder="Aturan pakai (mis: 3x1 sesudah makan)" class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:ring-2 focus:ring-sky-400 focus:outline-none"></div>
        <div class="col-span-1 text-center"><button type="button" onclick="this.closest('.obat-baris').remove()" class="text-red-400 hover:text-red-600 text-lg leading-none" title="Hapus baris"><i class="bi bi-trash3"></i></button></div>
    `;
    document.getElementById('obat-container').appendChild(baris);
}
</script>
