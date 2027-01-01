<?php

namespace Database\Seeders;

use App\Models\Pengurus;
use App\Models\User;
use App\Services\ContohService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Data contoh beserta satu akun untuk setiap peran: php artisan db:seed --class=ContohSeeder
 * Menolak jalan bila sudah ada anggota atau transaksi, supaya tidak tercampur data asli.
 */
class ContohSeeder extends Seeder
{
    public function run(ContohService $contoh): void
    {
        $sandi = env('CONTOH_PASSWORD') ?: throw new RuntimeException('Isi CONTOH_PASSWORD (sandi semua akun contoh) sebelum mengisi data contoh.');
        $a = $contoh->anggota();
        $orang = [];
        foreach (['super_admin' => 'Admin Contoh', 'ketua' => 'Hartono', 'bendahara' => 'Ratna Dewi', 'petugas' => 'Joko Susilo', 'pengawas' => 'Siti Mariam', 'anggota' => $a[0]->nama] as $p => $n) {
            $u = str_replace('super_', '', $p);
            $orang[$p] = User::firstOrCreate(['username' => $u], ['name' => $n, 'password' => $sandi, 'peran_id' => $p, 'anggota_id' => $p === 'anggota' ? $a[0]->id : null, 'aktif' => true]);
        }
        foreach (['Ketua' => 'Hartono', 'Bendahara' => 'Ratna Dewi', 'Pengawas' => 'Siti Mariam'] as $j => $n) {
            Pengurus::firstOrCreate(['nama' => $n, 'jabatan' => $j], ['mulai' => '2024-01-01', 'selesai' => '2028-12-31', 'urutan' => Pengurus::count() + 1]);
        }
        $contoh->transaksi($a, fn (string $p) => Auth::setUser($orang[$p]));
        Auth::forgetUser();
    }
}
