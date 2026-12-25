<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** Skema MUK di satu tahun. Nama diketik manual, tidak terhubung ke tabel skemas. */
class MukSkema extends Model
{
    protected $table = 'muk_skema';

    protected $fillable = ['muk_tahun_id', 'nama'];

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(MukTahun::class, 'muk_tahun_id');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(MukFolder::class)->orderBy('nama');
    }

    public function dokumens(): HasManyThrough
    {
        return $this->hasManyThrough(DokumenManajerMutu::class, MukFolder::class, 'muk_skema_id', 'muk_folder_id');
    }
}
