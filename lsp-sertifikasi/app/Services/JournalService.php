<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use App\Models\HonorPayment;
use App\Models\OtherReceivable;
use App\Models\BiayaOperasional;
use Illuminate\Support\Facades\DB;

class JournalService
{
    // ── Ambil akun by kode (cached per request) ───────────────────────────
    private array $akunCache = [];

    private function akun(string $kode): ChartOfAccount
    {
        if (!isset($this->akunCache[$kode])) {
            $akun = ChartOfAccount::where('kode', $kode)->first();
            abort_if(!$akun, 500, "Akun CoA [{$kode}] tidak ditemukan. Pastikan seeder sudah dijalankan.");
            $this->akunCache[$kode] = $akun;
        }
        return $this->akunCache[$kode];
    }

    // ── Buat jurnal generik ───────────────────────────────────────────────
    private function createJournal(
        string $tanggal,
        string $keterangan,
        array  $lines,         // [['akun'=>'1-002','debit'=>X,'kredit'=>0], ...]
        string $refType,
        int    $refId
    ): JournalEntry {
        // Guard: jangan duplikat
        if (JournalEntry::existsFor($refType, $refId)) {
            throw new \RuntimeException("Jurnal untuk {$refType}#{$refId} sudah ada.");
        }

        return DB::transaction(function () use ($tanggal, $keterangan, $lines, $refType, $refId) {
            $entry = JournalEntry::create([
                'tanggal'     => $tanggal,
                'nomor'       => JournalEntry::generateNomor(),
                'keterangan'  => $keterangan,
                'ref_type'    => $refType,
                'ref_id'      => $refId,
                'created_by'  => auth()->id(),
            ]);

            foreach ($lines as $line) {
                JournalEntryLine::create([
                    'journal_entry_id'    => $entry->id,
                    'chart_of_account_id' => $this->akun($line['akun'])->id,
                    'debit'               => $line['debit'],
                    'kredit'              => $line['kredit'],
                    'keterangan'          => $line['ket'] ?? null,
                ]);
            }

            // Validasi: total debit harus = total kredit
            $totalDebit  = collect($lines)->sum('debit');
            $totalKredit = collect($lines)->sum('kredit');
            // Dibandingkan per sen: campuran int, float, dan string desimal tidak boleh dianggap beda
            if (round((float) $totalDebit, 2) !== round((float) $totalKredit, 2)) {
                throw new \RuntimeException("Jurnal tidak balance: debit={$totalDebit}, kredit={$totalKredit}");
            }

            return $entry;
        });
    }

    // ════════════════════════════════════════════════════════════════════════
    // PUBLIC METHODS — dipanggil dari controller
    // ════════════════════════════════════════════════════════════════════════

    /**
     * Payment asesi verified
     * Dr. 1-002 Bank
     *     Cr. 4-001 Pendapatan Sertifikasi
     */
    public function jurnalPaymentVerified(Payment $payment): JournalEntry
    {
        $nama = $payment->asesmen->full_name ?? 'Asesi';
        $skema = $payment->asesmen->skema->name ?? '-';

        return $this->createJournal(
            tanggal: now()->toDateString(),
            keterangan: "Penerimaan sertifikasi — {$nama} ({$skema})",
            lines: [
                [
                    'akun' => '1-002',
                    'debit' => $payment->amount,
                    'kredit' => 0,
                    'ket'  => "Pembayaran dari {$nama}"
                ],
                [
                    'akun' => '4-001',
                    'debit' => 0,
                    'kredit' => $payment->amount,
                    'ket'  => "Pendapatan sertifikasi {$skema}"
                ],
            ],
            refType: Payment::class,
            refId: $payment->id,
        );
    }

    /**
     * Piutang asesi timbul saat payment dibuat
     * Dr. 1-003 Piutang Asesi
     *     Cr. 4-001 Pendapatan Sertifikasi
     */
    public function jurnalPiutangAsesi(Payment $payment, ?string $tanggal = null): JournalEntry
    {
        $nama  = $payment->asesmen->full_name ?? 'Asesi';
        $skema = $payment->asesmen->skema->name ?? '-';

        return $this->createJournal(
            tanggal: $tanggal ?? now()->toDateString(),
            keterangan: "Piutang sertifikasi — {$nama} ({$skema})",
            lines: [
                [
                    'akun' => '1-003',
                    'debit' => $payment->amount,
                    'kredit' => 0,
                    'ket'  => "Piutang dari {$nama}"
                ],
                [
                    'akun' => '4-001',
                    'debit' => 0,
                    'kredit' => $payment->amount,
                    'ket'  => "Pendapatan sertifikasi {$skema}"
                ],
            ],
            refType: Payment::class . '_piutang',
            refId: $payment->id,
        );
    }

    /**
     * Pendapatan luar asesmen dicatat
     * Dr. 1-002 Bank
     *     Cr. {coa pilihan bendahara} Pendapatan Luar
     */
    public function jurnalPendapatanLuar(\App\Models\PendapatanLuar $pendapatan): \App\Models\JournalEntry
    {
        $coa = $pendapatan->coa;

        return $this->createJournal(
            tanggal: $pendapatan->tanggal->toDateString(),
            keterangan: "Pendapatan luar — {$pendapatan->uraian}" .
                ($pendapatan->kategori ? " ({$pendapatan->kategori})" : ''),
            lines: [
                [
                    'akun'   => '1-002',
                    'debit'  => $pendapatan->jumlah,
                    'kredit' => 0,
                    'ket'    => "Penerimaan: {$pendapatan->uraian}",
                ],
                [
                    'akun'   => $coa->kode,
                    'debit'  => 0,
                    'kredit' => $pendapatan->jumlah,
                    'ket'    => $pendapatan->uraian,
                ],
            ],
            refType: \App\Models\PendapatanLuar::class,
            refId: $pendapatan->id,
        );
    }


    /**
     * Saat piutang lainnya dicatat:
     * Dr. Piutang Lainnya (coa_id asesi) / Cr. Pendapatan atau akun lawan
     * 
     * Untuk piutang (bukan pendapatan), lawan debitnya adalah akun Bank (1-002).
     * Artinya: LSP sudah keluarkan kas → jadi piutang.
     * Dr. Piutang Lainnya / Cr. Kas-Bank (1-002)
     */
    public function jurnalPiutangLainnya(OtherReceivable $piutang): JournalEntry
    {
        $akunPiutang = $piutang->coa; // ChartOfAccount object

        if ($piutang->jenis === 'pinjaman') {
            $kodeLawan = '1-002';
        } else {
            // jenis tagihan: pakai coa_lawan_id yang dipilih user
            $akunLawan = $piutang->coaLawan ?? ChartOfAccount::where('kode', '4-002')->firstOrFail();
            $kodeLawan = $akunLawan->kode;
        }

        return $this->createJournal(
            tanggal: $piutang->tanggal,
            keterangan: 'Piutang ' . ucfirst($piutang->jenis) . ' — ' . $piutang->nama_pihak . ': ' . $piutang->uraian,
            refType: OtherReceivable::class,
            refId: $piutang->id,
            lines: [
                ['akun' => $akunPiutang->kode, 'debit' => $piutang->jumlah, 'kredit' => 0, 'ket' => $piutang->uraian],
                ['akun' => $kodeLawan,         'debit' => 0, 'kredit' => $piutang->jumlah,  'ket' => $piutang->nama_pihak],
            ]
        );
    }

    public function jurnalPiutangLainnyaLunas(OtherReceivable $piutang): JournalEntry
    {
        $akunPiutang = $piutang->coa;

        return $this->createJournal(
            tanggal: $piutang->tanggal_lunas,
            keterangan: 'Pelunasan Piutang — ' . $piutang->nama_pihak . ': ' . $piutang->uraian,
            refType: OtherReceivable::class . '_lunas',
            refId: $piutang->id,
            lines: [
                ['akun' => '1-002',            'debit' => $piutang->jumlah_lunas, 'kredit' => 0,                      'ket' => "Kas masuk dari {$piutang->nama_pihak}"],
                ['akun' => $akunPiutang->kode, 'debit' => 0,                     'kredit' => $piutang->jumlah_lunas, 'ket' => $piutang->uraian],
            ]
        );
    }

    /**
     * Piutang TUK timbul saat invoice kolektif dikirim
     * Dr. 1-003 Piutang Asesi (digunakan juga untuk piutang TUK)
     *     Cr. 4-001 Pendapatan Sertifikasi
     */
    public function jurnalPiutangInvoice(\App\Models\Invoice $invoice, ?string $tanggal = null): JournalEntry
    {
        return $this->createJournal(
            tanggal: $tanggal ?? now()->toDateString(),
            keterangan: "Piutang kolektif — {$invoice->recipient_name} ({$invoice->invoice_number})",
            lines: [
                [
                    'akun' => '1-003',
                    'debit' => (int)$invoice->total_amount,
                    'kredit' => 0,
                    'ket'  => "Piutang dari {$invoice->recipient_name}"
                ],
                [
                    'akun' => '4-001',
                    'debit' => 0,
                    'kredit' => (int)$invoice->total_amount,
                    'ket'  => "Pendapatan sertifikasi kolektif {$invoice->invoice_number}"
                ],
            ],
            refType: \App\Models\Invoice::class . '_piutang',
            refId: $invoice->id,
        );
    }

    /**
     * Piutang TUK lunas saat angsuran diverifikasi
     * Dr. 1-002 Bank
     *     Cr. 1-003 Piutang Asesi
     */
    public function jurnalPiutangInvoiceLunas(\App\Models\CollectivePayment $payment, ?string $tanggal = null): JournalEntry
    {
        $invoice = $payment->invoice;

        return $this->createJournal(
            tanggal: $tanggal ?? now()->toDateString(),
            keterangan: "Pelunasan angsuran ke-{$payment->installment_number} — {$invoice->invoice_number}",
            lines: [
                [
                    'akun' => '1-002',
                    'debit' => (int)$payment->amount,
                    'kredit' => 0,
                    'ket'  => "Angsuran ke-{$payment->installment_number} {$invoice->invoice_number}"
                ],
                [
                    'akun' => '1-003',
                    'debit' => 0,
                    'kredit' => (int)$payment->amount,
                    'ket'  => "Piutang lunas {$invoice->invoice_number}"
                ],
            ],
            refType: \App\Models\CollectivePayment::class,
            refId: $payment->id,
        );
    }

    /**
     * Piutang asesi lunas saat payment verified
     * Dr. 1-002 Bank
     *     Cr. 1-003 Piutang Asesi
     */
    public function jurnalPiutangLunas(Payment $payment, ?string $tanggal = null): JournalEntry
    {
        $nama = $payment->asesmen->full_name ?? 'Asesi';

        return $this->createJournal(
            tanggal: $tanggal ?? now()->toDateString(),
            keterangan: "Pelunasan piutang sertifikasi — {$nama}",
            lines: [
                [
                    'akun' => '1-002',
                    'debit' => $payment->amount,
                    'kredit' => 0,
                    'ket'  => "Kas masuk dari {$nama}"
                ],
                [
                    'akun' => '1-003',
                    'debit' => 0,
                    'kredit' => $payment->amount,
                    'ket'  => "Piutang lunas {$nama}"
                ],
            ],
            refType: Payment::class,
            refId: $payment->id,
        );
    }

    /**
     * Pembayaran asesi terverifikasi: jurnal piutang (kalau belum ada, mis. asesi tidak
     * upload bukti lewat sistem) lalu jurnal pelunasan. Aman dipanggil ulang.
     * Akun simulasi (dummy) tidak dijurnal.
     */
    public function jurnalPembayaranTerverifikasi(Payment $payment): void
    {
        $payment->loadMissing('asesmen.skema', 'asesmen.user');
        if ($payment->asesmen?->isDummy()) {
            return;
        }

        if (!JournalEntry::existsFor(Payment::class . '_piutang', $payment->id)) {
            $this->jurnalPiutangAsesi($payment);
        }
        if (!JournalEntry::existsFor(Payment::class, $payment->id)) {
            $this->jurnalPiutangLunas($payment, $payment->verified_at?->toDateString());
        }
    }


    /**
     * Honor payment dibuat → catat utang honor
     * Dr. 5-001 Beban Honor
     *     Cr. 2-001 Utang Honor Asesor
     */
    public function jurnalHonorDibuat(HonorPayment $honor, ?string $tanggal = null): JournalEntry
    {
        $nama = $honor->asesor->nama ?? 'Asesor';

        // Uang harian ikut total. Akunnya diatur di config/honor.php: kalau sama dengan akun
        // honor → satu baris beban (seperti sebelumnya); kalau beda → baris beban dipisah.
        $akunHonor   = config('honor.akun_honor', '5-001');
        $akunHarian  = config('honor.akun_uang_harian', $akunHonor);
        $uangHarian  = (float) $honor->details()->sum('uang_harian');

        $bebanLines = ($uangHarian > 0 && $akunHarian !== $akunHonor)
            ? [
                [
                    'akun'   => $akunHonor,
                    'debit'  => (float) $honor->total - $uangHarian,
                    'kredit' => 0.0,
                    'ket'    => "Beban honor {$nama}",
                ],
                [
                    'akun'   => $akunHarian,
                    'debit'  => $uangHarian,
                    'kredit' => 0.0,
                    'ket'    => "Uang harian {$nama}",
                ],
            ]
            : [[
                'akun'   => $akunHonor,
                'debit'  => (float) $honor->total,
                'kredit' => 0.0,
                'ket'    => $uangHarian > 0 ? "Beban honor & uang harian {$nama}" : "Beban honor {$nama}",
            ]];

        return $this->createJournal(
            tanggal: $tanggal ?? now()->toDateString(),
            keterangan: "Pengakuan beban honor asesor — {$nama} ({$honor->nomor_kwitansi})",
            lines: [
                ...$bebanLines,
                [
                    'akun' => '2-001',
                    'debit' => 0.0,
                    'kredit' => (float) $honor->total,
                    'ket'  => "Utang honor {$honor->nomor_kwitansi}"
                ],
            ],
            refType: HonorPayment::class . '_dibuat',
            refId: $honor->id,
        );
    }

    /**
     * Honor dibayar → lunasi utang honor
     * Dr. 2-001 Utang Honor Asesor
     *     Cr. 1-002 Bank
     */
    public function jurnalHonorDibayar(HonorPayment $honor): JournalEntry
    {
        $nama = $honor->asesor->nama ?? 'Asesor';

        return $this->createJournal(
            tanggal: $honor->dibayar_at->toDateString(),
            keterangan: "Pelunasan honor asesor — {$nama} ({$honor->nomor_kwitansi})",
            lines: [
                [
                    'akun' => '2-001',
                    'debit' => $honor->total,
                    'kredit' => 0,
                    'ket'  => "Lunasi utang honor {$nama}"
                ],
                [
                    'akun' => '1-002',
                    'debit' => 0,
                    'kredit' => $honor->total,
                    'ket'  => "Transfer honor {$honor->nomor_kwitansi}"
                ],
            ],
            refType: HonorPayment::class,
            refId: $honor->id,
        );
    }

    /**
     * Biaya operasional dicatat
     * Dr. 5-002 Beban Operasional
     *     Cr. 1-002 Bank
     */
    public function jurnalBiayaOperasional(BiayaOperasional $biaya): JournalEntry
    {

        return $this->createJournal(
            tanggal: $biaya->tanggal->toDateString(),
            keterangan: "Biaya operasional — {$biaya->uraian} ({$biaya->nama_penerima})",
            lines: [
                [
                    'akun' => '5-002',
                    'debit' => $biaya->total,
                    'kredit' => 0,
                    'ket'  => $biaya->uraian
                ],
                [
                    'akun' => '1-002',
                    'debit' => 0,
                    'kredit' => $biaya->total,
                    'ket'  => "Dibayar ke {$biaya->nama_penerima}"
                ],
            ],
            refType: BiayaOperasional::class,
            refId: $biaya->id,
        );
    }

    /**
     * Hapus jurnal (beserta barisnya) milik satu transaksi asal.
     * Dipakai saat transaksi diedit (jurnal dibuat ulang) atau dihapus.
     */
    public function hapusJurnal(string $refType, int $refId): int
    {
        $ids = JournalEntry::where('ref_type', $refType)->where('ref_id', $refId)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        JournalEntryLine::whereIn('journal_entry_id', $ids)->delete();
        JournalEntry::whereIn('id', $ids)->delete();

        return $ids->count();
    }

    /**
     * Distribusi ke yayasan
     * Dr. 3-002 Surplus Tahun Berjalan
     *     Cr. 2-003 Hutang Distribusi Yayasan
     */
    public function jurnalDistribusi(int $jumlah, int $tahun): JournalEntry
    {
        // Pakai ref_type khusus untuk distribusi (tidak ada model spesifik)
        if (JournalEntry::existsFor('distribusi_yayasan', $tahun)) {
            throw new \RuntimeException("Jurnal distribusi tahun {$tahun} sudah ada.");
        }

        return $this->createJournal(
            tanggal: now()->toDateString(),
            keterangan: "Distribusi surplus ke yayasan tahun {$tahun}",
            lines: [
                [
                    'akun' => '3-002',
                    'debit' => $jumlah,
                    'kredit' => 0,
                    'ket'  => "Distribusi surplus {$tahun}"
                ],
                [
                    'akun' => '2-003',
                    'debit' => 0,
                    'kredit' => $jumlah,
                    'ket'  => "Hutang distribusi yayasan"
                ],
            ],
            refType: 'distribusi_yayasan',
            refId: $tahun,
        );
    }

    /**
     * Jurnal balik distribusi (awal tahun berikutnya)
     * Dr. 2-003 Hutang Distribusi Yayasan
     *     Cr. 3-002 Surplus Tahun Berjalan
     */
    public function jurnalBalikDistribusi(int $jumlah, int $tahun): JournalEntry
    {
        return $this->createJournal(
            tanggal: now()->toDateString(),
            keterangan: "Jurnal balik distribusi yayasan tahun {$tahun}",
            lines: [
                [
                    'akun' => '2-003',
                    'debit' => $jumlah,
                    'kredit' => 0,
                    'ket'  => "Balik hutang distribusi {$tahun}"
                ],
                [
                    'akun' => '3-002',
                    'debit' => 0,
                    'kredit' => $jumlah,
                    'ket'  => "Balik surplus {$tahun}"
                ],
            ],
            refType: 'jurnal_balik_distribusi',
            refId: $tahun,
        );
    }
}
