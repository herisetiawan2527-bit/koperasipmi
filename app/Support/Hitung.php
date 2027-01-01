<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Seluruh rumus uang. Tidak menyentuh database, sehingga mudah diuji dan sama untuk simulasi maupun transaksi. */
final class Hitung
{
    /** Pokok dibulatkan ke atas ke Rp100, jasa tetap dari pokok awal, angsuran terakhir menyesuaikan sisa. */
    public static function angsuran(int $pokok, int $tenor, float $jasaPersen, int $bulatKe = 100): array
    {
        $jasa = (int) round($pokok * $jasaPersen / 100);
        $bulanan = min($pokok, (int) (ceil($pokok / $tenor / $bulatKe) * $bulatKe));
        $jadwal = [];
        $sisa = $pokok;
        for ($ke = 1; $ke <= $tenor; $ke++) {
            $bagian = $ke === $tenor ? $sisa : min($bulanan, $sisa);
            $sisa -= $bagian;
            $jadwal[] = ['ke' => $ke, 'pokok' => $bagian, 'jasa' => $jasa, 'sisa_sesudah' => $sisa];
        }

        return [
            'pokok_bulanan' => $bulanan,
            'jasa_bulanan' => $jasa,
            'normal' => $jadwal[0]['pokok'] + $jasa,
            'terakhir' => $jadwal[$tenor - 1]['pokok'] + $jasa,
            'total' => $pokok + $jasa * $tenor,
            'jadwal' => $jadwal,
        ];
    }

    public static function jatuhTempo(string $tanggalCair, int $ke): string
    {
        return Carbon::parse($tanggalCair)->addMonthsNoOverflow($ke)->toDateString();
    }

    /** Sisa pokok + jasa bulanan x (max(0, separuh tenor dibulatkan ke atas - angsuran dibayar) + 1). */
    public static function pelunasan(int $sisaPokok, int $jasaBulanan, int $tenor, int $dibayar): array
    {
        $kali = max(0, (int) ceil($tenor / 2) - $dibayar) + 1;

        return ['pokok' => $sisaPokok, 'kali' => $kali, 'jasa' => $jasaBulanan * $kali, 'total' => $sisaPokok + $jasaBulanan * $kali];
    }

    /** Jasa satu kali, ditambah satu kali lagi untuk setiap 30 hari keterlambatan yang dimulai. */
    public static function talangan(int $nominal, float $jasaPersen, ?string $jatuhTempo, string $tanggal, int $pokokDibayar = 0, int $jasaDibayar = 0): array
    {
        $telat = $jatuhTempo ? max(0, (int) Carbon::parse($jatuhTempo)->diffInDays(Carbon::parse($tanggal), false)) : 0;
        $jasaPenuh = (int) round($nominal * $jasaPersen / 100 * (1 + (int) ceil($telat / 30)));
        $pokok = $nominal - $pokokDibayar;
        $jasa = max(0, $jasaPenuh - $jasaDibayar);

        return ['telat' => $telat, 'periode' => 1 + (int) ceil($telat / 30), 'pokok' => $pokok, 'jasa' => $jasa, 'total' => $pokok + $jasa];
    }

    /**
     * @param  array{jasa:int,bunga:int,lain:int,beban:int,keluar:int}  $dasar
     * @param  array{pengurus:float,souvenir:float,cadangan:float,anggota:float,modal:float,jasa:float}  $persen
     * @param  array<int,array{anggota_id:int,modal:int,jasa:int}>  $peserta
     */
    public static function shu(array $dasar, array $persen, array $peserta, ?int $totalModal = null, ?int $totalJasa = null): array
    {
        $alokasi = $persen['pengurus'] + $persen['souvenir'] + $persen['cadangan'] + $persen['anggota'];
        Ditolak::bila(abs($alokasi - 100) > 0.0001, "Jumlah persentase alokasi SHU harus 100%, sekarang {$alokasi}%.");
        Ditolak::bila(abs($persen['modal'] + $persen['jasa'] - 100) > 0.0001, 'Porsi modal dan porsi jasa harus berjumlah 100%.');

        $pendapatan = $dasar['jasa'] + $dasar['bunga'] + $dasar['lain'];
        $bersih = $pendapatan - $dasar['beban'] - $dasar['keluar'];
        $totalModal ??= array_sum(array_column($peserta, 'modal'));
        $totalJasa ??= array_sum(array_column($peserta, 'jasa'));
        Ditolak::bila($bersih <= 0, 'Belum ada SHU yang bisa dibagi karena pendapatan belum melebihi beban.');
        Ditolak::bila($persen['jasa'] > 0 && $totalJasa <= 0, 'Belum ada jasa pinjaman dari anggota aktif, jadi bagian jasa tidak bisa dibagi.');
        Ditolak::bila($persen['modal'] > 0 && $totalModal <= 0, 'Belum ada simpanan pokok dan wajib dari anggota aktif.');

        $bagian = fn (float $p): int => (int) round($bersih * $p / 100);
        $anggota = $bagian($persen['anggota']);
        $poolModal = (int) round($anggota * $persen['modal'] / 100);
        $poolJasa = $anggota - $poolModal;
        $rincian = array_map(function (array $p) use ($poolModal, $poolJasa, $totalModal, $totalJasa) {
            $m = $totalModal > 0 ? $p['modal'] / $totalModal * $poolModal : 0;
            $j = $totalJasa > 0 ? $p['jasa'] / $totalJasa * $poolJasa : 0;

            return [...$p, 'shu_modal' => (int) round($m), 'shu_jasa' => (int) round($j), 'nominal' => (int) (round(($m + $j) / 100) * 100)];
        }, array_values($peserta));
        $hasil = ['pengurus' => $bagian($persen['pengurus']), 'souvenir' => $bagian($persen['souvenir']), 'cadangan' => $bagian($persen['cadangan'])];
        $dibagikan = array_sum(array_column($rincian, 'nominal'));

        return [
            'ringkas' => [
                ...array_combine(['pendapatan_jasa', 'pendapatan_bunga', 'pendapatan_lain', 'beban', 'shu_keluar'], array_values([$dasar['jasa'], $dasar['bunga'], $dasar['lain'], $dasar['beban'], $dasar['keluar']])),
                'pendapatan' => $pendapatan, 'bersih' => $bersih, ...$hasil,
                'anggota' => $anggota, 'pool_modal' => $poolModal, 'pool_jasa' => $poolJasa,
                'total_modal' => $totalModal, 'total_jasa' => $totalJasa, 'dibagikan' => $dibagikan,
                'pembulatan' => $bersih - array_sum($hasil) - $dibagikan, 'jumlah' => count($rincian), 'persen' => $persen,
            ],
            'rincian' => $rincian,
        ];
    }
}
