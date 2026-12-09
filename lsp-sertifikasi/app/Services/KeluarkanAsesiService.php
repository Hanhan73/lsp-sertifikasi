<?php

namespace App\Services;

use App\Models\Asesmen;
use Illuminate\Support\Facades\DB;

/**
 * Keluarkan satu asesi dari jadwalnya → kembali ke antrian penjadwalan.
 * Dipakai tombol "Keluarkan" di detail jadwal admin dan halaman Koreksi Data super admin.
 */
class KeluarkanAsesiService
{
    /** Pesan penolakan, atau null bila asesi boleh dikeluarkan. */
    public function alasanTolak(Asesmen $asesmen): ?string
    {
        if (!$asesmen->schedule_id) {
            return 'Asesi tidak sedang berada di jadwal mana pun.';
        }

        if (in_array($asesmen->status, ['assessed', 'certified', 'certificate_distributed']) || filled($asesmen->result)) {
            return 'Asesi sudah memiliki hasil asesmen, tidak dapat dikeluarkan dari jadwal.';
        }

        $ba = $asesmen->schedule?->beritaAcara;
        if ($ba && $ba->isSigned()) {
            return 'Berita acara jadwal ini sudah ditandatangani. Tidak dapat mengeluarkan asesi.';
        }

        return null;
    }

    /**
     * Jalankan tanpa cek ulang (pemanggil wajib memanggil alasanTolak dulu).
     *
     * @return array{status_lama: string, status_baru: string, soal_teori: int, link_obs: int}
     */
    public function keluarkan(Asesmen $asesmen, bool $resetFrak01 = false, bool $resetApl02 = false): array
    {
        $statusLama = $asesmen->status;
        $statusBaru = $asesmen->shouldSkipPayment() ? 'verified' : 'paid'; // sama dengan logika TUK deleteSchedule
        $ba         = $asesmen->schedule?->beritaAcara;

        return DB::transaction(function () use ($asesmen, $resetFrak01, $resetApl02, $statusLama, $statusBaru, $ba) {
            $hapusTeori = $asesmen->soalTeoriAsesi()->delete();
            $hapusObs   = $asesmen->jawabanObservasi()->delete();

            if ($ba) {
                $ba->asesis()->where('asesmen_id', $asesmen->id)->delete();
            }

            if ($resetFrak01 && $asesmen->frak01 && $asesmen->frak01->ttd_asesor) {
                $asesmen->frak01->update([
                    'status'             => 'submitted',
                    'ttd_asesor'         => null,
                    'nama_ttd_asesor'    => null,
                    'tanggal_ttd_asesor' => null,
                ]);
            }

            if ($resetApl02 && $asesmen->apldua
                && in_array($asesmen->apldua->status, ['verified', 'approved'])) {
                $asesmen->apldua->update([
                    'status'             => 'submitted',
                    'rekomendasi_asesor' => null,
                    'catatan_asesor'     => null,
                    'ttd_asesor'         => null,
                    'nama_ttd_asesor'    => null,
                    'tanggal_ttd_asesor' => null,
                    'verified_by'        => null,
                    'verified_at'        => null,
                ]);
            }

            $asesmen->update([
                'schedule_id'            => null,
                'status'                 => $statusBaru,
                'hadir'                  => true,
                'assessed_by'            => null,
                'assessed_at'            => null,
                'observasi_reopen_until' => null,
                'observasi_reopen_by'    => null,
            ]);

            return [
                'status_lama' => $statusLama,
                'status_baru' => $statusBaru,
                'soal_teori'  => $hapusTeori,
                'link_obs'    => $hapusObs,
            ];
        });
    }
}
