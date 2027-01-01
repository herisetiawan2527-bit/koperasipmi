<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Menyimpan logo dan tanda tangan. PNG transparan diratakan ke latar putih, karena pembuat PDF tanpa ekstensi GD tidak bisa membacanya. */
class Gambar
{
    private const MAKS_SISI = 2000;

    public static function simpan(UploadedFile $f, string $map): string
    {
        $isi = $f->getContent();
        if (! str_starts_with($isi, "\x89PNG")) {
            return $f->store($map, 'local');
        }
        $nama = "$map/".pathinfo($f->hashName(), PATHINFO_FILENAME).'.png';
        Storage::disk('local')->put($nama, self::rata($isi));

        return $nama;
    }

    public static function rata(string $png): string
    {
        $data = $lain = '';
        $kepala = null;
        for ($i = 8, $n = strlen($png); $i + 12 <= $n; $i += 12 + $besar) {
            $besar = unpack('N', $png, $i)[1];
            $jenis = substr($png, $i + 4, 4);
            $isi = substr($png, $i + 8, $besar);
            match ($jenis) {
                'IHDR' => $kepala = unpack('Nlebar/Ntinggi/Cbit/Cwarna/Cpadat/Csaring/Cjalin', $isi),
                'IDAT' => $data .= $isi,
                'gAMA', 'sRGB' => $lain .= self::potong($jenis, $isi),
                default => null,
            };
        }
        Ditolak::bila(! $kepala || $data === '', 'Gambar PNG rusak. Simpan ulang lalu unggah kembali.');
        ['lebar' => $w, 'tinggi' => $h, 'bit' => $bit, 'warna' => $warna, 'jalin' => $jalin] = $kepala;
        Ditolak::bila($w < 1 || $h < 1 || $w > self::MAKS_SISI || $h > self::MAKS_SISI, 'Ukuran gambar paling besar '.self::MAKS_SISI.' x '.self::MAKS_SISI.' piksel.');
        if ($warna !== 4 && $warna !== 6) {
            return $png;
        }
        Ditolak::bila($bit !== 8 || $jalin !== 0, 'PNG ini memakai format 16-bit atau interlaced. Simpan ulang sebagai PNG biasa atau JPG.');
        $ch = $warna === 6 ? 4 : 2;
        $baris = $w * $ch;
        $mentah = @zlib_decode($data, $h * ($baris + 1) + 1);
        Ditolak::bila($mentah === false || strlen($mentah) < $h * ($baris + 1), 'Gambar PNG rusak. Simpan ulang lalu unggah kembali.');
        $atas = array_fill(0, $baris, 0);
        $hasil = '';
        for ($y = 0, $p = 0; $y < $h; $y++, $p += $baris + 1) {
            $s = ord($mentah[$p]);
            $kini = array_values(unpack('C*', substr($mentah, $p + 1, $baris)));
            for ($x = 0; $s && $x < $baris; $x++) {
                $a = $x >= $ch ? $kini[$x - $ch] : 0;
                $b = $atas[$x];
                $kini[$x] = ($kini[$x] + match ($s) {
                    1 => $a, 2 => $b, 3 => ($a + $b) >> 1, 4 => self::paeth($a, $b, $x >= $ch ? $atas[$x - $ch] : 0), default => 0,
                }) & 255;
            }
            $rgb = [0];
            for ($x = 0; $x < $baris; $x += $ch) {
                $t = $kini[$x + $ch - 1];
                foreach ($ch === 4 ? [0, 1, 2] : [0, 0, 0] as $k) {
                    $rgb[] = intdiv($kini[$x + $k] * $t + 255 * (255 - $t) + 127, 255);
                }
            }
            $hasil .= pack('C*', ...$rgb);
            $atas = $kini;
        }

        return "\x89PNG\r\n\x1a\n".self::potong('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$lain.self::potong('IDAT', gzcompress($hasil)).self::potong('IEND', '');
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        [$pa, $pb, $pc] = [abs($b - $c), abs($a - $c), abs($a + $b - 2 * $c)];

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    private static function potong(string $jenis, string $isi): string
    {
        return pack('N', strlen($isi)).$jenis.$isi.pack('N', crc32($jenis.$isi));
    }
}
