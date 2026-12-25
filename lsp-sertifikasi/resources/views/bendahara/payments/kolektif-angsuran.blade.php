@extends('layouts.app')
@section('title', 'Angsuran & Kwitansi ' . $invoice->invoice_number)
@section('page-title', 'Angsuran & Kwitansi Kolektif')

@section('sidebar')
@include('bendahara.partials.sidebar')
@endsection

@section('content')

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('bendahara.dokumen.index', ['tab' => 'kolektif']) }}">Invoice & Kwitansi</a></li>
        <li class="breadcrumb-item active">{{ $invoice->invoice_number }}</li>
    </ol>
</nav>

<div class="card shadow-sm mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="text-muted small">Invoice</div>
            <div class="fw-bold">{{ $invoice->invoice_number }}</div>
            <div class="small text-muted">{{ $tuk?->name ?? $invoice->recipient_name }} &middot; {{ implode(', ', $invoice->batch_ids ?? []) }}</div>
        </div>
        <div class="text-end">
            <div class="text-muted small">Total Tagihan</div>
            <div class="fw-bold fs-5 text-primary">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</div>
            <span class="badge bg-{{ $invoice->status_badge }}">{{ $invoice->status_label }}</span>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('bendahara.payments.kolektif.invoice.pdf', $invoice) }}" target="_blank" class="btn btn-sm btn-outline-danger">
                <i class="bi bi-file-pdf"></i> Unduh Invoice
            </a>
            <a href="{{ route('bendahara.payments.kolektif.detail', $invoice) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-pencil-square"></i> Kelola Invoice
            </a>
        </div>
    </div>
</div>
{{-- ══ Angsuran ══ --}}
@php
    $totalLunas  = $collectivePayments->where('status','verified')->sum('amount');
    $sisaTagihan = $invoice->total_amount - $totalLunas;
    $jumlahAng   = $collectivePayments->count();
    $nomorAkhir  = (int) $collectivePayments->max('installment_number');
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
                                    <input type="hidden" name="bukti" value="{{ \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp) }}">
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
                                    <input type="hidden" name="bukti" value="{{ \App\Http\Controllers\Bendahara\BendaharaController::tandaBukti($cp) }}">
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
 
                            @elseif($cp->status === 'rejected' || ($cp->status === 'pending' && !$cp->proof_path))
                            <small class="text-muted d-block mb-1">{{ $cp->status === 'rejected' ? 'Bukti ditolak' : 'Menunggu bukti' }}</small>
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalBukti{{ $cp->id }}">
                                <i class="bi bi-upload"></i> Unggah Bukti
                            </button>

                            <div class="modal fade text-start" id="modalBukti{{ $cp->id }}" tabindex="-1">
                                <div class="modal-dialog">
                                    <form action="{{ route('bendahara.payments.kolektif.angsuran.upload-bukti', $cp) }}"
                                          method="POST" enctype="multipart/form-data" class="modal-content">
                                        @csrf
                                        <div class="modal-header">
                                            <h6 class="modal-title">Unggah Bukti Angsuran ke-{{ $cp->installment_number }}</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="alert alert-info small py-2">
                                                Nominal: <strong>Rp {{ number_format($cp->amount, 0, ',', '.') }}</strong>.
                                                Setelah diunggah, periksa buktinya lalu tekan <strong>Acc</strong> untuk menerbitkan kwitansi.
                                            </div>
                                            <label class="form-label">Bukti transfer dari TUK <span class="text-danger">*</span></label>
                                            <input type="file" name="proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>
                                            <div class="form-text">JPG, PNG, atau PDF. Maksimal 5MB.</div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-primary"><i class="bi bi-upload"></i> Unggah</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            @else -
                            @endif

                            @if((int) $cp->installment_number === $nomorAkhir)
                            <form action="{{ route('bendahara.payments.kolektif.angsuran.hapus', $cp) }}" method="POST" class="mt-1">
                                @csrf @method('DELETE')
                                <input type="hidden" name="alasan" value="">
                                <button type="submit" class="btn btn-sm btn-link text-danger p-0"
                                        data-ke="{{ $cp->installment_number }}"
                                        data-nominal="{{ number_format($cp->amount, 0, ',', '.') }}"
                                        data-verified="{{ $cp->status === 'verified' ? 1 : 0 }}"
                                        onclick="return hapusAngsuran(this)">
                                    <i class="bi bi-trash"></i> Hapus
                                </button>
                            </form>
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

{{-- Modal tambah angsuran --}}
@if($jumlahAng < 3 && $sisaTagihan > 0)
<div class="modal fade" id="modalAngsuran" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('bendahara.payments.kolektif.angsuran.store', $invoice) }}"
              method="POST" enctype="multipart/form-data" class="modal-content">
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
                <div class="mb-1">
                    <label class="form-label">Bukti transfer dari TUK <small class="text-muted">(isi kalau TUK sudah membayar)</small></label>
                    <input type="file" name="proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                    <div class="form-text">Tanpa bukti, angsuran hanya tercatat sebagai tagihan dan tidak bisa di-Acc atau dibuatkan kwitansi.</div>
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
// ── Hapus angsuran (terverifikasi wajib alasan) ─────────────────────────
function hapusAngsuran(btn) {
    const d = btn.dataset;
    let pesan = 'Hapus angsuran ke-' + d.ke + ' (Rp ' + d.nominal + ')?';
    if (d.verified === '1') {
        const alasan = prompt(pesan + '

Angsuran ini SUDAH TERVERIFIKASI: jurnal pelunasannya ikut dihapus dan kwitansinya tidak berlaku lagi. File bukti tetap disimpan.

Tulis alasan penghapusan:');
        if (alasan === null || alasan.trim() === '') return false;
        btn.form.querySelector('input[name=alasan]').value = alasan.trim();
        return true;
    }
    return confirm(pesan + '

Tindakan ini tidak bisa dibatalkan.');
}

// ── Zoom bukti bayar ─────────────────────────────────────────────────────
function bukaZoomBukti(src, label, downloadUrl) {
    document.getElementById('zoomBuktiImg').src            = src;
    document.getElementById('zoomBuktiLabel').textContent  = label;
    document.getElementById('zoomBuktiDownload').href      = downloadUrl;
    bootstrap.Modal.getOrCreateInstance(
        document.getElementById('modalZoomBukti')
    ).show();
}
</script>
@endpush
