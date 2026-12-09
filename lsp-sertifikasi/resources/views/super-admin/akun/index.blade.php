@extends('layouts.app')
@section('title', 'Kelola Akun')
@section('page-title', 'Kelola Akun')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@section('content')

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-4">
                <label class="form-label small mb-1">Cari</label>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Nama atau email">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Role</label>
                <select name="role" class="form-select form-select-sm">
                    <option value="">Semua role</option>
                    @foreach($roleLabel as $key => $label)
                    <option value="{{ $key }}" @selected(request('role') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Filter</button>
                <button type="button" class="btn btn-sm btn-success ms-auto" id="btn-buat-akun"><i class="bi bi-person-plus"></i> Buat Akun Staf</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Nama</th><th>Role</th><th>Status</th><th>Login terakhir</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            @forelse($users as $u)
                @php $terlindungi = $u->id === auth()->id() || $u->isSuperAdmin(); @endphp
                <tr>
                    <td>
                        <div class="fw-semibold">
                            {{ $u->name }}
                            @if($u->isSuperAdmin())<span class="badge bg-dark ms-1">Super Admin</span>@endif
                            @if($u->is_dummy)<span class="badge bg-info-subtle text-info-emphasis border ms-1">SIMULASI</span>@endif
                        </div>
                        <div class="text-muted">{{ $u->email }}</div>
                    </td>
                    <td>{{ $roleLabel[$u->role] ?? $u->role }}</td>
                    <td>
                        @if($u->is_active)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Aktif</span>
                        @else
                            <span class="badge bg-secondary">Nonaktif</span>
                        @endif
                    </td>
                    <td class="text-muted">{{ $u->last_login_at?->translatedFormat('d M Y H:i') ?? '–' }}</td>
                    <td class="text-end text-nowrap">
                        @if($terlindungi)
                            <span class="text-muted">–</span>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-ubah"
                                    data-url="{{ route('super-admin.akun.update', $u) }}"
                                    data-name="{{ $u->name }}" data-email="{{ $u->email }}"
                                    data-role="{{ array_key_exists($u->role, $roleStaf) ? $u->role : '' }}">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-warning btn-aksi" title="Reset password"
                                    data-url="{{ route('super-admin.akun.reset-password', $u) }}"
                                    data-confirm="Reset password {{ $u->email }}? Password sementara akan ditampilkan sekali.">
                                <i class="bi bi-key"></i>
                            </button>
                            <button type="button" class="btn btn-sm {{ $u->is_active ? 'btn-outline-danger' : 'btn-outline-success' }} btn-aksi"
                                    title="{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                    data-url="{{ route('super-admin.akun.toggle-active', $u) }}"
                                    data-confirm="{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $u->email }}?">
                                <i class="bi {{ $u->is_active ? 'bi-person-x' : 'bi-person-check' }}"></i>
                            </button>
                            <form method="POST" action="{{ route('super-admin.akun.impersonate', $u) }}" class="d-inline"
                                  onsubmit="return confirm('Login sebagai {{ $u->email }}? Aksi ini tercatat di audit log.')">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary" title="Login sebagai"><i class="bi bi-box-arrow-in-right"></i></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada akun.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">{{ $users->links() }}</div>
</div>

{{-- Modal buat / ubah akun --}}
<div class="modal fade" id="modalAkun" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="formAkun">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAkunTitle">Buat Akun Staf</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small">Nama</label>
                    <input type="text" name="name" class="form-control" required maxlength="100">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Email</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-2" id="wrapRole">
                    <label class="form-label small">Role</label>
                    <select name="role" class="form-select">
                        @foreach($roleStaf as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">TUK, asesor, dan asesi dibuat lewat menu masing-masing.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const csrf  = document.querySelector('meta[name="csrf-token"]').content;
    const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAkun'));
    const form  = document.getElementById('formAkun');
    let target  = { url: null, method: 'POST' };

    const kirim = async (url, method, body) => {
        const r = await fetch(url, {
            method, headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(body || {}),
        });
        const data = await r.json().catch(() => ({}));
        if (!r.ok) {
            const msg = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Gagal.');
            throw new Error(msg);
        }
        return data;
    };

    const tampilkanHasil = async (data) => {
        if (data.password) {
            await Swal.fire({
                icon: 'success', title: data.message,
                html: `Password sementara (hanya ditampilkan sekali):<br><code class="fs-5 user-select-all">${data.password}</code>
                       <div class="small text-muted mt-2">Pengguna diminta mengganti password setelah login.</div>`,
            });
        } else {
            await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, timer: 1500, showConfirmButton: false });
        }
        location.reload();
    };

    document.getElementById('btn-buat-akun').addEventListener('click', () => {
        form.reset();
        target = { url: @json(route('super-admin.akun.store')), method: 'POST' };
        document.getElementById('modalAkunTitle').textContent = 'Buat Akun Staf';
        document.getElementById('wrapRole').style.display = '';
        modal().show();
    });

    document.querySelectorAll('.btn-ubah').forEach(btn => btn.addEventListener('click', () => {
        target = { url: btn.dataset.url, method: 'PUT' };
        form.name.value  = btn.dataset.name;
        form.email.value = btn.dataset.email;
        document.getElementById('modalAkunTitle').textContent = 'Ubah Akun';
        document.getElementById('wrapRole').style.display = btn.dataset.role ? '' : 'none';
        if (btn.dataset.role) form.role.value = btn.dataset.role;
        modal().show();
    }));

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const body = { name: form.name.value, email: form.email.value };
        if (document.getElementById('wrapRole').style.display !== 'none') body.role = form.role.value;
        try {
            const data = await kirim(target.url, target.method, body);
            modal().hide();
            await tampilkanHasil(data);
        } catch (err) {
            Swal.fire('Gagal', err.message, 'error');
        }
    });

    document.querySelectorAll('.btn-aksi').forEach(btn => btn.addEventListener('click', async () => {
        const ok = await Swal.fire({ title: btn.dataset.confirm, icon: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal' });
        if (!ok.isConfirmed) return;
        try {
            await tampilkanHasil(await kirim(btn.dataset.url, 'POST'));
        } catch (err) {
            Swal.fire('Gagal', err.message, 'error');
        }
    }));
})();
</script>
@endpush
