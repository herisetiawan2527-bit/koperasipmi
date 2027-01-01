<?php

namespace App\Support;

use App\Models\User;
use App\Services\LaporanService;

/** Menu yang boleh dilihat seorang pengguna, sesuai izin dan cakupan perannya. */
final class Menu
{
    /** @return array<string,array{0:string,1:string,2:array<string,string>}> [kunci => [judul, ikon, [alamat => judul]]] */
    public static function untuk(User $u): array
    {
        $hasil = [];
        foreach (config('menu') as $kunci => [$judul, $ikon, $isi]) {
            $boleh = [];
            foreach ($isi as $alamat => $m) {
                if ($u->boleh($m[1].'.lihat') && (! ($m[2] ?? false) || $u->superAdmin())) {
                    $boleh[$alamat] = $m[0];
                }
            }
            // Penabung tidak meminjam, jadi menu pinjaman tidak ditampilkan untuk akun miliknya.
            if ($boleh && ! ($kunci === 'pinjaman' && $u->hanyaSendiri() && $u->anggota?->jenis === 'Penabung')) {
                $hasil[$kunci] = [$judul, $ikon, $boleh];
            }
        }

        return $hasil;
    }

    /** Judul grup dan submenu dari alamat yang sedang dibuka. */
    public static function posisi(string $alamat): array
    {
        [$grup, $anak] = [...explode('/', $alamat), '', ''];
        if ($grup === 'laporan') {
            return [$grup, 'Laporan', $anak === 'anggaran' ? 'Isi anggaran' : (LaporanService::daftar()[$anak][0] ?? 'Semua laporan')];
        }
        $m = config("menu.$grup");

        return $m && isset($m[2]["$grup/$anak"]) ? [$grup, $m[0], $m[2]["$grup/$anak"][0]] : [null, null, null];
    }
}
