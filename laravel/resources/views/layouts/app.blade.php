{{-- Kerangka halaman setelah login (Leader, Public, Admin): head bersama + sidebar + topbar.
     Tiap halaman mengisi: title, nav (menu aktif), page (opsional), modals, topbar, content, dan stack head/scripts. --}}
@php
    $page = trim($__env->yieldContent('page'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
@include('layouts.head')
<title>@yield('title') - Fiber Workboard</title>
@stack('head')
</head>
<body{!! $page !== '' ? ' data-page="' . e($page) . '"' : '' !!}>
<div class="app" id="app">

    @include('partials.sidebar')

    <div class="mobile-overlay" id="overlay"></div>

    @yield('modals')

    <main class="main">
        <header class="topbar">@yield('topbar')@include('partials.profile')</header>
        @yield('content')
    </main>
</div>

<script src="@v('assets/confirm-dialog.js')"></script>
@stack('scripts')
</body>
</html>
