@extends('layouts.app')
@section('title', 'Koreksi Data')
@section('page-title', 'Koreksi Data')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<div class="alert alert-light border small mb-3">
    <i class="bi bi-info-circle me-1"></i>
    Untuk membetulkan data yang tidak bisa diubah dari menu biasa: ganti skema, jenis, atau batch asesi,
    membuka kembali dokumen, mengeluarkan asesi dari jadwal, serta mengubah atau membatalkan jadwal yang sudah disetujui.
    Setiap koreksi wajib diberi alasan dan tercatat di <a href="{{ route('super-admin.audit.index') }}">Audit Log</a>.
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" class="d-flex gap-2">
            <input type="text" name="q" value="{{ $q }}" class="form-control" autofocus
                placeholder="Nama, email, atau NIK asesi · nomor surat tugas, ID jadwal, atau nama TUK">
            <button class="btn btn-primary"><i class="bi bi-search"></i> Cari</button>
        </form>
    </div>
</div>

@if(mb_strlen($q) >= 2)
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Asesi <span class="badge bg-secondary">{{ $asesis->count() }}</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Nama</th><th>Email</th><th>Jenis</th><th>Skema</th><th>TUK</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($asesis as $a)
                <tr>
                    <td>{{ $a->full_name ?? $a->user?->name }} @if($a->isDummy())<span class="badge bg-info">Simulasi</span>@endif</td>
                    <td class="small">{{ $a->user?->email ?? $a->email }}</td>
                    <td>{{ $a->is_collective ? 'Kolektif' : 'Mandiri' }}</td>
                    <td class="small">{{ $a->skema?->name ?? '-' }}</td>
                    <td class="small">{{ $a->tuk?->name ?? '-' }}</td>
                    <td><span class="badge bg-{{ $a->status_badge }}">{{ $a->status_label }}</span></td>
                    <td class="text-end"><a href="{{ route('super-admin.koreksi.asesi', $a) }}" class="btn btn-sm btn-outline-primary">Koreksi</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">Tidak ada asesi yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold">Jadwal disetujui / dibatalkan <span class="badge bg-secondary">{{ $jadwals->count() }}</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>ID</th><th>Tanggal</th><th>No. Surat Tugas</th><th>TUK</th><th>Skema</th><th>Asesor</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($jadwals as $s)
                <tr>
                    <td>#{{ $s->id }}</td>
                    <td>{{ $s->assessment_date?->format('d/m/Y') }}</td>
                    <td class="small">{{ $s->sk_number ?? '-' }}</td>
                    <td class="small">{{ $s->tuk?->name ?? '-' }}</td>
                    <td class="small">{{ $s->skema?->name ?? '-' }}</td>
                    <td class="small">{{ $s->asesor?->nama ?? '-' }}</td>
                    <td><span class="badge bg-{{ $s->approval_status_badge }}">{{ $s->approval_status_label }}</span></td>
                    <td class="text-end"><a href="{{ route('super-admin.koreksi.jadwal', $s) }}" class="btn btn-sm btn-outline-primary">Koreksi</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-3">Tidak ada jadwal yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@endsection
