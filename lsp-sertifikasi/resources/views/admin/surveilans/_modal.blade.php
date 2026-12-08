{{-- Modal detail jawaban surveilans + verifikasi & TTD petugas. Include sekali per halaman. --}}
<div class="modal fade" id="modalSurveilans" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-clipboard-data me-2 text-primary"></i>Jawaban Surveilans</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="modalSurveilansBody"></div>

                {{-- Verifikasi & tanda tangan petugas (ditampilkan bila asesi sudah mengisi) --}}
                <div id="surv-verifikasi-panel" class="card border-primary-subtle mt-3" style="display:none;">
                    <div class="card-header bg-primary-subtle fw-semibold small">
                        <i class="bi bi-pen me-1"></i><span id="surv-verifikasi-title">Verifikasi & Tanda Tangan Petugas Surveilans</span>
                    </div>
                    <div class="card-body">
                        <label class="form-label small fw-semibold mb-1" for="surv-petugas-nama">Nama Petugas Surveilans LSP KAP <span class="text-danger">*</span></label>
                        <input type="text" id="surv-petugas-nama" class="form-control form-control-sm mb-3" maxlength="255">

                        @include('partials._signature_pad', [
                            'padId'     => 'petugas-surv',
                            'padLabel'  => 'Tanda Tangan Petugas',
                            'padHeight' => 150,
                            'savedSig'  => auth()->user()->signature_image,
                        ])

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" id="surv-verifikasi-agree">
                            <label class="form-check-label small" for="surv-verifikasi-agree">
                                Saya telah memeriksa jawaban surveilans asesi ini dan menyatakannya terverifikasi.
                            </label>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm mt-3" id="btn-surv-verifikasi">
                            <i class="bi bi-patch-check me-1"></i><span>Verifikasi & Tanda Tangani</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const modalEl = document.getElementById('modalSurveilans');
    const body    = document.getElementById('modalSurveilansBody');
    const panel   = document.getElementById('surv-verifikasi-panel');
    const modal   = () => bootstrap.Modal.getOrCreateInstance(modalEl);
    const PAD     = 'petugas-surv';
    let currentUrl = null, verifikasiUrl = null, padReady = false;

    modalEl.addEventListener('shown.bs.modal', () => {
        if (!padReady) { SigPadManager.init(PAD, @json(auth()->user()->signature_image)); padReady = true; }
    });

    async function load(url) {
        currentUrl = url;
        panel.style.display = 'none';
        body.innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary"></span></div>';
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            body.innerHTML = res.ok ? await res.text() : '<div class="alert alert-danger">Gagal memuat data.</div>';
        } catch (e) {
            body.innerHTML = '<div class="alert alert-danger">Gagal memuat data.</div>';
        }

        const meta = body.querySelector('#surv-meta');
        if (!meta) return;
        verifikasiUrl = meta.dataset.verifikasiUrl;
        document.getElementById('surv-petugas-nama').value = meta.dataset.nama || '';
        document.getElementById('surv-verifikasi-agree').checked = false;
        const verified = meta.dataset.verified === '1';
        document.getElementById('surv-verifikasi-title').textContent = verified
            ? 'Perbarui Verifikasi & Tanda Tangan Petugas'
            : 'Verifikasi & Tanda Tangan Petugas Surveilans';
        document.querySelector('#btn-surv-verifikasi span').textContent = verified ? 'Simpan Ulang Verifikasi' : 'Verifikasi & Tanda Tangani';
        panel.style.display = '';
    }

    document.addEventListener('click', e => {
        const btn = e.target.closest('.btn-surveilans-detail');
        if (!btn) return;
        modal().show();
        load(btn.dataset.url);
    });

    document.getElementById('btn-surv-verifikasi').addEventListener('click', async () => {
        const nama = document.getElementById('surv-petugas-nama').value.trim();
        if (!nama) return Swal.fire('Nama petugas kosong', 'Isi nama petugas surveilans.', 'warning');
        if (SigPadManager.isEmpty(PAD)) return Swal.fire('Tanda tangan diperlukan', 'Gunakan TTD tersimpan atau gambar/upload tanda tangan.', 'warning');
        if (!document.getElementById('surv-verifikasi-agree').checked) return Swal.fire('Konfirmasi diperlukan', 'Centang pernyataan verifikasi terlebih dahulu.', 'warning');

        const btn = document.getElementById('btn-surv-verifikasi');
        btn.disabled = true;
        const signature = await SigPadManager.prepareAndGet(PAD);
        const fd = new FormData();
        fd.append('petugas_surveilans', nama);
        fd.append('signature', signature);

        try {
            const res  = await fetch(verifikasiUrl, {
                method: 'POST', body: fd,
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content, 'Accept': 'application/json' },
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                await Swal.fire({ icon: 'success', title: 'Terverifikasi', text: data.message, timer: 1500, showConfirmButton: false });
                // muat ulang halaman agar ikon kolom Surveilans ikut berubah
                sessionStorage.setItem('reopenSurveilans', currentUrl);
                location.reload();
            } else {
                Swal.fire('Gagal', data.message || 'Verifikasi gagal.', 'error');
            }
        } catch (e) {
            Swal.fire('Error', 'Terjadi kesalahan sistem.', 'error');
        }
        btn.disabled = false;
    });

    // Buka kembali modal setelah reload verifikasi
    const reopen = sessionStorage.getItem('reopenSurveilans');
    if (reopen) {
        sessionStorage.removeItem('reopenSurveilans');
        modal().show();
        load(reopen);
    }
})();
</script>
@endpush
