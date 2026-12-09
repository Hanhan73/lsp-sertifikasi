@extends('layouts.app')
@section('title', 'Koreksi Jadwal')
@section('page-title', 'Koreksi Data · Jadwal')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@php $s = $schedule; @endphp

@section('content')

<a href="{{ route('super-admin.koreksi.index', ['q' => $s->id]) }}" class="btn btn-sm btn-link px-0 mb-2">
    <i class="bi bi-arrow-left"></i> Kembali ke pencarian
</a>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
            <div>
                <h5 class="mb-0">Jadwal #{{ $s->id }} · {{ $s->assessment_date?->translatedFormat('l, d F Y') }}</h5>
                <div class="text-muted small">Surat tugas {{ $s->sk_number ?? '-' }}</div>
            </div>
            <span class="badge bg-{{ $s->approval_status_badge }} align-self-start fs-6">{{ $s->approval_status_label }}</span>
        </div>
        <div class="row small g-2">
            <div class="col-md-3"><span class="text-muted">TUK</span><br>{{ $s->tuk?->name ?? '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Skema</span><br>{{ $s->skema?->name ?? '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Asesor</span><br>{{ $s->asesor?->nama ?? '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Waktu & lokasi</span><br>{{ substr((string) $s->start_time, 0, 5) }}–{{ substr((string) $s->end_time, 0, 5) }} · {{ $s->location_display }}</div>
            <div class="col-md-12"><span class="text-muted">Asesi ({{ $s->asesmens->count() }})</span><br>
                @forelse($s->asesmens as $a)
                    <a href="{{ route('super-admin.koreksi.asesi', $a) }}" class="badge bg-light text-dark border text-decoration-none fw-normal">{{ $a->full_name }}</a>
                @empty - @endforelse
            </div>
        </div>
    </div>
</div>

@if($s->isCancelled())
<div class="alert alert-dark">
    <i class="bi bi-x-octagon me-1"></i>
    Dibatalkan {{ $s->cancelled_at?->format('d/m/Y H:i') }} oleh {{ $s->cancelledBy?->name ?? '-' }}.
    <div class="small mt-1">Alasan: {{ $s->cancel_reason }}</div>
</div>
@elseif(!$cek->boleh())
<div class="alert alert-warning">
    <div class="fw-semibold mb-1"><i class="bi bi-lock me-1"></i>Jadwal ini tidak bisa dikoreksi:</div>
    <ul class="mb-0 small">@foreach($cek->tolak as $t)<li>{{ $t }}</li>@endforeach</ul>
</div>
@else
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Ubah tanggal, jam, atau lokasi</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Ubah jadwal yang sudah disetujui">
                    <input type="hidden" name="aksi" value="ubah_jadwal">
                    <input type="hidden" name="schedule_id" value="{{ $s->id }}">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Tanggal</label>
                            <input type="date" name="assessment_date" class="form-control form-control-sm" value="{{ $s->assessment_date?->toDateString() }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Mulai</label>
                            <input type="time" name="start_time" class="form-control form-control-sm" value="{{ substr((string) $s->start_time, 0, 5) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Selesai</label>
                            <input type="time" name="end_time" class="form-control form-control-sm" value="{{ substr((string) $s->end_time, 0, 5) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Jenis lokasi</label>
                            <select name="location_type" class="form-select form-select-sm">
                                <option value="offline" @selected(!$s->isOnline())>Offline</option>
                                <option value="online" @selected($s->isOnline())>Online</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small mb-1">Lokasi</label>
                            <input type="text" name="location" class="form-control form-control-sm" value="{{ $s->location }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1">Link meeting (bila online)</label>
                            <input type="url" name="meeting_link" class="form-control form-control-sm" value="{{ $s->meeting_link }}">
                        </div>
                    </div>
                    <div class="form-text my-2">Tidak kembali ke antrean Direktur. Surat tugas dibuat ulang dengan nomor yang sama.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100 border-danger">
            <div class="card-header bg-white fw-semibold text-danger">Batalkan jadwal</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Batalkan jadwal">
                    <input type="hidden" name="aksi" value="batal_jadwal">
                    <input type="hidden" name="schedule_id" value="{{ $s->id }}">
                    <p class="small mb-2">
                        Semua asesi dikeluarkan dan kembali ke antrean penjadwalan. Jadwal tidak dihapus, dan nomor surat tugasnya
                        tetap tercatat supaya tidak dipakai ulang.
                    </p>
                    <button class="btn btn-sm btn-outline-danger">Pratinjau pembatalan</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

@endsection

@push('scripts')
@include('super-admin.koreksi._js')
@endpush
