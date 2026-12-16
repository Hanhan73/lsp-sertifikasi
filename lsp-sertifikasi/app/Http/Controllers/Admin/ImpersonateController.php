<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * "Login sebagai" akun simulasi (is_dummy): asesi, TUK, asesor.
 * Memakai mekanisme impersonate yang sudah ada (session impersonate_original_id,
 * banner di layouts.app, kembali lewat admin.asesi.impersonate.stop).
 */
class ImpersonateController extends Controller
{
    public const DASHBOARD = [
        'asesi'  => 'asesi.dashboard',
        'tuk'    => 'tuk.dashboard',
        'asesor' => 'asesor.dashboard',
    ];

    public function start(Request $request, User $user)
    {
        abort_unless($user->is_dummy, 403, 'Login sebagai dari halaman ini hanya untuk akun simulasi.');
        abort_unless(isset(self::DASHBOARD[$user->role]), 403, 'Role akun ini tidak didukung.');

        $admin = $request->user();

        // Demo tidak tertahan di layar ganti password pertama kali, kecuali asesi:
        // untuk asesi, Lompat tahap yang menentukan (kolektif "Terdaftar" sengaja
        // menampilkan layar ganti password).
        if (!$user->password_changed_at && $user->role !== 'asesi') {
            $user->forceFill(['password_changed_at' => now()])->save();
        }

        session([
            'impersonate_original_id'   => $admin->id,
            'impersonate_original_role' => $admin->role,
        ]);
        Auth::login($user);

        \App\Services\AuditLogger::log('impersonate.mulai', $user, "Login sebagai akun simulasi {$user->email}");
        Log::info("[Impersonate] Admin #{$admin->id} login sebagai akun simulasi #{$user->id} ({$user->email})");

        return redirect()->route(self::DASHBOARD[$user->role])
            ->with('info', 'Sedang login sebagai akun simulasi ' . $user->name);
    }
}
