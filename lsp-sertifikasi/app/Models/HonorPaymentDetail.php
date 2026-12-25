<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HonorPaymentDetail extends Model
{
    protected $fillable = [
        'honor_payment_id',
        'schedule_id',
        'tanggal_asesmen',
        'skema_nama',
        'tuk_nama',
        'jumlah_asesi',
        'honor_per_asesi',
        'subtotal',
        'uang_harian_per_hari',
        'uang_harian_hari',
        'uang_harian',
    ];

    protected $casts = [
        'tanggal_asesmen'      => 'date',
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

    /** Nama skema: isian bendahara (honor historis) diutamakan, lalu skema jadwal */
    public function getSkemaLabelAttribute(): string
    {
        return $this->skema_nama ?: ($this->schedule?->skema?->name ?? '-');
    }

    /** Nama TUK: isian bendahara (honor historis) diutamakan, lalu TUK jadwal */
    public function getTukLabelAttribute(): string
    {
        return $this->tuk_nama ?: ($this->schedule?->tuk?->name ?? '-');
    }

    /** Tanggal asesmen: isian bendahara (honor historis) diutamakan, lalu tanggal jadwal */
    public function getTanggalLabelAttribute(): ?\Carbon\Carbon
    {
        return $this->tanggal_asesmen ?? $this->schedule?->assessment_date;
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