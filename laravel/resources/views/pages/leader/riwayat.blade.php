@extends('layouts.app')

@section('title', 'Riwayat')
@section('nav', 'riwayat')

@push('head')
<link rel="stylesheet" href="@v('assets/pages/leader-riwayat.css')">
<link rel="stylesheet" href="@v('assets/grouping.css')">
@endpush

@section('modals')
@verbatim
<div class="team-toast" id="teamToast" role="status" aria-live="polite"></div>
    <div class="modal-backdrop" id="historyModal" role="dialog" aria-modal="true" aria-labelledby="historyModalTitle">
        <section class="history-modal">
            <div class="team-modal-header"><h2 class="team-modal-title" id="historyModalTitle">Riwayat Status</h2></div>
            <div class="team-modal-subtitle" id="historyJobInfo"></div>
            <div class="history-list" id="historyList"></div>
            <div class="team-modal-actions"><button type="button" class="team-cancel-btn" id="closeHistoryModal">Tutup</button></div>
        </section>
    </div>
@endverbatim
@endsection

@section('topbar')
@verbatim
<span class="crumb">Leader / <strong>Riwayat</strong></span>
@endverbatim
@endsection

@section('content')
@verbatim
        <section class="content">
            <div class="heading">
                <div>
                    <h1>Riwayat</h1>
                    <p>Satu baris per lembar picklist; lembar dengan Prod. Order sama dikelompokkan, klik barisnya untuk membuka atau menutup. Klik tombol riwayat untuk melihat perubahan status, alasan, serta alasan belum mencapai target.</p>
                </div>
                <div class="heading-side">
                    <button type="button" class="hbtn primary" id="exportBtn" title="Ekspor nama karyawan, proses, dan target sesuai filter yang tampil">⇩ Ekspor Excel</button>
                </div>
            </div>

            <div class="hist-sum" id="sumRow"></div>

            <div class="hist-filters">
                <label class="field"><span>▦</span><input id="dateFilter" type="date" aria-label="Filter tanggal"></label>
                <label class="field"><span>⌕</span><input id="searchInput" type="search" placeholder="Cari SO, prod. order, material, proses..." aria-label="Cari"></label>
                <label class="field"><span>☷</span>
                    <select id="statusFilter" aria-label="Filter status">
                        <option value="all">Semua Status</option>
                        <option value="On progress">Berjalan</option><option value="Done">Selesai</option><option value="Pending">Ditunda</option><option value="Cancel">Dibatalkan</option>
                    </select>
                </label>
                <label class="field"><span>◆</span>
                    <select id="pjkFilter" aria-label="Filter PJK">
                        <option value="all">Semua Pekerjaan</option>
                        <option value="pjk">Hanya PJK</option>
                        <option value="non">Bukan PJK</option>
                    </select>
                </label>
                <label class="field"><span>⚑</span>
                    <select id="issueFilter" aria-label="Filter masalah">
                        <option value="all">Semua Masalah</option>
                        <option value="Man">Manusia</option><option value="Material">Material</option><option value="Method">Metode</option><option value="Machine">Mesin</option><option value="Environment">Lingkungan</option>
                    </select>
                </label>
                <button type="button" class="reset-btn" id="resetFilter">Atur ulang</button>
            </div>

            <div class="table-card">
                <div class="table-scroll">
                    <table style="min-width:1400px">
                        <thead><tr>
                            <th>No. SO</th><th>Prod. Order</th><th>No. Material</th><th>Deskripsi Material</th><th>Proses</th><th>Status</th><th>Masalah</th><th>Progres</th><th>Riwayat perubahan status</th><th>Aksi</th>
                        </tr></thead>
                        <tbody id="tableBody"></tbody>
                    </table>
                </div>
                <div class="table-footer"><span id="resultCount"></span></div>
            </div>
        </section>
        
@endverbatim
@include('partials.footer')
@verbatim
    
@endverbatim
@endsection

@push('scripts')
<script src="@v('assets/picklist-data.js')"></script>
<script src="@v('assets/sim-data.js')"></script>
<script src="@v('assets/store.js')"></script>
<script src="@v('assets/leader-tools.js')"></script>
<script src="@v('assets/history.js')"></script>
<script src="@v('assets/grouping.js')"></script>
<script src="@v('assets/pages/leader-riwayat.js')"></script>
<script src="@v('assets/auth.js')"></script>
<script src="@v('assets/mobile-menu.js')"></script>
@endpush
