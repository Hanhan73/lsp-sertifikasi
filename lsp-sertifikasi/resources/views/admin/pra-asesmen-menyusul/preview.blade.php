@extends('layouts.app')

@section('title', 'Pratinjau Impor Pra-Asesmen Menyusul')
@section('page-title', 'Pratinjau Impor Dokumen Pra-Asesmen')

@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.asesi.batch.show', $batchId) }}">Batch {{ $batchId }}</a></li>
        <li class="breadcrumb-item active">Pratinjau Impor</li>
    </ol>
</nav>

@php
$label = [
    'baru'     => ['Baru', 'success'],
    'menimpa'  => ['Akan menimpa', 'warning'],
    'dilewati' => ['Dilewati (sudah diverifikasi)', 'secondary'],
    'error'    => ['Error', 'danger'],
];
$siapProses = ($counts['baru'] ?? 0) + ($counts['menimpa'] ?? 0) + ($counts['dilewati'] ?? 0);
@endphp

<div class="row g-3 mb-3">
    @foreach($label as $key => [$text, $color])
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm">
            <div class="card-body py-2">
                <div class="small text-muted">{{ $text }}</div>
                <div class="fs-4 fw-bold text-{{ $color }}">{{ $counts[$key] ?? 0 }}</div>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table me-2 text-primary"></i>{{ $rows->count() }} baris terbaca</span>
        <form action="{{ route('admin.pra-asesmen-menyusul.confirm', $batchId) }}" method="POST"
            onsubmit="return confirm('Proses {{ $siapProses }} baris? Dokumen APL-01, APL-02, dan FR.AK.01 akan dibuat/diisi oleh LSP.')">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <a href="{{ route('admin.asesi.batch.show', $batchId) }}" class="btn btn-sm btn-outline-secondary">Batal</a>
            <button type="submit" class="btn btn-sm btn-primary" {{ $siapProses === 0 ? 'disabled' : '' }}>
                <i class="bi bi-check2-circle me-1"></i>Konfirmasi & Proses ({{ $siapProses }})
            </button>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height:65vh;">
            <table class="table table-sm table-hover align-middle mb-0" style="font-size:.8rem;">
                <thead class="table-light sticky-top">
                    <tr>
                        <th>Baris</th><th>ID</th><th>Nama</th><th>NIK</th><th>Tgl Lahir</th><th>L/P</th>
                        <th>Status</th><th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                    @php [$text, $color] = $label[$row['status']]; @endphp
                    <tr class="{{ $row['status'] === 'error' ? 'table-danger' : '' }}">
                        <td class="text-muted">{{ $row['baris'] }}</td>
                        <td>{{ $row['asesmen_id'] ?? '-' }}</td>
                        <td>{{ $row['nama'] }}</td>
                        <td class="font-monospace">{{ $row['data']['nik'] ?? '-' }}</td>
                        <td>{{ isset($row['data']['birth_date']) ? \Carbon\Carbon::parse($row['data']['birth_date'])->format('d/m/Y') : '-' }}</td>
                        <td>{{ $row['data']['gender'] ?? '-' }}</td>
                        <td><span class="badge bg-{{ $color }}">{{ $text }}</span></td>
                        <td class="small">
                            {{ implode(' ', $row['errors']) }}
                            @if($row['status'] !== 'error' && empty($row['data']['birth_date']))
                            <span class="text-warning-emphasis">Tanpa tanggal lahir: APL-01 belum dibuat.</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
