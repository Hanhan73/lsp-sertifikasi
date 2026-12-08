<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\SurveilansResponse;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Formulir Surveilans Pemegang Sertifikat Kompetensi.
 * Aturan kapan boleh diisi ada di Asesmen::statusSurveilans(); service ini
 * mengurus definisi pertanyaan (config/surveilans.php), prefill, validasi & simpan.
 */
class SurveilansService
{
    /** @return array<int, array> semua pertanyaan (datar) */
    public function questions(): array
    {
        return collect(config('surveilans.sections'))
            ->flatMap(fn($s) => $s['questions'])
            ->values()
            ->all();
    }

    public function question(string $key): ?array
    {
        return collect($this->questions())->firstWhere('key', $key);
    }

    /** Nilai identitas dari data sistem (null bila belum ada). */
    public function prefill(Asesmen $asesmen): array
    {
        $asesmen->loadMissing(['skema', 'schedule', 'certificate', 'aplsatu', 'user']);

        $tahun = $asesmen->certificate?->issued_date?->year
            ?? $asesmen->distributed_at?->year;

        return [
            'nama'             => $asesmen->full_name ?: $asesmen->user?->name,
            'no_sertifikat'    => $asesmen->physical_certificate_number ?: $asesmen->certificate?->certificate_number,
            'skema'            => $asesmen->skema?->name,
            'tanggal_ujikom'   => $asesmen->schedule?->assessment_date?->format('Y-m-d'),
            'tahun_sertifikat' => $tahun ? (string) $tahun : null,
            'instansi'         => $asesmen->institution ?: $asesmen->aplsatu?->nama_institusi,
            'jabatan'          => $asesmen->aplsatu?->jabatan,
            'kontak'           => $asesmen->phone ?: ($asesmen->email ?: $asesmen->user?->email),
        ];
    }

    /** Key identitas yang dikunci (read-only) karena datanya sudah ada di sistem. */
    public function readonlyKeys(Asesmen $asesmen): array
    {
        $prefill = $this->prefill($asesmen);

        return collect($this->questions())
            ->filter(fn($q) => ($q['readonly'] ?? false) && filled($prefill[$q['key']] ?? null))
            ->pluck('key')
            ->all();
    }

    /** Nilai awal form: jawaban tersimpan, lalu prefill sistem. */
    public function initialValues(Asesmen $asesmen): array
    {
        $saved   = $asesmen->surveilans?->jawaban ?? [];
        $prefill = $this->prefill($asesmen);
        $values  = array_merge(array_filter($prefill, fn($v) => filled($v)), $saved);

        foreach ($this->readonlyKeys($asesmen) as $key) {
            $values[$key] = $prefill[$key];
        }

        return $values;
    }

    public function rules(): array
    {
        $rules = [];

        foreach ($this->questions() as $q) {
            $key      = $q['key'];
            $required = ($q['required'] ?? false) ? 'required' : 'nullable';

            switch ($q['type']) {
                case 'text':
                    $rules[$key] = [$required, 'string', 'max:255'];
                    break;
                case 'date':
                    $rules[$key] = [$required, 'date'];
                    break;
                case 'radio':
                    $rules[$key] = [$required, Rule::in($q['options'])];
                    break;
                case 'checkbox':
                    $rules[$key]        = [$required, 'array', ($q['required'] ?? false) ? 'min:1' : 'min:0'];
                    $rules[$key . '.*'] = [Rule::in($q['options'])];
                    break;
                case 'textarea':
                    if (isset($q['required_if'])) {
                        [$field, $value] = $q['required_if'];
                        $rules[$key] = ["required_if:{$field},{$value}", 'nullable', 'string', 'max:3000'];
                    } else {
                        $rules[$key] = [$required, 'string', 'max:3000'];
                    }
                    break;
                case 'likert':
                    $n = count($q['statements']);
                    $rules[$key]        = [$required, 'array', "size:{$n}"];
                    $rules[$key . '.*'] = ['required', 'integer', 'between:1,5'];
                    break;
                case 'agree':
                    $rules[$key] = ['accepted'];
                    break;
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'required'    => 'Pertanyaan ini wajib dijawab.',
            'required_if' => 'Jelaskan kendala yang Anda alami.',
            'accepted'    => 'Anda harus menyetujui pernyataan responden.',
            'in'          => 'Pilihan tidak valid.',
            'size'        => 'Semua pernyataan wajib dinilai.',
            'min'         => 'Pilih minimal satu.',
            'between'     => 'Nilai harus 1 sampai 5.',
        ];
        // Pesan khusus Likert harus spesifik per key — "*.required" ikut cocok ke semua field.
        foreach ($this->questions() as $q) {
            if ($q['type'] === 'likert') {
                $messages[$q['key'] . '.required']   = 'Semua pernyataan wajib dinilai.';
                $messages[$q['key'] . '.*.required'] = 'Semua pernyataan wajib dinilai.';
            }
        }

        return $messages;
    }

    /**
     * Validasi lengkap & simpan semua jawaban sekaligus (atomik).
     * Field identitas yang read-only selalu diambil dari data sistem.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function save(Asesmen $asesmen, array $input, ?User $asesi = null): SurveilansResponse
    {
        $prefill = $this->prefill($asesmen);
        foreach ($this->readonlyKeys($asesmen) as $key) {
            $input[$key] = $prefill[$key];
        }

        // Likert dikirim sebagai [index => nilai]; rapikan urutannya.
        foreach ($this->questions() as $q) {
            if ($q['type'] === 'likert' && is_array($input[$q['key']] ?? null)) {
                ksort($input[$q['key']]);
                $input[$q['key']] = array_values($input[$q['key']]);
            }
        }

        $data = Validator::make($input, $this->rules(), $this->messages())->validate();

        $jawaban = [];
        foreach ($this->questions() as $q) {
            $value = $data[$q['key']] ?? null;
            $jawaban[$q['key']] = match ($q['type']) {
                'likert'   => array_map('intval', $value ?? []),
                'checkbox' => array_values($value ?? []),
                'agree'    => true,
                default    => is_string($value) ? trim($value) : $value,
            };
        }
        if (($jawaban['ada_kendala'] ?? null) !== 'Ya') {
            $jawaban['kendala'] = null;
        }

        $existing = $asesmen->surveilans()->first();

        return SurveilansResponse::updateOrCreate(
            ['asesmen_id' => $asesmen->id],
            array_merge($this->summary($jawaban), [
                'asesi_id'     => $asesi?->id ?? $asesmen->user_id,
                'jawaban'      => $jawaban,
                'submitted_at' => $existing?->submitted_at ?? now(),
                // Jawaban berubah → verifikasi & TTD petugas sebelumnya tidak berlaku lagi
                'ttd_petugas'     => null,
                'diverifikasi_at' => null,
            ])
        );
    }

    /**
     * Admin memverifikasi jawaban & membubuhkan tanda tangan petugas surveilans.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function verifikasi(SurveilansResponse $response, array $input, User $admin): SurveilansResponse
    {
        $data = Validator::make($input, [
            'petugas_surveilans' => ['required', 'string', 'max:255'],
            'signature'          => ['required', 'string', 'regex:/^(data:image\/(png|jpe?g);base64,)?[A-Za-z0-9+\/=]+$/'],
        ], [
            'petugas_surveilans.required' => 'Nama petugas surveilans wajib diisi.',
            'signature.required'          => 'Tanda tangan petugas wajib diisi.',
            'signature.regex'             => 'Format tanda tangan tidak valid.',
        ])->validate();

        $response->update([
            'petugas_surveilans' => trim($data['petugas_surveilans']),
            'petugas_id'         => $admin->id,
            'ttd_petugas'        => preg_replace('/^data:image\/[a-z]+;base64,/', '', $data['signature']),
            'diverifikasi_at'    => now(),
        ]);

        return $response;
    }

    /** Kolom ringkas untuk rekap. */
    public function summary(array $jawaban): array
    {
        $avg = fn($vals) => !empty($vals) ? round(array_sum($vals) / count($vals), 2) : null;

        return [
            'status_pekerjaan'         => $jawaban['status_pekerjaan'] ?? null,
            'kesesuaian_pekerjaan'     => $jawaban['kesesuaian_pekerjaan'] ?? null,
            'relevansi'                => $jawaban['relevansi'] ?? null,
            'ada_kendala'              => isset($jawaban['ada_kendala']) ? $jawaban['ada_kendala'] === 'Ya' : null,
            'butuh_pelatihan_lanjutan' => $jawaban['butuh_pelatihan_lanjutan'] ?? null,
            'rata_penerapan'           => $avg($jawaban['penerapan'] ?? []),
            'rata_manfaat'             => $avg($jawaban['manfaat'] ?? []),
        ];
    }

    /**
     * Progress surveilans untuk daftar peserta — penyebut hanya asesi Kompeten.
     * Relasi `surveilans` & `beritaAcaraAsesi` sebaiknya sudah di-eager-load.
     *
     * @return array{done:int,total:int}
     */
    public function progress(Collection $asesmens): array
    {
        $kompeten = $asesmens->filter(fn(Asesmen $a) => $a->isKompetenUntukSurveilans());

        return [
            'done'  => $kompeten->filter(fn(Asesmen $a) => $a->surveilans?->isSubmitted())->count(),
            'total' => $kompeten->count(),
        ];
    }

    /** PDF formulir (format mengikuti docx) — dipakai asesi & admin. */
    public function pdfResponse(Asesmen $asesmen, bool $preview = false)
    {
        $asesmen->loadMissing(['surveilans.petugas', 'user', 'skema']);
        $surveilans = $asesmen->surveilans;

        $pdf = Pdf::loadView('pdf.surveilans', [
            'asesmen'    => $asesmen,
            'surveilans' => $surveilans,
            'jawaban'    => $surveilans->jawaban ?? [],
            'cfg'        => config('surveilans'),
            'kopSrc'     => $this->kopSrc(),
            'ttdSrc'     => $asesmen->user?->signature_image,
        ])->setPaper('A4', 'portrait')
          ->setOption('isFontSubsettingEnabled', true); // DejaVu utuh ±1 MB → cukup glyph terpakai

        $filename = 'Surveilans_' . preg_replace('/[^A-Za-z0-9]+/', '_', $asesmen->full_name ?? 'asesi') . '.pdf';

        return $preview ? $pdf->stream($filename) : $pdf->download($filename);
    }

    public function kopSrc(): ?string
    {
        $path = public_path(config('surveilans.kop'));
        if (!is_file($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64," . base64_encode(file_get_contents($path));
    }
}
