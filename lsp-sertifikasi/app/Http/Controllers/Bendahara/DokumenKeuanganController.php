<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\CollectivePayment;
use App\Models\HonorPayment;
use App\Models\Invoice;
use App\Models\Payment;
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
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TAB) ? $request->query('tab') : 'invoice-kolektif';
        $q     = trim((string) $request->query('q', ''));
        $bulan = (int) $request->query('bulan') ?: null;
        $tahun = (int) $request->query('tahun') ?: null;

        $rows = match ($tab) {
            'invoice-kolektif'  => $this->invoiceKolektif($q, $bulan, $tahun),
            'kwitansi-kolektif' => $this->kwitansiKolektif($q, $bulan, $tahun),
            'individu'          => $this->individu($q, $bulan, $tahun),
            'honor'             => $this->honor($q, $bulan, $tahun),
        };

        $jumlah = [
            'invoice-kolektif'  => Invoice::where('batch_ids', 'not like', '%DUMMY-BATCH-%')->count(),
            'kwitansi-kolektif' => CollectivePayment::where('status', 'verified')->count(),
            'individu'          => Payment::whereHas('asesmen', fn ($a) => $a->bukanDummy())->count(),
            'honor'             => HonorPayment::count(),
        ];

        return view('bendahara.dokumen.index', [
            'tab' => $tab, 'tabs' => self::TAB, 'rows' => $rows, 'jumlah' => $jumlah,
            'q' => $q, 'bulan' => $bulan, 'tahun' => $tahun,
            'tahunList' => range((int) now()->year, 2024),
        ]);
    }

    private function periode($query, string $kolom, ?int $bulan, ?int $tahun)
    {
        return $query
            ->when($tahun, fn ($w) => $w->whereYear($kolom, $tahun))
            ->when($bulan, fn ($w) => $w->whereMonth($kolom, $bulan));
    }

    private function invoiceKolektif(string $q, ?int $bulan, ?int $tahun)
    {
        $query = Invoice::with(['tuk', 'collectivePayments'])
            ->where('batch_ids', 'not like', '%DUMMY-BATCH-%')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('invoice_number', 'like', "%{$q}%")
                ->orWhere('recipient_name', 'like', "%{$q}%")
                ->orWhere('batch_ids', 'like', "%{$q}%")
                ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%"))));

        return $this->periode($query, 'issued_at', $bulan, $tahun)
            ->orderByDesc('issued_at')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    private function kwitansiKolektif(string $q, ?int $bulan, ?int $tahun)
    {
        $query = CollectivePayment::with(['invoice.tuk'])
            ->where('status', 'verified')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('batch_id', 'like', "%{$q}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$q}%")
                    ->orWhere('recipient_name', 'like', "%{$q}%")
                    ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%")))));

        return $this->periode($query, 'verified_at', $bulan, $tahun)
            ->orderByDesc('verified_at')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    private function individu(string $q, ?int $bulan, ?int $tahun)
    {
        $query = Payment::with(['asesmen.skema', 'asesmen.tuk'])
            ->whereHas('asesmen', fn ($a) => $a->bukanDummy())
            ->when($q !== '', fn ($w) => $w->whereHas('asesmen', fn ($a) => $a
                ->where('full_name', 'like', "%{$q}%")
                ->orWhere('collective_batch_id', 'like', "%{$q}%")
                ->orWhereHas('tuk', fn ($t) => $t->where('name', 'like', "%{$q}%"))));

        return $this->periode($query, 'created_at', $bulan, $tahun)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    private function honor(string $q, ?int $bulan, ?int $tahun)
    {
        $query = HonorPayment::with(['asesor'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('nomor_kwitansi', 'like', "%{$q}%")
                ->orWhereHas('asesor', fn ($s) => $s->where('nama', 'like', "%{$q}%"))));

        return $this->periode($query, 'tanggal_kwitansi', $bulan, $tahun)
            ->orderByDesc('tanggal_kwitansi')->orderByDesc('id')->paginate(25)->withQueryString();
    }
}
