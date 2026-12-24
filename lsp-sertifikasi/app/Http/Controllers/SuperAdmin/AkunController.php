<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Super admin: kelola akun semua user + login sebagai. */
class AkunController extends Controller
{
    /** Role yang boleh dibuat / diganti di sini. TUK, asesor, asesi lewat menu masing-masing. */
    public const ROLE_STAF = [
        'admin'               => 'Admin',
        'direktur'            => 'Direktur',
        'manajer_sertifikasi' => 'Manajer Sertifikasi',
        'manajer_mutu'        => 'Manajer Mutu',
        'bendahara'           => 'Bendahara',
    ];

    public const ROLE_LABEL = self::ROLE_STAF + [
        'tuk'    => 'TUK',
        'asesor' => 'Asesor',
        'asesi'  => 'Asesi',
    ];

    public const DASHBOARD = [
        'admin'               => 'admin.dashboard',
        'direktur'            => 'direktur.dashboard',
        'manajer_sertifikasi' => 'manajer-sertifikasi.index',
        'manajer_mutu'        => 'manajer-mutu.dashboard',
        'bendahara'           => 'bendahara.dashboard',
        'tuk'                 => 'tuk.dashboard',
        'asesor'              => 'asesor.dashboard',
        'asesi'               => 'asesi.dashboard',
    ];

    public function index(Request $request)
    {
        $users = User::query()
            ->when($request->filled('role'), fn($q) => $q->where('role', $request->role))
            ->when($request->status === 'aktif', fn($q) => $q->where('is_active', true))
            ->when($request->status === 'nonaktif', fn($q) => $q->where('is_active', false))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . trim($request->q) . '%';
                $q->where(fn($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderByRaw("FIELD(role, 'admin', 'direktur', 'manajer_sertifikasi', 'manajer_mutu', 'bendahara', 'tuk', 'asesor', 'asesi')")
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('super-admin.akun.index', [
            'users'     => $users,
            'roleLabel' => self::ROLE_LABEL,
            'roleStaf'  => self::ROLE_STAF,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->email))]);
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role'  => ['required', Rule::in(array_keys(self::ROLE_STAF))],
        ]);

        $password = $this->passwordSementara();
        $user = User::create($data + [
            'password'          => Hash::make($password),
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);

        AuditLogger::log('akun.buat', $user, "Membuat akun {$user->role} {$user->email}", ['role' => $user->role]);

        return response()->json([
            'success'  => true,
            'message'  => "Akun {$user->email} dibuat.",
            'password' => $password,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->tolakAkunTerlindungi($user);

        $request->merge(['email' => strtolower(trim((string) $request->email))]);
        $rules = [
            'name'  => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ];
        if (array_key_exists($user->role, self::ROLE_STAF)) {
            $rules['role'] = ['required', Rule::in(array_keys(self::ROLE_STAF))];
        }
        $data = $request->validate($rules);

        $before = $user->only(array_keys($data));
        $user->update($data);
        $changes = collect($data)->filter(fn($v, $k) => $before[$k] !== $v)
            ->map(fn($v, $k) => ['dari' => $before[$k], 'ke' => $v])->all();

        if ($changes) {
            AuditLogger::log('akun.ubah', $user, "Mengubah akun {$user->email}", $changes);
        }

        return response()->json(['success' => true, 'message' => 'Akun diperbarui.']);
    }

    public function resetPassword(User $user)
    {
        $this->tolakAkunTerlindungi($user);

        $password = $this->passwordSementara();
        $user->forceFill(['password' => Hash::make($password), 'password_changed_at' => null])->save();

        AuditLogger::log('akun.reset_password', $user, "Reset password {$user->email}");

        return response()->json([
            'success'  => true,
            'message'  => "Password {$user->email} direset.",
            'password' => $password,
        ]);
    }

    public function toggleActive(User $user)
    {
        $this->tolakAkunTerlindungi($user);

        $user->forceFill(['is_active' => !$user->is_active])->save();
        AuditLogger::log($user->is_active ? 'akun.aktif' : 'akun.nonaktif', $user,
            ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . " akun {$user->email}");

        return response()->json([
            'success' => true,
            'message' => $user->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan dan akan keluar otomatis.',
        ]);
    }

    public function impersonate(Request $request, User $user)
    {
        $this->tolakAkunTerlindungi($user);
        abort_unless(isset(self::DASHBOARD[$user->role]), 403, 'Role tidak didukung.');

        $admin = $request->user();
        session([
            'impersonate_original_id'   => $admin->id,
            'impersonate_original_role' => $admin->role,
        ]);
        Auth::login($user);
        AuditLogger::log('impersonate.mulai', $user, "{$admin->email} login sebagai {$user->email}");

        return redirect()->route(self::DASHBOARD[$user->role])
            ->with('info', 'Sedang login sebagai ' . $user->name);
    }

    /** Diri sendiri & super admin lain tidak bisa diubah/di-reset/dinonaktifkan/di-impersonate dari sini. */
    private function tolakAkunTerlindungi(User $user): void
    {
        abort_if($user->id === auth()->id(), 403, 'Tidak bisa mengubah akun sendiri dari halaman ini.');
        abort_if($user->isSuperAdmin(), 403, 'Akun super admin lain tidak bisa diubah dari halaman ini.');
    }

    private function passwordSementara(): string
    {
        return 'Lsp-' . Str::password(8, symbols: false);
    }
}
