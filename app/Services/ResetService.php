<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\User;
use App\Support\Ditolak;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Mengosongkan transaksi setelah masa percobaan. Pengguna, peran, daftar akun, nominal tabungan per anggota, pengurus, kop, dan log aktivitas tetap ada. */
class ResetService
{
    private const TABEL = [
        'jadwal_angsuran', 'pembayaran_pinjaman', 'topup', 'pembayaran_talangan', 'talangan', 'pinjaman', 'pencairan_item', 'pencairan', 'transaksi_simpanan', 'transaksi_kas', 'rekonsiliasi',
        'periode_tutup', 'shu_rincian', 'shu_tahunan', 'catatan_laporan', 'anggaran', 'anggota_keluar', 'saldo_awal', 'jurnal_baris', 'jurnal',
    ];

    public function __construct(private Buku $buku) {}

    public function banyakContoh(): int
    {
        return Anggota::where('contoh', true)->count();
    }

    public function jalankan(bool $hapusContoh): int
    {
        $n = $this->buku->transaksi(function () use ($hapusContoh) {
            Ditolak::bila(! $this->buku->pelaku()->superAdmin(), 'Hanya Super Admin yang bisa mengosongkan transaksi.');
            $n = 0;
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach (self::TABEL as $t) {
                    $n += DB::table($t)->delete();
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
            DB::table('nomor_dokumen')->where('kunci', '<>', 'buku')->where('kunci', 'not like', 'anggota-%')->delete();
            // Tanpa catatan transaksi, anggota yang pernah keluar kembali aktif supaya bisa dicatat ulang.
            Anggota::where('status', 'Keluar')->update(['status' => 'Aktif', 'tanggal_keluar' => null]);
            if ($hapusContoh) {
                $id = Anggota::where('contoh', true)->pluck('id');
                User::whereIn('anggota_id', $id)->update(['anggota_id' => null]);
                $n += Anggota::whereIn('id', $id)->delete();
            }
            $this->buku->catat('pengaturan', "Mereset seluruh transaksi ke nol, $n baris data dihapus".($hapusContoh ? ' termasuk anggota contoh.' : '.'));

            return $n;
        });
        Storage::disk('local')->deleteDirectory('bukti');

        return $n;
    }

    /** Data contoh hanya boleh dihapus sekaligus bila belum tercampur dengan transaksi anggota sungguhan. */
    public function hapusContoh(): int
    {
        $asli = Anggota::where('contoh', false)->select('id');
        foreach (['transaksi_simpanan', 'pinjaman', 'talangan', 'anggota_keluar'] as $t) {
            Ditolak::bila(DB::table($t)->whereIn('anggota_id', $asli)->exists(), 'Sudah ada transaksi anggota sungguhan, jadi data contoh tidak bisa dihapus otomatis. Batalkan transaksi contoh satu per satu, atau pakai Reset transaksi.');
        }

        return $this->jalankan(true);
    }
}
