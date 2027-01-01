<?php

namespace App\Console\Commands;

use App\Services\Cadangan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class KoperasiCadangkan extends Command
{
    protected $signature = 'koperasi:cadangkan {--file= : Lokasi file keluaran, bawaannya folder cadangan} {--struktur= : Tulis struktur dan data dasar saja ke berkas .sql ini}';
    protected $description = 'Membuat cadangan database (.sql.gz) dan menghapus cadangan yang sudah lewat masa simpan';

    public function handle(Cadangan $cadangan): int
    {
        if ($struktur = $this->option('struktur')) {
            $f = fopen($struktur, 'wb');
            $cadangan->tulis(fn (string $s) => fwrite($f, $s), true);
            fclose($f);
            $this->info("Struktur tersimpan: $struktur");

            return self::SUCCESS;
        }
        $folder = config('koperasi.cadangan.folder');
        File::ensureDirectoryExists($folder, 0750);
        $tujuan = $this->option('file') ?: $folder.'/koperasi-'.now()->format('Ymd-His').'.sql.gz';
        $sementara = $tujuan.'.sebagian';
        $f = gzopen($sementara, 'wb6');
        $cadangan->tulis(function (string $s) use ($f) {
            if (gzwrite($f, $s) === false) {
                throw new \RuntimeException('Cadangan gagal ditulis. Periksa ruang disk.');
            }
        });
        gzclose($f);
        rename($sementara, $tujuan);
        chmod($tujuan, 0640);
        $batas = now()->subDays(config('koperasi.cadangan.simpan_hari'))->timestamp;
        foreach (File::glob($folder.'/koperasi-*.sql.gz') as $lama) {
            if (filemtime($lama) < $batas) {
                File::delete($lama);
            }
        }
        $this->info("Cadangan tersimpan: $tujuan");

        return self::SUCCESS;
    }
}
