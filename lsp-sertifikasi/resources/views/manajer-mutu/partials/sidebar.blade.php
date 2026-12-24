@php
    $route      = Route::currentRouteName();
    $jenisAktif = request()->route('jenis');
@endphp

<a href="{{ route('manajer-mutu.dashboard') }}"
    class="nav-link {{ $route === 'manajer-mutu.dashboard' ? 'active' : '' }}">
    <i class="bi bi-speedometer2"></i> Dashboard
</a>

<div class="sidebar-divider"><span>Dokumen</span></div>

@foreach(\App\Models\DokumenManajerMutu::JENIS as $key => $item)
<a href="{{ route('manajer-mutu.dokumen.index', $key) }}"
    class="nav-link {{ Str::startsWith($route, 'manajer-mutu.dokumen.') && $jenisAktif === $key ? 'active' : '' }}">
    <i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}
</a>
@endforeach

<div class="sidebar-divider"><span>Audit</span></div>

<a href="{{ route('manajer-mutu.audit-mutu') }}"
    class="nav-link {{ $route === 'manajer-mutu.audit-mutu' ? 'active' : '' }}">
    <i class="bi bi-clipboard2-check"></i> Audit Mutu
</a>
