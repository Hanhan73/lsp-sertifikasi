<?php
// app/Models/JournalEntry.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    protected $fillable = [
        'tanggal',
        'nomor',
        'keterangan',
        'ref_type',
        'ref_id',
        'created_by',
    ];

    protected $casts = ['tanggal' => 'date'];

    public function lines()
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateNomor(): string
    {
        // Lanjut dari nomor terbesar tahun ini, bukan dari jumlah baris: kalau ada jurnal yang
        // dihapus (hapus kwitansi honor, edit/hapus biaya ops), hitungan jumlah akan menghasilkan
        // nomor yang sudah dipakai → melanggar unique dan jurnal baru gagal dibuat.
        $prefix = 'JRN-' . now()->year . '-';
        $next   = (static::where('nomor', 'like', $prefix . '%')
            ->pluck('nomor')
            ->map(fn ($n) => (int) substr($n, strlen($prefix)))
            ->max() ?? 0) + 1;

        while (static::where('nomor', $prefix . str_pad($next, 4, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    // Cek apakah jurnal sudah ada untuk transaksi ini
    public static function existsFor(string $refType, int $refId): bool
    {
        return static::where('ref_type', $refType)->where('ref_id', $refId)->exists();
    }
}
