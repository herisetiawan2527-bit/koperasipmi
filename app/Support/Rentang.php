<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Periode laporan beserta pembandingnya: bulan sebelumnya, tahun sebelumnya, atau rentang yang sama panjang. */
final readonly class Rentang
{
    public function __construct(
        public string $mode, public string $dari, public string $sampai, public string $duluDari, public string $duluSampai, public string $label, public string $labelDulu, public string $kunci,
    ) {}

    public static function dari(array $f): self
    {
        $mode = in_array($f['mode'] ?? '', ['bulan', 'tahun', 'tanggal'], true) ? $f['mode'] : 'bulan';
        if ($mode === 'bulan') {
            $b = Carbon::parse((preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($f['bulan'] ?? '')) ? $f['bulan'] : substr(hari_ini(), 0, 7)).'-01');
            $d = $b->copy()->subMonth();

            return new self($mode, $b->toDateString(), $b->copy()->endOfMonth()->toDateString(), $d->toDateString(), $d->copy()->endOfMonth()->toDateString(), $b->translatedFormat('F Y'), $d->translatedFormat('F Y'), $b->format('Y-m'));
        }
        if ($mode === 'tahun') {
            $t = (int) ($f['tahun'] ?? 0) ?: (int) substr(hari_ini(), 0, 4);
            $s = $t - 1;

            return new self($mode, "$t-01-01", "$t-12-31", "$s-01-01", "$s-12-31", "Tahun $t", "Tahun $s", (string) $t);
        }
        $a = Carbon::parse($f['dari'] ?? substr(hari_ini(), 0, 7).'-01');
        $z = Carbon::parse($f['sampai'] ?? hari_ini());
        Ditolak::bila($a > $z, 'Tanggal awal harus sebelum tanggal akhir.');
        $dz = $a->copy()->subDay();
        $da = $dz->copy()->subDays((int) $a->diffInDays($z));
        $l = fn ($x, $y) => $x->translatedFormat('j M Y').' s.d. '.$y->translatedFormat('j M Y');

        return new self($mode, $a->toDateString(), $z->toDateString(), $da->toDateString(), $dz->toDateString(), $l($a, $z), $l($da, $dz), "{$a->toDateString()}_{$z->toDateString()}");
    }
}
