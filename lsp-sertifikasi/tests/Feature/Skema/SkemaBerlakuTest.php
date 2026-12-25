<?php

namespace Tests\Feature\Skema;

use App\Models\Asesmen;
use App\Models\Skema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPraAsesmenFixtures;
use Tests\TestCase;

class SkemaBerlakuTest extends TestCase
{
    use RefreshDatabase, MakesPraAsesmenFixtures;

    private function dataSkema(array $timpa = []): array
    {
        return array_merge([
            'code' => 'SKM-BRL', 'name' => 'Skema Uji Berlaku', 'jenis_skema' => 'okupasi', 'fee' => 500000,
        ], $timpa);
    }

    public function test_admin_atur_status_berlaku_dan_default_berlaku(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.skemas.create'))->assertOk()
            ->assertSee('Status Skema')->assertSee('<option value="1" selected', false)->assertSee('Tidak Berlaku');

        $this->post(route('admin.skemas.store'), $this->dataSkema())->assertSessionHasErrors('is_active');
        $this->post(route('admin.skemas.store'), $this->dataSkema(['is_active' => '1']))->assertRedirect();
        $skema = Skema::where('code', 'SKM-BRL')->firstOrFail();
        $this->assertTrue($skema->is_active);

        $this->put(route('admin.skemas.update', $skema), $this->dataSkema(['is_active' => '0']))->assertRedirect();
        $this->assertFalse($skema->fresh()->is_active);
        $this->get(route('admin.skemas.edit', $skema))->assertOk()->assertSee('<option value="0" selected', false);
        $this->get(route('admin.skemas'))->assertOk()->assertSee('Tidak Berlaku');
    }

    public function test_skema_tidak_berlaku_tidak_bisa_dipilih_tuk_kolektif(): void
    {
        $tukUser = $this->makeUserWithRole('tuk');
        $this->makeTuk($tukUser);
        $berlaku = $this->makeSkemaWithElemens();
        $mati    = $this->makeSkemaWithElemens();
        $mati->update(['is_active' => false, 'name' => 'Skema Sudah Mati']);

        $this->actingAs($tukUser)->get(route('tuk.collective'))->assertOk()
            ->assertSee($berlaku->name)->assertDontSee('Skema Sudah Mati');

        $data = [
            'participants'   => [['name' => 'Ani Peserta', 'email' => 'ani.peserta@example.test']],
            'skema_id'       => $mati->id,
            'payment_phases' => 'single',
            'preferred_date' => now()->addDays(3)->toDateString(),
            'training_flag'  => 0,
        ];
        $this->post(route('tuk.collective.store'), $data)->assertSessionHasErrors('skema_id');
        $this->assertSame(0, Asesmen::count());

        $this->post(route('tuk.collective.store'), array_merge($data, ['skema_id' => $berlaku->id]));
        $this->assertSame(1, Asesmen::where('skema_id', $berlaku->id)->count());
    }

    public function test_ganti_skema_batch_hanya_ke_skema_berlaku(): void
    {
        $batch = $this->makeBatch(1, false, 'registered');
        $mati  = $this->makeSkemaWithElemens();
        $mati->update(['is_active' => false]);
        $batchId = $batch->first()->collective_batch_id;

        $this->actingAs($this->makeAdmin())
            ->patchJson(route('admin.asesi.batch.change-skema', $batchId), ['skema_id' => $mati->id])
            ->assertStatus(422)->assertJsonValidationErrors('skema_id');
        $this->assertNotSame($mati->id, $batch->first()->fresh()->skema_id);
    }

    public function test_asesi_hanya_bisa_pilih_skema_berlaku_tapi_skema_terkunci_tetap_lolos(): void
    {
        $berlaku = $this->makeSkemaWithElemens();
        $mati    = $this->makeSkemaWithElemens();
        $mati->update(['is_active' => false]);

        // Asesi mandiri baru: skema tidak berlaku ditolak.
        $asesi = $this->makeUserWithRole('asesi');
        $this->actingAs($asesi)->post(route('asesi.store-data'), ['skema_id' => $mati->id])
            ->assertSessionHasErrors(['skema_id' => 'Skema ini sudah tidak berlaku. Pilih skema lain.']);
        $this->post(route('asesi.store-data'), ['skema_id' => $berlaku->id])->assertSessionDoesntHaveErrors('skema_id');

        // Asesi kolektif yang skemanya sudah terkunci tetap bisa melengkapi data.
        $a = $this->makeBatch(1, true, 'registered', $mati)->first();
        $this->actingAs($a->user)->post(route('asesi.store-data'), ['skema_id' => $mati->id])
            ->assertSessionDoesntHaveErrors('skema_id');
    }
}
