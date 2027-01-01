<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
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

        return Anggota::where(['status' => 'Aktif', 'jenis' => 'Aktif'])->orderBy('nama')->get()->map(function ($a) use ($j, $sampai, $kunci) {
            $wajib = [];
            for ($b = Carbon::parse(max($j->berlaku_mulai, $a->tanggal_masuk))->startOfMonth(); $b->format('Y-m') <= $sampai; $b->addMonth()) {
                $wajib[] = $b->format('Y-m');
            }
            $bayar = array_values(array_filter($wajib, fn ($p) => isset($kunci["{$a->id}:{$j->id}:$p"])));
            $tunggak = array_values(array_diff($wajib, $bayar));

            return ['anggota' => $a, 'wajib' => $wajib, 'bayar' => $bayar, 'tunggak' => $tunggak, 'total' => count($tunggak) * $j->nominal];
        });
    }
}
