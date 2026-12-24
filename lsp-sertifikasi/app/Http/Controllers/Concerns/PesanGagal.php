<?php

namespace App\Http\Controllers\Concerns;

/**
 * Pesan error untuk pengguna saat simpan transaksi keuangan gagal.
 * Pesan dari aturan bisnis (HttpException / RuntimeException, mis. "Akun CoA [x] tidak ditemukan")
 * aman dan berguna; error lain (mis. SQL) tidak ditampilkan. Detailnya dicatat lewat report().
 */
trait PesanGagal
{
    protected function alasanGagal(\Throwable $e): string
    {
        report($e);

        if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException || $e instanceof \RuntimeException
            && !$e instanceof \Illuminate\Database\QueryException) {
            return $e->getMessage();
        }

        return 'Terjadi kesalahan sistem; detail tercatat di log server. Silakan hubungi admin.';
    }
}
