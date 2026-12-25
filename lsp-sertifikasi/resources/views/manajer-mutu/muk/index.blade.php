@extends('layouts.app')
@section('title', 'MUK — Direktori SMM')
@section('page-title', 'Direktori MUK')

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@use('App\Models\DokumenManajerMutu')

@php
    $ekstensiAccept = collect(DokumenManajerMutu::EKSTENSI)->map(fn($e) => '.' . $e)->implode(',');
    $param = fn (array $tambah = []) => array_filter(['tahun' => $tahun?->id, 'skema' => $skema?->id, 'folder' => $folder?->id] + $tambah);
@endphp

@section('content')

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <div class="text-muted small mb-1">Direktori</div>
        <h4 class="fw-bold mb-1"><i class="bi bi-journal-check text-info me-2"></i>MUK</h4>
        <p class="text-muted mb-0 small">Materi Uji Kompetensi per tahun, skema, dan folder.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalImpor">
            <i class="bi bi-file-earmark-zip me-1"></i>Impor ZIP
        </button>
        <button type="button" class="btn btn-primary btn-tahun" data-mode="tambah">
            <i class="bi bi-plus-lg me-1"></i>Tahun
        </button>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-1"></i>
    @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if($lewat = session('impor_lewat'))
<div class="alert alert-warning">
    <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>{{ count($lewat) }} file dilewati saat impor:</div>
    <ul class="small mb-0" style="max-height:200px;overflow:auto;">
        @foreach($lewat as $b)
        <li>{{ $b['skema'] ? $b['skema'] . ' / ' . $b['folder'] . ' / ' : '' }}{{ $b['nama'] }} — <span class="text-muted">{{ $b['ket'] }}</span></li>
        @endforeach
    </ul>
</div>
@endif

@if($tahuns->isEmpty())
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-journal-check d-block mb-3" style="font-size:3rem;opacity:.5;"></i>
        <div class="fw-semibold text-dark mb-1">Belum ada MUK</div>
        <div class="small mb-3">Mulai dengan menambah tahun, atau langsung impor ZIP berisi folder MUK.</div>
        <div class="d-flex justify-content-center gap-2">
            <button type="button" class="btn btn-primary btn-sm btn-tahun" data-mode="tambah"><i class="bi bi-plus-lg me-1"></i>Tambah Tahun</button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImpor"><i class="bi bi-file-earmark-zip me-1"></i>Impor ZIP</button>
        </div>
    </div>
</div>
@else

{{-- ── Tahun ── --}}
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <ul class="nav nav-pills flex-nowrap overflow-auto" style="white-space:nowrap;">
        @foreach($tahuns as $t)
        <li class="nav-item">
            <a class="nav-link {{ $tahun && $tahun->id === $t->id ? 'active' : '' }} py-1 px-3 d-inline-flex align-items-center gap-1"
                href="{{ route('manajer-mutu.muk.index', ['tahun' => $t->id]) }}">
                <span class="fw-semibold d-inline">{{ $t->tahun }}</span>
                <span class="badge rounded-pill position-static {{ $t->isBerlaku() ? 'bg-success' : 'bg-secondary' }}">{{ $t->status_label }}</span>
            </a>
        </li>
        @endforeach
    </ul>
    <div class="ms-auto d-flex flex-wrap gap-2">
        <form method="GET" action="{{ route('manajer-mutu.muk.index') }}" class="d-flex gap-1">
            <input type="hidden" name="tahun" value="{{ $tahun->id }}">
            <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" style="min-width:220px;"
                placeholder="Cari file di tahun {{ $tahun->tahun }}...">
            <button class="btn btn-sm btn-outline-secondary" title="Cari"><i class="bi bi-search"></i></button>
        </form>
        <button type="button" class="btn btn-sm btn-outline-secondary btn-tahun" data-mode="edit"
            data-url="{{ route('manajer-mutu.muk.tahun.update', $tahun) }}" data-tahun="{{ $tahun->tahun }}" data-status="{{ $tahun->status }}"
            title="Ubah tahun / status"><i class="bi bi-pencil me-1"></i>{{ $tahun->tahun }}</button>
        <button type="button" class="btn btn-sm btn-outline-danger btn-hapus"
            data-url="{{ route('manajer-mutu.muk.tahun.destroy', $tahun) }}" data-judul="Hapus tahun {{ $tahun->tahun }}?"
            data-teks="Tahun hanya bisa dihapus kalau sudah tidak berisi skema." title="Hapus tahun"><i class="bi bi-trash"></i></button>
    </div>
</div>

<div class="row g-3">
    {{-- ── Skema ── --}}
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm sticky-lg-top" style="top:1rem;z-index:1;">
            <div class="card-header bg-white d-flex align-items-center small">
                <span class="fw-semibold"><i class="bi bi-diagram-3 me-1"></i>Skema {{ $tahun->tahun }}</span>
                <button type="button" class="btn btn-sm btn-outline-primary ms-auto py-0 btn-nama" title="Tambah skema"
                    data-url="{{ route('manajer-mutu.muk.skema.store', $tahun) }}" data-method="POST" data-judul="Tambah Skema" data-label="Nama skema"
                    data-contoh="Contoh: Staf Administrasi"><i class="bi bi-plus-lg"></i></button>
            </div>
            @if($skemas->isEmpty())
            <div class="card-body small text-muted">Belum ada skema. Tambah skema, atau impor ZIP.</div>
            @else
            <div class="list-group list-group-flush small" style="max-height:70vh;overflow-y:auto;">
                @foreach($skemas as $s)
                @php $aktif = $hasilCari === null && $skema && $skema->id === $s->id; @endphp
                <a href="{{ route('manajer-mutu.muk.index', ['tahun' => $tahun->id, 'skema' => $s->id]) }}"
                    class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $aktif ? 'active' : '' }}">
                    <span>{{ $s->nama }}</span>
                    <span class="badge rounded-pill {{ $aktif ? 'bg-light text-dark' : 'bg-secondary' }}">{{ $s->dokumens_count }}</span>
                </a>
                @endforeach
            </div>
            @endif
        </div>
    </div>

    <div class="col-lg-9">
    @if($hasilCari !== null)
        {{-- ── Hasil cari ── --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex align-items-center py-3">
                <span class="fw-semibold"><i class="bi bi-search me-2"></i>Hasil cari "{{ $q }}" di tahun {{ $tahun->tahun }}</span>
                <span class="badge bg-secondary ms-auto">{{ $hasilCari->count() }} file</span>
                <a href="{{ route('manajer-mutu.muk.index', ['tahun' => $tahun->id]) }}" class="btn btn-sm btn-outline-secondary ms-2">Tutup</a>
            </div>
            <div class="card-body p-0">
                @if($hasilCari->isEmpty())
                <div class="text-center text-muted py-5 small">Tidak ada file yang cocok.</div>
                @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Nama</th><th>Skema / Folder</th><th class="text-center">File</th></tr></thead>
                        <tbody>
                        @foreach($hasilCari as $dok)
                        <tr>
                            <td class="fw-semibold">{{ $dok->nama_dokumen }}</td>
                            <td>
                                <a href="{{ route('manajer-mutu.muk.index', ['tahun' => $tahun->id, 'skema' => $dok->mukFolder->muk_skema_id, 'folder' => $dok->muk_folder_id]) }}">
                                    {{ $dok->mukFolder->skema->nama }} / {{ $dok->mukFolder->nama }}
                                </a>
                            </td>
                            <td class="text-center text-nowrap">
                                @include('manajer-mutu.partials.preview-button', ['dok' => $dok])
                                <a href="{{ route('manajer-mutu.dokumen.download', ['muk', $dok]) }}" class="btn btn-sm btn-outline-primary" title="Download"><i class="bi bi-download"></i></a>
                            </td>
                        </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    @elseif(!$skema)
        <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5 small">
            Pilih atau tambah skema di sebelah kiri.
        </div></div>
    @else
        {{-- ── Skema terpilih + folder ── --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-diagram-3 text-info me-1"></i>{{ $skema->nama }}</h6>
                    <div class="ms-auto d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-nama" title="Ganti nama skema"
                            data-url="{{ route('manajer-mutu.muk.skema.update', $skema) }}" data-method="PUT" data-judul="Ganti Nama Skema" data-label="Nama skema"
                            data-nilai="{{ $skema->nama }}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-hapus" title="Hapus skema"
                            data-url="{{ route('manajer-mutu.muk.skema.destroy', $skema) }}" data-judul="Hapus skema {{ $skema->nama }}?"
                            data-teks="Skema hanya bisa dihapus kalau sudah tidak berisi file. Folder kosong di dalamnya ikut terhapus."><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @foreach($folders as $f)
                    @php $aktif = $folder && $folder->id === $f->id; @endphp
                    <a href="{{ route('manajer-mutu.muk.index', ['tahun' => $tahun->id, 'skema' => $skema->id, 'folder' => $f->id]) }}"
                        class="btn btn-sm {{ $aktif ? 'btn-info text-white' : 'btn-outline-secondary' }}">
                        <i class="bi {{ $aktif ? 'bi-folder2-open' : 'bi-folder' }} me-1"></i>{{ $f->nama }}
                        <span class="badge rounded-pill {{ $aktif ? 'bg-light text-dark' : 'bg-secondary' }} ms-1">{{ $f->dokumens_count }}</span>
                    </a>
                    @endforeach
                    <button type="button" class="btn btn-sm btn-outline-primary btn-nama"
                        data-url="{{ route('manajer-mutu.muk.folder.store', $skema) }}" data-method="POST" data-judul="Tambah Folder di {{ $skema->nama }}" data-label="Nama folder"
                        data-contoh="Contoh: Metode Portofolio, Contoh Output TPD, Dokumen Pendukung">
                        <i class="bi bi-folder-plus me-1"></i>Folder
                    </button>
                </div>
            </div>
        </div>

        @if(!$folder)
        <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5 small">
            Skema ini belum punya folder. Tambah folder dulu, misalnya <em>Metode Portofolio</em> atau <em>Dokumen Pendukung</em>.
        </div></div>
        @else
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2 py-3">
                <span class="fw-semibold"><i class="bi bi-folder2-open text-info me-2"></i>{{ $folder->nama }}</span>
                <span class="badge bg-secondary">{{ $dokumens->count() }} file</span>
                <div class="ms-auto d-flex gap-1">
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalUpload">
                        <i class="bi bi-upload me-1"></i>Upload File
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-nama" title="Ganti nama folder"
                        data-url="{{ route('manajer-mutu.muk.folder.update', $folder) }}" data-method="PUT" data-judul="Ganti Nama Folder" data-label="Nama folder"
                        data-nilai="{{ $folder->nama }}"><i class="bi bi-pencil"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-hapus" title="Hapus folder"
                        data-url="{{ route('manajer-mutu.muk.folder.destroy', $folder) }}" data-judul="Hapus folder {{ $folder->nama }}?"
                        data-teks="Folder hanya bisa dihapus kalau sudah kosong."><i class="bi bi-trash"></i></button>
                </div>
            </div>
            <div class="card-body p-0">
                @if($dokumens->isEmpty())
                <div class="text-center text-muted py-5 small">
                    Folder masih kosong.
                    <div class="mt-2"><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalUpload"><i class="bi bi-upload me-1"></i>Upload File</button></div>
                </div>
                @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width:50px;">No</th>
                                <th>Nama Dokumen</th>
                                <th>File</th>
                                <th class="text-center">Preview</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($dokumens as $dok)
                        <tr>
                            <td class="text-muted">{{ $dok->urutan ?? '–' }}</td>
                            <td class="fw-semibold" style="min-width:200px;">{{ $dok->nama_dokumen }}</td>
                            <td style="min-width:200px;">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi {{ $dok->ikon_file }} fs-4 flex-shrink-0"></i>
                                    <div class="flex-grow-1" style="min-width:0;">
                                        <div class="text-truncate" style="max-width:240px;" title="{{ $dok->file_name }}">{{ $dok->file_name }}</div>
                                        <div class="text-muted" style="font-size:.75rem;">{{ strtoupper($dok->ekstensi) }} · {{ $dok->ukuran_label }}</div>
                                    </div>
                                    <a href="{{ route('manajer-mutu.dokumen.download', ['muk', $dok]) }}" class="btn btn-sm btn-outline-primary flex-shrink-0" title="Download">
                                        <i class="bi bi-download"></i>
                                    </a>
                                </div>
                            </td>
                            <td class="text-center">@include('manajer-mutu.partials.preview-button', ['dok' => $dok])</td>
                            <td class="text-center text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-file" title="Edit / pindah folder"
                                    data-url="{{ route('manajer-mutu.muk.file.update', $dok) }}"
                                    data-nama="{{ $dok->nama_dokumen }}" data-urutan="{{ $dok->urutan }}" data-folder="{{ $dok->muk_folder_id }}">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-hapus" title="Hapus file"
                                    data-url="{{ route('manajer-mutu.muk.file.destroy', $dok) }}" data-judul="Hapus file?"
                                    data-teks="{{ $dok->nama_dokumen }} akan dihapus permanen.">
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
        @endif
    @endif
    </div>
</div>
@endif

{{-- ── Modal tahun ── --}}
<div class="modal fade" id="modalTahun" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content" method="POST" id="formTahun" action="{{ route('manajer-mutu.muk.tahun.store') }}">
            @csrf
            <input type="hidden" name="_method" value="POST" id="formTahunMethod">
            <div class="modal-header"><h6 class="modal-title fw-semibold" id="formTahunJudul">Tambah Tahun</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold" for="inputTahun">Tahun <span class="text-danger">*</span></label>
                <input type="number" name="tahun" id="inputTahun" class="form-control mb-3" min="2000" max="2100" required value="{{ now()->year }}">
                <div class="form-label small fw-semibold">Status <span class="text-danger">*</span></div>
                @foreach(DokumenManajerMutu::STATUS as $k => $l)
                <div class="form-check"><input class="form-check-input" type="radio" name="status" id="tahunStatus_{{ $k }}" value="{{ $k }}" @checked($k === 'berlaku')>
                    <label class="form-check-label" for="tahunStatus_{{ $k }}">{{ $l }}</label></div>
                @endforeach
                <div class="form-text">Status berlaku untuk semua file MUK di tahun ini.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- ── Modal nama (skema / folder) ── --}}
<div class="modal fade" id="modalNama" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" id="formNama">
            @csrf
            <input type="hidden" name="_method" value="POST" id="formNamaMethod">
            <div class="modal-header"><h6 class="modal-title fw-semibold" id="formNamaJudul"></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold" for="inputNamaItem" id="formNamaLabel"></label>
                <input type="text" name="nama" id="inputNamaItem" class="form-control" maxlength="255" required>
                <div class="form-text" id="formNamaContoh"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
            </div>
        </form>
    </div>
</div>

@if($folder)
{{-- ── Modal upload ── --}}
<div class="modal fade" id="modalUpload" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" enctype="multipart/form-data" id="formUpload" action="{{ route('manajer-mutu.muk.file.store', $folder) }}">
            @csrf
            <div class="modal-header"><h6 class="modal-title fw-semibold">Upload ke {{ $skema->nama }} / {{ $folder->nama }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <input type="file" name="files[]" id="inputFiles" class="form-control" multiple required accept="{{ $ekstensiAccept }}">
                <div class="form-text">
                    Boleh pilih beberapa file sekaligus (maks. {{ $maksUpload }}). PDF, Word, Excel, PowerPoint, JPG, atau PNG, maksimal 20 MB per file.
                    Nama dokumen diambil dari nama file; nomor di depan nama file ("02 …") dipakai sebagai urutan.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary btn-sm" id="btnUpload"><i class="bi bi-upload me-1"></i>Upload</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- ── Modal edit file ── --}}
<div class="modal fade" id="modalEditFile" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" id="formEditFile">
            @csrf @method('PUT')
            <div class="modal-header"><h6 class="modal-title fw-semibold">Edit File MUK</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold" for="editNama">Nama dokumen <span class="text-danger">*</span></label>
                <input type="text" name="nama_dokumen" id="editNama" class="form-control mb-3" maxlength="255" required>
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label small fw-semibold" for="editUrutan">No urut</label>
                        <input type="number" name="urutan" id="editUrutan" class="form-control" min="0" max="9999">
                    </div>
                    <div class="col-8">
                        <label class="form-label small fw-semibold" for="editFolder">Folder</label>
                        <select name="muk_folder_id" id="editFolder" class="form-select" required>
                            @foreach($semuaFolder->groupBy(fn ($f) => $f->skema->nama) as $namaSkema => $isi)
                            <optgroup label="{{ $namaSkema }}">
                                @foreach($isi as $f)<option value="{{ $f->id }}">{{ $f->nama }}</option>@endforeach
                            </optgroup>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-text">Pilih folder lain untuk memindahkan file.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan</button>
            </div>
        </form>
    </div>
</div>

@include('manajer-mutu.muk._impor-modal')

<form id="formHapus" method="POST" class="d-none">@csrf @method('DELETE')</form>

@include('manajer-mutu.partials.preview-modal')

@endsection

@push('scripts')
<script>
(function () {
    const modalTahun = new bootstrap.Modal(document.getElementById('modalTahun'));
    const modalNama  = new bootstrap.Modal(document.getElementById('modalNama'));
    const modalEdit  = new bootstrap.Modal(document.getElementById('modalEditFile'));
    const storeTahun = {{ Js::from(route('manajer-mutu.muk.tahun.store')) }};

    document.addEventListener('click', function (e) {
        const bTahun = e.target.closest('.btn-tahun');
        if (bTahun) {
            const f = document.getElementById('formTahun');
            const edit = bTahun.dataset.mode === 'edit';
            f.action = edit ? bTahun.dataset.url : storeTahun;
            document.getElementById('formTahunMethod').value = edit ? 'PUT' : 'POST';
            document.getElementById('formTahunJudul').textContent = edit ? 'Ubah Tahun ' + bTahun.dataset.tahun : 'Tambah Tahun';
            document.getElementById('inputTahun').value = edit ? bTahun.dataset.tahun : new Date().getFullYear();
            const st = edit ? bTahun.dataset.status : 'berlaku';
            f.querySelectorAll('input[name=status]').forEach(r => r.checked = (r.value === st));
            modalTahun.show();
            return;
        }

        const bNama = e.target.closest('.btn-nama');
        if (bNama) {
            const d = bNama.dataset;
            document.getElementById('formNama').action = d.url;
            document.getElementById('formNamaMethod').value = d.method;
            document.getElementById('formNamaJudul').textContent = d.judul;
            document.getElementById('formNamaLabel').textContent = d.label;
            document.getElementById('formNamaContoh').textContent = d.contoh || '';
            document.getElementById('inputNamaItem').value = d.nilai || '';
            modalNama.show();
            setTimeout(() => document.getElementById('inputNamaItem').focus(), 300);
            return;
        }

        const bEdit = e.target.closest('.btn-edit-file');
        if (bEdit) {
            const d = bEdit.dataset;
            document.getElementById('formEditFile').action = d.url;
            document.getElementById('editNama').value = d.nama;
            document.getElementById('editUrutan').value = d.urutan || '';
            document.getElementById('editFolder').value = d.folder;
            modalEdit.show();
            return;
        }

        const bHapus = e.target.closest('.btn-hapus');
        if (bHapus) {
            Swal.fire({
                icon: 'warning', title: bHapus.dataset.judul, text: bHapus.dataset.teks,
                showCancelButton: true, confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal',
                confirmButtonColor: '#dc3545', reverseButtons: true,
            }).then(function (r) {
                if (!r.isConfirmed) return;
                const f = document.getElementById('formHapus');
                f.action = bHapus.dataset.url;
                f.submit();
            });
        }
    });

    const inputFiles = document.getElementById('inputFiles');
    if (inputFiles) {
        inputFiles.addEventListener('change', function () {
            const besar = [...this.files].filter(f => f.size > {{ DokumenManajerMutu::MAKS_KB * 1024 }});
            if (this.files.length > {{ $maksUpload }}) {
                this.value = '';
                Swal.fire({ icon: 'warning', title: 'Terlalu banyak file', text: 'Maksimal {{ $maksUpload }} file sekali upload. Untuk lebih banyak, pakai Impor ZIP.' });
            } else if (besar.length) {
                this.value = '';
                Swal.fire({ icon: 'warning', title: 'File terlalu besar', text: besar.map(f => f.name).join(', ') + ' lebih dari 20 MB.' });
            }
        });
        document.getElementById('formUpload').addEventListener('submit', function () {
            const b = document.getElementById('btnUpload');
            b.disabled = true;
            b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengunggah...';
        });
    }
})();
</script>
@endpush
