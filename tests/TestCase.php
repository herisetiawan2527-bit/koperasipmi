<?php

namespace Tests;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\Pinjaman;
use App\Models\User;
use App\Services\Pemeriksa;
use App\Services\PinjamanService;
use App\Services\SimpananService;
use App\Support\Ditolak;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 10:00:00');
    }

    protected function sebagai(string $peran, ?Anggota $a = null): User
    {
        $u = User::firstOrCreate(['email' => $peran.($a?->id).'@uji.test'], ['name' => ucfirst($peran), 'password' => 'rahasia-sekali', 'peran_id' => $peran, 'anggota_id' => $a?->id, 'aktif' => true]);
        Auth::setUser($u->fresh());

        return $u;
    }

    protected function anggota(string $nama, string $jenis = 'Aktif', string $masuk = '2024-12-01'): Anggota
    {
        static $n = 0;

        return Anggota::create(['nomor' => 'U'.++$n, 'nama' => $nama, 'jenis' => $jenis, 'status' => 'Aktif', 'tanggal_masuk' => $masuk]);
    }

    protected function jenis(string $kode): int
    {
        return JenisSimpanan::where('kode', $kode)->value('id');
    }

    protected function setor(Anggota $a, string $jenis, int $nominal, string $tanggal): void
    {
        $this->sebagai('bendahara');
        app(SimpananService::class)->setor($this->jenis($jenis), [$a->id => $nominal], $tanggal, null, '1102');
    }

    protected function pinjam(Anggota $a, int $pokok, int $tenor, string $tanggal): Pinjaman
    {
        $s = app(PinjamanService::class);
        $this->sebagai('petugas');
        $p = $s->ajukan($a->id, $pokok, $tenor, $tanggal, '1102', 'Uji');
        $this->sebagai('ketua');
        $s->putuskan($p->id, true, null, $tanggal);
        $this->sebagai('bendahara');
        $s->cairkan($p->id, $tanggal, '1102');

        return $p->fresh();
    }

    /** Membayar beberapa angsuran, masing-masing pada tanggal jatuh temponya. */
    protected function angsur(Pinjaman $p, int $kali): void
    {
        $this->sebagai('bendahara');
        for ($i = 0; $i < $kali; $i++) {
            $j = $p->jadwal()->where('status', 'belum')->first();
            app(PinjamanService::class)->angsur([$p->id => $j->ke], $j->jatuh_tempo, '1102');
        }
    }

    protected function ditolak(string $pola, Closure $kerja): void
    {
        try {
            $kerja();
        } catch (Ditolak $e) {
            $this->assertMatchesRegularExpression($pola, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: $pola");
    }

    protected function bukuCocok(): void
    {
        $this->assertSame([], app(Pemeriksa::class)->periksa());
    }
}
