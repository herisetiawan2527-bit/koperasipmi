<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Setiap kolom kode akun kini menunjuk ke tabel akun, dan batas nilai uang dijaga juga oleh database. */
return new class extends Migration
{
    private const AKUN = [
        'transaksi_simpanan' => 'akun_lawan', 'pencairan' => 'akun_kode', 'pinjaman' => 'akun_kode', 'pembayaran_pinjaman' => 'akun_kode', 'topup' => 'akun_kode',
        'talangan' => 'akun_kode', 'pembayaran_talangan' => 'akun_kode', 'anggota_keluar' => 'akun_kode',
    ];

    private const BATAS = [
        'pencairan' => ['cek_pencairan_total', 'total > 0'],
        'pencairan_item' => ['cek_pencairan_item', 'nominal > 0'],
        'transaksi_kas' => ['cek_kas', 'nominal > 0'],
        'topup' => ['cek_topup', 'pokok > 0 AND tenor > 0'],
        'jadwal_angsuran' => ['cek_jadwal', 'pokok >= 0 AND jasa >= 0 AND sisa_sesudah >= 0'],
        'anggota_keluar' => ['cek_keluar', 'bersih = hak - kewajiban AND shu >= 0'],
        'shu_rincian' => ['cek_shu_rincian', 'nominal >= 0'],
    ];

    public function up(): void
    {
        foreach (self::AKUN as $tabel => $kolom) {
            Schema::table($tabel, fn (Blueprint $t) => $t->foreign($kolom)->references('kode')->on('akun')->restrictOnDelete()->cascadeOnUpdate());
        }
        foreach (self::BATAS as $tabel => [$nama, $syarat]) {
            DB::statement("ALTER TABLE $tabel ADD CONSTRAINT $nama CHECK ($syarat)");
        }
        DB::statement('ALTER TABLE pinjaman ADD CONSTRAINT cek_pinjaman_sisa CHECK (sisa_pokok <= pokok AND angsuran_dibayar <= tenor)');
    }

    public function down(): void
    {
        foreach ([...self::BATAS, 'pinjaman' => ['cek_pinjaman_sisa']] as $tabel => [$nama]) {
            DB::statement("ALTER TABLE $tabel DROP CONSTRAINT $nama");
        }
        foreach (self::AKUN as $tabel => $kolom) {
            Schema::table($tabel, fn (Blueprint $t) => $t->dropForeign([$kolom]));
        }
    }
};
