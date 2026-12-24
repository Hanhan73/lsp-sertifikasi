@extends('layouts.app')
@section('title', 'Koreksi Asesi')
@section('page-title', 'Koreksi Data · Asesi')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@php
    $a = $asesmen;
    $terjadwal = $a->schedule_id || filled($a->result);
    $dok = fn ($d) => $d ? ucfirst($d->status) : '—';
@endphp

@section('content')

<a href="{{ route('super-admin.koreksi.index', ['q' => $a->full_name]) }}" class="btn btn-sm btn-link px-0 mb-2">
    <i class="bi bi-arrow-left"></i> Kembali ke pencarian
</a>

@if($a->isDummy())
<div class="alert alert-info">Ini asesi simulasi. Gunakan halaman <a href="{{ route('admin.simulasi.index') }}">Akun Simulasi</a>.</div>
@endif

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
            <div>
                <h5 class="mb-0">{{ $a->full_name ?? $a->user?->name }}</h5>
                <div class="text-muted small">{{ $a->user?->email }} · NIK {{ $a->nik ?? '-' }} · ID asesmen #{{ $a->id }}</div>
            </div>
            <span class="badge bg-{{ $a->status_badge }} align-self-start fs-6">{{ $a->status_label }}</span>
        </div>
        <div class="row small g-2">
            <div class="col-md-3"><span class="text-muted">Jenis</span><br>{{ $a->is_collective ? 'Kolektif' : 'Mandiri' }}</div>
            <div class="col-md-3"><span class="text-muted">Batch</span><br><code>{{ $a->collective_batch_id ?? ($a->is_collective ? '(tanpa batch)' : '-') }}</code></div>
            <div class="col-md-3"><span class="text-muted">TUK</span><br>{{ $a->tuk?->name ?? '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Skema</span><br>{{ $a->skema?->name ?? '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Jadwal</span><br>
                @if($a->schedule)
                    <a href="{{ route('super-admin.koreksi.jadwal', $a->schedule) }}">#{{ $a->schedule->id }} · {{ $a->schedule->assessment_date?->format('d/m/Y') }}</a>
                @else - @endif
            </div>
            <div class="col-md-3"><span class="text-muted">Hasil</span><br>{{ $a->result ? str_replace('_', ' ', ucfirst($a->result)) : '-' }}</div>
            <div class="col-md-3"><span class="text-muted">Dokumen</span><br>APL-02 {{ $dok($a->apldua) }} · FR.AK.01 {{ $dok($a->frak01) }}</div>
            <div class="col-md-3"><span class="text-muted">Pembayaran terverifikasi</span><br>{{ $a->payments->where('status', 'verified')->count() ?: 'Tidak ada' }}</div>
        </div>
    </div>
</div>

@unless($a->isDummy())
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <h6 class="mb-1">Ubah semua data asesi</h6>
        <div class="text-muted small mb-2">Pilih bagian yang mau diubah.</div>
        <div class="d-flex flex-wrap gap-2">
            @foreach(\App\Services\DataAsesiForm::BAGIAN as $key => [$nama, $ikon])
            <a href="{{ route('super-admin.koreksi.data', [$a, $key]) }}" class="btn btn-sm btn-outline-primary"><i class="bi {{ $ikon }} me-1"></i>{{ $nama }}</a>
            @endforeach
        </div>
    </div>
</div>
<h6 class="text-muted mb-2">Pindah skema, batch, TUK, dan jadwal</h6>
@endunless

@if($terjadwal)
<div class="alert alert-warning small">
    <i class="bi bi-lock me-1"></i>
    Asesi sudah masuk jadwal{{ filled($a->result) ? ' dan sudah punya hasil' : '' }}. Skema, jenis, batch, dan TUK baru bisa diubah setelah asesi dikeluarkan dari jadwal.
</div>
@endif

<div class="row g-3">
    {{-- 1. Data pendaftaran --}}
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Ganti skema</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Ganti skema">
                    <input type="hidden" name="aksi" value="skema">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <select name="skema_id" class="form-select form-select-sm mb-2" required>
                        @foreach($skemas as $s)
                        <option value="{{ $s->id }}" @selected($s->id === $a->skema_id)>{{ $s->code }} · {{ $s->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text mb-2">APL-02, FR.AK.01, dan FR.AK.04 dihapus karena terikat unit skema lama. Biodata dan APL-01 tetap.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Pindah ke batch kolektif</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Pindah batch">
                    <input type="hidden" name="aksi" value="batch">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <select name="batch_id" class="form-select form-select-sm mb-2" required>
                        <option value="">Pilih batch tujuan…</option>
                        @foreach($batches as $b)
                        <option value="{{ $b->collective_batch_id }}">
                            {{ $b->collective_batch_id }} · {{ $tukNama[$b->tuk_id] ?? '-' }} · {{ $skemaNama[$b->skema_id] ?? '-' }} · {{ $b->jumlah }} peserta
                        </option>
                        @endforeach
                    </select>
                    <div class="form-text mb-2">TUK dan skema mengikuti batch tujuan. Asesi mandiri otomatis menjadi kolektif.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>

    @if($a->is_collective)
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Jadikan mandiri</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Ubah menjadi mandiri">
                    <input type="hidden" name="aksi" value="jenis_mandiri">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <div class="form-text mb-2">Keluar dari batch {{ $a->collective_batch_id ?? '(tanpa batch)' }}. Asesi wajib melalui verifikasi pembayaran mandiri.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>
    @else
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Ganti TUK (mandiri)</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Ganti TUK">
                    <input type="hidden" name="aksi" value="tuk">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <select name="tuk_id" class="form-select form-select-sm mb-2" required>
                        @foreach($tuks as $t)
                        <option value="{{ $t->id }}" @selected($t->id === $a->tuk_id)>{{ $t->code }} · {{ $t->name }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- 2. Mundurkan tahap --}}
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Buka kembali dokumen pra-asesmen</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Buka kembali dokumen">
                    <input type="hidden" name="aksi" value="buka_dokumen">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="apl02" id="bk-apl02"><label class="form-check-label" for="bk-apl02">APL-02 ({{ $dok($a->apldua) }})</label></div>
                    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="frak01" id="bk-frak01"><label class="form-check-label" for="bk-frak01">FR.AK.01 ({{ $dok($a->frak01) }})</label></div>
                    <div class="form-text mb-2">Dokumen kembali ke draf supaya asesi bisa mengedit dan submit ulang. TTD dan verifikasi asesor dihapus.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>

    @if($a->schedule_id)
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Keluarkan dari jadwal</div>
            <div class="card-body">
                <form class="form-koreksi" data-judul="Keluarkan dari jadwal">
                    <input type="hidden" name="aksi" value="keluarkan">
                    <input type="hidden" name="asesmen_id" value="{{ $a->id }}">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="reset_apl02" id="kl-apl02"><label class="form-check-label" for="kl-apl02">Reset juga verifikasi APL-02</label></div>
                    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="reset_frak01" id="kl-frak01"><label class="form-check-label" for="kl-frak01">Reset juga TTD asesor FR.AK.01</label></div>
                    <div class="form-text mb-2">Asesi kembali ke antrean penjadwalan.</div>
                    <button class="btn btn-sm btn-outline-primary">Pratinjau</button>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>

@endsection

@push('scripts')
@include('super-admin.koreksi._js')
@endpush
