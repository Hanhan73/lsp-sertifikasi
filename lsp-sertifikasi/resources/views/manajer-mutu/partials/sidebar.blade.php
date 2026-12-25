@php
    $route      = Route::currentRouteName();
    $jenisAktif = request()->route('jenis');
@endphp

<div class="sidebar-divider"><span>Sistem Manajemen Mutu</span></div>

<a href="{{ route('manajer-mutu.dashboard') }}"
    class="nav-link {{ $route === 'manajer-mutu.dashboard' ? 'active' : '' }}">
    <i class="bi bi-speedometer2"></i> Dashboard
</a>

<div class="sidebar-divider"><span>Direktori</span></div>

@foreach(\App\Models\DokumenManajerMutu::jenisGrup('direktori') as $key => $item)
<a href="{{ \App\Models\DokumenManajerMutu::urlJenis($key) }}"
    title="{{ $item['keterangan'] }}"
    class="nav-link {{ (Str::startsWith($route, 'manajer-mutu.dokumen.') && $jenisAktif === $key)
        || ($key === 'dokumen' && Str::startsWith($route, 'manajer-mutu.kategori.'))
        || ($key === 'muk' && Str::startsWith($route, 'manajer-mutu.muk.')) ? 'active' : '' }}">
    <i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}
</a>
@endforeach

<div class="sidebar-divider"><span>Audit &amp; Surveilans</span></div>

@foreach(\App\Models\DokumenManajerMutu::jenisGrup('audit') as $key => $item)
<a href="{{ \App\Models\DokumenManajerMutu::urlJenis($key) }}"
    title="{{ $item['keterangan'] }}"
    class="nav-link {{ Str::startsWith($route, 'manajer-mutu.dokumen.') && $jenisAktif === $key ? 'active' : '' }}">
    <i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}
</a>
@endforeach

<a href="{{ route('manajer-mutu.audit-mutu') }}"
    class="nav-link {{ $route === 'manajer-mutu.audit-mutu' ? 'active' : '' }}">
    <i class="bi bi-clipboard2-check"></i> Audit Mutu Internal
</a>

<a href="{{ route('manajer-mutu.rekam-asesi.index') }}"
    class="nav-link {{ Str::startsWith($route, 'manajer-mutu.rekam-asesi.') ? 'active' : '' }}">
    <i class="bi bi-person-lines-fill"></i> Rekaman Asesmen
</a>

<a href="{{ route('manajer-mutu.surveilans.index') }}"
    class="nav-link {{ Str::startsWith($route, 'manajer-mutu.surveilans.') ? 'active' : '' }}">
    <i class="bi bi-clipboard-data"></i> Rekap Surveillance Asesi
</a>
