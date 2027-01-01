<?php

namespace Database\Seeders;

use App\Models\Akun;
use App\Models\JenisSimpanan;
use App\Models\Peran;
use App\Models\UnitKerja;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Data awal wajib. Aman dijalankan berulang: isi yang sudah ada tidak ditimpa. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('nomor_dokumen')->insertOrIgnore(['kunci' => 'buku', 'terakhir' => 0]);
        foreach (config('izin.peran') as $id => [$nama, $deskripsi, $cakupan, $izin]) {
            Peran::firstOrCreate(['id' => $id], ['nama' => $nama, 'deskripsi' => $deskripsi, 'cakupan' => $cakupan, 'izin' => $izin, 'bawaan' => true]);
        }
        foreach (config('coa.akun') as $kode => [$nama, $pos, $keterangan]) {
            Akun::firstOrCreate(['kode' => (string) $kode], [...Akun::sifat($pos), 'nama' => $nama, 'keterangan' => $keterangan, 'bawaan' => true]);
        }
        $n = config('koperasi.simpanan');
        foreach ([
            ['pokok', 'Simpanan Pokok', '3101', 'ekuitas', 'bulanan', true], ['wajib', 'Simpanan Wajib', '3102', 'ekuitas', 'sekali', true],
            ['hari_raya', 'Tabungan Hari Raya', '2101', 'kewajiban', 'bulanan', false], ['pendidikan', 'Tabungan Pendidikan', '2102', 'kewajiban', 'bulanan', false],
        ] as [$kode, $nama, $a, $kategori, $frekuensi, $aktif]) {
            JenisSimpanan::firstOrCreate(['kode' => $kode], [
                'nama' => $nama, 'akun_kode' => $a, 'kategori' => $kategori, 'frekuensi' => $frekuensi, 'nominal' => $n[$kode],
                'berlaku_mulai' => config('koperasi.aturan.berlaku_mulai'), 'hanya_aktif' => $aktif, 'bawaan' => true,
            ]);
        }
        foreach (['Markas PMI Kabupaten Banyumas', 'UDD PMI Kabupaten Banyumas', 'Klinik Pratama PMI Banyumas', 'Unit Ambulans dan Posko', 'Pengurus PMI Kabupaten Banyumas', 'Relawan dan Tenaga Harian', 'Lainnya'] as $i => $u) {
            UnitKerja::firstOrCreate(['nama' => $u], ['urutan' => $i + 1]);
        }
    }
}
