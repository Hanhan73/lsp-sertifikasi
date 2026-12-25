@extends('layouts.app')

@section('title', 'Detail Batch Kolektif')
@section('page-title', 'Detail Batch - ' . $batchId)

@section('sidebar')
@include('tuk.partials.tuk-sidebar')
@endsection

@section('content')
<div class="row">

    {{-- ── Kolom Kiri ──────────────────────────────────────────────────────── --}}
    <div class="col-lg-8">

        {{-- Info Batch --}}
        <div class="card mb-3">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-collection"></i> Informasi Batch</h5>
                <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#changeSkemaModal">
                    <i class="bi bi-arrow-left-right"></i> Ganti Skema
                </button>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td width="160"><strong>Batch ID</strong></td>
                                <td>: <code class="small">{{ $batchId }}</code></td>
                            </tr>
                            <tr>
                                <td><strong>Jumlah Peserta</strong></td>
                                <td>: {{ $asesmens->count() }} orang</td>
                            </tr>
                            <tr>
                                <td><strong>Skema</strong></td>
                                <td>: <span id="current-skema-name">{{ $firstAsesmen->skema->name ?? '-' }}</span></td>
                            </tr>
                            <tr>
                                <td><strong>Tanggal Daftar</strong></td>
                                <td>: {{ $firstAsesmen->created_at->translatedFormat('d F Y H:i') }}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr>
                                <td width="160"><strong>Status Pembayaran</strong></td>
                                <td>:
                                    @if(in_array($paymentStatus, ['paid', 'fully_paid']))
                                        <span class="badge bg-success">
                                            <i class="bi bi-check-circle"></i> Lunas
                                        </span>
                                    @elseif($paymentStatus === 'pending')
                                        <span class="badge bg-warning text-dark">
                                            <i class="bi bi-hourglass-split"></i> Pending
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">
                                            <i class="bi bi-bank"></i> Belum Bayar
                                        </span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Total Biaya</strong></td>
                                <td>:
                                    @if($totalAmount > 0)
                                        <strong class="text-success">Rp {{ number_format($totalAmount, 0, ',', '.') }}</strong>
                                    @else
                                        <span class="text-muted"><em>Menunggu Admin LSP</em></span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Pelatihan</strong></td>
                                <td>:
                                    @if($firstAsesmen->training_flag)
                                        <span class="badge bg-warning text-dark">
                                            <i class="bi bi-mortarboard-fill"></i> Ya
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">Tidak</span>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Riwayat Pembayaran (hanya tampil jika ada) --}}
        @if($payments->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-receipt"></i> Riwayat Pembayaran</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>Jumlah</th>
                                <th>Metode</th>
                                <th>Status</th>
                                <th>Transaction ID</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($payments as $payment)
                            <tr>
                                <td class="ps-3">
                                    {{ $payment->verified_at ? $payment->verified_at->translatedFormat('d M Y H:i') : '-' }}
                                </td>
                                <td>
                                    <strong>Rp {{ number_format($payment->amount, 0, ',', '.') }}</strong>
                                </td>
                                <td>{{ ucfirst($payment->method ?? '-') }}</td>
                                <td>
                                    <span class="badge bg-{{ $payment->status_badge }}">
                                        {{ $payment->status_label }}
                                    </span>
                                </td>
                                <td>
                                    <small class="text-muted">{{ $payment->transaction_id ?? '-' }}</small>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        {{-- Daftar Peserta --}}
        <div class="card mb-3">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="bi bi-people"></i> Daftar Peserta ({{ $asesmens->count() }})</h6>
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahPeserta">
                    <i class="bi bi-person-plus"></i> Tambah Peserta
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">No</th>
                                <th>Nama</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($asesmens as $index => $asesmen)
                            <tr>
                                <td class="ps-3">{{ $index + 1 }}</td>
                                <td>
                                    <strong>{{ $asesmen->full_name ?? $asesmen->user->name }}</strong>
                                </td>
                                <td>
                                    <small class="text-muted">{{ $asesmen->email ?? $asesmen->user->email }}</small>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $asesmen->status_badge }}">
                                        {{ $asesmen->status_label }}
                                    </span>
                                </td>
                                <td class="d-flex gap-1">
                                    <a href="{{ route('tuk.asesi.show', $asesmen) }}"
                                        class="btn btn-sm btn-outline-primary" title="Lihat Detail">
                                        <i class="bi bi-eye"></i>
                                    </a>

                                    @if(in_array($asesmen->status, ['registered', 'data_completed', 'pra_asesmen_started']))
                                    <form method="POST"
                                        action="{{ route('tuk.batch.remove-participant', [$batchId, $asesmen]) }}"
                                        onsubmit="return confirm('Hapus {{ $asesmen->full_name ?? $asesmen->user->name }} dari batch ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus dari Batch">
                                            <i class="bi bi-person-x"></i>
                                        </button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    {{-- ── Kolom Kanan ─────────────────────────────────────────────────────── --}}
    <div class="col-lg-4">

        {{-- Actions --}}
        <div class="card sticky-top mb-3" style="top: 20px;">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-lightning"></i> Aksi</h5>
            </div>
            <div class="card-body d-grid gap-2">

                {{-- Info pembayaran manual --}}
                @if(!in_array($paymentStatus, ['paid', 'fully_paid']))
                <div class="alert alert-info py-2 mb-1">
                    <small>
                        <i class="bi bi-info-circle"></i>
                        Pembayaran dilakukan secara manual (TF/QRIS).
                        Hubungi Admin LSP untuk informasi rekening / kode QRIS.
                    </small>
                </div>
                <a href="{{ route('tuk.collective.payment.index', $batchId) }}"
                   class="btn btn-outline-info">
                    <i class="bi bi-bank"></i> Info Pembayaran
                </a>
                @else
                <div class="alert alert-success py-2 mb-1">
                    <small>
                        <i class="bi bi-check-circle"></i>
                        Semua pembayaran sudah terverifikasi.
                    </small>
                </div>
                @endif

                {{-- Download invoice jika sudah ada pembayaran terverifikasi --}}
                @if($hasVerifiedPayment)
                <a href="{{ route('tuk.collective.payment.invoice', $batchId) }}"
                   class="btn btn-success">
                    <i class="bi bi-file-earmark-pdf"></i> Download Invoice
                </a>
                @endif

                <a href="{{ route('tuk.asesi') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Kembali ke Daftar
                </a>
            </div>
        </div>

        {{-- Statistik Status --}}
        <div class="card">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="bi bi-bar-chart"></i> Statistik Peserta</h6>
            </div>
            <div class="card-body">
                @php
                    $statusLabels = [
                        'registered'               => ['label' => 'Terdaftar',            'badge' => 'secondary'],
                        'data_completed'            => ['label' => 'Data Lengkap',         'badge' => 'info'],
                        'verified'                  => ['label' => 'Terverifikasi',         'badge' => 'primary'],
                        'paid'                      => ['label' => 'Sudah Bayar',          'badge' => 'success'],
                        'scheduled'                 => ['label' => 'Terjadwal',            'badge' => 'warning'],
                        'pre_assessment_completed'  => ['label' => 'Pra-Asesmen Selesai', 'badge' => 'info'],
                        'assessed'                  => ['label' => 'Sudah Diases',         'badge' => 'primary'],
                        'certified'                 => ['label' => 'Tersertifikasi',        'badge' => 'success'],
                    ];
                    $statusCounts = $asesmens->groupBy('status')->map->count();
                @endphp

                @forelse($statusCounts as $status => $count)
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge bg-{{ $statusLabels[$status]['badge'] ?? 'secondary' }}">
                        {{ $statusLabels[$status]['label'] ?? $status }}
                    </span>
                    <span class="fw-semibold">{{ $count }} orang</span>
                </div>
                @empty
                <p class="text-muted small mb-0">Belum ada data.</p>
                @endforelse
            </div>
        </div>

    </div>
</div>

{{-- Modal Ganti Skema --}}
<div class="modal fade" id="changeSkemaModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-arrow-left-right"></i> Ganti Skema Batch
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">SKEMA SAAT INI</label>
                    <div class="form-control bg-light">{{ $firstAsesmen->skema->name ?? '-' }}</div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Skema Baru <span class="text-danger">*</span></label>
                    <select id="skema-select" class="form-select">
                        @foreach($skemas->filter(fn ($s) => $s->is_active || $s->id === $firstAsesmen->skema_id) as $skema)
                        <option value="{{ $skema->id }}" @selected($skema->id === $firstAsesmen->skema_id) @disabled(! $skema->is_active)>
                            {{ $skema->name }}{{ $skema->is_active ? '' : ' (tidak berlaku)' }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div class="alert alert-warning mt-3 mb-0 py-2">
                    <small>
                        <i class="bi bi-exclamation-triangle"></i>
                        Semua <strong>{{ $asesmens->count() }} peserta</strong> dalam batch ini akan pindah skema.
                        Hanya bisa dilakukan jika belum ada yang dijadwalkan/diases.
                    </small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="change-skema-confirm-btn">
                    <i class="bi bi-check-circle"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah Peserta Manual --}}
<div class="modal fade" id="modalTambahPeserta" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-person-plus"></i> Tambah Peserta ke Batch
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('tuk.batch.add-participant', $batchId) }}">
                @csrf
                <div class="modal-body">
                    @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    <div class="alert alert-info small">
                        <i class="bi bi-info-circle"></i>
                        Peserta akan ditambahkan ke batch <strong>{{ $batchId }}</strong>
                        dengan skema <strong>{{ $firstAsesmen->skema->name ?? '-' }}</strong>.
                        Password default: <code>password123</code>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                            value="{{ old('name') }}" placeholder="Nama sesuai KTP" required>
                        @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                            value="{{ old('email') }}" placeholder="email@contoh.com" required>
                        @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-person-check"></i> Tambah Peserta
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Buka modal otomatis jika ada error validasi --}}
@if($errors->any())
<script>
    document.addEventListener('DOMContentLoaded', function () {
        new bootstrap.Modal(document.getElementById('modalTambahPeserta')).show();
    });
</script>
@endif

@push('scripts')
<script>
$(document).ready(function () {
    const changeSkemaUrl = '{{ route("tuk.batch.change-skema", $batchId) }}';

    $('#change-skema-confirm-btn').on('click', function () {
        const skemaId = $('#skema-select').val();
        const $btn = $(this).prop('disabled', true)
            .html('<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...');

        $.ajax({
            url: changeSkemaUrl,
            method: 'PATCH',
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
                skema_id: skemaId,
            },
            success: function (res) {
                if (res.success) {
                    $('#current-skema-name').text(res.skema_name);
                    $('#changeSkemaModal').modal('hide');
                    Swal.fire({
                        icon: 'success', title: 'Berhasil!',
                        text: 'Skema diubah ke: ' + res.skema_name,
                        timer: 1800, showConfirmButton: false,
                    }).then(() => window.location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: res.message });
                    $btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Simpan');
                }
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: 'Error', text: xhr.responseJSON?.message ?? 'Terjadi kesalahan.' });
                $btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Simpan');
            },
        });
    });
});
</script>
@endpush
@endsection