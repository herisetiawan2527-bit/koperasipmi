<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cadangan .sql lengkap yang bisa dipulihkan di MariaDB maupun MySQL. */
class Cadangan
{
    private const TANPA_ISI = ['sessions', 'cache', 'cache_locks', 'password_reset_tokens'];

    /** Isi yang wajib ada agar aplikasi baru langsung bisa dipakai. */
    private const DASAR = ['migrations', 'peran', 'akun', 'jenis_simpanan', 'unit_kerja', 'nomor_dokumen'];

    /** Tabel yang tampil di ringkasan, berkas Excel, dan JSON. Kata sandi pengguna tidak ikut di dua yang terakhir. */
    public const ISI = [
        'anggota' => 'Anggota', 'akun' => 'Daftar akun', 'jenis_simpanan' => 'Jenis simpanan dan tabungan', 'jurnal' => 'Jurnal', 'jurnal_baris' => 'Rincian jurnal', 'nominal_anggota' => 'Nominal tabungan per anggota', 'transaksi_simpanan' => 'Transaksi simpanan', 'pencairan' => 'Pencairan tabungan', 'pencairan_item' => 'Rincian pencairan',
        'pinjaman' => 'Pinjaman angsuran', 'jadwal_angsuran' => 'Jadwal angsuran', 'pembayaran_pinjaman' => 'Pembayaran pinjaman', 'topup' => 'Top up', 'talangan' => 'Talangan', 'pembayaran_talangan' => 'Pembayaran talangan', 'transaksi_kas' => 'Kas dan bank', 'rekonsiliasi' => 'Rekonsiliasi',
        'periode_tutup' => 'Tutup buku', 'shu_pengaturan' => 'Pengaturan SHU', 'shu_tahunan' => 'SHU tahunan', 'shu_rincian' => 'Rincian SHU', 'anggota_keluar' => 'Anggota keluar', 'riwayat_jenis' => 'Riwayat perubahan jenis', 'catatan_laporan' => 'Catatan laporan', 'anggaran' => 'Anggaran tahunan', 'saldo_awal' => 'Impor saldo awal',
        'unit_kerja' => 'Unit kerja', 'pengurus' => 'Pengurus', 'pengaturan' => 'Pengaturan', 'peran' => 'Peran', 'users' => 'Pengguna', 'log_audit' => 'Log aktivitas',
    ];

    /** @return array<string,int> */
    public function ringkasan(): array
    {
        $isi = [];
        foreach (self::ISI as $t => $label) {
            $isi[$label] = DB::table($t)->count();
        }

        return $isi;
    }

    private function bersih(object $r): array
    {
        return array_diff_key((array) $r, ['password' => 1, 'remember_token' => 1]);
    }

    /** Satu lembar Excel per tabel. */
    public function lembar(): iterable
    {
        foreach (self::ISI as $t => $label) {
            yield $label => (function () use ($t) {
                yield array_values(array_diff(Schema::getColumnListing($t), ['password', 'remember_token']));
                foreach (DB::table($t)->cursor() as $r) {
                    yield $this->bersih($r);
                }
            })();
        }
    }

    /** @param callable(string):void $tulis */
    public function json(callable $tulis): void
    {
        $tulis('{"dibuat":'.json_encode(now()->toIso8601String()));
        foreach (self::ISI as $t => $label) {
            $tulis(",\n\"$t\":[");
            $koma = '';
            foreach (DB::table($t)->cursor() as $r) {
                $tulis($koma.json_encode($this->bersih($r), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $koma = ",\n";
            }
            $tulis(']');
        }
        $tulis("}\n");
    }

    /** @param callable(string):void $tulis */
    public function tulis(callable $tulis, bool $hanyaStruktur = false): void
    {
        $pdo = DB::connection()->getPdo();
        $tulis("-- Cadangan ".config('app.name').' '.now()->toDateTimeString()."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        DB::transaction(function () use ($tulis, $pdo, $hanyaStruktur) {
            foreach (Schema::getTableListing(DB::getDatabaseName(), false) as $t) {
                $buat = array_values((array) DB::selectOne("SHOW CREATE TABLE `$t`"))[1];
                $tulis("DROP TABLE IF EXISTS `$t`;\n".preg_replace('/ AUTO_INCREMENT=\d+/', $hanyaStruktur ? '' : '$0', $buat).";\n\n");
                if (in_array($t, self::TANPA_ISI, true) || ($hanyaStruktur && ! in_array($t, self::DASAR, true))) {
                    continue;
                }
                $kumpul = [];
                $kolom = '';
                $kirim = function () use (&$kumpul, &$kolom, $t, $tulis) {
                    if ($kumpul) {
                        $tulis("INSERT INTO `$t` ($kolom) VALUES\n".implode(",\n", $kumpul).";\n");
                        $kumpul = [];
                    }
                };
                foreach (DB::table($t)->cursor() as $r) {
                    $r = (array) $r;
                    $kolom = '`'.implode('`,`', array_keys($r)).'`';
                    $kumpul[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), $r)).')';
                    if (count($kumpul) >= 300) {
                        $kirim();
                    }
                }
                $kirim();
                $tulis("\n");
            }
        });
        $tulis("SET FOREIGN_KEY_CHECKS = 1;\n-- Selesai\n");
    }
}
