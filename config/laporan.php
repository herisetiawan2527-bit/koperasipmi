<?php

/*
 * Isi halaman Laporan. Kelompok => [warna ikon, [kunci => [judul, keterangan, ikon, blok tanda tangan]]].
 */
return [
    'kelompok' => [
        'Laporan utama' => ['rona', [
            'posisi-keuangan' => ['Laporan posisi keuangan', 'Aset, liabilitas, dan ekuitas pada satu tanggal', 'gedung', 'laporan_keuangan'],
            'hasil-usaha' => ['Laporan perhitungan hasil usaha', 'Pendapatan dikurangi beban sampai menjadi SHU', 'naik', 'laporan_keuangan'],
            'arus-kas' => ['Laporan arus kas', 'Uang masuk dan keluar: operasi, investasi, pendanaan', 'tukar', 'laporan_keuangan'],
            'perubahan-ekuitas' => ['Laporan perubahan ekuitas', 'Naik turunnya simpanan pokok, wajib, cadangan, dan SHU', 'lapis', 'laporan_keuangan'],
            'analisa-keuangan' => ['Analisa keuangan', 'Likuiditas, pinjaman, rentabilitas, pertumbuhan, dan saran', 'denyut', 'laporan_keuangan'],
            'catatan' => ['Catatan atas laporan keuangan', 'Kebijakan akuntansi dan penjelasan pos penting', 'buku', 'laporan_keuangan'],
        ]],
        'Rekapan simpanan' => ['toska', [
            'rekap-simpanan' => ['Rekap simpanan anggota', 'Saldo awal, setoran, penarikan, dan saldo akhir per anggota', 'dompet', 'laporan_pendukung'],
            'setoran-bulanan' => ['Rekap setoran bulanan', 'Setoran setiap anggota dari Januari sampai Desember', 'kalender', 'laporan_pendukung'],
            'simpanan-per-jenis' => ['Simpanan per jenis', 'Pokok, wajib, dan semua tabungan dalam satu periode', 'lapis', 'laporan_pendukung'],
            'simpanan-per-unit' => ['Simpanan per unit kerja', 'Saldo simpanan anggota menurut tempat bertugas', 'gedung', 'laporan_pendukung'],
            'rekap' => ['Rekap simpanan dan pinjaman', 'Posisi lengkap setiap anggota dalam satu baris', 'hitung', 'laporan_pendukung'],
            'kartu-anggota' => ['Kartu simpanan anggota', 'Mutasi simpanan satu anggota beserta saldonya', 'orang', 'kartu_anggota'],
            'tunggakan-simpanan' => ['Tunggakan simpanan', 'Anggota yang belum menyetor simpanan bulanan', 'jam', 'laporan_pendukung'],
            'daftar-pencairan' => ['Daftar pencairan tabungan', 'Pencairan tabungan hari raya, pendidikan, dan lainnya', 'keluar', 'daftar_pencairan'],
        ]],
        'Pinjaman dan talangan' => ['biru', [
            'daftar-pinjaman' => ['Daftar pinjaman', 'Pokok, angsuran yang sudah dibayar, dan sisa pinjaman', 'pinjam', 'laporan_pendukung'],
            'penerimaan-angsuran' => ['Penerimaan angsuran', 'Pokok dan jasa yang diterima dari anggota', 'kas', 'laporan_pendukung'],
            'tagihan-angsuran' => ['Tagihan angsuran', 'Angsuran yang jatuh tempo, untuk potong gaji', 'kalender', 'laporan_pendukung'],
            'umur-tunggakan' => ['Umur tunggakan pinjaman', 'Pinjaman lancar dan yang lewat jatuh tempo', 'jam', 'laporan_pendukung'],
            'daftar-topup' => ['Daftar top up', 'Pinjaman baru, pelunasan pinjaman lama, dan dana diterima', 'tambah', 'laporan_pendukung'],
            'daftar-talangan' => ['Daftar talangan', 'Nominal, jatuh tempo, pembayaran, dan sisa', 'kilat', 'laporan_pendukung'],
        ]],
        'Anggota dan SHU' => ['ungu', [
            'daftar-anggota' => ['Buku daftar anggota', 'Nomor, unit kerja, jenis, dan tanggal masuk', 'orang', 'laporan_pendukung'],
            'anggota-masuk-keluar' => ['Anggota masuk dan keluar', 'Perubahan jumlah anggota dalam satu periode', 'tukar', 'laporan_pendukung'],
            'pembagian-shu' => ['Alokasi SHU', 'Bagian anggota, pengurus, souvenir, dan dana cadangan', 'bagi', 'daftar_shu'],
            'daftar-shu' => ['SHU per anggota', 'Bagian setiap anggota dari modal dan jasa', 'cek', 'daftar_shu'],
        ]],
        'Buku dan jurnal' => ['jingga', [
            'neraca-saldo' => ['Neraca saldo', 'Mutasi dan saldo semua akun', 'hitung', 'laporan_pendukung'],
            'buku-besar' => ['Buku besar', 'Rincian mutasi per akun', 'buku', 'laporan_pendukung'],
            'daftar-jurnal' => ['Jurnal umum', 'Semua ayat jurnal menurut tanggal', 'salin', 'laporan_pendukung'],
            'bagan-akun' => ['Bagan akun (COA)', 'Daftar kode akun yang dipakai', 'label', 'laporan_pendukung'],
        ]],
        'Daftar rincian' => ['biru', [
            'rekap-kas' => ['Rekap kas dan bank', 'Saldo awal, uang masuk, uang keluar, dan saldo akhir', 'dompet', 'laporan_pendukung'],
            'bukti-kas' => ['Daftar bukti kas', 'Penerimaan, pengeluaran, setor, dan tarik bank', 'kas', 'bukti_kas'],
            'daftar-aset-tetap' => ['Daftar aset tetap', 'Harga perolehan, penyusutan, dan nilai buku', 'kotak', 'laporan_pendukung'],
            'daftar-investasi' => ['Daftar investasi', 'Deposito, penyertaan, dan investasi lain', 'naik', 'laporan_pendukung'],
            'daftar-utang' => ['Daftar utang', 'Kewajiban koperasi, penambahan, pembayaran, dan sisa', 'pinjam', 'laporan_pendukung'],
            'realisasi-anggaran' => ['Realisasi anggaran', 'Rencana anggaran RAT dibanding kenyataan', 'bagi', 'laporan_pendukung'],
        ]],
    ],

    /*
     * Batas optimal analisa keuangan, menurut kertas kerja pemeriksaan kesehatan koperasi
     * (Permenkop UKM Nomor 9 Tahun 2020). Tanda di depan menunjukkan arah yang sehat.
     */
    'ukuran' => [
        'kas' => ['>=', 20], 'lancar' => ['>=', 125], 'salur' => ['>=', 90], 'bermasalah' => ['<=', 5], 'cadangan' => ['>=', 75], 'modal' => ['>=', 30],
        'roa' => ['>=', 7], 'roe' => ['>=', 10], 'mandiri' => ['>=', 120], 'biaya' => ['<', 80], 'shu_simpanan' => ['>=', 30], 'utama' => ['>=', 85],
        'tumbuh_aset' => ['>=', 10], 'tumbuh_ekuitas' => ['>=', 10], 'tumbuh_shu' => ['>=', 5],
    ],
];
