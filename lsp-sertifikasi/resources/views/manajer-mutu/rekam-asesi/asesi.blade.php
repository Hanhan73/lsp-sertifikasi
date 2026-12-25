@extends('layouts.app')
@section('title', $judul . ' — Rekaman Asesmen')
@section('page-title', 'Rekaman Asesmen')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@use('App\Http\Controllers\ManajerMutu\RekamAsesiController')

@section('content')

@include('manajer-mutu.rekam-asesi._header', ['judul' => $judul,
    'jejak' => [$tuk->name => route('manajer-mutu.rekam-asesi.tuk', $tuk), $judul => null]])

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex align-items-center">
        <span class="fw-semibold"><i class="bi bi-people me-1"></i>Asesi</span>
        <span class="badge bg-secondary ms-auto">{{ $asesmens->count() }} asesi</span>
    </div>
    <div class="card-body p-0">
        @if($asesmens->isEmpty())
        <div class="text-center text-muted py-5">Belum ada asesi.</div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Asesi</th>
                        @foreach(RekamAsesiController::DOKUMEN as $label)
                        <th class="text-center text-nowrap">{{ $label }}</th>
                        @endforeach
                        <th class="text-center">Semua</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($asesmens as $a)
                    @php $adaSatu = false; @endphp
                    <tr id="asesi-{{ $a->id }}">
                        <td>
                            <div class="fw-semibold">{{ $a->full_name }}</div>
                            <div class="text-muted">{{ $a->skema?->name ?? '-' }} · {{ $a->status_label }}</div>
                        </td>
                        @foreach(RekamAsesiController::DOKUMEN as $kunci => $label)
                        <td class="text-center">
                            @if($controller->ada($a, $kunci))
                            @php
                                $adaSatu = true;
                                $url = route('manajer-mutu.rekam-asesi.dokumen', [$a, $kunci]);
                                $status = $controller->status($a, $kunci);
                            @endphp
                            <button type="button" class="btn btn-sm btn-outline-primary btn-preview-dokumen"
                                data-kind="pdf" data-nama="{{ $label }} — {{ $a->full_name }}" data-file="{{ $label }} — {{ $a->full_name }}"
                                data-preview-url="{{ $url }}?preview=1" data-download-url="{{ $url }}"
                                title="Lihat {{ $label }}">
                                <i class="bi bi-eye"></i>
                            </button>
                            @if($status)
                            <div class="text-muted mt-1" style="font-size:.7rem;">{{ $status }}</div>
                            @endif
                            @else
                            <span class="text-muted" style="font-size:.75rem;">Belum ada</span>
                            @endif
                        </td>
                        @endforeach
                        <td class="text-center">
                            @if($adaSatu)
                            <a href="{{ route('manajer-mutu.rekam-asesi.zip', $a) }}" class="btn btn-sm btn-outline-success" title="Unduh semua dokumen (ZIP)">
                                <i class="bi bi-file-zip"></i>
                            </a>
                            @endif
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
