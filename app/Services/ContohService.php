<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\Jurnal;
use App\Models\UnitKerja;
use App\Support\Ditolak;
use Closure;
use Illuminate\Support\Carbon;

/** Data contoh selama satu tahun untuk mencoba aplikasi. Semua nama dan angka rekaan, dan dibuat lewat layanan yang sama dengan transaksi asli. */
class ContohService
{
    private const NAMA = ['Sari Wulandari', 'Bagus Prasetyo', 'Dwi Lestari', 'Rahmat Hidayat', 'Nur Aini', 'Agus Setyawan', 'Fitri Handayani', 'Yoga Pratama', 'Endah Kusuma', 'Teguh Santoso', 'Maya Anggraini', 'Slamet Riyadi'];

    /** @return Anggota[] */
    public function anggota(): array
    {
        Ditolak::bila(Jurnal::exists() || Anggota::exists(), 'Data contoh hanya bisa diisi selama belum ada anggota dan transaksi.');
        $unit = UnitKerja::orderBy('urutan')->pluck('id')->all();

        return array_map(fn ($n, $i) => Anggota::create(['nomor' => sprintf('CTH-%04d', $i + 1), 'nama' => $n, 'jenis' => $i >= 10 ? 'Penabung' : 'Aktif', 'status' => 'Aktif', 'unit_kerja_id' => $unit ? $unit[$i % count($unit)] : null, 'alamat' => 'Banyumas', 'contoh' => true,
            'tanggal_masuk' => now()->startOfMonth()->subMonthsNoOverflow(11)->toDateString()]), self::NAMA, array_keys(self::NAMA));
    }

    /**
     * @param  Anggota[]  $a
     * @param  ?Closure(string):mixed  $jadi  berganti pelaku menurut peran; kosong berarti semua dicatat atas nama pengguna yang sedang masuk
     */
    public function transaksi(array $a, ?Closure $jadi = null): void
    {
        $jadi ??= fn () => null;
        $akhir = Carbon::today();
        $awal = $akhir->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $tgl = fn (int $bulan, int $hari) => min($awal->copy()->addMonthsNoOverflow($bulan)->addDays($hari - 1), $akhir)->toDateString();
        [$kas, $simpanan, $pinjaman, $talangan, $keluar] = [app(KasService::class), app(SimpananService::class), app(PinjamanService::class), app(TalanganService::class), app(KeluarService::class)];

        $jadi('super_admin');
        $kas->catat('penerimaan', $tgl(0, 1), '1102', '3103', 180_000_000, 'Hibah modal awal koperasi');
        $kas->catat('tarik_bank', $tgl(0, 1), null, null, 6_000_000, 'Isi kas tunai');
        $jenis = JenisSimpanan::pluck('id', 'kode');
        $jadi('bendahara');
        $aktif = array_slice($a, 0, 10);
        $semua = fn ($daftar, $n) => array_fill_keys(array_map(fn ($x) => $x->id, $daftar), $n);
        $simpanan->setor($jenis['wajib'], $semua($aktif, 10_000), $tgl(0, 2), null, '1102');
        for ($m = 0; $m < 12; $m++) {
            $simpanan->setor($jenis['pokok'], $semua($aktif, 100_000), $tgl($m, 3), $awal->copy()->addMonthsNoOverflow($m)->format('Y-m'), '1102');
            $simpanan->setor($jenis['hari_raya'], $semua($a, 50_000), $tgl($m, 3), $awal->copy()->addMonthsNoOverflow($m)->format('Y-m'), '1102');
        }

        $pinjam = function (Anggota $o, int $pokok, int $tenor, int $bulan, int $bayar) use ($jadi, $pinjaman, $tgl) {
            $jadi('petugas');
            $p = $pinjaman->ajukan($o->id, $pokok, $tenor, $tgl($bulan, 5), '1102', 'Kebutuhan keluarga');
            $jadi('ketua');
            $pinjaman->putuskan($p->id, true, null, $tgl($bulan, 6));
            $jadi('bendahara');
            $pinjaman->cairkan($p->id, $tgl($bulan, 7), '1102');
            foreach ($p->jadwal()->where('jatuh_tempo', '<=', hari_ini())->limit($bayar)->get() as $j) {
                $pinjaman->angsur([$p->id => $j->ke], $j->jatuh_tempo, '1102');
            }

            return $p;
        };
        $pinjam($a[0], 24_000_000, 24, 0, 11);
        $pinjam($a[1], 36_000_000, 36, 0, 11);
        $pinjam($a[2], 12_000_000, 12, 1, 10);
        $pinjam($a[3], 15_000_000, 30, 2, 6); // sengaja menunggak
        $pinjam($a[4], 6_000_000, 6, 3, 6);
        $pinjam($a[5], 20_000_000, 40, 4, 7);

        $jadi('petugas');
        $pinjaman->ajukan($a[6]->id, 10_000_000, 20, $tgl(11, 10), '1102', 'Renovasi rumah');
        $pinjaman->ajukanTopup($a[1]->pinjaman()->sole()->id, 50_000_000, 72, $akhir->toDateString(), '1102', 'Biaya sekolah');
        $t = $talangan->ajukan($a[7]->id, 1_000_000, $tgl(9, 5), '1102', 'Berobat');
        $talangan->ajukan($a[8]->id, 500_000, $tgl(11, 12), '1102', 'Perbaikan motor');
        $jadi('ketua');
        $talangan->putuskan($t->id, true, null, $tgl(9, 6));
        $jadi('bendahara');
        $talangan->cairkan($t->id, $tgl(9, 6), '1102');
        $jadi('super_admin');
        foreach (range(0, 11) as $m) {
            $k = $kas->catat('pengeluaran', $tgl($m, 20), '1101', '5102', 150_000 + 25_000 * ($m % 4), 'ATK dan fotokopi');
            $kas->putuskan($k->id, true);
        }
        $kas->catat('bunga_bank', $tgl(5, 28), null, null, 320_000, 'Bunga tabungan bank');
        $kas->catat('pajak_bank', $tgl(5, 28), null, null, 64_000, 'Pajak bunga tabungan bank');
        $jadi('petugas');
        $kas->catat('pengeluaran', $tgl(11, 15), '1101', '5101', 750_000, 'Konsumsi persiapan RAT');
        $keluar->ajukan($a[9]->id, $akhir->toDateString(), 'Pindah tugas');
    }
}
