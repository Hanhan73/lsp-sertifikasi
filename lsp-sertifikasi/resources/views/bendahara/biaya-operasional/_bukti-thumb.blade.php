{{--
    Thumbnail bukti (gambar → <img>, PDF → ikon). Klik membuka file di tab baru.
    Variabel: $url, $isPdf (bool), $title, $size ('sm' untuk tabel | 'lg' untuk halaman edit)
--}}
@php $lg = ($size ?? 'sm') === 'lg'; @endphp
<a href="{{ $url }}" target="_blank" rel="noopener" title="{{ $title }}">
    @if($isPdf)
        @if($lg)
        <span class="d-inline-flex align-items-center gap-2 border rounded px-3 py-2 text-danger">
            <i class="bi bi-file-earmark-pdf-fill fs-3"></i>
            <span class="small text-dark">Lihat PDF</span>
        </span>
        @else
        <span class="d-inline-flex align-items-center justify-content-center border rounded text-danger"
              style="width:44px;height:44px;">
            <i class="bi bi-file-earmark-pdf-fill fs-4"></i>
        </span>
        @endif
    @else
        <img src="{{ $url }}" alt="{{ $title }}"
             style="{{ $lg ? 'max-height:140px;border-radius:6px;' : 'width:44px;height:44px;object-fit:cover;border-radius:4px;' }}border:1px solid #dee2e6;">
    @endif
</a>
