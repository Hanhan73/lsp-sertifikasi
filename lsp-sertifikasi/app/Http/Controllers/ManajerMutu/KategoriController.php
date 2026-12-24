<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\KategoriDokumenMutu;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/** Master kategori untuk Direktori > Dokumen. */
class KategoriController extends Controller
{
    public function index()
    {
        return view('manajer-mutu.kategori.index', [
            'kategoris' => KategoriDokumenMutu::withCount('dokumens')->orderBy('nama')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $nama = $this->validasi($request);

        KategoriDokumenMutu::create(['nama' => $nama]);

        return redirect()->route('manajer-mutu.kategori.index')
            ->with('success', "Kategori \"{$nama}\" berhasil ditambahkan.");
    }

    public function update(Request $request, KategoriDokumenMutu $kategori)
    {
        $lama = $kategori->nama;
        $nama = $this->validasi($request, $kategori);

        $kategori->update(['nama' => $nama]);

        return redirect()->route('manajer-mutu.kategori.index')
            ->with('success', "Kategori \"{$lama}\" diubah menjadi \"{$nama}\".");
    }

    public function destroy(KategoriDokumenMutu $kategori)
    {
        $dipakai = $kategori->dokumens()->count();
        if ($dipakai > 0) {
            return redirect()->route('manajer-mutu.kategori.index')
                ->with('error', "Kategori \"{$kategori->nama}\" tidak bisa dihapus karena masih dipakai {$dipakai} dokumen. Pindahkan dokumen tersebut ke kategori lain terlebih dahulu.");
        }

        try {
            $kategori->delete();
        } catch (QueryException) {
            // Pengaman bila ada dokumen baru yang memakai kategori ini di antara cek & hapus (FK restrict).
            return redirect()->route('manajer-mutu.kategori.index')
                ->with('error', "Kategori \"{$kategori->nama}\" tidak bisa dihapus karena masih dipakai dokumen.");
        }

        return redirect()->route('manajer-mutu.kategori.index')
            ->with('success', "Kategori \"{$kategori->nama}\" berhasil dihapus.");
    }

    /** Nama di-trim (spasi ganda dirapikan) dan tidak boleh kembar walau beda huruf besar/kecil. */
    private function validasi(Request $request, ?KategoriDokumenMutu $kategori = null): string
    {
        $nama = $request->input('nama');
        $request->merge(['nama' => is_string($nama) ? trim(preg_replace('/\s+/u', ' ', $nama)) : $nama]);

        $validator = validator($request->all(), [
            'nama' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($kategori) {
                    $kembar = KategoriDokumenMutu::whereRaw('LOWER(nama) = ?', [mb_strtolower((string) $value)])
                        ->when($kategori, fn($q) => $q->whereKeyNot($kategori->id))
                        ->value('nama');
                    if ($kembar !== null) {
                        $fail("Kategori \"{$kembar}\" sudah ada.");
                    }
                },
            ],
        ], [
            'nama.required' => 'Nama kategori wajib diisi.',
            'nama.max'      => 'Nama kategori maksimal 100 karakter.',
        ]);

        if ($validator->fails()) {
            $request->session()->flash('modal_kategori', $kategori ? 'edit' : 'tambah');
            $request->session()->flash('modal_kategori_id', $kategori?->id);
        }

        return $validator->validate()['nama'];
    }
}
