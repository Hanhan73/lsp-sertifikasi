<?php

/*
|--------------------------------------------------------------------------
| Honor Asesor — Uang Harian
|--------------------------------------------------------------------------
| uang_harian_default : isian awal nominal per hari di form kwitansi (tetap bisa diubah bendahara).
| akun_uang_harian    : kode akun beban untuk uang harian di jurnal pengakuan honor.
|                       Sama dengan akun honor (5-001) → digabung satu baris "Beban honor".
|                       Diganti kode lain (akun harus sudah ada di Chart of Account) → baris beban dipisah.
*/

return [
    'akun_honor'          => '5-001',
    'akun_uang_harian'    => env('HONOR_AKUN_UANG_HARIAN', '5-001'),
    'uang_harian_default' => 500000,
    'uang_harian_max_hari' => 31,
];
