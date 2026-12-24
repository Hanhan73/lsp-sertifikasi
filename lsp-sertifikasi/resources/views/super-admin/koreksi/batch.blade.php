@extends('layouts.app')
@section('title', 'Koreksi Batch')
@section('page-title', 'Koreksi Data · Batch Kolektif')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@php
    // Sama dengan aturan di KoreksiDataService::cekKeluarkanBatch (server tetap memeriksa ulang)
    $bisaHapus = $anggota->filter(fn ($a) => in_array($a->status, \App\Services\KoreksiDataService::STATUS_BOLEH_KELUAR, true)
        && !$a->schedule_id && blank($a->result) && $a->payments->isEmpty());
    $terdaftar = $bisaHapus->where('status', 'registered');
    $tukSekarang = $anggota->map(fn ($a) => $a->tuk?->name ?? '-')->unique();
    $perStatus = $anggota->groupBy('status');
@endphp

@section('content')

<a href="{{ route('super-admin.koreksi.index', ['q' => $batchId]) }}" class="btn btn-sm btn-link px-0 mb-2">
    <i class="bi bi-arrow-left"></i> Kembali ke pencarian
</a>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <h5 class="mb-1">Batch {{ $batchId }}</h5>
        <div class="row small g-2">
            <div class="col-md-4"><span class="text-muted">TUK</span><br>{{ $tukSekarang->implode(', ') }}</div>
            <div class="col-md-4"><span class="text-muted">Skema</span><br>{{ $anggota->first()->skema?->name ?? '-' }}</div>
            <div class="col-md-4"><span class="text-muted">Invoice</span><br>
                @forelse($invoices as $inv)
                    <span class="badge bg-light text-dark border fw-normal">{{ $inv->invoice_number }} · {{ $inv->status_label ?? $inv->status }}</span>
                @empty - @endforelse
            </div>
            <div class="col-12"><span class="text-muted">Peserta ({{ $anggota->count() }})</span><br>
                @foreach($perStatus as $status => $grup)
                    <span class="badge bg-{{ $grup->first()->status_badge }} me-1">{{ $grup->first()->status_label }}: {{ $grup->count() }}</span>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    {{-- ── Keluarkan peserta dari batch (tidak jadi ikut / keluar) ─────── --}}
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold text-warning-emphasis">
                Keluarkan peserta dari batch <span class="badge bg-secondary">{{ $bisaHapus->count() }} bisa dikeluarkan</span>
            </div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Keluarkan peserta dari batch" id="formHapusPeserta">
                    <input type="hidden" name="aksi" value="keluarkan_batch">
                    <input type="hidden" name="batch_id" value="{{ $batchId }}">
                    <input type="hidden" name="asesmen_ids" id="idsPeserta" value="">
                    <p class="small mb-2">
                        Untuk peserta yang tidak jadi ikut atau keluar dari batch. Peserta menjadi <strong>tanpa batch</strong>:
                        akun, data, dan dokumennya <strong>tidak dihapus</strong>, tetap kolektif di TUK yang sama, dan bisa dimasukkan
                        lagi ke batch lain lewat koreksi asesi (Pindah batch). Hanya peserta yang belum dijadwalkan dan tanpa data pembayaran.
                    </p>
                    <div class="d-flex gap-2 mb-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-light border" data-pilih="registered">Pilih yang masih Terdaftar ({{ $terdaftar->count() }})</button>
                        <button type="button" class="btn btn-sm btn-light border" data-pilih="semua">Pilih semua yang bisa dikeluarkan</button>
                        <button type="button" class="btn btn-sm btn-light border" data-pilih="kosong">Kosongkan</button>
                    </div>
                    <div class="border rounded p-2 mb-2" style="max-height: 360px; overflow:auto">
                        @foreach($anggota as $a)
                        @php $boleh = $bisaHapus->contains('id', $a->id); @endphp
                        <div class="form-check">
                            <input class="form-check-input cek-peserta" type="checkbox" value="{{ $a->id }}" id="p{{ $a->id }}"
                                   data-status="{{ $a->status }}" @checked($boleh && $a->status === 'registered') @disabled(!$boleh)>
                            <label class="form-check-label small {{ $boleh ? '' : 'text-muted' }}" for="p{{ $a->id }}">
                                {{ $a->full_name ?? $a->user?->name ?? '-' }}
                                <span class="badge bg-{{ $a->status_badge }} fw-normal">{{ $a->status_label }}</span>
                                <span class="text-muted">· {{ $a->user?->email ?? $a->email ?? '-' }}</span>
                                @unless($boleh)<span class="text-muted fst-italic">· {{ $a->schedule_id ? 'terjadwal' : ($a->payments->isNotEmpty() ? 'ada pembayaran' : 'tidak bisa dikeluarkan') }}</span>@endunless
                            </label>
                        </div>
                        @endforeach
                    </div>
                    <button class="btn btn-sm btn-outline-warning">Pratinjau (<span id="jumlahPilih">0</span> peserta)</button>
                </form>
            </div>
        </div>
    </div>

    {{-- ── Ganti TUK batch ─────────────────────────────────────────── --}}
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Ganti TUK batch</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Ganti TUK batch">
                    <input type="hidden" name="aksi" value="tuk_batch">
                    <input type="hidden" name="batch_id" value="{{ $batchId }}">
                    <p class="small mb-2">
                        Semua peserta batch ({{ $anggota->count() }}) dipindah ke TUK tujuan. Jadwal, invoice, dan angsuran
                        batch ini ikut pindah. Jurnal dan hasil asesmen tidak berubah.
                    </p>
                    <label class="form-label small mb-1">TUK tujuan</label>
                    <select name="tuk_id" class="form-select form-select-sm mb-2" required>
                        <option value="">— pilih TUK —</option>
                        @foreach($tuks as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}{{ $t->code ? " ({$t->code})" : '' }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('formHapusPeserta');
    if (!form) return;
    const cek = () => Array.from(form.querySelectorAll('.cek-peserta:not(:disabled)'));
    const sinkron = () => {
        const dipilih = cek().filter((c) => c.checked).map((c) => c.value);
        document.getElementById('idsPeserta').value = dipilih.join(',');
        document.getElementById('jumlahPilih').textContent = dipilih.length;
    };
    form.querySelectorAll('[data-pilih]').forEach((b) => b.addEventListener('click', () => {
        const mode = b.dataset.pilih;
        cek().forEach((c) => { c.checked = mode === 'semua' || (mode === 'registered' && c.dataset.status === 'registered'); });
        sinkron();
    }));
    cek().forEach((c) => c.addEventListener('change', sinkron));
    sinkron();
})();
</script>
@include('super-admin.koreksi._js')
@endpush
