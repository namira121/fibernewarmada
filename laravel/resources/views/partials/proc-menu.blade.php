{{-- Menu proses (8 tombol). Di dashboard tampil besar, di halaman work order tampil ringkas ($compact) dengan tombol aktif ($current). --}}
@php
    $pmRole = auth()->user()->role ?? 'public';
    $pmBase = request()->getBasePath() . ($pmRole === 'public' ? '/public' : '/leader');
@endphp
@once
    @include('partials.proc-icons')
@endonce
<nav class="pm{{ !empty($compact) ? ' pm-compact' : '' }}" aria-label="Menu proses">
    @foreach (\App\Http\Controllers\PageController::PROSES as $slug => $label)
        <a class="pm-btn{{ ($current ?? null) === $slug ? ' on' : '' }}" href="{{ $pmBase }}/wo/{{ $slug }}"@if (($current ?? null) === $slug) aria-current="page"@endif><span class="pm-ico c-{{ $slug }}" aria-hidden="true"><svg viewBox="0 0 24 24"><use href="#ic-{{ $slug }}"/></svg></span><span class="pm-lbl">{{ $label }}</span></a>
    @endforeach
</nav>
