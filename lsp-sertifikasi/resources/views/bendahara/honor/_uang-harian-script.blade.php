{{-- Perilaku isian uang harian (lihat _uang-harian-input). Dipakai form buat kwitansi & edit uang harian. --}}
<script>
    window.UangHarian = {
        rupiah: n => 'Rp ' + (n || 0).toLocaleString('id-ID'),

        /** nominal × hari sesuai isian, tanpa melihat centang */
        hitung(box) {
            const nominal = parseInt(box.querySelector('.uang-harian-nominal').value.replace(/\D/g, '')) || 0;
            const hari = parseInt(box.querySelector('.uang-harian-hari').value) || 0;
            return nominal * hari;
        },

        /** Nilai uang harian satu kotak (0 kalau tidak dicentang) */
        nilai(box) {
            const cb = box.querySelector('.uang-harian-check');
            return cb && cb.checked ? UangHarian.hitung(box) : 0;
        },

        /** Pasang event di semua .uang-harian-box dalam root; onChange dipanggil tiap perubahan */
        init(root, onChange) {
            root.querySelectorAll('.uang-harian-box').forEach(box => {
                const cb = box.querySelector('.uang-harian-check');
                const fields = box.querySelector('.uang-harian-fields');
                const total = box.querySelector('.uang-harian-total');
                const inputs = fields.querySelectorAll('input');
                const refresh = () => {
                    total.textContent = UangHarian.rupiah(UangHarian.hitung(box));
                    onChange && onChange();
                };

                cb.addEventListener('change', () => {
                    fields.classList.toggle('d-none', !cb.checked);
                    inputs.forEach(i => i.disabled = !cb.checked); // tidak dicentang → tidak dikirim
                    refresh();
                });
                box.querySelector('.uang-harian-nominal').addEventListener('input', e => {
                    const raw = e.target.value.replace(/\D/g, '');
                    e.target.value = raw ? parseInt(raw).toLocaleString('id-ID') : '';
                    refresh();
                });
                box.querySelector('.uang-harian-hari').addEventListener('input', refresh);
            });
        },
    };
</script>