@extends('layouts.app')
@section('title', 'Audit Log')
@section('page-title', 'Audit Log')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-3">
                <label class="form-label small mb-1">Aksi</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">Semua aksi</option>
                    @foreach($actions as $key => $label)
                    <option value="{{ $key }}" @selected(request('action') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Pelaku</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach($pelaku as $p)
                    <option value="{{ $p->id }}" @selected(request('user_id') == $p->id)>{{ $p->name }} ({{ $p->email }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Dari</label>
                <input type="date" name="dari" value="{{ request('dari') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Sampai</label>
                <input type="date" name="sampai" value="{{ request('sampai') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Cari keterangan</label>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm">
            </div>
            <div class="col-12">
                <button class="btn btn-sm btn-primary"><i class="bi bi-funnel"></i> Filter</button>
                <a href="{{ route('super-admin.audit.index') }}" class="btn btn-sm btn-link">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr><th style="width:140px;">Waktu</th><th>Pelaku</th><th>Aksi</th><th>Keterangan</th><th>IP</th></tr>
            </thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="text-nowrap">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>
                        {{ $log->user?->name ?? '–' }}
                        @if($log->impersonator)
                            <div class="text-muted" style="font-size:.75rem;"><i class="bi bi-incognito"></i> oleh {{ $log->impersonator->name }}</div>
                        @endif
                    </td>
                    <td><span class="badge bg-light text-dark border">{{ $log->action_label }}</span></td>
                    <td>
                        {{ $log->description }}
                        @if($log->properties)
                            <details class="text-muted"><summary style="font-size:.75rem;">detail</summary>
                                <pre class="mb-0" style="font-size:.72rem;white-space:pre-wrap;">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                            </details>
                        @endif
                    </td>
                    <td class="text-muted">{{ $log->ip }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada catatan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">{{ $logs->links() }}</div>
</div>
@endsection
