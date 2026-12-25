<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** Satu tahun MUK. Status Berlaku / Tidak Berlaku berlaku untuk semua file di tahun ini. */
class MukTahun extends Model
{
    protected $table = 'muk_tahun';

    protected $fillable = ['tahun', 'status'];

    protected $casts = ['tahun' => 'integer'];

    public function skemas(): HasMany
    {
        return $this->hasMany(MukSkema::class)->orderBy('nama');
    }

    public function folders(): HasManyThrough
    {
        return $this->hasManyThrough(MukFolder::class, MukSkema::class);
    }

    public function isBerlaku(): bool
    {
        return $this->status === DokumenManajerMutu::STATUS_BERLAKU;
    }

    public function getStatusLabelAttribute(): string
    {
        return DokumenManajerMutu::STATUS[$this->status] ?? $this->status;
    }
}
