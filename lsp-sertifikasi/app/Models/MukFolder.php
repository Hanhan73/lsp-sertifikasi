<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Folder di dalam skema MUK (mis. Metode Portofolio, Contoh Output TPD). Satu tingkat saja. */
class MukFolder extends Model
{
    protected $table = 'muk_folder';

    protected $fillable = ['muk_skema_id', 'nama'];

    public function skema(): BelongsTo
    {
        return $this->belongsTo(MukSkema::class, 'muk_skema_id');
    }

    public function dokumens(): HasMany
    {
        return $this->hasMany(DokumenManajerMutu::class, 'muk_folder_id');
    }

    /** File berurutan: nomor urut dulu (yang tanpa nomor di akhir), lalu nama. */
    public function dokumensUrut(): HasMany
    {
        return $this->dokumens()->orderByRaw('urutan IS NULL')->orderBy('urutan')->orderBy('nama_dokumen');
    }
}
