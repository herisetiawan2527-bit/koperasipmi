<?php

namespace App\Support;

/** Nama tampilan sumber jurnal, dan halaman tempat transaksinya dikelola. */
final class Sumber
{
    public const JURNAL = [
        'umum' => 'Jurnal umum', 'simpanan' => 'Setoran simpanan', 'pencairan' => 'Pencairan tabungan', 'pinjaman' => 'Pencairan pinjaman', 'angsuran' => 'Angsuran pinjaman',
        'pelunasan' => 'Pelunasan dipercepat', 'topup' => 'Top up pinjaman', 'talangan' => 'Pencairan talangan', 'bayar_talangan' => 'Pembayaran talangan',
        'kas_penerimaan' => 'Penerimaan kas dan bank', 'kas_pengeluaran' => 'Pengeluaran operasional', 'kas_setor_bank' => 'Setor ke bank', 'kas_tarik_bank' => 'Tarik dari bank',
        'kas_bunga_bank' => 'Bunga bank', 'kas_pajak_bank' => 'Pajak dan biaya bank', 'pengesahan_shu' => 'Pengesahan SHU', 'bayar_shu' => 'Pembayaran SHU',
        'anggota_keluar' => 'Anggota keluar', 'ubah_jenis' => 'Perubahan jenis anggota', 'saldo_awal' => 'Saldo awal', 'pembatalan' => 'Pembatalan (jurnal balik)',
    ];

    public const MODUL = [
        'simpanan' => ['Simpanan (setoran atau batal)', 'simpanan/setoran?tab=riwayat'], 'pencairan' => ['Pencairan tabungan', 'simpanan/pencairan'], 'pinjaman' => ['Pinjaman', 'pinjaman/persetujuan'],
        'angsuran' => ['Pembayaran angsuran', 'pinjaman/angsuran?tab=riwayat'], 'talangan' => ['Talangan', 'pinjaman/talangan?tab=daftar'], 'kas' => ['Kas dan bank', 'kas/penerimaan'],
        'shu' => ['SHU tahunan', 'shu/pengesahan'], 'keluar' => ['Anggota keluar', 'keanggotaan/keluar'],
    ];

    public static function nama(string $kunci): string
    {
        return self::JURNAL[$kunci] ?? ucfirst(str_replace('_', ' ', $kunci));
    }
}
