<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    /**
     * Show profile — redirect ke view sesuai role
     */
    public function show()
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return view('profile.admin', compact('user'));
        }

        if ($user->isTuk()) {
            $user->load('tuk');
            return view('profile.tuk', compact('user'));
        }

        if ($user->isAsesor()) {
            $user->load('asesor');
            $user->load('asesor.rekenings');
            $user->load('asesor.rekeningUtama');
            $user->load('asesor.documents');
            return view('profile.asesor', compact('user'));
        }

        if ($user->isAsesi()) {
            $user->load('asesmen');
            return view('profile.asesi', compact('user'));
        }

        if ($user->isBendahara()) {
            return view('profile.bendahara', compact('user'));
        }

        if ($user->isManajerSertifikasi()) {
            return view('profile.manajer_sertifikasi', compact('user'));
        }

        if ($user->isManajerMutu()) {
            return view('profile.manajer_mutu', compact('user'));
        }

        if ($user->isDirektur()) {
            return view('profile.direktur', compact('user'));
        }

        return view('profile.admin', compact('user'));
    }

    /**
     * Update info dasar (name / email) — berlaku untuk semua role
     */
    public function updateInfo(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'name'  => 'required|string|max:255',
            'email' => 'required|string|max:255|unique:users,email,' . $user->id,
        ]);

        $user->update([
            'name'  => $request->name,
            'email' => $request->email,
        ]);

        if ($user->isTuk() && $user->tuk) {
            $user->tuk->update(['name' => $request->name]);
        }

        if ($user->isAsesor() && $user->asesor) {
            $user->asesor->update(['nama' => $request->name]);
        }

        return back()->with('success', 'Informasi profil berhasil diupdate!');
    }

/**
     * Update data identitas Asesor (nama, NIK, TTL, alamat, dll) — self-service oleh asesor sendiri.
     * Semua field data asesor termasuk status_reg & expire_date sekarang bisa diubah asesor sendiri.
     */
    public function updateAsesorData(Request $request)
    {
        $user   = auth()->user();
        $asesor = $user->asesor;

        abort_unless($asesor, 403, 'Data asesor tidak ditemukan.');

        $validated = $request->validate([
            'nama'          => 'required|string|max:255',
            'nik'           => 'required|string|max:16|unique:asesors,nik,' . $asesor->id,
            'npwp'          => 'nullable|string|max:30',
            'tempat_lahir'  => 'required|string|max:255',
            'tanggal_lahir' => 'required|date',
            'jenis_kelamin' => 'required|in:L,P',
            'alamat'        => 'nullable|string',
            'kota'          => 'nullable|string|max:255',
            'provinsi'      => 'nullable|string|max:255',
            'telepon'       => 'nullable|string|max:20',
            'no_reg_met'    => 'nullable|string|max:255',
            'no_blanko'     => 'nullable|string|max:255',
            'siap_kerja'    => 'required|in:Memiliki,Tidak',
            'status_reg'    => 'required|in:aktif,expire,nonaktif',
            'expire_date'   => 'nullable|required_if:status_reg,expire|date',
        ], [
            'nik.unique' => 'NIK ini sudah terdaftar untuk asesor lain.',
            'expire_date.required_if' => 'Tanggal expire wajib diisi jika status Expire.',
        ]);

        // Kalau status bukan expire, kosongkan expire_date biar nggak nyangkut data lama
        if ($validated['status_reg'] !== 'expire') {
            $validated['expire_date'] = null;
        }

        $asesor->update($validated);

        // Sinkronkan nama ke akun user juga (biar konsisten sama pola updateInfo)
        $user->update(['name' => $validated['nama']]);

        return back()->with('success', 'Data identitas berhasil diupdate!');
    }
    /**
     * Update password — berlaku untuk semua role
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = auth()->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password lama tidak sesuai.']);
        }

        $user->update([
            'password'            => Hash::make($request->password),
            'password_changed_at' => now(),
        ]);

        return back()->with('success', 'Password berhasil diubah!');
    }

    /**
     * Upload foto profil (User.photo_path) — admin, tuk, asesi
     * Asesor punya foto di tabel asesors (foto_path) — pakai uploadFotoAsesor
     */
    public function uploadPhoto(Request $request)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        $user = auth()->user();

        if ($user->photo_path) {
            Storage::disk('public')->delete($user->photo_path);
        }

        $path = $request->file('photo')->store('profile-photos', 'public');

        $user->update([
            'photo_path' => $path
        ]);

        return back()->with('success', 'Foto profil berhasil diupdate!');
    }

    /**
     * Hapus foto profil
     */
    public function deletePhoto()
    {
        $user = auth()->user();

        if ($user->photo_path) {
            Storage::disk('public')->delete($user->photo_path);
            $user->update(['photo_path' => null]);
            return back()->with('success', 'Foto profil berhasil dihapus!');
        }

        return back()->with('error', 'Tidak ada foto profil untuk dihapus.');
    }

    /**
     * Upload foto profil untuk Asesor (Asesor.foto_path, disk public_html)
     */
    public function uploadFotoAsesor(Request $request)
    {
        $request->validate([
            'foto' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'foto.required' => 'File foto wajib dipilih.',
            'foto.image'    => 'File harus berupa gambar.',
            'foto.mimes'    => 'Format foto harus JPG atau PNG.',
            'foto.max'      => 'Ukuran foto maksimal 2 MB.',
        ]);

        $user   = auth()->user();
        $asesor = $user->asesor;

        abort_unless($asesor, 403, 'Data asesor tidak ditemukan.');

        if ($asesor->foto_path) {
            Storage::disk('public_html')->delete($asesor->foto_path);
        }

        $path = $request->file('foto')->store('asesors/foto', 'public_html');

        $asesor->update(['foto_path' => $path]);

        return back()->with('success', 'Foto profil berhasil diupdate!');
    }

    /**
     * Hapus foto profil Asesor (Asesor.foto_path, disk public_html)
     */
    public function deleteFotoAsesor()
    {
        $user   = auth()->user();
        $asesor = $user->asesor;

        abort_unless($asesor, 403, 'Data asesor tidak ditemukan.');

        if (!$asesor->foto_path) {
            return back()->with('error', 'Tidak ada foto profil untuk dihapus.');
        }

        Storage::disk('public_html')->delete($asesor->foto_path);
        $asesor->update(['foto_path' => null]);

        return back()->with('success', 'Foto profil berhasil dihapus!');
    }
}