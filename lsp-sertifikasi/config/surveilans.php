<?php

/*
|--------------------------------------------------------------------------
| Formulir Surveilans Pemegang Sertifikat Kompetensi
|--------------------------------------------------------------------------
| Sumber: Template_Surveilans_Pemegang_Sertifikat_LSP_KAP.xlsx (bank pertanyaan)
| Penomoran & tata letak mengikuti Formulir_Surveilans_LSP_KAP_Sesuai_Kuesioner.docx.
|
| Jenis input:
|   text / date  → isian singkat
|   radio        → pilihan ganda (satu jawaban)
|   checkbox     → kotak centang (boleh lebih dari satu)
|   textarea     → paragraf
|   likert       → tabel skala 1–5 (satu nilai per pernyataan)
|   agree        → kotak centang persetujuan (wajib dicentang)
|
| Ubah teks/opsi di sini; form asesi, validasi, PDF, dan rekap Excel ikut berubah.
| Hati-hati mengubah `key` — jawaban lama tersimpan dengan key tersebut.
*/

$likert = [
    1 => 'Sangat Tidak Setuju',
    2 => 'Tidak Setuju',
    3 => 'Netral',
    4 => 'Setuju',
    5 => 'Sangat Setuju',
];

return [

    'judul'            => 'FORMULIR SURVEILANS PEMEGANG SERTIFIKAT KOMPETENSI',
    'judul_form'       => 'SURVEILANS PEMEGANG SERTIFIKAT KOMPETENSI – LSP KAP',
    'deskripsi'        => 'Dalam rangka melaksanakan pemantauan terhadap pemegang sertifikat kompetensi, LSP KAP menyelenggarakan surveilans untuk mengetahui penerapan, pemanfaatan, dan relevansi kompetensi setelah peserta mengikuti proses asesmen/uji kompetensi. Informasi digunakan sebagai bahan pemantauan, evaluasi, dan peningkatan mutu sertifikasi kompetensi.',
    'tujuan'           => 'Formulir ini digunakan untuk memantau penerapan, pemanfaatan, dan relevansi kompetensi setelah pemegang sertifikat mengikuti asesmen/uji kompetensi. Isilah sesuai kondisi yang sebenarnya.',
    'pesan_konfirmasi' => 'Terima kasih telah berpartisipasi dalam Surveilans Pemegang Sertifikat Kompetensi LSP KAP. Informasi yang Anda sampaikan sangat bermanfaat bagi LSP KAP dalam melakukan pemantauan, evaluasi, dan peningkatan mutu sertifikasi kompetensi. LSP KAP – www.lspkap.com',
    'pesan_terkunci'   => 'Formulir surveilans dapat diisi setelah hasil uji kompetensi keluar atau sertifikat diterbitkan.',
    'petunjuk_likert'  => 'Petunjuk: Berikan tanda centang (✓) pada satu pilihan untuk setiap pernyataan.',
    'kop'              => 'images/kop_surat_2026.jpg',

    'likert' => $likert,

    'sections' => [

        [
            'key'   => 'identitas',
            'title' => 'I. IDENTITAS PEMEGANG SERTIFIKAT',
            'questions' => [
                // `prefill`  : sumber data sistem (lihat SurveilansService::prefill)
                // `readonly` : tidak bisa diubah asesi bila data sistem tersedia
                ['key' => 'nama',             'no' => 1, 'type' => 'text', 'required' => true, 'prefill' => true, 'readonly' => true, 'label' => 'Nama lengkap pemegang sertifikat'],
                ['key' => 'no_sertifikat',    'no' => 2, 'type' => 'text', 'required' => true, 'prefill' => true, 'readonly' => true, 'label' => 'Nomor sertifikat kompetensi'],
                ['key' => 'skema',            'no' => 3, 'type' => 'text', 'required' => true, 'prefill' => true, 'readonly' => true, 'label' => 'Skema sertifikasi yang diikuti'],
                ['key' => 'tanggal_ujikom',   'no' => 4, 'type' => 'date', 'required' => true, 'prefill' => true, 'readonly' => true, 'label' => 'Tanggal pelaksanaan uji kompetensi'],
                ['key' => 'tahun_sertifikat', 'no' => 5, 'type' => 'text', 'required' => true, 'prefill' => true, 'label' => 'Tahun memperoleh sertifikat'],
                ['key' => 'instansi',         'no' => 6, 'type' => 'text', 'required' => true, 'prefill' => true, 'label' => 'Nama instansi/perusahaan'],
                ['key' => 'jabatan',          'no' => 7, 'type' => 'text', 'required' => true, 'prefill' => true, 'label' => 'Jabatan/posisi pekerjaan saat ini'],
                ['key' => 'kontak',           'no' => 8, 'type' => 'text', 'required' => true, 'prefill' => true, 'label' => 'Nomor WhatsApp/email aktif'],
            ],
        ],

        [
            'key'   => 'status_pekerjaan',
            'title' => 'II. STATUS PEKERJAAN',
            'questions' => [
                ['key' => 'status_pekerjaan', 'no' => 9, 'type' => 'radio', 'required' => true,
                    'label'   => 'Bagaimana status pekerjaan Anda saat ini?',
                    'options' => ['Bekerja sebagai ASN/PNS', 'Bekerja di perusahaan swasta', 'Bekerja di lembaga pendidikan', 'Bekerja di instansi pemerintah', 'Wirausaha', 'Belum bekerja', 'Lainnya']],
                ['key' => 'kesesuaian_pekerjaan', 'no' => 10, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah pekerjaan Anda saat ini sesuai dengan skema sertifikasi yang diperoleh?',
                    'options' => ['Sangat sesuai', 'Sesuai', 'Cukup sesuai', 'Kurang sesuai', 'Tidak sesuai', 'Belum bekerja']],
                ['key' => 'perubahan_jabatan', 'no' => 11, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah terdapat perubahan jabatan atau tanggung jawab pekerjaan setelah memperoleh sertifikat kompetensi?',
                    'options' => ['Ya, mendapatkan promosi jabatan', 'Ya, mendapatkan tambahan tanggung jawab', 'Ya, memperoleh pekerjaan baru', 'Tidak ada perubahan', 'Belum bekerja']],
            ],
        ],

        [
            'key'   => 'penerapan',
            'title' => 'III. PENERAPAN KOMPETENSI',
            'questions' => [
                ['key' => 'penerapan', 'type' => 'likert', 'required' => true,
                    'statements' => [
                        'Saya menerapkan kompetensi yang telah diuji dalam aktivitas pekerjaan sehari-hari.',
                        'Pengetahuan dan keterampilan yang diperoleh melalui sertifikasi bermanfaat dalam pekerjaan.',
                        'Saya mampu melaksanakan tugas sesuai unit kompetensi dalam skema sertifikasi.',
                        'Sertifikat kompetensi meningkatkan kepercayaan diri dalam melaksanakan pekerjaan.',
                        'Kompetensi yang saya miliki membantu meningkatkan kualitas hasil pekerjaan.',
                        'Saya mampu menyelesaikan pekerjaan sesuai standar dan prosedur yang berlaku.',
                        'Saya terus mengembangkan kompetensi sesuai bidang pekerjaan.',
                        'Sertifikat kompetensi memberikan nilai tambah bagi profesionalitas saya.',
                    ]],
            ],
        ],

        [
            'key'   => 'relevansi',
            'title' => 'IV. RELEVANSI DAN PENGEMBANGAN KOMPETENSI',
            'questions' => [
                ['key' => 'relevansi', 'no' => 12, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah kompetensi yang disertifikasi masih relevan dengan kebutuhan pekerjaan Anda?',
                    'options' => ['Sangat relevan', 'Relevan', 'Cukup relevan', 'Kurang relevan', 'Tidak relevan', 'Belum dapat menilai']],
                ['key' => 'pelatihan_setelah', 'no' => 13, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah Anda pernah mengikuti pelatihan atau pengembangan kompetensi setelah memperoleh sertifikat?',
                    'options' => ['Ya', 'Tidak']],
                ['key' => 'perkembangan_teknologi', 'no' => 14, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah terdapat perkembangan teknologi, sistem, atau prosedur kerja yang menuntut peningkatan kompetensi Anda?',
                    'options' => ['Ya', 'Tidak', 'Belum mengetahui']],
                ['key' => 'kompetensi_ditingkatkan', 'no' => 15, 'type' => 'checkbox', 'required' => true,
                    'label'   => 'Kompetensi apa yang perlu Anda tingkatkan untuk menunjang pekerjaan saat ini?',
                    'options' => ['Administrasi perkantoran', 'Pengelolaan arsip dan dokumen', 'Pengelolaan administrasi SDM', 'Pengoperasian aplikasi perkantoran', 'Komunikasi bisnis', 'Pengelolaan data dan informasi', 'Pelayanan administrasi', 'Kompetensi lainnya']],
            ],
        ],

        [
            'key'   => 'manfaat',
            'title' => 'V. MANFAAT SERTIFIKASI KOMPETENSI',
            'questions' => [
                ['key' => 'manfaat', 'type' => 'likert', 'required' => true,
                    'statements' => [
                        'Sertifikat kompetensi memberikan pengakuan terhadap kemampuan profesional saya.',
                        'Sertifikasi membantu meningkatkan daya saing dalam dunia kerja.',
                        'Sertifikat kompetensi menjadi nilai tambah dalam pengembangan karier.',
                        'Sertifikasi meningkatkan kepercayaan pihak lain terhadap kemampuan saya.',
                        'Kompetensi yang diperoleh mendukung produktivitas dan efektivitas pekerjaan.',
                    ]],
            ],
        ],

        [
            'key'   => 'evaluasi',
            'title' => 'VI. EVALUASI DAN UMPAN BALIK',
            'questions' => [
                ['key' => 'manfaat_nyata', 'no' => 16, 'type' => 'textarea', 'required' => true,
                    'label' => 'Apa manfaat paling nyata yang Anda rasakan setelah memperoleh sertifikat kompetensi?'],
                ['key' => 'ada_kendala', 'no' => 17, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah Anda mengalami kendala dalam menerapkan kompetensi yang telah disertifikasi?',
                    'options' => ['Ya', 'Tidak']],
                // Wajib bersyarat: hanya muncul & wajib bila ada_kendala = Ya
                ['key' => 'kendala', 'no' => 18, 'type' => 'textarea', 'required' => false,
                    'required_if' => ['ada_kendala', 'Ya'],
                    'label' => 'Jika ya, jelaskan kendala yang Anda alami.'],
                ['key' => 'butuh_pelatihan_lanjutan', 'no' => 19, 'type' => 'radio', 'required' => true,
                    'label'   => 'Apakah Anda membutuhkan pelatihan atau sertifikasi lanjutan untuk meningkatkan kompetensi?',
                    'options' => ['Ya', 'Tidak', 'Belum mengetahui']],
                ['key' => 'saran', 'no' => 20, 'type' => 'textarea', 'required' => false,
                    'label' => 'Apa saran Anda kepada LSP KAP untuk meningkatkan kualitas sertifikasi kompetensi?'],
            ],
        ],

        [
            'key'   => 'pernyataan',
            'title' => 'VII. PERNYATAAN RESPONDEN',
            'questions' => [
                ['key' => 'pernyataan', 'type' => 'agree', 'required' => true,
                    'text'  => 'Saya menyatakan bahwa seluruh informasi yang saya berikan benar dan sesuai dengan kondisi yang saya alami setelah memperoleh sertifikat kompetensi dari LSP KAP.',
                    'label' => 'Saya menyetujui pernyataan tersebut.'],
            ],
        ],
    ],
];
