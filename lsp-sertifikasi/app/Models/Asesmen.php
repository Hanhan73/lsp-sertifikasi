<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\AplSatu;

class Asesmen extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'tuk_id',
        'assigned_tuk_id',
        'assigned_at',
        'assigned_by',
        'skema_id',
        'schedule_id',
        'full_name',
        'nik',
        'birth_place',
        'birth_date',
        'gender',
        'address',
        'city_code',
        'province_code',
        'phone',
        'email',
        'education',
        'occupation',
        'budget_source',
        'institution',
        'photo_path',
        'ktp_path',
        'document_path',
        'preferred_date',
        'registration_date',
        'status',
        'fee_amount',
        'admin_started_by',
        'admin_started_at',
        'admin_verified_by',
        'admin_verified_at',
        'tuk_verified_by',
        'tuk_verified_at',
        'tuk_verification_notes',
        'result',
        'result_notes',
        'assessed_by',
        'assessed_at',
        'pre_assessment_data',
        'pre_assessment_file',
        'registered_by',
        'is_collective',
        'collective_batch_id',
        'pra_asesmen_menyusul',
        'payment_phases',
        'phase_1_percentage',
        'phase_2_percentage',
        'phase_1_amount',
        'phase_2_amount',
        'collective_paid_by_tuk',
        'skip_payment',
        'training_flag',
        'biodata_rejection_notes',
        'biodata_rejected_at',
        'biodata_rejected_by',
        'biodata_needs_revision',
        'biodata_verified_at',
        'biodata_verified_by',
        'hadir',
        'observasi_reopen_until',
        'observasi_reopen_by',
        'distributed_at',
        'distributed_by',
        'physical_certificate_number',
        'physical_certificate_adm_number',
        'physical_certificate_path',
        'physical_certificate_uploaded_at',
    ];

    protected $casts = [
        'birth_date'           => 'date',
        'preferred_date'       => 'date',
        'registration_date'    => 'date',
        'tuk_verified_at'      => 'date',
        'admin_verified_at'    => 'date',
        'admin_started_at'     => 'date',
        'verified_at'          => 'datetime',
        'assessed_at'          => 'datetime',
        'assigned_at'          => 'datetime',
        'fee_amount'           => 'decimal:2',
        'phase_1_amount'       => 'decimal:2',
        'phase_2_amount'       => 'decimal:2',
        'phase_1_percentage'   => 'decimal:2',
        'phase_2_percentage'   => 'decimal:2',
        'is_collective'        => 'boolean',
        'pra_asesmen_menyusul' => 'boolean',
        'collective_paid_by_tuk' => 'boolean',
        'skip_payment'         => 'boolean',
        'tuk_verified_at'      => 'date:d-m-Y',
        'training_flag'        => 'boolean',
        'admin_verified_at'    => 'date:d-m-Y',
        'biodata_rejected_at'  => 'date:d-m-Y',
        'biodata_needs_revision' => 'boolean',
        'biodata_verified_at'  => 'date:d-m-Y',
        'hadir'                 => 'boolean',
        'observasi_reopen_until' => 'datetime',
        'distributed_at'                   => 'datetime',
        'physical_certificate_uploaded_at' => 'datetime',
    ];

    // =========================================================================
    // Relationships
    // =========================================================================

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tuk()
    {
        return $this->belongsTo(Tuk::class);
    }

    public function assignedTuk()
    {
        return $this->belongsTo(Tuk::class, 'assigned_tuk_id');
    }

    public function assigner()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function skema()
    {
        return $this->belongsTo(Skema::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function assessor()
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    public function registrar()
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function tukVerifier()
    {
        return $this->belongsTo(User::class, 'tuk_verified_by');
    }

    public function adminVerifier()
    {
        return $this->belongsTo(User::class, 'admin_verified_by');
    }

    public function assessorRegistrar()
    {
        return $this->belongsTo(User::class, 'admin_verified_by');
    }

    public function distributor()
    {
        return $this->belongsTo(User::class, 'distributed_by');
    }

    /** Single active payment (untuk backward-compat) */
    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    /** All payment records */
    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function schedule()
    {
        return $this->belongsTo(Schedule::class);
    }

    public function certificate()
    {
        return $this->hasOne(Certificate::class);
    }

    public function aplsatu()
    {
        return $this->hasOne(AplSatu::class);
    }

    public function hasApl01(): bool
    {
        return $this->aplsatu()->exists();
    }

    public function apldua()
    {
        return $this->hasOne(\App\Models\AplDua::class);
    }

    public function frak01()
    {
        return $this->hasOne(\App\Models\FrAk01::class, 'asesmen_id');
    }

    public function frAk03(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\FrAk03UmpanBalik::class, 'asesmen_id');
    }

    public function frak04()
    {
        return $this->hasOne(\App\Models\FrAk04::class, 'asesmen_id');
    }

    public function beritaAcaraAsesi()
    {
        return $this->hasOne(\App\Models\BeritaAcaraAsesi::class, 'asesmen_id');
    }

    public function soalTeoriAsesi()
    {
        return $this->hasMany(\App\Models\SoalTeoriAsesi::class);
    }
    
    public function jawabanObservasi()
    {
        return $this->hasMany(\App\Models\JawabanObservasiAsesi::class);
    }

    // =========================================================================
    // Helper Methods
    // =========================================================================

    /**
     * Apakah asesmen kolektif ini skip pembayaran via gateway?
     * Kolektif selalu skip Midtrans — pembayaran dilakukan manual (TF/QRIS) oleh TUK secara terpisah.
     */
    public function shouldSkipPayment(): bool
    {
        return $this->is_collective && $this->collective_paid_by_tuk;
    }

    /**
     * Apakah asesmen ini perlu melewati langkah pembayaran sama sekali?
     * Saat ini: kolektif = skip. Mandiri = tetap wajib bayar via gateway.
     */
    public function isPaymentRequired(): bool
    {
        return !$this->shouldSkipPayment();
    }

    /**
     * Status berikutnya setelah verified (berbeda antara kolektif & mandiri).
     * Kolektif: verified → scheduled (skip "paid").
     * Mandiri : verified → paid → scheduled.
     */
    public function getStatusAfterVerified(): string
    {
        return $this->shouldSkipPayment() ? 'scheduled' : 'paid';
    }

    /**
     * Calculate phase amounts based on percentage
     */
    public function calculatePhaseAmounts()
    {
        if ($this->payment_phases !== 'two_phase' || !$this->fee_amount) {
            return;
        }

        $this->phase_1_amount = ($this->fee_amount * $this->phase_1_percentage) / 100;
        $this->phase_2_amount = ($this->fee_amount * $this->phase_2_percentage) / 100;
    }

    /**
     * Get effective TUK (assigned or original)
     */
    public function getEffectiveTuk()
    {
        return $this->assignedTuk ?? $this->tuk;
    }

    /**
     * Check if asesi is assigned to TUK
     */
    public function isAssignedToTuk(): bool
    {
        return !is_null($this->assigned_tuk_id);
    }

    // =========================================================================
    // Pra-asesmen menyusul
    // =========================================================================

    /** Status dokumen APL-02 / FR.AK.01 yang dianggap cukup untuk mulai asesmen. */
    public const STATUS_DOKUMEN_SIAP = ['verified', 'approved', 'submitted'];

    public function isPraAsesmenMenyusul(): bool
    {
        return (bool) $this->pra_asesmen_menyusul;
    }

    /**
     * Satu-satunya aturan "asesi siap diasesmen" — dipakai semua gerbang
     * (mulai asesmen, hasil penilaian, berita acara).
     */
    public function isSiapAsesmen(): bool
    {
        if ($this->isPraAsesmenMenyusul()) {
            return true;
        }

        return $this->apldua && in_array($this->apldua->status, self::STATUS_DOKUMEN_SIAP)
            && $this->frak01 && in_array($this->frak01->status, self::STATUS_DOKUMEN_SIAP);
    }

    public static function setPraAsesmenMenyusulForBatch(string $batchId, bool $value): int
    {
        return static::where('collective_batch_id', $batchId)
            ->update(['pra_asesmen_menyusul' => $value]);
    }

    /** @return array{apl01: bool, apl02: bool, frak01: bool} */
    public function statusDokumenMenyusul(): array
    {
        $ada = fn($doc) => $doc !== null && $doc->status !== 'draft';

        return [
            'apl01'  => $ada($this->aplsatu),
            'apl02'  => $ada($this->apldua),
            'frak01' => $ada($this->frak01),
        ];
    }

    // =========================================================================
    // Batch / Collective helpers
    // =========================================================================

    public function batchMembers()
    {
        if (!$this->is_collective || !$this->collective_batch_id) {
            return collect([]);
        }
        return self::where('collective_batch_id', $this->collective_batch_id)
            ->where('id', '!=', $this->id)
            ->get();
    }

    public function fullBatch()
    {
        if (!$this->is_collective || !$this->collective_batch_id) {
            return collect([$this]);
        }
        return self::where('collective_batch_id', $this->collective_batch_id)->get();
    }

    /**
     * Check if batch is ready for payment (Phase 1)
     * Hanya relevan untuk asesmen mandiri atau jika TUK membayar via gateway.
     */
    public function isBatchReadyForPayment(): bool
    {
        if (!$this->is_collective) {
            return false;
        }

        $batch = $this->fullBatch();

        return $batch->every(function ($asesmen) {
            return $asesmen->status === 'verified' && $asesmen->fee_amount > 0;
        });
    }

    /**
     * Check if batch is ready for Phase 2 payment
     */
    public function isBatchReadyForPhase2Payment(): bool
    {
        if (!$this->is_collective || $this->payment_phases !== 'two_phase') {
            return false;
        }

        $batch = $this->fullBatch();

        $allAssessed = $batch->every(fn($a) => in_array($a->status, ['assessed', 'certified']));
        $phase1Paid  = $batch->every(
            fn($a) => $a->payments()
                ->where('payment_phase', 'phase_1')
                ->where('status', 'verified')
                ->exists()
        );

        return $allAssessed && $phase1Paid;
    }

    /**
     * Get batch payment status
     */
    public function getBatchPaymentStatus(): ?string
    {
        if (!$this->is_collective) return null;

        $batch = $this->fullBatch();

        if ($this->payment_phases === 'single') {
            $allPaid    = $batch->every(fn($a) => $a->payments()->where('payment_phase', 'full')->where('status', 'verified')->exists());
            $anyPending = $batch->some(fn($a) => $a->payments()->where('payment_phase', 'full')->where('status', 'pending')->exists());
            if ($allPaid)    return 'paid';
            if ($anyPending) return 'pending';
            return 'not_paid';
        }

        $phase1Paid = $batch->every(fn($a) => $a->payments()->where('payment_phase', 'phase_1')->where('status', 'verified')->exists());
        $phase2Paid = $batch->every(fn($a) => $a->payments()->where('payment_phase', 'phase_2')->where('status', 'verified')->exists());
        if ($phase1Paid && $phase2Paid) return 'fully_paid';
        if ($phase1Paid)               return 'phase_1_paid';
        return 'not_paid';
    }

    public function canShowFrAk03(): bool
{
    $schedule = $this->schedule;
    if (!$schedule) return false;
 
    // Teori wajib selalu selesai dulu
    $teoriCount = $this->soalTeoriAsesi()->count();
    if ($teoriCount === 0) return false;
 
    $teoriSelesai = $this->soalTeoriAsesi()
        ->whereNotNull('submitted_at')
        ->count() === $teoriCount;
 
    if (!$teoriSelesai) return false;
 
    // Deteksi metode dari distribusi schedule
    $pakaiObservasi  = $schedule->distribusiSoalObservasi()->exists();
    $pakaiPortofolio = $schedule->distribusiPortofolio()->exists();
 
    if ($pakaiObservasi) {
        // Hitung total paket dari distribusi schedule ini
        $distribusiIds = \App\Models\DistribusiSoalObservasi::where('schedule_id', $schedule->id)
            ->pluck('soal_observasi_id');

        $totalPaket = \App\Models\PaketSoalObservasi::whereIn('soal_observasi_id', $distribusiIds)
            ->count();

        if ($totalPaket === 0) return false;

        $sudahIsi = \App\Models\JawabanObservasiAsesi::where('asesmen_id', $this->id)
            ->whereNotNull('gdrive_link')
            ->count();

        return $sudahIsi >= 1;
    }
 
    if ($pakaiPortofolio) {
        return $schedule->hasilPortofolio()
            ->whereNotNull('file_path')
            ->exists();
    }
 
    return false;
}

    /**
     * Apakah asesi sudah mengupload bukti sertifikat fisik.
     */
    public function hasUploadedPhysicalCertificate(): bool
    {
        return $this->physical_certificate_uploaded_at !== null;
    }

    // =========================================================================
    // Surveilans pemegang sertifikat (info tambahan, tidak memengaruhi status)
    // =========================================================================

    public const SURVEILANS_HIDDEN = 'hidden'; // hasil BK → formulir tidak diberikan
    public const SURVEILANS_LOCKED = 'locked'; // belum memenuhi syarat → tampil terkunci
    public const SURVEILANS_OPEN   = 'open';   // boleh diisi / diedit

    /** Status yang membuka formulir surveilans (sertifikat sudah terbit). */
    public const STATUS_SURVEILANS_TERBUKA = ['certified', 'certificate_distributed'];

    public function surveilans()
    {
        return $this->hasOne(SurveilansResponse::class);
    }

    /**
     * Hasil uji kompetensi: result resmi, atau rekomendasi Berita Acara bila SK belum keluar.
     * @return 'kompeten'|'belum_kompeten'|null
     */
    public function hasilUjikom(): ?string
    {
        if ($this->result) {
            return $this->result;
        }

        return match ($this->beritaAcaraAsesi?->rekomendasi) {
            'K'     => 'kompeten',
            'BK'    => 'belum_kompeten',
            default => null,
        };
    }

    /**
     * SATU-SATUNYA aturan kapan formulir surveilans tampil/bisa diisi.
     * Dipakai di halaman asesi, guard controller, dan admin.
     */
    public function statusSurveilans(): string
    {
        if ($this->hasilUjikom() === 'belum_kompeten') {
            return self::SURVEILANS_HIDDEN;
        }

        return in_array($this->status, self::STATUS_SURVEILANS_TERBUKA, true)
            ? self::SURVEILANS_OPEN
            : self::SURVEILANS_LOCKED;
    }

    public function canFillSurveilans(): bool
    {
        return $this->statusSurveilans() === self::SURVEILANS_OPEN;
    }

    /** Dihitung sebagai penyebut progress surveilans (asesi Kompeten saja). */
    public function isKompetenUntukSurveilans(): bool
    {
        return $this->canFillSurveilans() || $this->hasilUjikom() === 'kompeten';
    }

    // ── Akun simulasi (dummy) ─────────────────────────────────────────────
    // Data dummy hanya untuk demo/pelatihan: dikecualikan dari SK, honor,
    // keuangan, dan halaman Direktur lewat scope ini.

    public function scopeBukanDummy($query)
    {
        return $query->whereDoesntHave('user', fn($u) => $u->where('is_dummy', true));
    }

    public function isDummy(): bool
    {
        return (bool) $this->user?->is_dummy;
    }

    /** Batch kolektif simulasi: berisi asesi dummy (batch dummy dibuat dengan prefix DUMMY-BATCH-). */
    public static function isBatchDummy(?string $batchId): bool
    {
        if (!$batchId) {
            return false;
        }

        return str_starts_with($batchId, 'DUMMY-BATCH-')
            || static::where('collective_batch_id', $batchId)
                ->whereHas('user', fn($u) => $u->where('is_dummy', true))
                ->exists();
    }

    /**
     * Apakah asesi perlu diingatkan untuk upload sertifikat fisik.
     */
    public function needsPhysicalCertificateUpload(): bool
    {
        return $this->status === 'certificate_distributed' && !$this->hasUploadedPhysicalCertificate();
    }

    // =========================================================================
    // Status helpers
    // =========================================================================


    public const STATUS_SUDAH_UJIKOM = ['assessed', 'certified', 'certificate_distributed'];

    public function scopeBelumUjikom($q)
    {
        return $q->whereNotIn('status', self::STATUS_SUDAH_UJIKOM)
                ->whereNull('result')
                ->whereDoesntHave('beritaAcaraAsesi')
                ->where(fn($w) => $w
                    ->whereNull('schedule_id')
                    ->orWhereHas('schedule', fn($s) => $s->whereDate('assessment_date', '>=', today()))
                );
    }

    public function getSudahUjikomAttribute(): bool
    {
        return in_array($this->status, self::STATUS_SUDAH_UJIKOM)
            || $this->result !== null
            || $this->beritaAcaraAsesi !== null
            || ($this->schedule?->assessment_date?->lt(today()) ?? false);
    }

    public function getStatusLabelAttribute(): string
    {
        return [
            'registered'               => 'Terdaftar',
            'data_completed'           => 'Data Lengkap',
            'payment_pending'          => 'Menunggu Verifikasi Pembayaran',
            'pra_asesmen_started'      => 'Pra-Asesmen', // ← baru, gantikan 'verified'
            'scheduled'                => 'Terjadwal',
            'pra_asesmen_completed' => 'Pra-Asesmen Selesai',
            'asesmen_started'       => 'Asesmen Dimulai',
            'assessed'                 => 'Sudah Diases',
            'certified'                => 'Tersertifikasi',
            'certificate_distributed'  => 'Sertifikat Didistribusikan',
            // legacy — masih mungkin ada data lama
            'verified'                 => 'Terverifikasi',
            'paid'                     => 'Sudah Bayar',
        ][$this->status] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return [
            'registered'               => 'secondary',
            'data_completed'           => 'info',
            'payment_pending'          => 'warning',
            'pra_asesmen_started'      => 'primary',
            'scheduled'                => 'warning',
            'pra_asesmen_completed' => 'info',
            'asesmen_started'       => 'primary',
            'assessed'                 => 'primary',
            'certified'                => 'success',
            'certificate_distributed'  => 'success',
            'verified'                 => 'primary',
            'paid'                     => 'success',
        ][$this->status] ?? 'secondary';
    }

    public function getNextActionAttribute(): string
    {
        return match ($this->status) {
            'registered'               => 'Lengkapi data pribadi',
            'data_completed'           => 'Menunggu Admin memulai proses asesmen',
            'payment_pending'          => 'Menunggu verifikasi pembayaran',
            'pra_asesmen_started'      => 'Isi APL-01, APL-02, dan FR.AK.01',
            'scheduled'                => 'Siapkan dokumen untuk hari asesmen',
            'pra_asesmen_completed' => 'Menunggu proses asesmen',
            'asesmen_started'       => 'Asesmen Dimulai',
            'assessed'                 => 'Menunggu penerbitan sertifikat',
            'certified'                => 'Menunggu distribusi sertifikat oleh LSP',
            'certificate_distributed'  => $this->hasUploadedPhysicalCertificate() ? 'Selesai' : 'Upload sertifikat fisik Anda',
            default                    => '-',
        };
    }

    public function canEditObservasi(): bool
    {
        if ($this->observasi_reopen_until) {
            return \Carbon\Carbon::parse($this->observasi_reopen_until)->isFuture();
        }
        return $this->status === 'asesmen_started';
    }
}