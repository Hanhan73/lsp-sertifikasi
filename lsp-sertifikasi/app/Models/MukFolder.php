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

    /**
     * File urut sesuai nama file aslinya (urutan alami: "2 …" sebelum "10 …"),
     * jadi nomor di depan nama file tetap menentukan urutan tampilan.
     */
    public function dokumensUrut(): \Illuminate\Support\Collection
    {
        return $this->dokumens()->get()
            ->sortBy(fn ($d) => $d->file_name . ' ' . $d->nama_dokumen, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
