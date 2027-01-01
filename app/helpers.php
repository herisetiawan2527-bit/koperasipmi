<?php

use Illuminate\Support\Carbon;

function rp(int|float|string|null $n): string
{
    $n = (int) round((float) $n);

    return ($n < 0 ? '-' : '').'Rp'.number_format(abs($n), 0, ',', '.');
}

function tgl(?string $t, string $format = 'j M Y'): string
{
    return $t ? Carbon::parse($t)->translatedFormat($format) : '-';
}

function hari_ini(): string
{
    return now()->toDateString();
}

/** "1.250.000", "Rp1.250.000", atau "1.250.000,00" menjadi 1250000. */
function angka(mixed $v): int
{
    return is_int($v) ? $v : (int) preg_replace('/\D/', '', preg_replace('/,\d{0,2}$/', '', trim((string) $v)));
}
