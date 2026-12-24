{{-- Isi modal jawaban surveilans untuk Manajer Mutu (read-only, tanpa verifikasi). --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="fw-bold">{{ $asesmen->full_name }}</div>
        <div class="small text-muted">{{ $asesmen->skema?->name }}</div>
        <div class="small mt-1">
            <span class="badge bg-success-subtle text-success border border-success-subtle">
                <i class="bi bi-send-check me-1"></i>Diisi: {{ $surveilans->submitted_at->translatedFormat('d M Y H:i') }}
            </span>
            <span class="badge bg-light text-dark border">
                <i class="bi bi-clock-history me-1"></i>Terakhir diubah: {{ $surveilans->updated_at->translatedFormat('d M Y H:i') }}
            </span>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('manajer-mutu.surveilans.pdf', [$asesmen, 'preview' => 1]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1"></i>Lihat PDF
        </a>
        <a href="{{ route('manajer-mutu.surveilans.pdf', $asesmen) }}" class="btn btn-sm btn-success">
            <i class="bi bi-download me-1"></i>Unduh PDF
        </a>
    </div>
</div>

@if($surveilans->isVerified())
<div class="alert alert-success py-2 mb-3 small">
    <i class="bi bi-patch-check-fill me-1"></i><strong>Terverifikasi</strong>
    oleh <strong>{{ $surveilans->petugas_surveilans }}</strong>
    <span class="text-muted">· {{ $surveilans->diverifikasi_at->translatedFormat('d M Y H:i') }}</span>
</div>
@else
<div class="alert alert-warning py-2 mb-3 small">
    <i class="bi bi-hourglass-split me-1"></i><strong>Belum diverifikasi.</strong>
    Verifikasi dan tanda tangan petugas dilakukan oleh admin.
</div>
@endif

@include('partials.surveilans-jawaban')
