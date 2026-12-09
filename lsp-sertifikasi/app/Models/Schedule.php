<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'tuk_id',
        'skema_id',
        'assessment_date',
        'asesor_id',
        'assigned_by',
        'assigned_at',
        'assignment_notes',
        'start_time',
        'end_time',
        'location',
        'location_type',   // ← baru: 'offline' | 'online'
        'meeting_link',    // ← baru: URL meeting jika online
        'notes',
        'created_by',
        'institution_name', // ← baru: nama lembaga/instansi
        // Approval workflow
        'approval_status',
        'approval_notes',
        'approved_by',
        'approved_at',
        'rejected_at',
        // SK
        'sk_number',
        'sk_path',
        'assessment_start',
        // Daftar hadir sign lock
        'daftar_hadir_signed_at',
        'daftar_hadir_signed_by',
        // Dokumentasi foto
        'foto_dokumentasi_1',
        'foto_dokumentasi_2',
        'foto_uploaded_by',
        'foto_uploaded_at',
        // Catatan asesor
        'catatan_asesor',
        // Pembatalan (Koreksi Data super admin)
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'assessment_date'         => 'date',
        'approved_at'             => 'datetime',
        'rejected_at'             => 'datetime',
        'cancelled_at'            => 'datetime',
        'assigned_at'             => 'datetime',
        'assessment_start'        => 'boolean',
        'daftar_hadir_signed_at'  => 'datetime',
    ];

    public function isDaftarHadirSigned(): bool
    {
        return $this->daftar_hadir_signed_at !== null;
    }

    // =========================================================================
    // Relationships
    // =========================================================================

    public function asesmens()
    {
        return $this->hasMany(Asesmen::class);
    }

    public function tuk()
    {
        return $this->belongsTo(Tuk::class);
    }

    public function skema()
    {
        return $this->belongsTo(Skema::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function asesor()
    {
        return $this->belongsTo(Asesor::class, 'asesor_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assignmentHistories()
    {
        return $this->hasMany(ScheduleAsesorHistory::class)->orderBy('action_at', 'desc');
    }

    // =========================================================================
    // Location helpers
    // =========================================================================

    public function isOnline(): bool
    {
        return $this->location_type === 'online';
    }

    public function isOffline(): bool
    {
        return $this->location_type === 'offline' || is_null($this->location_type);
    }

    /**
     * Label jenis lokasi, e.g. "Online (Zoom)" atau "Offline"
     */
    public function getLocationTypeLabelAttribute(): string
    {
        return $this->isOnline() ? 'Online' : 'Offline';
    }

    public function getLocationTypeBadgeAttribute(): string
    {
        return $this->isOnline() ? 'primary' : 'secondary';
    }

    /**
     * Teks lokasi yang ditampilkan ke user:
     * - Offline → nama gedung/ruangan
     * - Online  → nama platform dari URL, atau URL-nya langsung
     */
    public function getLocationDisplayAttribute(): string
    {
        if ($this->isOffline()) {
            return $this->location ?? '-';
        }

        // Online: coba ekstrak nama platform dari URL
        if ($this->meeting_link) {
            $platform = $this->detectPlatform($this->meeting_link);
            return $platform ? "{$platform}: {$this->location}" : $this->location;
        }

        return $this->location ?? '-';
    }

    private function detectPlatform(string $url): ?string
    {
        $host = parse_url(strtolower($url), PHP_URL_HOST) ?? '';
        return match (true) {
            str_contains($host, 'zoom')   => 'Zoom',
            str_contains($host, 'meet')   => 'Google Meet',
            str_contains($host, 'teams')  => 'MS Teams',
            str_contains($host, 'webex')  => 'Webex',
            default                        => null,
        };
    }


/**
 * Hitung nama lembaga otomatis dari kumpulan asesmen (modus/terbanyak).
 * Dipakai saat schedule BELUM dibuat (di form create Admin).
 */
public static function computeInstitutionNameFromAsesmens($asesmens): ?string
{
    return collect($asesmens)
        ->pluck('institution')
        ->filter()
        ->countBy()
        ->sortDesc()
        ->keys()
        ->first();
}

/**
 * Tentukan nama lembaga untuk surat tugas.
 * - Kalau institution_name sudah pernah diisi, pakai itu.
 * - Kalau belum, hitung otomatis dari institution asesi di schedule ini.
 * - Fallback terakhir: nama TUK.
 */
public function resolveInstitutionName(): ?string
{
    if (!empty($this->institution_name)) {
        return $this->institution_name;
    }

    return static::computeInstitutionNameFromAsesmens($this->asesmens) ?? $this->tuk?->name;
}
    // =========================================================================
    // Approval helpers
    // =========================================================================

    public function isPendingApproval(): bool
    {
        return $this->approval_status === 'pending_approval';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }

    public function isCancelled(): bool
    {
        return $this->approval_status === 'cancelled';
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        return [
            'pending_approval' => 'Menunggu Persetujuan',
            'approved'         => 'Disetujui',
            'rejected'         => 'Ditolak',
            'cancelled'        => 'Dibatalkan',
        ][$this->approval_status] ?? $this->approval_status;
    }

    public function getApprovalStatusBadgeAttribute(): string
    {
        return [
            'pending_approval' => 'warning',
            'approved'         => 'success',
            'rejected'         => 'danger',
            'cancelled'        => 'dark',
        ][$this->approval_status] ?? 'secondary';
    }

    public function hasSk(): bool
    {
        return !empty($this->sk_path);
    }

    // =========================================================================
    // Date helpers
    // =========================================================================

    public function getIsAssignedAttribute(): bool
    {
        return $this->asesor_id !== null;
    }

    public function getFormattedDateAttribute(): string
    {
        return $this->assessment_date->format('d F Y');
    }

    public function getTimeRangeAttribute(): string
    {
        return $this->start_time . ' - ' . $this->end_time;
    }

    public function isUpcoming(): bool
    {
        return $this->assessment_date->isFuture();
    }

    public function isToday(): bool
    {
        return $this->assessment_date->isToday();
    }

    public function isPast(): bool
    {
        return $this->assessment_date->isPast();
    }

    // =========================================================================
    // Scopes
    // =========================================================================

    public function scopeUpcoming($query)
    {
        return $query->where('assessment_date', '>=', now()->toDateString())
            ->orderBy('assessment_date', 'asc')
            ->orderBy('start_time', 'asc');
    }

    public function scopePast($query)
    {
        return $query->where('assessment_date', '<', now()->toDateString())
            ->orderBy('assessment_date', 'desc');
    }

    public function scopeToday($query)
    {
        return $query->whereDate('assessment_date', now()->toDateString())
            ->orderBy('start_time', 'asc');
    }

    public function scopePendingApproval($query)
    {
        return $query->where('approval_status', 'pending_approval');
    }

    public function scopeApproved($query)
    {
        return $query->where('approval_status', 'approved');
    }

    /**
     * Jadwal yang honor asesornya sudah boleh ditagihkan bendahara:
     * - jadwal biasa: berita acara sudah disimpan asesor;
     * - jadwal batch pra-asesmen menyusul: cukup sudah disetujui Direktur,
     *   karena asesmen sudah berjalan di lapangan dan hasilnya diinput menyusul.
     */
    public function scopeSiapHonor($query)
    {
        // Jadwal simulasi (akun dummy) tidak pernah dibayarkan honornya.
        return $query->bukanDummy()->where(function ($q) {
            $q->whereHas('beritaAcara')
                ->orWhere(function ($q2) {
                    $q2->where('approval_status', 'approved')
                        ->whereHas('asesmens', fn($a) => $a->where('pra_asesmen_menyusul', true));
                });
        });
    }

    /** Jadwal simulasi = TUK-nya milik akun dummy. Dikecualikan dari SK, honor, keuangan, Direktur. */
    /** Sembunyikan jadwal yang dibatalkan lewat Koreksi Data. */
    public function scopeBelumBatal($query)
    {
        return $query->where('approval_status', '!=', 'cancelled');
    }

    public function scopeBukanDummy($query)
    {
        return $query->whereDoesntHave('tuk.user', fn($u) => $u->where('is_dummy', true));
    }

    public function isDummy(): bool
    {
        return (bool) $this->tuk?->user?->is_dummy;
    }

    public function isPraAsesmenMenyusul(): bool
    {
        return $this->asesmens()->where('pra_asesmen_menyusul', true)->exists();
    }

    public function distribusiSoalObservasi()
    {
        return $this->hasMany(\App\Models\DistribusiSoalObservasi::class);
    }
 
    public function distribusiPaketSoal()
    {
        return $this->hasMany(\App\Models\DistribusiPaketSoal::class);
    }

    public function hasilObservasi()  
    { 
        return $this->hasMany(HasilObservasi::class); 
    }

    public function hasilPortofolio() 
    { 
        return $this->hasMany(HasilPortofolio::class);
    }
    
    public function beritaAcara()
    {
        return $this->hasOne(BeritaAcara::class);
    }

    /**
     * Semua asesi di jadwal ini siap diasesmen (lihat Asesmen::isSiapAsesmen()).
     * Jadwal tanpa asesi dianggap belum siap.
     */
    public function isPraAsesmenSiap(): bool
    {
        $this->loadMissing(['asesmens.apldua', 'asesmens.frak01']);

        return $this->asesmens->isNotEmpty()
            && $this->asesmens->every(fn(Asesmen $a) => $a->isSiapAsesmen());
    }
 
    /**
     * Satu schedule hanya punya satu konfigurasi distribusi soal teori.
     */
    public function distribusiSoalTeori()
    {
        return $this->hasOne(\App\Models\DistribusiSoalTeori::class);
    }
    public function distribusiPortofolio()
    {
        return $this->hasMany(\App\Models\DistribusiPortofolio::class);
    }

    public function hasFotoDokumentasi(): bool
    {
        return $this->foto_dokumentasi_1 && $this->foto_dokumentasi_2;
    }

    public function honorPaymentDetails()
    {
        return $this->hasMany(HonorPaymentDetail::class);
    }
}