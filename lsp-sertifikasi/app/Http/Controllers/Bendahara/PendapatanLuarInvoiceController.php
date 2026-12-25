<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\PendapatanLuar;
use App\Models\Skema;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Invoice & kwitansi untuk pendapatan luar asesmen. Datanya diisi bebas oleh bendahara
 * (penerima, rincian asesi), lalu PDF-nya dibuat dengan template invoice/kwitansi kolektif.
 * Tidak menyentuh jurnal: jurnal pendapatan sudah dibuat saat pendapatan dicatat.
 */
class PendapatanLuarInvoiceController extends Controller
{
    public function edit(PendapatanLuar $pendapatanLuar)
    {
        $p = $pendapatanLuar;

        $items = old('items', $p->invoice_items ?: [[
            'uraian' => $p->uraian, 'jumlah' => 1, 'harga_satuan' => $p->jumlah,
        ]]);

        $skemas = Skema::orderBy('name')->get(['id', 'name', 'fee']);

        return view('bendahara.pendapatan-luar.invoice', [
            'p'      => $p,
            'items'  => array_values($items),
            'skemas' => $skemas,
            'nomor'  => old('invoice_nomor', $p->invoice_nomor ?: $p->saranNomorInvoice()),
        ]);
    }

    public function update(Request $request, PendapatanLuar $pendapatanLuar)
    {
        $p = $pendapatanLuar;

        // Hapus baris kosong sebelum validasi, ubah "1.500.000" jadi angka.
        $items = collect($request->input('items', []))
            ->map(fn ($i) => [
                'uraian'       => trim((string) ($i['uraian'] ?? '')),
                'jumlah'       => preg_replace('/\D/', '', (string) ($i['jumlah'] ?? '')),
                'harga_satuan' => preg_replace('/\D/', '', (string) ($i['harga_satuan'] ?? '')),
            ])
            ->reject(fn ($i) => $i['uraian'] === '' && $i['jumlah'] === '' && $i['harga_satuan'] === '')
            ->values()->all();
        $request->merge(['items' => $items]);

        $data = $request->validate([
            'invoice_nomor'        => ['required', 'string', 'max:100',
                Rule::unique('pendapatan_luar', 'invoice_nomor')->ignore($p->id),
                Rule::unique('invoices', 'invoice_number')],
            'invoice_tanggal'      => 'required|date',
            'penerima_nama'        => 'required|string|max:255',
            'penerima_alamat'      => 'nullable|string|max:1000',
            'items'                => 'required|array|min:1|max:30',
            'items.*.uraian'       => 'required|string|max:255',
            'items.*.jumlah'       => 'required|integer|min:1|max:100000',
            'items.*.harga_satuan' => 'required|integer|min:0',
            'invoice_catatan'      => 'nullable|string|max:1000',
            'kwitansi_keterangan'  => 'nullable|string|max:500',
        ], [
            'invoice_nomor.unique'          => 'Nomor invoice ini sudah dipakai. Gunakan nomor lain.',
            'penerima_nama.required'        => 'Nama penerima invoice wajib diisi.',
            'items.required'                => 'Isi minimal satu baris rincian.',
            'items.*.uraian.required'       => 'Uraian / skema di setiap baris wajib diisi.',
            'items.*.jumlah.required'       => 'Jumlah asesi di setiap baris wajib diisi.',
            'items.*.jumlah.min'            => 'Jumlah asesi minimal 1.',
            'items.*.harga_satuan.required' => 'Harga satuan di setiap baris wajib diisi.',
        ]);

        // Total rincian harus sama dengan pendapatan yang sudah dijurnal.
        $total = collect($data['items'])->sum(fn ($i) => (int) $i['jumlah'] * (int) $i['harga_satuan']);
        if ($total !== (int) $p->jumlah) {
            return back()->withInput()->withErrors(['items' => sprintf(
                'Total rincian Rp %s tidak sama dengan jumlah pendapatan Rp %s. Sesuaikan jumlah asesi atau harga satuannya.',
                number_format($total, 0, ',', '.'), number_format($p->jumlah, 0, ',', '.'),
            )]);
        }

        $p->update([
            'invoice_nomor'       => trim($data['invoice_nomor']),
            'invoice_tanggal'     => $data['invoice_tanggal'],
            'penerima_nama'       => $data['penerima_nama'],
            'penerima_alamat'     => $data['penerima_alamat'] ?? null,
            'invoice_items'       => array_map(fn ($i) => [
                'uraian'       => $i['uraian'],
                'jumlah'       => (int) $i['jumlah'],
                'harga_satuan' => (int) $i['harga_satuan'],
            ], $data['items']),
            'invoice_catatan'     => $data['invoice_catatan'] ?? null,
            'kwitansi_keterangan' => $data['kwitansi_keterangan'] ?? null,
        ]);

        AuditLogger::log('pendapatan_luar.invoice', $p, "Data invoice pendapatan luar {$p->invoice_nomor} disimpan", [
            'total' => $total, 'baris' => count($data['items']),
        ]);

        return redirect()->route('bendahara.pendapatan-luar.invoice.edit', $p)
            ->with('success', 'Data invoice & kwitansi disimpan. Silakan unduh PDF-nya.');
    }

    public function invoicePdf(Request $request, PendapatanLuar $pendapatanLuar)
    {
        abort_unless($pendapatanLuar->punyaInvoice(), 404, 'Data invoice belum diisi.');

        $invoice = $pendapatanLuar->sebagaiInvoice();
        $pdf     = Pdf::loadView('pdf.invoice-kolektif', compact('invoice'))->setPaper('A4');
        $nama    = 'Invoice_' . str_replace('/', '-', $invoice->invoice_number) . '.pdf';

        return $request->boolean('preview') ? $pdf->stream($nama) : $pdf->download($nama);
    }

    public function kwitansiPdf(Request $request, PendapatanLuar $pendapatanLuar)
    {
        abort_unless($pendapatanLuar->punyaInvoice(), 404, 'Data invoice belum diisi.');

        $versi             = $request->query('versi') === 'berisi' ? 'berisi' : 'kosong';
        $invoice           = $pendapatanLuar->sebagaiInvoice();
        $collectivePayment = null;
        $tanggalKwitansi   = $pendapatanLuar->tanggal;
        $buktiPath         = $request->boolean('lampiran') ? ($pendapatanLuar->bukti_path ?: null) : null;

        $pdf  = Pdf::loadView('pdf.kwitansi-kolektif', compact('invoice', 'collectivePayment', 'versi', 'tanggalKwitansi', 'buktiPath'))
            ->setPaper('A4');
        $nama = 'Kwitansi_' . str_replace('/', '-', $invoice->invoice_number) . '_' . $versi . '.pdf';

        return $request->boolean('preview') ? $pdf->stream($nama) : $pdf->download($nama);
    }
}
