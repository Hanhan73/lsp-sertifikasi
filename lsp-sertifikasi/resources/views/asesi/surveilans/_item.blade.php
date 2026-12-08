{{--
    Item dokumen "Surveilans" (setelah FR.AK.04) di halaman asesi.
    $asesmen wajib ada; $variant = 'compact' (list jadwal) | 'full' (halaman dokumen).
    Tidak tampil sama sekali untuk asesi Belum Kompeten.
--}}
@php
    $svStatus = $asesmen->statusSurveilans();
    $sv       = $asesmen->surveilans;
    $svDone   = (bool) $sv?->isSubmitted();
    $svOpen   = $svStatus === \App\Models\Asesmen::SURVEILANS_OPEN;
@endphp

@if($svStatus !== \App\Models\Asesmen::SURVEILANS_HIDDEN)
@if(($variant ?? 'compact') === 'compact')
<a href="{{ route('asesi.surveilans') }}"
   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3 {{ $svOpen ? '' : 'bg-light' }}">
    <i class="bi {{ $svDone ? 'bi-clipboard-check-fill text-success' : ($svOpen ? 'bi-clipboard-data text-primary' : 'bi-lock-fill text-muted') }} fs-5 flex-shrink-0"></i>
    <div class="flex-grow-1">
        <div class="fw-semibold small">Surveilans</div>
        <div class="text-muted" style="font-size:.78rem;">
            {{ $svOpen ? 'Surveilans Pemegang Sertifikat' : config('surveilans.pesan_terkunci') }}
        </div>
    </div>
    @if($svDone)
    <span class="badge bg-success" style="font-size:.68rem;"><i class="bi bi-check-lg me-1"></i>Sudah Diisi</span>
    @elseif($svOpen)
    <span class="badge bg-primary" style="font-size:.68rem;">Isi Sekarang</span>
    @else
    <span class="badge bg-secondary" style="font-size:.68rem;"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
    @endif
    <i class="bi bi-chevron-right text-muted small"></i>
</a>
@else
<div class="list-group-item px-4 py-3 {{ $svOpen ? '' : 'bg-light' }}">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="fs-4 {{ $svDone ? 'text-success' : ($svOpen ? 'text-primary' : 'text-secondary') }}">
                <i class="bi {{ $svDone ? 'bi-clipboard-check-fill' : ($svOpen ? 'bi-clipboard-data' : 'bi-lock-fill') }}"></i>
            </div>
            <div>
                <div class="fw-semibold">Surveilans Pemegang Sertifikat Kompetensi</div>
                <div class="text-muted small mt-1">
                    {{ $svOpen ? 'Pemantauan penerapan dan manfaat kompetensi setelah sertifikasi.' : config('surveilans.pesan_terkunci') }}
                </div>
                <div class="mt-1">
                    @if($svDone)
                    <span class="badge bg-success">Sudah Diisi</span>
                    <span class="text-muted small ms-2">{{ $sv->submitted_at->translatedFormat('d/m/Y H:i') }}</span>
                    @elseif($svOpen)
                    <span class="badge bg-light text-secondary border">Belum Diisi</span>
                    @else
                    <span class="badge bg-secondary"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 flex-shrink-0">
            @if($svDone)
            <a href="{{ route('asesi.surveilans.pdf', ['preview' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-eye me-1"></i>Lihat
            </a>
            <a href="{{ route('asesi.surveilans.pdf') }}" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download me-1"></i>Unduh PDF
            </a>
            <a href="{{ route('asesi.surveilans', ['edit' => 1]) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-pencil-square me-1"></i>Edit Jawaban
            </a>
            @elseif($svOpen)
            <a href="{{ route('asesi.surveilans') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-pencil me-1"></i>Isi Formulir
            </a>
            @else
            <button type="button" class="btn btn-sm btn-outline-secondary" disabled>
                <i class="bi bi-lock-fill me-1"></i>Terkunci
            </button>
            @endif
        </div>
    </div>
</div>
@endif
@endif
