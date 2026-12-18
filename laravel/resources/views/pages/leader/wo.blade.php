@extends('layouts.app')

@section('title', 'Perintah Kerja ' . $label)
@section('nav', 'dashboard')

@push('head')
<link rel="stylesheet" href="@v('assets/pages/leader-dashboard.css')">
<link rel="stylesheet" href="@v('assets/dash-stats.css')">
<link rel="stylesheet" href="@v('assets/dash-home.css')">
<link rel="stylesheet" href="@v('assets/grouping.css')">
@endpush

@section('modals')
@verbatim
<!-- MODAL RIWAYAT STATUS PER JOB -->
    <div class="modal-backdrop" id="historyModal" role="dialog" aria-modal="true" aria-labelledby="historyModalTitle">
        <section class="history-modal">
            <div class="team-modal-header"><h2 class="team-modal-title" id="historyModalTitle">Riwayat Status</h2></div>
            <div class="team-modal-subtitle" id="historyJobInfo"></div>
            <div class="history-list" id="historyList"></div>
            <div class="team-modal-actions"><button type="button" class="team-cancel-btn" id="closeHistoryModal">Tutup</button></div>
        </section>
    </div>
    
    <!-- MODAL KELOLA TIM (tanpa alasan) -->
    <div class="modal-backdrop" id="teamModal" role="dialog" aria-modal="true" aria-labelledby="teamModalTitle">
        <section class="team-modal">
            <div class="team-modal-header"><h2 class="team-modal-title" id="teamModalTitle">Kelola Tim Pengerja</h2></div>
            <div class="team-modal-subtitle" id="teamJobInfo"></div>
            <div class="team-section-title">Karyawan dalam tim</div>
            <div id="assignedEmployees"></div>
            <div class="team-section-title">Tambah karyawan</div>
            <div class="team-add-row">
                <select id="employeeSelect" aria-label="Pilih karyawan untuk ditambahkan"><option value="">Pilih karyawan...</option></select>
                <button type="button" class="team-add-btn" id="addEmployeeBtn">＋ Tambahkan</button>
            </div>
            <div class="team-add-row" style="margin-top:8px">
                <input id="teamNikInput" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Ketik atau scan NIK, lalu tekan Enter" aria-label="NIK karyawan">
                <button type="button" class="team-add-btn scan" id="teamScanBtn" title="Scan barcode NIK karyawan" aria-label="Scan barcode NIK karyawan">▮▯▮ Scan barcode</button>
            </div>
            <div class="team-note">Tim memakai satu progress bar yang sama untuk seluruh anggota. Menambah atau melepas anggota langsung diterapkan tanpa alasan.</div>
            <div class="team-modal-actions"><button type="button" class="team-cancel-btn" id="closeTeamModal">Tutup</button></div>
        </section>
    </div>
    <!-- MODAL TARGET RENCANA (khusus Leader) -->
    <div class="modal-backdrop" id="targetModal" role="dialog" aria-modal="true" aria-labelledby="targetTitle">
        <section class="status-modal">
            <h2 class="team-modal-title" id="targetTitle">Target rencana</h2>
            <p class="pc-sub" id="targetJobInfo"></p>
            <div class="slider-wrap">
                <div class="slider-bubble" id="targetBubble">100%</div>
                <input type="range" class="progress-range" id="targetRange" min="0" max="100" step="5" value="100" aria-label="Target progres">
            </div>
            <div class="slider-scale"><span>0%</span><span>50%</span><span>100%</span></div>
            <div class="status-error" id="targetError" role="alert"></div>
            <div class="pc-foot">
                <div class="pc-left"><button type="button" class="team-cancel-btn" id="clearTarget" style="padding:13px 18px;font-size:13px">Hapus target</button></div>
                <div class="pc-right">
                    <button type="button" class="team-cancel-btn" id="closeTargetModal" style="padding:13px 18px;font-size:13px">Batal</button>
                    <button type="button" class="pc-save" id="saveTargetBtn">Simpan target</button>
                </div>
            </div>
        </section>
    </div>
    <!-- MODAL PROGRESS (1 bar untuk 1 job / 1 tim) -->
    <div class="modal-backdrop" id="progressModal" role="dialog" aria-modal="true" aria-labelledby="progressModalTitle">
        <section class="status-modal">
            <div class="pc-head">
                <h2 class="team-modal-title" id="progressModalTitle">Nama pekerjaan</h2>
                <span class="status s-planning" id="progressBadge">Direncanakan</span>
            </div>
            <p class="pc-sub" id="progressJobInfo"></p>

            <div class="slider-wrap">
                <div class="slider-bubble" id="sliderBubble">0%</div>
                <input type="range" class="progress-range" id="progressRange" min="0" max="100" step="5" value="0" aria-label="Persentase progres">
            </div>
            <div class="slider-scale"><span>0%</span><span>50%</span><span>100%</span></div>
            <p class="pc-sub" id="targetNote" style="margin-top:12px"></p>
            <div class="pc-reason" id="shortBox" hidden>
                <div class="team-section-title">Jenis masalah</div>
                <div class="m5" role="group" aria-label="Jenis masalah belum mencapai target">
                    <button type="button" class="m5-opt" data-val="Man">Manusia</button>
                    <button type="button" class="m5-opt" data-val="Material">Material</button>
                    <button type="button" class="m5-opt" data-val="Method">Metode</button>
                    <button type="button" class="m5-opt" data-val="Machine">Mesin</button>
                    <button type="button" class="m5-opt" data-val="Environment">Lingkungan</button>
                </div>
                <div class="team-section-title">Alasan belum mencapai target</div>
                <textarea class="status-textarea" id="shortReason" placeholder="Tulis kenapa progres belum mencapai target rencana..."></textarea>
            </div>

            <div class="pc-reason" id="progressReasonBox" hidden>
                <div class="team-section-title" id="pIssueTitle">Jenis masalah</div>
                <div class="m5" id="pIssueGroup" role="group" aria-label="Jenis masalah">
                    <button type="button" class="m5-opt" data-val="Man">Manusia</button>
                    <button type="button" class="m5-opt" data-val="Material">Material</button>
                    <button type="button" class="m5-opt" data-val="Method">Metode</button>
                    <button type="button" class="m5-opt" data-val="Machine">Mesin</button>
                    <button type="button" class="m5-opt" data-val="Environment">Lingkungan</button>
                </div>
                <div class="team-section-title" id="progressReasonLabel">Alasan</div>
                <textarea class="status-textarea" id="progressReason" aria-labelledby="progressReasonLabel"></textarea>
            </div>
            <div class="status-error" id="progressError" role="alert"></div>

            <div class="pc-foot">
                <div class="pc-left">
                    <button type="button" class="pc-btn" data-mode="Pending" aria-pressed="false">Tunda</button>
                    <button type="button" class="pc-btn" data-mode="Cancel" aria-pressed="false">Batalkan</button>
                    <button type="button" class="pc-btn" data-mode="PJK" aria-pressed="false" title="Tandai sebagai kerja lembur (PJK)">PJK</button>
                </div>
                <div class="pc-right">
                    <button type="button" class="team-cancel-btn" id="closeProgressModal" style="padding:13px 18px;font-size:13px">Batal</button>
                    <button type="button" class="pc-save" id="saveProgressBtn" disabled>Simpan progres</button>
                </div>
            </div>
        </section>
    </div>

    <div class="team-toast" id="teamToast" role="status" aria-live="polite"></div>

    <!-- POPUP ALASAN DITUNDA / DIBATALKAN -->
    <div class="modal-backdrop" id="reasonModal" role="dialog" aria-modal="true" aria-labelledby="reasonTitle">
        <section class="reason-modal">
            <div class="modal-title-row">
                <div class="modal-icon" id="reasonIcon">⚠️</div>
                <h2 class="modal-title" id="reasonTitle">Alasan Ditunda</h2>
            </div>
            <div class="reason-job">
                <div class="reason-gear">⚙</div>
                <div>
                    <div class="reason-job-name" id="reasonWork">Nama pekerjaan</div>
                    <div class="reason-meta"><span id="reasonEmployee"></span><br><span id="reasonTime"></span></div>
                </div>
            </div>
            <div class="reason-issue"><div class="reason-label">Jenis masalah</div><div id="reasonIssue"></div></div>
            <div class="reason-label">Alasan</div>
            <div class="reason-copy" id="reasonCopy"></div>
            <div class="lock-note" id="reasonLockNote" hidden><span>🔒</span><span>Pekerjaan yang ditunda atau dibatalkan hanya dapat diaktifkan kembali oleh Leader.</span></div>
            <div class="modal-actions">
                <button class="modal-close" id="closeReason">Kembali</button>
                <button class="reason-action reactivate" id="reactivateBtn" type="button" >↻ Aktifkan kembali</button>
            </div>
        </section>
    </div>
@endverbatim
@endsection

@section('topbar')
<span class="crumb">Leader / Beranda / <strong>{{ $label }}</strong></span>
@endsection

@section('content')
        <section class="content">
            <div class="heading">
                <div>
                    <a class="hbtn ghost back-btn" href="{{ request()->getBasePath() }}/leader/dashboard" title="Kembali ke Beranda" aria-label="Kembali ke Beranda">← Kembali</a>
                    <h1>Perintah Kerja · {{ $label }}</h1>
                    <p>{{ $proc === '' ? 'Semua pekerjaan dari semua proses.' : 'Pekerjaan proses ' . $label . '.' }}</p>
                </div>
                <div class="heading-side">
                    <button type="button" class="hbtn ghost" id="exportBtn" title="Ekspor nama, proses, dan target ke Excel">⇩ Ekspor Excel</button>
                    <a class="hbtn primary" href="/leader/scan">⌕ Scan picklist</a>
                </div>
            </div>

            @include('partials.proc-menu', ['current' => $slug, 'compact' => true])

@verbatim
            <!-- FORM TAMBAH JOB MANUAL -->
            <section class="manual-card" aria-labelledby="manualTitle">
                <h2 class="manual-title" id="manualTitle">Tambah Pekerjaan</h2>
                <form id="manualForm" novalidate autocomplete="off">
                    <div class="mf">
                        <div class="mf-col">
                            <!-- 1. DATA PEKERJAAN -->
                            <div class="mf-sec">
                                <div class="mf-head"><span class="mf-num">1</span><div><h3>Data pekerjaan</h3><p>Nomor Prod. Order, nama pekerjaan, dan prosesnya.</p></div></div>
                                <div class="mf-grid">
                                    <div class="mf-f s5">
                                        <label for="mProd">Prod. Order <span class="req">*</span></label>
                                        <div class="nik-row"><input id="mProd" placeholder="400155497 / MAN_0001"><button type="button" class="nik-add mf-man" id="manProdBtn" title="Pekerjaan tanpa picklist: isi nomor MAN_ berikutnya" aria-label="Isi nomor MAN berikutnya">MAN</button></div>
                                        <small class="mf-help">Tekan MAN kalau pekerjaan tidak punya picklist.</small>
                                    </div>
                                    <div class="mf-f s7">
                                        <label for="mWork">Nama pekerjaan</label>
                                        <input id="mWork" placeholder="Contoh: Cetak insert step DPN IAMI">
                                    </div>
                                    <div class="mf-f s12">
                                        <span class="mf-label" id="mProsesLabel">Proses <span class="req">*</span></span>
                                        <div class="mf-pills" id="prosesPills" role="group" aria-labelledby="mProsesLabel"></div>
                                        <select id="mProses" hidden aria-hidden="true" tabindex="-1"><option value="">Pilih proses…</option><option>Rangka</option><option>Cetak</option><option>Cutting &amp; Pembenahan</option><option>Setting &amp; Cropping</option><option>Finishing</option><option>Moulding</option><option>Repair</option></select>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. RINCIAN -->
                            <div class="mf-sec">
                                <div class="mf-head"><span class="mf-num">2</span><div><h3>Rincian</h3><p>Opsional. Bisa dilengkapi nanti lewat tombol “Tampilkan detail” dari SAP.</p></div></div>
                                <div class="mf-grid">
                                    <div class="mf-f s4"><label for="mMaterial">No. Material</label><input id="mMaterial" placeholder="181020601"></div>
                                    <div class="mf-f s4"><label for="mSo">No. SO</label><input id="mSo" placeholder="BB30064-26"></div>
                                    <div class="mf-f s4">
                                        <label for="mQty">Jumlah</label>
                                        <div class="mf-step">
                                            <button type="button" id="mQtyMinus" aria-label="Kurangi jumlah">−</button>
                                            <input id="mQty" type="number" min="1" value="1" inputmode="numeric">
                                            <button type="button" id="mQtyPlus" aria-label="Tambah jumlah">+</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mf-col">
                            <!-- 3. TIM PENGERJA -->
                            <div class="mf-sec">
                                <div class="mf-head"><span class="mf-num">3</span><div><h3>Tim pengerja</h3><p>Ketik NIK lalu Enter, atau scan barcode karyawan.</p></div><span class="mf-count" id="mTeamCount"></span></div>
                                <div class="mf-f">
                                    <label for="mNik">NIK karyawan</label>
                                    <div class="nik-row">
                                        <input id="mNik" list="nikList" placeholder="WN0007">
                                        <button type="button" class="nik-add" id="addNikBtn" title="Tambahkan NIK ke tim" aria-label="Tambahkan NIK ke daftar">＋</button>
                                        <button type="button" class="nik-add nik-scan" id="scanNikBtn" title="Scan barcode NIK karyawan" aria-label="Scan barcode NIK karyawan">▮▯▮ Scan</button>
                                    </div>
                                </div>
                                <div class="nik-chips" id="nikChips" aria-label="Karyawan yang akan ditugaskan"></div>
                            </div>

                            <!-- OPSI PJK -->
                            <label class="mf-pjk" for="mPjk">
                                <span class="mf-pjk-txt"><strong>PJK · Kerja lembur</strong><span>Pekerjaan diberi label PJK. Hanya terlihat oleh Leader dan Admin Utama.</span></span>
                                <input type="checkbox" id="mPjk" role="switch">
                            </label>
                        </div>
                    </div>

                    <div class="mf-foot">
                        <div class="manual-msg">
                            <div class="status-error" id="manualError" role="alert"></div>
                            <div class="m-hint"><span class="req">*</span> wajib diisi. Tim boleh dikosongkan dan ditugaskan nanti.</div>
                        </div>
                        <div class="mf-actions">
                            <button type="button" class="mf-reset" id="mResetBtn">Kosongkan</button>
                            <button type="submit" class="manual-submit">＋ Tambah ke daftar</button>
                        </div>
                    </div>
                </form>
                <datalist id="nikList"></datalist>
            </section>

            <!-- FILTER -->
            <div class="filters">
                <label class="field">
                    <span>▦</span>
                    <input id="dateFilter" type="date" aria-label="Filter tanggal">
                    <button type="button" class="clear-btn" id="clearDate" title="Hapus filter tanggal" aria-label="Hapus filter tanggal">✕</button>
                </label>
                <label class="field"><span>⌕</span>
                    <input id="searchInput" type="search" placeholder="Cari prod. order, pekerjaan, atau karyawan..." aria-label="Cari">
                </label>
                <label class="field"><span>☷</span>
                    <select id="statusFilter" aria-label="Filter status">
                        <option value="all">Semua Status</option>
                        <option value="On progress">Berjalan</option><option value="Done">Selesai</option><option value="Planning">Direncanakan</option><option value="Pending">Ditunda</option><option value="Cancel">Dibatalkan</option>
                    </select>
                </label>
                <label class="field"><span>◆</span>
                    <select id="pjkFilter" aria-label="Filter PJK">
                        <option value="all">Semua Pekerjaan</option>
                        <option value="pjk">Hanya PJK</option>
                        <option value="non">Bukan PJK</option>
                    </select>
                </label>
            </div>

            <div class="table-card">
                <div class="table-scroll">
                    <table>
                        <thead><tr>
                            <th>Prod. Order</th><th>No. Material</th><th>Deskripsi Material</th><th>Pekerjaan</th><th>No. SO</th><th>Jumlah</th>
                            <th>Tim Pengerja</th><th>Progres</th><th>Target Rencana</th><th>Status</th><th>Aksi</th>
                        </tr></thead>
                        <tbody id="tableBody"></tbody>
                    </table>
                </div>
                <div class="table-footer"><span id="resultCount">Menampilkan 0 pekerjaan</span></div>
            </div>
        </section>

@endverbatim
@include('partials.footer')
@include('partials.manual-collapse')
@endsection

@push('scripts')
<script>window.LOG_LAZY = true;</script>
<script>window.WO_PROC = @json($proc);</script>
<script src="@v('assets/picklist-data.js')"></script>
<script src="@v('assets/sim-data.js')"></script>
<script src="@v('assets/store.js')"></script>
<script src="@v('assets/leader-tools.js')"></script>
@verbatim
<script>window.DASH_ROLE = 'Leader';</script>
@endverbatim
<script src="@v('assets/nik-scanner.js')"></script>
<script src="@v('assets/grouping.js')"></script>
<script src="@v('assets/dashboard.js')"></script>
<script src="@v('assets/auth.js')"></script>
<script src="@v('assets/mobile-menu.js')"></script>
@endpush
