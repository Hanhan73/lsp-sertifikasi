<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HonorPaymentDetail extends Model
{
    protected $fillable = [
        'honor_payment_id',
        'schedule_id',
        'jumlah_asesi',
        'honor_per_asesi',
        'subtotal',
        'uang_harian_per_hari',
        'uang_harian_hari',
        'uang_harian',
    ];

    protected $casts = [
        'uang_harian_per_hari' => 'integer',
        'uang_harian_hari'     => 'integer',
        'uang_harian'          => 'integer',
    ];

    /** Uang harian bersifat opsional per jadwal; 0 = tidak ada */
    public function getAdaUangHarianAttribute(): bool
    {
        return (int) $this->uang_harian > 0;
    }

    /** Honor + uang harian untuk jadwal ini */
    public function getJumlahAttribute(): int
    {
        return (int) $this->subtotal + (int) $this->uang_harian;
    }

    public function honorPayment()
    {
        return $this->belongsTo(HonorPayment::class);
    }

    public function schedule()
    {
        return $this->belongsTo(Schedule::class)->with(['skema', 'tuk']);
    }
}