import os

with open('admin/antrean.php', 'r', encoding='utf-8', errors='ignore') as f:
    code = f.read()

# 1. Update CSS
old_css_target = """/* Action Buttons */
.btn-loket-call {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(135deg, #16a34a, #15803d);
    color: #ffffff;
    padding: 6px 13px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);
    transition: all 0.2s ease;
}
.btn-loket-call:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(22, 163, 74, 0.35);
    background: linear-gradient(135deg, #15803d, #166534);
}"""

new_css = """/* ===== VOICE CALL MODERN SUITE ===== */
.voice-control-group {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    padding: 4px 10px;
    border-radius: 999px;
    box-shadow: 0 1px 3px rgba(16, 185, 129, 0.08);
}
.voice-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.74rem;
    font-weight: 700;
    color: #047857;
    letter-spacing: 0.02em;
}
/* Audio Waveform Bars Animation */
.audio-wave-bars {
    display: inline-flex;
    align-items: flex-end;
    gap: 2px;
    height: 12px;
    padding: 0 1px;
}
.audio-wave-bars span {
    display: block;
    width: 2.5px;
    background: #10b981;
    border-radius: 2px;
    animation: waveBar 1.2s ease-in-out infinite alternate;
}
.audio-wave-bars span:nth-child(1) { height: 4px; animation-delay: 0.1s; }
.audio-wave-bars span:nth-child(2) { height: 11px; animation-delay: 0.3s; }
.audio-wave-bars span:nth-child(3) { height: 6px; animation-delay: 0.2s; }
.audio-wave-bars span:nth-child(4) { height: 9px; animation-delay: 0.4s; }

@keyframes waveBar {
    0% { height: 3px; opacity: 0.5; }
    100% { height: 12px; opacity: 1; }
}

/* Tombol Tes Audio Suara */
.btn-voice-test {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #ffffff;
    color: #059669;
    border: 1px solid #86efac;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
    transition: all 0.2s ease;
}
.btn-voice-test:hover {
    background: #059669;
    color: #ffffff;
    border-color: #059669;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
}

/* LIVE CALLING FLOATING BANNER */
.live-calling-banner {
    display: none;
    margin: 14px 18px 0;
    background: linear-gradient(135deg, #064e3b 0%, #065f46 50%, #047857 100%);
    border-radius: 14px;
    padding: 14px 18px;
    color: #ffffff;
    box-shadow: 0 8px 24px -4px rgba(4, 120, 87, 0.35);
    animation: slideDownBanner 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    position: relative;
    overflow: hidden;
}
.live-calling-banner.active {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
@keyframes slideDownBanner {
    from { opacity: 0; transform: translateY(-12px); }
    to { opacity: 1; transform: translateY(0); }
}

.calling-pulse-ring {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    color: #a7f3d0;
    position: relative;
    flex-shrink: 0;
}
.calling-pulse-ring::after {
    content: '';
    position: absolute;
    inset: -4px;
    border: 2px solid rgba(167, 243, 208, 0.45);
    border-radius: 16px;
    animation: ringRipple 1.4s ease-out infinite;
}
@keyframes ringRipple {
    0% { transform: scale(0.9); opacity: 1; }
    100% { transform: scale(1.3); opacity: 0; }
}

.btn-banner-action {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.2s ease;
}
.btn-banner-repeat {
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.3);
}
.btn-banner-repeat:hover {
    background: rgba(255, 255, 255, 0.28);
}
.btn-banner-confirm {
    background: #ffffff;
    color: #065f46;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.btn-banner-confirm:hover {
    background: #f0fdf4;
    transform: translateY(-1px);
}
.btn-banner-close {
    background: transparent;
    color: rgba(255, 255, 255, 0.7);
    padding: 6px;
    font-size: 1.1rem;
    cursor: pointer;
    border: none;
}
.btn-banner-close:hover {
    color: #ffffff;
}

/* ENHANCED PANGGIL BUTTON */
.btn-loket-call {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: #ffffff;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    position: relative;
    overflow: hidden;
}
.btn-loket-call:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.38);
    background: linear-gradient(135deg, #047857 0%, #065f46 100%);
}
.btn-loket-call:active {
    transform: translateY(0);
}
.btn-loket-call.is-calling {
    background: linear-gradient(135deg, #2563eb, #1d4ed8) !important;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3) !important;
    pointer-events: none;
    animation: callingPulse 1s infinite alternate;
}
@keyframes callingPulse {
    from { opacity: 0.85; }
    to { opacity: 1; }
}

/* Highlight Row saat sedang dipanggil */
.antrean-row.is-active-calling {
    background: #ecfdf5 !important;
    outline: 2px solid #34d399;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.12);
}"""

if old_css_target in code:
    code = code.replace(old_css_target, new_css)
    print("1. CSS replaced successfully!")
else:
    print("1. CSS target not found!")

# 2. Update Table Header & Add Live Calling Banner
old_header_target = """    <div class="antrean-table-header">
        <div class="title">
            <i class="bi bi-display-fill" style="color:#16a34a;"></i>
            <span>Daftar Tiket Antrean Loket</span>
            <span style="background:#ecfdf5;color:#047857;font-size:0.75rem;font-weight:700;padding:2px 10px;border-radius:999px;border:1px solid #a7f3d0;" id="tableCountBadge">
                <?= count($antreans) ?> Tiket
            </span>
        </div>
        <div style="display:flex;align-items:center;gap:14px;font-size:0.78rem;color:#64748b;">
            <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;user-select:none;">
                <input type="checkbox" id="autoRefreshToggle" onchange="toggleAutoRefresh(this.checked)" style="accent-color:#16a34a;cursor:pointer;">
                <span>Auto-Refresh (<span id="countdownTimer">15</span>s)</span>
            </label>
            <span>&bull;</span>
            <span style="display:inline-flex;align-items:center;gap:5px;">
                <i class="bi bi-volume-up-fill" style="color:#16a34a;"></i> Voice Call Siap
            </span>
        </div>
    </div>"""

new_header = """    <div class="antrean-table-header">
        <div class="title">
            <div style="width:36px;height:36px;background:#ecfdf5;border-radius:10px;border:1px solid #a7f3d0;display:flex;align-items:center;justify-content:center;color:#059669;font-size:1.15rem;flex-shrink:0;">
                <i class="bi bi-display-fill"></i>
            </div>
            <div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="font-size:0.96rem;font-weight:800;color:#0f172a;">Daftar Tiket Antrean Loket</span>
                    <span style="background:#ecfdf5;color:#047857;font-size:0.75rem;font-weight:800;padding:2px 10px;border-radius:999px;border:1px solid #a7f3d0;" id="tableCountBadge">
                        <?= count($antreans) ?> Tiket
                    </span>
                </div>
                <div style="font-size:0.73rem;color:#64748b;font-weight:500;">
                    Pemantauan antrean pasien, pemanggilan suara speaker loket, dan pencetakan struk
                </div>
            </div>
        </div>

        <!-- VOICE CONTROL & AUTO REFRESH PANEL -->
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <!-- Voice Status Suite -->
            <div class="voice-control-group">
                <div class="voice-status-pill">
                    <span class="audio-wave-bars">
                        <span></span><span></span><span></span><span></span>
                    </span>
                    <span>Voice Call Siap</span>
                </div>
                <button type="button" class="btn-voice-test" onclick="testVoiceLoket()" title="Uji suara audio speaker loket">
                    <i class="bi bi-volume-up-fill"></i> Tes Suara
                </button>
            </div>

            <!-- Auto-Refresh Toggle -->
            <div style="background:#f8fafc;border:1px solid #e2e8f0;padding:5px 12px;border-radius:999px;display:inline-flex;align-items:center;gap:7px;font-size:0.76rem;color:#475569;font-weight:600;">
                <input type="checkbox" id="autoRefreshToggle" onchange="toggleAutoRefresh(this.checked)" style="accent-color:#16a34a;cursor:pointer;width:14px;height:14px;">
                <label for="autoRefreshToggle" style="cursor:pointer;user-select:none;margin:0;">
                    Auto-Refresh (<span id="countdownTimer" style="font-weight:800;color:#16a34a;">15</span>s)
                </label>
            </div>
        </div>
    </div>

    <!-- LIVE CALLING ANNOUNCEMENT BANNER -->
    <div id="liveCallingBanner" class="live-calling-banner">
        <div style="display:flex;align-items:center;gap:14px;">
            <div class="calling-pulse-ring">
                <i class="bi bi-volume-up-fill"></i>
            </div>
            <div>
                <div style="display:flex;align-items:center;gap:8px;font-size:0.72rem;text-transform:uppercase;letter-spacing:0.08em;color:#a7f3d0;font-weight:800;">
                    <span class="audio-wave-bars" style="height:10px;">
                        <span style="background:#a7f3d0;"></span>
                        <span style="background:#a7f3d0;"></span>
                        <span style="background:#a7f3d0;"></span>
                        <span style="background:#a7f3d0;"></span>
                    </span>
                    <span>Panggilan Suara Loket Aktif</span>
                </div>
                <div style="font-size:1.05rem;font-weight:900;margin-top:2px;letter-spacing:-0.01em;">
                    Memanggil Antrean <span id="liveCallNo" style="color:#fde047;background:rgba(0,0,0,0.25);padding:1px 8px;border-radius:6px;">#---</span> : <span id="liveCallName">Pasien</span>
                </div>
                <div style="font-size:0.78rem;color:#d1fae5;margin-top:2px;">
                    Tujuan: <strong id="liveCallPoli" style="color:#ffffff;">Poliklinik</strong> &bull; Silakan pasien langsung menuju ruang periksa
                </div>
            </div>
        </div>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-banner-action btn-banner-repeat" onclick="repeatCurrentCall()">
                <i class="bi bi-arrow-repeat"></i> Ulangi Panggilan
            </button>
            <button type="button" id="btnBannerConfirm" class="btn-banner-action btn-banner-confirm">
                <i class="bi bi-check2-circle"></i> Pasien Hadir &rarr; Masuk Poli
            </button>
            <button type="button" class="btn-banner-close" onclick="closeCallingBanner()" title="Tutup Banner">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>"""

if old_header_target in code:
    code = code.replace(old_header_target, new_header)
    print("2. Header replaced successfully!")
else:
    print("2. Header target not found!")

# 3. Update Panggil Button in Table Row
old_btn_target = """                                <!-- Tombol Panggil Suara (Voice Call) -->
                                <button type="button" class="btn-loket-call"
                                    onclick="panggilPasien('<?= $noStr ?>', '<?= addslashes(htmlspecialchars($a['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($a['nama_pasien'])) ?>', <?= $a['id_antrean'] ?>)"
                                    title="Panggil Suara &amp; Update Status Masuk Poli">
                                    <i class="bi bi-megaphone-fill"></i> Panggil
                                </button>"""

new_btn = """                                <!-- Tombol Panggil Suara (Voice Call) -->
                                <button type="button" class="btn-loket-call"
                                    onclick="panggilPasien('<?= $noStr ?>', '<?= addslashes(htmlspecialchars($a['nama_poli'])) ?>', '<?= addslashes(htmlspecialchars($a['nama_pasien'])) ?>', <?= $a['id_antrean'] ?>, this)"
                                    title="Panggil Suara &amp; Buka Panggilan Loket">
                                    <i class="bi bi-megaphone-fill"></i> Panggil
                                </button>"""

if old_btn_target in code:
    code = code.replace(old_btn_target, new_btn)
    print("3. Table Panggil button replaced successfully!")
else:
    print("3. Table button target not found!")

# 4. Add modalConfirmPoli right before #modalPrintTicket
old_modal_target = """<!-- ===== MODAL CETAK TIKET ANTREAN ELEGAN ===== -->"""

new_modal_confirm = """<!-- ===== MODAL KONFIRMASI MASUK POLI ELEGAN ===== -->
<div id="modalConfirmPoli" class="modal-overlay">
    <div class="modal-dialog" style="max-width:420px;border-radius:18px;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,0.2);">
        <div style="padding:20px 24px;background:#f0fdf4;border-bottom:1px solid #bbf7d0;display:flex;align-items:center;gap:14px;">
            <div style="width:44px;height:44px;border-radius:12px;background:#16a34a;color:#ffffff;display:flex;align-items:center;justify-content:center;font-size:1.35rem;flex-shrink:0;box-shadow:0 4px 10px rgba(22,163,74,0.3);">
                <i class="bi bi-person-check-fill"></i>
            </div>
            <div>
                <h4 style="margin:0;font-size:1.02rem;font-weight:800;color:#065f46;">Konfirmasi Kedatangan Pasien</h4>
                <div style="font-size:0.78rem;color:#047857;margin-top:2px;">Ubah status antrean menuju ruang periksa dokter</div>
            </div>
        </div>

        <div style="padding:22px;background:#ffffff;">
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:18px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                    <span style="font-size:0.75rem;color:#64748b;font-weight:700;text-transform:uppercase;">No. Antrean</span>
                    <span id="cfmNoAntrean" style="font-size:1.1rem;font-weight:900;color:#16a34a;background:#ecfdf5;padding:2px 10px;border-radius:6px;border:1px solid #a7f3d0;">#001</span>
                </div>
                <div style="font-size:0.95rem;font-weight:800;color:#0f172a;" id="cfmNamaPasien">Nama Pasien</div>
                <div style="font-size:0.8rem;color:#64748b;margin-top:3px;" id="cfmPoliTujuan">Poliklinik Tujuan</div>
            </div>

            <p style="font-size:0.85rem;color:#475569;margin:0 0 20px;line-height:1.45;">
                Pasien telah merespons panggilan suara dan siap diarahkan masuk ke ruang dokter?
            </p>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
                <button type="button" onclick="closeConfirmModal()" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;padding:8px 16px;border-radius:8px;font-size:0.82rem;font-weight:700;cursor:pointer;">
                    Nanti / Tetap Menunggu
                </button>
                <a id="btnCfmProceed" href="#" style="display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg, #16a34a, #15803d);color:#ffffff;padding:8px 18px;border-radius:8px;font-size:0.82rem;font-weight:800;text-decoration:none;box-shadow:0 3px 8px rgba(22,163,74,0.3);">
                    <i class="bi bi-check-lg"></i> Pasien Masuk Poli
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ===== MODAL CETAK TIKET ANTREAN ELEGAN ===== -->"""

if old_modal_target in code:
    code = code.replace(old_modal_target, new_modal_confirm)
    print("4. Modal Confirm added successfully!")
else:
    print("4. Modal target not found!")

# 5. Update JavaScript Functions
old_js_target = """// 3. VOICE CALL (PEMANGGILAN SUARA DENGAN CHIME)
function playDingDong() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        
        // Tone 1
        const osc1 = audioCtx.createOscillator();
        const gain1 = audioCtx.createGain();
        osc1.type = 'sine';
        osc1.frequency.setValueAtTime(587.33, audioCtx.currentTime); // D5
        gain1.gain.setValueAtTime(0.25, audioCtx.currentTime);
        gain1.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.5);
        osc1.connect(gain1);
        gain1.connect(audioCtx.destination);
        osc1.start(audioCtx.currentTime);
        osc1.stop(audioCtx.currentTime + 0.5);

        // Tone 2
        const osc2 = audioCtx.createOscillator();
        const gain2 = audioCtx.createGain();
        osc2.type = 'sine';
        osc2.frequency.setValueAtTime(880, audioCtx.currentTime + 0.25); // A5
        gain2.gain.setValueAtTime(0.25, audioCtx.currentTime + 0.25);
        gain2.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.85);
        osc2.connect(gain2);
        gain2.connect(audioCtx.destination);
        osc2.start(audioCtx.currentTime + 0.25);
        osc2.stop(audioCtx.currentTime + 0.85);
    } catch (e) {
        console.log("AudioContext requires gesture");
    }
}

function panggilPasien(noAntrean, namaPoli, namaPasien, idAntrean) {
    playDingDong();

    setTimeout(() => {
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
            const text = `Nomor antrean, ${parseInt(noAntrean, 10)}, atas nama ${namaPasien}, silakan menuju ${namaPoli}`;
            const utterance = new SpeechSynthesisUtterance(text);
            utterance.lang = 'id-ID';
            utterance.rate = 0.88;
            utterance.pitch = 1.0;
            window.speechSynthesis.speak(utterance);
        }
    }, 800);

    // Otomatis ubah status ke Diperiksa jika masih Menunggu
    setTimeout(() => {
        if (confirm(`Ubah status antrean #${noAntrean} (${namaPasien}) menjadi 'Sedang Diperiksa'?`)) {
            window.location.href = `antrean.php?id=${idAntrean}&status=Diperiksa`;
        }
    }, 2500);
}"""

new_js = """// 3. VOICE CALL MODERN HOSPITAL SUITE (MULTI-TONE CHIME & NATURAL SPEECH)
let currentCallData = null;
let activeCallingBtn = null;

// Hospital 4-Tone Melodic Chime: F4 (349.23 Hz) -> A4 (440 Hz) -> C5 (523.25 Hz) -> F5 (698.46 Hz)
function playHospitalChime() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        if (audioCtx.state === 'suspended') {
            audioCtx.resume();
        }

        const notes = [
            { freq: 349.23, time: 0.00, dur: 0.40 },
            { freq: 440.00, time: 0.16, dur: 0.45 },
            { freq: 523.25, time: 0.32, dur: 0.50 },
            { freq: 698.46, time: 0.48, dur: 0.80 }
        ];

        notes.forEach(note => {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(note.freq, audioCtx.currentTime + note.time);

            // Natural Envelope Attack & Exponential Decay
            gain.gain.setValueAtTime(0.001, audioCtx.currentTime + note.time);
            gain.gain.linearRampToValueAtTime(0.24, audioCtx.currentTime + note.time + 0.04);
            gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + note.time + note.dur);

            osc.connect(gain);
            gain.connect(audioCtx.destination);

            osc.start(audioCtx.currentTime + note.time);
            osc.stop(audioCtx.currentTime + note.time + note.dur);
        });
    } catch (e) {
        console.warn("AudioContext note:", e);
    }
}

// Natural Indonesian Speech Synthesis
function speakIndonesian(text, onEndCallback) {
    if (!('speechSynthesis' in window)) return;
    window.speechSynthesis.cancel();

    const utter = new SpeechSynthesisUtterance(text);
    utter.lang = 'id-ID';
    utter.rate = 0.88;
    utter.pitch = 1.02;

    // Deteksi suara bahasa Indonesia terbaik di sistem
    const voices = window.speechSynthesis.getVoices();
    const idVoice = voices.find(v => 
        (v.lang && (v.lang.includes('id') || v.lang.includes('ID'))) || 
        (v.name && v.name.toLowerCase().includes('indonesia'))
    );
    if (idVoice) utter.voice = idVoice;

    if (onEndCallback) {
        utter.onend = onEndCallback;
        utter.onerror = onEndCallback;
    }

    window.speechSynthesis.speak(utter);
}

// Fungsi Pemanggilan Pasien Utama
function panggilPasien(noAntrean, namaPoli, namaPasien, idAntrean, btnElement) {
    currentCallData = { noAntrean, namaPoli, namaPasien, idAntrean };

    // Reset tombol calling sebelumnya
    if (activeCallingBtn) {
        activeCallingBtn.classList.remove('is-calling');
        activeCallingBtn.innerHTML = '<i class="bi bi-megaphone-fill"></i> Panggil';
    }

    // Highlight row dan aktifkan tombol calling state
    document.querySelectorAll('.antrean-row').forEach(r => r.classList.remove('is-active-calling'));
    if (btnElement) {
        activeCallingBtn = btnElement;
        const row = btnElement.closest('.antrean-row');
        if (row) row.classList.add('is-active-calling');

        btnElement.classList.add('is-calling');
        btnElement.innerHTML = '<span class="audio-wave-bars" style="height:10px;"><span style="background:#fff"></span><span style="background:#fff"></span><span style="background:#fff"></span></span> Memanggil...';
    }

    // Tampilkan Live Calling Floating Banner
    showLiveCallingBanner(noAntrean, namaPasien, namaPoli, idAntrean);

    // Mainkan Chime Rumah Sakit
    playHospitalChime();

    // Ucapkan pengumuman suara bahasa Indonesia
    setTimeout(() => {
        const cleanNo = parseInt(noAntrean, 10);
        const speechText = `Nomor antrean, ${cleanNo}. Pasien, ${namaPasien}. Silakan menuju ke ${namaPoli}.`;

        speakIndonesian(speechText, () => {
            if (activeCallingBtn) {
                activeCallingBtn.classList.remove('is-calling');
                activeCallingBtn.innerHTML = '<i class="bi bi-megaphone-fill"></i> Panggil';
            }
        });
    }, 850);
}

// Live Calling Floating Banner
function showLiveCallingBanner(noAntrean, namaPasien, namaPoli, idAntrean) {
    const banner = document.getElementById('liveCallingBanner');
    if (!banner) return;

    document.getElementById('liveCallNo').innerText = '#' + noAntrean;
    document.getElementById('liveCallName').innerText = namaPasien;
    document.getElementById('liveCallPoli').innerText = namaPoli;

    const btnConfirm = document.getElementById('btnBannerConfirm');
    if (btnConfirm) {
        btnConfirm.onclick = function() {
            openConfirmModal(noAntrean, namaPasien, namaPoli, idAntrean);
        };
    }

    banner.classList.add('active');
}

function closeCallingBanner() {
    const banner = document.getElementById('liveCallingBanner');
    if (banner) banner.classList.remove('active');
    document.querySelectorAll('.antrean-row').forEach(r => r.classList.remove('is-active-calling'));
    if (activeCallingBtn) {
        activeCallingBtn.classList.remove('is-calling');
        activeCallingBtn.innerHTML = '<i class="bi bi-megaphone-fill"></i> Panggil';
        activeCallingBtn = null;
    }
}

// Ulangi Panggilan yang sedang aktif
function repeatCurrentCall() {
    if (currentCallData) {
        panggilPasien(
            currentCallData.noAntrean, 
            currentCallData.namaPoli, 
            currentCallData.namaPasien, 
            currentCallData.idAntrean, 
            activeCallingBtn
        );
    }
}

// Tes Suara Speaker Loket
function testVoiceLoket() {
    playHospitalChime();
    setTimeout(() => {
        speakIndonesian("Pemberitahuan. Sistem pemanggilan suara otomatis Loket Pendaftaran Puskesmas Makassar aktif dan siap digunakan.");
    }, 850);
}

// Modal Konfirmasi Masuk Poli
function openConfirmModal(noAntrean, namaPasien, namaPoli, idAntrean) {
    document.getElementById('cfmNoAntrean').innerText = '#' + noAntrean;
    document.getElementById('cfmNamaPasien').innerText = namaPasien;
    document.getElementById('cfmPoliTujuan').innerText = 'Tujuan: ' + namaPoli;
    document.getElementById('btnCfmProceed').href = `antrean.php?id=${idAntrean}&status=Diperiksa`;

    document.getElementById('modalConfirmPoli').classList.add('active');
}

function closeConfirmModal() {
    document.getElementById('modalConfirmPoli').classList.remove('active');
}"""

if old_js_target in code:
    code = code.replace(old_js_target, new_js)
    print("5. JavaScript functions replaced successfully!")
else:
    print("5. JS target not found!")

# Also add escape handler for modalConfirmPoli
old_esc_target = """window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeTicketModal();
});"""

new_esc = """window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeTicketModal();
        closeConfirmModal();
    }
});"""
if old_esc_target in code:
    code = code.replace(old_esc_target, new_esc)
    print("6. Escape handler updated!")

with open('admin/antrean.php', 'w', encoding='utf-8') as f:
    f.write(code)

print("ALL CHANGES WRITTEN TO admin/antrean.php!")
