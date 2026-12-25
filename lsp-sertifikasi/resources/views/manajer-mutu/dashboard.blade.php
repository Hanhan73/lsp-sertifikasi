@extends('layouts.app')
@section('title', 'Dashboard Manajer Mutu')
@section('page-title', 'Dashboard')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@php
    $latar = ['primary' => '#eff6ff', 'success' => '#f0fdf4', 'warning' => '#fffbeb', 'info' => '#ecfeff', 'secondary' => '#f1f5f9', 'danger' => '#fef2f2'];
@endphp

@section('content')

<div class="mb-4">
    <h4 class="fw-bold mb-1">Sistem Manajemen Mutu</h4>
    <p class="text-muted mb-0" style="font-size:.875rem;">
        Selamat datang, <strong>{{ auth()->user()->name }}</strong> —
        {{ now()->translatedFormat('l, d F Y') }}
    </p>
</div>

{{-- ── Kartu jumlah per grup (Direktori, Audit & Surveilans) ── --}}
@foreach(\App\Models\DokumenManajerMutu::GRUP as $grup => $judulGrup)
<h6 class="fw-semibold mb-2"><i class="bi {{ $grup === 'direktori' ? 'bi-folder2' : 'bi-clipboard2-check' }} me-1 text-muted"></i>{{ $judulGrup }}</h6>
<div class="row g-3 mb-4">
    @foreach(array_filter($jenisList, fn ($j) => $j['grup'] === $grup) as $key => $item)
    <div class="col-6 col-md-4 {{ $grup === 'direktori' ? 'col-xl' : 'col-xl-3' }}">
        <a href="{{ \App\Models\DokumenManajerMutu::urlJenis($key) }}" class="text-decoration-none text-reset">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3 p-3">
                    <div class="rounded-3 d-none d-sm-flex align-items-center justify-content-center flex-shrink-0"
                        style="width:44px;height:44px;background:{{ $latar[$item['warna']] ?? '#f1f5f9' }};">
                        <i class="bi {{ $item['icon'] }} text-{{ $item['warna'] }}" style="font-size:1.2rem;"></i>
                    </div>
                    <div class="flex-grow-1" style="min-width:0;">
                        <div class="text-muted small text-truncate">{{ $item['label'] }}</div>
                        @if($item['punya_status'])
                        <div class="fw-bold fs-4 lh-1">{{ $berlaku[$key] ?? 0 }}</div>
                        <div class="text-muted" style="font-size:.72rem;">berlaku dari {{ $jumlah[$key] ?? 0 }} dokumen</div>
                        @else
                        <div class="fw-bold fs-4 lh-1">{{ $jumlah[$key] ?? 0 }}</div>
                        <div class="text-muted" style="font-size:.72rem;">dokumen</div>
                        @endif
                    </div>
                </div>
            </div>
        </a>
    </div>
    @endforeach
</div>
@endforeach

{{-- ── Progres surveillance ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <div class="fw-semibold"><i class="bi bi-clipboard-data text-primary me-2"></i>Progres Surveillance Asesi</div>
            <a href="{{ route('manajer-mutu.surveilans.index') }}" class="btn btn-sm btn-outline-primary ms-auto">
                Lihat Rekap <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
        @if($surveilans['total'] === 0)
        <div class="text-muted small">Belum ada asesi kompeten yang tercatat.</div>
        @else
        <div class="d-flex flex-wrap gap-2 small mb-2">
            <span><strong>{{ $surveilans['sudah'] }}</strong> dari <strong>{{ $surveilans['total'] }}</strong> asesi kompeten sudah mengisi</span>
            <span class="text-muted">·</span>
            <span><strong>{{ $surveilans['terverifikasi'] }}</strong> terverifikasi</span>
        </div>
        <div class="progress" style="height:10px;" role="progressbar" aria-label="Progres surveillance"
            aria-valuenow="{{ $surveilans['persen'] ?? 0 }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar bg-success" style="width: {{ $surveilans['persen'] ?? 0 }}%"></div>
        </div>
        <div class="text-muted mt-1" style="font-size:.75rem;">{{ $surveilans['persen'] ?? 0 }}%</div>
        @endif
    </div>
</div>

{{-- ── Dokumen terakhir diunggah ── --}}
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 fw-semibold">
        <i class="bi bi-clock-history text-primary me-2"></i>Dokumen Terakhir Diunggah
    </div>
    <div class="card-body p-0">
        @if($terbaru->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="bi bi-inbox d-block mb-2" style="font-size:2.5rem;opacity:.5;"></i>
            <div class="fw-semibold text-dark mb-1">Belum ada dokumen</div>
            <div class="small">Dokumen yang diunggah di menu Direktori akan tampil di sini.</div>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Nama Dokumen</th>
                        <th>Jenis</th>
                        <th>Keterangan</th>
                        <th class="text-nowrap">Tanggal Dokumen</th>
                        <th class="text-nowrap">Diunggah</th>
                        <th class="text-center">Preview</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($terbaru as $dok)
                    @php $j = $jenisList[$dok->jenis] ?? ['label' => $dok->jenis, 'icon' => 'bi-file-earmark', 'warna' => 'secondary']; @endphp
                    <tr>
                        <td style="min-width:180px;">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi {{ $dok->ikon_file }} fs-5 flex-shrink-0"></i>
                                <div style="min-width:0;">
                                    <div class="fw-semibold">{{ $dok->nama_dokumen }}</div>
                                    <div class="text-muted text-truncate" style="font-size:.75rem;max-width:240px;">
                                        {{ $dok->file_name }} · {{ $dok->ukuran_label }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge bg-{{ $j['warna'] }}-subtle text-{{ $j['warna'] }}-emphasis border">
                                <i class="bi {{ $j['icon'] }} me-1"></i>{{ $j['label'] }}
                            </span>
                        </td>
                        <td>@include('manajer-mutu.partials.keterangan', ['dok' => $dok])</td>
                        <td class="text-nowrap">{{ $dok->tanggal_dokumen->translatedFormat('j F Y') }}</td>
                        <td class="text-nowrap text-muted">{{ $dok->created_at?->diffForHumans() }}</td>
                        <td class="text-center">
                            @include('manajer-mutu.partials.preview-button', ['dok' => $dok])
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>

@include('manajer-mutu.partials.preview-modal')

@endsection
