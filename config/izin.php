<?php

/** Modul dan aksi sama dengan rancangan awal aplikasi: 16 modul x 6 aksi. */
$aksi = ['lihat', 'tambah', 'ubah', 'batalkan', 'setujui', 'cetak'];
$modul = [
    'dasbor' => ['Dasbor', 'Umum'], 'keanggotaan_data' => ['Data anggota', 'Keanggotaan'], 'keanggotaan_pendaftaran' => ['Pendaftaran anggota', 'Keanggotaan'], 'keanggotaan_keluar' => ['Anggota keluar', 'Keanggotaan'],
    'simpanan' => ['Simpanan', 'Transaksi'], 'pinjaman_pengajuan' => ['Pengajuan pinjaman', 'Transaksi'], 'pinjaman' => ['Pinjaman (kelola)', 'Transaksi'], 'kas_bank' => ['Kas dan bank', 'Transaksi'],
    'shu' => ['SHU', 'Keuangan'], 'laporan' => ['Laporan', 'Keuangan'], 'pengaturan_umum' => ['Pengaturan koperasi', 'Pengaturan'], 'pengaturan_akun' => ['Daftar akun', 'Pengaturan'],
    'pengaturan_tutup_buku' => ['Tutup buku', 'Pengaturan'], 'pengaturan_pengguna' => ['Pengguna', 'Pengaturan'], 'pengaturan_peran' => ['Peran dan izin', 'Pengaturan'], 'pengaturan_log' => ['Log aktivitas', 'Pengaturan'],
];
$beri = function (array $isi): array {
    $hasil = [];
    foreach ($isi as $modul => $aksi) {
        foreach (explode(' ', $aksi) as $a) {
            $hasil[] = "$modul.$a";
        }
    }

    return $hasil;
};
$penuh = 'lihat tambah ubah batalkan cetak';
$baca = array_fill_keys(['dasbor', 'keanggotaan_data', 'keanggotaan_pendaftaran', 'keanggotaan_keluar', 'simpanan', 'pinjaman_pengajuan', 'pinjaman', 'kas_bank', 'shu', 'laporan', 'pengaturan_umum', 'pengaturan_akun', 'pengaturan_tutup_buku', 'pengaturan_log'], 'lihat cetak');
$putus = array_fill_keys(['keanggotaan_pendaftaran', 'keanggotaan_keluar', 'simpanan', 'pinjaman_pengajuan', 'pinjaman', 'kas_bank', 'shu', 'laporan'], 'lihat setujui cetak');

return [
    'aksi' => $aksi,
    'modul' => $modul,
    'peran' => [
        'super_admin' => ['Super Admin', 'Hak akses penuh untuk mengelola seluruh menu, pengguna, peran, dan keamanan sistem.', 'semua', array_merge(...array_map(fn ($m) => array_map(fn ($a) => "$m.$a", $aksi), array_keys($modul)))],
        'bendahara' => ['Bendahara', 'Mengelola keanggotaan, simpanan, pinjaman, kas dan bank, menghitung SHU, daftar akun, dan tutup buku.', 'semua', $beri([
            'dasbor' => 'lihat cetak', 'keanggotaan_data' => $penuh, 'keanggotaan_pendaftaran' => $penuh, 'keanggotaan_keluar' => $penuh, 'simpanan' => $penuh, 'pinjaman_pengajuan' => $penuh, 'pinjaman' => $penuh,
            'kas_bank' => $penuh, 'shu' => $penuh, 'laporan' => 'lihat tambah ubah cetak', 'pengaturan_akun' => 'lihat tambah ubah cetak', 'pengaturan_tutup_buku' => 'lihat tambah ubah cetak', 'pengaturan_log' => 'lihat cetak',
        ])],
        'petugas' => ['Petugas', 'Melakukan input transaksi harian dan mencetak laporan harian tanpa menyetujui atau mengubah peran.', 'semua', $beri([
            'dasbor' => 'lihat', 'keanggotaan_data' => 'lihat tambah cetak', 'keanggotaan_pendaftaran' => 'lihat tambah cetak', 'simpanan' => 'lihat tambah cetak', 'pinjaman_pengajuan' => 'lihat tambah cetak',
            'pinjaman' => 'lihat tambah cetak', 'kas_bank' => 'lihat tambah cetak', 'laporan' => 'lihat cetak',
        ])],
        'ketua' => ['Ketua', 'Melihat seluruh data dan laporan, menyetujui pinjaman, pencairan, pengeluaran, anggota keluar, dan mengesahkan SHU.', 'semua', $beri([...$baca, ...$putus])],
        'pengawas' => ['Pengawas', 'Membaca seluruh data, laporan, dan log aktivitas, serta memeriksa draf SHU.', 'semua', $beri([...$baca, 'pengaturan_pengguna' => 'lihat', 'pengaturan_peran' => 'lihat'])],
        'anggota' => ['Anggota', 'Hanya melihat data keanggotaan miliknya sendiri dan boleh mengajukan pinjaman.', 'sendiri', $beri(['dasbor' => 'lihat', 'keanggotaan_data' => 'lihat cetak', 'pinjaman_pengajuan' => 'lihat tambah cetak'])],
    ],
];
