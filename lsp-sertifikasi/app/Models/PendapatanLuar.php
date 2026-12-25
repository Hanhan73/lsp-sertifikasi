<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PendapatanLuar extends Model
{
    protected $table = 'pendapatan_luar';

    protected $fillable = [
        'tanggal', 'uraian', 'kategori', 'jumlah',
        'coa_id', 'bukti_path', 'bukti_name', 'catatan', 'created_by',
        'invoice_nomor', 'invoice_tanggal', 'penerima_nama', 'penerima_alamat',
        'invoice_items', 'invoice_catatan', 'kwitansi_keterangan',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'jumlah'  => 'integer',
        'invoice_tanggal' => 'date',
        'invoice_items'   => 'array',
    ];

    public function coa()
    {
        return $this->belongsTo(ChartOfAccount::class, 'coa_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function journalEntry()
    {
        return $this->hasOne(JournalEntry::class, 'ref_id')
            ->where('ref_type', self::class);
    }

    // ── Invoice & kwitansi ────────────────────────────────────────────────

    public function punyaFileBukti(): bool
    {
        return filled($this->bukti_path);
    }

    public function punyaInvoice(): bool
    {
        return filled($this->invoice_nomor) && ! empty($this->invoice_items);
    }

    /** Saran nomor, format sama dengan invoice kolektif; tetap bisa diubah bendahara. */
    public function saranNomorInvoice(): string
    {
        $romawi = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        $tgl    = $this->tanggal ?? now();

        return 'PL-' . str_pad((string) $this->id, 3, '0', STR_PAD_LEFT)
            . '/LSP-KAP/KU.00.01/' . $romawi[(int) $tgl->format('n')] . '/' . $tgl->format('Y');
    }

    /**
     * Invoice tak tersimpan berisi data pendapatan ini, supaya PDF memakai
     * template invoice & kwitansi kolektif yang sama persis.
     */
    public function sebagaiInvoice(): Invoice
    {
        return (new Invoice())->forceFill([
            'invoice_number'    => $this->invoice_nomor,
            'recipient_name'    => $this->penerima_nama,
            'recipient_address' => $this->penerima_alamat,
            'items'             => collect($this->invoice_items)->map(fn ($i) => [
                'skema_name'   => $i['uraian'],
                'jumlah'       => (int) $i['jumlah'],
                'harga_satuan' => (int) $i['harga_satuan'],
                'subtotal'     => (int) $i['jumlah'] * (int) $i['harga_satuan'],
            ])->values()->all(),
            'total_amount'      => $this->jumlah,
            'issued_at'         => $this->invoice_tanggal ?? $this->tanggal,
            'notes'             => $this->invoice_catatan,
            'notes_kwitansi'    => $this->kwitansi_keterangan,
        ]);
    }
}
