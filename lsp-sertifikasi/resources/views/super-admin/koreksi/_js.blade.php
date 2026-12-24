{{-- Form dengan data-url-pratinjau/data-url-simpan dikirim multipart (bisa membawa berkas). --}}
{{-- Alur bersama: Pratinjau → (dampak / alasan ditolak) → isi alasan → Jalankan. --}}
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc  = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const kirim = async (url, body) => {
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
            body: body instanceof FormData ? body : JSON.stringify(body),
        });
        const data = await r.json().catch(() => ({}));
        if (!r.ok) {
            throw new Error(data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Gagal.'));
        }
        return data;
    };

    const ambilData = (form) => {
        if (form.dataset.urlSimpan) return new FormData(form);
        const data = {};
        new FormData(form).forEach((v, k) => { data[k] = v; });
        form.querySelectorAll('input[type=checkbox][name]').forEach((c) => { data[c.name] = c.checked; });
        return data;
    };

    document.querySelectorAll('form.form-koreksi').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const body = ambilData(form);
            const judul = form.dataset.judul || 'Koreksi';

            let p;
            try {
                p = await kirim(form.dataset.urlPratinjau || @json(route('super-admin.koreksi.pratinjau')), body);
            } catch (err) {
                return Swal.fire({ icon: 'error', title: 'Gagal', text: err.message });
            }

            if (!p.boleh) {
                return Swal.fire({
                    icon: 'warning', title: 'Tidak bisa dijalankan',
                    html: '<ul class="text-start mb-0">' + p.tolak.map((t) => `<li>${esc(t)}</li>`).join('') + '</ul>',
                });
            }

            const hasil = await Swal.fire({
                title: judul,
                html: '<div class="text-start small"><div class="fw-semibold mb-1">Yang akan terjadi:</div><ul>'
                    + p.dampak.map((d) => `<li>${esc(d)}</li>`).join('') + '</ul>'
                    + ((p.peringatan || []).length ? '<div class="alert alert-warning py-2 mb-0"><div class="fw-semibold">Perhatikan:</div><ul class="mb-0">'
                        + p.peringatan.map((d) => `<li>${esc(d)}</li>`).join('') + '</ul></div>' : '')
                    + '</div>',
                input: 'textarea',
                inputLabel: 'Alasan koreksi (wajib, tercatat di Audit Log)',
                inputPlaceholder: 'Contoh: permintaan Pak Aziz via WA 10/12, peserta salah pilih skema',
                inputValidator: (v) => (!v || v.trim().length < 10) ? 'Alasan minimal 10 karakter.' : undefined,
                showCancelButton: true, confirmButtonText: 'Jalankan koreksi', cancelButtonText: 'Batal',
                confirmButtonColor: '#dc3545', width: 640,
                showLoaderOnConfirm: true,
                preConfirm: (alasan) => {
                    let isi = { ...body, alasan };
                    if (body instanceof FormData) { body.set('alasan', alasan); isi = body; }
                    return kirim(form.dataset.urlSimpan || @json(route('super-admin.koreksi.jalankan')), isi)
                        .catch((err) => Swal.showValidationMessage(err.message));
                },
                allowOutsideClick: () => !Swal.isLoading(),
            });

            if (hasil.isConfirmed && hasil.value) {
                await Swal.fire({ icon: 'success', title: 'Berhasil', text: hasil.value.message, timer: 1600, showConfirmButton: false });
                location.reload();
            }
        });
    });
})();
</script>
