<?php

namespace App\Services;

/** Hasil cek sebuah koreksi: apa yang akan berubah, atau kenapa ditolak. */
final class KoreksiPratinjau
{
    /** @param string[] $dampak  @param string[] $tolak  @param string[] $peringatan */
    public function __construct(
        public array $dampak = [],
        public array $tolak = [],
        public array $peringatan = [],
    ) {}

    public function boleh(): bool
    {
        return $this->tolak === [];
    }

    public function toArray(): array
    {
        return ['boleh' => $this->boleh(), 'dampak' => $this->dampak, 'tolak' => $this->tolak, 'peringatan' => $this->peringatan];
    }
}
