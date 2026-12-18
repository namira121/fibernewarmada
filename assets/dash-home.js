/* Dashboard ringkas (Leader & Public): ringkasan satu baris, sebaran status, dan jumlah per proses.
   Tabel pekerjaan ada di halaman per proses (menu di bagian atas dashboard). */
(function () {
    const S = window.Store, esc = S.esc, $ = id => document.getElementById(id);
    const app = $('app');
    const PROSES = ['Rangka', 'Cetak', 'Cutting & Pembenahan', 'Setting & Cropping', 'Finishing', 'Moulding', 'Repair'];
    const NONE = 'Tanpa Proses';
    const KEY = { 'Rangka': 'rangka', 'Cetak': 'cetak', 'Cutting & Pembenahan': 'cutting', 'Setting & Cropping': 'setting', 'Finishing': 'finishing', 'Moulding': 'moulding', 'Repair': 'repair', [NONE]: 'none' };
    const ICON = new Proxy({}, { get: (_, p) => `<svg class="pi c-${KEY[p] || 'none'}" viewBox="0 0 24 24" aria-hidden="true"><use href="#ic-${KEY[p] || 'none'}"/></svg>` });
    const STAT = [['Planning', 'planning'], ['On progress', 'progress'], ['Done', 'done'], ['Pending', 'pending'], ['Cancel', 'cancel']];

    function count(rows) {
        const c = { Planning: 0, 'On progress': 0, Done: 0, Pending: 0, Cancel: 0 };
        rows.forEach(j => { c[j.status] = (c[j.status] || 0) + 1; });
        return c;
    }
    const kpi = (label, value, cls) => `<div class="ds-kpi ${cls}"><span class="ds-k-l">${label}</span><strong class="ds-k-v">${value}</strong></div>`;

    function render() {
        const date = $('dateFilter').value;
        const jobs = S.jobs().filter(j => S.visibleOn(j, date));
        const c = count(jobs);
        const held = c.Pending + c.Cancel;

        $('dhInfo').textContent = `${jobs.length} pekerjaan · ${date ? S.fmtDate(date) : 'semua tanggal'}`;

        $('dhKpis').innerHTML = [
            kpi('Total pekerjaan', jobs.length, 'k-blue'),
            kpi(S.statusLabel('Planning'), c.Planning, 'k-planning'),
            kpi(S.statusLabel('On progress'), c['On progress'], 'k-progress'),
            kpi(S.statusLabel('Done'), c.Done, 'k-done'),
            kpi('Ditunda / Dibatalkan', held, held ? 'k-warn' : '')
        ].join('');

        const seg = STAT.filter(([n]) => c[n]).map(([n, k]) => `<i class="seg ${k}" style="flex:${c[n]}" title="${S.statusLabel(n)}: ${c[n]}"></i>`).join('');
        const legend = STAT.map(([n, k]) => `<span><i class="dot ${k}"></i>${S.statusLabel(n)} <b>${c[n]}</b></span>`).join('');
        $('dhStatus').innerHTML = `<div class="ds-ct">Sebaran status</div><div class="ds-bar">${seg}</div><div class="ds-legend">${legend}</div>`;

        const by = {}; [...PROSES, NONE].forEach(p => { by[p] = []; });
        jobs.forEach(j => by[j.proses && by[j.proses] ? j.proses : NONE].push(j));
        const names = [...PROSES, ...(by[NONE].length ? [NONE] : [])];
        const body = names.map(p => {
            const r = by[p], x = count(r);
            return `<tr class="${r.length ? '' : 'zero'}"><td><span class="ds-ico">${ICON[p]}</span> ${esc(p)}</td><td>${r.length}</td><td>${x.Planning}</td><td>${x['On progress']}</td><td>${x.Done}</td><td>${x.Pending + x.Cancel}</td></tr>`;
        }).join('');
        $('dhProc').innerHTML = `<div class="ds-ct">Per proses</div><div class="ds-scroll"><table class="ds-tbl"><thead><tr><th>Proses</th><th>Pekerjaan</th><th>Direncanakan</th><th>Berjalan</th><th>Selesai</th><th>Ditunda/Batal</th></tr></thead><tbody>${body}</tbody></table></div>`;
    }

    ['input', 'change'].forEach(ev => $('dateFilter').addEventListener(ev, render));
    $('clearDate').addEventListener('click', () => { $('dateFilter').value = ''; render(); });

    if ($('toggleBtn')) $('toggleBtn').addEventListener('click', () => {
        if (window.innerWidth <= 650) app.classList.toggle('mobile-open'); else app.classList.toggle('collapsed');
    });
    if ($('overlay')) $('overlay').addEventListener('click', () => app.classList.remove('mobile-open'));
    if ($('logoutBtn')) $('logoutBtn').addEventListener('click', () => { Konfirmasi.keluar(() => Auth.logout()); });

    /* data berubah (polling / tab lain) */
    window.addEventListener('storage', e => { if (e.key === S.KEYS.jobs || e.key === S.KEYS.log) render(); });
    window.addEventListener('pageshow', render);

    $('dateFilter').value = S.today();
    render();

    /* layar dibiarkan menyala (mis. TV): lewat tengah malam tanggal ikut pindah, kalau belum diubah manual */
    let shownDay = S.today();
    setInterval(() => {
        const t = S.today();
        if (t === shownDay) return;
        if ($('dateFilter').value === shownDay) { $('dateFilter').value = t; render(); }
        shownDay = t;
    }, 30000);
})();
