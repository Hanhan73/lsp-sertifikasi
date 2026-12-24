{{-- Modal preview bersama: dipakai halaman dokumen dan dashboard. --}}
<div class="modal fade" id="modalPreviewDokumen" tabindex="-1" aria-labelledby="modalPreviewJudul" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold text-truncate" id="modalPreviewJudul">Preview Dokumen</h6>
                {{-- Tombol Perbesar dipasang otomatis oleh partials.preview-maximize (layouts.app) --}}
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0 bg-light" id="modalPreviewIsi" style="min-height:60vh;"></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-primary btn-sm" id="modalPreviewDownload">
                    <i class="bi bi-download me-1"></i>Download
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const modalEl  = document.getElementById('modalPreviewDokumen');
    const isi      = document.getElementById('modalPreviewIsi');
    const judul    = document.getElementById('modalPreviewJudul');
    const download = document.getElementById('modalPreviewDownload');
    const modal    = new bootstrap.Modal(modalEl);

    function el(tag, attrs = {}, text = null) {
        const node = document.createElement(tag);
        Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
        if (text !== null) node.textContent = text;
        return node;
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-preview-dokumen');
        if (!btn) return;

        const d = btn.dataset;
        // Header menampilkan nama file; nama dokumen ada di tabel
        judul.textContent = d.file || d.nama;
        download.href = d.downloadUrl;
        isi.replaceChildren();

        if (d.kind === 'pdf') {
            isi.appendChild(el('iframe', {
                src: d.previewUrl, title: d.file || d.nama,
                style: 'width:100%;height:75vh;border:0;display:block;',
            }));
        } else if (d.kind === 'image') {
            const wrap = el('div', { class: 'text-center p-3' });
            wrap.appendChild(el('img', {
                src: d.previewUrl, alt: d.nama,
                class: 'img-fluid rounded shadow-sm', style: 'max-height:75vh;',
            }));
            isi.appendChild(wrap);
        } else {
            const wrap = el('div', { class: 'text-center py-5 px-3 bg-white' });
            wrap.appendChild(el('i', { class: 'bi ' + d.ikon, style: 'font-size:3.5rem;' }));
            wrap.appendChild(el('div', { class: 'fw-semibold mt-2 text-break' }, d.file));
            wrap.appendChild(el('div', { class: 'text-muted small mb-3' }, d.ukuran));
            wrap.appendChild(el('div', { class: 'alert alert-info d-inline-block small mb-3' },
                'Preview tidak tersedia untuk format ini. Silakan download untuk membuka file.'));
            const br = el('div');
            const a  = el('a', { href: d.downloadUrl, class: 'btn btn-primary' });
            a.appendChild(el('i', { class: 'bi bi-download me-1' }));
            a.appendChild(document.createTextNode('Download File'));
            br.appendChild(a);
            wrap.appendChild(br);
            isi.appendChild(wrap);
        }

        modal.show();
    });

    // Kosongkan isi modal saat ditutup supaya iframe/gambar berhenti dimuat.
    modalEl.addEventListener('hidden.bs.modal', function () {
        isi.replaceChildren();
        judul.textContent = 'Preview Dokumen';
        download.href = '#';
    });
})();
</script>
@endpush
