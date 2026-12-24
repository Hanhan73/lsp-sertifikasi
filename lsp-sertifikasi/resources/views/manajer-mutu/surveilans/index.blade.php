@extends('layouts.app')
@section('title', 'Rekap Surveillance Asesi — SMM')
@section('page-title', 'Rekap Surveillance Asesi')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@use('App\Services\RekapSurveilansService')

@php
    $fmt      = fn($v, $suffix = '') => $v === null ? '-' : number_format($v, is_float($v) && floor($v) != $v ? ($suffix === '%' ? 1 : 2) : 0, ',', '.') . $suffix;
    $queryFilter = array_filter([
        'skema_id'   => $filter['skema_id'],
        'tuk_id'     => $filter['tuk_id'],
        'tahun'      => $filter['tahun'],
        'pengisian'  => $filter['pengisian'] !== 'semua' ? $filter['pengisian'] : null,
        'verifikasi' => $filter['verifikasi'] !== 'semua' ? $filter['verifikasi'] : null,
    ]);
    $kartu = [
        ['label' => 'Total Asesi Kompeten',  'nilai' => $fmt($ringkas['total']),          'sub' => null,                                              'icon' => 'bi-people',          'warna' => 'primary'],
        ['label' => 'Sudah Mengisi',         'nilai' => $fmt($ringkas['sudah']),          'sub' => $fmt($ringkas['persen_sudah'], '%'),               'icon' => 'bi-send-check',      'warna' => 'success'],
        ['label' => 'Belum Mengisi',         'nilai' => $fmt($ringkas['belum']),          'sub' => null,                                              'icon' => 'bi-hourglass',       'warna' => 'warning'],
        ['label' => 'Terverifikasi',         'nilai' => $fmt($ringkas['terverifikasi']),  'sub' => null,                                              'icon' => 'bi-patch-check',     'warna' => 'info'],
        ['label' => 'Rata-rata Penerapan',   'nilai' => $fmt($ringkas['rata_penerapan']), 'sub' => $ringkas['rata_penerapan'] !== null ? 'skala 5' : null, 'icon' => 'bi-gear',      'warna' => 'secondary'],
        ['label' => 'Rata-rata Manfaat',     'nilai' => $fmt($ringkas['rata_manfaat']),   'sub' => $ringkas['rata_manfaat'] !== null ? 'skala 5' : null,   'icon' => 'bi-stars',     'warna' => 'secondary'],
    ];
@endphp

@section('content')

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-clipboard-data text-primary me-2"></i>Rekap Surveillance Asesi</h4>
        <p class="text-muted mb-0 small">Hasil formulir surveilans pemegang sertifikat (asesi kompeten). Verifikasi dilakukan oleh admin.</p>
    </div>
    <a href="{{ route('manajer-mutu.surveilans.export', $queryFilter) }}" class="btn btn-success">
        <i class="bi bi-file-earmark-excel me-1"></i>Export Excel
    </a>
</div>

{{-- ── Filter ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('manajer-mutu.surveilans.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Skema</label>
                <select name="skema_id" class="form-select form-select-sm">
                    <option value="">Semua skema</option>
                    @foreach($skemas as $s)
                    <option value="{{ $s->id }}" @selected($filter['skema_id'] === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">TUK</label>
                <select name="tuk_id" class="form-select form-select-sm">
                    <option value="">Semua TUK</option>
                    @foreach($tuks as $t)
                    <option value="{{ $t->id }}" @selected($filter['tuk_id'] === $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-sm-4 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Tahun Uji</label>
                <select name="tahun" class="form-select form-select-sm">
                    <option value="">Semua tahun</option>
                    @foreach($tahunList as $th)
                    <option value="{{ $th }}" @selected($filter['tahun'] === $th)>{{ $th }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-sm-4 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Pengisian</label>
                <select name="pengisian" class="form-select form-select-sm">
                    @foreach(RekapSurveilansService::PENGISIAN as $k => $l)
                    <option value="{{ $k }}" @selected($filter['pengisian'] === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-8 col-sm-4 col-lg-1">
                <label class="form-label small fw-semibold mb-1">Verifikasi</label>
                <select name="verifikasi" class="form-select form-select-sm">
                    @foreach(RekapSurveilansService::VERIFIKASI as $k => $l)
                    <option value="{{ $k }}" @selected($filter['verifikasi'] === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-4 col-lg-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Terapkan filter">
                    <i class="bi bi-funnel"></i><span class="d-lg-none ms-1">Filter</span>
                </button>
                @if($adaFilter || $cari !== '')
                <a href="{{ route('manajer-mutu.surveilans.index') }}" class="btn btn-sm btn-outline-secondary" title="Reset filter">
                    <i class="bi bi-x-lg"></i>
                </a>
                @endif
            </div>
        </form>
    </div>
</div>

{{-- ── Kartu ── --}}
<div class="row g-3 mb-4">
    @foreach($kartu as $k)
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3">
                <div class="d-flex align-items-center gap-2 text-muted small mb-1">
                    <i class="bi {{ $k['icon'] }} text-{{ $k['warna'] }}"></i>
                    <span class="text-truncate">{{ $k['label'] }}</span>
                </div>
                <div class="fw-bold fs-4 lh-1">{{ $k['nilai'] }}</div>
                @if($k['sub'])<div class="text-muted" style="font-size:.75rem;">{{ $k['sub'] }}</div>@endif
            </div>
        </div>
    </div>
    @endforeach
</div>

{{-- ── Ringkasan jawaban ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 fw-semibold">
        <i class="bi bi-bar-chart me-2 text-primary"></i>Ringkasan Jawaban
        <span class="text-muted fw-normal small">(dari {{ $ringkas['sudah'] }} asesi yang sudah mengisi)</span>
    </div>
    <div class="card-body">
        @if($ringkas['sudah'] === 0)
        <div class="text-center py-4 text-muted">
            <i class="bi bi-inbox d-block mb-2" style="font-size:2.5rem;opacity:.5;"></i>
            <div class="fw-semibold text-dark mb-1">Belum ada jawaban</div>
            <div class="small">Ringkasan tampil setelah ada asesi yang mengisi formulir surveilans.</div>
        </div>
        @else
        <div class="row g-4">
            @foreach($ringkas['jawaban'] as $p)
            <div class="col-12 col-lg-6">
                <div class="fw-semibold small mb-2">{{ $p['no'] ? $p['no'] . '. ' : '' }}{{ $p['label'] }}</div>
                @foreach($p['opsi'] as $o)
                <div class="mb-2">
                    <div class="d-flex justify-content-between small">
                        <span>{{ $o['label'] }}</span>
                        <span class="text-muted text-nowrap ms-2">{{ $o['jumlah'] }} · {{ $fmt($o['persen'], '%') }}</span>
                    </div>
                    <div class="progress" style="height:8px;" role="progressbar" aria-label="{{ $o['label'] }}"
                        aria-valuenow="{{ $o['persen'] ?? 0 }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width: {{ $o['persen'] ?? 0 }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>

{{-- ── Rekap per skema ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 fw-semibold">
        <i class="bi bi-diagram-3 me-2 text-primary"></i>Rekap per Skema
    </div>
    <div class="card-body {{ empty($ringkas['per_skema']) ? '' : 'p-0' }}">
        @if(empty($ringkas['per_skema']))
        <div class="text-center py-4 text-muted small">Tidak ada asesi kompeten untuk filter ini.</div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Skema</th>
                        <th class="text-center text-nowrap">Total Kompeten</th>
                        <th class="text-center text-nowrap">Sudah Mengisi</th>
                        <th class="text-center">%</th>
                        <th class="text-center text-nowrap">Rata-rata Penerapan</th>
                        <th class="text-center text-nowrap">Rata-rata Manfaat</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ringkas['per_skema'] as $s)
                    <tr>
                        <td class="fw-semibold" style="min-width:180px;">{{ $s['skema'] }}</td>
                        <td class="text-center">{{ $s['total'] }}</td>
                        <td class="text-center">{{ $s['sudah'] }}</td>
                        <td class="text-center">{{ $fmt($s['persen'], '%') }}</td>
                        <td class="text-center">{{ $fmt($s['rata_penerapan']) }}</td>
                        <td class="text-center">{{ $fmt($s['rata_manfaat']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>

{{-- ── Tabel asesi ── --}}
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="fw-semibold"><i class="bi bi-list-ul me-2"></i>Daftar Asesi</span>
            <span class="badge bg-secondary">{{ $asesmens->total() }} asesi</span>
            <form method="GET" action="{{ route('manajer-mutu.surveilans.index') }}" class="ms-md-auto d-flex gap-1" style="min-width:240px;">
                @foreach($queryFilter as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <input type="search" name="q" class="form-control form-control-sm" placeholder="Cari nama asesi..." value="{{ $cari }}">
                <button type="submit" class="btn btn-sm btn-outline-primary" title="Cari"><i class="bi bi-search"></i></button>
            </form>
        </div>
    </div>
    <div class="card-body {{ $asesmens->isEmpty() ? '' : 'p-0' }}">
        @if($asesmens->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="bi bi-people d-block mb-3" style="font-size:2.5rem;opacity:.5;"></i>
            @if($cari !== '' || $adaFilter)
            <div class="fw-semibold text-dark mb-1">Tidak ada asesi yang cocok</div>
            <div class="small">Ubah kata kunci atau filter, lalu coba lagi.</div>
            @else
            <div class="fw-semibold text-dark mb-1">Belum ada asesi kompeten</div>
            <div class="small">Asesi tampil di sini setelah dinyatakan kompeten.</div>
            @endif
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Nama</th>
                        <th>Skema</th>
                        <th>TUK</th>
                        <th class="text-nowrap">Tanggal Uji Kompetensi</th>
                        <th class="text-nowrap">Status Pengisian</th>
                        <th class="text-nowrap">Tanggal Mengisi</th>
                        <th>Verifikasi</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($asesmens as $a)
                    @php
                        $sudah = $rekap->sudahMengisi($a);
                        $tuk   = $rekap->tukAsesi($a);
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $asesmens->firstItem() + $loop->index }}</td>
                        <td class="fw-semibold" style="min-width:160px;">{{ $a->full_name }}</td>
                        <td style="min-width:160px;">{{ $a->skema?->name ?? '-' }}</td>
                        <td style="min-width:120px;">{{ $tuk?->name ?? '-' }}</td>
                        <td class="text-nowrap">{{ $a->schedule?->assessment_date?->translatedFormat('j F Y') ?? '-' }}</td>
                        <td class="text-nowrap">
                            @if($sudah)
                            <span class="badge bg-success">Sudah Mengisi</span>
                            @else
                            <span class="badge bg-warning text-dark">Belum Mengisi</span>
                            @if(!$a->canFillSurveilans())
                            <div class="text-muted" style="font-size:.72rem;"><i class="bi bi-lock me-1"></i>Formulir belum terbuka</div>
                            @endif
                            @endif
                        </td>
                        <td class="text-nowrap">{{ $sudah ? $a->surveilans->submitted_at->translatedFormat('j M Y H:i') : '-' }}</td>
                        <td class="text-nowrap">
                            @if(!$sudah)
                            <span class="text-muted">-</span>
                            @elseif($a->surveilans->isVerified())
                            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-patch-check-fill me-1"></i>Terverifikasi</span>
                            @else
                            <span class="badge bg-light text-dark border"><i class="bi bi-hourglass-split me-1"></i>Belum</span>
                            @endif
                        </td>
                        <td class="text-center text-nowrap">
                            @if($sudah)
                            <button type="button" class="btn btn-sm btn-outline-primary btn-lihat-jawaban"
                                data-url="{{ route('manajer-mutu.surveilans.detail', $a) }}" title="Lihat jawaban">
                                <i class="bi bi-eye"></i>
                            </button>
                            <a href="{{ route('manajer-mutu.surveilans.pdf', $a) }}" class="btn btn-sm btn-outline-danger" title="Unduh PDF">
                                <i class="bi bi-file-earmark-pdf"></i>
                            </a>
                            @else
                            <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($asesmens->hasPages())
        <div class="p-3 border-top">
            {{ $asesmens->links('pagination::bootstrap-5') }}
        </div>
        @endif
        @endif
    </div>
</div>

{{-- ── Modal jawaban (read-only) ── --}}
<div class="modal fade" id="modalJawaban" tabindex="-1" aria-labelledby="modalJawabanJudul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalJawabanJudul"><i class="bi bi-clipboard-data me-2 text-primary"></i>Jawaban Surveilans</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalJawabanBody"></div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const modalEl = document.getElementById('modalJawaban');
    const body    = document.getElementById('modalJawabanBody');
    const modal   = new bootstrap.Modal(modalEl);
    const gagal   = '<div class="alert alert-danger mb-0">Gagal memuat jawaban. Silakan coba lagi.</div>';

    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-lihat-jawaban');
        if (!btn) return;
        body.innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary"></span></div>';
        modal.show();
        try {
            // HTML dari server sudah di-escape Blade.
            const res = await fetch(btn.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            body.innerHTML = res.ok ? await res.text() : gagal;
        } catch (err) {
            body.innerHTML = gagal;
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function () { body.innerHTML = ''; });
})();
</script>
@endpush
