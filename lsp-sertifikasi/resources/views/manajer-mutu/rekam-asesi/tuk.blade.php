@extends('layouts.app')
@section('title', $tuk->name . ' — Rekaman Asesmen')
@section('page-title', 'Rekaman Asesmen')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@section('content')

@include('manajer-mutu.rekam-asesi._header', ['judul' => $tuk->name, 'jejak' => [$tuk->name => null],
    'keterangan' => 'Pilih batch, atau Mandiri untuk asesi yang mendaftar sendiri.'])

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-6 col-md-5">
                <label class="form-label small fw-semibold mb-1" for="skema_id">Skema</label>
                <select id="skema_id" name="skema_id" class="form-select form-select-sm">
                    <option value="">Semua skema</option>
                    @foreach($skemas as $s)
                    <option value="{{ $s->id }}" @selected($filter['skema_id'] === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-3 col-md-2">
                <label class="form-label small fw-semibold mb-1" for="tahun">Tahun</label>
                <select id="tahun" name="tahun" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach($tahunList as $t)
                    <option value="{{ $t }}" @selected($filter['tahun'] === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-1">
                <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Terapkan</button>
                @if($filter['skema_id'] || $filter['tahun'])
                <a href="{{ route('manajer-mutu.rekam-asesi.tuk', $tuk) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-collection me-1"></i>Batch</div>
    <div class="list-group list-group-flush">
        @forelse($batches as $b)
        <a href="{{ route('manajer-mutu.rekam-asesi.batch', [$tuk, $b['id']]) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>
                <span class="fw-semibold">{{ $b['id'] }}</span>
                <span class="text-muted small d-block">{{ $b['skema'] }}</span>
            </span>
            <span class="small text-muted">
                {{ $b['tanggal'] ? 'Ujikom ' . $b['tanggal']->translatedFormat('d M Y') : 'Belum dijadwalkan' }} ·
                <strong class="text-dark">{{ $b['jumlah'] }} asesi</strong><i class="bi bi-chevron-right ms-1"></i>
            </span>
        </a>
        @empty
        <div class="list-group-item text-muted">Tidak ada batch{{ $filter['skema_id'] || $filter['tahun'] ? ' untuk filter ini' : '' }}.</div>
        @endforelse

        <a href="{{ route('manajer-mutu.rekam-asesi.mandiri', $tuk) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center bg-light">
            <span class="fw-semibold"><i class="bi bi-person me-1"></i>Mandiri</span>
            <span class="small text-muted"><strong class="text-dark">{{ $mandiri }} asesi</strong><i class="bi bi-chevron-right ms-1"></i></span>
        </a>
    </div>
</div>

@endsection
