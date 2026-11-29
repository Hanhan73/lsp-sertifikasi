<?php

namespace Tests\Unit;

use App\Imports\PraAsesmenMenyusulRowParser;
use PHPUnit\Framework\TestCase;

class PraAsesmenMenyusulRowParserTest extends TestCase
{
    private function parse(array $row, array $ids = [10, 11]): array
    {
        return (new PraAsesmenMenyusulRowParser())->parse(array_merge(['asesmen_id' => 10], $row), collect($ids));
    }

    public function test_numeric_nik_kept_exact(): void
    {
        $result = $this->parse(['nik' => 3201010101010001.0]);

        $this->assertSame([], $result['errors']);
        $this->assertSame('3201010101010001', $result['data']['nik']);
    }

    public function test_text_nik_with_quote_and_spaces(): void
    {
        $result = $this->parse(['nik' => " '3201 0101 0101 0001 "]);

        $this->assertSame('3201010101010001', $result['data']['nik']);
    }

    public function test_nik_wrong_length_is_error(): void
    {
        $result = $this->parse(['nik' => '12345']);

        $this->assertNotEmpty($result['errors']);
        $this->assertArrayNotHasKey('nik', $result['data']);
    }

    public function test_excel_serial_and_text_dates_parse_equal(): void
    {
        $serial = $this->parse(['tanggal_lahir' => 33970]);
        $text   = $this->parse(['tanggal_lahir' => '01/01/1993']);
        $iso    = $this->parse(['tanggal_lahir' => '1993-01-01']);

        $this->assertSame('1993-01-01', $serial['data']['birth_date']);
        $this->assertSame('1993-01-01', $text['data']['birth_date']);
        $this->assertSame('1993-01-01', $iso['data']['birth_date']);
    }

    public function test_invalid_date_is_error(): void
    {
        $result = $this->parse(['tanggal_lahir' => '31/02/1993']);

        $this->assertNotEmpty($result['errors']);
    }

    public function test_asesmen_from_other_batch_is_error(): void
    {
        $result = $this->parse(['asesmen_id' => 99, 'nik' => '3201010101010001']);

        $this->assertNotEmpty($result['errors']);
        $this->assertNull($result['asesmen_id']);
    }

    public function test_missing_asesmen_id_is_error(): void
    {
        $result = $this->parse(['asesmen_id' => '']);

        $this->assertNotEmpty($result['errors']);
    }

    public function test_gender_normalized(): void
    {
        $this->assertSame('L', $this->parse(['jenis_kelamin' => 'Laki-laki'])['data']['gender']);
        $this->assertSame('P', $this->parse(['jenis_kelamin' => 'p'])['data']['gender']);
        $this->assertNotEmpty($this->parse(['jenis_kelamin' => 'X'])['errors']);
    }

    public function test_columns_are_mapped_and_empty_cells_skipped(): void
    {
        $result = $this->parse([
            'nama' => '  Ani Lestari ', 'email' => 'ANI@Example.test', 'tempat_lahir' => 'Bandung',
            'alamat' => 'Jl. A', 'kode_pos' => 40111, 'hp' => 81234567890, 'pendidikan' => 'S1',
            'institusi' => 'PT JISS', 'jabatan' => 'Staf', 'kode_kota' => 3273, 'kode_provinsi' => 32,
            'kode_pekerjaan' => '', 'sumber_anggaran' => null,
        ]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(10, $result['asesmen_id']);
        $this->assertSame([
            'full_name'     => 'Ani Lestari',
            'email'         => 'ani@example.test',
            'birth_place'   => 'Bandung',
            'address'       => 'Jl. A',
            'kode_pos'      => '40111',
            'phone'         => '81234567890',
            'education'     => 'S1',
            'institution'   => 'PT JISS',
            'jabatan'       => 'Staf',
            'city_code'     => '3273',
            'province_code' => '32',
        ], $result['data']);
    }
}
