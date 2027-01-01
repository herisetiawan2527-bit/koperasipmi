<?php

/** Susunan menu dan submenu. Isi: alamat => [judul, izin, khusus super admin?]. */
return [
    'keanggotaan' => ['Keanggotaan', 'orang', [
        'keanggotaan/data' => ['Data anggota', 'keanggotaan_data'],
        'keanggotaan/pendaftaran' => ['Pendaftaran', 'keanggotaan_pendaftaran'],
        'keanggotaan/keluar' => ['Anggota keluar', 'keanggotaan_keluar'],
    ]],
    'simpanan' => ['Simpanan', 'dompet', [
        'simpanan/setoran' => ['Setoran', 'simpanan'],
        'simpanan/pencairan' => ['Pencairan tabungan', 'simpanan'],
        'simpanan/tunggakan' => ['Tunggakan', 'simpanan'],
    ]],
    'pinjaman' => ['Pinjaman', 'pinjam', [
        'pinjaman/simulasi' => ['Simulasi', 'pinjaman_pengajuan'],
        'pinjaman/pengajuan' => ['Pengajuan', 'pinjaman_pengajuan'],
        'pinjaman/persetujuan' => ['Persetujuan', 'pinjaman'],
        'pinjaman/angsuran' => ['Angsuran', 'pinjaman'],
        'pinjaman/topup' => ['Top up', 'pinjaman'],
        'pinjaman/talangan' => ['Talangan', 'pinjaman'],
    ]],
    'kas' => ['Kas dan bank', 'kas', [
        'kas/penerimaan' => ['Penerimaan', 'kas_bank'],
        'kas/pengeluaran' => ['Pengeluaran', 'kas_bank'],
        'kas/setor-tarik' => ['Setor/tarik bank', 'kas_bank'],
        'kas/cocokkan' => ['Cocokkan saldo', 'kas_bank'],
        'kas/jurnal-umum' => ['Jurnal umum', 'kas_bank'],
    ]],
    'shu' => ['SHU', 'bagi', [
        'shu/pengaturan' => ['Pengaturan', 'shu'],
        'shu/perhitungan' => ['Perhitungan', 'shu'],
        'shu/pengesahan' => ['Pengesahan', 'shu'],
        'shu/pembayaran' => ['Pembayaran', 'shu'],
    ]],
    'laporan' => ['Laporan', 'buku', [
        'laporan/posisi-keuangan' => ['Posisi keuangan', 'laporan'],
        'laporan/hasil-usaha' => ['Hasil usaha', 'laporan'],
        'laporan/arus-kas' => ['Arus kas', 'laporan'],
        'laporan/perubahan-ekuitas' => ['Perubahan ekuitas', 'laporan'],
        'laporan/catatan' => ['Catatan', 'laporan'],
        'laporan/daftar-jurnal' => ['Daftar jurnal', 'laporan'],
        'laporan/pendukung' => ['Laporan pendukung', 'laporan'],
    ]],
    'pengaturan' => ['Pengaturan', 'atur', [
        'pengaturan/aturan' => ['Aturan koperasi', 'pengaturan_umum'],
        'pengaturan/unit-kerja' => ['Unit kerja', 'pengaturan_umum'],
        'pengaturan/kop-logo' => ['Kop dan logo', 'pengaturan_umum'],
        'pengaturan/pengurus' => ['Pengurus koperasi', 'pengaturan_umum'],
        'pengaturan/tanda-tangan' => ['Blok tanda tangan', 'pengaturan_umum'],
        'pengaturan/akun' => ['Daftar akun', 'pengaturan_akun'],
        'pengaturan/pengguna' => ['Pengguna', 'pengaturan_pengguna'],
        'pengaturan/peran' => ['Peran dan izin', 'pengaturan_peran'],
        'pengaturan/tutup-buku' => ['Tutup buku', 'pengaturan_tutup_buku'],
        'pengaturan/log' => ['Log aktivitas', 'pengaturan_log'],
        'pengaturan/impor-saldo-awal' => ['Impor saldo awal', 'pengaturan_peran', true],
        'pengaturan/cadangan' => ['Cadangan data', 'pengaturan_peran', true],
    ]],
];
