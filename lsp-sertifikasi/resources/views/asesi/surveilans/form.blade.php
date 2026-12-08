@extends('layouts.app')
@section('title', 'Surveilans Pemegang Sertifikat')
@section('page-title', 'Surveilans Pemegang Sertifikat')

@section('sidebar')
@include('asesi.partials.sidebar')
@endsection

@push('styles')
<style>
.pertanyaan-card {
    border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px;
    margin-bottom: 10px; background: #fff; transition: border-color .2s, background .2s;
}
.pertanyaan-card.answered { border-color: #3b82f6; background: #f0f7ff; }
.pertanyaan-card.is-invalid { border-color: #dc3545; background: #fff5f5; }
.pertanyaan-label { font-size: .95rem; color: #1e293b; font-weight: 600; }
.opsi-group { display: flex; flex-wrap: wrap; gap: 8px 18px; margin-top: 10px; }
.opsi-group label { display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: .9rem; }
.opsi-group input { width: 16px; height: 16px; cursor: pointer; }
.section-title { font-weight: 700; color: #0f172a; border-left: 4px solid #0d6efd; padding-left: 10px; margin: 26px 0 12px; }
.likert-table th, .likert-table td { vertical-align: middle; }
.likert-table td.nilai { text-align: center; width: 56px; }
.likert-table input { width: 18px; height: 18px; cursor: pointer; }
.likert-table tr.is-invalid td { background: #fff5f5; }
.req { color: #dc3545; }
fieldset:disabled .opsi-group label, fieldset:disabled .likert-table input { cursor: default; }
</style>
@endpush

@section('content')

@php
    $isSubmitted = (bool) $surveilans?->isSubmitted();
    $sections    = $cfg['sections'];
    $likertLbl   = $cfg['likert'];
@endphp

{{-- ── Status Banner ── --}}
@if(!$bolehIsi)
<div class="alert alert-secondary d-flex align-items-center gap-3 mb-4">
    <i class="bi bi-lock-fill fs-4 flex-shrink-0"></i>
    <div><strong>Formulir belum dapat diisi.</strong><br>
        <span class="small">{{ $cfg['pesan_terkunci'] }}</span></div>
</div>
@elseif($isSubmitted && !$modeEdit)
<div class="alert alert-success d-flex align-items-center gap-3 mb-4 flex-wrap">
    <i class="bi bi-check-circle-fill fs-4 flex-shrink-0"></i>
    <div class="flex-grow-1">
        <strong>Sudah diisi</strong> pada {{ $surveilans->submitted_at->translatedFormat('d M Y H:i') }}
        @if($surveilans->updated_at->gt($surveilans->submitted_at->copy()->addMinute()))
        <br><span class="text-muted small">Terakhir diubah {{ $surveilans->updated_at->translatedFormat('d M Y H:i') }}</span>
        @endif
        <br>
        @if($surveilans->isVerified())
            <span class="badge bg-success-subtle text-success border border-success-subtle mt-1">
                <i class="bi bi-patch-check-fill me-1"></i>Diverifikasi LSP {{ $surveilans->diverifikasi_at->translatedFormat('d M Y H:i') }}
            </span>
        @else
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mt-1">
                <i class="bi bi-hourglass-split me-1"></i>Menunggu verifikasi & tanda tangan petugas LSP
            </span>
        @endif
    </div>
    <div class="d-flex gap-2 flex-shrink-0 flex-wrap">
        <a href="{{ route('asesi.surveilans.pdf', ['preview' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1"></i>Lihat PDF
        </a>
        <a href="{{ route('asesi.surveilans.pdf') }}" class="btn btn-sm btn-success">
            <i class="bi bi-download me-1"></i>Unduh PDF
        </a>
        <a href="{{ route('asesi.surveilans', ['edit' => 1]) }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil-square me-1"></i>Edit Jawaban
        </a>
    </div>
</div>
@elseif($isSubmitted && $modeEdit)
<div class="alert alert-info d-flex align-items-center gap-3 mb-4">
    <i class="bi bi-pencil-square fs-4 flex-shrink-0"></i>
    <div>Anda sedang <strong>mengubah jawaban</strong>. Simpan untuk memperbarui formulir.
        @if($surveilans->isVerified())
        <br><span class="small">Jawaban ini sudah diverifikasi LSP — bila disimpan, verifikasi akan dibatalkan dan menunggu verifikasi ulang.</span>
        @endif
    </div>
</div>
@endif

<div class="card shadow-sm">
    <div class="card-header bg-primary text-white d-flex align-items-center gap-2">
        <i class="bi bi-clipboard-data fs-5"></i>
        <h5 class="mb-0">{{ $cfg['judul_form'] }}</h5>
        @if($isSubmitted)
        <span class="badge bg-success ms-auto">Sudah Diisi</span>
        @elseif($bolehIsi)
        <span class="badge bg-light text-dark ms-auto">Belum Diisi</span>
        @else
        <span class="badge bg-secondary ms-auto"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
        @endif
    </div>
    <div class="card-body">

        <p class="text-muted small mb-1">{{ $cfg['deskripsi'] }}</p>
        <p class="small mb-0"><strong>Tujuan:</strong> {{ $cfg['tujuan'] }}</p>

        <form id="form-surveilans" onsubmit="return false" novalidate>
        <fieldset {{ $modeEdit ? '' : 'disabled' }} style="{{ $bolehIsi ? '' : 'opacity:.55;' }}">

        @foreach($sections as $section)
            <h6 class="section-title">{{ $section['title'] }}</h6>

            @foreach($section['questions'] as $q)
            @php
                $key   = $q['key'];
                $val   = $values[$key] ?? null;
                $isReq = $q['required'] ?? false;
            @endphp

            {{-- ── Isian singkat / tanggal ── --}}
            @if(in_array($q['type'], ['text', 'date']))
            @php $ro = in_array($key, $readonlyKeys); @endphp
            <div class="row g-2 align-items-center mb-2" data-q="{{ $key }}">
                <label class="col-md-5 col-form-label small fw-semibold" for="f-{{ $key }}">
                    {{ $q['no'] }}. {{ $q['label'] }} @if($isReq)<span class="req">*</span>@endif
                </label>
                <div class="col-md-7">
                    <input type="{{ $q['type'] }}" class="form-control form-control-sm {{ $ro ? 'bg-light' : '' }}"
                           id="f-{{ $key }}" name="{{ $key }}" value="{{ $val }}" {{ $ro ? 'readonly' : '' }}
                           maxlength="255">
                    @if($ro)<div class="form-text" style="font-size:.72rem;"><i class="bi bi-database me-1"></i>Data dari sistem</div>@endif
                    <div class="invalid-feedback"></div>
                </div>
            </div>

            {{-- ── Pilihan ganda / kotak centang ── --}}
            @elseif(in_array($q['type'], ['radio', 'checkbox']))
            <div class="pertanyaan-card {{ filled($val) ? 'answered' : '' }}" data-q="{{ $key }}"
                 @if($key === 'kendala') id="wrap-kendala" @endif>
                <div class="pertanyaan-label">{{ $q['no'] }}. {{ $q['label'] }} @if($isReq)<span class="req">*</span>@endif</div>
                @if($q['type'] === 'checkbox')<div class="text-muted" style="font-size:.78rem;">Boleh pilih lebih dari satu.</div>@endif
                <div class="opsi-group">
                    @foreach($q['options'] as $opt)
                    <label>
                        @if($q['type'] === 'radio')
                        <input type="radio" name="{{ $key }}" value="{{ $opt }}" {{ $val === $opt ? 'checked' : '' }}>
                        @else
                        <input type="checkbox" name="{{ $key }}[]" value="{{ $opt }}" {{ in_array($opt, (array) $val, true) ? 'checked' : '' }}>
                        @endif
                        {{ $opt }}
                    </label>
                    @endforeach
                </div>
                <div class="invalid-feedback d-block small"></div>
            </div>

            {{-- ── Paragraf ── --}}
            @elseif($q['type'] === 'textarea')
            <div class="pertanyaan-card {{ filled($val) ? 'answered' : '' }}" data-q="{{ $key }}"
                 @if(isset($q['required_if'])) id="wrap-{{ $key }}" data-show-if="{{ $q['required_if'][0] }}" data-show-value="{{ $q['required_if'][1] }}" @endif>
                <label class="pertanyaan-label d-block" for="f-{{ $key }}">
                    {{ $q['no'] }}. {{ $q['label'] }}
                    @if($isReq || isset($q['required_if']))<span class="req">*</span>@else<span class="text-muted fw-normal small">(opsional)</span>@endif
                </label>
                <textarea class="form-control form-control-sm mt-2" id="f-{{ $key }}" name="{{ $key }}" rows="3" maxlength="3000">{{ $val }}</textarea>
                <div class="invalid-feedback d-block small"></div>
            </div>

            {{-- ── Skala Likert ── --}}
            @elseif($q['type'] === 'likert')
            <p class="small text-muted mb-1">{{ $cfg['petunjuk_likert'] }}</p>
            <p class="small mb-2"><strong>Skala:</strong>
                @foreach($likertLbl as $n => $lbl){{ $n }} = {{ $lbl }}@if(!$loop->last); @endif @endforeach
            </p>
            <div class="table-responsive" data-q="{{ $key }}">
                <table class="table table-bordered table-sm likert-table mb-1">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:40px;">No.</th>
                            <th>PERNYATAAN</th>
                            @foreach(array_keys($likertLbl) as $n)<th class="text-center" title="{{ $likertLbl[$n] }}">{{ $n }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($q['statements'] as $i => $stmt)
                        <tr data-likert-row="{{ $key }}.{{ $i }}">
                            <td class="text-center">{{ $i + 1 }}</td>
                            <td class="small">{{ $stmt }}</td>
                            @foreach(array_keys($likertLbl) as $n)
                            <td class="nilai">
                                <input type="radio" name="{{ $key }}[{{ $i }}]" value="{{ $n }}"
                                       {{ (int) ($val[$i] ?? 0) === $n ? 'checked' : '' }} aria-label="{{ $likertLbl[$n] }}">
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="invalid-feedback d-block small mb-2"></div>
            </div>

            {{-- ── Pernyataan responden ── --}}
            @elseif($q['type'] === 'agree')
            <div class="pertanyaan-card {{ $val ? 'answered' : '' }}" data-q="{{ $key }}">
                <p class="small mb-2">{{ $q['text'] }}</p>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="f-{{ $key }}" name="{{ $key }}" value="1" {{ $val ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold small" for="f-{{ $key }}">{{ $q['label'] }} <span class="req">*</span></label>
                </div>
                <div class="invalid-feedback d-block small"></div>
            </div>
            @endif
            @endforeach
        @endforeach

        </fieldset>
        </form>

        <div class="d-flex justify-content-between flex-wrap gap-2 mt-4">
            <a href="{{ route('asesi.schedule') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Jadwal
            </a>
            @if($modeEdit)
            <div class="d-flex gap-2">
                @if($isSubmitted)
                <a href="{{ route('asesi.surveilans') }}" class="btn btn-outline-secondary">Batal</a>
                @endif
                <button type="button" class="btn btn-primary" id="btn-submit" onclick="submitSurveilans()">
                    <i class="bi bi-send me-1"></i> {{ $isSubmitted ? 'Simpan Perubahan' : 'Kirim Jawaban' }}
                </button>
            </div>
            @endif
        </div>

    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('form-surveilans');

    // Pertanyaan bersyarat (kendala muncul hanya jika ada_kendala = Ya)
    function syncConditional() {
        form.querySelectorAll('[data-show-if]').forEach(wrap => {
            const src  = form.querySelector(`input[name="${wrap.dataset.showIf}"]:checked`);
            const show = src && src.value === wrap.dataset.showValue;
            wrap.style.display = show ? '' : 'none';
        });
    }

    form.addEventListener('change', e => {
        const card = e.target.closest('.pertanyaan-card');
        if (card) { card.classList.add('answered'); card.classList.remove('is-invalid'); }
        const row = e.target.closest('tr[data-likert-row]');
        if (row) row.classList.remove('is-invalid');
        syncConditional();
    });
    syncConditional();

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
    }

    function showErrors(errors) {
        let first = null;
        Object.entries(errors).forEach(([field, msgs]) => {
            const [key, idx] = field.split('.');
            const wrap = form.querySelector(`[data-q="${key}"]`);
            if (!wrap) return;
            if (idx !== undefined) {
                form.querySelector(`tr[data-likert-row="${key}.${idx}"]`)?.classList.add('is-invalid');
            }
            wrap.classList.add('is-invalid');
            wrap.querySelector('input.form-control')?.classList.add('is-invalid');
            const fb = wrap.querySelector('.invalid-feedback');
            if (fb && !fb.textContent) fb.textContent = msgs[0];
            first ??= wrap;
        });
        first?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    window.submitSurveilans = async function () {
        clearErrors();

        const confirm = await Swal.fire({
            title: @json($isSubmitted ? 'Simpan perubahan jawaban?' : 'Kirim formulir surveilans?'),
            html: '<p class="text-muted small mb-0">Pastikan seluruh jawaban sudah sesuai kondisi Anda. Jawaban masih dapat diubah setelah dikirim.</p>'
                @if($surveilans?->isVerified())
                + '<p class="text-warning-emphasis small mt-2 mb-0"><strong>Verifikasi LSP sebelumnya akan dibatalkan</strong> dan petugas perlu memverifikasi ulang.</p>'
                @endif,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Kirim',
            cancelButtonText: 'Periksa Ulang',
            reverseButtons: true,
        });
        if (!confirm.isConfirmed) return;

        const btn = document.getElementById('btn-submit');
        const btnHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengirim...';

        try {
            const res  = await fetch(@json(route('asesi.surveilans.submit')), {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content, 'Accept': 'application/json' },
            });
            const data = await res.json();

            if (data.success) {
                await Swal.fire({ icon: 'success', title: 'Terima kasih!', text: data.message });
                window.location.href = @json(route('asesi.surveilans'));
                return;
            }
            if (data.errors) showErrors(data.errors);
            Swal.fire({ icon: 'warning', title: 'Belum lengkap', text: data.message });
        } catch (e) {
            Swal.fire('Error', 'Terjadi kesalahan sistem.', 'error');
        }
        btn.disabled = false;
        btn.innerHTML = btnHtml;
    };
})();
</script>
@endpush
