<?php

namespace Tests\Unit;

use App\Support\Ditolak;
use App\Support\Hitung;
use PHPUnit\Framework\TestCase;

class HitungTest extends TestCase
{
    public function test_angsuran_dibulatkan_dan_yang_terakhir_menyesuaikan(): void
    {
        $h = Hitung::angsuran(50_000_000, 72, 1);
        $this->assertSame([1_194_500, 1_190_500], [$h['normal'], $h['terakhir']]);
        foreach ([[1_000_000, 7], [333_333, 72], [50_000_000, 71], [100_000, 1], [100_000, 72]] as [$pokok, $tenor]) {
            $j = Hitung::angsuran($pokok, $tenor, 1)['jadwal'];
            $this->assertSame($pokok, array_sum(array_column($j, 'pokok')));
            $this->assertSame(0, end($j)['sisa_sesudah']);
            $this->assertGreaterThanOrEqual(0, min(array_column($j, 'pokok')));
        }
    }

    public function test_pelunasan_sesuai_contoh_rancangan(): void
    {
        foreach ([10 => 29_240_000, 18 => 18_360_000, 20 => 16_360_000] as $dibayar => $total) {
            $this->assertSame($total, Hitung::pelunasan(36_000_000 - 1_000_000 * $dibayar, 360_000, 36, $dibayar)['total']);
        }
    }

    public function test_jatuh_tempo_akhir_bulan(): void
    {
        $this->assertSame('2026-02-28', Hitung::jatuhTempo('2026-01-31', 1));
        $this->assertSame('2026-03-31', Hitung::jatuhTempo('2026-01-31', 2));
    }

    public function test_talangan(): void
    {
        $this->assertSame(1_010_000, Hitung::talangan(1_000_000, 1, '2025-03-31', '2025-03-31')['total']);
        $this->assertSame(1_020_000, Hitung::talangan(1_000_000, 1, '2025-03-31', '2025-04-01')['total']);
        $this->assertSame(1_030_000, Hitung::talangan(1_000_000, 1, '2025-03-31', '2025-05-01')['total']);
    }

    public function test_shu_2025_sesuai_laporan(): void
    {
        $persen = ['pengurus' => 15, 'souvenir' => 5, 'cadangan' => 0, 'anggota' => 80, 'modal' => 50, 'jasa' => 50];
        $h = Hitung::shu(['jasa' => 304_052_677, 'bunga' => 0, 'lain' => 0, 'beban' => 6_404_500, 'keluar' => 2_352_200], $persen, [
            ['anggota_id' => 1, 'modal' => 3_000_000, 'jasa' => 1_000_000], ['anggota_id' => 2, 'modal' => 1_000_000, 'jasa' => 0], ['anggota_id' => 3, 'modal' => 7, 'jasa' => 13],
        ])['ringkas'];
        $this->assertSame([295_295_977, 44_294_397, 14_764_799, 236_236_782], [$h['bersih'], $h['pengurus'], $h['souvenir'], $h['anggota']]);
        $this->assertSame($h['bersih'], $h['pengurus'] + $h['souvenir'] + $h['cadangan'] + $h['dibagikan'] + $h['pembulatan']);
        $this->expectException(Ditolak::class);
        Hitung::shu(['jasa' => 1, 'bunga' => 0, 'lain' => 0, 'beban' => 0, 'keluar' => 0], ['anggota' => 81] + $persen, []);
    }
}
