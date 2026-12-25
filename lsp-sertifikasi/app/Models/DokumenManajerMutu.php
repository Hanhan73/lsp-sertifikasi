<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Direktori Sistem Manajemen Mutu. Dokumen, MUK, TUK, Skema, dan Pedoman memakai
 * tabel yang sama, dibedakan kolom `jenis`.
 *
 * Direktori TUK & Skema hanya kumpulan file: tidak terhubung ke tabel `tuks` / `skemas`,
 * dan status di sini tidak memengaruhi `skemas.is_active`.
 * MUK punya halaman sendiri (Tahun → Skema → Folder → File, lihat MukController): file MUK
 * menunjuk ke folder lewat `muk_folder_id`, status Berlaku diatur per tahun. Kolom `skema_id`
 * hanya sisa MUK versi lama.
 */
class DokumenManajerMutu extends Model
{
    protected $table = 'dokumen_manajer_mutu';

    /**
     * Satu-satunya daftar jenis: dipakai route, controller, validasi, view, sidebar, dan dashboard.
     * punya_kategori → wajib pilih kategori dari master; punya_status → Berlaku / Tidak Berlaku;
     * grup → letak menu di sidebar (lihat GRUP); route → jenis dengan halaman sendiri (bukan DokumenController).
     */
    public const JENIS = [
        'dokumen'      => ['label' => 'Dokumen',      'keterangan' => 'Dokumen mutu LSP',                    'icon' => 'bi-folder2-open',  'warna' => 'primary',   'punya_kategori' => true,  'punya_status' => false, 'grup' => 'direktori'],
        'muk'          => ['label' => 'MUK',          'keterangan' => 'Materi Uji Kompetensi per tahun & skema', 'icon' => 'bi-journal-check', 'warna' => 'info', 'punya_kategori' => false, 'punya_status' => false, 'grup' => 'direktori', 'route' => 'manajer-mutu.muk.index'],
        'tuk'          => ['label' => 'TUK',          'keterangan' => 'Tempat Uji Kompetensi',               'icon' => 'bi-building',      'warna' => 'secondary', 'punya_kategori' => false, 'punya_status' => false, 'grup' => 'direktori'],
        'skema'        => ['label' => 'Skema',        'keterangan' => 'Skema Sertifikasi',                   'icon' => 'bi-diagram-3',     'warna' => 'success',   'punya_kategori' => false, 'punya_status' => true, 'grup' => 'direktori'],
        'pedoman'      => ['label' => 'Pedoman',      'keterangan' => 'Pedoman LSP',                         'icon' => 'bi-book',          'warna' => 'warning',   'punya_kategori' => false, 'punya_status' => true, 'grup' => 'direktori'],
        'dokumen-mutu' => ['label' => 'Dokumen Mutu', 'keterangan' => 'Dokumen mutu untuk audit & surveilans', 'icon' => 'bi-patch-check',   'warna' => 'danger',    'punya_kategori' => false, 'punya_status' => true, 'grup' => 'audit'],
    ];

    /** Kelompok menu di sidebar manajer mutu. */
    public const GRUP = [
        'direktori' => 'Direktori',
        'audit'     => 'Audit & Surveilans',
    ];

    /** Jenis yang dikelola DokumenController (tanpa halaman sendiri). */
    public static function jenisUmum(): array
    {
        return array_keys(array_filter(self::JENIS, fn ($j) => ! isset($j['route'])));
    }

    /** URL halaman daftar satu jenis. */
    public static function urlJenis(string $jenis): string
    {
        $info = self::JENIS[$jenis];
        return isset($info['route']) ? route($info['route']) : route('manajer-mutu.dokumen.index', $jenis);
    }

    /** @return array<string, array> jenis milik satu grup */
    public static function jenisGrup(string $grup): array
    {
        return array_filter(self::JENIS, fn ($j) => $j['grup'] === $grup);
    }

    public const STATUS_BERLAKU       = 'berlaku';
    public const STATUS_TIDAK_BERLAKU = 'tidak_berlaku';

    public const STATUS = [
        self::STATUS_BERLAKU       => 'Berlaku',
        self::STATUS_TIDAK_BERLAKU => 'Tidak Berlaku',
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
        'status',
        'nama_dokumen',
        'kategori_id',
        'skema_id',
        'muk_folder_id',
        'urutan',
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
        'urutan'          => 'integer',
    ];

    public static function jenisInfo(string $jenis): array
    {
        return self::JENIS[$jenis] ?? abort(404);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function skema(): BelongsTo
    {
        return $this->belongsTo(Skema::class);
    }

    public function mukFolder(): BelongsTo
    {
        return $this->belongsTo(MukFolder::class);
    }

    public function kategoriMaster(): BelongsTo
    {
        return $this->belongsTo(KategoriDokumenMutu::class, 'kategori_id');
    }

    public function getStatusLabelAttribute(): ?string
    {
        return self::STATUS[$this->status] ?? null;
    }

    public function isBerlaku(): bool
    {
        return $this->status === self::STATUS_BERLAKU;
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
