<?php

namespace Tests\Concerns;

use App\Models\AplDua;
use App\Models\Asesmen;
use App\Models\Asesor;
use App\Models\Elemen;
use App\Models\FrAk01;
use App\Models\Schedule;
use App\Models\Skema;
use App\Models\Tuk;
use App\Models\UnitKompetensi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait MakesPraAsesmenFixtures
{
    protected function makeUserWithRole(string $role, ?string $email = null): User
    {
        return User::create([
            'name'                => ucfirst($role) . ' ' . Str::random(4),
            'email'               => $email ?? $role . '.' . Str::lower(Str::random(8)) . '@example.test',
            'password'            => Hash::make('password'),
            'role'                => $role,
            'is_active'           => true,
            'email_verified_at'   => now(),
            'password_changed_at' => now(),
        ]);
    }

    protected function makeAdmin(): User
    {
        return $this->makeUserWithRole('admin');
    }

    protected function makeTuk(?User $user = null): Tuk
    {
        $user ??= $this->makeUserWithRole('tuk');
        $code = 'T' . Str::upper(Str::random(5));

        return Tuk::create([
            'code'          => $code,
            'name'          => 'TUK ' . $code,
            'address'       => 'Jl. Uji 1',
            'phone'         => '0221234567',
            'email'         => Str::lower($code) . '@tuk.test',
            'province_code' => '32',
            'city_code'     => '3273',
            'user_id'       => $user->id,
            'is_active'     => true,
        ]);
    }

    protected function makeSkemaWithElemens(int $elemenCount = 2): Skema
    {
        $code = 'SK' . Str::upper(Str::random(5));
        $skema = Skema::create([
            'code'        => $code,
            'name'        => 'Skema ' . $code,
            'jenis_skema' => 'okupasi',
            'fee'         => 0,
            'is_active'   => true,
        ]);

        $unit = UnitKompetensi::create([
            'skema_id'   => $skema->id,
            'kode_unit'  => 'U.' . $code,
            'judul_unit' => 'Unit ' . $code,
            'urutan'     => 1,
        ]);

        for ($i = 1; $i <= $elemenCount; $i++) {
            Elemen::create([
                'unit_kompetensi_id' => $unit->id,
                'judul'              => "Elemen {$i}",
                'urutan'             => $i,
            ]);
        }

        return $skema;
    }

    /** @return Collection<int, Asesmen> */
    protected function makeBatch(int $count, bool $menyusul, string $status = 'registered', ?Skema $skema = null, ?Tuk $tuk = null): Collection
    {
        $skema ??= $this->makeSkemaWithElemens();
        $tuk   ??= $this->makeTuk();
        $batchId = 'BATCH-' . Str::upper(Str::random(6));

        return collect(range(1, $count))->map(function ($i) use ($skema, $tuk, $batchId, $status, $menyusul) {
            $user = $this->makeUserWithRole('asesi');

            return Asesmen::create([
                'user_id'                => $user->id,
                'tuk_id'                 => $tuk->id,
                'skema_id'               => $skema->id,
                'full_name'              => "Peserta {$i} {$batchId}",
                'registration_date'      => now(),
                'status'                 => $status,
                'is_collective'          => true,
                'collective_batch_id'    => $batchId,
                'payment_phases'         => 'single',
                'collective_paid_by_tuk' => true,
                'skip_payment'           => true,
                'pra_asesmen_menyusul'   => $menyusul,
            ]);
        });
    }

    /** @return array{0: User, 1: Asesor} */
    protected function makeAsesorUser(): array
    {
        $user = $this->makeUserWithRole('asesor');
        $asesor = Asesor::create([
            'nama'          => 'Asesor ' . Str::random(4),
            'nik'           => '32010101' . random_int(10000000, 99999999),
            'tempat_lahir'  => 'Bandung',
            'tanggal_lahir' => '1985-01-01',
            'jenis_kelamin' => 'L',
            'email'         => $user->email,
            'siap_kerja'    => 'Memiliki',
            'status_reg'    => 'aktif',
            'is_active'     => true,
            'user_id'       => $user->id,
        ]);

        return [$user, $asesor];
    }

    protected function makeScheduleFor(Collection $asesmens, ?Asesor $asesor = null): Schedule
    {
        $first = $asesmens->first();
        $schedule = Schedule::create([
            'tuk_id'          => $first->tuk_id,
            'skema_id'        => $first->skema_id,
            'assessment_date' => today(),
            'start_time'      => '08:00',
            'end_time'        => '16:00',
            'location'        => 'Ruang Uji',
            'location_type'   => 'offline',
            'created_by'      => $this->makeAdmin()->id,
            'approval_status' => 'approved',
            'asesor_id'       => $asesor?->id,
        ]);

        foreach ($asesmens as $a) {
            $a->update(['schedule_id' => $schedule->id, 'status' => 'scheduled']);
        }

        return $schedule->fresh();
    }

    protected function submitDocs(Asesmen $a): void
    {
        AplDua::updateOrCreate(['asesmen_id' => $a->id], ['status' => 'submitted', 'submitted_at' => now()]);
        FrAk01::updateOrCreate(['asesmen_id' => $a->id], ['status' => 'submitted', 'submitted_at' => now()]);
    }
}
