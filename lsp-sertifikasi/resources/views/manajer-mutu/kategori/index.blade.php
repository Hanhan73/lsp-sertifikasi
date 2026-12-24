@extends('layouts.app')
@section('title', 'Master Kategori — Direktori SMM')
@section('page-title', 'Master Kategori Dokumen')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@php
    $modalGagal  = session('modal_kategori');
    $editIdGagal = session('modal_kategori_id');
@endphp

@section('content')

<div class="mb-3">
    <a href="{{ route('manajer-mutu.dokumen.index', 'dokumen') }}" class="text-decoration-none small">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Direktori Dokumen
    </a>
</div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-tags text-primary me-2"></i>Master Kategori</h4>
        <p class="text-muted mb-0 small">Kategori yang bisa dipilih saat menambah dokumen di Direktori Dokumen.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnTambahKategori">
        <i class="bi bi-plus-lg me-1"></i>Tambah Kategori
    </button>
</div>

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-1"></i> {{ $errors->first() }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex align-items-center py-3">
        <span class="fw-semibold"><i class="bi bi-list-ul me-2"></i>Daftar Kategori</span>
        <span class="badge bg-secondary ms-auto">{{ $kategoris->count() }} kategori</span>
    </div>
    <div class="card-body {{ $kategoris->isEmpty() ? '' : 'p-0' }}">
        @if($kategoris->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="bi bi-tags d-block mb-3" style="font-size:3rem;opacity:.5;"></i>
            <div class="fw-semibold text-dark mb-1">Belum ada kategori</div>
            <div class="small mb-3">Tambahkan kategori agar dokumen bisa dikelompokkan.</div>
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('btnTambahKategori').click()">
                <i class="bi bi-plus-lg me-1"></i>Tambah Kategori
            </button>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">No</th>
                        <th>Nama Kategori</th>
                        <th class="text-center text-nowrap">Jumlah Dokumen</th>
                        <th class="text-center" style="width:120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($kategoris as $kat)
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td class="fw-semibold">{{ $kat->nama }}</td>
                        <td class="text-center">
                            @if($kat->dokumens_count > 0)
                            <a href="{{ route('manajer-mutu.dokumen.index', ['jenis' => 'dokumen', 'kategori_id' => $kat->id]) }}"
                                class="badge bg-primary text-decoration-none">{{ $kat->dokumens_count }}</a>
                            @else
                            <span class="badge bg-light text-muted border">0</span>
                            @endif
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-kategori"
                                data-url="{{ route('manajer-mutu.kategori.update', $kat) }}"
                                data-nama="{{ $kat->nama }}" title="Ubah nama">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-hapus-kategori"
                                data-url="{{ route('manajer-mutu.kategori.destroy', $kat) }}"
                                data-nama="{{ $kat->nama }}"
                                data-dipakai="{{ $kat->dokumens_count }}" title="Hapus">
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

{{-- ── Modal Tambah / Ubah ── --}}
<div class="modal fade" id="modalKategori" tabindex="-1" aria-labelledby="modalKategoriJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content">
            <form id="formKategori" method="POST" action="{{ route('manajer-mutu.kategori.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST" id="formKategoriMethod">
                <div class="modal-header">
                    <h6 class="modal-title fw-semibold" id="modalKategoriJudul">Tambah Kategori</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="inputNamaKategori" class="form-label small fw-semibold">Nama Kategori <span class="text-danger">*</span></label>
                    <input type="text" name="nama" id="inputNamaKategori" maxlength="100" required autocomplete="off"
                        class="form-control @error('nama') is-invalid @enderror"
                        value="{{ old('nama') }}" placeholder="Nama kategori">
                    @error('nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Tidak boleh sama dengan kategori lain, walaupun beda huruf besar/kecil.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="formHapusKategori" method="POST" class="d-none">
    @csrf
    @method('DELETE')
</form>

@endsection

@push('scripts')
<script>
(function () {
    const cfg = {{ Js::from([
        'storeUrl'   => route('manajer-mutu.kategori.store'),
        'modalGagal' => $modalGagal,
        'editUrl'    => $modalGagal === 'edit' && $editIdGagal ? route('manajer-mutu.kategori.update', $editIdGagal) : null,
    ]) }};

    const modal  = new bootstrap.Modal(document.getElementById('modalKategori'));
    const form   = document.getElementById('formKategori');
    const method = document.getElementById('formKategoriMethod');
    const judul  = document.getElementById('modalKategoriJudul');
    const input  = document.getElementById('inputNamaKategori');

    function bersihkanError() {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
    }
    function modeTambah(isiUlang = true) {
        form.action = cfg.storeUrl; method.value = 'POST'; judul.textContent = 'Tambah Kategori';
        if (isiUlang) input.value = '';
    }
    function modeEdit(url, nama, isiUlang = true) {
        form.action = url; method.value = 'PUT'; judul.textContent = 'Ubah Nama Kategori';
        if (isiUlang) input.value = nama;
    }

    document.getElementById('btnTambahKategori').addEventListener('click', function () {
        bersihkanError(); modeTambah(); modal.show();
    });

    document.addEventListener('click', function (e) {
        const btnEdit = e.target.closest('.btn-edit-kategori');
        if (btnEdit) {
            bersihkanError(); modeEdit(btnEdit.dataset.url, btnEdit.dataset.nama); modal.show();
            return;
        }
        const btnHapus = e.target.closest('.btn-hapus-kategori');
        if (!btnHapus) return;

        const dipakai = parseInt(btnHapus.dataset.dipakai, 10) || 0;
        if (dipakai > 0) {
            Swal.fire({
                icon: 'info',
                title: 'Kategori masih dipakai',
                text: 'Kategori "' + btnHapus.dataset.nama + '" masih dipakai ' + dipakai + ' dokumen. Pindahkan dokumen tersebut ke kategori lain terlebih dahulu.',
            });
            return;
        }
        Swal.fire({
            icon: 'warning',
            title: 'Hapus kategori?',
            text: 'Kategori "' + btnHapus.dataset.nama + '" akan dihapus.',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc3545',
            reverseButtons: true,
        }).then(function (r) {
            if (!r.isConfirmed) return;
            const f = document.getElementById('formHapusKategori');
            f.action = btnHapus.dataset.url;
            f.submit();
        });
    });

    if (cfg.modalGagal === 'tambah') { modeTambah(false); modal.show(); }
    else if (cfg.modalGagal === 'edit' && cfg.editUrl) { modeEdit(cfg.editUrl, '', false); modal.show(); }
})();
</script>
@endpush
