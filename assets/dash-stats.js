/* Menu "Proses" di dashboard: tab (sheet) per proses + ringkasan statistik.
   Dipakai Leader dan Public. API: DashStats.mount(el, { onTab, onStatus, onSearch })  lalu  DashStats.update(jobsHariIni, date). */
(function () {
    const S = window.Store, esc = S.esc;
    const PROSES = ['Rangka', 'Cetak', 'Cutting & Pembenahan', 'Setting & Cropping', 'Finishing', 'Moulding', 'Repair'];
    const NONE = 'Tanpa Proses', ALL = 'Semua Proses';
    const MASALAH = ['Man', 'Material', 'Method', 'Machine', 'Environment'];
    const STAT = [['Planning', 'planning'], ['On progress', 'progress'], ['Done', 'done'], ['Pending', 'pending'], ['Cancel', 'cancel']];
    const ICON = { 'Rangka': '▦', 'Cetak': '⎙', 'Cutting & Pembenahan': '✂', 'Setting & Cropping': '⌗', 'Finishing': '✦', 'Moulding': '◫', 'Repair': '⚒', [NONE]: '○', [ALL]: '☰' };

    let el, cb = {}, tab = ALL, lastJobs = [], lastDate = '';
    try { tab = sessionStorage.getItem('fiber.procTab') || ALL; } catch (e) { }

    const procOf = j => j.proses || NONE;
    const qtyNum = j => Number((String(j.qty || '').match(/\d+/) || ['1'])[0]);
    const avg = a => a.length ? Math.round(a.reduce((s, v) => s + v, 0) / a.length) : 0;
    const pct = (a, b) => b ? Math.round(a * 100 / b) : 0;

    function summarize(rows) {
        const st = { Planning: 0, 'On progress': 0, Done: 0, Pending: 0, Cancel: 0 };
        const issue = {}; MASALAH.forEach(m => issue[m] = 0);
        const people = new Map();
        let qty = 0, tgtN = 0, tgtOk = 0, noTeam = 0;
        rows.forEach(j => {
            st[j.status] = (st[j.status] || 0) + 1;
            if (S.isHeld(j) && j.issue && issue[j.issue] != null) issue[j.issue]++;
            if (j.status !== 'Cancel') qty += qtyNum(j);
            if (j.target != null && j.status !== 'Cancel') { tgtN++; if (j.progress >= j.target) tgtOk++; }
            if (!j.team.length && j.status !== 'Done' && j.status !== 'Cancel') noTeam++;
            j.team.forEach(p => {
                const o = people.get(p.id) || { id: p.id, name: p.name, jobs: 0, done: 0, sum: 0 };
                o.jobs++; o.sum += j.progress; if (j.status === 'Done') o.done++;
                people.set(p.id, o);
            });
        });
        const active = rows.filter(j => j.status !== 'Cancel');
        return {
            total: rows.length, st, issue, qty, tgtN, tgtOk, noTeam,
            avgProg: avg(active.map(j => j.progress)),
            doneRate: pct(st.Done, active.length),
            people: [...people.values()].sort((a, b) => b.jobs - a.jobs || b.done - a.done || a.name.localeCompare(b.name)),
            carried: rows.filter(j => S.carriedFrom(j, lastDate)).length
        };
    }

    function kpi(label, value, sub, cls, status) {
        return `<${status ? 'button type="button" data-status="' + esc(status) + '"' : 'div'} class="ds-kpi ${cls || ''}"><span class="ds-k-l">${label}</span><strong class="ds-k-v">${value}</strong><span class="ds-k-s">${sub || ''}</span></${status ? 'button' : 'div'}>`;
    }

    function html() {
        const byProc = {}; [...PROSES, NONE].forEach(p => byProc[p] = []);
        lastJobs.forEach(j => byProc[procOf(j)].push(j));
        const hasNone = byProc[NONE].length > 0;
        const tabs = [ALL, ...PROSES, ...(hasNone ? [NONE] : [])];
        if (!tabs.includes(tab)) tab = ALL;
        const rows = tab === ALL ? lastJobs : byProc[tab];
        const s = summarize(rows);

        const tabsHtml = tabs.map(t => {
            const n = t === ALL ? lastJobs.length : byProc[t].length;
            return `<button type="button" role="tab" aria-selected="${t === tab}" class="ds-tab ${t === tab ? 'on' : ''} ${n ? '' : 'zero'}" data-tab="${esc(t)}"><span class="ds-ico" aria-hidden="true">${ICON[t]}</span><span class="ds-tl">${esc(t)}</span><b>${n}</b></button>`;
        }).join('');

        let h = `<div class="ds-tabs" role="tablist" aria-label="Sheet proses">${tabsHtml}</div>`;

        if (!s.total) {
            h += `<div class="ds-empty"><strong>${tab === ALL ? 'Belum ada pekerjaan' : 'Belum ada pekerjaan di proses ' + esc(tab)}${lastDate ? ' pada tanggal ini' : ''}.</strong><span>${IS_LEADER() ? 'Tambahkan lewat form "Tambah Pekerjaan" atau scan picklist, pilih prosesnya.' : 'Pekerjaan akan muncul di sini setelah Leader menambahkannya.'}</span></div>`;
            return h;
        }

        h += `<div class="ds-head"><h3>Ringkasan · ${esc(tab)}</h3><span>${s.total} pekerjaan${lastDate ? ' · ' + S.fmtDate(lastDate) : ' · semua tanggal'}</span></div>`;
        h += `<div class="ds-kpis">
            ${kpi('Total pekerjaan', s.total, s.carried ? s.carried + ' lanjutan hari sebelumnya' : 'semua status', 'k-blue', 'all')}
            ${kpi('On progress', s.st['On progress'], pct(s.st['On progress'], s.total) + '% dari total', 'k-progress', 'On progress')}
            ${kpi('Done', s.st.Done, 'selesai ' + s.doneRate + '%', 'k-done', 'Done')}
            ${kpi('Planning', s.st.Planning, s.noTeam ? s.noTeam + ' belum ada tim' : 'menunggu mulai', 'k-planning', 'Planning')}
            ${kpi('Pending / Cancel', s.st.Pending + s.st.Cancel, s.st.Pending + ' pending · ' + s.st.Cancel + ' cancel', (s.st.Pending + s.st.Cancel) ? 'k-warn' : '', 'Pending')}
            ${kpi('Rata-rata progress', s.avgProg + '%', 'di luar Cancel', 'k-blue')}
            ${kpi('Total qty', s.qty, 'pcs di luar Cancel', '')}
            ${kpi('Karyawan terlibat', s.people.length, s.tgtN ? 'target tercapai ' + s.tgtOk + '/' + s.tgtN : 'target belum diatur', '')}
        </div>`;

        const seg = STAT.filter(([n]) => s.st[n]).map(([n, c]) => `<i class="seg ${c}" style="flex:${s.st[n]}" title="${n}: ${s.st[n]}"></i>`).join('');
        const legend = STAT.map(([n, c]) => `<span><i class="dot ${c}"></i>${n} <b>${s.st[n]}</b></span>`).join('');
        h += `<div class="ds-card ds-wide"><div class="ds-ct">Sebaran status</div><div class="ds-bar">${seg}</div><div class="ds-legend">${legend}</div></div>`;

        h += '<div class="ds-grid">';

        if (tab === ALL) {
            const body = [...PROSES, ...(hasNone ? [NONE] : [])].map(p => {
                const r = byProc[p], x = summarize(r);
                return `<tr data-tab="${esc(p)}" class="${r.length ? '' : 'zero'}"><td><span class="ds-ico">${ICON[p]}</span> ${esc(p)}</td><td>${r.length}</td><td>${x.st.Done}</td><td>${x.st['On progress']}</td><td>${x.st.Pending + x.st.Cancel}</td><td class="ds-pc"><div class="ds-mini"><i style="width:${x.avgProg}%"></i></div><b>${r.length ? x.avgProg + '%' : '—'}</b></td></tr>`;
            }).join('');
            h += `<div class="ds-card ds-span2"><div class="ds-ct">Per proses <small>klik baris untuk membuka sheet-nya</small></div><div class="ds-scroll"><table class="ds-tbl"><thead><tr><th>Proses</th><th>Job</th><th>Done</th><th>On prog.</th><th>Pend/Canc</th><th>Rata-rata</th></tr></thead><tbody>${body}</tbody></table></div></div>`;
        }

        const iss = MASALAH.map(m => `<div class="ds-iss i-${m}"><b>${s.issue[m]}</b><span>${m}</span></div>`).join('');
        const heldN = s.st.Pending + s.st.Cancel;
        h += `<div class="ds-card"><div class="ds-ct">Masalah Pending / Cancel <small>5M</small></div>${heldN ? `<div class="ds-issues">${iss}</div>` : '<div class="ds-ok">✔ Tidak ada pekerjaan Pending / Cancel.</div>'}</div>`;

        const attn = rows.filter(j => S.isHeld(j) || (j.target != null && j.status !== 'Done' && j.status !== 'Cancel' && j.progress < j.target) || (!j.team.length && (j.status === 'Planning' || j.status === 'On progress')))
            .map(j => ({ j, why: S.isHeld(j) ? j.status + (j.issue ? ' · ' + j.issue : '') : (!j.team.length ? 'Belum ada tim' : 'Di bawah target ' + j.target + '% (' + j.progress + '%)'), rank: S.isHeld(j) ? 0 : (!j.team.length ? 1 : 2) }))
            .sort((a, b) => a.rank - b.rank).slice(0, 6);
        h += `<div class="ds-card"><div class="ds-ct">Perlu perhatian</div>${attn.length ? '<ul class="ds-list">' + attn.map(a => `<li><button type="button" data-search="${esc(a.j.prod)}"><b>${esc(a.j.prod)}</b><span>${esc(a.j.work)}</span><em class="${a.rank === 0 ? 'bad' : 'warn'}">${esc(a.why)}</em></button></li>`).join('') + '</ul>' : '<div class="ds-ok">✔ Semua pekerjaan berjalan sesuai rencana.</div>'}</div>`;

        const top = s.people.slice(0, 6);
        h += `<div class="ds-card"><div class="ds-ct">Karyawan paling sibuk</div>${top.length ? '<ul class="ds-list">' + top.map(p => `<li><button type="button" data-search="${esc(p.id)}"><b>${esc(p.name)}</b><span>${p.jobs} pekerjaan · ${p.done} selesai</span><em>${avg([p.sum / p.jobs])}%</em></button></li>`).join('') + '</ul>' : '<div class="ds-ok">Belum ada karyawan ditugaskan.</div>'}</div>`;

        const tg = s.tgtN ? pct(s.tgtOk, s.tgtN) : null;
        h += `<div class="ds-card"><div class="ds-ct">Pencapaian target plan</div>${tg == null ? '<div class="ds-ok">Belum ada target plan yang diatur.</div>' : `<div class="ds-ring" style="--v:${tg}"><b>${tg}%</b></div><div class="ds-ring-t">${s.tgtOk} dari ${s.tgtN} pekerjaan mencapai target</div>`}</div>`;

        h += '</div>';
        return h;
    }

    const IS_LEADER = () => (window.DASH_ROLE || 'Public') === 'Leader';

    function draw() {
        if (!el) return;
        const old = el.querySelector('.ds-tabs'), x = old ? old.scrollLeft : 0;
        el.innerHTML = html();
        const nw = el.querySelector('.ds-tabs');
        if (nw) { nw.scrollLeft = x; if (!x) { const on = nw.querySelector('.on'); if (on && on.offsetLeft > nw.clientWidth - 60) nw.scrollLeft = on.offsetLeft - 20; } }
    }

    function mount(node, callbacks) {
        el = node; cb = callbacks || {};
        el.addEventListener('click', e => {
            const t = e.target.closest('[data-tab]');
            if (t) { setTab(t.dataset.tab); return; }
            const s = e.target.closest('[data-status]');
            if (s && cb.onStatus) { cb.onStatus(s.dataset.status); return; }
            const q = e.target.closest('[data-search]');
            if (q && cb.onSearch) cb.onSearch(q.dataset.search);
        });
    }
    function setTab(t) {
        tab = t;
        try { sessionStorage.setItem('fiber.procTab', t); } catch (e) { }
        draw();
        if (cb.onTab) cb.onTab(t);
    }
    function update(jobs, date) { lastJobs = jobs; lastDate = date || ''; draw(); }
    /* true kalau pekerjaan ini termasuk sheet yang sedang dibuka */
    const inTab = j => tab === ALL || procOf(j) === tab;

    window.DashStats = { mount, update, inTab, setTab, current: () => tab, PROSES };
})();
