@extends('layouts.app')

@section('title', 'Beranda Leader')
@section('nav', 'dashboard')

@push('head')
<link rel="stylesheet" href="@v('assets/pages/leader-dashboard.css')">
<link rel="stylesheet" href="@v('assets/dash-stats.css')">
<link rel="stylesheet" href="@v('assets/dash-home.css')">
@endpush

@section('modals')
<div class="team-toast" id="teamToast" role="status" aria-live="polite"></div>
@endsection

@section('topbar')
<span class="crumb">Leader / <strong>Beranda</strong></span>
@endsection

@section('content')
        <section class="content dh">
            <div class="heading">
                <div>
                    <h1>Beranda</h1>
                    <p>Pilih proses untuk membuka tabel perintah kerjanya.</p>
                </div>
                <div class="heading-side">
                    <a class="hbtn primary" href="/leader/wo/full?tambah=1">＋ Tambah Pekerjaan</a>
                    <a class="hbtn ghost" href="/leader/scan">⌕ Scan picklist</a>
                </div>
            </div>

            <div class="ds-head"><h3>Menu</h3></div>
            @include('partials.proc-menu', ['current' => null, 'compact' => false])

            <div class="ds-head dh-head">
                <h3>Ringkasan · Semua Proses</h3>
                <label class="dh-date">
                    <span id="dhInfo"></span>
                    <input id="dateFilter" type="date" aria-label="Tanggal ringkasan">
                    <button type="button" class="clear-btn" id="clearDate" title="Tampilkan semua tanggal" aria-label="Tampilkan semua tanggal">✕</button>
                </label>
            </div>
            <div class="dh-kpis" id="dhKpis"></div>

            <div class="ds-card ds-wide" id="dhStatus"></div>

            <div class="ds-card" id="dhProc"></div>
        </section>
@include('partials.footer')
@endsection

@push('scripts')
<script src="@v('assets/picklist-data.js')"></script>
<script src="@v('assets/sim-data.js')"></script>
<script src="@v('assets/store.js')"></script>
<script src="@v('assets/dash-home.js')"></script>
<script src="@v('assets/auth.js')"></script>
<script src="@v('assets/mobile-menu.js')"></script>
@endpush
