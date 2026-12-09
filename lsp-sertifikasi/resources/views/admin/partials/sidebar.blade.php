@php
$route = Route::currentRouteName();

$pendingMandiriVerifications = \App\Models\Asesmen::where('is_collective', false)
->where('status', 'data_completed')
->whereNull('admin_verified_at')
->count();

$pendingCollectiveVerifications = \App\Models\Asesmen::where('is_collective', true)
->whereNotNull('tuk_verified_at')
->whereNull('admin_verified_at')
->where('status', 'data_completed')
->distinct('collective_batch_id')
->count('collective_batch_id');

$pendingAssignments = \App\Models\Asesmen::where('is_collective', false)
->where('status', 'verified')
->whereNull('assigned_tuk_id')
->whereNotNull('admin_verified_at')
->count();

$pendingPayments = \App\Models\Payment::where('status', 'pending')->count();
@endphp

{{-- Dashboard --}}
<a href="{{ route('admin.dashboard') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.dashboard') ? 'active' : '' }}">
    <i class="bi bi-speedometer2"></i> Dashboard
</a>

{{-- Divider: MASTER DATA --}}
<div class="sidebar-divider">
    <span>MASTER DATA</span>
</div>

<a href="{{ route('admin.tuks') }}" class="nav-link {{ Str::startsWith($route, 'admin.tuks') ? 'active' : '' }}">
    <i class="bi bi-building"></i> Kelola TUK
</a>

<a href="{{ route('admin.skemas') }}" class="nav-link {{ Str::startsWith($route, 'admin.skemas') ? 'active' : '' }}">
    <i class="bi bi-file-earmark-text"></i> Kelola Skema
</a>

{{-- ✅ BARU: Kelola Asesor --}}
<a href="{{ route('admin.asesors.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.asesors') ? 'active' : '' }}">
    <i class="bi bi-person-badge"></i> Kelola Asesor
    @php $expireCount = \App\Models\Asesor::where('status_reg', 'expire')->count(); @endphp
    @if($expireCount > 0)
    <span class="badge bg-warning ms-auto">{{ $expireCount }}</span>
    @endif
</a>

{{-- Divider: VERIFIKASI & BIAYA --}}
<div class="sidebar-divider">
    <span>Pendaftaran Asesi Mandiri</span>
</div>

<a href="{{ route('admin.mandiri.verifications') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.mandiri.verifications') ? 'active' : '' }}">
    <i class="bi bi-person-check"></i> Verifikasi Mandiri
    @if($pendingMandiriVerifications > 0)
    <span class="badge bg-warning ms-auto">{{ $pendingMandiriVerifications }}</span>
    @endif
</a>

<a href="{{ route('admin.mandiri.assignment') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.mandiri.assignment') ? 'active' : '' }}">
    <i class="bi bi-building-add"></i> Assignment ke TUK
    @if($pendingAssignments > 0)
    <span class="badge bg-primary ms-auto">{{ $pendingAssignments }}</span>
    @endif
</a>

<div class="sidebar-divider">
    <span>MANAJEMEN ASESMEN</span>
</div>

<a href="{{ route('admin.praasesmen.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.praasesmen.index') || Str::startsWith($route, 'admin.asesi.show') || Str::startsWith($route, 'admin.apl') ? 'active' : '' }}">
    <i class="bi bi-layers"></i> Manajemen Pra-Asesmen
    @if($pendingCollectiveVerifications > 0)
    <span class="badge bg-warning ms-auto">{{ $pendingCollectiveVerifications }}</span>
    @endif
</a>

<a href="{{ route('admin.schedules.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.schedules.index') ? 'active' : '' }}">
    <i class="bi bi-calendar-event"></i> Jadwal Asesmen
</a>

<a href="{{ route('admin.sk-ujikom.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.sk-ujikom') ? 'active' : '' }}">
    <i class="bi bi-file-earmark-pdf"></i> SK Ujikom
</a>

<a href="{{ route('admin.sertifikat-distribusi.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.sertifikat-distribusi') ? 'active' : '' }}">
    <i class="bi bi-truck"></i> Distribusi Sertifikat
</a>

<a href="{{ route('admin.arsip-sertifikat.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.arsip-sertifikat') ? 'active' : '' }}">
    <i class="bi bi-archive"></i> Arsip Sertifikat
</a>

{{-- Divider: PERSURATAN --}}
<div class="sidebar-divider">
    <span>PERSURATAN</span>
</div>

<a href="{{ route('admin.surat.masuk.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.surat.masuk') ? 'active' : '' }}">
    <i class="bi bi-envelope-open"></i> Surat Masuk
</a>

<a href="{{ route('admin.surat.keluar.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.surat.keluar') ? 'active' : '' }}">
    <i class="bi bi-envelope"></i> Surat Keluar
</a>

{{-- Divider: MONITORING --}}
<div class="sidebar-divider">
    <span>MONITORING</span>
</div>

<a href="{{ route('admin.payments.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.payments') ? 'active' : '' }}">
    <i class="bi bi-credit-card"></i> Monitor Pembayaran
    @if($pendingPayments > 0)
    <span class="badge bg-danger ms-auto">{{ $pendingPayments }}</span>
    @endif
</a>

<a href="{{ route('admin.invoice-kolektif.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.invoice-kolektif') ? 'active' : '' }}">
    <i class="bi bi-receipt"></i> Invoice Kolektif
    @php $pendingInvoice = \App\Models\CollectivePayment::where('status','pending')->whereNotNull('proof_path')->count(); @endphp
    @if($pendingInvoice > 0)
    <span class="badge bg-warning ms-auto">{{ $pendingInvoice }}</span>
    @endif
</a>

{{-- Divider: DATA & LAPORAN --}}
<div class="sidebar-divider">
    <span>DATA & LAPORAN</span>
</div>

<a href="{{ route('admin.asesi') }}" class="nav-link {{ Str::startsWith($route, 'admin.asesi') ? 'active' : '' }}">
    <i class="bi bi-people"></i> Semua Asesi
</a>

<a href="{{ route('admin.rekap-asesi.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.rekap-asesi') ? 'active' : '' }}">
    <i class="bi bi-bar-chart-line"></i> Rekap Asesi
</a>

<a href="{{ route('admin.rekap-batch.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.rekap-batch') ? 'active' : '' }}">
    <i class="bi bi-collection"></i> Rekap Per Batch
</a>

<a href="{{ route('admin.simulasi.index') }}"
    class="nav-link {{ Str::startsWith($route, 'admin.simulasi') ? 'active' : '' }}">
    <i class="bi bi-joystick"></i> Akun Simulasi
</a>

@if(auth()->user()?->isSuperAdmin())
<div class="sidebar-divider">
    <span>SUPER ADMIN</span>
</div>

<a href="{{ route('super-admin.akun.index') }}"
    class="nav-link {{ Str::startsWith($route, 'super-admin.akun') ? 'active' : '' }}">
    <i class="bi bi-people-fill"></i> Kelola Akun
</a>

<a href="{{ route('super-admin.koreksi.index') }}"
    class="nav-link {{ Str::startsWith($route, 'super-admin.koreksi') ? 'active' : '' }}">
    <i class="bi bi-wrench-adjustable-circle"></i> Koreksi Data
</a>

<a href="{{ route('super-admin.audit.index') }}"
    class="nav-link {{ Str::startsWith($route, 'super-admin.audit') ? 'active' : '' }}">
    <i class="bi bi-journal-text"></i> Audit Log
</a>
@endif
