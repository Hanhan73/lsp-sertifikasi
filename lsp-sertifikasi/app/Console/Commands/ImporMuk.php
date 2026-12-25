<?php

namespace App\Console\Commands;

use App\Models\DokumenManajerMutu;
use App\Models\MukTahun;
use App\Services\ImporMukService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Impor MUK dari ZIP atau folder ke satu tahun MUK. Susunan folder: lihat ImporMukService.
 * Untuk ZIP besar yang tidak bisa diunggah lewat tombol Impor ZIP di halaman MUK.
 *
 *   php artisan smm:impor-muk "storage/app/impor/MUK Skema 2026.zip" --tahun=2026 --coba
 *   php artisan smm:impor-muk "storage/app/impor/MUK Skema 2026.zip" --tahun=2026
 *
 * Tahun dibuat (status Berlaku) kalau belum ada. Aman diulang; tidak ada data yang dihapus.
 */
class ImporMuk extends Command
{
    protected $signature = 'smm:impor-muk
                            {sumber : File ZIP atau folder (relatif ke folder aplikasi atau path lengkap)}
                            {--tahun= : Tahun MUK, mis. 2026}
                            {--coba : Hanya menampilkan apa yang akan diimpor}';

    protected $description = 'Impor banyak file MUK sekaligus (per tahun, skema, folder)';

    public function handle(ImporMukService $service): int
    {
        $tahun = (int) $this->option('tahun');
        if ($tahun < 2000 || $tahun > 2100) {
            $this->error('Isi --tahun dengan tahun MUK, mis. --tahun=2026');
            return self::FAILURE;
        }

        $sumber = collect([$this->argument('sumber'), base_path($this->argument('sumber'))])->first(fn ($p) => file_exists($p));
        if (! $sumber) {
            $this->error('ZIP / folder tidak ditemukan: ' . $this->argument('sumber'));
            return self::FAILURE;
        }

        $coba = (bool) $this->option('coba');
        $zip  = null;
        if (is_dir($sumber)) {
            $berkas = $service->dariFolder($sumber);
        } else {
            $zip = new ZipArchive();
            if ($zip->open($sumber, ZipArchive::RDONLY) !== true) {
                $this->error('File bukan ZIP yang valid: ' . $sumber);
                return self::FAILURE;
            }
            $berkas = $service->dariZip($zip);
        }

        $tahunModel = MukTahun::where('tahun', $tahun)->first()
            ?? ($coba ? new MukTahun(['tahun' => $tahun]) : MukTahun::create(['tahun' => $tahun, 'status' => DokumenManajerMutu::STATUS_BERLAKU]));

        $hasil = $service->impor($tahunModel, $berkas, $coba);
        $zip?->close();

        $label = ['baru' => $coba ? 'akan diimpor' : 'diimpor', 'ada' => 'sudah ada', 'lewat' => 'dilewati'];
        $this->table(['Status', 'Skema', 'Folder', 'File', 'Keterangan'], array_map(fn ($b) => [
            $label[$b['status']], Str::limit((string) $b['skema'], 35), Str::limit((string) $b['folder'], 30), Str::limit($b['nama'], 60), $b['ket'] ?? '',
        ], $hasil['baris']));

        $this->info(sprintf(
            '%sTahun %d: %d file baru, %d sudah ada, %d dilewati. Skema baru: %d, folder baru: %d.',
            $coba ? '[COBA, tidak ada yang disimpan] ' : '',
            $tahun, $hasil['baru'], $hasil['ada'], $hasil['lewat'], $hasil['skema'], $hasil['folder'],
        ));

        return self::SUCCESS;
    }
}
