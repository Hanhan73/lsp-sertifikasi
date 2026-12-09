<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang dinonaktifkan langsung keluar di request berikutnya
 * (sebelumnya is_active hanya dicek saat login).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Saat admin "login sebagai" akun yang nonaktif, tetap izinkan kembali ke admin.
        if ($user && !$user->is_active && !$request->routeIs('admin.asesi.impersonate.stop')) {
            if (session()->has('impersonate_original_id')) {
                return $next($request);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda tidak aktif. Hubungi administrator.']);
        }

        return $next($request);
    }
}
