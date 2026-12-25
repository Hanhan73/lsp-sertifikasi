@extends('layouts.app')

@section('title', 'Invoice & Kwitansi')
@section('page-title', 'Invoice & Kwitansi')

@section('sidebar')
@include('bendahara.partials.sidebar')
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $tgl = fn ($d) => $d ? \Carbon\Carbon::parse($d)->translatedFormat('d M Y') : '-';
    // Judul kolom yang bisa diklik untuk mengurutkan (klik lagi = balik arah).
    $urut = function (string $key, string $label, string $class = '') use ($sort, $arah) {
        $aktif = $sort === $key;
        $url = request()->fullUrlWithQuery(['sort' => $key, 'arah' => $aktif && $arah === 'asc' ? 'desc' : 'asc', 'page' => null]);
        $ikon = $aktif ? ($arah === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-chevron-expand text-muted';
        return '<th class="' . e($class) . ' text-nowrap"><a href="' . e($url) . '" class="text-reset text-decoration-none">'
            . e($label) . ' <i class="bi ' . $ikon . ' small"></i></a></th>';
    };
@endphp

@section('content')

<ul class="nav nav-tabs mb-3">
    @foreach($tabs as $key => $label)
    <li class="nav-item">
        <a class="nav-link {{ $tab === $key ? 'active' : '' }}"
           href="{{ route('bendahara.dokumen.index', ['tab' => $key]) }}">
            {{ $label }} <span class="badge bg-light text-dark border ms-1">{{ $jumlah[$key] }}</span>
        </a>
    </li>
    @endforeach
</ul>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('bendahara.dokumen.index') }}" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="arah" value="{{ $arah }}">
            <div class="col-md-4">
                <label class="form-label mb-1 small">Cari</label>
                <input type="text" name="q" value="{{ $q }}" class="form-control form-control-sm"
                       placeholder="{{ $tab === 'pendapatan-luar' ? 'Nomor invoice / penerima / uraian' : ($tab === 'honor' ? 'Nomor kwitansi / nama asesor' : ($tab === 'individu' ? 'Nama asesi / TUK' : 'Nomor invoice / TUK / batch')) }}">
            </div>
            <div class="col-auto">
                <label class="form-label mb-1 small">Bulan</label>
                <select name="bulan" class="form-select form-select-sm">
                    <option value="">Semua Bulan</option>
                    @foreach(range(1, 12) as $m)
                    <option value="{{ $m }}" @selected($bulan === $m)>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label mb-1 small">Tahun</label>
                <select name="tahun" class="form-select form-select-sm">
                    <option value="">Semua Tahun</option>
                    @foreach($tahunList as $t)
                    <option value="{{ $t }}" @selected($tahun === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Tampilkan</button>
                @if($q !== '' || $bulan || $tahun)
                <a href="{{ route('bendahara.dokumen.index', ['tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">

        @if($tab === 'invoice-kolektif')
            <thead class="table-light">
                <tr>{!! $urut('nomor', 'Nomor Invoice') !!}{!! $urut('tanggal', 'Tanggal') !!}{!! $urut('tuk', 'TUK / Penerima') !!}<th>Batch</th>
                    {!! $urut('total', 'Total', 'text-end') !!}<th class="text-end">Terbayar</th>{!! $urut('status', 'Status') !!}<th class="text-end">Dokumen</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $inv)
                @php $terbayar = $inv->collectivePayments->where('status', 'verified')->sum('amount'); @endphp
                <tr>
                    <td class="fw-semibold">{{ $inv->invoice_number }}</td>
                    <td>{{ $tgl($inv->issued_at) }}</td>
                    <td>{{ $inv->tuk?->name ?? '-' }}<div class="small text-muted">{{ $inv->recipient_name }}</div></td>
                    <td class="small">{{ implode(', ', $inv->batch_ids ?? []) }}</td>
                    <td class="text-end">{{ $rp($inv->total_amount) }}</td>
                    <td class="text-end">{{ $rp($terbayar) }}</td>
                    <td><span class="badge bg-{{ $inv->status_badge }}">{{ $inv->status_label }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('bendahara.payments.kolektif.invoice.pdf', $inv) }}" class="btn btn-sm btn-outline-danger" title="Unduh invoice">
                            <i class="bi bi-file-earmark-pdf"></i> Invoice
                        </a>
                        <a href="{{ route('bendahara.payments.kolektif.detail', $inv) }}" class="btn btn-sm btn-outline-secondary" title="Detail & angsuran">
                            <i class="bi bi-box-arrow-up-right"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada invoice kolektif.</td></tr>
            @endforelse
            </tbody>

        @elseif($tab === 'kwitansi-kolektif')
            <thead class="table-light">
                <tr>{!! $urut('invoice', 'Invoice') !!}{!! $urut('angsuran', 'Angsuran') !!}{!! $urut('tanggal', 'Tanggal Verifikasi') !!}<th>TUK</th>{!! $urut('batch', 'Batch') !!}
                    {!! $urut('nominal', 'Nominal', 'text-end') !!}<th class="text-end">Kwitansi</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $cp)
                <tr>
                    <td class="fw-semibold">{{ $cp->invoice?->invoice_number ?? '-' }}</td>
                    <td>Ke-{{ $cp->installment_number }}</td>
                    <td>{{ $tgl($cp->verified_at) }}</td>
                    <td>{{ $cp->invoice?->tuk?->name ?? '-' }}</td>
                    <td class="small">{{ $cp->batch_id ?? '-' }}</td>
                    <td class="text-end">{{ $rp($cp->amount) }}</td>
                    <td class="text-end text-nowrap">
                        @if($cp->invoice)
                        <a href="{{ route('bendahara.payments.kolektif.invoice.kwitansi', [$cp->invoice, 'payment_id' => $cp->id, 'versi' => 'berisi']) }}"
                           class="btn btn-sm btn-outline-success"><i class="bi bi-receipt"></i> Berisi</a>
                        <a href="{{ route('bendahara.payments.kolektif.invoice.kwitansi', [$cp->invoice, 'payment_id' => $cp->id, 'versi' => 'kosong']) }}"
                           class="btn btn-sm btn-outline-secondary">Kosong</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada angsuran kolektif yang terverifikasi.</td></tr>
            @endforelse
            </tbody>

        @elseif($tab === 'individu')
            <thead class="table-light">
                <tr>{!! $urut('nama', 'Asesi') !!}<th>Skema</th><th>TUK</th>{!! $urut('tanggal', 'Tanggal') !!}
                    {!! $urut('nominal', 'Nominal', 'text-end') !!}{!! $urut('status', 'Status') !!}<th class="text-end">Dokumen</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $p)
                <tr>
                    <td class="fw-semibold">{{ $p->asesmen?->full_name ?? '-' }}</td>
                    <td class="small">{{ $p->asesmen?->skema?->name ?? '-' }}</td>
                    <td class="small">{{ $p->asesmen?->tuk?->name ?? '-' }}</td>
                    <td>{{ $tgl($p->verified_at ?? $p->created_at) }}</td>
                    <td class="text-end">{{ $rp($p->amount) }}</td>
                    <td>
                        @php $badge = ['verified' => 'success', 'pending' => 'warning', 'rejected' => 'danger'][$p->status] ?? 'secondary'; @endphp
                        <span class="badge bg-{{ $badge }}">{{ ['verified' => 'Terverifikasi', 'pending' => 'Menunggu', 'rejected' => 'Ditolak'][$p->status] ?? $p->status }}</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('bendahara.payments.invoice', $p) }}" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-file-earmark-pdf"></i> Invoice
                        </a>
                        @if($p->status === 'verified')
                        <a href="{{ route('bendahara.payments.kwitansi', [$p, 'versi' => 'berisi']) }}" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-receipt"></i> Kwitansi
                        </a>
                        @endif
                        <a href="{{ route('bendahara.payments.show', $p) }}" class="btn btn-sm btn-outline-secondary" title="Detail">
                            <i class="bi bi-box-arrow-up-right"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada pembayaran individu.</td></tr>
            @endforelse
            </tbody>

        @elseif($tab === 'pendapatan-luar')
            <thead class="table-light">
                <tr>{!! $urut('nomor', 'Nomor Invoice') !!}{!! $urut('tanggal', 'Tanggal') !!}{!! $urut('penerima', 'Penerima') !!}
                    <th>Uraian</th>{!! $urut('jumlah', 'Jumlah', 'text-end') !!}<th class="text-end">Dokumen</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $pl)
                <tr>
                    <td class="fw-semibold">{{ $pl->invoice_nomor }}</td>
                    <td>{{ $tgl($pl->invoice_tanggal) }}</td>
                    <td>{{ $pl->penerima_nama ?? '-' }}</td>
                    <td>{{ $pl->uraian }}</td>
                    <td class="text-end">{{ $rp($pl->jumlah) }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('bendahara.pendapatan-luar.invoice.pdf', $pl) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-file-earmark-pdf"></i> Invoice
                        </a>
                        <a href="{{ route('bendahara.pendapatan-luar.kwitansi.pdf', [$pl, 'versi' => 'berisi']) }}" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-receipt"></i> Kwitansi
                        </a>
                        <a href="{{ route('bendahara.pendapatan-luar.invoice.edit', $pl) }}" class="btn btn-sm btn-outline-secondary" title="Ubah data">
                            <i class="bi bi-box-arrow-up-right"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada invoice pendapatan luar. Buat dari menu Pendapatan Luar.</td></tr>
            @endforelse
            </tbody>

        @else
            <thead class="table-light">
                <tr>{!! $urut('nomor', 'Nomor Kwitansi') !!}{!! $urut('tanggal', 'Tanggal') !!}{!! $urut('asesor', 'Asesor') !!}
                    {!! $urut('total', 'Total', 'text-end') !!}{!! $urut('status', 'Status') !!}<th class="text-end">Kwitansi</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $h)
                <tr>
                    <td class="fw-semibold">{{ $h->nomor_kwitansi ?? '-' }}</td>
                    <td>{{ $tgl($h->tanggal_kwitansi) }}</td>
                    <td>{{ $h->asesor?->nama ?? '-' }}</td>
                    <td class="text-end">{{ $rp($h->total) }}</td>
                    <td><span class="badge bg-{{ $h->status_badge }}">{{ $h->status_label }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('bendahara.honor.payment.kwitansi', $h) }}" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-receipt"></i> Kwitansi
                        </a>
                        <a href="{{ route('bendahara.honor.payment.show', $h) }}" class="btn btn-sm btn-outline-secondary" title="Detail">
                            <i class="bi bi-box-arrow-up-right"></i>
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kwitansi honor.</td></tr>
            @endforelse
            </tbody>
        @endif

        </table>
    </div>
    @if($rows->hasPages())
    <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
