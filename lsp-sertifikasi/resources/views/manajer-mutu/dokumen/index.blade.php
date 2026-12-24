@extends('layouts.app')
@section('title', $info['label'] . ' — ' . \App\Models\DokumenManajerMutu::GRUP[$info['grup']] . ' SMM')
@section('page-title', ($info['grup'] === 'direktori' ? 'Direktori ' : '') . $info['label'])

@section('sidebar')
@include('manajer-mutu.partials.sidebar')
@endsection

@use('App\Models\DokumenManajerMutu')

@php
    $ekstensiAccept = collect(DokumenManajerMutu::EKSTENSI)->map(fn($e) => '.' . $e)->implode(',');
    $adaFilter      = $filter['q'] !== '' || $filter['kategori_id'] || $filter['dari'] || $filter['sampai'];
    $modalGagal     = session('modal_gagal');
    $editIdGagal    = session('modal_edit_id');
    $punyaKategori  = $info['punya_kategori'];
    $punyaStatus    = $info['punya_status'];
    $masterKosong   = $punyaKategori && $kategoris->isEmpty();
    $punyaSkema     = $info['punya_skema'];
    // Skema yang dipilih otomatis saat menambah dokumen dari tab skema tertentu.
    $skemaDefault   = $punyaSkema && ctype_digit((string) $skemaTab) ? (int) $skemaTab : null;

    // Parameter filter yang dibawa saat pindah tab.
    $paramFilter = array_filter([
        'skema'       => $punyaSkema && $skemaTab !== 'semua' ? $skemaTab : null,
        'q'           => $filter['q'] ?: null,
        'kategori_id' => $filter['kategori_id'],
        'dari'        => $filter['dari'],
        'sampai'      => $filter['sampai'],
    ]);
    $labelTab = ['berlaku' => 'Berlaku', 'tidak_berlaku' => 'Tidak Berlaku', 'semua' => 'Semua'];

    // Indeks kolom untuk DataTables (kolom Kategori/Status hanya muncul di jenis tertentu).
    $kolomAksi = 5 + ($punyaSkema ? 1 : 0) + ($punyaKategori ? 1 : 0) + ($punyaStatus ? 1 : 0);
@endphp

@section('content')

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <div class="text-muted small mb-1">{{ DokumenManajerMutu::GRUP[$info['grup']] }}</div>
        <h4 class="fw-bold mb-1"><i class="bi {{ $info['icon'] }} text-{{ $info['warna'] }} me-2"></i>{{ $info['label'] }}</h4>
        <p class="text-muted mb-0 small">{{ $info['keterangan'] }}</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if($punyaKategori)
        <a href="{{ route('manajer-mutu.kategori.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-tags me-1"></i>Master Kategori
        </a>
        @endif
        <button type="button" class="btn btn-primary" id="btnTambahDokumen">
            <i class="bi bi-plus-lg me-1"></i>Tambah {{ $info['label'] }}
        </button>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-1"></i> Dokumen belum tersimpan. Periksa kembali isian pada formulir.
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if($masterKosong)
<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
    <i class="bi bi-info-circle"></i>
    <span>Master kategori masih kosong. Tambahkan kategori terlebih dahulu sebelum mengunggah dokumen.</span>
    <a href="{{ route('manajer-mutu.kategori.index') }}" class="btn btn-sm btn-warning ms-md-auto">
        <i class="bi bi-tags me-1"></i>Buka Master Kategori
    </a>
</div>
@endif

{{-- ── Tab skema (MUK) ── --}}
@if($punyaSkema)
@php
    $tabSkema = ['semua' => 'Semua Skema'];
    foreach ($skemas as $sk) { $tabSkema[$sk->id] = $sk->name; }
    if (($jumlahSkema['tanpa'] ?? 0) > 0 || $skemaTab === 'tanpa') { $tabSkema['tanpa'] = 'Belum ada skema'; }
    $paramTanpaSkema = array_diff_key($paramFilter, ['skema' => 1]);
@endphp
{{-- Daftar skema di kolom kiri konten (di sebelah kanan sidebar); di layar kecil menjadi pilihan dropdown. --}}
<div class="row g-3">
<div class="col-lg-3">
    <select class="form-select d-lg-none mb-1" aria-label="Pilih skema" onchange="location.href=this.value">
        @foreach($tabSkema as $kunci => $label)
        <option value="{{ route('manajer-mutu.dokumen.index', ['jenis' => $jenis] + ($kunci === 'semua' ? [] : ['skema' => $kunci]) + $paramTanpaSkema + ($tab ? ['status' => $tab] : [])) }}"
            @selected((string) $skemaTab === (string) $kunci)>{{ $label }} ({{ $jumlahSkema[$kunci] ?? 0 }})</option>
        @endforeach
    </select>
    <div class="card border-0 shadow-sm d-none d-lg-block position-sticky" style="top:1rem;">
        <div class="card-header bg-white fw-semibold small"><i class="bi bi-diagram-3 me-1"></i>Skema</div>
        <div class="list-group list-group-flush small" style="max-height:75vh;overflow-y:auto;">
            @foreach($tabSkema as $kunci => $label)
            @php $aktif = (string) $skemaTab === (string) $kunci; @endphp
            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $aktif ? 'active' : '' }} {{ $kunci === 'tanpa' && !$aktif ? 'text-danger' : '' }}"
                href="{{ route('manajer-mutu.dokumen.index', ['jenis' => $jenis] + ($kunci === 'semua' ? [] : ['skema' => $kunci]) + $paramTanpaSkema + ($tab ? ['status' => $tab] : [])) }}"
                title="{{ $label }}" @if($aktif) aria-current="page" @endif>
                <span>{{ $label }}</span>
                <span class="badge rounded-pill {{ $aktif ? 'bg-light text-dark' : 'bg-secondary' }}">{{ $jumlahSkema[$kunci] ?? 0 }}</span>
            </a>
            @endforeach
        </div>
    </div>
</div>
<div class="col-lg-9">
@endif

{{-- ── Filter ── --}}
@if($totalJenis > 0)
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('manajer-mutu.dokumen.index', $jenis) }}" class="row g-2 align-items-end">
            @if($tab)
            <input type="hidden" name="status" value="{{ $tab }}">
            @endif
            @if($punyaSkema && $skemaTab !== 'semua')
            <input type="hidden" name="skema" value="{{ $skemaTab }}">
            @endif
            <div class="col-12 {{ $punyaKategori ? 'col-md-4' : 'col-md-6' }}">
                <label class="form-label small fw-semibold mb-1">Cari</label>
                <input type="search" name="q" class="form-control form-control-sm"
                    placeholder="{{ $punyaKategori ? 'Nama dokumen, nama file, kategori...' : 'Nama dokumen atau nama file...' }}"
                    value="{{ $filter['q'] }}">
            </div>
            @if($punyaKategori)
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Kategori</label>
                <select name="kategori_id" class="form-select form-select-sm">
                    <option value="">Semua kategori</option>
                    @foreach($kategoris as $kat)
                    <option value="{{ $kat->id }}" @selected($filter['kategori_id'] === $kat->id)>{{ $kat->nama }}</option>
                    @endforeach
                </select>
            </div>
            @endif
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
                <a href="{{ route('manajer-mutu.dokumen.index', array_filter(['jenis' => $jenis, 'skema' => $paramFilter['skema'] ?? null, 'status' => $tab])) }}"
                    class="btn btn-sm btn-outline-secondary" title="Reset filter">
                    <i class="bi bi-x-lg"></i>
                </a>
                @endif
            </div>
        </form>
    </div>
</div>
@endif

{{-- ── Tab status ── --}}
@if($punyaStatus && $totalJenis > 0)
<ul class="nav nav-tabs mb-0 flex-nowrap overflow-auto" style="white-space:nowrap;">
    @foreach($labelTab as $kunci => $label)
    <li class="nav-item">
        <a class="nav-link {{ $tab === $kunci ? 'active fw-semibold' : '' }}"
            href="{{ route('manajer-mutu.dokumen.index', ['jenis' => $jenis, 'status' => $kunci] + $paramFilter) }}">
            {{ $label }}
            <span class="badge rounded-pill {{ $kunci === 'berlaku' ? 'bg-success' : ($kunci === 'tidak_berlaku' ? 'bg-secondary' : 'bg-primary') }} ms-1">
                {{ $jumlahTab[$kunci] }}
            </span>
        </a>
    </li>
    @endforeach
</ul>
@endif

{{-- ── Tabel ── --}}
<div class="card border-0 shadow-sm {{ $punyaStatus && $totalJenis > 0 ? 'rounded-top-0' : '' }}">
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
            <div class="small mb-3">Unggah dokumen pertama untuk mulai mengisi direktori {{ $info['label'] }}.</div>
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('btnTambahDokumen').click()">
                <i class="bi bi-plus-lg me-1"></i>Tambah {{ $info['label'] }}
            </button>
        </div>
        @elseif($dokumens->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="bi bi-search d-block mb-3" style="font-size:2.5rem;opacity:.5;"></i>
            @if(!$adaFilter && $tab && $tab !== 'semua')
            <div class="fw-semibold text-dark mb-1">Tidak ada dokumen {{ $labelTab[$tab] }}</div>
            <div class="small mb-3">Lihat tab lain untuk dokumen dengan status berbeda.</div>
            @else
            <div class="fw-semibold text-dark mb-1">Tidak ada dokumen yang cocok</div>
            <div class="small mb-3">Ubah kata kunci atau filter, lalu coba lagi.</div>
            <a href="{{ route('manajer-mutu.dokumen.index', array_filter(['jenis' => $jenis, 'skema' => $paramFilter['skema'] ?? null, 'status' => $tab])) }}" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
            @endif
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
                        @if($punyaSkema)<th>Skema</th>@endif
                        @if($punyaKategori)<th>Kategori</th>@endif
                        @if($punyaStatus)<th>Status</th>@endif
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
                        @if($punyaSkema)
                        <td style="min-width:160px;">
                            @if($dok->skema)
                            <span class="small">{{ $dok->skema->name }}</span>
                            @else
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum ada skema</span>
                            @endif
                        </td>
                        @endif
                        @if($punyaKategori)
                        <td>
                            @if($dok->kategoriMaster)
                            <span class="badge bg-light text-dark border">{{ $dok->kategoriMaster->nama }}</span>
                            @else
                            <span class="text-muted">-</span>
                            @endif
                        </td>
                        @endif
                        @if($punyaStatus)
                        <td class="text-nowrap" data-order="{{ $dok->status }}">
                            @include('manajer-mutu.partials.status-badge', ['status' => $dok->status])
                            @php $statusBaru = $dok->isBerlaku() ? DokumenManajerMutu::STATUS_TIDAK_BERLAKU : DokumenManajerMutu::STATUS_BERLAKU; @endphp
                            <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline btn-status-dokumen"
                                data-url="{{ route('manajer-mutu.dokumen.status', [$jenis, $dok]) }}"
                                data-nama="{{ $dok->nama_dokumen }}"
                                data-status="{{ $statusBaru }}"
                                data-status-label="{{ DokumenManajerMutu::STATUS[$statusBaru] }}"
                                title="Ubah menjadi {{ DokumenManajerMutu::STATUS[$statusBaru] }}">
                                <i class="bi bi-arrow-repeat"></i>
                            </button>
                        </td>
                        @endif
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-dokumen"
                                data-url="{{ route('manajer-mutu.dokumen.update', [$jenis, $dok]) }}"
                                data-nama="{{ $dok->nama_dokumen }}"
                                data-kategori-id="{{ $dok->kategori_id }}"
                                data-skema-id="{{ $dok->skema_id }}"
                                data-status="{{ $dok->status }}"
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
@if($punyaSkema)
</div>{{-- /col-lg-9 --}}
</div>{{-- /row --}}
@endif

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

                    @if($punyaSkema)
                    <div class="mb-3">
                        <label for="inputSkema" class="form-label small fw-semibold">Skema <span class="text-danger">*</span></label>
                        <select name="skema_id" id="inputSkema" required
                            class="form-select @error('skema_id') is-invalid @enderror">
                            <option value="">— Pilih skema —</option>
                            @foreach($skemas as $sk)
                            <option value="{{ $sk->id }}" @selected((string) old('skema_id', $skemaDefault) === (string) $sk->id)>
                                {{ $sk->name }}{{ $sk->is_active ? '' : ' (nonaktif)' }}
                            </option>
                            @endforeach
                        </select>
                        @error('skema_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @endif

                    @if($punyaKategori)
                    <div class="mb-3">
                        <label for="inputKategori" class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
                        @if($masterKosong)
                        <div class="alert alert-warning small py-2 mb-0">
                            Belum ada kategori. <a href="{{ route('manajer-mutu.kategori.index') }}" class="alert-link">Tambah kategori di Master Kategori</a>
                            terlebih dahulu.
                        </div>
                        @else
                        <select name="kategori_id" id="inputKategori" required
                            class="form-select @error('kategori_id') is-invalid @enderror">
                            <option value="">— Pilih kategori —</option>
                            @foreach($kategoris as $kat)
                            <option value="{{ $kat->id }}" @selected((string) old('kategori_id') === (string) $kat->id)>{{ $kat->nama }}</option>
                            @endforeach
                        </select>
                        @error('kategori_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            Kategori belum ada? <a href="{{ route('manajer-mutu.kategori.index') }}">Kelola Master Kategori</a>
                        </div>
                        @endif
                    </div>
                    @endif

                    @if($punyaStatus)
                    <div class="mb-3">
                        <div class="form-label small fw-semibold">Status <span class="text-danger">*</span></div>
                        @php $statusLama = old('status', DokumenManajerMutu::STATUS_BERLAKU); @endphp
                        <div class="d-flex flex-wrap gap-3">
                            @foreach(DokumenManajerMutu::STATUS as $kunci => $label)
                            <div class="form-check">
                                <input class="form-check-input input-status @error('status') is-invalid @enderror" type="radio"
                                    name="status" id="inputStatus_{{ $kunci }}" value="{{ $kunci }}" required
                                    @checked($statusLama === $kunci)>
                                <label class="form-check-label" for="inputStatus_{{ $kunci }}">{{ $label }}</label>
                            </div>
                            @endforeach
                        </div>
                        @error('status')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    @endif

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
                    <button type="submit" class="btn btn-primary btn-sm" id="btnSimpanDokumen" @disabled($masterKosong)>
                        <i class="bi bi-save me-1"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Form bersama: hapus & ubah status --}}
<form id="formHapusDokumen" method="POST" class="d-none">
    @csrf
    @method('DELETE')
</form>
<form id="formStatusDokumen" method="POST" class="d-none">
    @csrf
    @method('PATCH')
    <input type="hidden" name="status" id="formStatusNilai">
</form>

@include('manajer-mutu.partials.preview-modal')

@endsection

@push('scripts')
<script>
(function () {
    const cfg = {{ Js::from([
        'label'          => $info['label'],
        'storeUrl'       => route('manajer-mutu.dokumen.store', $jenis),
        'maksByte'       => DokumenManajerMutu::MAKS_KB * 1024,
        'modalGagal'     => $modalGagal,
        'editUrl'        => $modalGagal === 'edit' && $editIdGagal
                                ? route('manajer-mutu.dokumen.update', [$jenis, $editIdGagal]) : null,
        'editFile'       => $modalGagal === 'edit' && $editIdGagal
                                ? optional($dokumens->firstWhere('id', $editIdGagal))->file_name : null,
        'hariIni'        => now()->format('Y-m-d'),
        'statusDefault'  => DokumenManajerMutu::STATUS_BERLAKU,
        'skemaDefault'   => $skemaDefault,
        'kolomTanggal'   => 4,
        'kolomTakUrut'   => [0, 2, 3, $kolomAksi],
    ]) }};

    const modalEl   = document.getElementById('modalDokumen');
    const modal     = new bootstrap.Modal(modalEl);
    const form      = document.getElementById('formDokumen');
    const method    = document.getElementById('formDokumenMethod');
    const judul     = document.getElementById('modalDokumenJudul');
    const inputNama = document.getElementById('inputNama');
    const inputKat  = document.getElementById('inputKategori');      // null bila jenis tanpa kategori
    const inputSkema = document.getElementById('inputSkema');        // null bila jenis tanpa skema
    const inputStatus = form.querySelectorAll('.input-status');      // kosong bila jenis tanpa status
    const inputTgl  = document.getElementById('inputTanggal');
    const inputFile = document.getElementById('inputFile');
    const infoLama  = document.getElementById('infoFileLama');
    const namaLama  = document.getElementById('namaFileLama');
    const tandaWajib = document.getElementById('tandaFileWajib');

    function setStatus(nilai) {
        inputStatus.forEach(r => { r.checked = (r.value === nilai); });
    }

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
            if (inputKat) inputKat.value = '';
            if (inputSkema) inputSkema.value = cfg.skemaDefault || '';
            setStatus(cfg.statusDefault);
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
            if (inputKat) inputKat.value = data.kategoriId || '';
            if (inputSkema) inputSkema.value = data.skemaId || '';
            setStatus(data.status || cfg.statusDefault);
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

        const btnStatus = e.target.closest('.btn-status-dokumen');
        if (btnStatus) {
            Swal.fire({
                icon: 'question',
                title: 'Ubah status dokumen?',
                text: 'Status "' + btnStatus.dataset.nama + '" akan diubah menjadi ' + btnStatus.dataset.statusLabel + '.',
                showCancelButton: true,
                confirmButtonText: 'Ya, ubah',
                cancelButtonText: 'Batal',
                reverseButtons: true,
            }).then(function (r) {
                if (!r.isConfirmed) return;
                const f = document.getElementById('formStatusDokumen');
                f.action = btnStatus.dataset.url;
                document.getElementById('formStatusNilai').value = btnStatus.dataset.status;
                f.submit();
            });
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
            order: [[cfg.kolomTanggal, 'desc']],
            searching: false,
            pageLength: 25,
            columnDefs: [{ orderable: false, targets: cfg.kolomTakUrut }],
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
