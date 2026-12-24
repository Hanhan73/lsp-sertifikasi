@extends('layouts.app')
@section('title', 'Dashboard Manajer Mutu')
@section('page-title', 'Dashboard')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@php
    $latar = ['primary' => '#eff6ff', 'success' => '#f0fdf4', 'warning' => '#fffbeb'];
@endphp

@section('content')

<div class="mb-4">
    <h4 class="fw-bold mb-1">Dashboard</h4>
    <p class="text-muted mb-0" style="font-size:.875rem;">
        Selamat datang, <strong>{{ auth()->user()->name }}</strong> —
        {{ now()->translatedFormat('l, d F Y') }}
    </p>
</div>

{{-- ── Kartu jumlah dokumen ── --}}
<div class="row g-3 mb-4">
    @foreach($jenisList as $key => $item)
    <div class="col-12 col-sm-4">
        <a href="{{ route('manajer-mutu.dokumen.index', $key) }}" class="text-decoration-none text-reset">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3 p-3">
                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
                        style="width:48px;height:48px;background:{{ $latar[$item['warna']] ?? '#f1f5f9' }};">
                        <i class="bi {{ $item['icon'] }} text-{{ $item['warna'] }}" style="font-size:1.3rem;"></i>
                    </div>
                    <div class="flex-grow-1">
                        <div class="text-muted small">{{ $item['label'] }}</div>
                        <div class="fw-bold fs-4 lh-1">{{ $jumlah[$key] ?? 0 }}</div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>
    @endforeach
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
            <div class="small">Dokumen yang diunggah di menu Arsip, Pedoman, atau Dokumen Mutu akan tampil di sini.</div>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Nama Dokumen</th>
                        <th>Jenis</th>
                        <th>Kategori</th>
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
                        <td><span class="badge bg-light text-dark border">{{ $dok->kategori }}</span></td>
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
