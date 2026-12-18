/* Logika dashboard bersama (Leader & Public).
   Halaman menentukan peran lewat: window.DASH_ROLE = 'Leader' | 'Public' */
(function () {
    const ROLE = window.DASH_ROLE || 'Public';
    const IS_LEADER = ROLE === 'Leader';
    const ACTOR = IS_LEADER ? 'Leader Section Fiber' : 'Karyawan';
    const S = window.Store;
    const esc = S.esc;
    const $ = id => document.getElementById(id);
    const app = $('app');

    const statusClass = S.statusClass;
    const stLabel = S.statusLabel;
    const isLabel = S.issueLabel;
    /* kata untuk tombol Tunda / Batalkan (nilai di database tetap Pending / Cancel) */
    const MODE = {
        Pending: { act: 'Tunda', noun: 'penundaan', adj: 'ditunda', title: 'Alasan Ditunda' },
        Cancel: { act: 'Batalkan', noun: 'pembatalan', adj: 'dibatalkan', title: 'Alasan Dibatalkan' },
        PJK: { act: 'PJK', noun: 'PJK', adj: 'dijadikan PJK (kerja lembur)', title: 'Alasan PJK' }
    };
    /* tulisan kecil "PJK" di bawah progres; alasan dan jenis masalahnya tampil saat disorot */
    const pjkTag = job => !IS_LEADER || !job.pjk ? '' : `<div class="pjk-tag" title="${esc('PJK (kerja lembur)' + (job.pjkIssue ? ' · ' + isLabel(job.pjkIssue) + (job.pjkReason ? ': ' + job.pjkReason : '') : ''))}">PJK</div>`;

    let toastTimer;
    function toast(msg) {
        const t = $('teamToast');
        t.textContent = msg; t.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => t.classList.remove('show'), 2600);
    }

    /* ================= TABEL ================= */
    let shownRows = [];
    function render() {
        const query = $('searchInput').value.trim().toLowerCase();
        const status = $('statusFilter').value;
        const pjk = IS_LEADER && $('pjkFilter') ? $('pjkFilter').value : 'all';   /* filter PJK hanya ada untuk Leader / Admin Utama */
        const date = $('dateFilter').value;
        const all = S.jobs();

        /* halaman per proses: WO_PROC = nama proses ('' = Full / semua proses) */
        const proc = window.WO_PROC || '';
        const dayJobs = all.filter(job => S.visibleOn(job, date) && (!proc || job.proses === proc));

        const rows = shownRows = dayJobs.filter(job => {
            if (status !== 'all' && job.status !== status) return false;
            if (pjk === 'pjk' && !job.pjk) return false;
            if (pjk === 'non' && job.pjk) return false;
            const text = `${job.prod} ${job.material} ${job.desc || ''} ${job.work} ${job.so} ${job.team.map(p => p.name + ' ' + p.id).join(' ')}`.toLowerCase();
            return !query || text.includes(query);
        });

        if (!rows.length) {
            $('tableBody').innerHTML = '<tr><td colspan="11" class="empty">Tidak ada pekerjaan yang sesuai dengan filter.</td></tr>';
        } else {
            const rowHtml = job => {
                const hasTeam = job.team.length > 0;
                const held = S.isHeld(job);
                const from = S.carriedFrom(job, date);
                const carry = from ? `<span class="carry">↪ Lanjutan dari hari sebelumnya · ${S.fmtDate(from)}</span>` : '';

                const team = hasTeam
                    ? `<div class="team-wrap">${job.team.map(p => `<span class="team-chip" title="${esc(p.id)}">${esc(p.name)}</span>`).join('')}</div>`
                    : '<span class="team-empty">Belum ditugaskan</span>';

                const bar = `<div class="track"><div class="fill ${job.status === 'Cancel' || !hasTeam ? 'gray' : ''}" style="width:${job.progress}%"></div></div><span class="percent">${job.progress}%</span>`;
                const progress = `<button type="button" class="progress-btn" data-act="progress" data-prod="${esc(job.prod)}" title="${isLocked(job) ? 'Sudah diunggah, terkunci. Hubungi Leader untuk mengubah' : hasTeam ? 'Klik untuk memperbarui progres pekerjaan' : 'Belum ada tim. Klik untuk menunda / membatalkan'}" aria-label="Perbarui progres, saat ini ${job.progress}%">${bar}${isLocked(job) ? '<span class="lock-ico" aria-hidden="true">🔒</span>' : ''}</button>${pjkTag(job)}`;

                const tgt = job.target;
                const tgtText = tgt == null ? '<span class="team-empty">Belum diatur</span>' : `<strong class="tgt ${job.progress >= tgt ? 'ok' : 'low'}">${tgt}%</strong>`;
                const target = IS_LEADER
                    ? `<button type="button" class="progress-btn tgt-btn" data-act="target" data-prod="${esc(job.prod)}" title="Atur target rencana" aria-label="Atur target rencana">${tgtText}<span class="tgt-edit">✎</span></button>`
                    : tgtText;

                const statusBtn = `<button type="button" class="status ${statusClass(job.status)} ${held ? 'has-reason' : ''}" ${held ? `data-act="reason" data-prod="${esc(job.prod)}" aria-label="Lihat alasan ${esc(stLabel(job.status))}"` : ''}>${esc(stLabel(job.status))}${held && job.issue ? ` · ${esc(isLabel(job.issue))}` : ''}</button>`;

                return `
                <tr>
                    <td><span class="material">${esc(job.prod)}</span></td>
                    <td class="so">${job.material ? esc(job.material) : '<span class="team-empty">—</span>'}</td>
                    <td class="desc">${job.detailLoaded === false && IS_LEADER
                        ? `<button type="button" class="detail-btn" data-act="detail" data-prod="${esc(job.prod)}" title="Ambil detail pekerjaan dari SAP">Tampilkan detail</button>`
                        : (job.desc ? esc(job.desc) : '<span class="team-empty">—</span>')}</td>
                    <td>${job.detailLoaded === false ? '<span class="team-empty">Belum dimuat</span>' : `<span class="work">${esc(job.work)}</span>`}<div><span class="pr-chip ${job.proses ? '' : 'none'}">${job.proses ? esc(job.proses) : 'Tanpa proses'}</span></div>${carry}</td>
                    <td class="so">${job.so ? esc(job.so) : '<span class="team-empty">—</span>'}</td>
                    <td class="qty">${esc(job.qty)}</td>
                    <td class="team-col">${team}</td>
                    <td class="progress-cell">${progress}</td>
                    <td class="target-cell">${target}</td>
                    <td>${statusBtn}</td>
                    <td class="action-col"><div class="actions">
                        ${IS_LEADER ? `<button type="button" class="icon-btn has-count" data-act="team" data-prod="${esc(job.prod)}" title="${hasTeam ? 'Kelola tim' : 'Tugaskan karyawan'}" aria-label="Kelola tim ${esc(job.work)}">👥<span class="count">${job.team.length}</span></button>` : ''}
                        ${IS_LEADER ? `<button type="button" class="icon-btn" data-act="edit" data-prod="${esc(job.prod)}" title="Edit pekerjaan" aria-label="Edit pekerjaan ${esc(job.work)}">✎</button>` : ''}
                        <button type="button" class="icon-btn" data-act="history" data-prod="${esc(job.prod)}" title="Riwayat status" aria-label="Riwayat status ${esc(job.work)}">🕒</button>
                    </div></td>
                </tr>`;
            };
            $('tableBody').innerHTML = window.Grouping ? Grouping.build(rows, 11, { row: rowHtml }) : rows.map(rowHtml).join('');
        }
        $('resultCount').textContent = `Menampilkan ${rows.length} dari ${dayJobs.length} pekerjaan` + (proc ? ` · proses ${proc}` : '');
    }

    /* ================= RIWAYAT STATUS PER JOB ================= */
    function openHistory(job) {
        $('historyJobInfo').textContent = `Prod. Order ${job.prod} · ${job.work} · ${job.so}`;
        if (window.LOG_LAZY) S.fetchLogFor(job.prod);
        const entries = S.logFor(job.prod);
        $('historyList').innerHTML = entries.length ? entries.map(S.histItem).join('')
            : '<div class="history-empty">Belum ada riwayat status untuk pekerjaan ini.</div>';
        $('historyModal').classList.add('show');
        $('closeHistoryModal').focus();
    }
    const closeHistory = () => $('historyModal').classList.remove('show');
    $('closeHistoryModal').addEventListener('click', closeHistory);
    $('historyModal').addEventListener('click', e => { if (e.target === $('historyModal')) closeHistory(); });

    /* ================= POPUP PROGRESS (1 bar per job / tim) ================= */
    let pJob = null, pMode = '', pIssue = '';

    function paint(range, bubble, v) {
        const pos = `calc(${v}% + ${(11 - v * 0.22).toFixed(2)}px)`;
        range.style.setProperty('--p', pos);
        bubble.style.left = pos;
        bubble.textContent = `${v}%`;
    }
    const paintSlider = v => paint($('progressRange'), $('sliderBubble'), v);

    function syncProgress() {
        if (!pJob) return;
        document.querySelectorAll('.pc-btn').forEach(b => {
            const on = b.dataset.mode === pMode;
            b.classList.toggle('selected', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            if (b.dataset.mode === 'PJK') {
                b.textContent = pJob.pjk ? 'Cabut PJK' : 'PJK';
                b.disabled = !pJob.pjk && pJob.status === 'Done';   /* pekerjaan selesai tidak bisa dijadikan PJK */
            }
        });
        const pjkOff = pMode === 'PJK' && !!pJob.pjk;   /* PJK sudah aktif: tombol berubah jadi "Cabut PJK", cukup alasan opsional */
        if ($('pIssueTitle')) { $('pIssueTitle').hidden = pjkOff; $('pIssueGroup').hidden = pjkOff; }
        document.querySelectorAll('.m5-opt').forEach(b => b.classList.toggle('selected', b.dataset.val === pIssue));

        $('progressRange').disabled = !!pMode || !pJob.team.length;
        $('progressReasonBox').hidden = !pMode;
        if (pMode) {
            $('progressReasonLabel').textContent = pjkOff ? 'Alasan pencabutan PJK (opsional)' : `Alasan ${MODE[pMode].noun}`;
            $('progressReason').placeholder = pjkOff ? 'Boleh dikosongkan...' : `Tulis alasan kenapa pekerjaan ${MODE[pMode].adj}...`;
        }
        const v = Number($('progressRange').value);
        const short = !pMode && S.belowTarget(pJob, v);
        $('shortBox').hidden = !short;
        $('targetNote').textContent = !pJob.team.length ? 'Belum ada tim, progres belum bisa diubah. Kamu tetap bisa memilih Tunda atau Batalkan.' : pJob.target == null ? '' : `Target rencana: ${pJob.target}%${short ? ' · progres masih di bawah target, jenis masalah dan alasan wajib diisi.' : ''}`;
        $('saveProgressBtn').disabled = pMode ? false : v === pJob.progress;
        $('saveProgressBtn').textContent = pMode ? (pjkOff ? 'Cabut PJK' : `Simpan ${MODE[pMode].noun}`) : 'Simpan progres';
    }

    const isLocked = job => !IS_LEADER && !!job.locked && !S.isHeld(job);
    function openProgress(job) {
        if (S.isHeld(job)) { openReason(job); return; }
        if (isLocked(job)) { toast('Progres sudah diunggah dan terkunci. Minta Leader untuk mengubahnya.'); return; }
        pJob = job; pMode = ''; pIssue = '';
        $('progressModalTitle').textContent = job.work;
        $('progressJobInfo').textContent = `Prod. Order ${job.prod} · ${job.team.length ? 'Tim: ' + job.team.map(p => p.name).join(', ') : 'Belum ada tim'}`;
        $('progressBadge').textContent = stLabel(job.status);
        $('progressBadge').className = `status ${statusClass(job.status)}`;
        $('progressRange').value = job.progress;
        paintSlider(job.progress);
        $('progressReason').value = '';
        $('shortReason').value = '';
        $('progressError').textContent = '';
        syncProgress();
        $('progressModal').classList.add('show');
        $('progressRange').focus();
    }
    function closeProgress() { $('progressModal').classList.remove('show'); pJob = null; pMode = ''; pIssue = ''; }

    document.querySelectorAll('.pc-btn').forEach(btn => btn.addEventListener('click', () => {
        if (!pJob) return;
        pMode = pMode === btn.dataset.mode ? '' : btn.dataset.mode;
        pIssue = '';   /* pilihan jenis masalah dimulai dari kosong tiap ganti mode */
        $('progressError').textContent = '';
        if (pMode) { $('progressRange').value = pJob.progress; paintSlider(pJob.progress); }
        syncProgress();
    }));
    document.querySelectorAll('.m5-opt').forEach(btn => btn.addEventListener('click', () => {
        pIssue = btn.dataset.val;
        $('progressError').textContent = '';
        syncProgress();
    }));
    $('progressRange').addEventListener('input', () => { paintSlider(Number($('progressRange').value)); syncProgress(); });
    $('progressReason').addEventListener('input', () => { $('progressError').textContent = ''; });
    $('shortReason').addEventListener('input', () => { $('progressError').textContent = ''; });

    $('saveProgressBtn').addEventListener('click', () => {
        if (pJob && pMode === 'Cancel' && pIssue && $('progressReason').value.trim()) {
            Konfirmasi.tanya({ judul: 'Batalkan pekerjaan ini?', pesan: `Pekerjaan ${pJob.prod} akan dibatalkan. Hanya Leader yang bisa mengaktifkannya kembali.`, ok: 'Ya, batalkan', batal: 'Tidak', bahaya: true, ikon: '✕' })
                .then(ya => { if (ya) saveProgress(); });
            return;
        }
        saveProgress();
    });
    function saveProgress() {
        if (!pJob) return;
        const prod = pJob.prod;

        if (pMode === 'PJK') {
            const off = !!pJob.pjk;
            const reason = $('progressReason').value.trim();
            if (!off && !pIssue) { $('progressError').textContent = 'Pilih jenis masalah (Manusia, Material, Metode, Mesin, Lingkungan).'; return; }
            if (!off && !reason) { $('progressError').textContent = 'Alasan PJK wajib diisi.'; $('progressReason').focus(); return; }
            const res = S.setPjk(prod, !off, off ? '' : pIssue, reason);
            if (!res.ok) { $('progressError').textContent = res.error; return; }
            toast(off ? 'PJK dicabut.' : `Pekerjaan dijadikan PJK (${isLabel(pIssue)}).`);
        } else if (pMode) {
            if (!pIssue) { $('progressError').textContent = 'Pilih jenis masalah (Manusia, Material, Metode, Mesin, Lingkungan).'; return; }
            const reason = $('progressReason').value.trim();
            if (!reason) { $('progressError').textContent = `Alasan ${MODE[pMode].noun} wajib diisi.`; $('progressReason').focus(); return; }
            const res = S.hold(prod, pMode, pIssue, reason, ACTOR, ROLE);
            if (!res.ok) { $('progressError').textContent = res.error; return; }
            toast(`Pekerjaan ${MODE[pMode].adj} (${isLabel(pIssue)}).`);
        } else {
            const v = Number($('progressRange').value);
            const why = $('shortReason').value.trim();
            const below = S.belowTarget(pJob, v);
            if (below && !pIssue) { $('progressError').textContent = `Progres di bawah target ${pJob.target}%. Pilih jenis masalah (Manusia, Material, Metode, Mesin, Lingkungan).`; return; }
            if (below && !why) { $('progressError').textContent = `Progres di bawah target ${pJob.target}%. Alasan wajib diisi.`; $('shortReason').focus(); return; }
            const res = S.setProgress(prod, v, ACTOR, ROLE, why, below ? pIssue : '');
            if (!res.ok) { $('progressError').textContent = res.error; return; }
            toast(`Progres pekerjaan menjadi ${v}%.`);
        }
        closeProgress();
        render();
    }
    $('closeProgressModal').addEventListener('click', closeProgress);
    $('progressModal').addEventListener('click', e => { if (e.target === $('progressModal')) closeProgress(); });

    /* ================= POPUP ALASAN PENDING / CANCEL ================= */
    let rJob = null;
    function openReason(job) {
        rJob = job;
        const pending = job.status === 'Pending';
        $('reasonIcon').textContent = pending ? '⚠️' : '📄';
        $('reasonIcon').className = 'modal-icon ' + (pending ? 'pending' : 'cancel');
        $('reasonTitle').textContent = MODE[pending ? 'Pending' : 'Cancel'].title;
        $('reasonWork').textContent = job.work;
        $('reasonEmployee').textContent = `Prod. Order ${job.prod} · ${job.team.map(p => p.name).join(', ')}`;
        $('reasonTime').textContent = `${job.holdTime || '—'} · ${S.fmtDate(job.date)} · Progres ${job.progress}%`;
        $('reasonIssue').innerHTML = job.issue ? `<span class="issue-tag i-${esc(job.issue)}">${esc(isLabel(job.issue))}</span>` : '<span class="team-empty">—</span>';
        $('reasonCopy').textContent = job.reason || 'Belum ada alasan yang ditambahkan.';
        $('reasonCopy').className = 'reason-copy ' + (pending ? 'pending' : 'cancel');
        $('reasonLockNote').hidden = IS_LEADER;
        $('reactivateBtn').disabled = !IS_LEADER;
        $('reasonModal').classList.add('show');
        $('closeReason').focus();
    }
    function closeReason() { $('reasonModal').classList.remove('show'); rJob = null; }

    $('reactivateBtn').addEventListener('click', () => {
        if (!rJob) return;
        if (!IS_LEADER) { toast('Hanya Leader yang dapat mengaktifkan kembali.'); return; }
        const job = rJob;
        closeReason();
        LeaderTools.openReactivate(job, () => render());
    });
    $('closeReason').addEventListener('click', closeReason);
    $('reasonModal').addEventListener('click', e => { if (e.target === $('reasonModal')) closeReason(); });

    /* ================= KELOLA TIM (Leader) ================= */
    let tJob = null;
    function renderTeam() {
        if (!tJob) return;
        tJob = S.findJob(tJob.prod);
        $('teamJobInfo').textContent = `Prod. Order ${tJob.prod} · ${tJob.work} · ${tJob.so}`;
        $('assignedEmployees').innerHTML = tJob.team.length
            ? tJob.team.map(p => `
                <div class="team-member-row">
                    <div><div class="team-member-name">${esc(p.name)}</div><div class="team-member-id">${esc(p.id)}</div></div>
                    <button type="button" class="team-remove-btn" data-remove="${esc(p.id)}">Lepas dari pekerjaan</button>
                </div>`).join('')
            : '<div class="team-note" style="margin-top:0">Belum ada karyawan yang ditugaskan. Pilih karyawan di bawah lalu klik Tambahkan.</div>';

        const free = S.employees().filter(e => !tJob.team.some(p => p.id === e.nik));
        $('employeeSelect').innerHTML = '<option value="">Pilih karyawan...</option>' +
            free.map(e => `<option value="${esc(e.nik)}">${esc(e.name)} (${esc(e.nik)})${e.bagian ? ' · ' + esc(e.bagian) : ''}</option>`).join('');
        $('addEmployeeBtn').disabled = !free.length;
    }
    function openTeam(job) { tJob = job; renderTeam(); if ($('teamNikInput')) $('teamNikInput').value = ''; $('teamModal').classList.add('show'); $('closeTeamModal').focus(); }
    function closeTeam() { $('teamModal').classList.remove('show'); tJob = null; render(); }

    if (IS_LEADER) {
        $('assignedEmployees').addEventListener('click', e => {
            const btn = e.target.closest('[data-remove]');
            if (!btn || !tJob) return;
            const person = tJob.team.find(p => p.id === btn.dataset.remove);
            const prod = tJob.prod, rid = btn.dataset.remove;
            Konfirmasi.tanya({ judul: 'Lepas karyawan dari pekerjaan?', pesan: person ? `${person.name} (${person.id}) akan dilepas dari pekerjaan ini.` : '', ok: 'Ya, lepas', bahaya: true, ikon: '👤' }).then(ya => {
                if (!ya) return;
                S.removeMember(prod, rid);
                if (tJob) renderTeam();
                render();
                if (person) toast(`${person.name} dilepas dari pekerjaan.`);
            });
        });
        $('addEmployeeBtn').addEventListener('click', () => {
            if (!tJob) return;
            const id = $('employeeSelect').value;
            if (!id) { toast('Pilih karyawan terlebih dahulu.'); return; }
            const emp = S.employees().find(x => x.nik === id);
            if (!emp) return;
            const res = S.addMember(tJob.prod, { id: emp.nik, name: emp.name });
            if (!res.ok) { toast(res.error); return; }
            renderTeam(); render();
            toast(`${emp.name} ditambahkan ke tim.`);
        });
        /* Tambah anggota lewat NIK: ketik (atau alat scan USB / Bluetooth, yang mengetik NIK lalu Enter),
           atau kamera lewat tombol "Scan barcode". Mengembalikan 'ok' atau pesan penolakan (format NikScanner). */
        function addByNik(code) {
            const nik = String(code || '').trim();
            if (!tJob) return 'Tidak ada pekerjaan yang sedang dibuka.';
            if (!nik) return 'NIK masih kosong.';
            const emp = S.employees().find(x => x.nik.toLowerCase() === nik.toLowerCase());
            if (!emp) return `NIK ${nik} tidak ditemukan di data karyawan.`;
            if (tJob.team.some(p => p.id === emp.nik)) return `${emp.name} (${emp.nik}) sudah ada di tim.`;
            const res = S.addMember(tJob.prod, { id: emp.nik, name: emp.name });
            if (!res.ok) return res.error;
            renderTeam(); render();
            return 'ok';
        }
        $('teamNikInput').addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const code = $('teamNikInput').value.trim();
            const res = addByNik(code);
            if (res === 'ok') { $('teamNikInput').value = ''; toast(`NIK ${code} ditambahkan ke tim.`); } else toast(res);
        });
        $('teamScanBtn').addEventListener('click', () => {
            if (!tJob) return;
            window.NikScanner.open(code => addByNik(code));
        });
        $('closeTeamModal').addEventListener('click', closeTeam);
        $('teamModal').addEventListener('click', e => { if (e.target === $('teamModal')) closeTeam(); });
    }

    /* ================= TARGET PLAN (hanya Leader) ================= */
    let gJob = null;
    function openTarget(job) {
        gJob = job;
        $('targetJobInfo').textContent = `Prod. Order ${job.prod} · ${job.work} · Progres sekarang ${job.progress}%`;
        const v = job.target == null ? 100 : job.target;
        $('targetRange').value = v; paint($('targetRange'), $('targetBubble'), v);
        $('targetError').textContent = '';
        $('targetModal').classList.add('show');
        $('targetRange').focus();
    }
    function closeTarget() { $('targetModal').classList.remove('show'); gJob = null; }
    if (IS_LEADER) {
        $('targetRange').addEventListener('input', () => paint($('targetRange'), $('targetBubble'), Number($('targetRange').value)));
        $('saveTargetBtn').addEventListener('click', () => {
            if (!gJob) return;
            const v = Number($('targetRange').value);
            const res = S.setTarget(gJob.prod, v, ACTOR, ROLE);
            if (!res.ok) { $('targetError').textContent = res.error; return; }
            closeTarget(); render(); toast(`Target rencana diatur ke ${v}%.`);
        });
        $('clearTarget').addEventListener('click', () => {
            if (!gJob) return;
            Konfirmasi.tanya({ judul: 'Hapus target rencana?', pesan: 'Target rencana pekerjaan ini akan dihapus.', ok: 'Ya, hapus', bahaya: true, ikon: '🎯' }).then(ya => {
                if (!ya || !gJob) return;
                const res = S.setTarget(gJob.prod, null, ACTOR, ROLE);
                if (!res.ok) { $('targetError').textContent = res.error; return; }
                closeTarget(); render(); toast('Target rencana dihapus.');
            });
        });
        $('closeTargetModal').addEventListener('click', closeTarget);
        $('targetModal').addEventListener('click', e => { if (e.target === $('targetModal')) closeTarget(); });
    }

    /* ================= FORM TAMBAH JOB MANUAL (hanya Leader/Superadmin; halaman Public tidak punya form ini) ================= */
    let manualPeople = [];
    if ($('manualForm')) {
    const fillNikList = () => {
        $('nikList').innerHTML = S.employees().map(p => `<option value="${esc(p.nik)}">${esc(p.name)}</option>`).join('');
    };
    function renderChips() {
        $('nikChips').innerHTML = manualPeople.map(p => `
            <span class="nik-chip">${esc(p.name)} <small>${esc(p.id)}</small>
            <button type="button" data-rm-nik="${esc(p.id)}" aria-label="Hapus ${esc(p.name)}">×</button></span>`).join('');
        $('mTeamCount').textContent = manualPeople.length ? `${manualPeople.length} karyawan` : '';
    }
    function commitNik() {
        const tokens = $('mNik').value.split(/[,;\s]+/).map(t => t.trim()).filter(Boolean);
        const failed = [];
        const emps = S.employees();
        tokens.forEach(t => {
            const p = emps.find(e => e.nik.toLowerCase() === t.toLowerCase());
            if (!p) { failed.push(t); return; }
            if (!manualPeople.some(x => x.id === p.nik)) manualPeople.push({ id: p.nik, name: p.name });
        });
        $('mNik').value = failed.join(', ');
        renderChips();
        if (failed.length) {
            $('manualError').textContent = `NIK ${failed.join(', ')} tidak ditemukan. ${IS_LEADER ? 'Tambahkan dulu di halaman Karyawan, atau' : 'Minta Leader menambahkannya di halaman Karyawan, atau'} hapus dari kolom NIK.`;
            return false;
        }
        return true;
    }
    $('addNikBtn').addEventListener('click', () => { $('manualError').textContent = ''; if (commitNik()) $('mNik').focus(); });
    $('mNik').addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ',' || (e.key === 'Tab' && !e.shiftKey && $('mNik').value.trim())) { e.preventDefault(); $('manualError').textContent = ''; commitNik(); $('mNik').focus(); }
    });
    /* Alat scan USB / Bluetooth (seperti kasir minimarket) bekerja sebagai keyboard: mengetik NIK sangat cepat lalu Enter.
       - Kalau kursor ada di kolom NIK: sudah ditangani handler Enter di atas.
       - Kalau kursor TIDAK di kolom isian mana pun: rangkaian ketikan cepat + Enter dianggap hasil scan dan NIK-nya ditambahkan ke daftar. */
    (function () {
        let buf = '', lastAt = 0;
        document.addEventListener('keydown', e => {
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            const t = e.target;
            if (t && t.closest && t.closest('input,textarea,select,[contenteditable="true"]')) { buf = ''; return; }
            if (document.querySelector('.modal-backdrop.show, .nks.show')) { buf = ''; return; }
            const now = Date.now();
            if (e.key === 'Enter') {
                const code = buf.trim(); buf = '';
                if (code.length >= 3 && now - lastAt < 120) {
                    e.preventDefault();
                    $('mNik').value = code;
                    $('manualError').textContent = '';
                    const before = manualPeople.length;
                    if (commitNik()) {
                        const p = manualPeople[manualPeople.length - 1];
                        toast(manualPeople.length > before && p ? `✓ ${p.name} (${p.id}) ditambahkan ke form Tambah Pekerjaan.` : `NIK ${code} sudah ada di daftar.`);
                    } else toast(`NIK ${code} tidak ditemukan di data karyawan.`);
                }
                return;
            }
            if (e.key.length === 1) { if (now - lastAt > 80) buf = ''; buf += e.key; lastAt = now; }
        });
    })();

    $('scanNikBtn').addEventListener('click', () => {
        $('manualError').textContent = '';
        window.NikScanner.open(code => {
            const nik = String(code).trim();
            const p = S.employees().find(e => e.nik.toLowerCase() === nik.toLowerCase());
            if (!p) return `NIK ${nik} tidak ditemukan di data karyawan.`;
            if (manualPeople.some(x => x.id === p.nik)) return `${p.name} (${p.nik}) sudah ada di daftar.`;
            manualPeople.push({ id: p.nik, name: p.name });
            renderChips();
            return 'ok';
        });
    });
    $('nikChips').addEventListener('click', e => {
        const b = e.target.closest('[data-rm-nik]'); if (!b) return;
        manualPeople = manualPeople.filter(p => p.id !== b.dataset.rmNik); renderChips();
    });
    $('manProdBtn').addEventListener('click', () => { $('mProd').value = S.nextManualProd(); $('manualError').textContent = ''; $('mWork').focus(); });
    $('manualForm').addEventListener('input', () => { $('manualError').textContent = ''; });

    /* Pilihan proses berupa tombol; <select id="mProses"> (tersembunyi) tetap jadi sumber nilainya, daftar tombol dibuat dari opsinya. */
    $('prosesPills').innerHTML = [...$('mProses').options].filter(o => o.value).map(o =>
        `<button type="button" class="mf-pill" data-val="${esc(o.value)}" aria-pressed="false">${esc(o.textContent)}</button>`).join('');
    function syncProses() {
        document.querySelectorAll('#prosesPills .mf-pill').forEach(b => {
            const on = b.dataset.val === $('mProses').value;
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }
    $('prosesPills').addEventListener('click', e => {
        const b = e.target.closest('.mf-pill');
        if (!b) return;
        $('mProses').value = $('mProses').value === b.dataset.val ? '' : b.dataset.val;
        $('manualError').textContent = '';
        syncProses();
    });
    if (window.WO_PROC) $('mProses').value = window.WO_PROC;   /* halaman per proses: proses terpilih otomatis */
    syncProses();

    /* jumlah: tombol − / + (minimal 1) */
    const stepQty = d => { $('mQty').value = Math.max(1, (Math.floor(Number($('mQty').value)) || 1) + d); $('manualError').textContent = ''; };
    $('mQtyMinus').addEventListener('click', () => stepQty(-1));
    $('mQtyPlus').addEventListener('click', () => stepQty(1));

    /* kosongkan semua isian form */
    $('mResetBtn').addEventListener('click', () => {
        $('manualForm').reset(); $('mQty').value = 1; $('mProses').value = window.WO_PROC || '';
        manualPeople = []; renderChips(); syncProses();
        $('manualError').textContent = '';
        $('mProd').focus();
    });

    $('manualForm').addEventListener('submit', e => {
        e.preventDefault();
        const prod = $('mProd').value.trim();
        const material = $('mMaterial').value.trim();
        const so = $('mSo').value.trim();
        const work = $('mWork').value.trim().replace(/\s+/g, ' ');
        const qty = Math.floor(Number($('mQty').value));
        const fail = m => { $('manualError').textContent = m; };

        if (!prod) { fail('Prod. Order wajib diisi. Untuk pekerjaan tanpa picklist, tekan tombol MAN.'); return; }
        const proses = $('mProses').value;
        if (!proses) { fail('Proses wajib dipilih (Rangka, Cetak, dst.).'); return; }
        if (!work) { fail('Pekerjaan wajib diisi.'); return; }
        if (!qty || qty < 1) { fail('Jumlah minimal 1.'); return; }
        if (!commitNik()) return;

        const res = S.addJob({ prod, material, so, work, proses, qty: `${qty} pc${qty > 1 ? 's' : ''}`, team: manualPeople, pjk: $('mPjk').checked }, ACTOR, ROLE);
        if (!res.ok) { fail(res.error); return; }

        const n = manualPeople.length;
        $('manualForm').reset(); $('mQty').value = 1; $('mProses').value = window.WO_PROC || '';
        manualPeople = []; renderChips(); syncProses();
        $('dateFilter').value = S.today(); $('searchInput').value = ''; $('statusFilter').value = 'all'; if ($('pjkFilter')) $('pjkFilter').value = 'all';
        render();
        const saved = res.job && res.job.prod;
        const otherProc = window.WO_PROC && proses !== window.WO_PROC;
        if (saved && saved.toLowerCase() !== prod.toLowerCase()) {
            // nomor MAN_ yang tampil di kotak sudah keburu dipakai orang lain: server otomatis memberi nomor berikutnya
            toast(`Nomor ${prod} sudah dipakai orang lain, pekerjaan disimpan sebagai ${saved}.`);
        } else if (otherProc) {
            toast(`Pekerjaan ditambahkan ke proses ${proses}. Buka menu ${proses} untuk melihatnya.`);
        } else {
            toast(n ? `Pekerjaan ditambahkan dan ditugaskan ke ${n} karyawan.` : 'Pekerjaan ditambahkan. Belum ada karyawan yang ditugaskan.');
        }
    });
        fillNikList();
    }

    /* ================= EVENT UMUM ================= */
    if (window.Grouping) Grouping.bind($('tableBody'));
    $('tableBody').addEventListener('click', e => {
        const btn = e.target.closest('[data-act]');
        if (!btn) return;
        const job = S.findJob(btn.dataset.prod);
        if (!job) return;
        const act = btn.dataset.act;
        if (act === 'team') openTeam(job);
        if (act === 'history') openHistory(job);
        if (act === 'progress') openProgress(job);
        if (act === 'target' && IS_LEADER) openTarget(job);
        if (act === 'reason') openReason(job);
        if (act === 'edit' && IS_LEADER) LeaderTools.openEdit(job, () => render());
        if (act === 'detail' && IS_LEADER) loadDetail(btn, job);
    });

    /* Tombol "Tampilkan detail": tanya SAP untuk SATU Prod. Order ini saja, lalu simpan hasilnya di pekerjaan. */
    async function loadDetail(btn, job) {
        btn.disabled = true;
        btn.textContent = 'Memuat…';
        const res = await S.loadDetail(job.prod);   /* server bertanya ke SAP lalu menyimpan hasilnya di database */
        if (!res.ok) {
            toast(res.error);
            btn.disabled = false;
            btn.textContent = 'Tampilkan detail';
            return;
        }
        toast('Detail dimuat dari SAP.');
        render();
    }

    if (window.DashStats && $('procPanel')) {
        DashStats.mount($('procPanel'), {
            onTab: () => render(),
            onStatus: st => { $('statusFilter').value = st === 'all' ? 'all' : st; render(); $('tableBody').scrollIntoView({ behavior: 'smooth', block: 'start' }); },
            onSearch: q => { $('searchInput').value = q; render(); $('tableBody').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        });
    }
    ['input', 'change'].forEach(ev => {
        $('searchInput').addEventListener(ev, render);
        $('statusFilter').addEventListener(ev, render);
        if ($('pjkFilter')) $('pjkFilter').addEventListener(ev, render);
        $('dateFilter').addEventListener(ev, render);
    });
    if (IS_LEADER && $('exportBtn')) $('exportBtn').addEventListener('click', () => LeaderTools.exportPlan(shownRows, $('dateFilter').value));
    $('clearDate').addEventListener('click', () => { $('dateFilter').value = ''; render(); });

    $('toggleBtn').addEventListener('click', () => {
        if (window.innerWidth <= 650) app.classList.toggle('mobile-open'); else app.classList.toggle('collapsed');
    });
    $('overlay').addEventListener('click', () => app.classList.remove('mobile-open'));

    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (document.querySelector('.nks.show')) return;   /* Escape menutup pemindai dulu, bukan popup di belakangnya */
        if ($('reasonModal').classList.contains('show')) closeReason();
        if ($('progressModal').classList.contains('show')) closeProgress();
        if ($('historyModal').classList.contains('show')) closeHistory();
        if (IS_LEADER && $('teamModal').classList.contains('show')) closeTeam();
        if (IS_LEADER && $('targetModal').classList.contains('show')) closeTarget();
    });

    $('logoutBtn').addEventListener('click', () => {
        Konfirmasi.keluar(() => Auth.logout());
    });

    /* Sinkron bila data diubah di tab/halaman lain */
    window.addEventListener('storage', e => { if (e.key === S.KEYS.jobs || e.key === S.KEYS.log) render(); });
    window.addEventListener('pageshow', render);

    $('dateFilter').value = S.today();      /* halaman selalu dibuka di hari ini */
    if ($('mProses') && window.WO_PROC) $('mProses').value = window.WO_PROC;   /* form tambah: proses terisi sesuai halaman */
    render();

    /* Layar dibiarkan menyala berjam-jam (mis. TV): lewat tengah malam, tanggal ikut pindah ke hari baru.
       Hanya kalau filter tanggalnya belum diubah manual. */
    let shownDay = S.today();
    setInterval(() => {
        const t = S.today();
        if (t === shownDay) return;
        if ($('dateFilter').value === shownDay) { $('dateFilter').value = t; render(); }
        shownDay = t;
    }, 30000);
})();