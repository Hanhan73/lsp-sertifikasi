<?php

/**
 * Tandai / cabut tanda super admin pada akun ADMIN. Satu-satunya cara mengubah
 * users.is_super_admin (sengaja tidak bisa lewat aplikasi).
 *
 * Jalankan di server:
 *   SUPER_EMAIL=nama@domain.com php artisan tinker --execute="require base_path('scripts/tinker/set_super_admin.php');"
 * Cabut:
 *   SUPER_EMAIL=nama@domain.com SUPER_OFF=1 php artisan tinker --execute="require base_path('scripts/tinker/set_super_admin.php');"
 * Tanpa SUPER_EMAIL: hanya menampilkan daftar super admin saat ini.
 */

use App\Models\User;

$email = strtolower(trim((string) getenv('SUPER_EMAIL')));
$off   = getenv('SUPER_OFF') === '1';

if ($email !== '') {
    $user = User::where('email', $email)->first();

    if (!$user) {
        echo "  [GAGAL] User {$email} tidak ditemukan." . PHP_EOL;
    } elseif ($user->role !== 'admin') {
        echo "  [GAGAL] {$email} ber-role '{$user->role}'. Super admin harus akun ber-role admin." . PHP_EOL;
    } else {
        $user->forceFill(['is_super_admin' => !$off])->save();
        \App\Models\AuditLog::create([
            'user_id' => $user->id, 'action' => 'akun.ubah',
            'subject_type' => $user->getMorphClass(), 'subject_id' => $user->id,
            'description' => ($off ? 'Tanda super admin dicabut' : 'Ditandai sebagai super admin') . ' lewat script server',
        ]);
        echo '  [OK] ' . $email . ($off ? ' bukan lagi super admin.' : ' sekarang super admin.') . PHP_EOL;
    }
}

echo PHP_EOL . 'Super admin saat ini:' . PHP_EOL;
foreach (User::where('is_super_admin', true)->get() as $u) {
    echo "  - {$u->name} <{$u->email}>" . PHP_EOL;
}
