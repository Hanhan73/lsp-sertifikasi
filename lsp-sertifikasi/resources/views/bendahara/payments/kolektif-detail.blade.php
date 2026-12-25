@extends('layouts.app')
@section('title', 'Detail Invoice')
@section('page-title', 'Pembayaran Kolektif')

@section('sidebar')
@include('bendahara.partials.sidebar')
@endsection

@section('content')

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show">
    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif
@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-x-circle me-2"></i>{{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('bendahara.payments.kolektif') }}">Kolektif</a></li>
        <li class="breadcrumb-item"><a href="{{ route('bendahara.payments.kolektif.tuk', $tuk) }}">{{ $tuk->name }}</a></li>
        <li class="breadcrumb-item active" id="breadcrumb-nomor">{{ $invoice->invoice_number }}</li>
    </ol>
</nav>

{{-- Stat cards --}}
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">TUK</div>
                <div class="fw-bold">{{ $tuk->name }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">Batch / Asesi</div>
                <div class="fw-bold">{{ count($invoice->batch_ids) }} batch &mdash; {{ $asesmens->count() }} orang</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">Total Tagihan</div>
                <div class="fw-bold fs-5 text-primary">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">Status</div>
                <span class="badge bg-{{ $invoice->status_badge }} fs-6">{{ $invoice->status_label }}</span>
            </div>
        </div>
    </div>
</div>

{{-- ══ SECTION A: Invoice ══════════════════════════════════════════════════ --}}
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <i class="bi bi-file-earmark-text"></i>
            <span class="fw-semibold">Invoice</span>

            {{-- ── Nomor Invoice — inline editable ─────────────────── --}}
            <div class="d-flex align-items-center gap-1" id="nomor-display-wrap">
                <span class="text-muted small" id="nomor-display">#{{ $invoice->invoice_number }}</span>
                <button class="btn btn-link btn-sm p-0 ms-1 text-secondary" id="btn-edit-nomor"
                        title="Edit nomor invoice">
                    <i class="bi bi-pencil" style="font-size:.8rem;"></i>
                </button>
            </div>
            <div class="d-none align-items-center gap-1" id="nomor-edit-wrap">
                <input type="text" id="input-nomor-invoice"
                       class="form-control form-control-sm"
                       style="width:280px;font-size:.82rem;"
                       value="{{ $invoice->invoice_number }}">
                <button class="btn btn-success btn-sm py-0 px-2" id="btn-save-nomor" title="Simpan">
                    <i class="bi bi-check-lg"></i>
                </button>
                <button class="btn btn-outline-secondary btn-sm py-0 px-2" id="btn-cancel-nomor" title="Batal">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('bendahara.payments.kolektif.invoice.pdf', $invoice) }}"
            target="_blank" class="btn btn-sm btn-outline-danger">
                <i class="bi bi-file-pdf"></i> Download PDF
            </a>
            @if($invoice->status === 'draft')
            <form action="{{ route('bendahara.payments.kolektif.invoice.send', $invoice) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary"
                        onclick="return confirm('Kirim invoice ke TUK?')">
                    <i class="bi bi-send"></i> Kirim ke TUK
                </button>
            </form>
            @php $adaAngsuranDibayar = $collectivePayments->contains(fn ($cp) => $cp->proof_path || $cp->status === 'verified'); @endphp
            @if(! $adaAngsuranDibayar)
            <form action="{{ route('bendahara.payments.kolektif.invoice.hapus', $invoice) }}" method="POST" id="formBatalInvoice">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-nomor="{{ $invoice->invoice_number }}"
                        data-batch="{{ implode(', ', $invoice->batch_ids ?? []) }}"
                        data-angsuran="{{ $collectivePayments->count() }}"
                        onclick="return confirm('Batalkan invoice ' + this.dataset.nomor + '?\n\nInvoice dihapus dan batch ' + this.dataset.batch + ' kembali menjadi belum dibuat invoice.' + (this.dataset.angsuran > 0 ? '\n' + this.dataset.angsuran + ' angsuran yang belum dibayar juga ikut dihapus.' : '') + '\n\nTindakan ini tidak bisa dibatalkan.')">
                    <i class="bi bi-x-octagon"></i> Batalkan Invoice
                </button>
            </form>
            @endif
            @endif
            @if($invoice->status === 'sent')
                @php
                    $adaPembayaranBerjalan = $collectivePayments->contains(
                        fn($cp) => $cp->proof_path || $cp->status === 'verified'
                    );
                @endphp
                @if(!$adaPembayaranBerjalan)
                <form action="{{ route('bendahara.payments.kolektif.invoice.unsend', $invoice) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-warning"
                            onclick="return confirm('Tarik kembali invoice ini ke draft? Invoice tidak akan lagi berstatus Terkirim, dan jurnal piutangnya akan dihapus.')">
                        <i class="bi bi-arrow-counterclockwise"></i> Tarik ke Draft
                    </button>
                </form>
                @endif
            @endif
        </div>
    </div>
    <div class="card-body">

        @if(!empty($selisihPeserta))
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle"></i> Jumlah asesi di invoice berbeda dengan peserta batch sekarang</div>
            <ul class="small mb-2">
                @foreach($selisihPeserta as $s)
                <li>{{ $s['skema_name'] }}: di invoice <strong>{{ $s['di_invoice'] }}</strong> orang, peserta sekarang <strong>{{ $s['sekarang'] }}</strong> orang</li>
                @endforeach
            </ul>
            @if($invoice->status === 'draft')
            <form action="{{ route('bendahara.payments.kolektif.invoice.sinkron-peserta', $invoice) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-warning"
                        onclick="return confirm('Sesuaikan jumlah asesi invoice dengan peserta batch sekarang? Harga satuan tidak berubah.')">
                    <i class="bi bi-arrow-repeat"></i> Sesuaikan jumlah peserta
                </button>
            </form>
            @elseif($invoice->status === 'sent' && empty($adaPembayaranBerjalan))
            <div class="small">Klik <strong>Tarik ke Draft</strong> di atas, lalu tekan <strong>Sesuaikan jumlah peserta</strong> dan kirim ulang invoice.</div>
            @else
            <div class="small">Invoice sudah punya angsuran yang diproses, jadi tidak bisa diubah otomatis. Hubungi admin sistem untuk koreksi.</div>
            @endif
        </div>
        @endif

        @if($invoice->status === 'draft' && $kandidatGabung->isNotEmpty())
        <div class="border rounded p-3 mb-3 bg-light">
            <div class="fw-semibold mb-1"><i class="bi bi-intersect"></i> Gabungkan invoice</div>
            <p class="small text-muted mb-2">
                Batch dari invoice draft yang dipilih dipindah ke invoice ini ({{ $invoice->invoice_number }}),
                jumlah asesi dihitung ulang, lalu invoice yang dipilih <strong>dihapus</strong>.
                Hanya invoice draft milik {{ $tuk?->name }} yang belum punya angsuran.
            </p>
            <form action="{{ route('bendahara.payments.kolektif.invoice.gabung', $invoice) }}" method="POST"
                  class="d-flex gap-2 flex-wrap align-items-center"
                  onsubmit="const s = this.querySelector('select'); return confirm('Gabungkan ' + s.options[s.selectedIndex].text + ' ke invoice ini? Invoice tersebut akan dihapus.')">
                @csrf
                <select name="gabung_id" class="form-select form-select-sm w-auto" required>
                    @foreach($kandidatGabung as $k)
                    <option value="{{ $k->id }}" @disabled($k->collective_payments_count > 0)>
                        {{ $k->invoice_number }} · {{ implode(', ', $k->batch_ids ?? []) }} · Rp {{ number_format($k->total_amount, 0, ',', '.') }}{{ $k->collective_payments_count > 0 ? ' (ada angsuran)' : '' }}
                    </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-intersect"></i> Gabungkan ke invoice ini
                </button>
            </form>
        </div>
        @endif

        @if($invoice->status !== 'draft')
        {{-- View only --}}
        <div class="row mb-3">
            <div class="col-md-6">
                <small class="text-muted">Kepada:</small>
                <div class="fw-bold">{{ $invoice->recipient_name }}</div>
                <small class="text-muted">{{ $invoice->recipient_address }}</small>
            </div>
            <div class="col-md-6">
                <small class="text-muted">Tanggal:</small>
                <div>{{ $invoice->issued_at->translatedFormat('d F Y') }}</div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>No</th><th>Nama Skema</th>
                        <th class="text-center">Jumlah Asesi</th>
                        <th class="text-end">Harga Satuan</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->items as $i => $item)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $item['skema_name'] }}</td>
                        <td class="text-center">{{ $item['jumlah'] }} orang</td>
                        <td class="text-end">Rp {{ number_format($item['harga_satuan'], 0, ',', '.') }}</td>
                        <td class="text-end fw-semibold">Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="table-light">
                        <td colspan="4" class="text-end fw-bold">Total</td>
                        <td class="text-end fw-bold text-primary">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @else
        {{-- Form edit draft --}}
        <form action="{{ route('bendahara.payments.kolektif.invoice.update', $invoice) }}" method="POST">
            @csrf @method('PUT')
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Kepada <span class="text-danger">*</span></label>
                    <input type="text" name="recipient_name" class="form-control"
                           value="{{ old('recipient_name', $invoice->recipient_name) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Alamat</label>
                    <textarea name="recipient_address" class="form-control" rows="2">{{ old('recipient_address', $invoice->recipient_address) }}</textarea>
                </div>
            </div>
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>No</th><th>Nama Skema</th>
                            <th class="text-center">Jumlah Asesi</th>
                            <th>Harga Satuan (Rp)</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($skemaGroups as $i => $item)
                        <tr>
                            <td class="text-center">{{ $i + 1 }}</td>
                            <td>
                                <input type="hidden" name="items[{{ $i }}][skema_id]"   value="{{ $item['skema_id'] }}">
                                <input type="hidden" name="items[{{ $i }}][skema_name]" value="{{ $item['skema_name'] }}">
                                <input type="hidden" name="items[{{ $i }}][jumlah]"     value="{{ $item['jumlah'] }}">
                                <strong>{{ $item['skema_name'] }}</strong>
                            </td>
                            <td class="text-center">{{ $item['jumlah'] }} orang</td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" name="items[{{ $i }}][harga_satuan]"
                                           class="form-control harga-satuan"
                                           data-jumlah="{{ $item['jumlah'] }}" data-index="{{ $i }}"
                                           value="{{ old('items.'.$i.'.harga_satuan', $item['harga_satuan']) }}"
                                           min="0" step="1" required>
                                </div>
                            </td>
                            <td class="text-end">
                                <strong id="subtotal-{{ $i }}">
                                    Rp {{ number_format($item['subtotal'] ?? 0, 0, ',', '.') }}
                                </strong>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="4" class="text-end fw-bold">Total</td>
                            <td class="text-end fw-bold text-primary" id="grandTotal">
                                Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Catatan</label>
                <textarea name="notes" class="form-control" rows="2">{{ old('notes', $invoice->notes) }}</textarea>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">
                    Keterangan Kwitansi
                    <small class="text-muted fw-normal">(opsional)</small>
                </label>
                <textarea name="notes_kwitansi" class="form-control" rows="2"
                        placeholder="Misal: Biaya Asesmen Kompetensi Keahlian Manajemen Perkantoran SMK..."
                        >{{ old('notes_kwitansi', $invoice->notes_kwitansi) }}</textarea>
                <div class="form-text">
                    Teks ini tampil di bagian <strong>"Untuk pembayaran"</strong> sebelum rincian skema otomatis.
                    Kosongkan jika tidak perlu — rincian skema tetap tampil otomatis.
                </div>
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-save"></i> Simpan Perubahan
            </button>
        </form>
        @endif

    </div>
</div>

{{-- ══ SECTION B: Angsuran ════════════════════════════════════════════════ --}}
@php
    $totalLunas  = $collectivePayments->where('status','verified')->sum('amount');
    $sisaTagihan = $invoice->total_amount - $totalLunas;
    $jumlahAng   = $collectivePayments->count();
    $pct         = $invoice->total_amount > 0 ? min(100, round($totalLunas / $invoice->total_amount * 100)) : 0;
@endphp
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0"><i class="bi bi-list-check"></i> Riwayat Angsuran</h6>
        <small class="text-muted">
            Terbayar: <strong class="text-success">Rp {{ number_format($totalLunas, 0, ',', '.') }}</strong>
            &nbsp;|&nbsp;
            Sisa: <strong class="{{ $sisaTagihan > 0 ? 'text-danger' : 'text-success' }}">
                Rp {{ number_format($sisaTagihan, 0, ',', '.') }}
            </strong>
        </small>
    </div>
 
    <div class="px-3 pt-3">
        <div class="progress" style="height:8px;">
            <div class="progress-bar bg-success" style="width:{{ $pct }}%"></div>
        </div>
        <div class="text-end small text-muted mt-1">{{ $pct }}% lunas</div>
    </div>
 
    <div class="card-body">
        @if($collectivePayments->isEmpty())
        <p class="text-muted text-center py-3 mb-0">
            Belum ada pembayaran dari TUK.
        </p>
        @else
        <div class="table-responsive">
            <table class="table align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Angsuran</th>
                        <th class="text-end">Nominal</th>
                        <th>Tgl Transfer</th>
                        <th>Bukti Bayar</th>
                        <th class="text-center">Status</th>
                        <th>Verifikasi</th>
                        <th>Kwitansi</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($collectivePayments as $cp)
                    <tr>
                        <td><span class="badge bg-secondary">ke-{{ $cp->installment_number }}</span></td>
                        <td class="text-end fw-bold">Rp {{ number_format($cp->amount, 0, ',', '.') }}</td>
                        <td>{{ $cp->due_date ? $cp->due_date->translatedFormat('d M Y') : '-' }}</td>
                        <td style="min-width:160px;">
                            @if($cp->proof_path)
                            @php
                                $ext     = strtolower(pathinfo($cp->proof_path, PATHINFO_EXTENSION));
                                $isImage = in_array($ext, ['jpg','jpeg','png']);
                                $fileUrl = route('bendahara.payments.kolektif.angsuran.bukti', $cp);
                            @endphp

                            @if($isImage)
                            <div class="border rounded-3 overflow-hidden" style="max-width:160px;">
                                <div style="cursor:zoom-in;"
                                    onclick="bukaZoomBukti('{{ $fileUrl }}', 'Bukti Angsuran ke-{{ $cp->installment_number }}', '{{ $fileUrl }}?download=1')">
                                    <img src="{{ $fileUrl }}"
                                        class="w-100"
                                        style="max-height:100px;object-fit:cover;transition:opacity .2s;"
                                        onmouseover="this.style.opacity='.85'"
                                        onmouseout="this.style.opacity='1'"
                                        alt="Bukti ke-{{ $cp->installment_number }}">
                                </div>
                                <div class="px-2 py-1 bg-light d-flex align-items-center justify-content-between"
                                    style="font-size:.72rem;">
                                    <span class="text-muted">{{ $cp->proof_uploaded_at?->translatedFormat('d M Y H:i') }}</span>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-outline-secondary py-0 px-1"
                                                style="font-size:.68rem;"
                                                onclick="bukaZoomBukti('{{ $fileUrl }}', 'Bukti Angsuran ke-{{ $cp->installment_number }}', '{{ $fileUrl }}?download=1')"
                                                title="Zoom">
                                            <i class="bi bi-zoom-in"></i>
                                        </button>
                                        <a href="{{ $fileUrl }}?download=1"
                                        class="btn btn-outline-primary py-0 px-1"
                                        style="font-size:.68rem;" title="Download">
                                            <i class="bi bi-download"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            @else
                            <div class="d-flex align-items-center gap-2 p-2 border rounded-3"
                                style="background:#fff5f5;max-width:160px;">
                                <i class="bi bi-file-earmark-pdf text-danger fs-4 flex-shrink-0"></i>
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="small fw-semibold text-truncate">Bukti PDF</div>
                                    <small class="text-muted">ke-{{ $cp->installment_number }}</small>
                                </div>
                                <div class="d-flex flex-column gap-1">
                                    <a href="{{ $fileUrl }}" target="_blank"
                                    class="btn btn-outline-secondary py-0 px-1"
                                    style="font-size:.7rem;" title="Lihat">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="{{ $fileUrl }}?download=1"
                                    class="btn btn-outline-primary py-0 px-1"
                                    style="font-size:.7rem;" title="Download">
                                        <i class="bi bi-download"></i>
                                    </a>
                                </div>
                            </div>
                            @endif

                            @else
                            <span class="text-muted small">Belum ada bukti</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span class="badge bg-{{ $cp->status_badge }}">{{ $cp->status_label }}</span>
                            @if($cp->status === 'rejected' && $cp->rejection_notes)
                            <div class="small text-danger mt-1">{{ $cp->rejection_notes }}</div>
                            @endif
                        </td>
                        <td>
                            @if($cp->status === 'verified')
                            <small class="text-muted">
                                {{ $cp->verifier?->name }}<br>
                                {{ $cp->verified_at?->translatedFormat('d M Y') }}
                            </small>
                            @else -
                            @endif
                        </td>
                        <td>
                            @if($cp->status === 'verified')
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                        data-bs-toggle="dropdown">
                                    <i class="bi bi-file-earmark-text"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item" target="_blank"
                                           href="{{ route('bendahara.payments.kolektif.invoice.kwitansi', [$invoice, 'payment_id' => $cp->id, 'versi' => 'kosong']) }}">
                                            Kosong (tanpa TTD)
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" target="_blank"
                                           href="{{ route('bendahara.payments.kolektif.invoice.kwitansi', [$invoice, 'payment_id' => $cp->id, 'versi' => 'berisi']) }}">
                                            Berisi (TTD + Stempel)
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            @else - @endif
                        </td>
                        <td class="text-center">
                            @if($cp->status === 'pending' && $cp->proof_path)
                            <div class="d-flex gap-1 justify-content-center">
                                <form action="{{ route('bendahara.payments.kolektif.angsuran.verify', $cp) }}"
                                      method="POST">
                                    @csrf
                                    <input type="hidden" name="action" value="verify">
                                    <button type="submit" class="btn btn-sm btn-success"
                                            onclick="return confirm('Verifikasi angsuran ini?')">
                                        <i class="bi bi-check-lg"></i> Acc
                                    </button>
                                </form>
                                <button class="btn btn-sm btn-outline-danger"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalReject{{ $cp->id }}">
                                    <i class="bi bi-x-lg"></i> Tolak
                                </button>
                            </div>
 
                            <div class="modal fade" id="modalReject{{ $cp->id }}" tabindex="-1">
                                <div class="modal-dialog">
                                    <form action="{{ route('bendahara.payments.kolektif.angsuran.verify', $cp) }}"
                                          method="POST" class="modal-content">
                                        @csrf
                                        <input type="hidden" name="action" value="reject">
                                        <div class="modal-header">
                                            <h6 class="modal-title">Tolak Angsuran ke-{{ $cp->installment_number }}</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <label class="form-label">Alasan <span class="text-danger">*</span></label>
                                            <textarea name="notes" class="form-control" rows="3" required></textarea>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-danger">Tolak</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
 
                            @elseif($cp->status === 'pending' && !$cp->proof_path)
                            <small class="text-muted">Menunggu bukti</small>
                            @else -
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if($jumlahAng < 3 && $sisaTagihan > 0)
        <div class="mt-3">
            <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalAngsuran">
                <i class="bi bi-plus-circle me-1"></i>Tambah Angsuran ke-{{ $jumlahAng + 1 }}
            </button>
        </div>
        @endif
    </div>
</div>

{{-- ══ SECTION C: Daftar Asesi ════════════════════════════════════════════ --}}
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="bi bi-people"></i> Asesi dalam Invoice ini</h6>
        <span class="badge bg-secondary">{{ $asesmens->count() }} orang dari {{ count($invoice->batch_ids) }} batch</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr><th>No</th><th>Nama</th><th>Skema</th><th>Lembaga</th><th class="text-center">Status</th></tr>
                </thead>
                <tbody>
                    @foreach($asesmens as $i => $a)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $a->full_name }}</td>
                        <td><small>{{ $a->skema->name ?? '-' }}</small></td>
                        <td><small>{{ $a->institution ?? '-' }}</small></td>
                        <td class="text-center">
                            <span class="badge bg-{{ $a->status_badge }}">{{ $a->status_label }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal tambah angsuran --}}
@if($jumlahAng < 3 && $sisaTagihan > 0)
<div class="modal fade" id="modalAngsuran" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('bendahara.payments.kolektif.angsuran.store', $invoice) }}"
              method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title">Tambah Angsuran ke-{{ $jumlahAng + 1 }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small py-2">
                    Sisa: <strong>Rp {{ number_format($sisaTagihan, 0, ',', '.') }}</strong>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nominal <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="number" name="amount" class="form-control"
                            max="{{ $sisaTagihan }}" min="0" step="1"
                            value="{{ $sisaTagihan }}" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Jatuh Tempo</label>
                    <input type="date" name="due_date" class="form-control" min="{{ date('Y-m-d') }}">
                </div>
                <div class="mb-3">
                    <label class="form-label">Catatan</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Modal Zoom Bukti --}}
<div class="modal fade" id="modalZoomBukti" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 bg-transparent shadow-none">
            <div class="modal-header border-0 pb-1 px-0">
                <span class="text-white fw-semibold" id="zoomBuktiLabel" style="font-size:.9rem;"></span>
                <button type="button" class="btn-close btn-close-white ms-auto"
                        data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 text-center">
                <img id="zoomBuktiImg" src="" alt="Bukti Bayar"
                     class="img-fluid rounded-3 shadow"
                     style="max-height:85vh;object-fit:contain;">
            </div>
            <div class="modal-footer border-0 justify-content-center pt-2">
                <a id="zoomBuktiDownload" href="#"
                   class="btn btn-sm btn-outline-light">
                    <i class="bi bi-download me-1"></i> Unduh
                </a>
                <button type="button" class="btn btn-sm btn-secondary"
                        data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
#modalZoomBukti .modal-dialog { max-width:90vw; }
#modalZoomBukti { background:rgba(0,0,0,.85); }
</style>

@endsection

@push('scripts')
<script>
// ── Hitung subtotal invoice (form edit) ──────────────────────────────────
document.querySelectorAll('.harga-satuan').forEach(input => input.addEventListener('input', recalc));
function recalc() {
    let grand = 0;
    document.querySelectorAll('.harga-satuan').forEach(input => {
        const idx    = input.dataset.index;
        const jumlah = parseInt(input.dataset.jumlah) || 0;
        const harga  = parseInt(input.value) || 0;
        const sub    = jumlah * harga;
        grand += sub;
        const el = document.getElementById('subtotal-' + idx);
        if (el) el.textContent = 'Rp ' + sub.toLocaleString('id-ID');
    });
    const gt = document.getElementById('grandTotal');
    if (gt) gt.textContent = 'Rp ' + grand.toLocaleString('id-ID');
}
recalc();

// ── Zoom bukti bayar ─────────────────────────────────────────────────────
function bukaZoomBukti(src, label, downloadUrl) {
    document.getElementById('zoomBuktiImg').src            = src;
    document.getElementById('zoomBuktiLabel').textContent  = label;
    document.getElementById('zoomBuktiDownload').href      = downloadUrl;
    bootstrap.Modal.getOrCreateInstance(
        document.getElementById('modalZoomBukti')
    ).show();
}

// ── Inline edit nomor invoice ─────────────────────────────────────────────
const displayWrap  = document.getElementById('nomor-display-wrap');
const editWrap     = document.getElementById('nomor-edit-wrap');
const nomorDisplay = document.getElementById('nomor-display');
const nomorInput   = document.getElementById('input-nomor-invoice');
const breadcrumb   = document.getElementById('breadcrumb-nomor');

document.getElementById('btn-edit-nomor').addEventListener('click', function () {
    displayWrap.classList.add('d-none');
    editWrap.classList.remove('d-none');
    editWrap.classList.add('d-flex');
    nomorInput.focus();
    nomorInput.select();
});

document.getElementById('btn-cancel-nomor').addEventListener('click', cancelEdit);

function cancelEdit() {
    editWrap.classList.add('d-none');
    editWrap.classList.remove('d-flex');
    displayWrap.classList.remove('d-none');
    nomorInput.value = nomorDisplay.textContent.replace(/^#/, '');
}

document.getElementById('btn-save-nomor').addEventListener('click', saveNomor);
nomorInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') saveNomor();
    if (e.key === 'Escape') cancelEdit();
});

function saveNomor() {
    const newNomor = nomorInput.value.trim();
    if (!newNomor) {
        nomorInput.classList.add('is-invalid');
        return;
    }
    nomorInput.classList.remove('is-invalid');

    const btn = document.getElementById('btn-save-nomor');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    fetch('{{ route("bendahara.payments.kolektif.invoice.update-nomor", $invoice) }}', {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
        },
        body: JSON.stringify({ invoice_number: newNomor }),
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            nomorDisplay.textContent = '#' + data.invoice_number;
            if (breadcrumb) breadcrumb.textContent = data.invoice_number;
            cancelEdit();
            // Toast sukses
            showToast('Nomor invoice berhasil diperbarui.', 'success');
        } else {
            showToast(data.message ?? 'Gagal menyimpan nomor.', 'danger');
        }
    })
    .catch(() => showToast('Terjadi kesalahan jaringan.', 'danger'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-lg"></i>';
    });
}

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `toast align-items-center text-bg-${type} border-0 show`;
    t.style.cssText = 'position:fixed;bottom:1.5rem;end:1.5rem;right:1.5rem;z-index:9999;min-width:250px;';
    t.innerHTML = `<div class="d-flex"><div class="toast-body">${msg}</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="this.closest('.toast').remove()"></button></div>`;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3500);
}
</script>
@endpush