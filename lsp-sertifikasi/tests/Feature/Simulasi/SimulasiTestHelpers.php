<?php

namespace Tests\Feature\Simulasi;

use App\Models\Asesor;
use App\Models\Tuk;
use App\Models\User;
use Tests\Concerns\MakesPraAsesmenFixtures;

trait SimulasiTestHelpers
{
    use MakesPraAsesmenFixtures;

    /** @return array{tuk: User, asesor: User, mandiri: User, kolektif: User, tukModel: Tuk, asesorModel: Asesor} */
    protected function makeDummyAccounts(): array
    {
        $mk = function (string $role, string $email): User {
            $u = $this->makeUserWithRole($role, $email);
            $u->forceFill(['is_dummy' => true])->save();
            return $u;
        };

        $tuk      = $mk('tuk', 'dummy.tuk@sikaplsp.local');
        $asesor   = $mk('asesor', 'dummy.asesor@sikaplsp.local');
        $mandiri  = $mk('asesi', 'dummy.asesi.mandiri@sikaplsp.local');
        $kolektif = $mk('asesi', 'dummy.asesi.kolektif@sikaplsp.local');

        $tukModel = $this->makeTuk($tuk);
        $asesorModel = Asesor::create([
            'nama' => 'Asesor Dummy', 'nik' => '9999999999999999', 'tempat_lahir' => 'Simulasi',
            'tanggal_lahir' => '1980-01-01', 'jenis_kelamin' => 'L', 'email' => $asesor->email,
            'siap_kerja' => 'Memiliki', 'status_reg' => 'aktif', 'is_active' => true, 'user_id' => $asesor->id,
        ]);

        return compact('tuk', 'asesor', 'mandiri', 'kolektif', 'tukModel', 'asesorModel');
    }
}
