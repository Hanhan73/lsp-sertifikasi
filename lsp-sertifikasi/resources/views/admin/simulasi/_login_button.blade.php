<form method="POST" action="{{ route('admin.simulasi.impersonate', $user) }}" class="d-inline">
    @csrf
    <button type="submit" class="btn btn-sm btn-outline-primary" title="Masuk sebagai {{ $user->email }}">
        <i class="bi bi-box-arrow-in-right"></i> Login
    </button>
</form>
