@extends('layouts.app')
@section('title', 'Cek Impor MUK — Direktori SMM')
@section('page-title', 'Impor MUK')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@php
    $perSkema = collect($hasil['baris'])->where('status', 'baru')->groupBy('skema')
        ->map(fn ($isi) => $isi->groupBy('folder')->map->count());
    $lewat = collect($hasil['baris'])->where('status', 'lewat');
    $ada   = collect($hasil['baris'])->where('status', 'ada');
@endphp

@section('content')
<div class="mb-3">
    <a href="{{ route('manajer-mutu.muk.index') }}" class="text-decoration-none small"><i class="bi bi-arrow-left me-1"></i>Kembali ke MUK</a>
    <h4 class="fw-bold mt-2 mb-1"><i class="bi bi-file-earmark-zip text-info me-2"></i>Cek Impor MUK</h4>
    <p class="text-muted small mb-0">
        {{ $namaZip }} → Tahun <strong>{{ $tahun }}</strong>@if($tahunBaru) <span class="badge bg-info-subtle text-info-emphasis border">tahun baru</span>@endif.
        Belum ada yang disimpan.
    </p>
</div>

<div class="row g-3 mb-3">
    @foreach([['File baru', $hasil['baru'], 'success', 'bi-file-earmark-plus'], ['Sudah ada', $hasil['ada'], 'secondary', 'bi-files'], ['Dilewati', $hasil['lewat'], 'warning', 'bi-exclamation-triangle'], ['Skema / folder baru', $hasil['skema'] . ' / ' . $hasil['folder'], 'info', 'bi-folder-plus']] as [$label, $nilai, $warna, $ikon])
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body p-3">
            <div class="text-muted small"><i class="bi {{ $ikon }} text-{{ $warna }} me-1"></i>{{ $label }}</div>
            <div class="fw-bold fs-4">{{ $nilai }}</div>
        </div></div>
    </div>
    @endforeach
</div>

@if($hasil['baru'] > 0)
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold small"><i class="bi bi-diagram-3 me-1"></i>Yang akan diimpor</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>Skema</th><th>Folder</th><th class="text-end">File</th></tr></thead>
            <tbody>
            @foreach($perSkema as $namaSkema => $folders)
                @foreach($folders as $namaFolder => $n)
                <tr>
                    <td class="{{ $loop->first ? 'fw-semibold' : 'text-muted' }}">{{ $loop->first ? $namaSkema : '' }}</td>
                    <td><i class="bi bi-folder me-1 text-muted"></i>{{ $namaFolder }}</td>
                    <td class="text-end">{{ $n }}</td>
                </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($lewat->isNotEmpty())
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Dilewati ({{ $lewat->count() }})</div>
    <div class="table-responsive" style="max-height:320px;">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>File</th><th>Skema / Folder</th><th>Alasan</th></tr></thead>
            <tbody>
            @foreach($lewat as $b)
            <tr><td>{{ $b['nama'] }}</td><td class="text-muted">{{ $b['skema'] ? $b['skema'] . ' / ' . $b['folder'] : '-' }}</td><td>{{ $b['ket'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($ada->isNotEmpty())
<p class="small text-muted"><i class="bi bi-info-circle me-1"></i>{{ $ada->count() }} file sudah ada di folder yang sama dan akan dilewati.</p>
@endif

<div class="d-flex flex-wrap gap-2">
    <form method="POST" action="{{ route('manajer-mutu.muk.impor.batal') }}">
        @csrf
        <button class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1"></i>Batal</button>
    </form>
    @if($hasil['baru'] > 0)
    <form method="POST" action="{{ route('manajer-mutu.muk.impor.proses') }}" id="formProses">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <button class="btn btn-primary" id="btnProses"><i class="bi bi-check2-circle me-1"></i>Proses Impor {{ $hasil['baru'] }} File</button>
    </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
const fp = document.getElementById('formProses');
if (fp) fp.addEventListener('submit', function () {
    const b = document.getElementById('btnProses');
    b.disabled = true;
    b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengimpor... jangan tutup halaman ini';
});
</script>
@endpush
