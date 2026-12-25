{{-- Modal Impor ZIP + panduan. Butuh $tahuns, $tahun, $batasServer. --}}
<div class="modal fade" id="modalImpor" tabindex="-1" aria-labelledby="modalImporJudul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-md-down">
        <form class="modal-content" method="POST" enctype="multipart/form-data" action="{{ route('manajer-mutu.muk.impor.cek') }}" id="formImpor">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-semibold" id="modalImporJudul"><i class="bi bi-file-earmark-zip me-1"></i>Impor MUK dari ZIP</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">

                <div class="fw-semibold mb-2">Panduan impor</div>
                <ol class="small ps-3 mb-3">
                    <li class="mb-2">
                        Susun folder di komputer dengan pola <strong>Skema → Folder → File</strong>:
<pre class="bg-light border rounded p-2 mt-2 mb-1 small" style="white-space:pre;overflow-x:auto;">MUK Skema 2026/                    ← folder pembungkus (boleh ada, boleh tidak)
├── Staf Administrasi/             ← nama SKEMA
│   ├── Metode Portofolio/         ← nama FOLDER
│   │   ├── 02 FR.APL 01 Permohonan Sertifikasi.docx
│   │   └── 03 FR.APL 02 Asesmen Mandiri.docx
│   ├── Metode Terstruktur/
│   └── Dokumen Pendukung/
├── Office Manager/
│   └── ...
└── Contoh Output TPD/             ← folder KELOMPOK
    ├── Staf Administrasi/         ← nama skema (harus sama persis)
    │   └── 01 Buku Agenda Surat.docx
    └── Receptionist/</pre>
                        <span class="text-muted">Folder kelompok seperti <em>Contoh Output TPD</em> otomatis masuk ke tiap skema sebagai folder bernama sama.</span>
                    </li>
                    <li class="mb-1">File yang langsung ada di folder skema (tanpa subfolder) masuk ke folder <strong>Umum</strong>.</li>
                    <li class="mb-1">Nomor di depan nama file (mis. <code>02 FR.APL 01 …</code>) dibuang dari nama dokumen. File diurutkan sesuai nama filenya, nomor di tabel urut biasa 1, 2, 3, ….</li>
                    <li class="mb-1">Format yang diterima: PDF, Word, Excel, PowerPoint, JPG, PNG; maksimal <strong>20 MB per file</strong>. File lain dilewati dan dilaporkan.</li>
                    <li class="mb-1">Skema dan folder yang namanya sudah ada di tahun tersebut <strong>digabung</strong>, tidak dibuat dobel. File yang namanya sudah ada di folder yang sama dilewati, jadi impor <strong>aman diulang</strong>.</li>
                    <li class="mb-1">
                        Buat ZIP: di Windows klik kanan folder → <em>Kirim ke</em> → <em>Folder terkompresi (zipped)</em>.
                        Batas upload server saat ini <strong>{{ $batasServer }}</strong>. Kalau ZIP lebih besar, pecah menjadi beberapa ZIP (mis. per skema) lalu impor satu per satu ke tahun yang sama.
                    </li>
                    <li>Setelah upload, sistem menampilkan <strong>daftar yang akan diimpor</strong> dulu. Belum ada yang disimpan sampai kamu klik <em>Proses Impor</em>.</li>
                </ol>

                <hr>

                <div class="row g-3">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold" for="imporTahun">Tahun MUK <span class="text-danger">*</span></label>
                        <input type="number" name="tahun" id="imporTahun" class="form-control" min="2000" max="2100" required list="daftarTahunMuk"
                            value="{{ old('tahun', $tahun?->tahun ?? now()->year) }}">
                        <datalist id="daftarTahunMuk">
                            @foreach($tahuns as $t)<option value="{{ $t->tahun }}">@endforeach
                        </datalist>
                        <div class="form-text">Tahun baru dibuat otomatis (status Berlaku).</div>
                    </div>
                    <div class="col-sm-8">
                        <label class="form-label small fw-semibold" for="imporZip">File ZIP <span class="text-danger">*</span></label>
                        <input type="file" name="zip" id="imporZip" class="form-control" accept=".zip" required>
                        <div class="form-text">Maksimal {{ $batasServer }} (batas server).</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary btn-sm" id="btnImporCek"><i class="bi bi-search me-1"></i>Upload &amp; Cek</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.getElementById('formImpor').addEventListener('submit', function () {
    const b = document.getElementById('btnImporCek');
    b.disabled = true;
    b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengunggah & memeriksa...';
});
</script>
@endpush
