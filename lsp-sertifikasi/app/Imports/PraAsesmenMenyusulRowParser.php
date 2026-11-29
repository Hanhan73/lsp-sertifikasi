<?php

namespace App\Imports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Parse & validasi satu baris Excel impor "pra-asesmen menyusul".
 * Output `data` memakai kunci PraAsesmenLspService::updateBiodata / fillApl01.
 */
class PraAsesmenMenyusulRowParser
{
    /** Urutan header template (baris 1). */
    public const HEADERS = [
        'asesmen_id', 'nama', 'email', 'nik', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin',
        'alamat', 'kode_pos', 'hp', 'pendidikan', 'institusi', 'jabatan',
        'kode_kota', 'kode_provinsi', 'kode_pekerjaan', 'sumber_anggaran',
    ];

    /** Kolom teks biasa: header => kunci data. */
    private const TEXT_COLUMNS = [
        'nama'            => 'full_name',
        'email'           => 'email',
        'tempat_lahir'    => 'birth_place',
        'alamat'          => 'address',
        'kode_pos'        => 'kode_pos',
        'hp'              => 'phone',
        'pendidikan'      => 'education',
        'institusi'       => 'institution',
        'jabatan'         => 'jabatan',
        'kode_kota'       => 'city_code',
        'kode_provinsi'   => 'province_code',
        'kode_pekerjaan'  => 'occupation',
        'sumber_anggaran' => 'budget_source',
    ];

    /**
     * @return array{asesmen_id: ?int, data: array<string, string>, errors: string[]}
     */
    public function parse(array $row, Collection $batchAsesmenIds): array
    {
        $errors = [];
        $data   = [];

        // ── asesmen_id ──
        $rawId = $this->text($row['asesmen_id'] ?? null);
        $id    = ctype_digit($rawId) ? (int) $rawId : null;
        if ($id === null) {
            $errors[] = 'Kolom asesmen_id wajib diisi angka.';
        } elseif (!$batchAsesmenIds->contains($id)) {
            $errors[] = "asesmen_id {$id} bukan peserta batch ini.";
            $id = null;
        }

        // ── kolom teks ──
        foreach (self::TEXT_COLUMNS as $header => $key) {
            $value = $this->text($row[$header] ?? null);
            if ($value !== '') {
                $data[$key] = $key === 'email' ? strtolower($value) : $value;
            }
        }

        // ── NIK ──
        $nik = $this->text($row['nik'] ?? null);
        if ($nik !== '') {
            $digits = preg_replace('/\D/', '', $nik);
            if (strlen($digits) === 16) {
                $data['nik'] = $digits;
            } else {
                $errors[] = "NIK harus 16 digit (terbaca: {$nik}).";
            }
        }

        // ── tanggal lahir ──
        $rawDate = $row['tanggal_lahir'] ?? null;
        if ($rawDate !== null && $this->text($rawDate) !== '') {
            $date = $this->parseDate($rawDate);
            if ($date) {
                $data['birth_date'] = $date;
            } else {
                $errors[] = 'Tanggal lahir tidak valid (gunakan dd/mm/yyyy).';
            }
        }

        // ── jenis kelamin ──
        $gender = strtolower($this->text($row['jenis_kelamin'] ?? null));
        if ($gender !== '') {
            $mapped = match ($gender) {
                'l', 'laki-laki', 'laki laki', 'pria' => 'L',
                'p', 'perempuan', 'wanita'            => 'P',
                default                               => null,
            };
            if ($mapped) {
                $data['gender'] = $mapped;
            } else {
                $errors[] = 'Jenis kelamin harus L atau P.';
            }
        }

        return ['asesmen_id' => $id, 'data' => $data, 'errors' => $errors];
    }

    /** Nilai sel → string tanpa notasi ilmiah, tanpa kutip/spasi pembungkus. */
    private function text($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }
        return trim((string) $value, " \t\n\r\0\x0B'");
    }

    private function parseDate($value): ?string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit(trim($value)))) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $value = trim((string) $value);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $value);
            $errors = \DateTime::getLastErrors();
            if ($date && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}
