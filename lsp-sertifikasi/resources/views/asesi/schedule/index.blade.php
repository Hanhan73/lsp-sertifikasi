@extends('layouts.app')
@section('title', 'Jadwal Asesmen')
@section('page-title', 'Jadwal Asesmen')

@section('sidebar')
@include('asesi.partials.sidebar')
@endsection

@section('content')

@php
    $frak01  = $asesmen->frak01  ?? null;
    $aplsatu = $asesmen->aplsatu ?? null;
    $apldua  = $asesmen->apldua  ?? null;
    $frak04  = $asesmen->frak04  ?? null;

    $daysLeft = now()->startOfDay()->diffInDays($schedule->assessment_date->startOfDay(), false);

    $asesmenDimulai     = in_array($asesmen->status, ['asesmen_started']);
    $asesmenSelesai     = in_array($asesmen->status, ['assessed', 'certified']);
    // Sesi sudah dimulai asesor tapi asesi ini belum ikut.
    // Hari-H → tunggu asesor memulai per asesi; setelah hari-H → dianggap lewat.
    $ketinggalanSesi    = $asesmen->status === 'scheduled'
                       && ($schedule->assessment_start ?? false)
                       && $daysLeft < 0;
    $menungguMulaiSingle = $asesmen->status === 'scheduled'
                       && ($schedule->assessment_start ?? false)
                       && (int) $daysLeft === 0;
    $jadwalLewatStarted = $daysLeft < 0
                       && !$asesmenDimulai
                       && ($schedule->assessment_start ?? false);

    $soalTeori   = $asesmen->soalTeoriAsesi ?? collect();
    $totalTeori  = $soalTeori->count();
    $teoriSubmit = $totalTeori > 0 && $soalTeori->whereNotNull('submitted_at')->count() > 0;
    $teoriMulai  = $totalTeori > 0 && $soalTeori->whereNotNull('started_at')->count() > 0;

    $distribusiObservasi = $asesmen->schedule?->distribusiSoalObservasi ?? collect();
    $obsTotal  = 0;
    $obsUpload = 0;
    foreach ($distribusiObservasi as $dist) {
        foreach ($dist->soalObservasi->paket ?? [] as $p) {
            $obsTotal++;
            $jwb = ($asesmen->jawabanObservasi ?? collect())->where('paket_soal_observasi_id', $p->id)->first();
            if ($jwb?->hasLink()) $obsUpload++;
        }
    }
@endphp

{{-- Alert APL-01 dikembalikan --}}
@if($aplsatu && $aplsatu->status === 'returned')
<div class="alert alert-danger border-0 shadow-sm d-flex align-items-start gap-3 mb-4">
    <i class="bi bi-exclamation-triangle-fill fs-4 flex-shrink-0 mt-1"></i>
    <div class="flex-grow-1">
        <div class="fw-bold mb-1">APL-01 Dikembalikan oleh Admin</div>
        @if($aplsatu->rejection_notes)
        <div class="small bg-white border border-danger rounded p-2 mb-2">{{ $aplsatu->rejection_notes }}</div>
        @endif
        <a href="{{ route('asesi.apl01') }}" class="btn btn-danger btn-sm">
            <i class="bi bi-pencil me-1"></i>Perbaiki Sekarang
        </a>
    </div>
</div>
@endif

{{-- ── HERO JADWAL ─────────────────────────────────────────── --}}
<div class="card border-0 shadow-sm mb-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="d-flex flex-wrap">

            {{-- Tanggal besar --}}
            <div class="d-flex flex-column align-items-center justify-content-center px-4 py-4 text-white flex-shrink-0"
                 style="min-width:110px;
                 background:{{ $daysLeft === 0 ? '#f59e0b' : ($daysLeft < 0 ? '#64748b' : '#3b82f6') }};">
                <div style="font-size:2.8rem;font-weight:900;line-height:1;">
                    {{ $schedule->assessment_date->translatedFormat('d') }}
                </div>
                <div style="font-size:.85rem;font-weight:600;text-transform:uppercase;opacity:.85;">
                    {{ $schedule->assessment_date->translatedFormat('M') }}
                </div>
                <div style="font-size:.8rem;opacity:.75;">
                    {{ $schedule->assessment_date->translatedFormat('Y') }}
                </div>
            </div>

            {{-- Info jadwal --}}
            <div class="flex-grow-1 p-4">
                <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                    <div>
                        <h5 class="fw-bold mb-1">{{ $schedule->skema->name ?? '-' }}</h5>
                        <div class="d-flex flex-wrap gap-3 text-muted small">
                            <span><i class="bi bi-clock me-1"></i>{{ $schedule->start_time }} – {{ $schedule->end_time }}</span>
                            <span><i class="bi bi-building me-1"></i>{{ $schedule->tuk->name ?? '-' }}</span>
                            @if($schedule->location)
                            <span><i class="bi bi-geo-alt me-1"></i>{{ $schedule->location }}</span>
                            @endif
                            @if($schedule->asesor)
                            <span><i class="bi bi-person-badge me-1"></i>{{ $schedule->asesor->nama }}</span>
                            @endif
                        </div>
                        @if($schedule->notes)
                        <div class="mt-2 small text-muted fst-italic">
                            <i class="bi bi-sticky me-1"></i>{{ $schedule->notes }}
                        </div>
                        @endif
                    </div>

                    {{-- Countdown / status badge --}}
                    <div class="flex-shrink-0 d-flex flex-column align-items-end gap-1">
                        @if($daysLeft > 0)
                        <span class="badge bg-primary px-3 py-2" style="font-size:.85rem;">
                            <i class="bi bi-hourglass-split me-1"></i>{{ $daysLeft }} hari lagi
                        </span>
                        @elseif($daysLeft === 0)
                        <span class="badge bg-warning text-dark px-3 py-2" style="font-size:.85rem;">
                            <i class="bi bi-alarm me-1"></i>Hari ini!
                        </span>
                        @endif

                        @if($asesmenDimulai && !$asesmenSelesai)
                        <span class="badge bg-danger px-3 py-2" style="font-size:.78rem;">
                            <i class="bi bi-play-fill me-1"></i>Asesmen Berjalan
                        </span>
                        @elseif($asesmenSelesai)
                        <span class="badge bg-success px-3 py-2" style="font-size:.78rem;">
                            <i class="bi bi-check-lg me-1"></i>Asesmen Selesai
                        </span>
                        @endif
                    </div>
                </div>

                {{-- Online meeting link --}}
                @if($schedule->isOnline() && $schedule->meeting_link)
                <div class="mt-3">
                    <a href="{{ $schedule->meeting_link }}" target="_blank"
                       class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-camera-video me-1"></i>Buka Link Meeting
                    </a>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row g-4">

    {{-- ── KOLOM KIRI: Status Dokumen ──────────────────────── --}}
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold d-flex align-items-center gap-2">
                <i class="bi bi-folder2 text-primary"></i>Dokumen Pra-Asesmen
            </div>
            <div class="list-group list-group-flush">

                {{-- FR.AK.01 --}}
                <a href="{{ route('asesi.frak01') }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
                    @php
                        $frak01Icon = match($frak01?->status) {
                            'verified','approved' => ['bi-patch-check-fill','text-success'],
                            'submitted'           => ['bi-check-circle-fill','text-primary'],
                            'returned'            => ['bi-arrow-return-left','text-danger'],
                            'draft'               => ['bi-pen-fill','text-warning'],
                            default               => ['bi-circle','text-muted'],
                        };
                    @endphp
                    <i class="bi {{ $frak01Icon[0] }} {{ $frak01Icon[1] }} fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold small">FR.AK.01</div>
                        <div class="text-muted" style="font-size:.78rem;">Persetujuan Asesmen & Kerahasiaan</div>
                    </div>
                    @if($frak01)
                    <span class="badge bg-{{ $frak01->status_badge }}" style="font-size:.68rem;">{{ $frak01->status_label }}</span>
                    @else
                    <span class="badge bg-secondary" style="font-size:.68rem;">Belum Ada</span>
                    @endif
                    <i class="bi bi-chevron-right text-muted small"></i>
                </a>

                {{-- APL-01 --}}
                <a href="{{ route('asesi.apl01') }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3
                   {{ $aplsatu?->status === 'returned' ? 'list-group-item-danger' : '' }}">
                    @php
                        $apl01Icon = match($aplsatu?->status) {
                            'verified','approved' => ['bi-patch-check-fill','text-success'],
                            'submitted'           => ['bi-check-circle-fill','text-primary'],
                            'returned'            => ['bi-arrow-return-left','text-danger'],
                            'draft'               => ['bi-pencil-square','text-warning'],
                            default               => ['bi-circle','text-muted'],
                        };
                    @endphp
                    <i class="bi {{ $apl01Icon[0] }} {{ $apl01Icon[1] }} fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold small">APL-01</div>
                        <div class="text-muted" style="font-size:.78rem;">Permohonan Sertifikasi</div>
                        @if($aplsatu && $aplsatu->buktiKelengkapan->isNotEmpty())
                        @php
                            $totalBukti  = $aplsatu->buktiKelengkapan->count();
                            $uploadBukti = $aplsatu->buktiKelengkapan->whereNotNull('gdrive_file_url')->count();
                        @endphp
                        <div class="progress mt-1" style="height:3px;width:80px;">
                            <div class="progress-bar bg-success"
                                 style="width:{{ $totalBukti > 0 ? round($uploadBukti/$totalBukti*100) : 0 }}%"></div>
                        </div>
                        @endif
                    </div>
                    @if($aplsatu)
                    <span class="badge bg-{{ $aplsatu->status_badge }}" style="font-size:.68rem;">{{ $aplsatu->status_label }}</span>
                    @else
                    <span class="badge bg-secondary" style="font-size:.68rem;">Belum Ada</span>
                    @endif
                    <i class="bi bi-chevron-right text-muted small"></i>
                </a>

                {{-- APL-02 --}}
                <a href="{{ route('asesi.apldua') }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
                    @php
                        $apl02Icon = match($apldua?->status) {
                            'verified','approved' => ['bi-patch-check-fill','text-success'],
                            'submitted'           => ['bi-check-circle-fill','text-primary'],
                            'draft'               => ['bi-pencil-square','text-warning'],
                            default               => ['bi-circle','text-muted'],
                        };
                    @endphp
                    <i class="bi {{ $apl02Icon[0] }} {{ $apl02Icon[1] }} fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold small">APL-02</div>
                        <div class="text-muted" style="font-size:.78rem;">Asesmen Mandiri</div>
                        @if($apldua && $apldua->jawabans->isNotEmpty())
                        @php $prog = $apldua->progress; @endphp
                        <div class="progress mt-1" style="height:3px;width:80px;">
                            <div class="progress-bar bg-success"
                                 style="width:{{ $prog['total'] > 0 ? round($prog['answered']/$prog['total']*100) : 0 }}%"></div>
                        </div>
                        @endif
                    </div>
                    @if($apldua)
                    <span class="badge bg-{{ $apldua->status_badge }}" style="font-size:.68rem;">{{ $apldua->status_label }}</span>
                    @else
                    <span class="badge bg-secondary" style="font-size:.68rem;">Belum Ada</span>
                    @endif
                    <i class="bi bi-chevron-right text-muted small"></i>
                </a>

{{-- FR.AK.04 --}}
                <a href="{{ route('asesi.frak04') }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
                    <i class="bi {{ $frak04?->status === 'submitted' ? 'bi-megaphone-fill text-warning' : 'bi-megaphone text-muted' }} fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold small">FR.AK.04
                            <span class="badge bg-light text-muted border ms-1" style="font-size:.6rem;">Opsional</span>
                        </div>
                        <div class="text-muted" style="font-size:.78rem;">Banding Asesmen</div>
                    </div>
                    @if($frak04?->status === 'submitted')
                    <span class="badge bg-warning text-dark" style="font-size:.68rem;">Diajukan</span>
                    @endif
                    <i class="bi bi-chevron-right text-muted small"></i>
                </a>

                {{-- Surveilans Pemegang Sertifikat (hanya asesi Kompeten) --}}
                @include('asesi.surveilans._item', ['variant' => 'compact'])

                {{-- GDrive Ujikom / Portofolio --}}
                @php $gdriveLink = $apldua?->gdrive_ujikom; @endphp
                <a href="{{ route('asesi.ujikom.index') }}"
                   class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
                    <i class="bi {{ $gdriveLink ? 'bi-folder-check' : 'bi-folder2-open' }}
                       {{ $gdriveLink ? 'text-success' : 'text-muted' }} fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1">
                        <div class="fw-semibold small">Dok. Ujikom / Portofolio</div>
                        <div class="text-muted" style="font-size:.78rem;">Link Google Drive dokumen portofolio</div>
                    </div>
                    @if($gdriveLink)
                    <span class="badge bg-success" style="font-size:.68rem;"><i class="bi bi-check-lg me-1"></i>Sudah Diisi</span>
                    @else
                    <span class="badge bg-secondary" style="font-size:.68rem;">Belum Diisi</span>
                    @endif
                    <i class="bi bi-chevron-right text-muted small"></i>
                </a>

            </div>
        </div>
    </div>

    {{-- ── KOLOM KANAN: Soal Asesmen ───────────────────────── --}}
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold d-flex align-items-center gap-2">
                <i class="bi bi-journal-check text-primary"></i>Soal Asesmen
            </div>

            @if($asesmenSelesai || $jadwalLewatStarted || $ketinggalanSesi)
            {{-- Asesmen selesai / jadwal sudah lewat / asesi ketinggalan sesi --}}
            <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5 px-4">
                <div class="rounded-circle bg-success bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="bi bi-check2-circle text-success" style="font-size:1.6rem;"></i>
                </div>
                <p class="fw-semibold mb-1">Asesmen Telah Dilaksanakan</p>
                <p class="text-muted small mb-0">
                    Sesi asesmen pada tanggal
                    <strong>{{ $schedule->assessment_date->translatedFormat('d F Y') }}</strong>
                    telah selesai dilaksanakan. Silakan tunggu hasil dan keputusan dari asesor.
                </p>
                @if($asesmenSelesai && $asesmen->result)
                <div class="mt-3">
                    <span class="badge bg-{{ $asesmen->result === 'kompeten' ? 'success' : 'danger' }} px-3 py-2" style="font-size:.9rem;">
                        {{ $asesmen->result === 'kompeten' ? '✓ Kompeten' : '✗ Belum Kompeten' }}
                    </span>
                </div>
                @endif

                @php
                    $reopenUntil    = $asesmen->observasi_reopen_until
                        ? \Carbon\Carbon::parse($asesmen->observasi_reopen_until)
                        : null;
                    $isReopenActive = $reopenUntil && $reopenUntil->isFuture();
                @endphp
                @if($isReopenActive && $obsTotal > 0)
                <div class="mt-3 alert alert-warning d-flex align-items-center gap-2 py-2 px-3" style="font-size:.82rem;">
                    <i class="bi bi-unlock-fill flex-shrink-0"></i>
                    <div>
                        Asesor membuka kembali pengumpulan link observasi hingga
                        <strong>{{ $reopenUntil->translatedFormat('d F Y, H:i') }}</strong>.
                    </div>
                </div>
                <a href="{{ route('asesi.soal.observasi.index') }}" class="btn btn-warning btn-sm mt-1">
                    <i class="bi bi-upload me-1"></i>Upload Link Observasi ({{ $obsUpload }}/{{ $obsTotal }})
                </a>
                @endif
            </div>

            @elseif($menungguMulaiSingle)
            {{-- Hari-H, sesi sudah berjalan, asesi ini belum dimulaikan asesor --}}
            <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5 px-4">
                <div class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="bi bi-hourglass-split text-warning" style="font-size:1.6rem;"></i>
                </div>
                <p class="fw-semibold mb-1">Menunggu Asesor</p>
                <p class="text-muted small mb-0">
                    Sesi asesmen sudah berjalan, namun sesi Anda belum dimulai oleh asesor.
                    Pastikan FR.AK.01 dan APL-02 sudah disubmit, lalu hubungi asesor agar sesi Anda dimulai.
                    Muat ulang halaman ini setelahnya.
                </p>
            </div>

            @elseif(!$asesmenDimulai)
            {{-- Asesmen belum dimulai oleh asesor --}}
            <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5 px-4">
                <div class="rounded-circle bg-light d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="bi bi-lock text-muted" style="font-size:1.6rem;"></i>
                </div>
                <p class="fw-semibold mb-1">Soal Belum Tersedia</p>
                <p class="text-muted small mb-0">
                    Soal akan muncul setelah asesor memulai sesi asesmen pada hari pelaksanaan.
                    Pastikan dokumen pra-asesmen di kolom kiri sudah lengkap.
                </p>
            </div>

            @else
            {{-- Asesmen sudah dimulai — tampilkan soal --}}
            <div class="card-body d-flex flex-column gap-3 p-4">

            {{-- Soal Teori --}}
            @php $distribusiTeori = $asesmen->schedule?->distribusiSoalTeori ?? null; @endphp
            <div class="border rounded-3 p-3 d-flex align-items-center gap-3
                {{ $teoriSubmit ? 'border-success' : ($totalTeori > 0 ? 'border-primary' : 'border-secondary') }}"
                style="background:#f8fafc;">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0
                    {{ $teoriSubmit ? 'bg-success' : ($totalTeori > 0 ? 'bg-primary' : 'bg-secondary') }} text-white"
                    style="width:44px;height:44px;">
                    <i class="bi {{ $teoriSubmit ? 'bi-check-lg' : 'bi-journal-text' }}"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold text-dark">Soal Teori (Pilihan Ganda)</div>
                    @if($totalTeori > 0)
                    <div class="small text-muted">{{ $distribusiTeori->jumlah_soal ?? $totalTeori }} soal
                        @if($teoriSubmit) · <span class="text-success fw-semibold">Selesai</span>
                        @elseif($teoriMulai) · <span class="text-warning fw-semibold">Sedang dikerjakan</span>
                        @else · <span class="text-muted">Belum dimulai</span>
                        @endif
                    </div>
                    @if(!$teoriSubmit)
                    @php $answered = $soalTeori->whereNotNull('jawaban')->count(); @endphp
                    <div class="progress mt-2" style="height:5px;">
                        <div class="progress-bar bg-primary"
                            style="width:{{ round($answered / $totalTeori * 100) }}%"></div>
                    </div>
                    @endif
                    @else
                    <div class="small text-muted">Soal belum tersedia</div>
                    @endif
                </div>
                @if($totalTeori > 0 && !$teoriSubmit)
                <a href="{{ route('asesi.soal.teori.intro') }}"
                class="btn btn-sm {{ $teoriMulai ? 'btn-warning' : 'btn-primary' }} flex-shrink-0">
                    {{ $teoriMulai ? 'Lanjutkan' : 'Mulai' }}
                </a>
                @elseif($teoriSubmit)
                <span class="badge bg-success flex-shrink-0 px-2 py-2">
                    <i class="bi bi-check-circle me-1"></i>Selesai
                </span>
                @else
                <span class="badge bg-secondary flex-shrink-0">Menunggu</span>
                @endif
            </div>
            {{-- Soal Observasi — hanya tampil jika ada distribusi observasi --}}
            @if($distribusiObservasi->isNotEmpty())
            <div class="border rounded-3 p-3 d-flex align-items-center gap-3
                {{ $obsUpload > 0 && $obsUpload === $obsTotal ? 'border-success' : 'border-secondary' }}"
                style="background:#f8fafc;">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0
                    {{ $obsUpload === $obsTotal && $obsTotal > 0 ? 'bg-success' : ($obsTotal > 0 ? 'bg-info' : 'bg-secondary') }} text-white"
                    style="width:44px;height:44px;">
                    <i class="bi bi-eye"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold text-dark">Soal Observasi</div>
                    @if($obsTotal > 0)
                    <div class="small text-muted">{{ $obsUpload }}/{{ $obsTotal }} paket diupload</div>
                    <div class="progress mt-2" style="height:5px;">
                        <div class="progress-bar bg-info"
                            style="width:{{ round($obsUpload / $obsTotal * 100) }}%"></div>
                    </div>
                    @else
                    <div class="small text-muted">Soal belum tersedia</div>
                    @endif
                </div>
                @if($obsTotal > 0)
                <a href="{{ route('asesi.soal.observasi.index') }}"
                   class="btn btn-sm {{ $obsUpload === $obsTotal ? 'btn-outline-success' : 'btn-outline-info' }} flex-shrink-0">
                    <i class="bi bi-upload me-1"></i>{{ $obsUpload === $obsTotal ? 'Lihat' : 'Upload' }}
                </a>
                @else
                <span class="badge bg-secondary flex-shrink-0">Menunggu</span>
                @endif
            </div>
            @endif

            {{-- GDrive Portofolio — tampil jika tidak ada observasi --}}
            @if($distribusiObservasi->isEmpty())
            @php $gdriveLink = $asesmen->apldua?->gdrive_ujikom; @endphp
            <div class="border rounded-3 p-3 d-flex align-items-center gap-3
                {{ $gdriveLink ? 'border-success' : 'border-secondary' }}"
                style="background:#f8fafc;">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0
                    {{ $gdriveLink ? 'bg-success' : 'bg-secondary' }} text-white"
                    style="width:44px;height:44px;">
                    <i class="bi bi-{{ $gdriveLink ? 'check-lg' : 'folder2-open' }}"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold text-dark">Dokumen Portofolio</div>
                    @if($gdriveLink)
                    <div class="small">
                        <a href="{{ $gdriveLink }}" target="_blank" class="text-success text-decoration-none">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Lihat di Google Drive
                        </a>
                    </div>
                    @else
                    <div class="small text-muted">Belum ada link Google Drive</div>
                    @endif
                </div>
                <a href="{{ route('asesi.ujikom.index') }}"
                   class="btn btn-sm {{ $gdriveLink ? 'btn-outline-success' : 'btn-outline-secondary' }} flex-shrink-0">
                    {{ $gdriveLink ? 'Ganti' : 'Isi Link' }}
                </a>
            </div>
            @endif

            </div>
            @endif

        </div>
    </div>

</div>

@endsection