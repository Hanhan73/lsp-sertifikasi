<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jejak aksi penting (siapa, kapan, apa, terhadap data apa). Hanya ditulis lewat AuditLogger. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'impersonator_id', 'action', 'subject_type', 'subject_id',
        'description', 'properties', 'ip',
    ];

    protected $casts = [
        'properties' => 'array',
        'created_at' => 'datetime',
    ];

    public const ACTIONS = [
        'akun.buat'               => 'Buat akun',
        'akun.ubah'               => 'Ubah akun',
        'akun.reset_password'     => 'Reset password akun',
        'akun.nonaktif'           => 'Nonaktifkan akun',
        'akun.aktif'              => 'Aktifkan akun',
        'impersonate.mulai'       => 'Login sebagai',
        'impersonate.selesai'     => 'Kembali dari login sebagai',
        'simulasi.lompat'         => 'Lompat tahap simulasi',
        'simulasi.setujui_jadwal' => 'Setujui jadwal simulasi',
        'password.reset_asesi'    => 'Reset password asesi',
        'password.reset_asesor'   => 'Reset password asesor',
        'surveilans.verifikasi'   => 'Verifikasi surveilans',
        'jadwal.setujui'          => 'Setujui jadwal (Direktur)',
        'jadwal.tolak'            => 'Tolak jadwal (Direktur)',
        'sk.generate'             => 'Generate SK Hasil Ujikom',
        'sk.ajukan'               => 'Ajukan SK Hasil Ujikom',
        'sk.setujui'              => 'Setujui SK Hasil Ujikom',
        'honor.bayar'             => 'Buat pembayaran honor',
        'sertifikat.distribusi'   => 'Distribusi sertifikat',
        'koreksi.data_asesi'      => 'Koreksi: ubah data asesi',
        'koreksi.skema'           => 'Koreksi: ganti skema',
        'koreksi.batch'           => 'Koreksi: pindah batch',
        'koreksi.jenis'           => 'Koreksi: ubah jenis pendaftaran',
        'koreksi.tuk'             => 'Koreksi: ganti TUK',
        'koreksi.buka_dokumen'    => 'Koreksi: buka kembali dokumen',
        'koreksi.keluarkan_jadwal'=> 'Keluarkan asesi dari jadwal',
        'koreksi.ubah_jadwal'     => 'Koreksi: ubah jadwal disetujui',
        'koreksi.batal_jadwal'    => 'Koreksi: batalkan jadwal',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function impersonator()
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
