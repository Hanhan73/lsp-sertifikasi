@extends('layouts.app')

@section('title', 'Invoice & Kwitansi Pendapatan Luar')
@section('page-title', 'Invoice & Kwitansi Pendapatan Luar')

@section('sidebar')
@include('bendahara.partials.sidebar')
@endsection

@section('content')

<a href="{{ route('bendahara.pendapatan-luar.index') }}" class="btn btn-sm btn-outline-secondary mb-3">
    <i class="bi bi-arrow-left me-1"></i>Kembali ke Pendapatan Luar
</a>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif
@if($errors->any())
<div class="alert alert-danger">
    <div class="fw-semibold mb-1">Data belum bisa disimpan:</div>
    <ul class="mb-0 small">
        @foreach($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach
    </ul>
</div>
@endif

@php
    $totalTersimpan = collect($p->invoice_items)->sum(fn ($i) => (int) $i['jumlah'] * (int) $i['harga_satuan']);
@endphp

<div class="row g-4">
    {{-- Kiri: ringkasan pendapatan + unduh --}}
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-cash-coin me-1 text-success"></i>Pendapatan</div>
            <div class="card-body small">
                <div class="fw-semibold">{{ $p->uraian }}</div>
                @if($p->kategori)<span class="badge bg-light text-dark border">{{ $p->kategori }}</span>@endif
                <table class="table table-sm table-borderless mb-0 mt-2">
                    <tr><td class="text-muted ps-0">Tanggal terima</td><td class="text-end pe-0">{{ $p->tanggal->translatedFormat('d M Y') }}</td></tr>
                    <tr><td class="text-muted ps-0">Akun</td><td class="text-end pe-0">{{ $p->coa?->kode }} — {{ $p->coa?->nama }}</td></tr>
                    <tr><td class="text-muted ps-0">Jumlah</td><td class="text-end pe-0 fw-bold fs-6">Rp {{ number_format($p->jumlah, 0, ',', '.') }}</td></tr>
                </table>
                @if($p->punyaFileBukti())
                <a href="{{ route('bendahara.pendapatan-luar.bukti', $p) }}" target="_blank" class="btn btn-sm btn-outline-secondary w-100 mt-2">
                    <i class="bi bi-paperclip me-1"></i>Lihat file bukti yang diupload
                </a>
                @else
                <div class="alert alert-info py-2 small mt-2 mb-0">
                    <i class="bi bi-receipt me-1"></i>Bukti dokumen dibuat di sistem: <b>kwitansi</b> dari data di samping menjadi buktinya.
                    @unless($p->punyaInvoice())<br><span class="text-danger">Isi dan simpan data invoice & kwitansi agar buktinya tersedia.</span>@endunless
                </div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-file-earmark-pdf me-1 text-danger"></i>Unduh Dokumen</div>
            <div class="card-body small">
                @if($p->punyaInvoice())
                    @if($totalTersimpan !== (int) $p->jumlah)
                    <div class="alert alert-warning py-2 small">
                        Total rincian (Rp {{ number_format($totalTersimpan, 0, ',', '.') }}) berbeda dengan jumlah pendapatan. Perbaiki rinciannya lalu simpan ulang.
                    </div>
                    @endif
                    <div class="text-muted mb-1">No. {{ $p->invoice_nomor }}</div>
                    <div class="d-grid gap-2">
                        <div class="btn-group">
                            <a href="{{ route('bendahara.pendapatan-luar.invoice.pdf', $p) }}" class="btn btn-sm btn-primary">
                                <i class="bi bi-download me-1"></i>Invoice
                            </a>
                            <a href="{{ route('bendahara.pendapatan-luar.invoice.pdf', [$p, 'preview' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-primary" title="Lihat dulu">
                                <i class="bi bi-eye"></i>
                            </a>
                        </div>
                        <div class="btn-group">
                            <a href="{{ route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi']) }}" class="btn btn-sm btn-success">
                                <i class="bi bi-download me-1"></i>Kwitansi (TTD & stempel)
                            </a>
                            <a href="{{ route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi', 'preview' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Lihat dulu">
                                <i class="bi bi-eye"></i>
                            </a>
                        </div>
                        <a href="{{ route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'kosong']) }}" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-download me-1"></i>Kwitansi kosong (tanpa TTD)
                        </a>
                        @if($p->punyaFileBukti())
                        <a href="{{ route('bendahara.pendapatan-luar.kwitansi.pdf', [$p, 'versi' => 'berisi', 'lampiran' => 1]) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-download me-1"></i>Kwitansi + lampiran bukti
                        </a>
                        @endif
                    </div>
                @else
                    <div class="text-muted">Isi dan simpan data di samping, lalu tombol unduh invoice & kwitansi muncul di sini.</div>
                @endif
            </div>
        </div>
    </div>

    {{-- Kanan: form --}}
    <div class="col-lg-8">
        <form method="POST" action="{{ route('bendahara.pendapatan-luar.invoice.update', $p) }}" id="formInvoice" class="card border-0 shadow-sm">
            @csrf @method('PUT')
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-receipt me-1 text-primary"></i>Data Invoice & Kwitansi</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Nomor Invoice / Kwitansi <span class="text-danger">*</span></label>
                        <input type="text" name="invoice_nomor" class="form-control font-monospace @error('invoice_nomor') is-invalid @enderror"
                               value="{{ $nomor }}" maxlength="100" required>
                        <div class="form-text">Saran nomor otomatis, boleh diubah.</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Tanggal Invoice <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_tanggal" class="form-control @error('invoice_tanggal') is-invalid @enderror"
                               value="{{ old('invoice_tanggal', ($p->invoice_tanggal ?? $p->tanggal)->format('Y-m-d')) }}" required>
                        <div class="form-text">Kwitansi memakai tanggal terima ({{ $p->tanggal->translatedFormat('d M Y') }}).</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Penerima / Telah diterima dari <span class="text-danger">*</span></label>
                        <input type="text" name="penerima_nama" class="form-control @error('penerima_nama') is-invalid @enderror"
                               value="{{ old('penerima_nama', $p->penerima_nama) }}" maxlength="255" placeholder="Nama instansi / sekolah / perorangan" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Alamat <span class="text-muted fw-normal">(opsional)</span></label>
                        <textarea name="penerima_alamat" class="form-control" rows="2" maxlength="1000">{{ old('penerima_alamat', $p->penerima_alamat) }}</textarea>
                    </div>
                </div>

                <hr>

                <div class="d-flex align-items-center mb-2">
                    <div class="fw-semibold small">Rincian</div>
                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="btnTambahBaris">
                        <i class="bi bi-plus-lg me-1"></i>Tambah baris
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-1" id="tabelItem">
                        <thead class="table-light small">
                            <tr>
                                <th>Skema / Uraian</th>
                                <th style="width:110px;">Jumlah Asesi</th>
                                <th style="width:160px;">Harga Satuan (Rp)</th>
                                <th class="text-end" style="width:140px;">Subtotal</th>
                                <th style="width:40px;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $i => $item)
                            <tr class="baris-item">
                                <td><input type="text" name="items[{{ $i }}][uraian]" class="form-control form-control-sm in-uraian" list="daftarSkema"
                                           value="{{ $item['uraian'] ?? '' }}" maxlength="255" required></td>
                                <td><input type="text" name="items[{{ $i }}][jumlah]" class="form-control form-control-sm text-end in-jumlah" inputmode="numeric"
                                           value="{{ $item['jumlah'] ?? '' }}" required></td>
                                <td><input type="text" name="items[{{ $i }}][harga_satuan]" class="form-control form-control-sm text-end font-monospace in-harga" inputmode="numeric"
                                           value="{{ isset($item['harga_satuan']) && $item['harga_satuan'] !== '' ? number_format((int) preg_replace('/\D/', '', (string) $item['harga_satuan']), 0, ',', '.') : '' }}" required></td>
                                <td class="text-end font-monospace small out-subtotal">-</td>
                                <td><button type="button" class="btn btn-sm btn-link text-danger p-0 btn-hapus-baris" title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="text-end small fw-semibold">Total asesi</td>
                                <td class="text-end fw-semibold" id="totalAsesi">0</td>
                                <td class="text-end small fw-semibold">Total</td>
                                <td class="text-end fw-bold font-monospace" id="totalRincian">0</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div id="infoSelisih" class="small mb-3"></div>
                <datalist id="daftarSkema">
                    @foreach($skemas as $s)<option value="{{ $s->name }}"></option>@endforeach
                </datalist>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Catatan di invoice <span class="text-muted fw-normal">(opsional)</span></label>
                        <textarea name="invoice_catatan" class="form-control" rows="2" maxlength="1000">{{ old('invoice_catatan', $p->invoice_catatan) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Keterangan "Untuk pembayaran" di kwitansi <span class="text-muted fw-normal">(opsional)</span></label>
                        <textarea name="kwitansi_keterangan" class="form-control" rows="2" maxlength="500"
                                  placeholder="Cth: Biaya uji kompetensi SMK X">{{ old('kwitansi_keterangan', $p->kwitansi_keterangan) }}</textarea>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white text-end">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Data Invoice</button>
            </div>
        </form>
    </div>
</div>

<template id="templateBaris">
    <tr class="baris-item">
        <td><input type="text" data-nama="uraian" class="form-control form-control-sm in-uraian" list="daftarSkema" maxlength="255" required></td>
        <td><input type="text" data-nama="jumlah" class="form-control form-control-sm text-end in-jumlah" inputmode="numeric" value="1" required></td>
        <td><input type="text" data-nama="harga_satuan" class="form-control form-control-sm text-end font-monospace in-harga" inputmode="numeric" required></td>
        <td class="text-end font-monospace small out-subtotal">-</td>
        <td><button type="button" class="btn btn-sm btn-link text-danger p-0 btn-hapus-baris" title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>

@endsection

@push('scripts')
<script>
(function () {
    const target  = {{ Js::from((int) $p->jumlah) }};
    const feeSkema = {{ Js::from($skemas->mapWithKeys(fn ($s) => [$s->name => (int) $s->fee])) }};
    const tbody   = document.querySelector('#tabelItem tbody');
    const angka   = v => parseInt(String(v).replace(/\D/g, ''), 10) || 0;
    const rupiah  = n => n.toLocaleString('id-ID');
    let urut      = tbody.querySelectorAll('tr').length;

    function hitung() {
        let total = 0, asesi = 0;
        tbody.querySelectorAll('tr.baris-item').forEach(tr => {
            const j = angka(tr.querySelector('.in-jumlah').value);
            const h = angka(tr.querySelector('.in-harga').value);
            tr.querySelector('.out-subtotal').textContent = rupiah(j * h);
            total += j * h; asesi += j;
        });
        document.getElementById('totalRincian').textContent = 'Rp ' + rupiah(total);
        document.getElementById('totalAsesi').textContent = rupiah(asesi);

        const info = document.getElementById('infoSelisih');
        const selisih = target - total;
        info.className = 'small mb-3 ' + (selisih === 0 ? 'text-success' : 'text-danger');
        info.textContent = selisih === 0
            ? '✓ Total rincian sama dengan jumlah pendapatan.'
            : 'Total rincian harus sama dengan jumlah pendapatan Rp ' + rupiah(target)
              + (selisih > 0 ? ' (kurang Rp ' + rupiah(selisih) + ').' : ' (lebih Rp ' + rupiah(-selisih) + ').');
        tbody.querySelectorAll('.btn-hapus-baris').forEach(b => b.disabled = tbody.querySelectorAll('tr').length <= 1);
    }

    tbody.addEventListener('input', e => {
        if (e.target.classList.contains('in-harga') || e.target.classList.contains('in-jumlah')) {
            const raw = e.target.value.replace(/\D/g, '');
            e.target.value = raw ? (e.target.classList.contains('in-harga') ? rupiah(parseInt(raw, 10)) : raw) : '';
        }
        hitung();
    });
    // Pilih skema dari daftar → harga satuan terisi tarif skema bila masih kosong.
    tbody.addEventListener('change', e => {
        if (!e.target.classList.contains('in-uraian')) return;
        const harga = e.target.closest('tr').querySelector('.in-harga');
        const fee = feeSkema[e.target.value];
        if (fee !== undefined && !angka(harga.value)) { harga.value = rupiah(fee); hitung(); }
    });
    tbody.addEventListener('click', e => {
        const btn = e.target.closest('.btn-hapus-baris');
        if (btn && tbody.querySelectorAll('tr').length > 1) { btn.closest('tr').remove(); hitung(); }
    });
    document.getElementById('btnTambahBaris').addEventListener('click', () => {
        const tr = document.getElementById('templateBaris').content.firstElementChild.cloneNode(true);
        tr.querySelectorAll('[data-nama]').forEach(el => el.name = `items[${urut}][${el.dataset.nama}]`);
        urut++;
        tbody.appendChild(tr);
        tr.querySelector('.in-uraian').focus();
        hitung();
    });
    hitung();
})();
</script>
@endpush
