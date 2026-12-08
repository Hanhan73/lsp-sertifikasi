{{-- Sel kolom "Surveilans" di tabel peserta admin. Butuh $asesmen (eager: surveilans, beritaAcaraAsesi). --}}
@php $statusSurv = $asesmen->statusSurveilans(); @endphp
@if($statusSurv === \App\Models\Asesmen::SURVEILANS_HIDDEN)
    <span class="text-muted" title="Belum Kompeten — tidak mendapat formulir surveilans">–</span>
@elseif($asesmen->surveilans?->isSubmitted())
    <button type="button" class="btn btn-link p-0 border-0 btn-surveilans-detail"
            data-url="{{ route('admin.surveilans.detail', $asesmen) }}"
            title="{{ $asesmen->surveilans->isVerified()
                ? 'Terverifikasi ' . $asesmen->surveilans->diverifikasi_at->translatedFormat('d M Y H:i') . ' — klik untuk lihat'
                : 'Sudah diisi, menunggu verifikasi & TTD petugas — klik untuk verifikasi' }}">
        @if($asesmen->surveilans->isVerified())
            <i class="bi bi-patch-check-fill text-success"></i>
        @else
            <i class="bi bi-hourglass-split text-warning"></i>
        @endif
    </button>
@elseif($statusSurv === \App\Models\Asesmen::SURVEILANS_OPEN)
    <i class="bi bi-dash-circle text-muted" title="Belum diisi asesi"></i>
@else
    <i class="bi bi-lock-fill text-secondary opacity-50" title="Belum bisa diisi — menunggu sertifikat terbit"></i>
@endif
