{{-- Tombol pembuka modal preview. Semua data lewat atribut data-* yang di-escape Blade. --}}
<button type="button" class="btn btn-sm btn-outline-secondary btn-preview-dokumen"
    data-kind="{{ $dok->preview_kind }}"
    data-nama="{{ $dok->nama_dokumen }}"
    data-file="{{ $dok->file_name }}"
    data-ukuran="{{ $dok->ukuran_label }}"
    data-ikon="{{ $dok->ikon_file }}"
    data-preview-url="{{ $dok->preview_kind !== 'other' ? route('manajer-mutu.dokumen.preview', [$dok->jenis, $dok]) : '' }}"
    data-download-url="{{ route('manajer-mutu.dokumen.download', [$dok->jenis, $dok]) }}"
    title="Preview">
    <i class="bi bi-eye"></i><span class="d-none d-md-inline ms-1">Preview</span>
</button>
