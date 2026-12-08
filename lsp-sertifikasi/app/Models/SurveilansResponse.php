<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SurveilansResponse extends Model
{
    protected $table = 'surveilans_responses';

    protected $fillable = [
        'asesmen_id',
        'asesi_id',
        'jawaban',
        'status_pekerjaan',
        'kesesuaian_pekerjaan',
        'relevansi',
        'ada_kendala',
        'butuh_pelatihan_lanjutan',
        'rata_penerapan',
        'rata_manfaat',
        'petugas_surveilans',
        'petugas_id',
        'ttd_petugas',
        'diverifikasi_at',
        'submitted_at',
    ];

    protected $casts = [
        'jawaban'         => 'array',
        'ada_kendala'     => 'boolean',
        'rata_penerapan'  => 'float',
        'rata_manfaat'    => 'float',
        'diverifikasi_at' => 'datetime',
        'submitted_at'    => 'datetime',
    ];

    public function isVerified(): bool
    {
        return $this->diverifikasi_at !== null;
    }

    public function getTtdPetugasImageAttribute(): ?string
    {
        if (!$this->ttd_petugas) {
            return null;
        }

        return str_starts_with($this->ttd_petugas, 'data:image')
            ? $this->ttd_petugas
            : 'data:image/png;base64,' . $this->ttd_petugas;
    }

    public function asesmen()
    {
        return $this->belongsTo(Asesmen::class);
    }

    public function asesi()
    {
        return $this->belongsTo(User::class, 'asesi_id');
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /** Nilai satu jawaban (key dari config/surveilans.php). */
    public function jawab(string $key, mixed $default = null): mixed
    {
        return data_get($this->jawaban, $key, $default);
    }
}
