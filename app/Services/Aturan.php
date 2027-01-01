<?php

namespace App\Services;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\DB;

/** Pengaturan dari database, dengan config/koperasi.php sebagai nilai awal. */
class Aturan
{
    private array $simpanan = [];

    public function grup(string $kunci): array
    {
        return $this->simpanan[$kunci] ??= array_replace(config("koperasi.$kunci"), Pengaturan::find($kunci)?->nilai ?? []);
    }

    public function get(string $nama): int|float
    {
        return $this->grup('aturan')[$nama];
    }

    public function simpan(string $kunci, array $nilai): void
    {
        Pengaturan::updateOrCreate(['kunci' => $kunci], ['nilai' => array_replace($this->grup($kunci), $nilai)]);
        unset($this->simpanan[$kunci]);
    }

    /** Pengaturan khusus tahun itu bila ada, jika tidak memakai nilai umum. */
    public function persenShu(?int $tahun = null): array
    {
        if ($tahun && ($s = DB::table('shu_pengaturan')->where('tahun', $tahun)->first())) {
            return array_map(floatval(...), array_intersect_key((array) $s, array_flip(['pengurus', 'souvenir', 'cadangan', 'anggota', 'modal', 'jasa'])));
        }
        $a = $this->grup('aturan');

        return ['pengurus' => $a['shu_pengurus'], 'souvenir' => $a['shu_souvenir'], 'cadangan' => $a['shu_cadangan'], 'anggota' => $a['shu_anggota'], 'modal' => $a['shu_modal'], 'jasa' => $a['shu_jasa']];
    }
}
