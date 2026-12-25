@extends('layouts.app')
@section('title', 'Rekaman Asesmen — SMM')
@section('page-title', 'Rekaman Asesmen')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@section('content')

@include('manajer-mutu.rekam-asesi._header', ['judul' => 'Rekaman Asesmen', 'jejak' => []])

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1" for="cari">Cari asesi</label>
                <input type="search" id="cari" name="q" value="{{ $cari }}" class="form-control form-control-sm" placeholder="Nama atau NIK (minimal 2 huruf)">
            </div>
            <div class="col-auto d-flex gap-1">
                <button class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Cari</button>
                @if($cari !== '')
                <a href="{{ route('manajer-mutu.rekam-asesi.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

@if($cari !== '')
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Hasil pencarian "{{ $cari }}"</div>
    <div class="list-group list-group-flush small">
        @forelse($hasilCari as $a)
        <a class="list-group-item list-group-item-action d-flex justify-content-between flex-wrap gap-2"
           href="{{ $a->is_collective ? route('manajer-mutu.rekam-asesi.batch', [$a->tuk_id, $a->collective_batch_id]) : route('manajer-mutu.rekam-asesi.mandiri', $a->tuk_id) }}#asesi-{{ $a->id }}">
            <span class="fw-semibold">{{ $a->full_name }}</span>
            <span class="text-muted">{{ $a->tuk?->name ?? '-' }} · {{ $a->is_collective ? 'Batch ' . $a->collective_batch_id : 'Mandiri' }} · {{ $a->skema?->name ?? '-' }}</span>
        </a>
        @empty
        <div class="list-group-item text-muted">{{ mb_strlen($cari) < 2 ? 'Ketik minimal 2 huruf.' : 'Tidak ada asesi yang cocok.' }}</div>
        @endforelse
    </div>
</div>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-building me-1"></i>Pilih TUK</div>
    <div class="list-group list-group-flush">
        @forelse($tuks as $tuk)
        @php $n = $perTuk[$tuk->id]; @endphp
        <a href="{{ route('manajer-mutu.rekam-asesi.tuk', $tuk) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><span class="fw-semibold">{{ $tuk->name }}</span> <span class="text-muted small">{{ $tuk->code }}</span></span>
            <span class="small text-muted">
                {{ (int) $n->batch }} batch · {{ (int) $n->mandiri }} mandiri · <strong class="text-dark">{{ (int) $n->asesi }} asesi</strong>
                <i class="bi bi-chevron-right ms-1"></i>
            </span>
        </a>
        @empty
        <div class="list-group-item text-muted text-center py-4">Belum ada asesi.</div>
        @endforelse
    </div>
</div>

@endsection
