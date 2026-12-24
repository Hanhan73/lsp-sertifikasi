@extends('layouts.app')
@section('title', $info['label'] . ' — Manajer Mutu')
@section('page-title', $info['label'])

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@php
    $ekstensiAccept = collect(\App\Models\DokumenManajerMutu::EKSTENSI)->map(fn($e) => '.' . $e)->implode(',');
    $adaFilter      = $filter['q'] !== '' || $filter['kategori'] !== '' || $filter['dari'] || $filter['sampai'];
    $modalGagal     = session('modal_gagal');
    $editIdGagal    = session('modal_edit_id');
@endphp

@section('content')

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi {{ $info['icon'] }} text-{{ $info['warna'] }} me-2"></i>{{ $info['label'] }}</h4>
        <p class="text-muted mb-0 small">Kelola dokumen {{ strtolower($info['label']) }} LSP.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnTambahDokumen">
        <i class="bi bi-plus-lg me-1"></i>Tambah {{ $info['label'] }}
    </button>
</div>

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-1"></i> Dokumen belum tersimpan. Periksa kembali isian pada formulir.
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

{{-- ── Filter ── --}}
@if($totalJenis > 0)
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('manajer-mutu.dokumen.index', $jenis) }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold mb-1">Cari</label>
                <input type="search" name="q" class="form-control form-control-sm"
                    placeholder="Nama dokumen, nama file, kategori..." value="{{ $filter['q'] }}">
            </div>
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Kategori</label>
                <select name="kategori" class="form-select form-select-sm">
                    <option value="">Semua kategori</option>
                    @foreach($kategoris as $kat)
                    <option value="{{ $kat }}" @selected($filter['kategori'] === $kat)>{{ $kat }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-sm-3 col-md-2">
                <label class="form-label small fw-semibold mb-1">Dari tanggal</label>
                <input type="date" name="dari" class="form-control form-control-sm" value="{{ $filter['dari'] }}">
            </div>
            <div class="col-6 col-sm-3 col-md-2">
                <label class="form-label small fw-semibold mb-1">Sampai tanggal</label>
                <input type="date" name="sampai" class="form-control form-control-sm" value="{{ $filter['sampai'] }}">
            </div>
            <div class="col-12 col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Terapkan filter">
                    <i class="bi bi-funnel"></i><span class="d-md-none ms-1">Filter</span>
                </button>
                @if($adaFilter)
                <a href="{{ route('manajer-mutu.dokumen.index', $jenis) }}" class="btn btn-sm btn-outline-secondary" title="Reset filter">
                    <i class="bi bi-x-lg"></i>
                </a>
                @endif
            </div>
        </form>
    </div>
</div>
@endif

{{-- ── Tabel ── --}}
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex align-items-center py-3">
        <span class="fw-semibold"><i class="bi bi-list-ul me-2"></i>Daftar {{ $info['label'] }}</span>
        @if($totalJenis > 0)
        <span class="badge bg-secondary ms-auto">{{ $dokumens->count() }} dokumen</span>
        @endif
    </div>
    <div class="card-body {{ $dokumens->isEmpty() ? '' : 'p-0 p-md-3' }}">
        @if($totalJenis === 0)
        <div class="text-center py-5 text-muted">
            <i class="bi {{ $info['icon'] }} d-block mb-3" style="font-size:3rem;opacity:.5;"></i>
            <div class="fw-semibold text-dark mb-1">Belum ada dokumen {{ $info['label'] }}</div>
            <div class="small mb-3">Unggah dokumen pertama untuk mulai mengelola {{ strtolower($info['label']) }}.</div>
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('btnTambahDokumen').click()">
                <i class="bi bi-plus-lg me-1"></i>Tambah {{ $info['label'] }}
            </button>
        </div>
        @elseif($dokumens->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="bi bi-search d-block mb-3" style="font-size:2.5rem;opacity:.5;"></i>
            <div class="fw-semibold text-dark mb-1">Tidak ada dokumen yang cocok</div>
            <div class="small mb-3">Ubah kata kunci atau filter, lalu coba lagi.</div>
            <a href="{{ route('manajer-mutu.dokumen.index', $jenis) }}" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small" id="tabelDokumen" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Nama Dokumen</th>
                        <th>Dokumen</th>
                        <th class="text-center">Preview</th>
                        <th class="text-nowrap">Tanggal Dokumen</th>
                        <th>Kategori</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($dokumens as $dok)
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td class="fw-semibold" style="min-width:160px;">{{ $dok->nama_dokumen }}</td>
                        <td style="min-width:200px;">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi {{ $dok->ikon_file }} fs-4 flex-shrink-0"></i>
                                <div class="flex-grow-1" style="min-width:0;">
                                    <div class="text-truncate" style="max-width:220px;" title="{{ $dok->file_name }}">{{ $dok->file_name }}</div>
                                    <div class="text-muted" style="font-size:.75rem;">{{ strtoupper($dok->ekstensi) }} · {{ $dok->ukuran_label }}</div>
                                </div>
                                <a href="{{ route('manajer-mutu.dokumen.download', [$jenis, $dok]) }}"
                                    class="btn btn-sm btn-outline-primary flex-shrink-0" title="Download">
                                    <i class="bi bi-download"></i>
                                </a>
                            </div>
                        </td>
                        <td class="text-center">
                            @include('manajer-mutu.partials.preview-button', ['dok' => $dok])
                        </td>
                        <td class="text-nowrap" data-order="{{ $dok->tanggal_dokumen->format('Y-m-d') }}">
                            {{ $dok->tanggal_dokumen->translatedFormat('j F Y') }}
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border">{{ $dok->kategori }}</span>
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-dokumen"
                                data-url="{{ route('manajer-mutu.dokumen.update', [$jenis, $dok]) }}"
                                data-nama="{{ $dok->nama_dokumen }}"
                                data-kategori="{{ $dok->kategori }}"
                                data-tanggal="{{ $dok->tanggal_dokumen->format('Y-m-d') }}"
                                data-file="{{ $dok->file_name }} ({{ $dok->ukuran_label }})"
                                title="Edit">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-hapus-dokumen"
                                data-url="{{ route('manajer-mutu.dokumen.destroy', [$jenis, $dok]) }}"
                                data-nama="{{ $dok->nama_dokumen }}"
                                title="Hapus">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>

{{-- ── Modal Tambah / Edit ── --}}
<div class="modal fade" id="modalDokumen" tabindex="-1" aria-labelledby="modalDokumenJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <form id="formDokumen" method="POST" enctype="multipart/form-data"
                action="{{ route('manajer-mutu.dokumen.store', $jenis) }}">
                @csrf
                <input type="hidden" name="_method" value="POST" id="formDokumenMethod">

                <div class="modal-header">
                    <h6 class="modal-title fw-semibold" id="modalDokumenJudul">Tambah {{ $info['label'] }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label for="inputNama" class="form-label small fw-semibold">Nama Dokumen <span class="text-danger">*</span></label>
                        <input type="text" name="nama_dokumen" id="inputNama" maxlength="255" required
                            class="form-control @error('nama_dokumen') is-invalid @enderror"
                            value="{{ old('nama_dokumen') }}" placeholder="Contoh: Prosedur Pengendalian Dokumen">
                        @error('nama_dokumen')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label for="inputKategori" class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
                        <input type="text" name="kategori" id="inputKategori" maxlength="100" required list="daftarKategori"
                            autocomplete="off"
                            class="form-control @error('kategori') is-invalid @enderror"
                            value="{{ old('kategori') }}" placeholder="Pilih atau ketik kategori baru">
                        <datalist id="daftarKategori">
                            @foreach($kategoris as $kat)
                            <option value="{{ $kat }}"></option>
                            @endforeach
                        </datalist>
                        @error('kategori')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label for="inputTanggal" class="form-label small fw-semibold">Tanggal Dokumen <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal_dokumen" id="inputTanggal" required
                            class="form-control @error('tanggal_dokumen') is-invalid @enderror"
                            value="{{ old('tanggal_dokumen', now()->format('Y-m-d')) }}">
                        @error('tanggal_dokumen')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-1">
                        <label for="inputFile" class="form-label small fw-semibold">
                            File <span class="text-danger" id="tandaFileWajib">*</span>
                        </label>
                        <input type="file" name="file" id="inputFile" accept="{{ $ekstensiAccept }}"
                            class="form-control @error('file') is-invalid @enderror">
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">PDF, Word, Excel, PowerPoint, JPG, atau PNG. Maksimal 20 MB.</div>
                        <div class="form-text d-none" id="infoFileLama">
                            <i class="bi bi-paperclip"></i> File saat ini: <span id="namaFileLama" class="fw-semibold"></span><br>
                            Kosongkan jika tidak ingin mengganti file.
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnSimpanDokumen">
                        <i class="bi bi-save me-1"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Form hapus bersama --}}
<form id="formHapusDokumen" method="POST" class="d-none">
    @csrf
    @method('DELETE')
</form>

@include('manajer-mutu.partials.preview-modal')

@endsection

@push('scripts')
<script>
(function () {
    const cfg = {{ Js::from([
        'label'       => $info['label'],
        'storeUrl'    => route('manajer-mutu.dokumen.store', $jenis),
        'maksByte'    => \App\Models\DokumenManajerMutu::MAKS_KB * 1024,
        'modalGagal'  => $modalGagal,
        'editUrl'     => $modalGagal === 'edit' && $editIdGagal
                            ? route('manajer-mutu.dokumen.update', [$jenis, $editIdGagal]) : null,
        'editFile'    => $modalGagal === 'edit' && $editIdGagal
                            ? optional($dokumens->firstWhere('id', $editIdGagal))->file_name : null,
        'hariIni'     => now()->format('Y-m-d'),
    ]) }};

    const modalEl   = document.getElementById('modalDokumen');
    const modal     = new bootstrap.Modal(modalEl);
    const form      = document.getElementById('formDokumen');
    const method    = document.getElementById('formDokumenMethod');
    const judul     = document.getElementById('modalDokumenJudul');
    const inputNama = document.getElementById('inputNama');
    const inputKat  = document.getElementById('inputKategori');
    const inputTgl  = document.getElementById('inputTanggal');
    const inputFile = document.getElementById('inputFile');
    const infoLama  = document.getElementById('infoFileLama');
    const namaLama  = document.getElementById('namaFileLama');
    const tandaWajib = document.getElementById('tandaFileWajib');

    function bersihkanError() {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
    }

    function modeTambah(isiUlang = true) {
        form.action = cfg.storeUrl;
        method.value = 'POST';
        judul.textContent = 'Tambah ' + cfg.label;
        inputFile.required = true;
        tandaWajib.classList.remove('d-none');
        infoLama.classList.add('d-none');
        if (isiUlang) {
            inputNama.value = '';
            inputKat.value  = '';
            inputTgl.value  = cfg.hariIni;
        }
        inputFile.value = '';
    }

    function modeEdit(url, data, isiUlang = true) {
        form.action = url;
        method.value = 'PUT';
        judul.textContent = 'Edit ' + cfg.label;
        inputFile.required = false;
        tandaWajib.classList.add('d-none');
        if (data.file) {
            namaLama.textContent = data.file;
            infoLama.classList.remove('d-none');
        } else {
            infoLama.classList.add('d-none');
        }
        if (isiUlang) {
            inputNama.value = data.nama;
            inputKat.value  = data.kategori;
            inputTgl.value  = data.tanggal;
        }
        inputFile.value = '';
    }

    document.getElementById('btnTambahDokumen').addEventListener('click', function () {
        bersihkanError();
        modeTambah();
        modal.show();
    });

    document.addEventListener('click', function (e) {
        const btnEdit = e.target.closest('.btn-edit-dokumen');
        if (btnEdit) {
            bersihkanError();
            modeEdit(btnEdit.dataset.url, btnEdit.dataset);
            modal.show();
            return;
        }

        const btnHapus = e.target.closest('.btn-hapus-dokumen');
        if (btnHapus) {
            Swal.fire({
                icon: 'warning',
                title: 'Hapus dokumen?',
                text: 'Dokumen "' + btnHapus.dataset.nama + '" beserta filenya akan dihapus permanen.',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc3545',
                reverseButtons: true,
            }).then(function (r) {
                if (!r.isConfirmed) return;
                const f = document.getElementById('formHapusDokumen');
                f.action = btnHapus.dataset.url;
                f.submit();
            });
        }
    });

    // Cek ukuran di browser supaya user tidak menunggu upload 20 MB+ yang pasti ditolak.
    inputFile.addEventListener('change', function () {
        const f = this.files[0];
        if (f && f.size > cfg.maksByte) {
            this.value = '';
            Swal.fire({ icon: 'warning', title: 'File terlalu besar', text: 'Ukuran file maksimal 20 MB.' });
        }
    });

    form.addEventListener('submit', function () {
        const btn = document.getElementById('btnSimpanDokumen');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';
    });

    // Buka lagi modal yang gagal divalidasi, dengan isian lama tetap ada.
    if (cfg.modalGagal === 'tambah') {
        modeTambah(false);
        modal.show();
    } else if (cfg.modalGagal === 'edit' && cfg.editUrl) {
        modeEdit(cfg.editUrl, { file: cfg.editFile }, false);
        modal.show();
    }

    // DataTables: urut default tanggal dokumen terbaru; pencarian pakai filter server di atas.
    if (document.getElementById('tabelDokumen')) {
        const dt = $('#tabelDokumen').DataTable({
            order: [[4, 'desc']],
            searching: false,
            pageLength: 25,
            columnDefs: [{ orderable: false, targets: [0, 2, 3, 6] }],
            language: { url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json' },
        });
        dt.on('order.dt draw.dt', function () {
            const info = dt.page.info();
            dt.column(0, { order: 'applied', page: 'current' }).nodes()
                .each(function (cell, i) { cell.textContent = info.start + i + 1; });
        });
    }
})();
</script>
@endpush
