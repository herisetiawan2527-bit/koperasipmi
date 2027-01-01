<?php

namespace App\Support;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\JenisSimpanan;
use App\Services\Buku;
use Closure;

/** Penyusun kolom isian untuk jendela dialog, supaya semua formulir tampil seragam. */
final class Isian
{
    private static function buat(string $tipe, string $nama, string $label, mixed $nilai = null, array $lain = []): array
    {
        return ['tipe' => $tipe, 'nama' => $nama, 'label' => $label, 'nilai' => $nilai, 'ket' => null, 'wajib' => true, ...$lain];
    }

    public static function uang(string $nama, string $label, ?int $nilai = null, ?string $ket = null, bool $wajib = true): array
    {
        return self::buat('uang', $nama, $label, $nilai, compact('ket', 'wajib'));
    }

    public static function teks(string $nama, string $label, ?string $nilai = null, ?string $ket = null, bool $wajib = true, string $jenis = 'text', ?string $contoh = null): array
    {
        return self::buat('teks', $nama, $label, $nilai, compact('ket', 'wajib', 'jenis', 'contoh'));
    }

    public static function angka(string $nama, string $label, int|float|null $nilai, int $min, int $maks, ?string $ket = null, string $langkah = '1'): array
    {
        return self::buat('angka', $nama, $label, $nilai, compact('min', 'maks', 'ket', 'langkah'));
    }

    public static function tanggal(string $nama = 'tanggal', string $label = 'Tanggal', ?string $nilai = null, ?string $ket = null, ?string $maks = '-'): array
    {
        return self::buat('tanggal', $nama, $label, $nilai ?? hari_ini(), ['ket' => $ket, 'maks' => $maks === '-' ? hari_ini() : $maks]);
    }

    public static function pilih(string $nama, string $label, iterable $pilihan, mixed $nilai = null, ?string $kosong = null, ?string $ket = null, bool $wajib = true): array
    {
        return self::buat('pilih', $nama, $label, $nilai, ['pilihan' => collect($pilihan)->all(), 'kosong' => $kosong, 'ket' => $ket, 'wajib' => $wajib]);
    }

    public static function area(string $nama, string $label, ?string $nilai = null, bool $wajib = true, ?string $ket = null): array
    {
        return self::buat('area', $nama, $label, $nilai, compact('wajib', 'ket'));
    }

    public static function centang(string $nama, string $label, bool $nilai = false, bool $wajib = false): array
    {
        return self::buat('centang', $nama, $label, $nilai, compact('wajib'));
    }

    public static function berkas(string $nama, string $label, string $terima, ?string $ket = null, bool $wajib = false): array
    {
        return self::buat('berkas', $nama, $label, null, compact('terima', 'ket', 'wajib'));
    }

    /** Akun kas dan bank beserta saldonya saat ini. Bank utama dipilih lebih dulu. */
    public static function kas(string $label = 'Akun kas atau bank', ?string $nilai = null, string $nama = 'akun'): array
    {
        return self::pilih($nama, $label, self::daftarKas(), $nilai ?? KodeAkun::BANK);
    }

    public static function daftarKas(): array
    {
        $buku = app(Buku::class);

        return Akun::whereIn('kode', KodeAkun::kas())->orderBy('kode')->get()
            ->mapWithKeys(fn ($a) => [$a->kode => "{$a->kode} - {$a->nama} (Saldo ".rp($buku->saldo($a->kode)).')'])->all();
    }

    public static function sembunyi(string $nama, mixed $nilai): array
    {
        return self::buat('sembunyi', $nama, '', $nilai);
    }

    /** Pencarian untuk pilihan selain anggota, misalnya pinjaman berjalan. Isi: [[id, judul, keterangan], ...]. */
    public static function cari(string $nama, string $label, array $pilihan, ?int $terpilih = null, string $contoh = 'Ketik untuk mencari'): array
    {
        return self::buat('anggota', $nama, $label, $terpilih, ['pilihan' => $pilihan, 'contoh' => $contoh]);
    }

    public static function alasan(string $label = 'Alasan', ?string $contoh = 'Paling sedikit 3 karakter'): array
    {
        return self::teks('alasan', $label, contoh: $contoh);
    }

    public static function tabungan(string $label = 'Tabungan tujuan', bool $wajib = true): array
    {
        return self::pilih('tabungan', $label, JenisSimpanan::where(['kategori' => 'kewajiban', 'aktif' => true])->get()->mapWithKeys(fn ($j) => [$j->id => "{$j->nama} ({$j->akun_kode})"]), wajib: $wajib);
    }

    /** Pencarian nama. Tidak pernah memilih siapa pun secara otomatis, agar tidak salah orang. */
    public static function anggota(?Closure $saring = null, ?int $terpilih = null): array
    {
        $daftar = Anggota::where('status', 'Aktif')->whereNotIn('id', AnggotaKeluar::whereIn('status', AnggotaKeluar::TERBUKA)->select('anggota_id'))
            ->when($saring, $saring)->orderBy('nama')->with('unit')->get()->map(fn ($a) => [$a->id, $a->nama, "{$a->nomor}, {$a->jenis}".($a->unit ? ", {$a->unit->nama}" : '')])->all();

        return self::buat('anggota', 'anggota_id', 'Anggota', $terpilih, ['pilihan' => $daftar]);
    }
}
