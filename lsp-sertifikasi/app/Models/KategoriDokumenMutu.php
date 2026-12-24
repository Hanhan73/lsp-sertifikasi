<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Master kategori untuk Direktori > Dokumen (Sistem Manajemen Mutu). */
class KategoriDokumenMutu extends Model
{
    protected $table = 'kategori_dokumen_mutu';

    protected $fillable = ['nama'];

    public function dokumens(): HasMany
    {
        return $this->hasMany(DokumenManajerMutu::class, 'kategori_id');
    }
}
