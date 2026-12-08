{{-- Isi modal detail jawaban surveilans (read-only) --}}
@if(!$surveilans?->isSubmitted())
<div class="text-center text-muted py-4">
    <i class="bi bi-inbox fs-2 d-block mb-2"></i>Asesi belum mengisi formulir surveilans.
</div>
@else
@php $likert = $cfg['likert']; @endphp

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
        <a href="{{ route('admin.surveilans.pdf', [$asesmen, 'preview' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1"></i>Lihat PDF
        </a>
        <a href="{{ route('admin.surveilans.pdf', $asesmen) }}" class="btn btn-sm btn-success">
            <i class="bi bi-download me-1"></i>Unduh PDF
        </a>
    </div>
</div>

{{-- Status verifikasi petugas (form TTD ada di kerangka modal, diisi lewat data-* ini) --}}
<div id="surv-meta" class="d-none"
     data-verifikasi-url="{{ route('admin.surveilans.verifikasi', $asesmen) }}"
     data-nama="{{ $surveilans->petugas_surveilans ?: auth()->user()->name }}"
     data-verified="{{ $surveilans->isVerified() ? 1 : 0 }}"></div>

@if($surveilans->isVerified())
<div class="alert alert-success d-flex align-items-center gap-3 py-2 mb-3">
    @if($surveilans->ttd_petugas_image)
    <img src="{{ $surveilans->ttd_petugas_image }}" alt="TTD petugas" style="height:44px;background:#fff;border-radius:4px;padding:2px;">
    @endif
    <div class="small">
        <i class="bi bi-patch-check-fill me-1"></i><strong>Diverifikasi & ditandatangani</strong>
        oleh <strong>{{ $surveilans->petugas_surveilans }}</strong><br>
        <span class="text-muted">{{ $surveilans->diverifikasi_at->translatedFormat('d M Y H:i') }}</span>
    </div>
</div>
@else
<div class="alert alert-warning py-2 mb-3 small">
    <i class="bi bi-hourglass-split me-1"></i><strong>Menunggu verifikasi.</strong>
    Periksa jawaban di bawah, lalu verifikasi & tanda tangani di bagian bawah modal.
    Kolom petugas di PDF masih kosong sampai diverifikasi.
</div>
@endif

@foreach($cfg['sections'] as $section)
<h6 class="fw-bold mt-3 mb-2 small text-primary">{{ $section['title'] }}</h6>
<table class="table table-sm table-bordered small mb-2">
    @foreach($section['questions'] as $q)
    @php $v = $jawaban[$q['key']] ?? null; @endphp
    @if($q['type'] === 'likert')
        <tr class="table-light"><th style="width:36px;" class="text-center">No.</th><th>Pernyataan</th><th class="text-center" style="width:150px;">Nilai</th></tr>
        @foreach($q['statements'] as $i => $s)
        <tr>
            <td class="text-center">{{ $i + 1 }}</td>
            <td>{{ $s }}</td>
            <td class="text-center">
                @if(isset($v[$i]))<strong>{{ $v[$i] }}</strong> <span class="text-muted">– {{ $likert[$v[$i]] ?? '' }}</span>@else - @endif
            </td>
        </tr>
        @endforeach
    @elseif($q['type'] === 'agree')
        <tr><td colspan="3">
            <i class="bi {{ $v ? 'bi-check-square-fill text-success' : 'bi-square' }} me-1"></i>{{ $q['text'] }}
        </td></tr>
    @else
        <tr>
            <td style="width:45%;" class="text-muted">{{ $q['no'] }}. {{ $q['label'] }}</td>
            <td colspan="2">
                @if(is_array($v))
                    @foreach($v as $item)<span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1 mb-1">{{ $item }}</span>@endforeach
                @elseif(filled($v))
                    {!! nl2br(e($q['type'] === 'date' ? \Carbon\Carbon::parse($v)->translatedFormat('d F Y') : $v)) !!}
                @else
                    <span class="text-muted">-</span>
                @endif
            </td>
        </tr>
    @endif
    @endforeach
</table>
@endforeach

<div class="small text-muted">
    Rata-rata penerapan: <strong>{{ $surveilans->rata_penerapan ?? '-' }}</strong> &middot;
    Rata-rata manfaat: <strong>{{ $surveilans->rata_manfaat ?? '-' }}</strong>
</div>
@endif
