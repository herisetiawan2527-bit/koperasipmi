<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\RiwayatJenis;
use App\Models\TransaksiSimpanan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Tunggakan simpanan bulanan yang termasuk ekuitas, dihitung dari bulan mulai berlaku atau bulan masuk anggota. */
class TunggakanService
{
    public function aturan(): Collection
    {
        return JenisSimpanan::where(['kategori' => 'ekuitas', 'frekuensi' => 'bulanan', 'aktif' => true])->orderBy('id')->get();
    }

    /** @return Collection<int,array{anggota:Anggota,wajib:string[],bayar:string[],tunggak:string[],total:int}> */
    public function hitung(JenisSimpanan $j, string $sampai): Collection
    {
        $kunci = TransaksiSimpanan::where('jenis_simpanan_id', $j->id)->whereNotNull('kunci_setoran')->pluck('kunci_setoran')->flip();

        $riwayat = RiwayatJenis::orderBy('tanggal')->orderBy('id')->get()->groupBy('anggota_id');

        return Anggota::where(['status' => 'Aktif', 'jenis' => 'Aktif'])->orderBy('nama')->get()->map(function ($a) use ($j, $sampai, $kunci, $riwayat) {
            $wajib = [];
            for ($b = Carbon::parse(max($j->berlaku_mulai, $a->tanggal_masuk))->startOfMonth(); $b->format('Y-m') <= $sampai; $b->addMonth()) {
                // Bulan-bulan saat ia menjadi Penabung tidak diwajibkan. Bulan peralihannya mengikuti jenis di akhir bulan.
                if ($this->jenisPada($a, $riwayat[$a->id] ?? collect(), $b->copy()->endOfMonth()->toDateString()) === 'Aktif') {
                    $wajib[] = $b->format('Y-m');
                }
            }
            $bayar = array_values(array_filter($wajib, fn ($p) => isset($kunci["{$a->id}:{$j->id}:$p"])));
            $tunggak = array_values(array_diff($wajib, $bayar));

            return ['anggota' => $a, 'wajib' => $wajib, 'bayar' => $bayar, 'tunggak' => $tunggak, 'total' => count($tunggak) * $j->nominal];
        });
    }

    private function jenisPada(Anggota $a, Collection $riwayat, string $tanggal): string
    {
        return $riwayat->first(fn ($r) => $r->tanggal > $tanggal)?->jenis_lama ?? $a->jenis;
    }
}
