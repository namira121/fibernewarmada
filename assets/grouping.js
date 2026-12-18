/* Kelompokkan lembar picklist yang Prod. Order-nya sama (mis. 4002-100, 4002-200, 4002-300 -> Prod. Order 4002).
   Kelompok berisi >1 lembar tampil sebagai SATU baris induk (ringkasan per proses) + sub baris per lembar.
   Dipakai tabel Beranda (dashboard.js) dan Riwayat (leader/public). */
(function () {
    const S = window.Store, esc = S.esc;
    const KEY = 'fiber.grpCollapsed';
    let collapsed = new Set();
    try { collapsed = new Set(JSON.parse(sessionStorage.getItem(KEY) || '[]')); } catch (e) { }
    const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify([...collapsed])); } catch (e) { } };

    const orderOf = j => j.prodOrder || j.prod;
    const stCls = s => ({ 'Done': 'done', 'On progress': 'progress', 'Planning': 'planning', 'Pending': 'pending', 'Cancel': 'cancel' }[s] || 'planning');

    function groups(rows) {
        const map = new Map();
        rows.forEach(j => { const k = orderOf(j); if (!map.has(k)) map.set(k, []); map.get(k).push(j); });
        return [...map].map(([order, jobs]) => ({ order, jobs }));
    }

    function parentRow(g, colspan) {
        const active = g.jobs.filter(j => j.status !== 'Cancel');
        const avg = active.length ? Math.round(active.reduce((s, j) => s + j.progress, 0) / active.length) : 0;
        const done = g.jobs.filter(j => j.status === 'Done').length;
        const open = !collapsed.has(g.order);
        const chips = g.jobs.map(j => `<span class="gp-chip ${stCls(j.status)}" title="${esc(j.prod)} · ${esc(S.statusLabel(j.status))}"><b>${esc(j.proses || (j.kodeProses ? 'Kode ' + j.kodeProses : 'Tanpa proses'))}</b> ${j.progress}%</span>`).join('');
        return `<tr class="grp-row ${open ? 'open' : ''}" data-grp="${esc(g.order)}" tabindex="0" role="button" aria-expanded="${open}">
            <td colspan="${colspan}"><div class="gp">
                <span class="gp-arrow" aria-hidden="true">${open ? '▾' : '▸'}</span>
                <span class="gp-title">Prod. Order <strong>${esc(g.order)}</strong></span>
                <span class="gp-count">${g.jobs.length} proses</span>
                <span class="gp-chips">${chips}</span>
                <span class="gp-sum"><span class="gp-mini"><i style="width:${avg}%"></i></span><b>${avg}%</b> · ${done}/${g.jobs.length} selesai</span>
            </div></td></tr>`;
    }

    /* cb.row(job, isSub) -> '<tr>…'. Kelompok 1 lembar tampil biasa; kelompok >1 = baris induk + sub baris. */
    function build(rows, colspan, cb) {
        return groups(rows).map(g => {
            if (g.jobs.length === 1) return cb.row(g.jobs[0], false);
            const open = !collapsed.has(g.order);
            return parentRow(g, colspan) + g.jobs.map(j => cb.row(j, true).replace('<tr', `<tr class="sub-row${open ? '' : ' hide'}" data-of="${esc(g.order)}"`)).join('');
        }).join('');
    }

    function toggle(order, tbody) {
        if (collapsed.has(order)) collapsed.delete(order); else collapsed.add(order);
        save();
        const open = !collapsed.has(order);
        tbody.querySelectorAll('tr.grp-row').forEach(tr => {
            if (tr.dataset.grp !== order) return;
            tr.classList.toggle('open', open); tr.setAttribute('aria-expanded', open);
            tr.querySelector('.gp-arrow').textContent = open ? '▾' : '▸';
        });
        tbody.querySelectorAll('tr.sub-row').forEach(tr => { if (tr.dataset.of === order) tr.classList.toggle('hide', !open); });
    }

    function bind(tbody) {
        tbody.addEventListener('click', e => {
            if (e.target.closest('button, a, input')) return;
            const r = e.target.closest('tr.grp-row'); if (r) toggle(r.dataset.grp, tbody);
        });
        tbody.addEventListener('keydown', e => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const r = e.target.closest('tr.grp-row'); if (r) { e.preventDefault(); toggle(r.dataset.grp, tbody); }
        });
    }

    window.Grouping = { build, bind, groups };
})();
