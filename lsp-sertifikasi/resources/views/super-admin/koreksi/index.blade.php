@extends('layouts.app')
@section('title', 'Koreksi Data')
@section('page-title', 'Koreksi Data')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<div class="alert alert-light border small mb-3">
    <i class="bi bi-info-circle me-1"></i>
    Untuk membetulkan data yang tidak bisa diubah dari menu biasa: ganti skema, jenis, atau batch asesi, keluarkan peserta yang tidak jadi ikut dari batch, ganti TUK satu batch,
    membuka kembali dokumen, mengeluarkan asesi dari jadwal, serta mengubah atau membatalkan jadwal yang sudah disetujui.
    Setiap koreksi wajib diberi alasan dan tercatat di <a href="{{ route('super-admin.audit.index') }}">Audit Log</a>.
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" class="d-flex gap-2">
            <input type="text" name="q" value="{{ $q }}" class="form-control" autofocus
                placeholder="Nama, email, atau NIK asesi · ID batch, instansi · nomor surat tugas, ID jadwal, atau nama TUK">
            <button class="btn btn-primary"><i class="bi bi-search"></i> Cari</button>
        </form>
    </div>
</div>

@if($tanpaBatch->isNotEmpty())
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">
        Peserta kolektif tanpa batch <span class="badge bg-warning text-dark">{{ $tanpaBatch->count() }}</span>
        <div class="small text-muted fw-normal">Dikeluarkan dari batch, datanya tetap ada. Buka "Koreksi" → Pindah batch untuk memasukkan ke batch lain.</div>
    </div>
    <div class="table-responsive" style="max-height: 320px; overflow:auto">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Nama</th><th>TUK</th><th>Skema</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach($tanpaBatch as $a)
                <tr>
                    <td>{{ $a->full_name ?? $a->user?->name }}</td>
                    <td class="small">{{ $a->tuk?->name ?? '-' }}</td>
                    <td class="small">{{ $a->skema?->name ?? '-' }}</td>
                    <td><span class="badge bg-{{ $a->status_badge }}">{{ $a->status_label }}</span></td>
                    <td class="text-end"><a href="{{ route('super-admin.koreksi.asesi', $a) }}" class="btn btn-sm btn-outline-primary">Koreksi</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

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

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Batch kolektif <span class="badge bg-secondary">{{ $batches->count() }}</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Batch</th><th>TUK</th><th>Skema</th><th class="text-center">Peserta</th><th class="text-center">Masih Terdaftar</th><th></th></tr></thead>
            <tbody>
            @forelse($batches as $b)
                <tr>
                    <td class="small">{{ $b->collective_batch_id }}</td>
                    <td class="small">{{ $b->tuk_nama }}</td>
                    <td class="small">{{ $b->skema_nama }}</td>
                    <td class="text-center">{{ $b->jumlah }}</td>
                    <td class="text-center">{{ $b->terdaftar }}</td>
                    <td class="text-end"><a href="{{ route('super-admin.koreksi.batch', $b->collective_batch_id) }}" class="btn btn-sm btn-outline-primary">Koreksi</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">Tidak ada batch yang cocok.</td></tr>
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
