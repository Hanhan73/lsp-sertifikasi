@extends('layouts.app')

@section('title', 'Isi Dokumen Pra-Asesmen — ' . $asesmen->full_name)
@section('page-title', 'Isi Dokumen Pra-Asesmen (oleh LSP)')

@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')
@php
$apl01 = $asesmen->aplsatu;
$apl02 = $asesmen->apldua;
$frak01 = $asesmen->frak01;
$old = fn($field, $fallback = null) => old($field, $fallback);
$buktiLabel = [
    'bukti_verifikasi_portofolio'      => 'Verifikasi Portofolio',
    'bukti_observasi_langsung'         => 'Observasi Langsung',
    'bukti_pertanyaan_lisan'           => 'Pertanyaan Lisan',
    'bukti_hasil_review_produk'        => 'Hasil Review Produk',
    'bukti_hasil_kegiatan_terstruktur' => 'Hasil Kegiatan Terstruktur',
    'bukti_pertanyaan_tertulis'        => 'Pertanyaan Tertulis',
    'bukti_pertanyaan_wawancara'       => 'Pertanyaan Wawancara',
    'bukti_lainnya'                    => 'Lainnya',
];
$statusBadge = function ($doc) {
    if (!$doc) return '<span class="badge bg-light text-muted border">Belum ada</span>';
    $lsp = $doc->diisi_oleh_lsp ? ' <span class="badge bg-warning text-dark">Diisi oleh LSP</span>' : '';
    return '<span class="badge bg-' . $doc->status_badge . '">' . e($doc->status_label) . '</span>' . $lsp;
};
@endphp

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        @if($asesmen->collective_batch_id)
        <li class="breadcrumb-item"><a href="{{ route('admin.asesi.batch.show', $asesmen->collective_batch_id) }}">Batch {{ $asesmen->collective_batch_id }}</a></li>
        @endif
        <li class="breadcrumb-item active">{{ $asesmen->full_name }}</li>
    </ol>
</nav>

@if(session('success'))
<div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-danger border-0 shadow-sm"><i class="bi bi-x-circle-fill me-2"></i>{{ session('error') }}</div>
@endif
@if($errors->any())
<div class="alert alert-danger border-0 shadow-sm">
    <ul class="mb-0 small">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    @foreach(['apl01' => 'APL-01', 'apl02' => 'APL-02', 'frak01' => 'FR.AK.01'] as $key => $label)
                    <li class="nav-item">
                        <button class="nav-link {{ $tab === $key ? 'active' : '' }}" data-bs-toggle="tab"
                            data-bs-target="#tab-{{ $key }}" type="button">
                            {{ $label }}
                            @if($lock[$key])<i class="bi bi-lock-fill ms-1 text-success"></i>@endif
                        </button>
                    </li>
                    @endforeach
                </ul>
            </div>
            <div class="card-body tab-content">

                {{-- ── APL-01 ── --}}
                <div class="tab-pane fade {{ $tab === 'apl01' ? 'show active' : '' }}" id="tab-apl01">
                    <div class="mb-3">{!! $statusBadge($apl01) !!}</div>
                    <form action="{{ route('admin.pra-asesmen-menyusul.apl01', $asesmen) }}" method="POST">
                        @csrf
                        <fieldset {{ $lock['apl01'] ? 'disabled' : '' }}>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label small fw-semibold">Nama Lengkap *</label>
                                    <input name="nama_lengkap" class="form-control form-control-sm" required
                                        value="{{ $old('nama_lengkap', $apl01->nama_lengkap ?? $asesmen->full_name) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">NIK</label>
                                    <input name="nik" class="form-control form-control-sm font-monospace" maxlength="16" inputmode="numeric"
                                        value="{{ $old('nik', $apl01->nik ?? $asesmen->nik) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Tempat Lahir</label>
                                    <input name="tempat_lahir" class="form-control form-control-sm"
                                        value="{{ $old('tempat_lahir', $apl01->tempat_lahir ?? $asesmen->birth_place) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Tanggal Lahir *</label>
                                    <input type="date" name="tanggal_lahir" class="form-control form-control-sm" required
                                        value="{{ $old('tanggal_lahir', optional($apl01->tanggal_lahir ?? $asesmen->birth_date)->format('Y-m-d')) }}">
                                </div>
                                <div class="col-md-4">
                                    @php $jk = $old('jenis_kelamin', $apl01->jenis_kelamin ?? (strtoupper((string) $asesmen->gender) === 'P' ? 'Perempuan' : 'Laki-laki')); @endphp
                                    <label class="form-label small fw-semibold">Jenis Kelamin *</label>
                                    <select name="jenis_kelamin" class="form-select form-select-sm">
                                        <option value="Laki-laki" {{ $jk === 'Laki-laki' ? 'selected' : '' }}>Laki-laki</option>
                                        <option value="Perempuan" {{ $jk === 'Perempuan' ? 'selected' : '' }}>Perempuan</option>
                                    </select>
                                </div>
                                <div class="col-md-9">
                                    <label class="form-label small fw-semibold">Alamat Rumah</label>
                                    <input name="alamat_rumah" class="form-control form-control-sm"
                                        value="{{ $old('alamat_rumah', $apl01->alamat_rumah ?? $asesmen->address) }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Kode Pos</label>
                                    <input name="kode_pos" class="form-control form-control-sm" value="{{ $old('kode_pos', $apl01->kode_pos ?? '') }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">HP</label>
                                    <input name="hp" class="form-control form-control-sm" value="{{ $old('hp', $apl01->hp ?? $asesmen->phone) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" class="form-control form-control-sm"
                                        value="{{ $old('email', $apl01->email ?? $asesmen->email ?? $asesmen->user?->email) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Pendidikan</label>
                                    <input name="kualifikasi_pendidikan" class="form-control form-control-sm"
                                        value="{{ $old('kualifikasi_pendidikan', $apl01->kualifikasi_pendidikan ?? $asesmen->education) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Institusi / Perusahaan</label>
                                    <input name="nama_institusi" class="form-control form-control-sm"
                                        value="{{ $old('nama_institusi', $apl01->nama_institusi ?? $asesmen->institution) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Jabatan</label>
                                    <input name="jabatan" class="form-control form-control-sm" value="{{ $old('jabatan', $apl01->jabatan ?? '') }}">
                                </div>
                            </div>
                            <div class="text-end mt-3">
                                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan APL-01</button>
                            </div>
                        </fieldset>
                    </form>

                    @if($apl01 && $apl01->buktiKelengkapan->isNotEmpty())
                    <hr class="my-4">
                    <div class="fw-semibold mb-1"><i class="bi bi-folder-check me-1 text-primary"></i>Bukti Kelengkapan Pemohon</div>
                    <p class="small text-muted mb-2">Default "Ada Memenuhi Syarat" (sama seperti asesi biasa). Ubah sesuai berkas yang diterima LSP.</p>
                    <form action="{{ route('admin.pra-asesmen-menyusul.bukti', $asesmen) }}" method="POST">
                        @csrf
                        <fieldset {{ $lock['apl01'] ? 'disabled' : '' }}>
                            @php $kategoriLabel = ['persyaratan_dasar' => 'Persyaratan Dasar', 'administratif' => 'Administratif']; @endphp
                            <table class="table table-sm align-middle" style="font-size:.82rem;">
                                <thead class="table-light"><tr><th>Kategori</th><th>Dokumen</th><th style="width:220px;">Status</th><th>Catatan</th></tr></thead>
                                <tbody>
                                    @foreach($apl01->buktiKelengkapan->sortBy('id') as $bukti)
                                    <tr>
                                        <td class="text-muted">{{ $kategoriLabel[$bukti->kategori] ?? $bukti->kategori }}</td>
                                        <td>{{ $bukti->nama_dokumen }}</td>
                                        <td>
                                            <select name="status[{{ $bukti->id }}]" class="form-select form-select-sm">
                                                @foreach(['Ada Memenuhi Syarat', 'Ada Tidak Memenuhi Syarat', 'Tidak Ada'] as $opt)
                                                <option value="{{ $opt }}" {{ $bukti->status === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td><input name="catatan[{{ $bukti->id }}]" class="form-control form-control-sm" value="{{ $bukti->catatan }}"></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="text-end">
                                <button class="btn btn-outline-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan Bukti Kelengkapan</button>
                            </div>
                        </fieldset>
                    </form>
                    @endif
                </div>

                {{-- ── APL-02 ── --}}
                <div class="tab-pane fade {{ $tab === 'apl02' ? 'show active' : '' }}" id="tab-apl02">
                    <div class="mb-3 d-flex justify-content-between align-items-center">
                        <div>{!! $statusBadge($apl02) !!}</div>
                        @unless($lock['apl02'])
                        <button type="button" class="btn btn-sm btn-outline-success" id="btn-semua-k">
                            <i class="bi bi-check2-all me-1"></i>Semua K
                        </button>
                        @endunless
                    </div>
                    <form action="{{ route('admin.pra-asesmen-menyusul.apl02', $asesmen) }}" method="POST" id="form-apl02">
                        @csrf
                        <fieldset {{ $lock['apl02'] ? 'disabled' : '' }}>
                            @forelse($asesmen->skema?->unitKompetensis ?? [] as $unit)
                            <div class="fw-semibold small mt-2 mb-1">{{ $unit->kode_unit }} — {{ $unit->judul_unit }}</div>
                            <table class="table table-sm align-middle mb-3" style="font-size:.82rem;">
                                <tbody>
                                    @foreach($unit->elemens as $elemen)
                                    @php
                                    $jw = $jawabanMap[$elemen->id] ?? null;
                                    $val = old("jawaban.{$elemen->id}", $jw->jawaban ?? 'K');
                                    @endphp
                                    <tr>
                                        <td style="width:45%;">{{ $elemen->judul }}</td>
                                        <td style="width:20%;" class="text-nowrap">
                                            <label class="me-2"><input type="radio" class="jawaban-k" name="jawaban[{{ $elemen->id }}]" value="K" {{ $val === 'K' ? 'checked' : '' }}> K</label>
                                            <label><input type="radio" name="jawaban[{{ $elemen->id }}]" value="BK" {{ $val === 'BK' ? 'checked' : '' }}> BK</label>
                                        </td>
                                        <td>
                                            <input name="bukti[{{ $elemen->id }}]" class="form-control form-control-sm" placeholder="Bukti (opsional)"
                                                value="{{ old("bukti.{$elemen->id}", $jw->bukti ?? '') }}">
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @empty
                            <div class="alert alert-warning small">Skema belum memiliki unit kompetensi / elemen.</div>
                            @endforelse
                            <div class="text-end">
                                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan APL-02</button>
                            </div>
                        </fieldset>
                    </form>
                </div>

                {{-- ── FR.AK.01 ── --}}
                <div class="tab-pane fade {{ $tab === 'frak01' ? 'show active' : '' }}" id="tab-frak01">
                    <div class="mb-3">{!! $statusBadge($frak01) !!}</div>
                    <form action="{{ route('admin.pra-asesmen-menyusul.frak01', $asesmen) }}" method="POST">
                        @csrf
                        <fieldset {{ $lock['frak01'] ? 'disabled' : '' }}>
                            <p class="small text-muted mb-2">
                                Data skema, TUK, jadwal, dan asesor diisi otomatis dari jadwal asesi.
                                Pilih bukti yang dikumpulkan:
                            </p>
                            <div class="row g-2">
                                @foreach($buktiFlags as $flag)
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="{{ $flag }}" value="1" id="{{ $flag }}"
                                            {{ old($flag, $frak01->{$flag} ?? false) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="{{ $flag }}">{{ $buktiLabel[$flag] ?? $flag }}</label>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            <div class="mt-2">
                                <input name="bukti_lainnya_keterangan" class="form-control form-control-sm" placeholder="Keterangan bukti lainnya"
                                    value="{{ old('bukti_lainnya_keterangan', $frak01->bukti_lainnya_keterangan ?? '') }}">
                            </div>
                            <div class="text-end mt-3">
                                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan FR.AK.01</button>
                            </div>
                        </fieldset>
                    </form>
                </div>

            </div>
        </div>
    </div>

    {{-- ── Kanan: info + TTD ── --}}
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-person me-1 text-primary"></i>Asesi</div>
            <div class="card-body small">
                <div class="fw-semibold">{{ $asesmen->full_name }}</div>
                <div class="text-muted">{{ $asesmen->user?->email }}</div>
                <div class="text-muted">{{ $asesmen->skema?->name }}</div>
                @if($asesmen->schedule)
                <div class="text-muted">Jadwal: {{ $asesmen->schedule->assessment_date?->translatedFormat('d F Y') }}</div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-pen me-1 text-primary"></i>Tanda Tangan Asesi</div>
            <div class="card-body">
                @if($asesmen->user?->signature)
                <div class="border rounded p-2 mb-2 text-center bg-light">
                    <img src="{{ $asesmen->user->signature_image ?? ('data:image/png;base64,' . $asesmen->user->signature) }}" alt="TTD" style="max-height:80px;max-width:100%;">
                </div>
                @else
                <div class="alert alert-warning small py-2">
                    Belum ada tanda tangan. Dokumen akan menampilkan <strong>"Diisi oleh LSP"</strong> di kotak tanda tangan asesi.
                </div>
                @endif
                <form action="{{ route('admin.pra-asesmen-menyusul.ttd', $asesmen) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="file" name="ttd" accept="image/png,image/jpeg" class="form-control form-control-sm mb-2" required>
                    <div class="form-text mb-2">PNG/JPG, maksimal 1 MB. Diterapkan ke dokumen yang belum diverifikasi.</div>
                    <button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-upload me-1"></i>Upload Tanda Tangan</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('btn-semua-k')?.addEventListener('click', () => {
    document.querySelectorAll('#form-apl02 .jawaban-k').forEach(r => { r.checked = true; });
});
</script>
@endpush
