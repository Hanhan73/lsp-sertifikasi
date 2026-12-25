@extends('layouts.app')

@section('title', $honor ? 'Ubah Honor Sebelum Sistem' : 'Catat Honor Sebelum Sistem')
@section('page-title', $honor ? 'Ubah Honor Sebelum Sistem' : 'Catat Honor Sebelum Sistem')

@section('sidebar')
@include('bendahara.partials.sidebar')
@endsection

@section('content')

<div class="alert alert-info small">
    <i class="bi bi-info-circle me-1"></i>
    Untuk honor asesor yang <strong>sudah dibayarkan sebelum memakai sistem</strong>.
    Kwitansi langsung berstatus <span class="badge bg-success">Dikonfirmasi</span>, tidak perlu upload bukti
    atau konfirmasi asesor. Tanggal, skema, TUK, jumlah asesi, dan tarif diisi sendiri dan bisa diubah kembali.
</div>

@if($errors->any())
<div class="alert alert-danger small">
    <div class="fw-semibold mb-1">Periksa kembali isian:</div>
    <ul class="mb-0">
        @foreach($errors->all() as $msg)<li>{{ $msg }}</li>@endforeach
    </ul>
</div>
@endif

{{-- Pilih asesor (hanya saat membuat) — memuat ulang halaman agar daftar jadwal asesor ikut tampil --}}
@unless($honor)
<form method="GET" action="{{ route('bendahara.honor.historis.create') }}" class="card border-0 shadow-sm mb-4">
    <div class="card-body d-flex flex-wrap align-items-end gap-2">
        <div class="flex-grow-1" style="min-width:260px;">
            <label class="form-label small fw-semibold mb-1">Asesor <span class="text-danger">*</span></label>
            <select name="asesor" class="form-select" onchange="this.form.submit()">
                <option value="">— Pilih asesor —</option>
                @foreach($asesors as $a)
                <option value="{{ $a->id }}" @selected($asesor?->id === $a->id)>
                    {{ $a->nama }}{{ $a->no_reg_met ? ' — MET.' . $a->no_reg_met : '' }}
                </option>
                @endforeach
            </select>
        </div>
        <noscript><button class="btn btn-outline-primary">Pilih</button></noscript>
    </div>
</form>
@endunless

@if($asesor)
<form method="POST" enctype="multipart/form-data" id="formHistoris"
      action="{{ $honor ? route('bendahara.honor.historis.update', $honor) : route('bendahara.honor.historis.store') }}">
    @csrf
    @if($honor) @method('PUT') @else <input type="hidden" name="asesor_id" value="{{ $asesor->id }}"> @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">
            <i class="bi bi-receipt me-1 text-primary"></i>Kwitansi — {{ $asesor->nama }}
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Nomor Kwitansi <span class="text-danger">*</span></label>
                    <input type="text" name="nomor_kwitansi" class="form-control font-monospace @error('nomor_kwitansi') is-invalid @enderror"
                           value="{{ old('nomor_kwitansi', $nomorSaran) }}" maxlength="100" required>
                    <div class="form-text">Boleh diganti dengan nomor kwitansi lama.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tanggal Kwitansi <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_kwitansi" class="form-control @error('tanggal_kwitansi') is-invalid @enderror"
                           value="{{ old('tanggal_kwitansi', $honor?->tanggal_kwitansi?->toDateString()) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tanggal Dibayar <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_bayar" class="form-control @error('tanggal_bayar') is-invalid @enderror"
                           value="{{ old('tanggal_bayar', $honor?->dibayar_at?->toDateString()) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Bukti Transfer <span class="text-muted fw-normal">(opsional)</span></label>
                    <input type="file" name="bukti_transfer" accept=".jpg,.jpeg,.png,.pdf"
                           class="form-control @error('bukti_transfer') is-invalid @enderror">
                    @if($honor?->bukti_transfer_path)
                    <div class="form-text">
                        Bukti tersimpan:
                        <a href="{{ route('bendahara.honor.payment.bukti.download', $honor) }}" target="_blank">{{ $honor->bukti_transfer_name ?? 'lihat' }}</a>.
                        Upload file baru untuk mengganti.
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="hapus_bukti" value="1" id="hapusBukti" @checked(old('hapus_bukti'))>
                            <label class="form-check-label" for="hapusBukti">Hapus bukti tersimpan</label>
                        </div>
                    </div>
                    @else
                    <div class="form-text">jpg, png, atau pdf, maksimal 5MB.</div>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Catatan</label>
                    <textarea name="catatan" rows="2" maxlength="1000" class="form-control"
                              placeholder="Misal: dibayar tunai, kwitansi kertas no. ...">{{ old('catatan', $honor?->catatan) }}</textarea>
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input type="hidden" name="catat_jurnal" value="0">
                        <input class="form-check-input" type="checkbox" name="catat_jurnal" value="1" id="catatJurnal"
                               @checked(old('catat_jurnal', $adaJurnal ? '1' : '0') === '1')>
                        <label class="form-check-label small" for="catatJurnal">
                            Catat ke jurnal / buku besar (beban honor & pembayaran bank, di tanggal kwitansi dan tanggal dibayar)
                        </label>
                    </div>
                    <div class="form-text">
                        Hilangkan centang bila pembayaran ini sudah termasuk dalam saldo awal pembukuan, supaya beban dan kas tidak tercatat dua kali.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex align-items-center">
            <span class="fw-semibold"><i class="bi bi-list-check me-1 text-primary"></i>Rincian Asesmen</span>
            <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="btnTambahBaris">
                <i class="bi bi-plus-lg me-1"></i>Tambah Baris
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="tabelRincian">
                    <thead class="table-light small">
                        <tr>
                            <th style="min-width:200px;">Jadwal di sistem <span class="fw-normal text-muted">(opsional)</span></th>
                            <th style="min-width:140px;">Tanggal *</th>
                            <th style="min-width:200px;">Skema *</th>
                            <th style="min-width:170px;">TUK</th>
                            <th style="min-width:80px;">Asesi *</th>
                            <th style="min-width:130px;">Honor/Asesi *</th>
                            <th style="min-width:130px;">Uang Harian/Hari</th>
                            <th style="min-width:70px;">Hari</th>
                            <th class="text-end" style="min-width:120px;">Jumlah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $i => $r)
                        <tr class="baris">
                            <td>
                                <select name="rows[{{ $i }}][schedule_id]" class="form-select form-select-sm pilih-jadwal">
                                    <option value="">— Tanpa jadwal —</option>
                                    @foreach($jadwal as $j)
                                    <option value="{{ $j->id }}" @selected((string) ($r['schedule_id'] ?? '') === (string) $j->id)
                                            data-tanggal="{{ $j->assessment_date?->toDateString() }}"
                                            data-skema="{{ $j->skema?->name }}"
                                            data-tuk="{{ $j->tuk?->name }}"
                                            data-asesi="{{ $j->asesmens_count }}">
                                        {{ $j->assessment_date?->translatedFormat('d M Y') ?? '-' }} — {{ $j->skema?->name ?? '-' }}
                                    </option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input type="date" name="rows[{{ $i }}][tanggal_asesmen]" class="form-control form-control-sm f-tanggal" value="{{ $r['tanggal_asesmen'] ?? '' }}" required></td>
                            <td><input type="text" name="rows[{{ $i }}][skema_nama]" class="form-control form-control-sm f-skema" list="daftarSkema" maxlength="255" value="{{ $r['skema_nama'] ?? '' }}" required></td>
                            <td><input type="text" name="rows[{{ $i }}][tuk_nama]" class="form-control form-control-sm f-tuk" list="daftarTuk" maxlength="255" value="{{ $r['tuk_nama'] ?? '' }}"></td>
                            <td><input type="number" name="rows[{{ $i }}][jumlah_asesi]" class="form-control form-control-sm f-asesi hitung" min="1" max="1000" value="{{ $r['jumlah_asesi'] ?? '' }}" required></td>
                            <td><input type="text" inputmode="numeric" name="rows[{{ $i }}][honor_per_asesi]" class="form-control form-control-sm rupiah hitung f-honor" value="{{ filled($r['honor_per_asesi'] ?? null) ? number_format((int) preg_replace('/\D/', '', (string) $r['honor_per_asesi']), 0, ',', '.') : '' }}" required></td>
                            <td><input type="text" inputmode="numeric" name="rows[{{ $i }}][uang_harian_per_hari]" class="form-control form-control-sm rupiah hitung f-uh" value="{{ filled($r['uang_harian_per_hari'] ?? null) ? number_format((int) preg_replace('/\D/', '', (string) $r['uang_harian_per_hari']), 0, ',', '.') : '' }}" placeholder="0"></td>
                            <td><input type="number" name="rows[{{ $i }}][uang_harian_hari]" class="form-control form-control-sm hitung f-hari" min="1" max="{{ (int) config('honor.uang_harian_max_hari', 31) }}" value="{{ $r['uang_harian_hari'] ?? '' }}" placeholder="1"></td>
                            <td class="text-end small fw-semibold f-jumlah">Rp 0</td>
                            <td><button type="button" class="btn btn-sm btn-outline-danger hapus-baris" title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="8" class="text-end fw-bold">Total</td>
                            <td class="text-end fw-bold" id="totalHistoris">Rp 0</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if($jadwal->isEmpty())
            <div class="small text-muted px-3 py-2 border-top">
                Asesor ini tidak punya jadwal di sistem yang belum dibuatkan kwitansi — isi rincian secara manual.
            </div>
            @else
            <div class="small text-muted px-3 py-2 border-top">
                Memilih jadwal mengisi tanggal, skema, TUK, dan jumlah asesi otomatis (tetap bisa diubah),
                dan mencegah jadwal itu dibuatkan kwitansi honor lagi.
            </div>
            @endif
        </div>
    </div>

    <datalist id="daftarSkema">@foreach($skemaNama as $n)<option value="{{ $n }}">@endforeach</datalist>
    <datalist id="daftarTuk">@foreach($tukNama as $n)<option value="{{ $n }}">@endforeach</datalist>

    <div class="d-flex gap-2">
        <a href="{{ $honor ? route('bendahara.honor.payment.show', $honor) : route('bendahara.honor.index') }}" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-success ms-auto">
            <i class="bi bi-check-lg me-1"></i>{{ $honor ? 'Simpan Perubahan' : 'Simpan sebagai Dikonfirmasi' }}
        </button>
    </div>
</form>
@endif

@endsection

@push('scripts')
<script>
(() => {
    const tbody = document.querySelector('#tabelRincian tbody');
    if (!tbody) return;

    const angka = v => parseInt(String(v || '').replace(/\D/g, ''), 10) || 0;
    const rp = n => 'Rp ' + n.toLocaleString('id-ID');

    function hitung() {
        let total = 0;
        tbody.querySelectorAll('tr.baris').forEach(tr => {
            const uh = angka(tr.querySelector('.f-uh').value);
            const hari = uh > 0 ? (angka(tr.querySelector('.f-hari').value) || 1) : 0;
            const jml = angka(tr.querySelector('.f-asesi').value) * angka(tr.querySelector('.f-honor').value) + uh * hari;
            tr.querySelector('.f-jumlah').textContent = rp(jml);
            total += jml;
        });
        document.getElementById('totalHistoris').textContent = rp(total);
    }

    // Nomori ulang name="rows[i][...]" supaya indeks berurutan setelah tambah/hapus baris
    function nomoriUlang() {
        tbody.querySelectorAll('tr.baris').forEach((tr, i) => {
            tr.querySelectorAll('[name^="rows["]').forEach(el => {
                el.name = el.name.replace(/^rows\[\d+\]/, `rows[${i}]`);
            });
        });
    }

    tbody.addEventListener('input', e => {
        if (e.target.classList.contains('rupiah')) {
            const n = angka(e.target.value);
            e.target.value = n ? n.toLocaleString('id-ID') : '';
        }
        if (e.target.classList.contains('hitung')) hitung();
    });

    tbody.addEventListener('change', e => {
        if (!e.target.classList.contains('pilih-jadwal')) return;
        const opt = e.target.selectedOptions[0];
        if (!opt || !opt.value) return;
        const tr = e.target.closest('tr');
        tr.querySelector('.f-tanggal').value = opt.dataset.tanggal || '';
        tr.querySelector('.f-skema').value = opt.dataset.skema || '';
        tr.querySelector('.f-tuk').value = opt.dataset.tuk || '';
        if (opt.dataset.asesi && opt.dataset.asesi !== '0') tr.querySelector('.f-asesi').value = opt.dataset.asesi;
        hitung();
    });

    tbody.addEventListener('click', e => {
        const btn = e.target.closest('.hapus-baris');
        if (!btn) return;
        if (tbody.querySelectorAll('tr.baris').length === 1) {
            btn.closest('tr').querySelectorAll('input').forEach(el => el.value = '');
            btn.closest('tr').querySelector('select').value = '';
        } else {
            btn.closest('tr').remove();
        }
        nomoriUlang();
        hitung();
    });

    document.getElementById('btnTambahBaris').addEventListener('click', () => {
        const contoh = tbody.querySelector('tr.baris');
        const baru = contoh.cloneNode(true);
        baru.querySelectorAll('input').forEach(el => el.value = '');
        baru.querySelector('select').value = '';
        tbody.appendChild(baru);
        nomoriUlang();
        hitung();
    });

    hitung();
})();
</script>
@endpush
