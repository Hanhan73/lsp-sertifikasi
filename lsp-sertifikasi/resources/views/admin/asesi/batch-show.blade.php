@extends('layouts.app')
@section('title', 'Detail Batch - ' . $batchId)
@section('page-title', 'Detail Batch Kolektif')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.asesi') }}">Semua Asesi</a></li>
        <li class="breadcrumb-item active" id="breadcrumb-batch">Batch {{ $batchId }}</li>
    </ol>
</nav>

@if(session('success'))
<div class="alert alert-success border-0 shadow-sm mb-3">
    <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="alert alert-danger border-0 shadow-sm mb-3">
    <i class="bi bi-x-circle-fill me-2"></i>{{ session('error') }}
</div>
@endif

<div class="row g-4">

    {{-- ══ KIRI ══ --}}
    <div class="col-lg-8">

        {{-- Info Batch --}}
        <div class="card border-0 shadow-sm mb-4">
            <div
                class="card-header bg-white fw-semibold border-bottom d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-info-circle me-2 text-primary"></i>Informasi Batch
                    @if($praMenyusul)
                    <span class="badge bg-warning text-dark ms-2"><i class="bi bi-hourglass-split me-1"></i>Pra-asesmen menyusul</span>
                    @endif
                </span>
                <div class="d-flex gap-2">
                    <form action="{{ route('admin.asesi.batch.toggle-menyusul', $batchId) }}" method="POST"
                        onsubmit="return confirm('{{ $praMenyusul ? 'Nonaktifkan' : 'Aktifkan' }} pra-asesmen menyusul untuk seluruh peserta batch ini?')">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="value" value="{{ $praMenyusul ? 0 : 1 }}">
                        <button type="submit" class="btn btn-sm {{ $praMenyusul ? 'btn-warning' : 'btn-outline-warning' }}">
                            <i class="bi bi-hourglass-split me-1"></i>
                            {{ $praMenyusul ? 'Nonaktifkan Menyusul' : 'Pra-asesmen Menyusul' }}
                        </button>
                    </form>
                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                        data-bs-target="#changeSkemaModal">
                        <i class="bi bi-arrow-left-right me-1"></i> Ganti Skema
                    </button>
                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                        data-bs-target="#renameBatchModal">
                        <i class="bi bi-pencil me-1"></i> Ubah Nama
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td class="text-muted" width="130">Batch ID</td>
                                <td>: <code id="current-batch-id">{{ $batchId }}</code></td>
                            </tr>
                            <tr>
                                <td class="text-muted">TUK</td>
                                <td>: {{ $firstBatch->tuk->name ?? '-' }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Skema</td>
                                <td>: <span id="current-skema-name">{{ $firstBatch->skema->name ?? '-' }}</span></td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td class="text-muted" width="130">Total Peserta</td>
                                <td>: <strong>{{ $asesmens->count() }} orang</strong></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Tgl Daftar</td>
                                <td>: {{ $firstBatch->registration_date->translatedFormat('d M Y') }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Didaftarkan oleh</td>
                                <td>: {{ $firstBatch->registrar->name ?? '-' }}</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <hr class="my-3">
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <span class="text-muted" style="min-width:130px;">Tgl Pelaksanaan</span>
                    <div class="flex-grow-1">
                        @forelse($schedules as $s)
                        <a href="{{ route('admin.schedules.show', $s) }}"
                        class="btn btn-sm btn-outline-primary mb-1 me-1 text-start"
                        title="Lihat detail jadwal">
                            <i class="bi bi-calendar-event me-1"></i>{{ $s->assessment_date->translatedFormat('l, d M Y') }}
                            @if($s->asesor)
                            <span class="opacity-75 small ms-1">· {{ $s->asesor->nama }}</span>
                            @endif
                        </a>
                        @empty
                        <span class="text-muted small">Belum dijadwalkan</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Daftar Peserta --}}
        <div class="card border-0 shadow-sm">
            <div
                class="card-header bg-white fw-semibold border-bottom d-flex justify-content-between align-items-center">
                <span><i class="bi bi-people me-2 text-primary"></i>Daftar Peserta</span>
                <span class="badge bg-primary">{{ $asesmens->count() }} orang</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="40">#</th>
                                <th>Nama</th>
                                <th>Email</th>
                                <th class="text-center">Dokumen</th>
                                <th class="text-center">APL-01</th>
                                <th class="text-center">APL-02</th>
                                <th class="text-center">FR.AK.01</th>
                                <th class="text-center">FR.AK.04</th>
                                <th class="text-center">Surveilans</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($asesmens as $i => $asesmen)
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td>
                                    <strong>{{ $asesmen->full_name ?? $asesmen->user->name }}</strong>
                                    <div class="text-muted small">{{ $asesmen->nik ?? 'NIK belum diisi' }}</div>
                                </td>
                                <td class="small">{{ $asesmen->user->email }}</td>
                                <td class="text-center">
                                    @if($asesmen->photo_path && $asesmen->ktp_path && $asesmen->document_path)
                                    <i class="bi bi-check-circle-fill text-success" title="Lengkap"></i>
                                    @else
                                    <i class="bi bi-x-circle-fill text-danger" title="Belum Lengkap"></i>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($asesmen->aplsatu)
                                    <i class="bi bi-check-circle-fill text-success"></i>
                                    @else
                                    <i class="bi bi-dash-circle text-muted"></i>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($asesmen->apldua)
                                    <i class="bi bi-check-circle-fill text-success"></i>
                                    @else
                                    <i class="bi bi-dash-circle text-muted"></i>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($asesmen->frak01)
                                    <i class="bi bi-check-circle-fill text-success"></i>
                                    @else
                                    <i class="bi bi-dash-circle text-muted"></i>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($asesmen->frak04)
                                    <i class="bi bi-check-circle-fill text-success"></i>
                                    @else
                                    <i class="bi bi-dash-circle text-muted"></i>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @include('admin.surveilans._cell', ['asesmen' => $asesmen])
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-{{ $asesmen->status_badge }}">
                                        {{ $asesmen->status_label }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    <a href="{{ route('admin.asesi.show', $asesmen) }}"
                                        class="btn btn-sm btn-outline-primary" title="Detail Asesi">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    {{-- ══ KANAN ══ --}}
    <div class="col-lg-4">
        <div class="sticky-top" style="top:80px;">

            {{-- Peserta tertinggal di batch menyusul yang sudah dimulai --}}
            @if($belumDimulai->isNotEmpty())
            <div class="card border-0 shadow-sm mb-3 border-start border-warning border-4">
                <div class="card-body">
                    <div class="fw-semibold mb-1">
                        <i class="bi bi-exclamation-circle text-warning me-1"></i>{{ $belumDimulai->count() }} peserta belum dimulai
                    </div>
                    <p class="small text-muted mb-2">
                        Peserta ini masih berstatus Terdaftar sehingga belum bisa dipilih saat membuat jadwal:
                    </p>
                    <ul class="small mb-3 ps-3">
                        @foreach($belumDimulai as $a)
                        <li>{{ $a->full_name }}</li>
                        @endforeach
                    </ul>
                    <form action="{{ route('admin.praasesmen.batch.process') }}" method="POST">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batchId }}">
                        <div class="d-grid">
                            <button type="submit" class="btn btn-warning btn-sm">
                                <i class="bi bi-play-circle me-1"></i>Mulai {{ $belumDimulai->count() }} Peserta Ini
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            {{-- Mulai Asesmen --}}
            @if($allDataCompleted && !$asesmenStarted)
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-primary text-white fw-semibold">
                    <i class="bi bi-play-circle me-2"></i>Mulai Asesmen Batch
                </div>
                <div class="card-body">
                    @php
                    $totalPeserta = $asesmens->count();
                    $dokumenLengkap = $asesmens->filter(fn($a) =>
                    $a->photo_path && $a->ktp_path && $a->document_path
                    )->count();
                    $allDocReady = $dokumenLengkap === $totalPeserta;
                    @endphp
                    <p class="small fw-semibold text-muted mb-2">KELENGKAPAN DOKUMEN</p>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small">Dokumen lengkap</span>
                        <span class="fw-semibold small">{{ $dokumenLengkap }}/{{ $totalPeserta }}</span>
                    </div>
                    <div class="progress mb-3" style="height:6px;">
                        <div class="progress-bar {{ $allDocReady ? 'bg-success' : 'bg-warning' }}"
                            style="width: {{ $totalPeserta > 0 ? round($dokumenLengkap / $totalPeserta * 100) : 0 }}%">
                        </div>
                    </div>
                    @if(!$allDocReady)
                    <div class="alert alert-warning py-2 mb-3">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <small><strong>{{ $totalPeserta - $dokumenLengkap }} peserta</strong> belum melengkapi
                            dokumen.</small>
                    </div>
                    @endif
                    <form action="{{ route('admin.praasesmen.batch.process') }}" method="POST">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batchId }}" id="form-batch-id">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Catatan (opsional)</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary"
                                onclick="return confirm('Mulai asesmen untuk {{ $totalPeserta }} peserta?')">
                                <i class="bi bi-play-circle me-1"></i>Mulai Asesmen ({{ $totalPeserta }} peserta)
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            {{-- Dokumen menyusul (batch pra-asesmen menyusul) --}}
            @if($praMenyusul)
            @php
            $belumLengkap = $dokumenMenyusul->filter(fn($s) => in_array(false, $s, true))->count();
            @endphp
            <div class="card border-0 shadow-sm mb-3 border-start border-warning border-4">
                <div class="card-header bg-white fw-semibold border-bottom">
                    <i class="bi bi-hourglass-split me-2 text-warning"></i>Dokumen menyusul
                </div>
                <div class="card-body">
                    <p class="small mb-2">
                        <strong>{{ $belumLengkap }}</strong> dari <strong>{{ $dokumenMenyusul->count() }}</strong>
                        peserta belum lengkap (APL-01, APL-02, FR.AK.01).
                    </p>
                    @if(Route::has('admin.pra-asesmen-menyusul.template'))
                    <div class="border rounded p-2 mb-3 bg-light" id="impor-dokumen-menyusul">
                        <div class="small fw-semibold mb-2">
                            <i class="bi bi-file-earmark-arrow-up me-1"></i>Lengkapi Dokumen Pra-Asesmen (Excel)
                        </div>
                        <a href="{{ route('admin.pra-asesmen-menyusul.template', $batchId) }}" class="btn btn-sm btn-outline-success w-100 mb-2">
                            <i class="bi bi-download me-1"></i>1. Download Template Peserta
                        </a>
                        <form action="{{ route('admin.pra-asesmen-menyusul.preview', $batchId) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <input type="file" name="file" accept=".xlsx,.xls" class="form-control form-control-sm mb-2" required>
                            <button type="submit" class="btn btn-sm btn-warning w-100">
                                <i class="bi bi-eye me-1"></i>2. Upload & Pratinjau
                            </button>
                        </form>
                        @error('file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    @endif
                    <div class="table-responsive" style="max-height:320px;">
                        <table class="table table-sm align-middle mb-0" style="font-size:.78rem;">
                            <thead class="table-light">
                                <tr><th>Nama</th><th class="text-center">APL-01</th><th class="text-center">APL-02</th><th class="text-center">AK.01</th><th></th></tr>
                            </thead>
                            <tbody>
                                @foreach($asesmens as $a)
                                @php $st = $dokumenMenyusul[$a->id] ?? []; @endphp
                                <tr>
                                    <td>{{ $a->full_name }}</td>
                                    @foreach(['apl01', 'apl02', 'frak01'] as $k)
                                    <td class="text-center">
                                        @if($st[$k] ?? false)
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                        @else
                                        <i class="bi bi-dash-circle text-muted"></i>
                                        @endif
                                    </td>
                                    @endforeach
                                    <td class="text-end">
                                        @if(Route::has('admin.pra-asesmen-menyusul.form'))
                                        <a href="{{ route('admin.pra-asesmen-menyusul.form', $a) }}" class="btn btn-xs btn-outline-primary" style="font-size:.7rem;padding:1px 6px;">Isi Dokumen</a>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- Progress & Export --}}
            @if($asesmenStarted)
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold border-bottom">
                    <i class="bi bi-graph-up me-2 text-success"></i>Progress Dokumen
                </div>
                <div class="card-body">
                    @php $total = $docProgress['total']; @endphp
                    @foreach([
                    ['key' => 'apl01', 'label' => 'APL-01', 'color' => 'primary'],
                    ['key' => 'apl02', 'label' => 'APL-02', 'color' => 'info'],
                    ['key' => 'frak01', 'label' => 'FR.AK.01', 'color' => 'warning'],
                    ['key' => 'frak04', 'label' => 'FR.AK.04', 'color' => 'secondary'],
                    ] as $doc)
                    @php
                    $count = $docProgress[$doc['key']];
                    $pct = $total > 0 ? round($count / $total * 100) : 0;
                    $allDone = $count === $total;
                    @endphp
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-semibold">{{ $doc['label'] }}</span>
                            <span class="small {{ $allDone ? 'text-success fw-semibold' : 'text-muted' }}">
                                {{ $count }}/{{ $total }}
                                @if($allDone)<i class="bi bi-check-circle-fill ms-1"></i>@endif
                            </span>
                        </div>
                        <div class="progress" style="height:6px;">
                            <div class="progress-bar bg-{{ $doc['color'] }}" style="width:{{ $pct }}%"></div>
                        </div>
                    </div>
                    @endforeach

                    {{-- Surveilans — penyebut hanya asesi Kompeten --}}
                    @php
                    $sv = $surveilansProgress;
                    $svPct = $sv['total'] > 0 ? round($sv['done'] / $sv['total'] * 100) : 0;
                    $svDone = $sv['total'] > 0 && $sv['done'] === $sv['total'];
                    @endphp
                    <div class="mb-1">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-semibold">Surveilans
                                <i class="bi bi-info-circle text-muted" title="Dihitung dari asesi Kompeten saja. Info tambahan, tidak memengaruhi status asesi."></i>
                            </span>
                            <span class="small {{ $svDone ? 'text-success fw-semibold' : 'text-muted' }}">
                                @if($sv['total'] > 0)
                                {{ $sv['done'] }}/{{ $sv['total'] }}
                                @if($svDone)<i class="bi bi-check-circle-fill ms-1"></i>@endif
                                @else
                                <span title="Belum ada asesi Kompeten">–</span>
                                @endif
                            </span>
                        </div>
                        <div class="progress" style="height:6px;">
                            <div class="progress-bar bg-success" style="width:{{ $svPct }}%"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Export Data --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold border-bottom">
                    <i class="bi bi-file-excel me-2 text-success"></i>Export Data
                </div>
                <div class="card-body">
                    <a href="{{ route('admin.asesi.batch.export', $batchId) }}" class="btn btn-success w-100 mb-2">
                        <i class="bi bi-download me-1"></i> Download Biodata Excel
                    </a>
                    @if(Route::has('admin.asesi.batch.export-blanko'))
                    <a href="{{ route('admin.asesi.batch.export-blanko', $batchId) }}"
                        class="btn btn-outline-primary w-100">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Download Blanko Pengajuan
                    </a>
                    @endif
                    @if($surveilansProgress['done'] > 0)
                    <a href="{{ route('admin.surveilans.export.batch', $batchId) }}"
                        class="btn btn-outline-success w-100 mt-2">
                        <i class="bi bi-clipboard-data me-1"></i> Rekap Surveilans Excel
                    </a>
                    @endif
                </div>
            </div>

            {{-- ── GENERATE BERITA ACARA ── --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold border-bottom">
                    <i class="bi bi-file-text me-2 text-warning"></i>Berita Acara
                </div>
                <div class="card-body">
                    @php
                    // Cek jadwal dalam batch yang punya BA
                    $jadwalDalamBatch = $schedules ?? collect();
                    $jadwalDenganBA = $jadwalDalamBatch->filter(fn($s) => $s->beritaAcara !== null);
                    $adaMandiriDiBatch = $mandiriDalamBatch ?? collect();
                    @endphp

                    @if($jadwalDenganBA->isEmpty())
                    <div class="text-center text-muted py-2 small">
                        <i class="bi bi-hourglass-split me-1"></i>
                        Belum ada Berita Acara dari asesor.
                    </div>
                    @else
                    <div class="small text-muted mb-2">
                        <i class="bi bi-check-circle text-success me-1"></i>
                        {{ $jadwalDenganBA->count() }}/{{ $jadwalDalamBatch->count() }} jadwal sudah punya BA
                    </div>

                    @if($adaMandiriDiBatch->isNotEmpty())
                    <div class="alert alert-warning border-0 py-2 mb-2" style="font-size:.82rem;">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <strong>{{ $adaMandiriDiBatch->count() }} asesi mandiri</strong> terdeteksi di jadwal batch ini.
                        <a href="#" class="alert-link" data-bs-toggle="modal" data-bs-target="#modalMandiriBA">
                            Lihat detail
                        </a>
                    </div>
                    @endif

                    @php
                    $tglMaks = $jadwalDalamBatch->map(fn($s) => $s->assessment_date)->max();
                    $tglDefaultBA = $tglMaks
                    ? \Carbon\Carbon::parse($tglMaks)->addDays(7)->format('Y-m-d')
                    : now()->addDays(7)->format('Y-m-d');
                    @endphp

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Tanggal Surat</label>
                        <input type="date" id="ba-tanggal-surat" class="form-control form-control-sm"
                            value="{{ $tglDefaultBA }}">
                        <div class="form-text">Default: 7 hari setelah pelaksanaan terakhir</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" onclick="previewBA()" class="btn btn-outline-warning flex-fill btn-sm">
                            <i class="bi bi-eye me-1"></i>Preview
                        </button>
                        <button type="button" onclick="downloadBA()" class="btn btn-warning flex-fill btn-sm">
                            <i class="bi bi-download me-1"></i>Download
                        </button>
                    </div>
                    @endif {{-- end @if($jadwalDenganBA->isEmpty()) --}}
                </div>
            </div>

            {{-- ── GENERATE SK HASIL UJIKOM ── --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold border-bottom">
                    <i class="bi bi-file-earmark-check me-2 text-primary"></i>SK Hasil Ujikom
                </div>
                <div class="card-body">
                    @php
                    $skUjikom = $skUjikom ?? null;
                    $adaMandiriDiBatch = $mandiriDalamBatch ?? collect();
                    @endphp

                    @if($skUjikom && $skUjikom->isApproved())
                    {{-- SK sudah ada --}}
                    <div class="alert alert-success border-0 py-2 mb-3" style="font-size:.82rem;">
                        <i class="bi bi-check-circle-fill me-1"></i>
                        SK sudah digenerate.<br>
                        <span class="font-monospace" style="font-size:.78rem;">{{ $skUjikom->nomor_sk }}</span>
                    </div>
                    <div class="d-grid gap-2">
                        @if($skUjikom->hasSk())
                        <a href="{{ route('admin.sk-ujikom.download', $skUjikom) }}" class="btn btn-success btn-sm">
                            <i class="bi bi-download me-1"></i>Unduh SK PDF
                        </a>
                        @endif
                        <a href="{{ route('admin.sk-ujikom.show', $skUjikom) }}" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-eye me-1"></i>Lihat Detail SK
                        </a>
                    </div>

                    @elseif($jadwalDenganBA->isEmpty())
                    <div class="text-center text-muted py-2 small">
                        <i class="bi bi-hourglass-split me-1"></i>
                        Berita Acara belum ada. Pastikan asesor sudah mengisi BA terlebih dahulu.
                    </div>

                    @else
                    {{-- Form generate SK inline --}}
                    @if($adaMandiriDiBatch->isNotEmpty())
                    <div class="alert alert-warning border-0 py-2 mb-3" style="font-size:.82rem;">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <strong>{{ $adaMandiriDiBatch->count() }} asesi mandiri</strong> terdeteksi.
                        <a href="#" class="alert-link" data-bs-toggle="modal" data-bs-target="#modalMandiriSK">
                            Lihat detail
                        </a>
                    </div>
                    @endif

                    @php $pesertaK = $pesertaKompeten ?? collect(); @endphp

                    @if($pesertaK->isEmpty())
                    <div class="text-center text-muted py-2 small">
                        <i class="bi bi-x-circle me-1"></i>
                        Belum ada peserta dengan rekomendasi K.
                    </div>
                    @else
                    <div class="small text-muted mb-3">
                        <i class="bi bi-people me-1 text-success"></i>
                        <strong class="text-success">{{ $pesertaK->count() }} peserta Kompeten</strong> siap di-SK-kan.
                    </div>

                    <form action="{{ route('admin.sk-ujikom.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="collective_batch_id" value="{{ $batchId }}">

                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Nomor SK <span
                                    class="text-danger">*</span></label>
                            <input type="text" name="nomor_sk"
                                class="form-control form-control-sm @error('nomor_sk') is-invalid @enderror"
                                value="{{ old('nomor_sk') }}" placeholder="001/LSP-KAP/SER.10.08/VI/2026" required>
                            @error('nomor_sk')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Tanggal Pleno <span
                                    class="text-danger">*</span></label>
                            <input type="date" name="tanggal_pleno"
                                class="form-control form-control-sm @error('tanggal_pleno') is-invalid @enderror"
                                value="{{ old('tanggal_pleno') }}" required>
                            @error('tanggal_pleno')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Dikeluarkan di <span
                                    class="text-danger">*</span></label>
                            <input type="text" name="tempat_dikeluarkan"
                                class="form-control form-control-sm @error('tempat_dikeluarkan') is-invalid @enderror"
                                value="{{ old('tempat_dikeluarkan', 'Bandung') }}" required>
                            @error('tempat_dikeluarkan')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="alert alert-info border-0 py-2 mb-3" style="font-size:.8rem;">
                            <i class="bi bi-info-circle me-1"></i>
                            SK akan langsung <strong>disetujui</strong> dan PDF digenerate otomatis.
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-sm"
                                onclick="return confirm('Generate SK untuk batch ini? SK akan langsung disetujui.')">
                                <i class="bi bi-file-earmark-check me-1"></i>Generate & Setujui SK
                            </button>
                        </div>
                    </form>
                    @endif
                    @endif
                </div>
            </div>
            @endif

            <a href="{{ route('admin.asesi') }}" class="btn btn-outline-secondary w-100">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar
            </a>

        </div>
    </div>

</div>

{{-- ── MODAL GANTI SKEMA ── --}}
<div class="modal fade" id="changeSkemaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i>Ganti Skema Batch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">SKEMA SAAT INI</label>
                    <div class="form-control bg-light">{{ $firstBatch->skema->name ?? '-' }}</div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Skema Baru <span class="text-danger">*</span></label>
                    <select id="skema-select" class="form-select">
                        @foreach($skemas->filter(fn ($s) => $s->is_active || $s->id === $firstBatch->skema_id) as $skema)
                        <option value="{{ $skema->id }}" @selected($skema->id === $firstBatch->skema_id) @disabled(! $skema->is_active)>
                            {{ $skema->name }}{{ $skema->is_active ? '' : ' (tidak berlaku)' }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div class="alert alert-warning mt-3 mb-0 py-2">
                    <small>
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Semua <strong>{{ $asesmens->count() }} peserta</strong> dalam batch ini akan pindah skema.
                        Hanya bisa dilakukan jika belum ada yang dijadwalkan/diases.
                    </small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="change-skema-confirm-btn">
                    <i class="bi bi-check-circle me-1"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── MODAL RENAME ── --}}
<div class="modal fade" id="renameBatchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Ubah Nama Batch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">BATCH ID SAAT INI</label>
                    <div class="form-control bg-light" style="font-family:monospace;font-size:0.85rem;">{{ $batchId }}
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nama baru <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="rename-input"
                        placeholder="cth: Angkatan Feb 2025, Kelas B" maxlength="50">
                    <small class="text-muted">Huruf, angka, spasi. Maks 50 karakter.</small>
                </div>
                <div class="p-3 bg-light rounded border mt-3">
                    <div class="small text-muted mb-1">Preview Batch ID baru:</div>
                    <code id="rename-preview" class="text-primary" style="font-size:0.9rem;">—</code>
                    <div class="small text-muted mt-2">
                        <i class="bi bi-info-circle me-1"></i>
                        Kode TUK <strong>({{ strtoupper($firstBatch->tuk->code ?? 'TUK') }})</strong>
                        dan suffix unik <strong>({{ substr($batchId, -6) }})</strong> tetap dipertahankan.
                    </div>
                </div>
                <div class="alert alert-warning mt-3 mb-0 py-2">
                    <small>
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Semua <strong>{{ $asesmens->count() }} peserta</strong> akan diperbarui dengan Batch ID baru.
                    </small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="rename-confirm-btn" disabled>
                    <i class="bi bi-check-circle me-1"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── MODAL MANDIRI — BA ── --}}
@php $adaMandiriDiBatch = $mandiriDalamBatch ?? collect(); @endphp
@if($adaMandiriDiBatch->isNotEmpty())
<div class="modal fade" id="modalMandiriBA" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Asesi Mandiri di Jadwal Batch
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Berikut asesi <strong>mandiri</strong> (bukan bagian dari batch ini) yang ada di jadwal yang sama.
                    Mereka <strong>akan ikut tercantum</strong> di Berita Acara batch ini karena berada di jadwal yang
                    sama.
                </p>
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama</th>
                            <th>Jadwal</th>
                            <th>Asesor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($adaMandiriDiBatch as $m)
                        <tr>
                            <td class="small">{{ $m->full_name }}</td>
                            <td class="small">{{ $m->schedule?->assessment_date?->translatedFormat('d M Y') ?? '-' }}
                            </td>
                            <td class="small">{{ $m->schedule?->asesor?->nama ?? '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Mengerti</button>
                <a href="{{ route('admin.berita-acara.batch.download', $batchId) }}" class="btn btn-warning">
                    <i class="bi bi-download me-1"></i>Download BA (termasuk mereka)
                </a>
            </div>
        </div>
    </div>
</div>

{{-- ── MODAL MANDIRI — SK ── --}}
<div class="modal fade" id="modalMandiriSK" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Asesi Mandiri di Jadwal Batch
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Asesi mandiri berikut ada di jadwal yang sama dengan batch ini.
                    Untuk SK Ujikom, hanya peserta kolektif dari batch ini yang akan masuk ke SK.
                    Asesi mandiri <strong>tidak ikut</strong> dalam SK ini.
                </p>
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama</th>
                            <th>Jadwal</th>
                            <th>BA</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($adaMandiriDiBatch as $m)
                        @php
                        $rekom = $m->schedule?->beritaAcara?->asesis
                        ->where('asesmen_id', $m->id)->first()?->rekomendasi;
                        @endphp
                        <tr>
                            <td class="small">{{ $m->full_name }}</td>
                            <td class="small">{{ $m->schedule?->assessment_date?->translatedFormat('d M Y') ?? '-' }}
                            </td>
                            <td class="text-center">
                                @if($rekom === 'K')
                                <span class="badge bg-success">K</span>
                                @elseif($rekom === 'BK')
                                <span class="badge bg-danger">BK</span>
                                @else
                                <span class="badge bg-secondary">-</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="alert alert-info border-0 py-2 mt-3 mb-0" style="font-size:.82rem;">
                    <i class="bi bi-info-circle me-1"></i>
                    Untuk membuat SK asesi mandiri, gunakan menu <strong>SK Hasil Ujikom Mandiri</strong> terpisah.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Mengerti, Lanjutkan</button>
            </div>
        </div>
    </div>
</div>
@endif

@include('admin.surveilans._modal')

@endsection

@push('scripts')
<script>
    $(document).ready(function() {

        const baBaseUrl = '{{ route("admin.berita-acara.batch.download", $batchId) }}';

        window.previewBA = function() {
            const tgl = document.getElementById('ba-tanggal-surat')?.value ?? '';
            const url = baBaseUrl + '?preview=1' + (tgl ? '&tanggal_surat=' + tgl : '');
            window.open(url, '_blank');
        };

        window.downloadBA = function() {
            const tgl = document.getElementById('ba-tanggal-surat')?.value ?? '';
            const url = baBaseUrl + (tgl ? '?tanggal_surat=' + tgl : '');
            window.location.href = url;
        };

        const tukCode = '{{ strtoupper($firstBatch->tuk->code ?? "TUK") }}';
        const suffix = '{{ substr($batchId, -6) }}';
        const batchId = @json($batchId);
        const renameUrl = '{{ route("admin.asesi.batch.rename", $batchId) }}';
        const changeSkemaUrl = '{{ route("admin.asesi.batch.change-skema", $batchId) }}'; // ← baru

        function slugify(text) {
            return text.toString().toUpperCase().trim()
                .replace(/\s+/g, '-')
                .replace(/[^A-Z0-9\-]/g, '')
                .replace(/\-+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        const tukSuffix = '-' + tukCode + '-' + suffix;
        const initName = batchId.endsWith(tukSuffix) ?
            batchId.slice(0, batchId.length - tukSuffix.length).replace(/-/g, ' ').trim() :
            '';
        $('#rename-input').val(initName);

        function updatePreview() {
            const val = $('#rename-input').val().trim();
            const slug = val ? slugify(val) : 'BATCH';
            const preview = slug + '-' + tukCode + '-' + suffix;
            $('#rename-preview').text(preview);
            $('#rename-confirm-btn').prop('disabled', val.length === 0);
        }
        $('#rename-input').on('input', updatePreview);
        updatePreview();

        $('#rename-confirm-btn').on('click', function() {
            const newName = $('#rename-input').val().trim();
            if (!newName) return;

            const $btn = $(this).prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...');

            $.ajax({
                url: renameUrl,
                method: 'PATCH',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    batch_name: newName,
                },
                success: function(res) {
                    if (res.success) {
                        const newId = res.new_batch_id;
                        $('#current-batch-id').text(newId);
                        $('#form-batch-id').val(newId);
                        $('#breadcrumb-batch').text('Batch ' + newId);
                        $('#renameBatchModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: 'Batch ID diubah: ' + newId,
                            timer: 2000,
                            showConfirmButton: false,
                        }).then(() => {
                            window.location.href = window.location.href
                                .replace(encodeURIComponent(batchId),
                                    encodeURIComponent(newId));
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: res.message
                        });
                        $btn.prop('disabled', false).html(
                            '<i class="bi bi-check-circle me-1"></i> Simpan');
                    }
                },
                error: function(xhr) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: xhr.responseJSON?.message ?? 'Terjadi kesalahan.'
                    });
                    $btn.prop('disabled', false).html(
                        '<i class="bi bi-check-circle me-1"></i> Simpan');
                },
            });
        });

        // ── Ganti Skema ── (baru)
        $('#change-skema-confirm-btn').on('click', function() {
            const skemaId = $('#skema-select').val();
            const skemaName = $('#skema-select option:selected').text().trim();
            const $btn = $(this).prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...');

            $.ajax({
                url: changeSkemaUrl,
                method: 'PATCH',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    skema_id: skemaId,
                },
                success: function(res) {
                    if (res.success) {
                        $('#current-skema-name').text(res.skema_name);
                        $('#changeSkemaModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: 'Skema diubah ke: ' + res.skema_name,
                            timer: 1800,
                            showConfirmButton: false,
                        }).then(() => window.location.reload());
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: res.message
                        });
                        $btn.prop('disabled', false).html(
                            '<i class="bi bi-check-circle me-1"></i> Simpan');
                    }
                },
                error: function(xhr) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: xhr.responseJSON?.message ?? 'Terjadi kesalahan.'
                    });
                    $btn.prop('disabled', false).html(
                        '<i class="bi bi-check-circle me-1"></i> Simpan');
                },
            });
        });
    });
</script>
@endpush