<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiayaOperasional extends Model
{
    protected $table = 'biaya_operasional';

    protected $fillable = [
        'nomor',
        'tanggal',
        'uraian',
        'nama_penerima',
        'asesor_id',
        'tarif',
        'jumlah',
        'total',
        'bukti_transaksi',
        'bukti_kegiatan',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'tarif'   => 'integer',
        'jumlah'  => 'integer',
        'total'   => 'integer',
    ];

    // ── Relations ──────────────────────────────────────────────────────────

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Generate nomor otomatis: BO-YYYY-NNN
     */
    public static function generateNomor(): string
    {
        // Lanjut dari nomor terbesar tahun ini (bukan jumlah baris) supaya tidak bentrok setelah ada yang dihapus.
        $prefix = 'OPS-' . now()->year . '-';
        $next   = (static::where('nomor', 'like', $prefix . '%')->pluck('nomor')
            ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0) + 1;

        while (static::where('nomor', $prefix . str_pad($next, 3, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return $prefix . str_pad($next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * URL bukti transaksi, dilayani aplikasi (tanpa storage:link)
     */
    public function getBuktiTransaksiUrlAttribute(): ?string
    {
        if (!$this->bukti_transaksi) return null;
        return route('biaya-operasional.bukti', [$this, 'transaksi']);
    }

    /** Bukti transaksi boleh gambar atau PDF; PDF ditampilkan sebagai ikon, bukan <img>. */
    public function getBuktiTransaksiIsPdfAttribute(): bool
    {
        return $this->bukti_transaksi
            && strtolower(pathinfo($this->bukti_transaksi, PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * URL bukti kegiatan, dilayani aplikasi (tanpa storage:link)
     */
    public function getBuktiKegiatanUrlAttribute(): ?string
    {
        if (!$this->bukti_kegiatan) return null;
        return route('biaya-operasional.bukti', [$this, 'kegiatan']);
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Asesor::class, 'asesor_id');
    }
}
