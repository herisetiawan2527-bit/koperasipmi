<?php

/*
 * Nilai awal aturan koperasi. Semuanya dapat diisi lewat .env, lalu diubah dari menu Pengaturan.
 * Nilai yang sudah disimpan dari menu Pengaturan lebih diutamakan daripada .env.
 */
return [
    'aturan' => [
        'pinjaman_maks' => (int) env('ATURAN_PINJAMAN_MAKS', 50_000_000),
        'tenor_min' => (int) env('ATURAN_TENOR_MIN', 1),
        'tenor_maks' => (int) env('ATURAN_TENOR_MAKS', 72),
        'jasa_pinjaman' => (float) env('ATURAN_JASA_PINJAMAN', 1),
        'bulat_pokok' => (int) env('ATURAN_PEMBULATAN_POKOK', 100),
        'talangan_maks' => (int) env('ATURAN_TALANGAN_MAKS', 1_000_000),
        'talangan_hari' => (int) env('ATURAN_TALANGAN_HARI', 30),
        'jasa_talangan' => (float) env('ATURAN_JASA_TALANGAN', 1),
        'berlaku_mulai' => env('ATURAN_BERLAKU_MULAI', '2026-01-01'),
        'shu_pengurus' => (float) env('SHU_PENGURUS', 15),
        'shu_souvenir' => (float) env('SHU_SOUVENIR', 5),
        'shu_cadangan' => (float) env('SHU_CADANGAN', 0),
        'shu_anggota' => (float) env('SHU_ANGGOTA', 80),
        'shu_modal' => (float) env('SHU_PORSI_MODAL', 50),
        'shu_jasa' => (float) env('SHU_PORSI_JASA', 50),
    ],
    'simpanan' => [
        'pokok' => (int) env('SIMPANAN_POKOK', 100_000),
        'wajib' => (int) env('SIMPANAN_WAJIB', 10_000),
        'hari_raya' => (int) env('SIMPANAN_HARI_RAYA', 50_000),
        'pendidikan' => (int) env('SIMPANAN_PENDIDIKAN', 50_000),
    ],
    // Kop surat empat baris. Setiap baris: [teks, huruf, ukuran, tebal].
    'kop' => [
        'baris' => [
            [env('KOP_BARIS_1', 'KOPERASI USAHA BERSAMA'), 'Montserrat', 15, true],
            [env('KOP_BARIS_2', 'PMI KABUPATEN BANYUMAS'), 'Montserrat', 13, true],
            [env('KOP_BARIS_3', 'Telp./Fax (0281) 636303'), 'Open Sans', 10, false],
            [env('KOP_BARIS_4', 'Jl. Adyaksa No. 8, Purwokerto 53116'), 'Open Sans', 10, false],
        ],
        'garis' => 'ganda',
        'logo' => null,
        'lebar_logo' => 80,
        'posisi_logo' => 'tengah',
    ],
    'cetak' => ['kertas' => 'A4', 'arah' => 'portrait', 'margin' => 15, 'huruf' => 'Kombinasi', 'ukuran' => 10.5],
    // Blok tanda tangan untuk setiap jenis cetakan. Nama diambil dari menu Pengurus sesuai masa bakti, atau diisi manual.
    'ttd' => array_fill_keys(['laporan_keuangan', 'laporan_pendukung', 'kartu_anggota', 'bukti_kas', 'daftar_shu', 'daftar_pencairan'], [
        'tempat' => env('KOP_KOTA', 'Purwokerto'), 'gambar' => true, 'tinggi' => 22, 'kolom' => [
            ['judul' => 'Mengetahui,', 'jabatan' => 'Ketua', 'sumber' => 'pengurus', 'rata' => 'tengah', 'nama' => ''],
            ['judul' => 'Dibuat oleh,', 'jabatan' => 'Bendahara', 'sumber' => 'pengurus', 'rata' => 'tengah', 'nama' => ''],
        ],
    ]),
    'admin' => [
        'nama' => env('ADMIN_NAMA', 'Super Admin'),
        'username' => env('ADMIN_USERNAME', 'admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],
    'cadangan' => [
        'folder' => env('CADANGAN_FOLDER', storage_path('app/cadangan')),
        'jam' => env('CADANGAN_JAM', '01:30'),
        'simpan_hari' => (int) env('CADANGAN_SIMPAN_HARI', 30),
    ],
    // Pendaftaran akun dari halaman masuk; akun baru tetap menunggu persetujuan Super Admin.
    'daftar_mandiri' => (bool) env('PENDAFTARAN_MANDIRI', true),
    'login_maks' => (int) env('LOGIN_MAKS_PERCOBAAN', 5),
    'unggah_maks_kb' => (int) env('UNGGAH_MAKS_KB', 5120),
];
