<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Rekap Surveillance Asesi untuk Manajer Mutu (hanya membaca).
 *
 * Halaman, kartu, ringkasan, tabel, export, dan dashboard memakai satu sumber ini,
 * jadi filter yang sama selalu menghasilkan angka yang sama.
 * Aturan "asesi kompeten" = Asesmen::isKompetenUntukSurveilans() (sama dengan
 * SurveilansService::progress()); tidak ada aturan tandingan di sini.
 */
class RekapSurveilansService
{
    public const PENGISIAN   = ['semua' => 'Semua', 'belum' => 'Belum Mengisi', 'sudah' => 'Sudah Mengisi'];
    public const VERIFIKASI  = ['semua' => 'Semua', 'terverifikasi' => 'Terverifikasi', 'belum' => 'Belum Terverifikasi'];

    /** Pertanyaan pilihan yang diringkas (key dari config/surveilans.php). */
    public const RINGKASAN_KEYS = ['status_pekerjaan', 'kesesuaian_pekerjaan', 'relevansi', 'ada_kendala', 'butuh_pelatihan_lanjutan'];

    public function __construct(private SurveilansService $service) {}

    /** Filter dari query string, dinormalisasi (nilai tak dikenal → default). */
    public function filterDari(Request $request): array
    {
        $int = fn($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;

        $tahun = $request->query('tahun');
        $pengisian  = $request->query('pengisian');
        $verifikasi = $request->query('verifikasi');

        return [
            'skema_id'   => $int($request->query('skema_id')),
            'tuk_id'     => $int($request->query('tuk_id')),
            'tahun'      => is_string($tahun) && preg_match('/^\d{4}$/', $tahun) ? (int) $tahun : null,
            'pengisian'  => array_key_exists((string) $pengisian, self::PENGISIAN) ? $pengisian : 'semua',
            'verifikasi' => array_key_exists((string) $verifikasi, self::VERIFIKASI) ? $verifikasi : 'semua',
        ];
    }

    /**
     * Asesi kompeten (bukan dummy) yang lolos filter.
     * @return Collection<int, Asesmen>
     */
    public function asesmens(array $filter): Collection
    {
        $asesmens = Asesmen::query()
            ->bukanDummy()
            ->with(['surveilans', 'beritaAcaraAsesi', 'skema', 'schedule', 'tuk', 'assignedTuk', 'user'])
            // Penyaring kasar di SQL: result BK pasti bukan kompeten. Keputusan akhir tetap di model.
            ->where(fn($q) => $q->whereNull('result')->orWhere('result', '!=', 'belum_kompeten'))
            ->when($filter['skema_id'] ?? null, fn($q, $id) => $q->where('skema_id', $id))
            ->when($filter['tuk_id'] ?? null, fn($q, $id) => $q->where(fn($w) => $w->where('assigned_tuk_id', $id)
                ->orWhere(fn($w2) => $w2->whereNull('assigned_tuk_id')->where('tuk_id', $id))))
            ->when($filter['tahun'] ?? null, fn($q, $tahun) => $q->whereHas('schedule', fn($s) => $s->whereYear('assessment_date', $tahun)))
            ->orderBy('full_name')
            ->orderBy('id')
            ->get()
            ->filter(fn(Asesmen $a) => $a->isKompetenUntukSurveilans());

        $asesmens = match ($filter['pengisian'] ?? 'semua') {
            'sudah' => $asesmens->filter(fn(Asesmen $a) => $this->sudahMengisi($a)),
            'belum' => $asesmens->reject(fn(Asesmen $a) => $this->sudahMengisi($a)),
            default => $asesmens,
        };

        // Status verifikasi hanya bermakna untuk yang sudah mengisi.
        $asesmens = match ($filter['verifikasi'] ?? 'semua') {
            'terverifikasi' => $asesmens->filter(fn(Asesmen $a) => $this->sudahMengisi($a) && $a->surveilans->isVerified()),
            'belum'         => $asesmens->filter(fn(Asesmen $a) => $this->sudahMengisi($a) && !$a->surveilans->isVerified()),
            default         => $asesmens,
        };

        return $asesmens->values();
    }

    public function sudahMengisi(Asesmen $a): bool
    {
        return (bool) $a->surveilans?->isSubmitted();
    }

    /** TUK asesi: assigned_tuk_id, kalau kosong tuk_id. */
    public function tukAsesi(Asesmen $a): ?\App\Models\Tuk
    {
        return $a->assigned_tuk_id ? $a->assignedTuk : $a->tuk;
    }

    /** Angka kartu, ringkasan jawaban, dan rekap per skema. Aman bila kosong (tanpa bagi nol). */
    public function ringkasan(Collection $asesmens): array
    {
        $sudah = $asesmens->filter(fn(Asesmen $a) => $this->sudahMengisi($a));
        $total = $asesmens->count();

        return [
            'total'           => $total,
            'sudah'           => $sudah->count(),
            'belum'           => $total - $sudah->count(),
            'persen_sudah'    => $this->persen($sudah->count(), $total),
            'terverifikasi'   => $sudah->filter(fn(Asesmen $a) => $a->surveilans->isVerified())->count(),
            'rata_penerapan'  => $this->rata($sudah, 'rata_penerapan'),
            'rata_manfaat'    => $this->rata($sudah, 'rata_manfaat'),
            'jawaban'         => $this->distribusi($sudah),
            'per_skema'       => $this->perSkema($asesmens),
        ];
    }

    /** Untuk dashboard: progres seluruh asesi kompeten tanpa filter. */
    public function progresSemua(): array
    {
        $r = $this->ringkasan($this->asesmens($this->filterKosong()));

        return ['total' => $r['total'], 'sudah' => $r['sudah'], 'persen' => $r['persen_sudah'], 'terverifikasi' => $r['terverifikasi']];
    }

    public function filterKosong(): array
    {
        return ['skema_id' => null, 'tuk_id' => null, 'tahun' => null, 'pengisian' => 'semua', 'verifikasi' => 'semua'];
    }

    /** Tahun uji kompetensi yang tersedia (dari tanggal jadwal). */
    public function daftarTahun(): array
    {
        return Schedule::whereNotNull('assessment_date')
            ->pluck('assessment_date')
            ->map(fn($d) => (int) $d->format('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * Jumlah & persen tiap pilihan, urutan & label dari config/surveilans.php.
     * Penyebut = yang sudah mengisi.
     */
    private function distribusi(Collection $sudah): array
    {
        $hasil = [];
        $n     = $sudah->count();

        foreach (self::RINGKASAN_KEYS as $key) {
            $q = $this->service->question($key);
            if (!$q) {
                continue;
            }

            $hitung = array_fill_keys($q['options'] ?? [], 0);
            $lain   = 0;
            foreach ($sudah as $a) {
                $v = $a->surveilans->jawab($key);
                if ($v === null || $v === '') {
                    continue;
                }
                array_key_exists($v, $hitung) ? $hitung[$v]++ : $lain++;
            }

            $opsi = [];
            foreach ($hitung as $label => $jumlah) {
                $opsi[] = ['label' => $label, 'jumlah' => $jumlah, 'persen' => $this->persen($jumlah, $n)];
            }
            if ($lain > 0) {
                $opsi[] = ['label' => 'Jawaban lain', 'jumlah' => $lain, 'persen' => $this->persen($lain, $n)];
            }

            $hasil[] = [
                'key'   => $key,
                'no'    => $q['no'] ?? null,
                'label' => $q['label'],
                'opsi'  => $opsi,
            ];
        }

        return $hasil;
    }

    private function perSkema(Collection $asesmens): array
    {
        return $asesmens
            ->groupBy('skema_id')
            ->map(function (Collection $grup) {
                $sudah = $grup->filter(fn(Asesmen $a) => $this->sudahMengisi($a));

                return [
                    'skema'          => $grup->first()->skema?->name ?? '(Tanpa skema)',
                    'total'          => $grup->count(),
                    'sudah'          => $sudah->count(),
                    'persen'         => $this->persen($sudah->count(), $grup->count()),
                    'rata_penerapan' => $this->rata($sudah, 'rata_penerapan'),
                    'rata_manfaat'   => $this->rata($sudah, 'rata_manfaat'),
                ];
            })
            ->sortBy('skema', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /** Rata-rata kolom ringkasan (skala 5), null bila tidak ada nilai. */
    private function rata(Collection $sudah, string $kolom): ?float
    {
        $nilai = $sudah->map(fn(Asesmen $a) => $a->surveilans->{$kolom})->filter(fn($v) => $v !== null);

        return $nilai->isEmpty() ? null : round($nilai->avg(), 2);
    }

    private function persen(int $bagian, int $total): ?float
    {
        return $total > 0 ? round($bagian / $total * 100, 1) : null;
    }
}
