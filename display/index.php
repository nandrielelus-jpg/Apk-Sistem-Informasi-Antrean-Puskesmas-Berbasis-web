<?php
/**
 * Display Antrean TV — Puskesmas Makassar
 * Desain: 100% Identik dengan Foto Referensi TV Antrean Rumah Sakit / Puskesmas
 * Header Putih Bersih + Aksen Garis Arsitektural Hijau + Split Video & Tabel Antrean (Poli | Nomor LED | Loket) + Shelf Bawah + Ticker Marquee & Jam
 */
require_once __DIR__ . '/../config/koneksi.php';

function getPoliPrefix($n){
    $n=strtolower($n??'');
    if(strpos($n,'gigi')!==false) return 'B';
    if(strpos($n,'kia')!==false||strpos($n,'ibu')!==false||strpos($n,'anak')!==false) return 'C';
    if(strpos($n,'mata')!==false) return 'D';
    if(strpos($n,'tht')!==false||strpos($n,'telinga')!==false) return 'E';
    if(strpos($n,'bedah')!==false) return 'F';
    if(strpos($n,'lansia')!==false) return 'L';
    return 'A';
}

function getPoliRuang($n){
    $n=strtolower($n??'');
    if(strpos($n,'gigi')!==false) return '201';
    if(strpos($n,'kia')!==false||strpos($n,'ibu')!==false||strpos($n,'anak')!==false) return '102';
    if(strpos($n,'mata')!==false) return '202';
    if(strpos($n,'tht')!==false) return '203';
    if(strpos($n,'bedah')!==false) return '301';
    if(strpos($n,'lansia')!==false) return '103';
    return '101';
}

function getPoliLoket($n){
    $n=strtolower($n??'');
    if(strpos($n,'umum')!==false) return '1';
    if(strpos($n,'gigi')!==false) return '2';
    if(strpos($n,'kia')!==false||strpos($n,'ibu')!==false||strpos($n,'anak')!==false) return '3';
    if(strpos($n,'mata')!==false) return '4';
    if(strpos($n,'tht')!==false) return '5';
    if(strpos($n,'lansia')!==false) return '6';
    return '1';
}

function getPoliDisplayName($name) {
    $n = strtolower($name ?? '');
    if (strpos($n, 'umum') !== false) {
        return "RAWAT JALAN<br>UMUM/BPJS";
    }
    if (strpos($n, 'gigi') !== false) {
        return "POLI GIGI";
    }
    if (strpos($n, 'kia') !== false) {
        return "POLI KIA<br>(IBU & ANAK)";
    }
    return htmlspecialchars(strtoupper($name));
}

function formatCode($no, $poli, $id_poli = 0){ 
    if (is_string($no) && preg_match('/^[A-Za-z]\d+/', trim($no))) {
        return strtoupper(trim($no));
    }
    $pref = 'A';
    if ((int)$id_poli === 1) $pref = 'A';
    elseif ((int)$id_poli === 2) $pref = 'B';
    elseif ((int)$id_poli === 3) $pref = 'C';
    elseif ((int)$id_poli === 4) $pref = 'D';
    elseif ((int)$id_poli === 5) $pref = 'E';
    else $pref = getPoliPrefix($poli);

    $digits = preg_replace('/\D/', '', (string)$no) ?: '1';
    return $pref . str_pad($digits, 3, '0', STR_PAD_LEFT); 
}

function getYoutubeVideoId($url) {
    $url = trim($url ?? '');
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $url)) return $url;
    $pattern = '%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?|live|shorts)/|.*[?&]v=)|youtu\.be/)([^"&?/\s]{11})%i';
    if (preg_match($pattern, $url, $match)) {
        return $match[1];
    }
    return 'jfKfPfyJRdk'; // Fallback video relaksasi alam
}

// Baca konfigurasi video YouTube dari config/video_settings.json
$defaultVideoUrl = 'https://www.youtube.com/watch?v=jfKfPfyJRdk';
$videoSettingsFile = __DIR__ . '/../config/video_settings.json';
$currentVideoUrl = $defaultVideoUrl;
if (file_exists($videoSettingsFile)) {
    $cfgVideo = json_decode(file_get_contents($videoSettingsFile), true);
    if (!empty($cfgVideo['youtube_url'])) {
        $currentVideoUrl = $cfgVideo['youtube_url'];
    }
}
$currentVideoId = getYoutubeVideoId($currentVideoUrl);

// Ambil semua data poli dari database
$semuaPoli = $pdo->query("SELECT id_poli, nama_poli FROM poli ORDER BY id_poli ASC")->fetchAll();

$dataPerPoli = [];
foreach($semuaPoli as $p){
    $id=$p['id_poli']; $nm=$p['nama_poli'];
    $stS=$pdo->prepare("SELECT a.id_antrean,a.no_antrean,a.call_time,ps.nama AS nama_pasien,
        COALESCE(d.nama_dokter,'Dokter Piket') AS nama_dokter
        FROM antrean a JOIN pasien ps ON a.id_pasien=ps.id_pasien
        LEFT JOIN dokter d ON a.id_dokter=d.id_dokter
        WHERE a.id_poli=? AND a.tanggal=CURDATE() AND a.status='Diperiksa'
        ORDER BY COALESCE(a.call_time, a.created_at) DESC, a.id_antrean DESC LIMIT 1");
    $stS->execute([$id]); $sedang=$stS->fetch();

    $sedangStatus = $sedang ? 'Diperiksa' : 'Kosong';
    $sisa=(int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE id_poli=$id AND tanggal=CURDATE() AND status='Menunggu'")->fetchColumn();
    $total=(int)$pdo->query("SELECT COUNT(*) FROM antrean WHERE id_poli=$id AND tanggal=CURDATE()")->fetchColumn();

    $dataPerPoli[]=[ 
        'id'=>$id,
        'nama'=>$nm,
        'display_nama'=>getPoliDisplayName($nm),
        'prefix'=>getPoliPrefix($nm),
        'ruang'=>getPoliRuang($nm),
        'loket'=>getPoliLoket($nm),
        'sedang'=>$sedang,
        'sisa'=>$sisa,
        'total'=>$total,
        'status'=>$sedangStatus 
    ];
}

// Data antrean paling baru dipanggil
$aktif = $pdo->query("SELECT a.id_antrean,a.no_antrean,pol.id_poli,pol.nama_poli,
    ps.nama AS nama_pasien, COALESCE(d.nama_dokter,'Dokter Piket') AS nama_dokter,
    a.status, a.call_time
    FROM antrean a JOIN pasien ps ON a.id_pasien=ps.id_pasien
    JOIN poli pol ON a.id_poli=pol.id_poli LEFT JOIN dokter d ON a.id_dokter=d.id_dokter
    WHERE a.tanggal=CURDATE() AND a.status='Diperiksa'
    ORDER BY COALESCE(a.call_time, a.created_at) DESC, a.id_antrean DESC LIMIT 1")->fetch();

$aktifStatus = $aktif['status'] ?? '';
$aktifId     = $aktif ? $aktif['id_antrean'] : 0;
$aktifKode   = $aktif ? formatCode($aktif['no_antrean'], $aktif['nama_poli'], (int)$aktif['id_poli']) : '---';
$aktifPoli   = $aktif ? strtoupper($aktif['nama_poli']) : 'POLIKLINIK';

// Format Tanggal Indonesia Sesuai Display (e.g. JUMAT 21-4-2017)
$hariIndo = ['MINGGU','SENIN','SELASA','RABU','KAMIS','JUMAT','SABTU'];
$tglDisplay = $hariIndo[date('w')] . ' ' . date('d-m-Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Antrean TV — Puskesmas Makassar</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800;900&family=Chakra+Petch:wght@700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{
    width:100%;height:100%;overflow:hidden;
    font-family:'Plus Jakarta Sans',system-ui,sans-serif;
    background:#9dc79c;
    color:#0f172a;
    -webkit-font-smoothing:antialiased;
}

/* ════════════ LAYOUT SCREEN UTAMA ════════════ */
.tv-screen{
    width:100vw;height:100vh;
    display:flex;flex-direction:column;
    background:linear-gradient(180deg, #b0d8af 0%, #9bc499 60%, #91bc8f 100%);
    position:relative;
    overflow:hidden;
}

/* ════════════ 1. HEADER (PERSIS FOTO REFERENSI) ════════════ */
.tv-header-wrapper{
    background:#ffffff;
    padding:10px 24px 8px;
    box-shadow:0 3px 10px rgba(0,0,0,0.1);
    position:relative;
    flex-shrink:0;
    z-index:20;
}
.header-content{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:18px;
    max-width:960px;
    margin:0 auto;
    position:relative;
}
.header-emblem-box{
    width:58px;height:58px;
    display:flex;align-items:center;justify-content:center;
    flex-shrink:0;
}
.header-emblem-box img{
    width:100%;height:100%;object-fit:contain;
}
.header-text-block{
    text-align:center;
    display:flex;flex-direction:column;align-items:center;
}
.instansi-name{
    font-family:Georgia, 'Times New Roman', serif;
    font-size:2.05rem;
    font-weight:900;
    color:#0c3e1b;
    letter-spacing:0.04em;
    text-transform:uppercase;
    line-height:1.15;
}
.instansi-address{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:0.82rem;
    font-weight:700;
    color:#125225;
    letter-spacing:0.08em;
    text-transform:uppercase;
    margin-top:2px;
    display:flex;align-items:center;gap:12px;
}
.instansi-address .ornament{
    font-weight:900;
    color:#34a853;
}

/* Tombol Kontrol Tersembunyi Rapi di Sudut */
.ctrl-toolbar{
    position:absolute;right:18px;top:50%;transform:translateY(-50%);
    display:flex;align-items:center;gap:6px;
}
.ctrl-mini-btn{
    background:rgba(18,82,37,0.06);
    border:1px solid rgba(18,82,37,0.22);
    color:#125225;
    font-size:0.72rem;
    font-weight:800;
    padding:5px 10px;
    border-radius:6px;
    cursor:pointer;
    display:inline-flex;align-items:center;gap:5px;
    transition:all 0.2s;
}
.ctrl-mini-btn:hover{
    background:#125225;
    color:#ffffff;
}

/* ════════════ AKSEN GARIS ARSITEKTURAL HIJAU ════════════ */
.graphic-accent-bar{
    height:14px;
    width:100%;
    position:relative;
    flex-shrink:0;
    background:transparent;
}
.graphic-accent-svg{
    width:100%;height:14px;display:block;
}

/* ════════════ 2. MAIN SECTION (SPLIT VIDEO KIRI & TABEL ANTREAN KANAN) ════════════ */
.main-stage{
    flex:1;
    display:flex;
    gap:22px;
    padding:8px 32px 10px;
    overflow:hidden;
    align-items:stretch;
}

/* ── KIRI: VIDEO PLAYER EDUKASI ── */
.stage-video-box{
    flex:1.05;
    background:#000000;
    border:3px solid #0b491e;
    box-shadow:0 6px 18px rgba(0,0,0,0.15);
    overflow:hidden;
    position:relative;
    display:flex;align-items:center;justify-content:center;
}
.video-player{
    width:100%;height:100%;
    border:none;
    display:block;
    object-fit:cover;
}

/* ── KANAN: TABEL BARIS ANTREAN (PERSIS GAMBAR REFERENSI) ── */
.stage-queue-table{
    flex:1;
    display:flex;
    flex-direction:column;
    justify-content:space-between;
    gap:14px;
    min-height:0;
}

/* SETIAP BARIS POLI TERBAGI MENJADI 3 KOTAK */
.queue-row-card{
    flex:1;
    min-height:0;
    display:flex;
    align-items:stretch;
    border:3px solid #0b491e;
    box-shadow:0 4px 12px rgba(0,0,0,0.08);
    background:#ffffff;
    transition:all 0.22s ease;
}

/* Sorotan Aktif Saat Nomor di Baris Ini Dipanggil */
.queue-row-card.active-row{
    border-color:#facc15;
    box-shadow:0 0 24px rgba(250,204,21,0.7), 0 4px 16px rgba(0,0,0,0.25);
    transform:scale(1.018);
}

/* Kotak 1: Nama Poli */
.col-poli-name{
    width:30%;
    background:#ffffff;
    display:flex;
    align-items:center;
    justify-content:center;
    text-align:center;
    padding:6px 10px;
    border-right:3px solid #0b491e;
}
.queue-row-card.active-row .col-poli-name{
    border-right-color:#facc15;
}
.text-poli-label{
    font-size:1.15rem;
    font-weight:900;
    color:#0b491e;
    text-transform:uppercase;
    letter-spacing:0.04em;
    line-height:1.2;
}

/* Kotak 2: Layar Digital Hijau (LED Screen) */
.col-number-screen{
    flex:1;
    background:#178336; /* Warna Hijau Cerah Solid Khas Referensi */
    display:flex;
    align-items:center;
    justify-content:center;
    padding:4px 12px;
    position:relative;
}
.queue-row-card.active-row .col-number-screen{
    background:#147530;
}
.digital-ticket-num{
    font-family:'Chakra Petch',monospace;
    font-size:4.2rem;
    font-weight:900;
    color:#ffffff;
    letter-spacing:0.12em;
    line-height:1;
    text-shadow:0 0 14px rgba(255,255,255,0.45);
}

/* Kotak 3: Loket */
.col-loket-cell{
    width:20%;
    background:#ffffff;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    padding:4px 8px;
    border-left:3px solid #0b491e;
    text-align:center;
}
.queue-row-card.active-row .col-loket-cell{
    border-left-color:#facc15;
}
.loket-tiny-title{
    font-size:0.75rem;
    font-weight:900;
    color:#0b491e;
    text-transform:uppercase;
    letter-spacing:0.08em;
}
.loket-big-digit{
    font-family:'Chakra Petch',sans-serif;
    font-size:2.85rem;
    font-weight:900;
    color:#0f172a;
    line-height:1;
}

/* ════════════ 3. SHELF PUTIH DI BAWAH VIDEO & TABEL (PERSIS FOTO) ════════════ */
.stage-bottom-shelf{
    height:28px;
    width:94%;
    margin:0 auto;
    background:#ffffff;
    border:2.5px solid #0b491e;
    border-bottom:none;
    clip-path:polygon(4% 0%, 96% 0%, 100% 100%, 0% 100%);
    flex-shrink:0;
}

/* ════════════ 4. TICKER TEKS BERJALAN & JAM BAWAH (PERSIS REFERENSI) ════════════ */
.tv-bottom-bar{
    height:44px;
    background:#0b491e;
    border-top:2px solid #0e5c28;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:0 24px;
    color:#ffffff;
    flex-shrink:0;
    position:relative;
    z-index:20;
    box-shadow:0 -2px 10px rgba(0,0,0,0.18);
}
.date-left-cell{
    font-family:'Chakra Petch',sans-serif;
    font-size:0.86rem;
    font-weight:800;
    color:#ffffff;
    letter-spacing:0.04em;
    white-space:nowrap;
    padding-right:18px;
    border-right:1.5px solid rgba(255,255,255,0.25);
}
.marquee-center-cell{
    flex:1;
    overflow:hidden;
    padding:0 20px;
    font-size:0.84rem;
    font-weight:800;
    letter-spacing:0.05em;
    text-transform:uppercase;
    color:#ffffff;
}
.clock-right-cell{
    font-family:'Chakra Petch',monospace;
    font-size:1.35rem;
    font-weight:900;
    color:#ffffff;
    letter-spacing:0.04em;
    white-space:nowrap;
    padding-left:18px;
    border-left:1.5px solid rgba(255,255,255,0.25);
}

/* ════════════ 5. CALL OVERLAY (FLASH SAAT DIPANGGIL) ════════════ */
.call-flash{
    display:none;
    position:fixed;inset:0;z-index:9999;
    background:rgba(4,26,18,0.78);
    backdrop-filter:blur(6px);
    align-items:center;justify-content:center;
    opacity:0;
    transition:opacity 0.25s ease;
    cursor:pointer;
}
.call-flash.show{
    display:flex;
    opacity:1;
}
.call-box{
    position:relative;
    background:linear-gradient(145deg, #0b491e 0%, #063114 100%);
    border:4px solid #facc15;
    border-radius:24px;
    padding:34px 50px;
    text-align:center;
    box-shadow:0 0 60px rgba(250,204,21,0.4), 0 20px 50px rgba(0,0,0,0.5);
    animation:popIn 0.35s cubic-bezier(0.16,1,0.3,1);
    max-width:540px;width:90%;
    cursor:default;
}
.call-box-close{
    position:absolute;top:14px;right:16px;
    background:rgba(255,255,255,0.14);
    border:none;color:#ffffff;
    font-size:1.6rem;line-height:1;
    width:34px;height:34px;border-radius:50%;
    cursor:pointer;display:flex;align-items:center;justify-content:center;
    transition:all 0.2s;
}
.call-box-close:hover{
    background:#ef4444;color:#ffffff;
    transform:scale(1.1);
}
@keyframes popIn{from{transform:scale(0.7);opacity:0}to{transform:scale(1);opacity:1}}
.cb-top{
    font-size:0.85rem;font-weight:800;
    color:#a7f3d0;text-transform:uppercase;letter-spacing:0.12em;
    margin-bottom:6px;
}
.cb-poli{
    font-size:1.55rem;font-weight:900;
    color:#facc15;margin-bottom:6px;
    letter-spacing:0.02em;
}
.cb-label{
    font-size:0.78rem;font-weight:800;
    color:#d1fae5;margin-bottom:6px;
    letter-spacing:0.08em;
}
.cb-num{
    font-family:'Chakra Petch',monospace;
    font-size:5.8rem;font-weight:900;
    color:#ffffff;line-height:1;
    text-shadow:0 0 40px rgba(250,204,21,0.8);
}

/* ════════════ 6. MODAL GANTI VIDEO YOUTUBE ════════════ */
.video-modal-backdrop{
    display:none;
    position:fixed;inset:0;z-index:99999;
    background:rgba(4,26,18,0.78);
    backdrop-filter:blur(8px);
    align-items:center;justify-content:center;
}
.video-modal-backdrop.show{display:flex;}
.video-modal-box{
    background:#ffffff;
    border-radius:18px;
    border:3px solid #0b491e;
    box-shadow:0 20px 50px rgba(0,0,0,0.35);
    width:92%;max-width:520px;
    padding:24px 28px;
    animation:popIn 0.25s cubic-bezier(0.16,1,0.3,1);
    color:#0f172a;
}
.modal-header-line{
    display:flex;align-items:center;justify-content:space-between;
    margin-bottom:16px;
    padding-bottom:10px;
    border-bottom:2px solid #e2e8f0;
}
.modal-title{
    font-size:1.15rem;font-weight:900;color:#0b491e;
    display:flex;align-items:center;gap:8px;
}
.modal-close-btn{
    background:transparent;border:none;font-size:1.5rem;color:#64748b;
    cursor:pointer;padding:2px 8px;border-radius:6px;line-height:1;
}
.modal-close-btn:hover{background:#f1f5f9;color:#ef4444;}
.form-group-label{
    font-size:0.82rem;font-weight:800;color:#334155;margin-bottom:6px;
    display:block;
}
.input-yt-link{
    width:100%;padding:12px 14px;
    border:2px solid #cbd5e1;border-radius:10px;
    font-size:0.88rem;font-family:inherit;
    outline:none;transition:border-color 0.2s;
}
.input-yt-link:focus{border-color:#16a34a;box-shadow:0 0 0 3px rgba(22,163,74,0.15);}
.modal-hint{
    font-size:0.74rem;color:#64748b;margin-top:6px;line-height:1.4;
}
.modal-feedback{
    margin-top:8px;font-size:0.8rem;font-weight:700;min-height:20px;
}
.modal-actions{
    display:flex;align-items:center;justify-content:flex-end;gap:10px;
    margin-top:20px;
}
.btn-secondary{
    background:#f1f5f9;border:1px solid #cbd5e1;color:#475569;
    padding:9px 18px;border-radius:8px;font-weight:700;font-size:0.82rem;
    cursor:pointer;
}
.btn-primary-yt{
    background:#0b491e;border:none;color:#ffffff;
    padding:9px 20px;border-radius:8px;font-weight:800;font-size:0.84rem;
    cursor:pointer;display:flex;align-items:center;gap:6px;
    transition:background 0.2s;
}
.btn-primary-yt:hover{background:#16a34a;}
</style>
</head>
<body>

<!-- Prompt Pengaktifan Audio TV Otomatis (Browser Autoplay Requirement) -->
<div id="audioUnlockPrompt" onclick="unlockAudio()" style="position:fixed;top:10px;left:50%;transform:translateX(-50%);z-index:99999;background:#0b491e;color:#a7f3d0;border:1.5px solid #34d399;padding:7px 20px;border-radius:999px;font-size:0.84rem;font-weight:800;display:flex;align-items:center;gap:10px;box-shadow:0 6px 20px rgba(0,0,0,0.3);cursor:pointer;animation:pulse 2s infinite;">
    <i class="bi bi-volume-up-fill" style="color:#facc15;font-size:1.1rem;"></i>
    <span>Klik untuk mengaktifkan Suara Panggilan TV Otomatis</span>
</div>

<div class="tv-screen">

    <!-- ═══ 1. HEADER KHAS DISPLAY RUMAH SAKIT / PUSKESMAS ═══ -->
    <header class="tv-header-wrapper">
        <div class="header-content">
            <div class="header-emblem-box">
                <img src="../assets/img/logo_puskesmas.svg" alt="Logo Puskesmas" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/4/4b/Logo_Puskesmas.png'">
            </div>
            <div class="header-text-block">
                <h1 class="instansi-name">PUSKESMAS MAKASSAR</h1>
                <div class="instansi-address">

                </div>
            </div>
        </div>

        <!-- Tombol Kontrol Praktis di Pojok Kanan -->
        <div class="ctrl-toolbar">
            <button class="ctrl-mini-btn" id="btnTesSuara" onclick="tesSuaraDisplay()" title="Uji Suara">
                <i class="bi bi-volume-up-fill"></i> Tes
            </button>
            <button class="ctrl-mini-btn" id="btnAudio" onclick="toggleAudio()" title="Mute Suara">
                <i class="bi bi-volume-up-fill" id="icoAudio"></i>
                <span id="lblAudio">ON</span>
            </button>
            <button class="ctrl-mini-btn" onclick="toggleFS()" title="Layar Penuh">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
        </div>
    </header>

    <!-- ═══ AKSEN GARIS ARSITEKTURAL HIJAU ═══ -->
    <div class="graphic-accent-bar">
        <svg class="graphic-accent-svg" viewBox="0 0 1200 14" preserveAspectRatio="none">
            <path d="M 0,2 L 360,2 L 390,12 L 810,12 L 840,2 L 1200,2" fill="none" stroke="#0b491e" stroke-width="3" />
        </svg>
    </div>

    <!-- ═══ 2. MAIN STAGE (SPLIT VIDEO KIRI & TABEL ANTREAN KANAN) ═══ -->
    <main class="main-stage">

        <!-- SISI KIRI: VIDEO PLAYER YOUTUBE EDUKASI -->
        <section class="stage-video-box">
            <iframe id="ytVideoPlayer" class="video-player"
                    src="https://www.youtube.com/embed/<?= htmlspecialchars($currentVideoId) ?>?autoplay=1&mute=1&loop=1&playlist=<?= htmlspecialchars($currentVideoId) ?>&controls=0&modestbranding=1&rel=0&showinfo=0&iv_load_policy=3"
                    title="Video Edukasi Layar TV Puskesmas Makassar"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowfullscreen></iframe>
        </section>

        <!-- SISI KANAN: TABEL BARIS ANTREAN (PERSIS GAMBAR REFERENSI) -->
        <section class="stage-queue-table" id="queueRowsContainer">
            <?php foreach($dataPerPoli as $p): ?>
            <?php
                $sd=$p['sedang'];
                $kodeNumber = $sd ? formatCode($sd['no_antrean'], $p['nama'], (int)$p['id']) : '---';
                $isActive = $aktif && $aktif['id_poli'] == $p['id'] && $aktifStatus === 'Diperiksa';
            ?>
            <div class="queue-row-card <?= $isActive ? 'active-row' : '' ?>" id="prow-<?= $p['id'] ?>" data-poli-id="<?= $p['id'] ?>" data-poli-nama="<?= strtolower(htmlspecialchars($p['nama'])) ?>" data-display-nama="<?= strtolower(strip_tags($p['display_nama'])) ?>">
                <!-- Kotak 1: Nama Poliklinik -->
                <div class="col-poli-name">
                    <div class="text-poli-label"><?= $p['display_nama'] ?></div>
                </div>

                <!-- Kotak 2: Layar Digital Hijau (LED Screen) -->
                <div class="col-number-screen">
                    <div class="digital-ticket-num" id="code-<?= $p['id'] ?>">
                        <?= htmlspecialchars($kodeNumber) ?>
                    </div>
                </div>

                <!-- Kotak 3: Loket -->
                <div class="col-loket-cell">
                    <div class="loket-tiny-title">LOKET</div>
                    <div class="loket-big-digit" id="loket-<?= $p['id'] ?>">
                        <?= htmlspecialchars($p['loket']) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </section>

    </main>

    <!-- ═══ 3. SHELF PUTIH BAWAH (SESUAI FOTO) ═══ -->
    <div class="stage-bottom-shelf"></div>

    <!-- ═══ 4. TICKER TEKS BERJALAN & JAM BAWAH (PERSIS REFERENSI) ═══ -->
    <footer class="tv-bottom-bar">
        <!-- Tanggal Kiri -->
        <div class="date-left-cell" id="dispDate">
            <?= htmlspecialchars($tglDisplay) ?>
        </div>

        <!-- Marquee Berjalan -->
        <div class="marquee-center-cell">
            <marquee scrollamount="6" behavior="scroll" direction="left">
                SELAMAT DATANG DI PUSKESMAS MAKASSAR &bull;
                MELAYANI DENGAN SEPENUH HATI &bull;
                MOHON TERTIB DAN PERHATIKAN NOMOR PANGGILAN ANTREAN ANDA &bull;
                SIAPKAN KTP/KK DAN KARTU BPJS KESEHATAN SAAT NOMOR ANDA DIPANGGIL &bull;
                JAM LAYANAN: SENIN–JUMAT 08.00–14.00 | SABTU 08.00–11.00 WITA &bull;
                DILARANG MEROKOK DI SELURUH AREA PUSKESMAS &bull;
                TERIMA KASIH ATAS KUNJUNGAN DAN KEPERCAYAAN ANDA
            </marquee>
        </div>

        <!-- Jam Kanan -->
        <div class="clock-right-cell" id="cTime">
            <?= date('H:i') ?>
        </div>
    </footer>

</div>

<!-- ═══ 5. CALL OVERLAY (FLASH SAAT DIPANGGIL) ═══ -->
<div class="call-flash" id="callFlash" onclick="hideOverlay()" title="Klik layar untuk menutup popup panggilan">
    <div class="call-box" onclick="event.stopPropagation()">
        <button type="button" class="call-box-close" onclick="hideOverlay()" title="Tutup">&times;</button>
        <div class="cb-top"><i class="bi bi-megaphone-fill"></i> PANGGILAN ANTREAN</div>
        <div class="cb-poli" id="cbPoli"><?= htmlspecialchars($aktifPoli) ?></div>
        <div class="cb-label">NOMOR ANTRIAN</div>
        <div class="cb-num" id="cbNum"><?= htmlspecialchars($aktifKode) ?></div>
    </div>
</div>

<!-- ═══ 6. MODAL GANTI LINK VIDEO YOUTUBE ═══ -->
<div class="video-modal-backdrop" id="videoModalBackdrop" onclick="if(event.target===this)closeVideoModal()">
    <div class="video-modal-box">
        <div class="modal-header-line">
            <div class="modal-title">
                <i class="bi bi-youtube" style="color:#ef4444;font-size:1.35rem;"></i>
                <span>Ganti Video YouTube Layar TV</span>
            </div>
            <button class="modal-close-btn" onclick="closeVideoModal()">&times;</button>
        </div>
        <div>
            <label class="form-group-label" for="inputYoutubeUrl">Link Video YouTube:</label>
            <input type="text" id="inputYoutubeUrl" class="input-yt-link" 
                   placeholder="https://www.youtube.com/watch?v=... atau https://youtu.be/..."
                   value="<?= htmlspecialchars($currentVideoUrl) ?>">
            <div class="modal-hint">
                💡 Masukkan link video dari YouTube (mendukung semua format: link watch, link pendek youtu.be, shorts, atau embed). Video akan langsung diputar dan otomatis berulang (loop) di layar TV antrean.
            </div>
            <div class="modal-feedback" id="modalVideoMsg"></div>
        </div>
        <div class="modal-actions">
            <button class="btn-secondary" onclick="closeVideoModal()">Batal</button>
            <button class="btn-primary-yt" onclick="saveYoutubeVideo()">
                <i class="bi bi-check-circle-fill"></i> Simpan &amp; Terapkan
            </button>
        </div>
    </div>
</div>

<script>
// ════════ JAM DIGITAL REALTIME (HH:mm) ════════
(function tick(){
    const n = new Date();
    document.getElementById('cTime').textContent = pad(n.getHours()) + ':' + pad(n.getMinutes());
    setTimeout(tick, 1000);
})();
function pad(x){ return String(x).padStart(2,'0'); }

// ════════ FULLSCREEN & AUDIO KONTROL ════════
function toggleFS(){
    if(!document.fullscreenElement) document.documentElement.requestFullscreen().catch(()=>{});
    else document.exitFullscreen().catch(()=>{});
}

// ════════ 1. AUDIO ENGINE & UNLOCK SYSTEM ════════
let audioCtx = null;
function getAudioContext() {
    try {
        if (!audioCtx) {
            const AudioClass = window.AudioContext || window.webkitAudioContext;
            if (AudioClass) audioCtx = new AudioClass();
        }
        if (audioCtx && audioCtx.state === 'suspended') {
            audioCtx.resume().catch(()=>{});
        }
    } catch(e) {}
    return audioCtx;
}

let audioUnlocked = false;
function unlockAudio() {
    audioUnlocked = true;
    try {
        const ctx = getAudioContext();
        if (ctx && ctx.state === 'suspended') {
            ctx.resume().catch(()=>{});
        }
    } catch(e) {}

    if ('speechSynthesis' in window) {
        try {
            window.speechSynthesis.resume();
            const warm = new SpeechSynthesisUtterance('');
            warm.volume = 0.01;
            window.speechSynthesis.speak(warm);
        } catch(e) {}
    }

    const prompt = document.getElementById('audioUnlockPrompt');
    if (prompt) prompt.style.display = 'none';
}
document.addEventListener('click', unlockAudio, { passive: true });
document.addEventListener('keydown', unlockAudio, { passive: true });
document.addEventListener('touchstart', unlockAudio, { passive: true });

// ════════ 2. VOICES LOADING ════════
let availableVoices = [];
function loadVoices() {
    if ('speechSynthesis' in window) {
        const v = window.speechSynthesis.getVoices();
        if (v && v.length > 0) availableVoices = v;
    }
}
loadVoices();
if ('speechSynthesis' in window && window.speechSynthesis.onvoiceschanged !== undefined) {
    window.speechSynthesis.onvoiceschanged = loadVoices;
}

let audioOn = true;
function toggleAudio() {
    audioOn = !audioOn;
    const ico = document.getElementById('icoAudio');
    const lbl = document.getElementById('lblAudio');
    if (ico) ico.className = audioOn ? 'bi bi-volume-up-fill' : 'bi bi-volume-mute-fill';
    if (lbl) lbl.textContent = audioOn ? 'ON' : 'MUTE';
    if (!audioOn && 'speechSynthesis' in window) {
        window.speechSynthesis.cancel();
    }
}

// ════════ 3. NADA CHIME RUMAH SAKIT ════════
function playChime(onDone) {
    try {
        const ctx = getAudioContext();
        if (!ctx) {
            if (typeof onDone === 'function') onDone();
            return;
        }
        const notes = [[523.25, 0], [659.25, 0.18], [783.99, 0.36], [1046.5, 0.54]];
        const t0 = ctx.currentTime;
        notes.forEach(([f, d]) => {
            const o = ctx.createOscillator();
            const g = ctx.createGain();
            o.connect(g);
            g.connect(ctx.destination);
            o.type = 'sine';
            o.frequency.value = f;
            const t = t0 + d;
            g.gain.setValueAtTime(0, t);
            g.gain.linearRampToValueAtTime(0.3, t + 0.05);
            g.gain.exponentialRampToValueAtTime(0.0001, t + 0.45);
            o.start(t);
            o.stop(t + 0.45);
        });
        if (typeof onDone === 'function') {
            setTimeout(onDone, 750);
        }
    } catch(e) {
        if (typeof onDone === 'function') onDone();
    }
}

// ════════ 4. HELPER KODE & SUARA ════════
function fmtCode(no, poli, idPoli){
    if (!no && no !== 0) return '---';
    const clean = String(no).trim().replace(/[^a-zA-Z0-9]/g, '');
    
    // 1. Jika sudah mengandung format huruf lengkap (e.g. C001, B001, A001)
    const mLetter = clean.match(/^([a-zA-Z])(\d+)$/);
    if (mLetter) {
        return mLetter[1].toUpperCase() + mLetter[2].padStart(3, '0');
    }

    // 2. Jika angka murni, tentukan prefix huruf dari idPoli atau nama poli
    let pref = '';
    const pId = parseInt(idPoli, 10);
    if (pId === 1) pref = 'A';
    else if (pId === 2) pref = 'B';
    else if (pId === 3) pref = 'C';
    else if (pId === 4) pref = 'D';
    else if (pId === 5) pref = 'E';

    if (!pref) {
        const n = String(poli || '').toLowerCase();
        if (n.includes('kia') || n.includes('ibu') || n.includes('anak') || n.includes('kandungan') || n.includes('kebidanan')) pref = 'C';
        else if (n.includes('gigi')) pref = 'B';
        else if (n.includes('mata')) pref = 'D';
        else if (n.includes('tht') || n.includes('telinga')) pref = 'E';
        else if (n.includes('bedah')) pref = 'F';
        else if (n.includes('lansia')) pref = 'L';
        else pref = 'A';
    }

    const digits = clean.replace(/\D/g, '') || '1';
    return pref + String(digits).padStart(3, '0');
}

function spellKode(kode) {
    const clean = String(kode).replace(/[^a-zA-Z0-9]/g, '');
    const pref = (clean.charAt(0) || 'A').toUpperCase();
    const numPart = clean.slice(1) || '001';
    const nums = numPart.split('').map(d => {
        return ['kosong','satu','dua','tiga','empat','lima','enam','tujuh','delapan','sembilan'][+d] || d;
    }).join(' ');
    return `${pref}, ${nums}`;
}

// ════════ 5. PEMANGGIL SUARA WANITA (HANYA 1 KALI & CEPAT) ════════
window._activeUtterances = window._activeUtterances || [];
window._currentUtterance = null;
let isSpeakingNow = false;

function ucapPanggilan(kode, poli, skipChime = false) {
    if (!audioOn || !('speechSynthesis' in window)) return;

    unlockAudio();

    try {
        window.speechSynthesis.resume();
    } catch(e) {}

    const kodeEja = spellKode(kode);
    let kalimat = `Antrian nomor ${kodeEja}, silakan ke ${poli}.`;
    if (String(poli || '').toLowerCase().includes('apotek') || String(poli || '').toLowerCase().includes('farmasi')) {
        kalimat = `Panggilan nomor antrean ${kodeEja}, silakan menuju ke ${poli} untuk penyerahan obat.`;
    }

    function doSpeak() {
        try {
            if (window.speechSynthesis.speaking || window.speechSynthesis.pending) {
                window.speechSynthesis.cancel();
            }
        } catch(e) {}

        const u = new SpeechSynthesisUtterance(kalimat);
        u.lang = 'id-ID';
        u.rate = 1.05;
        u.pitch = 1.0;
        u.volume = 1.0;

        const voices = availableVoices.length > 0 ? availableVoices : window.speechSynthesis.getVoices();
        if (voices && voices.length > 0) {
            const idVoice = voices.find(v => {
                const n = (v.name || '').toLowerCase();
                const l = (v.lang || '').toLowerCase();
                return (l.includes('id') || l.includes('indonesia')) && 
                       (n.includes('female') || n.includes('wanita') || n.includes('gadis') || n.includes('yuni') || n.includes('damayanti') || n.includes('zira'));
            }) || voices.find(v => {
                const l = (v.lang || '').toLowerCase();
                return l.includes('id') || l.includes('indonesia');
            });
            if (idVoice) u.voice = idVoice;
        }

        window._activeUtterances.push(u);
        window._currentUtterance = u;
        isSpeakingNow = true;

        const cleanUp = () => {
            isSpeakingNow = false;
            window._currentUtterance = null;
            const idx = window._activeUtterances.indexOf(u);
            if (idx !== -1) window._activeUtterances.splice(idx, 1);
            // Tutup overlay 700ms setelah suara panggilan selesai
            setTimeout(hideOverlay, 700);
        };

        u.onend = cleanUp;
        u.onerror = (err) => {
            console.warn('TTS error / interrupted:', err);
            cleanUp();
        };

        setTimeout(() => {
            try {
                window.speechSynthesis.speak(u);
            } catch(e) {
                console.warn('Speak error:', e);
                cleanUp();
            }
        }, 50);
    }

    if (!skipChime) {
        playChime(() => {
            doSpeak();
        });
    } else {
        doSpeak();
    }
}

function tesSuaraDisplay() {
    unlockAudio();
    audioOn = true;
    const ico = document.getElementById('icoAudio');
    const lbl = document.getElementById('lblAudio');
    if (ico) ico.className = 'bi bi-volume-up-fill';
    if (lbl) lbl.textContent = 'ON';

    // Dinamis: uji dengan antrean aktif yang sedang dipanggil saat ini
    let testKode = 'A001';
    let testPoli = 'Poli Umum';

    const activeRow = document.querySelector('.queue-row-card.active-row');
    if (activeRow) {
        const rowCode = activeRow.querySelector('.digital-ticket-num')?.textContent?.trim();
        const rowPoli = activeRow.querySelector('.text-poli-label')?.textContent?.trim() || activeRow.getAttribute('data-poli-nama');
        if (rowCode && rowCode !== '---') {
            testKode = rowCode;
            testPoli = rowPoli || testPoli;
        }
    } else {
        const curCode = document.getElementById('cbNum')?.textContent?.trim();
        const curPoli = document.getElementById('cbPoli')?.textContent?.trim();
        if (curCode && curCode !== '---') {
            testKode = curCode;
            testPoli = curPoli || testPoli;
        }
    }

    showOverlay(testKode, testPoli);
    ucapPanggilan(testKode, testPoli, false);
}

// ════════ 6. OVERLAY FLASH POP-UP (AUTO-DISMISS & CLICK TO CLOSE) ════════
let flashTimer = null;

function hideOverlay() {
    if (flashTimer) {
        clearTimeout(flashTimer);
        flashTimer = null;
    }
    const elBox = document.getElementById('callFlash');
    if (elBox) {
        elBox.classList.remove('show');
    }
}

function showOverlay(kode, poli) {
    const elPoli = document.getElementById('cbPoli');
    const elNum  = document.getElementById('cbNum');
    const elBox  = document.getElementById('callFlash');

    if (elPoli) elPoli.textContent = String(poli || 'POLIKLINIK').toUpperCase();
    if (elNum)  elNum.textContent  = String(kode || '---').toUpperCase();
    if (elBox)  elBox.classList.add('show');

    // Jaminan: Otomatis menutup dalam 4.2 detik jika belum ditutup
    if (flashTimer) clearTimeout(flashTimer);
    flashTimer = setTimeout(hideOverlay, 4200);
}

// Tombol Escape untuk menutup popup
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') hideOverlay();
});

// ════════ 7. REALTIME SYNC DARI BROADCAST, STORAGE & API ════════
let lastMainId = <?= (int)$aktifId ?>;
let lastCallKey = '<?= $aktif ? ($aktifId . "_" . ($aktif["call_time"] ?? "")) : "" ?>';
let isInitialSync = true;
let lastSpokenTicket = '<?= $aktif && $aktifStatus === "Diperiksa" ? ($aktifKode . "_" . $aktifId) : "" ?>';
let lastSpokenTime = 0;

function findRowByPoli(idPoli, namaPoli) {
    // 1. Cari langsung berdasarkan ID Poli
    if (idPoli) {
        const byId = document.getElementById('prow-' + idPoli);
        if (byId) return { row: byId, code: document.getElementById('code-' + idPoli) };
    }

    // 2. Pemetaan nama umum ke ID default
    const n = String(namaPoli || '').toLowerCase();
    let targetId = null;
    if (n.includes('umum') || n.includes('bpjs')) targetId = 1;
    else if (n.includes('gigi')) targetId = 2;
    else if (n.includes('kia') || n.includes('ibu') || n.includes('anak')) targetId = 3;
    else if (n.includes('mata')) targetId = 4;
    else if (n.includes('tht')) targetId = 5;

    if (targetId) {
        const byTarget = document.getElementById('prow-' + targetId);
        if (byTarget) return { row: byTarget, code: document.getElementById('code-' + targetId) };
    }

    // 3. Cari dari atribut data di baris kartu
    const allRows = document.querySelectorAll('.queue-row-card');
    for (let r of allRows) {
        const attrNama = r.getAttribute('data-poli-nama') || '';
        const attrDisplay = r.getAttribute('data-display-nama') || '';
        if (n && (attrNama.includes(n) || n.includes(attrNama) || attrDisplay.includes(n) || n.includes(attrDisplay))) {
            return { row: r, code: r.querySelector('.digital-ticket-num') };
        }
        const titleEl = r.querySelector('.text-poli-label');
        if (titleEl && titleEl.textContent.toLowerCase().includes(n)) {
            return { row: r, code: r.querySelector('.digital-ticket-num') };
        }
    }
    return { row: null, code: null };
}

function updateSingleRow(idPoli, namaPoli, kode, isActive) {
    const found = findRowByPoli(idPoli, namaPoli);
    if (found && found.code) {
        found.code.textContent = kode;
    }
    
    // Hapus sorotan dari semua baris lain
    document.querySelectorAll('.queue-row-card').forEach(r => r.classList.remove('active-row'));
    if (isActive && found && found.row) {
        found.row.classList.add('active-row');
    }
}

// Fungsi utama penanganan panggilan masuk
function processIncomingCall(data) {
    if (!data) return;
    
    // Normalisasi parameter incoming call
    let rawNo = data.kode_tiket || data.no_antrean;
    let namaPoli = data.nama_poli;
    let idPoli = parseInt(data.id_poli, 10);

    // Deteksi jika posisi argumen terbalik (namaPoli vs namaPasien)
    if (!idPoli || isNaN(idPoli)) {
        const pLower = String(namaPoli || '').toLowerCase();
        if (pLower.includes('kia') || pLower.includes('ibu') || pLower.includes('anak')) idPoli = 3;
        else if (pLower.includes('gigi')) idPoli = 2;
        else if (pLower.includes('umum')) idPoli = 1;
        else {
            // Cek nama_pasien jika diisi nama poli
            const pasLower = String(data.nama_pasien || '').toLowerCase();
            if (pasLower.includes('kia') || pasLower.includes('ibu') || pasLower.includes('anak')) {
                idPoli = 3;
                namaPoli = data.nama_pasien;
            } else if (pasLower.includes('gigi')) {
                idPoli = 2;
                namaPoli = data.nama_pasien;
            }
        }
    }

    if (!namaPoli) {
        if (idPoli === 3) namaPoli = 'Poli KIA';
        else if (idPoli === 2) namaPoli = 'Poli Gigi';
        else namaPoli = 'Poli Umum';
    }

    const isApotek = String(namaPoli || '').toLowerCase().includes('apotek') || String(namaPoli || '').toLowerCase().includes('farmasi');
    const kode = isApotek ? String(rawNo).replace('#', '').trim() : fmtCode(rawNo, namaPoli, idPoli);

    lastCallKey      = (data.id_antrean || '') + '_' + (data.timestamp || Date.now());
    lastMainId       = data.id_antrean || 0;
    lastSpokenTicket = kode + '_' + (data.id_antrean || '');
    lastSpokenTime   = Date.now();

    // 1. Tampilkan Pop-up Flash Panggilan (otomatis ganti nomor baru & auto-dismiss)
    showOverlay(kode, namaPoli);

    // 2. Bunyikan Suara Panggilan (Hanya 1 Kali Bicara)
    ucapPanggilan(kode, namaPoli, false);

    // 3. Update Baris Antrean Poli yang Dipanggil di Layar jika bukan loket apotek khusus
    if (!isApotek) {
        updateSingleRow(idPoli, namaPoli, kode, true);
    }

    // 4. Sinkronkan semua data setelah 1.5 detik
    setTimeout(syncAll, 1500);
}

// A. BroadcastChannel API (Modern, Instant 0 ms across tabs)
try {
    const queueChannel = new BroadcastChannel('puskesmas_antrean_channel');
    queueChannel.onmessage = function(ev) {
        if (ev.data && (ev.data.action === 'panggil' || ev.data.no_antrean)) {
            processIncomingCall(ev.data);
        }
    };
} catch(e) {}

// B. Listener Fallback via LocalStorage dari Admin Loket & Dokter
window.addEventListener('storage', function(e) {
    if (e.key === 'puskesmas_panggil_antrean' && e.newValue) {
        try {
            const data = JSON.parse(e.newValue);
            processIncomingCall(data);
        } catch(err) {
            console.error('storage call err:', err);
        }
    }
});

// C. Polling Otomatis Status Antrean dari Server
function syncAll() {
    fetch('../api/status_antrean.php?mode=display_multipoli')
        .then(r => r.json())
        .then(data => {
            if (!data.poli_status) return;

            // Update setiap baris poli
            data.poli_status.forEach(p => {
                const idPoli = p.id_poli;
                const elCode = document.getElementById('code-' + idPoli);
                const elRow  = document.getElementById('prow-' + idPoli);
                
                const t = p.terkini;
                if (t && t.kode_tiket) {
                    // Format tanpa tanda hubung seperti di referensi: A001
                    const cleanCode = t.kode_tiket.replace('-', '');
                    if (elCode) elCode.textContent = cleanCode;
                    if (t.status === 'SERVING' || t.is_serving) {
                        if (elRow) elRow.classList.add('active-row');
                    } else {
                        if (elRow) elRow.classList.remove('active-row');
                    }
                } else {
                    if (elCode) elCode.textContent = '---';
                    if (elRow) elRow.classList.remove('active-row');
                }
            });

            // Cek panggilan global aktif
            if (data.aktif_global && data.aktif_global.id_antrean) {
                const ag = data.aktif_global;
                const cleanCode = fmtCode(ag.kode_tiket || ag.no_antrean, ag.nama_poli, ag.id_poli);
                const callKey = ag.id_antrean + '_' + (ag.call_time || '');
                const ticketKey = cleanCode + '_' + ag.id_antrean;

                if (callKey !== lastCallKey) {
                    lastCallKey = callKey;
                    lastMainId  = ag.id_antrean;
                    lastSpokenTicket = ticketKey;
                    lastSpokenTime   = Date.now();
                    showOverlay(cleanCode, ag.nama_poli);
                    ucapPanggilan(cleanCode, ag.nama_poli, false);
                    updateSingleRow(ag.id_poli, ag.nama_poli, cleanCode, true);
                }
            }

            isInitialSync = false;
        })
        .catch(e => console.log('sync err:', e));
}

// Sinkronisasi polling realtime setiap 3 detik
setInterval(syncAll, 3000);

// ════════ 8. MANAJEMEN VIDEO YOUTUBE LIVE & MODAL ════════
function openVideoModal() {
    const modal = document.getElementById('videoModalBackdrop');
    const input = document.getElementById('inputYoutubeUrl');
    const msgEl = document.getElementById('modalVideoMsg');
    if (msgEl) msgEl.textContent = '';
    if (modal) modal.classList.add('show');
    if (input) {
        setTimeout(() => {
            input.focus();
            input.select();
        }, 100);
    }
}

function closeVideoModal() {
    const modal = document.getElementById('videoModalBackdrop');
    if (modal) modal.classList.remove('show');
}

function saveYoutubeVideo() {
    const input = document.getElementById('inputYoutubeUrl');
    const msgEl = document.getElementById('modalVideoMsg');
    const url = (input ? input.value : '').trim();

    if (!url) {
        if (msgEl) {
            msgEl.textContent = 'Harap masukkan link YouTube terlebih dahulu.';
            msgEl.style.color = '#ef4444';
        }
        return;
    }

    if (msgEl) {
        msgEl.textContent = 'Menyimpan video...';
        msgEl.style.color = '#0284c7';
    }

    fetch('../api/update_video.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ youtube_url: url })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success && res.video_id) {
            applyYoutubeVideo(res.video_id);
            try {
                localStorage.setItem('puskesmas_youtube_video_updated', JSON.stringify({
                    video_id: res.video_id,
                    timestamp: Date.now()
                }));
            } catch(e) {}

            if (msgEl) {
                msgEl.textContent = '✓ ' + (res.message || 'Video berhasil diterapkan!');
                msgEl.style.color = '#16a34a';
            }
            setTimeout(() => {
                closeVideoModal();
                if (msgEl) msgEl.textContent = '';
            }, 1200);
        } else {
            if (msgEl) {
                msgEl.textContent = '✗ ' + (res.message || 'Format link YouTube tidak valid.');
                msgEl.style.color = '#ef4444';
            }
        }
    })
    .catch(err => {
        if (msgEl) {
            msgEl.textContent = '✗ Gagal menyimpan ke server: ' + err.message;
            msgEl.style.color = '#ef4444';
        }
    });
}

function applyYoutubeVideo(videoId) {
    const iframe = document.getElementById('ytVideoPlayer');
    if (iframe) {
        iframe.src = `https://www.youtube.com/embed/${videoId}?autoplay=1&mute=1&loop=1&playlist=${videoId}&controls=0&modestbranding=1&rel=0&showinfo=0&iv_load_policy=3`;
    }
}

// Sinkronisasi realtime jika video diubah dari jendela lain
window.addEventListener('storage', function(e) {
    if (e.key === 'puskesmas_youtube_video_updated' && e.newValue) {
        try {
            const data = JSON.parse(e.newValue);
            if (data && data.video_id) {
                applyYoutubeVideo(data.video_id);
            }
        } catch(err) {}
    }
});
</script>
</body>
</html>