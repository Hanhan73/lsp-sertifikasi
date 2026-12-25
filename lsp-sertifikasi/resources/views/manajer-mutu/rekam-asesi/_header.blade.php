{{-- Judul halaman + jejak posisi Rekaman Asesmen. $jejak = [label => url|null]. --}}
<div class="mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small mb-2">
            <li class="breadcrumb-item"><a href="{{ route('manajer-mutu.rekam-asesi.index') }}">Rekaman Asesmen</a></li>
            @foreach($jejak ?? [] as $label => $url)
            <li class="breadcrumb-item {{ $url ? '' : 'active' }}" @if(!$url) aria-current="page" @endif>
                @if($url)<a href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif
            </li>
            @endforeach
        </ol>
    </nav>
    <h4 class="fw-bold mb-1"><i class="bi bi-person-lines-fill text-primary me-2"></i>{{ $judul }}</h4>
    <p class="text-muted mb-0 small">{{ $keterangan ?? 'Dokumen asesmen asesi untuk audit dan surveilans. Hanya untuk dilihat.' }}</p>
</div>
