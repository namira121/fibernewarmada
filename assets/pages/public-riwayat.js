const S = Store, esc = S.esc, $ = id => document.getElementById(id), app = $('app');
const cls = S.statusClass;

let toastTimer;
function toast(m){ const t=$('teamToast'); t.textContent=m; t.classList.add('show'); clearTimeout(toastTimer); toastTimer=setTimeout(()=>t.classList.remove('show'),2400); }

/* semua jenis masalah yang pernah tercatat di riwayat Prod. Order ini (terbaru dulu) */
function issuesOf(j) {
    const out = [];
    S.logFor(j.prod).forEach(e => { if (e.issue && !out.includes(e.issue)) out.push(e.issue); });
    if (j.issue && !out.includes(j.issue)) out.unshift(j.issue);
    return out;
}

function render() {
    const all = S.jobs();
    const date = $('dateFilter').value, status = $('statusFilter').value, issue = $('issueFilter').value;
    const q = $('searchInput').value.trim().toLowerCase();

    /* 1 baris = 1 Prod. Order (primary key), status = status terakhir */
    const rows = all.filter(j => {
        if (date && j.date !== date && !S.logFor(j.prod).some(e => e.date === date)) return false;
        if (status !== 'all' && j.status !== status) return false;
        if (issue !== 'all' && !issuesOf(j).includes(issue)) return false;
        const text = `${j.so} ${j.prod} ${j.material} ${j.desc || ''} ${j.work}`.toLowerCase();
        return !q || text.includes(q);
    });

    const count = s => rows.filter(j => j.status === s).length;
    /* pekerjaan yang pernah disimpan di bawah target plan (ada alasan + jenis masalah dari karyawan) */
    const missed = rows.filter(j => S.logFor(j.prod).some(e => e.kind === 'target')).length;
    $('sumRow').innerHTML = [['Pekerjaan', rows.length], ['Selesai', count('Done')], ['Ditunda', count('Pending')], ['Dibatalkan', count('Cancel')], ['Belum capai target', missed]]
        .map(([l, v]) => `<div class="sum-card"><span>${l}</span><strong>${v}</strong></div>`).join('');

    const dash = '<span class="team-empty">—</span>';
    const rowHtml = j => `
        <tr>
            <td class="so">${j.so ? esc(j.so) : dash}</td>
            <td><span class="material">${esc(j.prod)}</span></td>
            <td class="so">${j.material ? esc(j.material) : dash}</td>
            <td>${j.desc ? esc(j.desc) : dash}</td>
            <td><span class="work">${esc(j.work)}</span></td>
            <td><span class="status ${cls(j.status)}">${esc(S.statusLabel(j.status))}</span></td>
            <td>${issuesOf(j).map(i => `<span class="issue-tag i-${esc(i)}">${esc(S.issueLabel(i))}</span>`).join(' ') || dash}</td>
            <td class="qty">${j.progress}%</td>
            <td><button type="button" class="reset-btn" style="height:34px;font-size:11px;white-space:nowrap" data-hist="${esc(j.prod)}" title="Lihat riwayat perubahan status">🕒 Riwayat${S.isHeld(j) ? ' · ' + esc(S.statusLabel(j.status)) : ''}</button></td>
        </tr>`;
    $('tableBody').innerHTML = rows.length ? (window.Grouping ? Grouping.build(rows, 9, { row: rowHtml }) : rows.map(rowHtml).join(''))
        : '<tr><td colspan="9" class="empty">Belum ada pekerjaan yang sesuai dengan filter.</td></tr>';

    $('resultCount').textContent = `Menampilkan ${rows.length} dari ${all.length} pekerjaan`;
}

if (window.Grouping) Grouping.bind($('tableBody'));
$('tableBody').addEventListener('click', e => {
    const b = e.target.closest('[data-hist]'); if (!b) return;
    const job = S.findJob(b.dataset.hist); if (job) openJobHistory(job);
});

['input','change'].forEach(ev => ['dateFilter','searchInput','statusFilter','issueFilter'].forEach(id => $(id).addEventListener(ev, render)));
$('resetFilter').addEventListener('click', () => {
    $('dateFilter').value = ''; $('searchInput').value = ''; $('statusFilter').value = 'all'; $('issueFilter').value = 'all'; render();
});

$('toggleBtn').addEventListener('click', () => { if (window.innerWidth <= 650) app.classList.toggle('mobile-open'); else app.classList.toggle('collapsed'); });
$('overlay').addEventListener('click', () => app.classList.remove('mobile-open'));
$('logoutBtn').addEventListener('click', () => { Konfirmasi.keluar(() => Auth.logout()); });
window.addEventListener('storage', e => { if (e.key === S.KEYS.log || e.key === S.KEYS.jobs) render(); });
window.addEventListener('pageshow', render);
render();
