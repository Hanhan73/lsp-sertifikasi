<?php

namespace App\Services;

use App\Models\BiayaOperasional;
use App\Models\CollectivePayment;
use App\Models\HonorPayment;
use App\Models\Invoice;
use App\Models\OtherReceivable;
use App\Models\Payment;
use App\Models\PendapatanLuar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mencari transaksi keuangan yang BELUM punya jurnal, untuk semua jenis transaksi di sistem.
 * Dipakai oleh perintah keuangan:sinkron-jurnal (membuat jurnalnya, dengan tanggal transaksi
 * asli) dan oleh dashboard bendahara (peringatan).
 *
 * Akun simulasi (dummy) tidak ikut, sama seperti alur normal.
 */
class CekJurnalService
{
    /** Grup untuk opsi --jenis */
    public const GRUP = [
        'honor'      => 'Honor asesor',
        'pembayaran' => 'Pembayaran asesi',
        'kolektif'   => 'Invoice kolektif TUK',
        'piutang'    => 'Piutang lainnya',
        'pendapatan' => 'Pendapatan luar',
        'biaya-ops'  => 'Biaya operasional',
    ];

    public function __construct(private JournalService $jurnal) {}

    /**
     * Jumlah transaksi tanpa jurnal per jenis (hanya yang > 0). Murah: satu query count per jenis.
     *
     * @return array<string,int> label => jumlah
     */
    public function ringkasan(): array
    {
        $hasil = [];
        foreach ($this->jenis() as $j) {
            $n = $j['query']()->count();
            if ($n > 0) {
                $hasil[$j['label']] = $n;
            }
        }

        return $hasil;
    }

    public function jumlah(): int
    {
        return array_sum($this->ringkasan());
    }

    /**
     * Daftar transaksi tanpa jurnal, urut sesuai urutan pembukuan (utang sebelum pelunasan).
     * Tiap baris: jenis, id, label, tanggal (Y-m-d|null), nominal, catatan, user_id, jalankan (closure|null).
     */
    public function daftar(?string $grup = null): Collection
    {
        $baris = collect();
        foreach ($this->jenis() as $j) {
            if ($grup && $j['grup'] !== $grup) {
                continue;
            }
            foreach ($j['query']()->orderBy($j['query']()->getModel()->getTable() . '.id')->get() as $m) {
                $b = $j['baris']($m);
                $b['jenis'] = $j['label'];
                $b['id']    = $m->id;
                $b['catatan'] ??= '';
                if (!$b['tanggal'] && $b['jalankan']) {
                    $b['catatan']  = 'DILEWATI: tanggal transaksi kosong';
                    $b['jalankan'] = null;
                }
                $baris->push($b);
            }
        }

        return $baris;
    }

    /**
     * Jurnal yang ADA tapi tidak cocok lagi dengan sumbernya (honor & pembayaran asesi):
     * sumbernya sudah dihapus, statusnya bukan lunas, atau nominalnya beda.
     * Tiap baris: jenis, jurnal_id, nomor, tanggal, nominal_jurnal, nominal_sumber, masalah,
     * user_id, perbaiki (closure: hapus, lalu buat ulang bila sumbernya masih sah).
     */
    public function tidakCocok(?string $grup = null): Collection
    {
        $j    = $this->jurnal;
        $cek  = [];
        if (!$grup || $grup === 'honor') {
            $cek[] = ['Honor dibuat', HonorPayment::class . '_dibuat', fn ($id) => HonorPayment::find($id),
                fn ($h) => null, fn ($h) => (float) $h->total,
                fn ($h) => $j->jurnalHonorDibuat($h->fresh(['asesor']), self::tgl($h->tanggal_kwitansi ?? $h->created_at))];
            $cek[] = ['Honor dibayar', HonorPayment::class, fn ($id) => HonorPayment::find($id),
                fn ($h) => in_array($h->status, ['sudah_dibayar', 'dikonfirmasi'], true) && $h->dibayar_at
                    ? null : 'kwitansi belum berstatus dibayar', fn ($h) => (float) $h->total,
                fn ($h) => $j->jurnalHonorDibayar($h->fresh(['asesor']))];
        }
        if (!$grup || $grup === 'pembayaran') {
            // Akun simulasi tidak boleh masuk laporan keuangan (jurnal lama sebelum aturan ini)
            $dummy = fn ($p) => $p->asesmen?->isDummy() ? 'akun simulasi (dummy)' : null;
            $cek[] = ['Piutang asesi', Payment::class . '_piutang', fn ($id) => Payment::find($id),
                $dummy, fn ($p) => (float) $p->amount,
                fn ($p) => $j->jurnalPiutangAsesi($p->fresh(['asesmen.skema']),
                    self::tgl(collect([$p->created_at, $p->verified_at])->filter()->min()))];
            $cek[] = ['Pelunasan asesi', Payment::class, fn ($id) => Payment::find($id),
                fn ($p) => $dummy($p) ?? ($p->status === 'verified' ? null : 'pembayaran tidak berstatus verified'),
                fn ($p) => (float) $p->amount,
                fn ($p) => $j->jurnalPiutangLunas($p->fresh(['asesmen.skema']), self::tgl($p->verified_at))];
        }

        $hasil = collect();
        foreach ($cek as [$label, $refType, $cari, $statusSalah, $nominal, $buatUlang]) {
            $entries = \App\Models\JournalEntry::where('ref_type', $refType)
                ->withSum('lines as total_debit', 'debit')->orderBy('tanggal')->get();

            foreach ($entries as $e) {
                $sumber  = $cari($e->ref_id);
                $masalah = !$sumber ? 'sumber sudah dihapus' : $statusSalah($sumber);
                $nilai   = $sumber ? $nominal($sumber) : null;
                if (!$masalah && round($nilai, 2) !== round((float) $e->total_debit, 2)) {
                    $masalah = 'nominal beda';
                }
                if (!$masalah) {
                    continue;
                }

                $ulang = $masalah === 'nominal beda';
                // Pembayaran asesi yang datanya terhapus (mis. akun asesi dihapus) bisa saja uangnya
                // benar diterima → jangan hapus otomatis, harus diputuskan bendahara.
                $manual = !$sumber && str_starts_with($refType, Payment::class);
                $hasil->push([
                    'jenis'          => $label,
                    'jurnal_id'      => $e->id,
                    'nomor'          => $e->nomor,
                    'tanggal'        => self::tgl($e->tanggal),
                    'nominal_jurnal' => (float) $e->total_debit,
                    'nominal_sumber' => $nilai,
                    'masalah'        => $masalah,
                    'tindakan'       => $manual ? 'PERIKSA MANUAL' : ($ulang ? 'buat ulang' : 'hapus jurnal'),
                    'user_id'        => $e->created_by,
                    'perbaiki'       => $manual ? null : function () use ($j, $refType, $e, $ulang, $sumber, $buatUlang) {
                        $j->hapusJurnal($refType, $e->ref_id);
                        if ($ulang) {
                            $buatUlang($sumber);
                        }
                    },
                ]);
            }
        }

        return $hasil;
    }

    // ─────────────────────────────────────────────────────────────────────

    private function tanpaJurnal(Builder $q, string $refType): Builder
    {
        $tabel = $q->getModel()->getTable();

        return $q->whereNotExists(fn ($s) => $s->selectRaw('1')->from('journal_entries')
            ->where('journal_entries.ref_type', $refType)
            ->whereColumn('journal_entries.ref_id', "{$tabel}.id"));
    }

    private static function tgl($nilai): ?string
    {
        return $nilai ? Carbon::parse($nilai)->toDateString() : null;
    }

    private function bukanDummyTuk(Builder $q, string $relasiTuk): Builder
    {
        return $q->whereDoesntHave("{$relasiTuk}.user", fn ($u) => $u->where('is_dummy', true));
    }

    private function jenis(): array
    {
        $j = $this->jurnal;

        return [
            // ── Honor asesor ────────────────────────────────────────────
            [
                'grup'  => 'honor', 'label' => 'Honor dibuat',
                'query' => fn () => $this->tanpaJurnal(HonorPayment::query(), HonorPayment::class . '_dibuat'),
                'baris' => function (HonorPayment $h) use ($j) {
                    $tgl = self::tgl($h->tanggal_kwitansi ?? $h->created_at);
                    return [
                        'label' => $h->nomor_kwitansi, 'tanggal' => $tgl, 'nominal' => (float) $h->total,
                        'user_id' => $h->dibuat_oleh,
                        'jalankan' => fn () => $j->jurnalHonorDibuat($h->fresh(['asesor']), $tgl),
                    ];
                },
            ],
            [
                'grup'  => 'honor', 'label' => 'Honor dibayar',
                'query' => fn () => $this->tanpaJurnal(
                    HonorPayment::whereIn('status', ['sudah_dibayar', 'dikonfirmasi']), HonorPayment::class),
                'baris' => fn (HonorPayment $h) => [
                    'label' => $h->nomor_kwitansi, 'tanggal' => self::tgl($h->dibayar_at), 'nominal' => (float) $h->total,
                    'user_id' => $h->dibayar_oleh ?? $h->dibuat_oleh,
                    // memakai dibayar_at sebagai tanggal jurnal
                    'jalankan' => fn () => $j->jurnalHonorDibayar($h->fresh(['asesor'])),
                ],
            ],

            // ── Pembayaran asesi (mandiri) ──────────────────────────────
            [
                'grup'  => 'pembayaran', 'label' => 'Piutang asesi',
                'query' => fn () => $this->tanpaJurnal(
                    Payment::where('status', 'verified')->whereHas('asesmen', fn ($q) => $q->bukanDummy()),
                    Payment::class . '_piutang'),
                'baris' => function (Payment $p) use ($j) {
                    // Piutang tidak boleh lebih lambat dari pelunasannya
                    $tgl = self::tgl(collect([$p->created_at, $p->verified_at])->filter()->min());
                    return [
                        'label' => $p->asesmen->full_name ?? '-', 'tanggal' => $tgl, 'nominal' => (float) $p->amount,
                        'user_id' => $p->verified_by,
                        'jalankan' => fn () => $j->jurnalPiutangAsesi($p->fresh(['asesmen.skema']), $tgl),
                    ];
                },
            ],
            [
                'grup'  => 'pembayaran', 'label' => 'Pelunasan asesi',
                'query' => fn () => $this->tanpaJurnal(
                    Payment::where('status', 'verified')->whereHas('asesmen', fn ($q) => $q->bukanDummy()),
                    Payment::class),
                'baris' => function (Payment $p) use ($j) {
                    $tgl = self::tgl($p->verified_at);
                    return [
                        'label' => $p->asesmen->full_name ?? '-', 'tanggal' => $tgl, 'nominal' => (float) $p->amount,
                        'user_id' => $p->verified_by,
                        'jalankan' => fn () => $j->jurnalPiutangLunas($p->fresh(['asesmen.skema']), $tgl),
                    ];
                },
            ],

            // ── Invoice kolektif TUK ────────────────────────────────────
            [
                'grup'  => 'kolektif', 'label' => 'Piutang invoice',
                'query' => fn () => $this->tanpaJurnal(
                    $this->bukanDummyTuk(Invoice::whereIn('status', ['sent', 'paid']), 'tuk'),
                    Invoice::class . '_piutang'),
                'baris' => function (Invoice $i) use ($j) {
                    $tgl = self::tgl($i->issued_at ?? $i->created_at);
                    return [
                        'label' => $i->invoice_number, 'tanggal' => $tgl, 'nominal' => (float) $i->total_amount,
                        'user_id' => $i->issued_by,
                        'jalankan' => fn () => $j->jurnalPiutangInvoice($i->fresh(), $tgl),
                    ];
                },
            ],
            [
                'grup'  => 'kolektif', 'label' => 'Angsuran invoice',
                'query' => fn () => $this->tanpaJurnal(
                    $this->bukanDummyTuk(CollectivePayment::where('status', 'verified')->whereHas('invoice'), 'invoice.tuk'),
                    CollectivePayment::class),
                'baris' => function (CollectivePayment $c) use ($j) {
                    $tgl = self::tgl($c->verified_at);
                    return [
                        'label' => ($c->invoice->invoice_number ?? '-') . ' ke-' . $c->installment_number,
                        'tanggal' => $tgl, 'nominal' => (float) $c->amount, 'user_id' => $c->verified_by,
                        'jalankan' => fn () => $j->jurnalPiutangInvoiceLunas($c->fresh(['invoice']), $tgl),
                    ];
                },
            ],

            // ── Piutang lainnya (pinjaman / tagihan) ────────────────────
            [
                'grup'  => 'piutang', 'label' => 'Piutang lainnya',
                'query' => fn () => $this->tanpaJurnal(OtherReceivable::query(), OtherReceivable::class),
                'baris' => fn (OtherReceivable $r) => [
                    'label' => $r->nama_pihak, 'tanggal' => self::tgl($r->tanggal), 'nominal' => (float) $r->jumlah,
                    'user_id' => $r->created_by,
                    'jalankan' => fn () => $j->jurnalPiutangLainnya($r->fresh(['coa', 'coaLawan'])),
                ],
            ],
            [
                'grup'  => 'piutang', 'label' => 'Pelunasan piutang',
                'query' => fn () => $this->tanpaJurnal(OtherReceivable::where('status', 'lunas'), OtherReceivable::class . '_lunas'),
                'baris' => fn (OtherReceivable $r) => [
                    'label' => $r->nama_pihak, 'tanggal' => self::tgl($r->tanggal_lunas), 'nominal' => (float) $r->jumlah_lunas,
                    'user_id' => $r->updated_by ?? $r->created_by,
                    'jalankan' => fn () => $j->jurnalPiutangLainnyaLunas($r->fresh(['coa'])),
                ],
            ],

            // ── Pendapatan luar & biaya operasional ─────────────────────
            [
                'grup'  => 'pendapatan', 'label' => 'Pendapatan luar',
                'query' => fn () => $this->tanpaJurnal(PendapatanLuar::query(), PendapatanLuar::class),
                'baris' => fn (PendapatanLuar $p) => [
                    'label' => $p->uraian, 'tanggal' => self::tgl($p->tanggal), 'nominal' => (float) $p->jumlah,
                    'user_id' => $p->created_by,
                    'jalankan' => fn () => $j->jurnalPendapatanLuar($p->fresh(['coa'])),
                ],
            ],
            [
                'grup'  => 'biaya-ops', 'label' => 'Biaya operasional',
                'query' => fn () => $this->tanpaJurnal(BiayaOperasional::query(), BiayaOperasional::class),
                'baris' => fn (BiayaOperasional $b) => [
                    'label' => $b->nomor . ' ' . $b->uraian, 'tanggal' => self::tgl($b->tanggal), 'nominal' => (float) $b->total,
                    'user_id' => $b->created_by,
                    'jalankan' => fn () => $j->jurnalBiayaOperasional($b->fresh()),
                ],
            ],
        ];
    }
}
