    </main>
    <footer class="page-footer flex flex-col sm:flex-row items-center justify-between gap-3 px-8 py-4 text-xs text-slate-500 bg-white border-t border-slate-200">
        <div class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span class="font-bold text-slate-700">Puskesmas Makassar</span> &mdash; Sistem Informasi Manajemen Rawat Jalan Terpadu
        </div>
        <div>
            &copy; <?= date('Y') ?> Dinas Kesehatan Pemerintah Kota Makassar. Hak Cipta Dilindungi.
        </div>
    </footer>
</div><!-- end main-wrapper -->

<!-- Realtime Clock Script -->
<script>
function updateAdminClock() {
    const el = document.getElementById('topbar-clock');
    if (!el) return;
    const now = new Date();
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    const ss = String(now.getSeconds()).padStart(2, '0');
    el.textContent = `${hh}:${mm}:${ss} WITA`;
}
setInterval(updateAdminClock, 1000);
updateAdminClock();
</script>

</body>
</html>
