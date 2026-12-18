/* Popup "Riwayat perubahan status" per Prod. Order (dipakai halaman Riwayat). Butuh Store + elemen #historyModal. */
(function () {
    const S = window.Store, esc = S.esc, $ = id => document.getElementById(id);
    window.openJobHistory = function (job) {
        $('historyJobInfo').textContent = `Prod. Order ${job.prod} · ${job.work} · ${job.so || 'tanpa SO'}`;
        const entries = S.logFor(job.prod);
        $('historyList').innerHTML = entries.length ? entries.map(S.histItem).join('') : '<div class="history-empty">Belum ada riwayat status untuk pekerjaan ini.</div>';
        $('historyModal').classList.add('show');
        $('closeHistoryModal').focus();
    };
    const close = () => $('historyModal').classList.remove('show');
    $('closeHistoryModal').addEventListener('click', close);
    $('historyModal').addEventListener('click', e => { if (e.target === $('historyModal')) close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
})();
