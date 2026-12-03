    </main>
    <footer class="page-footer flex flex-col sm:flex-row items-center justify-between gap-3 px-8 text-xs text-slate-500 bg-white border-t border-slate-200">
        <div class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span class="font-bold text-slate-700">Puskesmas Makassar</span> &mdash; Sistem Informasi Manajemen Rawat Jalan Terpadu
        </div>
        <div>
            &copy; <?= date('Y') ?> Dinas Kesehatan Pemerintah Kota Makassar. Hak Cipta Dilindungi.
        </div>
    </footer>
</div><!-- end main-wrapper -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Realtime Clock Apoteker
function updateApotekerClock() {
    const el = document.getElementById('topbar-clock');
    if (el) {
        const now = new Date();
        const h = String(now.getHours()).padStart(2, '0');
        const m = String(now.getMinutes()).padStart(2, '0');
        const s = String(now.getSeconds()).padStart(2, '0');
        el.textContent = `${h}:${m}:${s} WITA`;
    }
}
setInterval(updateApotekerClock, 1000);
updateApotekerClock();

// Auto Refresh Progress Bar (30 Detik)
const REFRESH_INTERVAL_APOTEKER = 30000;
let apotekerElapsed = 0;
const apotekerFill = document.getElementById('refreshFill');
const apotekerStep = 500;

const apotekerTimer = setInterval(() => {
    apotekerElapsed += apotekerStep;
    if (apotekerFill) {
        const pct = Math.min((apotekerElapsed / REFRESH_INTERVAL_APOTEKER) * 100, 100);
        apotekerFill.style.width = pct + '%';
    }
    if (apotekerElapsed >= REFRESH_INTERVAL_APOTEKER) {
        clearInterval(apotekerTimer);
        window.location.reload();
    }
}, apotekerStep);

// Toast Notification System
function showApotekerToast(title, message, icon = 'bi-capsule', type = 'info') {
    const c = document.getElementById('notif-container');
    if (!c) return;
    const t = document.createElement('div');
    t.className = 'notif-toast';
    const iconColors = {
        info: '#2563eb',
        warning: '#f59e0b',
        danger: '#ef4444',
        success: '#16a34a'
    };
    const color = iconColors[type] || '#2563eb';
    t.innerHTML = `
        <div style="width:34px;height:34px;border-radius:8px;background:${color}15;color:${color};display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:1.1rem;">
            <i class="bi ${icon}"></i>
        </div>
        <div style="flex:1;">
            <div style="font-size:0.83rem;font-weight:700;color:#0f172a;line-height:1.2;">${title}</div>
            <div style="font-size:0.75rem;color:#64748b;margin-top:2px;line-height:1.3;">${message}</div>
        </div>
    `;
    c.appendChild(t);
    setTimeout(() => {
        t.classList.add('out');
        setTimeout(() => t.remove(), 350);
    }, 4500);
}
</script>
</body>
</html>
