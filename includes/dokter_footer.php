    </main>
    <footer class="page-footer">
        &copy; <?= date('Y') ?> Puskesmas Makassar &mdash; SIMRS Rawat Jalan &amp; Rekam Medis Elektronik (RME)
    </footer>
</div><!-- end main-wrapper -->

<script>
// Jam Realtime WITA
function updateClock() {
    const el = document.getElementById('topbar-clock');
    if (el) {
        const now = new Date();
        const h = String(now.getHours()).padStart(2, '0');
        const m = String(now.getMinutes()).padStart(2, '0');
        const s = String(now.getSeconds()).padStart(2, '0');
        el.textContent = `${h}:${m}:${s} WITA`;
    }
}
setInterval(updateClock, 1000);
updateClock();

<?php if (($_currentPage ?? '') === 'index.php'): ?>
// Auto Refresh Antrean (30 detik) - Hanya aktif di halaman antrean index.php
const REFRESH_INTERVAL = 30000;
let refreshElapsed = 0;
const refreshFill = document.getElementById('refreshFill');
const refreshStep = 500;

const refreshTimer = setInterval(() => {
    refreshElapsed += refreshStep;
    if (refreshFill) {
        const pct = Math.min((refreshElapsed / REFRESH_INTERVAL) * 100, 100);
        refreshFill.style.width = pct + '%';
    }
    if (refreshElapsed >= REFRESH_INTERVAL) {
        // Jangan reload jika dokter sedang mengetik di kotak pencarian
        const activeEl = document.activeElement;
        if (activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.tagName === 'SELECT')) {
            refreshElapsed = 0;
            return;
        }
        clearInterval(refreshTimer);
        if (refreshFill) refreshFill.style.background = '#10b981';
        window.location.reload();
    }
}, refreshStep);
<?php else: ?>
// Sembunyikan progress bar saat di halaman pemeriksaan atau rekam medis
const rBar = document.getElementById('refreshBar');
if (rBar) rBar.style.display = 'none';
<?php endif; ?>

// Sistem Toast Notification
function showToast(title, message, icon = 'bi-bell-fill', type = 'info') {
    const c = document.getElementById('notif-container');
    if (!c) return;
    const t = document.createElement('div');
    t.className = 'notif-toast';
    const iconColors = {
        info: '#059669',
        warning: '#d97706',
        danger: '#dc2626'
    };
    const color = iconColors[type] || '#059669';
    t.innerHTML = `
        <div style="width:38px;height:38px;border-radius:10px;background:${color}15;color:${color};display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:1.15rem;">
            <i class="bi ${icon}"></i>
        </div>
        <div style="flex:1;min-width:0;">
            <div style="font-size:0.84rem;font-weight:800;color:#0f172a;line-height:1.2;">${title}</div>
            <div style="font-size:0.75rem;color:#64748b;margin-top:2px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${message}</div>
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
