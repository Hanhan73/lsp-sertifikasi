<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\Invoice;
use App\Models\Schedule;
use App\Models\Skema;
use App\Models\Tuk;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Koreksi data oleh super admin (pengganti ubah manual di database).
 *
 * Setiap aksi punya pasangan cekX() → KoreksiPratinjau dan jalankanX() yang
 * memanggil cekX() lagi, melempar RuntimeException bila ditolak, lalu menjalankan
 * perubahan dalam satu transaksi dan mencatatnya di audit log.
 */
class KoreksiDataService
{
    /** Status asesi yang sudah terikat jadwal atau sesudahnya. */
    private const STATUS_TERJADWAL = [
        'scheduled', 'pra_asesmen_completed', 'asesmen_started',
        'assessed', 'certified', 'certificate_distributed',
    ];

    private const STATUS_SELESAI = ['assessed', 'certified', 'certificate_distributed'];

    public function __construct(private KeluarkanAsesiService $keluarkan) {}

    // ═════════════════════════════════════════════════════════════════
    // 1. Data pendaftaran asesi
    // ═════════════════════════════════════════════════════════════════

    public function cekSkema(Asesmen $a, int $skemaId): KoreksiPratinjau
    {
        $p = $this->pratinjauPendaftaran($a);
        $skema = Skema::find($skemaId);

        if (!$skema) {
            $p->tolak[] = 'Skema tujuan tidak ditemukan.';
            return $p;
        }
        if ($skemaId === (int) $a->skema_id) {
            $p->tolak[] = 'Tidak ada perubahan: skema tujuan sama dengan skema sekarang.';
            return $p;
        }

        $p->dampak[] = 'Skema: ' . ($a->skema?->name ?? '-') . ' → ' . $skema->name;
        array_push($p->dampak, ...$this->dampakResetDokumenSkema($a));

        return $p;
    }

    public function jalankanSkema(Asesmen $a, int $skemaId, string $alasan): void
    {
        $this->pastikan($this->cekSkema($a, $skemaId));
        $sebelum = ['skema_id' => $a->skema_id];

        DB::transaction(function () use ($a, $skemaId) {
            $this->resetDokumenSkema($a);
            $a->update(['skema_id' => $skemaId]);
        });

        $this->audit('koreksi.skema', $a, "Ganti skema {$a->full_name}", $sebelum, ['skema_id' => $skemaId], $alasan);
    }

    public function cekBatch(Asesmen $a, string $batchId): KoreksiPratinjau
    {
        $p = $this->pratinjauPendaftaran($a);
        $acuan = $this->anggotaBatch($batchId, $a);

        if (!$acuan) {
            $p->tolak[] = 'Batch tujuan tidak ditemukan atau tidak punya anggota lain.';
            return $p;
        }
        if ($batchId === $a->collective_batch_id) {
            $p->tolak[] = 'Tidak ada perubahan: asesi sudah berada di batch ini.';
            return $p;
        }
        if ($acuan->isDummy()) {
            $p->tolak[] = 'Batch tujuan adalah batch simulasi.';
        }
        if ($a->collective_batch_id && $this->batchSudahDitagih($a->collective_batch_id)) {
            $p->tolak[] = 'Batch asal sudah masuk invoice bendahara.';
        }
        if ($this->batchSudahDitagih($batchId)) {
            $p->tolak[] = 'Batch tujuan sudah masuk invoice bendahara.';
        }
        if (!$a->is_collective && $this->adaPembayaranTerverifikasi($a)) {
            $p->tolak[] = 'Asesi mandiri ini sudah punya pembayaran terverifikasi. Selesaikan dulu dengan bendahara.';
        }

        $p->dampak[] = 'Batch: ' . ($a->collective_batch_id ?? ($a->is_collective ? '(tanpa batch)' : '(mandiri)')) . " → {$batchId}";
        if ($acuan->tuk_id !== $a->tuk_id) {
            $p->dampak[] = 'TUK: ' . ($a->tuk?->name ?? '-') . ' → ' . ($acuan->tuk?->name ?? '-');
        }
        if (!$a->is_collective) {
            $p->dampak[] = 'Jenis: mandiri → kolektif';
        }
        if ($acuan->skema_id !== $a->skema_id) {
            $p->dampak[] = 'Skema mengikuti batch: ' . ($a->skema?->name ?? '-') . ' → ' . ($acuan->skema?->name ?? '-');
            array_push($p->dampak, ...$this->dampakResetDokumenSkema($a));
        }

        return $p;
    }

    public function jalankanBatch(Asesmen $a, string $batchId, string $alasan): void
    {
        $this->pastikan($this->cekBatch($a, $batchId));
        $acuan   = $this->anggotaBatch($batchId, $a);
        $sebelum = $a->only(['collective_batch_id', 'tuk_id', 'skema_id', 'is_collective']);

        DB::transaction(function () use ($a, $acuan, $batchId) {
            if ($acuan->skema_id !== $a->skema_id) {
                $this->resetDokumenSkema($a);
            }
            $a->update([
                'collective_batch_id'    => $batchId,
                'tuk_id'                 => $acuan->tuk_id,
                'skema_id'               => $acuan->skema_id,
                'is_collective'          => true,
                'collective_paid_by_tuk' => $acuan->collective_paid_by_tuk,
                'skip_payment'           => $acuan->skip_payment,
                'payment_phases'         => $acuan->payment_phases,
            ]);
        });

        $this->audit('koreksi.batch', $a, "Pindah {$a->full_name} ke batch {$batchId}", $sebelum,
            $a->fresh()->only(array_keys($sebelum)), $alasan);
    }

    public function cekJenisMandiri(Asesmen $a): KoreksiPratinjau
    {
        $p = $this->pratinjauPendaftaran($a);

        if (!$a->is_collective) {
            $p->tolak[] = 'Tidak ada perubahan: asesi sudah mandiri.';
            return $p;
        }
        if ($a->collective_batch_id && $this->batchSudahDitagih($a->collective_batch_id)) {
            $p->tolak[] = 'Batch asal sudah masuk invoice bendahara.';
        }
        if ($this->adaPembayaranTerverifikasi($a)) {
            $p->tolak[] = 'Sudah ada pembayaran terverifikasi. Selesaikan dulu dengan bendahara.';
        }

        $p->dampak[] = 'Jenis: kolektif → mandiri';
        $p->dampak[] = "Keluar dari batch {$a->collective_batch_id}";
        $p->dampak[] = 'Asesi mandiri wajib melalui verifikasi pembayaran sebelum pra-asesmen.';

        return $p;
    }

    public function jalankanJenisMandiri(Asesmen $a, string $alasan): void
    {
        $this->pastikan($this->cekJenisMandiri($a));
        $sebelum = $a->only(['is_collective', 'collective_batch_id', 'collective_paid_by_tuk', 'skip_payment']);

        $a->update([
            'is_collective'          => false,
            'collective_batch_id'    => null,
            'collective_paid_by_tuk' => false,
            'skip_payment'           => false,
        ]);

        $this->audit('koreksi.jenis', $a, "Ubah {$a->full_name} menjadi mandiri", $sebelum,
            $a->fresh()->only(array_keys($sebelum)), $alasan);
    }

    public function cekTukMandiri(Asesmen $a, int $tukId): KoreksiPratinjau
    {
        $p = $this->pratinjauPendaftaran($a);
        $tuk = Tuk::find($tukId);

        if ($a->is_collective) {
            $p->tolak[] = 'TUK asesi kolektif mengikuti batch. Gunakan "Pindah batch".';
        }
        if (!$tuk) {
            $p->tolak[] = 'TUK tujuan tidak ditemukan.';
            return $p;
        }
        if ($tukId === (int) $a->tuk_id) {
            $p->tolak[] = 'Tidak ada perubahan: TUK tujuan sama dengan TUK sekarang.';
            return $p;
        }

        $p->dampak[] = 'TUK: ' . ($a->tuk?->name ?? '-') . ' → ' . $tuk->name;

        return $p;
    }

    public function jalankanTukMandiri(Asesmen $a, int $tukId, string $alasan): void
    {
        $this->pastikan($this->cekTukMandiri($a, $tukId));
        $sebelum = ['tuk_id' => $a->tuk_id];

        $a->update(['tuk_id' => $tukId]);

        $this->audit('koreksi.tuk', $a, "Ganti TUK {$a->full_name}", $sebelum, ['tuk_id' => $tukId], $alasan);
    }

    // ═════════════════════════════════════════════════════════════════
    // 2. Mundurkan tahap
    // ═════════════════════════════════════════════════════════════════

    public function cekBukaDokumen(Asesmen $a, bool $apl02, bool $frak01): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();
        $this->tolakUmum($a, $p);

        if (!$apl02 && !$frak01) {
            $p->tolak[] = 'Pilih minimal satu dokumen.';
            return $p;
        }
        if (in_array($a->status, self::STATUS_SELESAI) || filled($a->result)) {
            $p->tolak[] = 'Asesi sudah memiliki hasil asesmen.';
        }

        foreach (['APL-02' => [$apl02, $a->apldua], 'FR.AK.01' => [$frak01, $a->frak01]] as $nama => [$pilih, $dok]) {
            if (!$pilih) {
                continue;
            }
            if (!$dok || $dok->status === 'draft') {
                $p->tolak[] = "{$nama} belum disubmit, tidak perlu dibuka.";
                continue;
            }
            $p->dampak[] = "{$nama}: {$dok->status} → draft (asesi bisa mengedit dan submit ulang)";
            if ($dok->ttd_asesor) {
                $p->dampak[] = "TTD dan verifikasi asesor di {$nama} dihapus";
            }
        }

        return $p;
    }

    public function jalankanBukaDokumen(Asesmen $a, bool $apl02, bool $frak01, string $alasan): void
    {
        $this->pastikan($this->cekBukaDokumen($a, $apl02, $frak01));
        $sebelum = ['apl02' => $a->apldua?->status, 'frak01' => $a->frak01?->status];

        DB::transaction(function () use ($a, $apl02, $frak01) {
            $kosongkanAsesor = [
                'status'             => 'draft',
                'ttd_asesor'         => null,
                'nama_ttd_asesor'    => null,
                'tanggal_ttd_asesor' => null,
                'verified_by'        => null,
                'verified_at'        => null,
            ];
            if ($apl02) {
                $a->apldua->update($kosongkanAsesor + ['rekomendasi_asesor' => null, 'catatan_asesor' => null, 'submitted_at' => null]);
            }
            if ($frak01) {
                $a->frak01->update($kosongkanAsesor + ['submitted_at' => null]);
            }
        });

        $this->audit('koreksi.buka_dokumen', $a, "Buka kembali dokumen pra-asesmen {$a->full_name}", $sebelum,
            ['apl02' => $a->apldua?->fresh()?->status, 'frak01' => $a->frak01?->fresh()?->status], $alasan);
    }

    public function cekKeluarkan(Asesmen $a): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();
        $this->tolakUmum($a, $p);

        if ($tolak = $this->keluarkan->alasanTolak($a)) {
            $p->tolak[] = $tolak;
            return $p;
        }

        $p->dampak[] = "Keluar dari jadwal #{$a->schedule_id} (" . ($a->schedule?->assessment_date?->format('d/m/Y') ?? '-') . ')';
        $p->dampak[] = 'Status: ' . $a->status_label . ' → kembali ke antrean penjadwalan';
        $p->dampak[] = 'Jawaban soal teori, link observasi, dan baris berita acara asesi ini dihapus';

        return $p;
    }

    public function jalankanKeluarkan(Asesmen $a, bool $resetFrak01, bool $resetApl02, string $alasan): void
    {
        $this->pastikan($this->cekKeluarkan($a));
        $scheduleId = $a->schedule_id;

        $hasil = $this->keluarkan->keluarkan($a, $resetFrak01, $resetApl02);

        $this->audit('koreksi.keluarkan_jadwal', $a, "Keluarkan {$a->full_name} dari jadwal #{$scheduleId}",
            ['status' => $hasil['status_lama'], 'schedule_id' => $scheduleId],
            ['status' => $hasil['status_baru'], 'schedule_id' => null], $alasan);
    }

    // ═════════════════════════════════════════════════════════════════
    // 3. Jadwal yang sudah disetujui
    // ═════════════════════════════════════════════════════════════════

    public function cekJadwal(Schedule $s): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();

        if ($s->isDummy()) {
            $p->tolak[] = 'Jadwal simulasi dikelola dari halaman Akun Simulasi.';
        }
        if (!$s->isApproved()) {
            $p->tolak[] = 'Hanya jadwal yang sudah disetujui Direktur. Jadwal lain bisa diubah dari menu Jadwal.';
        }
        if ($s->assessment_start) {
            $p->tolak[] = 'Asesmen di jadwal ini sudah dimulai.';
        }
        if ($s->beritaAcara()->exists()) {
            $p->tolak[] = 'Jadwal ini sudah punya berita acara.';
        }
        if ($s->asesmens()->whereNotNull('result')->exists()) {
            $p->tolak[] = 'Sudah ada asesi dengan hasil asesmen di jadwal ini.';
        }
        if ($s->honorPaymentDetails()->exists()) {
            $p->tolak[] = 'Honor asesor untuk jadwal ini sudah dibuat bendahara.';
        }

        return $p;
    }

    /** @param array{assessment_date:string,start_time:string,end_time:string,location_type:string,location:string,meeting_link?:?string} $data */
    public function cekUbahJadwal(Schedule $s, array $data): KoreksiPratinjau
    {
        $p = $this->cekJadwal($s);
        $label = [
            'assessment_date' => 'Tanggal', 'start_time' => 'Mulai', 'end_time' => 'Selesai',
            'location_type' => 'Jenis lokasi', 'location' => 'Lokasi', 'meeting_link' => 'Link meeting',
        ];

        foreach ($this->dataJadwal($data) as $kolom => $baru) {
            $lama = $this->nilaiJadwal($s, $kolom);
            if ((string) $lama !== (string) $baru) {
                $p->dampak[] = "{$label[$kolom]}: " . ($lama ?: '-') . ' → ' . ($baru ?: '-');
            }
        }

        if ($p->dampak === []) {
            $p->tolak[] = 'Tidak ada perubahan.';
        } else {
            $p->dampak[] = "Surat tugas dibuat ulang dengan nomor yang sama ({$s->sk_number})";
        }

        return $p;
    }

    public function jalankanUbahJadwal(Schedule $s, array $data, string $alasan): void
    {
        $this->pastikan($this->cekUbahJadwal($s, $data));
        $baru    = $this->dataJadwal($data);
        $sebelum = collect(array_keys($baru))->mapWithKeys(fn ($k) => [$k => $this->nilaiJadwal($s, $k)])->all();

        DB::transaction(function () use ($s, $baru) {
            $s->update($baru);
            if ($s->sk_number) {
                $path = app(SkGeneratorService::class)->generate($s->fresh());
                $s->update(['sk_path' => $path]);
            }
        });

        $this->audit('koreksi.ubah_jadwal', $s, "Ubah jadwal #{$s->id} yang sudah disetujui", $sebelum, $baru, $alasan);
    }

    public function cekBatalJadwal(Schedule $s): KoreksiPratinjau
    {
        $p = $this->cekJadwal($s);
        $jumlah = $s->asesmens()->count();

        $p->dampak[] = 'Status jadwal: Disetujui → Dibatalkan';
        $p->dampak[] = "{$jumlah} asesi dikeluarkan dan kembali ke antrean penjadwalan";
        $p->dampak[] = "Nomor surat tugas {$s->sk_number} tetap tercatat dan tidak dipakai ulang";

        return $p;
    }

    public function jalankanBatalJadwal(Schedule $s, string $alasan): void
    {
        $this->pastikan($this->cekBatalJadwal($s));
        $asesiIds = $s->asesmens()->pluck('id')->all();

        DB::transaction(function () use ($s, $alasan) {
            foreach ($s->asesmens()->get() as $a) {
                $this->keluarkan->keluarkan($a);
            }
            $s->update([
                'approval_status' => 'cancelled',
                'cancelled_at'    => now(),
                'cancelled_by'    => auth()->id(),
                'cancel_reason'   => $alasan,
            ]);
        });

        $this->audit('koreksi.batal_jadwal', $s, "Batalkan jadwal #{$s->id} ({$s->sk_number})",
            ['approval_status' => 'approved', 'asesi' => $asesiIds],
            ['approval_status' => 'cancelled'], $alasan);
    }

    // ═════════════════════════════════════════════════════════════════
    // 4. Batch kolektif
    // ═════════════════════════════════════════════════════════════════
    /**
     * Peserta batch yang boleh dikeluarkan dari batch: belum dijadwalkan.
     * Yang sudah terjadwal harus dikeluarkan dari jadwal dulu (aksi "keluarkan").
     */
    public const STATUS_BOLEH_KELUAR = ['registered', 'data_completed', 'payment_pending', 'pra_asesmen_started', 'verified', 'paid'];

    /** @return \Illuminate\Support\Collection<int, Asesmen> */
    public function anggota(string $batchId)
    {
        return Asesmen::with(['user', 'tuk', 'skema', 'payments'])
            ->where('collective_batch_id', $batchId)
            ->orderBy('full_name')->get();
    }

    /**
     * Keluarkan peserta dari batch tanpa menghapus apa pun: peserta tetap kolektif di TUK yang sama,
     * hanya tidak lagi punya batch ("tanpa batch"). Nanti bisa dipindah ke batch lain lewat koreksi asesi.
     *
     * @param int[] $ids
     */
    public function cekKeluarkanBatch(string $batchId, array $ids): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();
        $anggota = $this->anggota($batchId);
        $this->tolakBatchUmum($batchId, $anggota, $p);
        if (!$p->boleh()) {
            return $p;
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            $p->tolak[] = 'Pilih minimal satu peserta.';
            return $p;
        }

        $dipilih = $anggota->whereIn('id', $ids);
        if ($dipilih->count() !== count($ids)) {
            $p->tolak[] = 'Ada peserta yang tidak termasuk batch ini.';
            return $p;
        }
        if ($dipilih->count() === $anggota->count()) {
            $p->tolak[] = 'Tidak bisa mengeluarkan semua peserta batch. Sisakan minimal satu peserta.';
        }

        foreach ($dipilih as $a) {
            $nama = $a->full_name ?? $a->user?->name ?? "#{$a->id}";
            if ($a->schedule_id || filled($a->result) || !in_array($a->status, self::STATUS_BOLEH_KELUAR, true)) {
                $p->tolak[] = "{$nama}: status {$a->status_label}. Peserta yang sudah dijadwalkan/diases dikeluarkan dari jadwal dulu.";
            } elseif ($a->payments->isNotEmpty()) {
                $p->tolak[] = "{$nama}: sudah punya data pembayaran. Selesaikan dulu dengan bendahara.";
            }
        }
        if (!$p->boleh()) {
            return $p;
        }

        $p->dampak[] = "{$dipilih->count()} peserta dikeluarkan dari batch {$batchId} menjadi \"tanpa batch\"";
        $p->dampak[] = 'Akun, data, dan dokumen peserta TIDAK dihapus; tetap kolektif di TUK ' . ($dipilih->first()->tuk?->name ?? '-');
        $p->dampak[] = 'Sisa peserta batch: ' . ($anggota->count() - $dipilih->count()) . " dari {$anggota->count()}";
        $p->dampak[] = 'Bisa dimasukkan lagi ke batch mana pun lewat Koreksi Data → asesi → Pindah batch';
        if ($this->batchSudahDitagih($batchId)) {
            $p->peringatan[] = 'Batch ini sudah masuk invoice bendahara. Nominal invoice tidak berubah otomatis; beri tahu bendahara.';
        }

        return $p;
    }

    /** @param int[] $ids */
    public function jalankanKeluarkanBatch(string $batchId, array $ids, string $alasan): int
    {
        $this->pastikan($this->cekKeluarkanBatch($batchId, $ids));
        $dipilih = $this->anggota($batchId)->whereIn('id', array_map('intval', $ids));

        Asesmen::whereIn('id', $dipilih->pluck('id'))->update(['collective_batch_id' => null]);

        $this->audit('koreksi.keluarkan_batch', null, "Keluarkan {$dipilih->count()} peserta dari batch {$batchId} (tanpa batch)",
            ['batch' => $batchId, 'peserta' => $dipilih->map(fn ($a) => [
                'asesmen_id' => $a->id, 'nama' => $a->full_name, 'status' => $a->status,
            ])->values()->all()],
            ['collective_batch_id' => null], $alasan);

        return $dipilih->count();
    }

    /** Peserta kolektif yang sedang tidak punya batch (hasil "keluarkan dari batch"). */
    public function tanpaBatch(int $limit = 100)
    {
        return Asesmen::with(['tuk', 'skema', 'user'])
            ->where('is_collective', true)->whereNull('collective_batch_id')
            ->latest('updated_at')->limit($limit)->get();
    }

    public function cekTukBatch(string $batchId, int $tukId): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();
        $anggota = $this->anggota($batchId);
        $this->tolakBatchUmum($batchId, $anggota, $p);
        if (!$p->boleh()) {
            return $p;
        }

        $tuk = Tuk::find($tukId);
        if (!$tuk) {
            $p->tolak[] = 'TUK tujuan tidak ditemukan.';
            return $p;
        }
        $tukLama = $anggota->pluck('tuk_id')->unique();
        if ($tukLama->count() === 1 && (int) $tukLama->first() === $tukId) {
            $p->tolak[] = 'Tidak ada perubahan: batch sudah berada di TUK ini.';
            return $p;
        }
        if ($tuk->user?->is_dummy) {
            $p->tolak[] = 'TUK tujuan adalah TUK simulasi.';
        }

        // Jadwal & invoice ikut dipindah — kecuali yang digabung dengan peserta/batch lain,
        // karena tidak bisa dipindah sebagian.
        [$jadwal, $invoice] = $this->ikutanTukBatch($batchId, $anggota);
        $idAnggota = $anggota->pluck('id');
        foreach ($jadwal as $s) {
            $lain = Asesmen::where('schedule_id', $s->id)->whereNotIn('id', $idAnggota)->count();
            if ($lain > 0) {
                $p->tolak[] = "Jadwal {$s->assessment_date?->format('d/m/Y')} juga berisi {$lain} peserta di luar batch ini. Pisahkan jadwalnya dulu.";
            }
        }
        foreach ($invoice as $inv) {
            $batchLain = array_values(array_diff((array) $inv->batch_ids, [$batchId]));
            if ($batchLain) {
                $p->tolak[] = "Invoice {$inv->invoice_number} juga menagih batch lain (" . implode(', ', $batchLain) . '). Pisahkan invoice-nya dulu.';
            }
        }
        if (!$p->boleh()) {
            return $p;
        }

        $namaLama = $anggota->map(fn ($a) => $a->tuk?->name ?? '-')->unique()->implode(', ');
        $p->dampak[] = "TUK: {$namaLama} → {$tuk->name}";
        $p->dampak[] = "{$anggota->count()} peserta batch {$batchId} pindah ke TUK baru";
        $p->dampak[] = 'Batch hilang dari daftar TUK lama dan muncul di daftar TUK baru';
        if ($jadwal->isNotEmpty()) {
            $p->dampak[] = "{$jadwal->count()} jadwal ikut pindah ke TUK baru (tanggal, asesor, dan hasil tidak berubah)";
        }
        if ($invoice->isNotEmpty()) {
            $angsuran = \App\Models\CollectivePayment::whereIn('invoice_id', $invoice->pluck('id'))->count();
            $p->dampak[] = "Invoice " . $invoice->pluck('invoice_number')->implode(', ') . ' ikut pindah ke TUK baru'
                . ($angsuran ? " beserta {$angsuran} angsuran" : '');
            $p->peringatan[] = 'Nama & alamat penerima yang tertulis di invoice tidak diubah otomatis. Minta bendahara menyesuaikannya bila perlu.';
            $p->peringatan[] = 'Jurnal keuangan tidak berubah (nominal sama, hanya TUK penagihannya yang pindah).';
        }

        $sudahVerif = $anggota->whereNotNull('tuk_verified_at')->count();
        if ($sudahVerif > 0) {
            $p->peringatan[] = "{$sudahVerif} peserta sudah diverifikasi TUK lama. Verifikasi itu tetap berlaku (tidak diulang oleh TUK baru).";
        }

        return $p;
    }

    public function jalankanTukBatch(string $batchId, int $tukId, string $alasan): void
    {
        $this->pastikan($this->cekTukBatch($batchId, $tukId));
        $anggota = $this->anggota($batchId);
        $sebelum = $anggota->mapWithKeys(fn ($a) => [$a->id => $a->tuk_id])->unique()->values()->all();
        [$jadwal, $invoice] = $this->ikutanTukBatch($batchId, $anggota);

        DB::transaction(function () use ($batchId, $tukId, $jadwal, $invoice) {
            Asesmen::where('collective_batch_id', $batchId)->update(['tuk_id' => $tukId]);
            Asesmen::where('collective_batch_id', $batchId)->whereNotNull('assigned_tuk_id')->update(['assigned_tuk_id' => $tukId]);
            if ($jadwal->isNotEmpty()) {
                Schedule::whereIn('id', $jadwal->pluck('id'))->update(['tuk_id' => $tukId]);
            }
            if ($invoice->isNotEmpty()) {
                Invoice::whereIn('id', $invoice->pluck('id'))->update(['tuk_id' => $tukId]);
                \App\Models\CollectivePayment::whereIn('invoice_id', $invoice->pluck('id'))->update(['tuk_id' => $tukId]);
            }
        });

        $this->audit('koreksi.tuk_batch', null, "Ganti TUK batch {$batchId} → " . Tuk::find($tukId)?->name,
            ['batch' => $batchId, 'tuk_id' => $sebelum, 'peserta' => $anggota->pluck('id')->all(),
             'jadwal' => $jadwal->pluck('id')->all(), 'invoice' => $invoice->pluck('id')->all()],
            ['tuk_id' => $tukId], $alasan);
    }

    /**
     * Jadwal & invoice milik batch yang ikut pindah saat TUK batch diganti.
     *
     * @return array{0: \Illuminate\Support\Collection<int, Schedule>, 1: \Illuminate\Support\Collection<int, Invoice>}
     */
    private function ikutanTukBatch(string $batchId, $anggota): array
    {
        $jadwal = Schedule::whereIn('id', $anggota->pluck('schedule_id')->filter()->unique())->get();
        $invoice = Invoice::whereJsonContains('batch_ids', $batchId)->get();

        return [$jadwal, $invoice];
    }

    /** @param \Illuminate\Support\Collection<int, Asesmen> $anggota */
    private function tolakBatchUmum(string $batchId, $anggota, KoreksiPratinjau $p): void
    {
        if ($anggota->isEmpty()) {
            $p->tolak[] = 'Batch tidak ditemukan.';
            return;
        }
        if (str_starts_with($batchId, 'DUMMY-BATCH-') || $anggota->contains(fn ($a) => $a->isDummy())) {
            $p->tolak[] = 'Batch simulasi dikelola dari halaman Akun Simulasi.';
        }
    }

    // ═════════════════════════════════════════════════════════════════
    // Helper
    // ═════════════════════════════════════════════════════════════════

    /** Pengaman bersama untuk mengubah data pendaftaran: hanya sebelum terjadwal. */
    private function pratinjauPendaftaran(Asesmen $a): KoreksiPratinjau
    {
        $p = new KoreksiPratinjau();
        $this->tolakUmum($a, $p);

        if ($a->schedule_id || in_array($a->status, self::STATUS_TERJADWAL) || filled($a->result)) {
            $p->tolak[] = 'Asesi sudah masuk jadwal atau sudah diases. Keluarkan dulu dari jadwal bila perlu.';
        }

        return $p;
    }

    private function tolakUmum(Asesmen $a, KoreksiPratinjau $p): void
    {
        if ($a->isDummy()) {
            $p->tolak[] = 'Asesi simulasi dikelola dari halaman Akun Simulasi.';
        }
    }

    /** @return string[] */
    private function dampakResetDokumenSkema(Asesmen $a): array
    {
        $dampak = [];
        foreach (['APL-02' => $a->apldua, 'FR.AK.01' => $a->frak01, 'FR.AK.04' => $a->frak04] as $nama => $dok) {
            if ($dok) {
                $dampak[] = "{$nama} dihapus (status: {$dok->status}); dibuat ulang saat asesi membuka formulir";
            }
        }
        if ($a->apldua?->gdrive_ujikom ?? null) {
            $dampak[] = 'Link Google Drive di APL-02 ikut terhapus; asesi perlu mengisinya lagi';
        }
        if ($a->fee_amount) {
            $dampak[] = 'Biaya tercatat (Rp ' . number_format((float) $a->fee_amount, 0, ',', '.') . ') tidak diubah otomatis';
        }

        return $dampak;
    }

    private function resetDokumenSkema(Asesmen $a): void
    {
        $a->apldua()->delete();
        $a->frak01()->delete();
        $a->frak04()->delete();
    }

    private function anggotaBatch(string $batchId, Asesmen $kecuali): ?Asesmen
    {
        return Asesmen::where('collective_batch_id', $batchId)
            ->whereKeyNot($kecuali->id)
            ->with(['tuk', 'skema', 'user'])
            ->first();
    }

    private function batchSudahDitagih(string $batchId): bool
    {
        return Invoice::whereJsonContains('batch_ids', $batchId)->exists();
    }

    private function adaPembayaranTerverifikasi(Asesmen $a): bool
    {
        return $a->payments()->where('status', 'verified')->exists();
    }

    private function dataJadwal(array $data): array
    {
        $online = ($data['location_type'] ?? 'offline') === 'online';

        return [
            'assessment_date' => $data['assessment_date'],
            'start_time'      => substr((string) $data['start_time'], 0, 5),
            'end_time'        => substr((string) $data['end_time'], 0, 5),
            'location_type'   => $data['location_type'],
            'location'        => $data['location'],
            'meeting_link'    => $online ? ($data['meeting_link'] ?? null) : null,
        ];
    }

    private function nilaiJadwal(Schedule $s, string $kolom): ?string
    {
        return match ($kolom) {
            'assessment_date'        => $s->assessment_date?->toDateString(),
            'start_time', 'end_time' => $s->{$kolom} ? substr((string) $s->{$kolom}, 0, 5) : null,
            'location_type'          => $s->location_type ?? 'offline',
            default                  => $s->{$kolom},
        };
    }

    private function pastikan(KoreksiPratinjau $p): void
    {
        if (!$p->boleh()) {
            throw new RuntimeException($p->tolak[0]);
        }
    }

    private function audit(string $action, $subject, string $desc, array $sebelum, array $sesudah, string $alasan): void
    {
        AuditLogger::log($action, $subject, $desc, ['sebelum' => $sebelum, 'sesudah' => $sesudah, 'alasan' => $alasan]);
    }
}
