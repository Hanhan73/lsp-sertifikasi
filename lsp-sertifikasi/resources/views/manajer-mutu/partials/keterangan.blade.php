{{-- Kategori (Direktori Dokumen) atau badge status (MUK, Skema, Pedoman). Butuh $dok. --}}
@if($dok->kategoriMaster)
    <span class="badge bg-light text-dark border">{{ $dok->kategoriMaster->nama }}</span>
@elseif($dok->status)
    @include('manajer-mutu.partials.status-badge', ['status' => $dok->status])
@else
    <span class="text-muted">-</span>
@endif
