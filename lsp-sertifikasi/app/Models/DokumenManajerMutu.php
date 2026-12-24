<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen modul Manajer Mutu. Arsip, Pedoman, dan Dokumen Mutu memakai
 * tabel yang sama, dibedakan kolom `jenis`.
 */
class DokumenManajerMutu extends Model
{
    protected $table = 'dokumen_manajer_mutu';

    /** Satu-satunya daftar jenis: dipakai route, controller, sidebar, dan dashboard. */
    public const JENIS = [
        'arsip'        => ['label' => 'Arsip',        'icon' => 'bi-archive',             'warna' => 'primary'],
        'pedoman'      => ['label' => 'Pedoman',      'icon' => 'bi-book',                'warna' => 'success'],
        'dokumen_mutu' => ['label' => 'Dokumen Mutu', 'icon' => 'bi-file-earmark-check',  'warna' => 'warning'],
    ];

    /** Ekstensi yang boleh diunggah. */
    public const EKSTENSI = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'];

    /**
     * MIME hasil deteksi isi file (fileinfo) yang diterima per ekstensi.
     * PDF & gambar ketat karena ditampilkan inline. File Office lebih longgar karena
     * fileinfo sering membaca .docx/.xlsx/.pptx sebagai zip dan .doc/.xls/.ppt sebagai
     * kontainer OLE; file Office hanya bisa di-download, tidak pernah ditampilkan.
     */
    private const OLE    = ['application/vnd.ms-office', 'application/x-ole-storage', 'application/cdfv2'];
    private const OOXML  = ['application/zip', 'application/x-zip-compressed'];

    public const MIME_PER_EKSTENSI = [
        'pdf'  => ['application/pdf', 'application/x-pdf'],
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png'  => ['image/png'],
        'doc'  => ['application/msword', ...self::OLE],
        'xls'  => ['application/vnd.ms-excel', ...self::OLE],
        'ppt'  => ['application/vnd.ms-powerpoint', ...self::OLE],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::OOXML],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::OOXML],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::OOXML],
    ];

    /** Batas ukuran file dalam KB (20 MB). */
    public const MAKS_KB = 20480;

    protected $fillable = [
        'jenis',
        'nama_dokumen',
        'kategori',
        'tanggal_dokumen',
        'file_path',
        'file_name',
        'file_mime',
        'file_size',
        'uploaded_by',
    ];

    protected $casts = [
        'tanggal_dokumen' => 'date',
        'file_size'       => 'integer',
    ];

    public static function jenisInfo(string $jenis): array
    {
        return self::JENIS[$jenis] ?? abort(404);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getEkstensiAttribute(): string
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    /** 'pdf', 'image', atau 'other' (Word/Excel/PowerPoint, tanpa preview). */
    public function getPreviewKindAttribute(): string
    {
        return match ($this->ekstensi) {
            'pdf'                 => 'pdf',
            'jpg', 'jpeg', 'png'  => 'image',
            default               => 'other',
        };
    }

    /** Content-Type untuk preview inline, ditentukan dari daftar tetap, bukan dari input user. */
    public function getPreviewMimeAttribute(): ?string
    {
        return match ($this->ekstensi) {
            'pdf'         => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            default       => null,
        };
    }

    public function getIkonFileAttribute(): string
    {
        return match ($this->ekstensi) {
            'pdf'                 => 'bi-file-earmark-pdf text-danger',
            'doc', 'docx'         => 'bi-file-earmark-word text-primary',
            'xls', 'xlsx'         => 'bi-file-earmark-excel text-success',
            'ppt', 'pptx'         => 'bi-file-earmark-ppt text-warning',
            'jpg', 'jpeg', 'png'  => 'bi-file-earmark-image text-info',
            default               => 'bi-file-earmark text-secondary',
        };
    }

    public function getUkuranLabelAttribute(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        }
        return $bytes . ' B';
    }
}
