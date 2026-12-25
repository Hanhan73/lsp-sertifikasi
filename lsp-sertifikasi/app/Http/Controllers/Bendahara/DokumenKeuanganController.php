<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\Asesmen;
use App\Models\Asesor;
use App\Models\CollectivePayment;
use App\Models\HonorPayment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PendapatanLuar;
use App\Models\Tuk;
use Illuminate\Http\Request;

/**
 * Daftar semua invoice & kwitansi di satu tempat (hanya baca).
 * Unduhan PDF memakai route yang sudah ada di modul pembayaran & honor.
 */
class DokumenKeuanganController extends Controller
{
    public const TAB = [
        'invoice-kolektif'  => 'Invoice Kolektif',
        'kwitansi-kolektif' => 'Kwitansi Angsuran Kolektif',
        'individu'          => 'Invoice & Kwitansi Individu',
        'honor'             => 'Kwitansi Honor Asesor',
        'pendapatan-luar'   => 'Pendapatan Luar',
    ];

    /** Kolom yang boleh diurutkan per tab (kunci URL → kolom/subquery). Kunci pertama = urutan bawaan. */
    private function kolomUrut(string $tab): array
    {
        return match ($tab) {
            'invoice-kolektif' => [
                'tanggal' => 'issued_at',
                'nomor'   => 'invoice_number',
                'tuk'     => Tuk::select('name')->whereColumn('tuks.id', 'invoices.tuk_id'),
                'total'   => 'total_amount',
                'status'  => 'status',
            ],
            'kwitansi-kolektif' => [
                'tanggal'  => 'verified_at',
                'invoice'  => Invoice::select('invoice_number')->whereColumn('invoices.id', 'collective_payments.invoice_id'),
                'angsuran' => 'installment_number',
                'batch'    => 'batch_id',
                'nominal'  => 'amount',
            ],
            'individu' => [
                'tanggal' => 'created_at',
                'nama'    => Asesmen::select('full_name')->whereColumn('asesmens.id', 'payments.asesmen_id'),
                'nominal' => 'amount',
                'status'  => 'status',
            ],
            'honor' => [
                'tanggal' => 'tanggal_kwitansi',
                'nomor'   => 'nomor_kwitansi',
                'asesor'  => Asesor::select('nama')->whereColumn('asesors.id', 'honor_payments.asesor_id'),
                'total'   => 'total',
                'status'  => 'status',
            ],
            'pendapatan-luar' => [
                'tanggal'  => 'invoice_tanggal',
                'nomor'    => 'invoice_nomor',
                'penerima' => 'penerima_nama',
                'jumlah'   => 'jumlah',
            ],
        };
    }

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TAB) ? $request->query('tab') : 'invoice-kolektif';
        $q     = trim((string) $request->query('q', ''));
        $bulan = (int) $request->query('bulan') ?: null;
        $tahun = (int) $request->query('tahun') ?: null;

        $kolom = $this->kolomUrut($tab);
        $sort  = array_key_exists($request->query('sort'), $kolom) ? $request->query('sort') : array_key_first($kolom);
        $arah  = $request->query('arah') === 'asc' ? 'asc' : 'desc';

        [$query, $kolomTanggal] = match ($tab) {
            'invoice-kolektif'  => [$this->invoiceKolektif($q), 'issued_at'],
            'kwitansi-kolektif' => [$this->kwitansiKolektif($q), 'verified_at'],
            'individu'          => [$this->individu($q), 'created_at'],
            'honor'             => [$this->honor($q), 'tanggal_kwitansi'],
            'pendapatan-luar'   => [$this->pendapatanLuar($q), 'invoice_tanggal'],
        };

        $rows = $query
            ->when($tahun, fn ($w) => $w->whereYear($kolomTanggal, $tahun))
            ->when($bulan, fn ($w) => $w->whereMonth($kolomTanggal, $bulan))
            ->orderBy($kolom[$sort], $arah)
            ->orderBy('id', $arah)
            ->paginate(25)->withQueryString();

        $jumlah = [
            'invoice-kolektif'  => Invoice::where('batch_ids', 'not like', '%DUMMY-BATCH-%')->count(),
            'kwitansi-kolektif' => CollectivePayment::where('status', 'verified')->count(),
            'individu'          => Payment::whereHas('asesmen', fn ($a) => $a->bukanDummy())->count(),
            'honor'             => HonorPayment::count(),
            'pendapatan-luar'   => PendapatanLuar::whereNotNull('invoice_nomor')->count(),
        ];

        return view('bendahara.dokumen.index', [
            'tab' => $tab, 'tabs' => self::TAB, 'rows' => $rows, 'jumlah' => $jumlah,
            'q' => $q, 'bulan' => $bulan, 'tahun' => $tahun, 'sort' => $sort, 'arah' => $arah,
            'tahunList' => range((int) now()->year, 2024),
        ]);
    }

    private function invoiceKolektif(string $q)
    {
        return Invoice::with(['tuk', 'collectivePayments'])
            ->where('batch_ids', 'not like', '%DUMMY-BATCH-%')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('invoice_number', 'like', "%{$q}%")
                ->orWhere('recipient_name', 'like', "%{$q}%")
                ->orWhere('batch_ids', 'like', "%{$q}%")
                ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%"))));
    }

    private function kwitansiKolektif(string $q)
    {
        return CollectivePayment::with(['invoice.tuk'])
            ->where('status', 'verified')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('batch_id', 'like', "%{$q}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$q}%")
                    ->orWhere('recipient_name', 'like', "%{$q}%")
                    ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%")))));
    }

    private function individu(string $q)
    {
        return Payment::with(['asesmen.skema', 'asesmen.tuk'])
            ->whereHas('asesmen', fn ($a) => $a->bukanDummy())
            ->when($q !== '', fn ($w) => $w->whereHas('asesmen', fn ($a) => $a
                ->where('full_name', 'like', "%{$q}%")
                ->orWhere('collective_batch_id', 'like', "%{$q}%")
                ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%"))));
    }

    private function honor(string $q)
    {
        return HonorPayment::with(['asesor'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('nomor_kwitansi', 'like', "%{$q}%")
                ->orWhereHas('asesor', fn ($s) => $s->where('nama', 'like', "%{$q}%"))));
    }

    /** Hanya pendapatan luar yang sudah diisi data invoice-nya. */
    private function pendapatanLuar(string $q)
    {
        return PendapatanLuar::whereNotNull('invoice_nomor')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('invoice_nomor', 'like', "%{$q}%")
                ->orWhere('penerima_nama', 'like', "%{$q}%")
                ->orWhere('uraian', 'like', "%{$q}%")));
    }
}
