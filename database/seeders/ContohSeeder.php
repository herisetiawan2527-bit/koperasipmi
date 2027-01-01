<?php

namespace Database\Seeders;

use App\Models\Anggota;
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
        $orang = [];
        foreach (['super_admin' => 'Admin Contoh', 'ketua' => 'Suryadi Pranoto', 'bendahara' => 'Laras Kinanti', 'petugas' => 'Ilham Ramadhan', 'pengawas' => 'Endang Sulistyowati', 'anggota' => 'Retno Palupi'] as $p => $n) {
            $orang[$p] = User::firstOrCreate(['username' => str_replace('super_', '', $p)], ['name' => $n, 'password' => $sandi, 'peran_id' => $p, 'aktif' => true]);
        }
        foreach (['Ketua' => 'Suryadi Pranoto', 'Bendahara' => 'Laras Kinanti', 'Pengawas' => 'Endang Sulistyowati'] as $j => $n) {
            Pengurus::firstOrCreate(['nama' => $n, 'jabatan' => $j], ['mulai' => '2024-01-01', 'selesai' => '2028-12-31', 'urutan' => Pengurus::count() + 1]);
        }
        $contoh->isi(fn (string $p) => Auth::setUser($orang[$p]));
        $orang['anggota']->update(['anggota_id' => Anggota::where('nama', 'Retno Palupi')->value('id')]);
        Auth::forgetUser();
    }
}
