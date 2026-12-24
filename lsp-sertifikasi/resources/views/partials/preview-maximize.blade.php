{{--
    Tombol "Perbesar" global untuk semua pratinjau (dipasang di layouts.app):
    1. Modal pratinjau — modal yang isinya iframe/embed/object (PDF), atau gambar tanpa isian form —
       otomatis mendapat tombol Perbesar/Kecilkan di header. Kembali normal saat modal ditutup.
    2. iframe/embed yang tertanam langsung di halaman (di luar modal) mendapat tombol Perbesar
       yang membuka penampil layar penuh.
    Atur manual dengan data-maximize="on" / "off" pada .modal atau pada iframe.
--}}
<style>
    .modal-dialog.modal-maximized {
        max-width: none !important; width: 100vw !important; height: 100% !important; margin: 0 !important;
    }
    /* !important: beberapa modal menulis tinggi inline (mis. style="height:90vh") */
    .modal-dialog.modal-maximized .modal-content {
        height: 100% !important; max-height: none !important; border: 0; border-radius: 0;
    }
    .modal-dialog.modal-maximized .modal-body {
        flex: 1 1 auto; display: flex; flex-direction: column;
        height: auto !important; min-height: 0 !important; max-height: none !important; overflow: auto;
    }
    .modal-dialog.modal-maximized .modal-body > :only-child { flex: 1 1 auto; }
    .modal-dialog.modal-maximized .modal-body iframe,
    .modal-dialog.modal-maximized .modal-body embed,
    .modal-dialog.modal-maximized .modal-body object {
        flex: 1 1 auto; width: 100% !important; height: auto !important; min-height: 70vh;
    }
    .modal-dialog.modal-maximized .modal-body img {
        max-width: 100% !important; max-height: calc(100vh - 140px) !important; object-fit: contain;
    }
    .btn-modal-maximize { line-height: 1; }
    .modal-maximize-float { position: absolute; top: .5rem; right: .5rem; z-index: 5; }
</style>

{{-- Penampil layar penuh untuk iframe yang tertanam di halaman --}}
<div class="modal fade" id="modalPratinjauPenuh" tabindex="-1" aria-labelledby="modalPratinjauPenuhJudul"
     aria-hidden="true" data-maximize="off">
    <div class="modal-dialog modal-fullscreen">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-semibold text-truncate" id="modalPratinjauPenuhJudul">Pratinjau</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0 bg-light d-flex">
                <iframe id="modalPratinjauPenuhFrame" title="Pratinjau" style="flex:1 1 auto;border:0;width:100%;"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    if (!window.bootstrap) return;

    const LABEL = { max: 'Perbesar (layar penuh)', min: 'Kecilkan' };

    /** Modal dianggap pratinjau kalau berisi PDF/frame, atau gambar tanpa isian form */
    function isPreview(modal) {
        if (modal.dataset.maximize === 'off') return false;
        if (modal.dataset.maximize === 'on') return true;
        const body = modal.querySelector('.modal-body');
        if (!body) return false;
        if (body.querySelector('iframe, embed, object')) return true;
        const adaIsian = body.querySelector('input:not([type=hidden]), select, textarea');
        return !adaIsian && !!body.querySelector('img');
    }

    function setMax(modal, on) {
        const dialog = modal.querySelector('.modal-dialog');
        const btn    = modal.querySelector('.btn-modal-maximize');
        if (!dialog) return;
        dialog.classList.toggle('modal-maximized', on);
        if (btn) {
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.title = on ? LABEL.min : LABEL.max;
            btn.querySelector('i').className = on ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
            btn.querySelector('.visually-hidden').textContent = on ? LABEL.min : LABEL.max;
        }
    }

    function buatTombol() {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-secondary btn-modal-maximize';
        btn.setAttribute('aria-pressed', 'false');
        btn.title = LABEL.max;
        btn.innerHTML = '<i class="bi bi-arrows-fullscreen"></i><span class="visually-hidden"></span>';
        btn.querySelector('.visually-hidden').textContent = LABEL.max;
        return btn;
    }

    /** Pasang tombol (sekali) dan tampilkan/sembunyikan sesuai isi modal saat ini */
    function pasang(modal) {
        let btn = modal.querySelector('.btn-modal-maximize');
        const tampil = isPreview(modal);

        if (!btn) {
            if (!tampil) return;
            btn = buatTombol();
            btn.addEventListener('click', () => {
                const dialog = modal.querySelector('.modal-dialog');
                setMax(modal, !dialog.classList.contains('modal-maximized'));
            });

            const header = modal.querySelector('.modal-header');
            const close  = header && header.querySelector('.btn-close, [data-bs-dismiss="modal"]');
            if (header && close) {
                // Selalu tepat sebelum tombol tutup. Header berisi judul + tutup saja → tombol didorong ke kanan.
                const hanyaJudul = close.parentElement === header && header.children.length <= 2;
                btn.classList.add(hanyaJudul ? 'ms-auto' : 'ms-2', 'me-2');
                if (hanyaJudul) close.style.marginLeft = '0';
                close.parentElement.insertBefore(btn, close);
            } else if (header) {
                btn.classList.add('ms-2');
                header.appendChild(btn);
            } else {
                const content = modal.querySelector('.modal-content');
                if (!content) return;
                content.classList.add('position-relative');
                btn.classList.add('modal-maximize-float', 'bg-white');
                content.appendChild(btn);
            }
        }
        btn.classList.toggle('d-none', !tampil);
    }

    // Isi modal sering diisi lewat JS setelah dibuka → pantau perubahan selama modal terbuka.
    const observers = new WeakMap();

    document.addEventListener('show.bs.modal', function (e) {
        const modal = e.target;
        if (!modal.classList || !modal.classList.contains('modal') || modal.dataset.maximize === 'off') return;
        pasang(modal);
        const body = modal.querySelector('.modal-body');
        if (body && !observers.has(modal)) {
            const ob = new MutationObserver(() => pasang(modal));
            ob.observe(body, { childList: true, subtree: true });
            observers.set(modal, ob);
        }
    });
    document.addEventListener('shown.bs.modal', function (e) {
        if (e.target.classList && e.target.classList.contains('modal')) pasang(e.target);
    });
    document.addEventListener('hidden.bs.modal', function (e) {
        const modal = e.target;
        if (!modal.classList || !modal.classList.contains('modal')) return;
        setMax(modal, false);
        const ob = observers.get(modal);
        if (ob) { ob.disconnect(); observers.delete(modal); }
    });

    // ── iframe/embed di halaman (di luar modal) ──────────────────────────────
    const penuhEl    = document.getElementById('modalPratinjauPenuh');
    const penuhFrame = document.getElementById('modalPratinjauPenuhFrame');
    const penuhJudul = document.getElementById('modalPratinjauPenuhJudul');
    const penuh      = new bootstrap.Modal(penuhEl);

    penuhEl.addEventListener('hidden.bs.modal', () => penuhFrame.removeAttribute('src'));

    function bukaPenuh(src, judul) {
        penuhJudul.textContent = judul || 'Pratinjau';
        penuhFrame.title = judul || 'Pratinjau';
        penuhFrame.src = src;
        penuh.show();
    }

    function pasangInline(root) {
        root.querySelectorAll('iframe, embed').forEach(function (frame) {
            if (frame.dataset.maximizeSiap || frame.closest('.modal') || frame.dataset.maximize === 'off') return;
            const src = frame.getAttribute('src');
            if (!src || src === 'about:blank') return;
            frame.dataset.maximizeSiap = '1';

            const bar = document.createElement('div');
            bar.className = 'text-end mb-1';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-secondary btn-inline-maximize';
            btn.innerHTML = '<i class="bi bi-arrows-fullscreen me-1"></i><span></span>';
            btn.querySelector('span').textContent = 'Perbesar';
            btn.title = LABEL.max;
            btn.addEventListener('click', () => bukaPenuh(frame.src || src, frame.getAttribute('title')));
            bar.appendChild(btn);
            frame.parentNode.insertBefore(bar, frame);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => pasangInline(document));
    } else {
        pasangInline(document);
    }
})();
</script>
