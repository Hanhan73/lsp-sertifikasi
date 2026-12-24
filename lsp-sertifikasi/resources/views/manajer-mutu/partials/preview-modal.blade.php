{{-- Modal preview bersama: dipakai halaman dokumen dan dashboard. --}}
<div class="modal fade" id="modalPreviewDokumen" tabindex="-1" aria-labelledby="modalPreviewJudul" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold text-truncate" id="modalPreviewJudul">Preview Dokumen</h6>
                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto me-2 d-none d-md-inline-block"
                        id="modalPreviewMax" title="Perbesar (layar penuh)" aria-pressed="false">
                    <i class="bi bi-arrows-fullscreen"></i>
                    <span class="visually-hidden">Perbesar</span>
                </button>
                <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Tutup"></button>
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

{{-- Mode perbesar: modal jadi layar penuh, PDF/gambar mengisi seluruh tinggi isi modal. --}}
<style>
    #modalPreviewDokumen .modal-fullscreen #modalPreviewIsi {
        display: flex; flex-direction: column; min-height: 0 !important;
    }
    #modalPreviewDokumen .modal-fullscreen .preview-frame { flex: 1 1 auto; height: auto !important; }
    #modalPreviewDokumen .modal-fullscreen .preview-img-wrap {
        flex: 1 1 auto; display: flex; align-items: center; justify-content: center;
    }
    #modalPreviewDokumen .modal-fullscreen .preview-img { max-height: calc(100vh - 140px) !important; }
</style>

@push('scripts')
<script>
(function () {
    const modalEl  = document.getElementById('modalPreviewDokumen');
    const dialog   = modalEl.querySelector('.modal-dialog');
    const isi      = document.getElementById('modalPreviewIsi');
    const judul    = document.getElementById('modalPreviewJudul');
    const download = document.getElementById('modalPreviewDownload');
    const btnMax   = document.getElementById('modalPreviewMax');
    const modal    = new bootstrap.Modal(modalEl);

    function setMax(on) {
        dialog.classList.toggle('modal-fullscreen', on);
        dialog.classList.toggle('modal-xl', !on);
        btnMax.setAttribute('aria-pressed', on ? 'true' : 'false');
        btnMax.title = on ? 'Kecilkan' : 'Perbesar (layar penuh)';
        btnMax.querySelector('i').className = on ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
        btnMax.querySelector('.visually-hidden').textContent = on ? 'Kecilkan' : 'Perbesar';
    }

    btnMax.addEventListener('click', () => setMax(!dialog.classList.contains('modal-fullscreen')));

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
        judul.textContent = d.nama;
        // Tombol perbesar hanya untuk PDF/gambar, dan hanya di layar md ke atas (di HP modal sudah layar penuh)
        btnMax.classList.toggle('d-md-inline-block', d.kind !== 'other');
        download.href = d.downloadUrl;
        isi.replaceChildren();

        if (d.kind === 'pdf') {
            isi.appendChild(el('iframe', {
                src: d.previewUrl, title: d.nama, class: 'preview-frame',
                style: 'width:100%;height:75vh;border:0;display:block;',
            }));
        } else if (d.kind === 'image') {
            const wrap = el('div', { class: 'text-center p-3 preview-img-wrap' });
            wrap.appendChild(el('img', {
                src: d.previewUrl, alt: d.nama,
                class: 'img-fluid rounded shadow-sm preview-img', style: 'max-height:75vh;',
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
        setMax(false); // buka berikutnya kembali ke ukuran normal
        isi.replaceChildren();
        judul.textContent = 'Preview Dokumen';
        download.href = '#';
    });
})();
</script>
@endpush
