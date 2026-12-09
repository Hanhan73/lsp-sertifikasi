@extends('layouts.app')
@section('title', 'Akun Simulasi')
@section('page-title', 'Akun Simulasi')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<div class="alert alert-info small d-flex gap-2">
    <i class="bi bi-info-circle-fill fs-5"></i>
    <div>
        Akun simulasi hanya untuk <strong>demo, pelatihan, dan testing</strong>. Datanya tidak masuk SK, honor, tagihan,
        laporan keuangan, maupun halaman Direktur. Password default semua akun: <code>dummy123</code>.
        <br><strong>Lompat ke</strong> selalu menghapus data asesi dummy lalu membangunnya ulang sampai tahap yang dipilih.
    </div>
</div>

{{-- ── Asesi dummy ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-person-badge me-2 text-primary"></i>Asesi Simulasi</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small">
                <tr><th>Akun</th><th>Tahap / Status</th><th>Dokumen</th><th style="width:340px;">Lompat ke tahap</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            @foreach($asesi as $jenis => $row)
                @php $a = $row['asesmen']; @endphp
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $row['label'] }}</div>
                        <code class="small">{{ $row['email'] }}</code>
                    </td>
                    @if(!$row['user'])
                        <td colspan="4" class="text-muted small"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Akun belum dibuat di sistem.</td>
                    @else
                    <td>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $checkpoints[$row['checkpoint']] }}</span>
                        @if($a)
                            <div class="small text-muted mt-1">Status: {{ $a->status_label }}</div>
                            <div class="small text-muted">{{ $a->skema?->name }}</div>
                        @endif
                    </td>
                    <td class="small">
                        @forelse($row['dokumen'] as $nama => $ada)
                            <span class="me-2 text-nowrap"><i class="bi {{ $ada ? 'bi-check-circle-fill text-success' : 'bi-dash-circle text-muted' }}"></i> {{ $nama }}</span>
                        @empty
                            <span class="text-muted">–</span>
                        @endforelse
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            <select class="form-select form-select-sm sim-skema" data-jenis="{{ $jenis }}" title="Skema">
                                @foreach($skemas as $s)
                                <option value="{{ $s->id }}" @selected($a?->skema_id == $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                            <select class="form-select form-select-sm sim-checkpoint" data-jenis="{{ $jenis }}" title="Tahap" style="max-width:170px;">
                                @foreach($checkpoints as $key => $label)
                                <option value="{{ $key }}" @selected($row['checkpoint'] === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="btn btn-sm btn-primary text-nowrap btn-lompat" data-jenis="{{ $jenis }}" data-label="{{ $row['label'] }}">
                                <i class="bi bi-skip-forward-fill"></i> Lompat
                            </button>
                        </div>
                    </td>
                    <td class="text-end text-nowrap">
                        @includeIf('admin.simulasi._login_button', ['user' => $row['user']])
                        <button type="button" class="btn btn-sm btn-outline-danger btn-reset" data-scope="asesi_{{ $jenis }}" data-label="{{ $row['label'] }}">
                            <i class="bi bi-arrow-repeat"></i> Reset
                        </button>
                    </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- ── TUK & Asesor dummy ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-building me-2 text-primary"></i>TUK & Asesor Simulasi</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <tbody>
            @foreach([$tuk, $asesor] as $row)
                <tr>
                    <td style="width:30%;">
                        <div class="fw-semibold">{{ $row['label'] }}</div>
                        <code class="small">{{ $row['email'] }}</code>
                    </td>
                    <td class="small text-muted">
                        @if(!$row['user'])
                            <i class="bi bi-exclamation-triangle text-warning me-1"></i>Akun belum dibuat di sistem.
                        @else
                            {{ $row['model']?->name ?? $row['model']?->nama ?? '-' }}
                            · {{ $jadwalDummy->count() }} jadwal simulasi
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if($row['user'])
                        @includeIf('admin.simulasi._login_button', ['user' => $row['user']])
                        <button type="button" class="btn btn-sm btn-outline-danger btn-reset" data-scope="{{ $row['label'] === 'TUK' ? 'tuk' : 'asesor' }}" data-label="{{ $row['label'] }}">
                            <i class="bi bi-arrow-repeat"></i> Reset
                        </button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- ── Jadwal simulasi ── --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">
        <i class="bi bi-calendar-event me-2 text-primary"></i>Jadwal Simulasi
        <div class="small text-muted fw-normal">Jadwal simulasi tidak masuk ke Direktur. Bila dibuat lewat alur biasa, setujui di sini (tanpa nomor SK).</div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>Tanggal</th><th>Skema</th><th>Asesor</th><th>Peserta</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($jadwalDummy as $j)
                <tr>
                    <td>{{ $j->assessment_date?->translatedFormat('d M Y') }}</td>
                    <td>{{ $j->skema?->name }}</td>
                    <td>{{ $j->asesor?->nama ?? '–' }}</td>
                    <td>{{ $j->asesmens->count() }}</td>
                    <td>
                        @if($j->isPendingApproval())
                            <span class="badge bg-warning-subtle text-warning-emphasis">Menunggu persetujuan</span>
                        @else
                            <span class="badge bg-light text-dark border">{{ ['approved' => 'Disetujui', 'rejected' => 'Ditolak'][$j->approval_status] ?? $j->approval_status }}</span>
                        @endif
                    </td>
                    <td class="text-end">
                        @if($j->isPendingApproval())
                        <button type="button" class="btn btn-sm btn-success btn-setujui" data-url="{{ route('admin.simulasi.jadwal.setujui', $j) }}">
                            <i class="bi bi-check2"></i> Setujui (simulasi)
                        </button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">Belum ada jadwal simulasi.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body || {}),
    }).then(async r => ({ ok: r.ok, data: await r.json().catch(() => ({})) }));

    const selesai = ({ ok, data }) => Swal.fire(ok && data.success ? 'Berhasil' : 'Gagal',
        data.message || 'Terjadi kesalahan.', ok && data.success ? 'success' : 'error')
        .then(() => { if (ok && data.success) location.reload(); });

    document.querySelectorAll('.btn-lompat').forEach(btn => btn.addEventListener('click', async () => {
        const jenis = btn.dataset.jenis;
        const cp = document.querySelector(`.sim-checkpoint[data-jenis="${jenis}"]`);
        const skema = document.querySelector(`.sim-skema[data-jenis="${jenis}"]`);
        const konfirmasi = await Swal.fire({
            title: `Lompat ${btn.dataset.label}?`,
            html: `Ke tahap <strong>${cp.selectedOptions[0].text}</strong>.<br><span class="small text-muted">Data asesi dummy ini dihapus lalu dibangun ulang.</span>`,
            icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, lompat', cancelButtonText: 'Batal',
        });
        if (!konfirmasi.isConfirmed) return;
        Swal.fire({ title: 'Memproses…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        selesai(await post(@json(route('admin.simulasi.lompat')), { jenis, checkpoint: cp.value, skema_id: skema.value }));
    }));

    document.querySelectorAll('.btn-reset').forEach(btn => btn.addEventListener('click', async () => {
        const konfirmasi = await Swal.fire({
            title: `Reset ${btn.dataset.label}?`,
            html: 'Data asesmen, APL, jadwal, dan file upload terkait <strong>dihapus permanen</strong>. Password kembali ke default.',
            icon: 'warning', showCancelButton: true, confirmButtonText: 'Ya, reset', cancelButtonText: 'Batal',
        });
        if (konfirmasi.isConfirmed) selesai(await post(@json(route('admin.dummy-accounts.reset')), { scope: btn.dataset.scope }));
    }));

    document.querySelectorAll('.btn-setujui').forEach(btn => btn.addEventListener('click', async () => {
        selesai(await post(btn.dataset.url));
    }));
})();
</script>
@endpush
