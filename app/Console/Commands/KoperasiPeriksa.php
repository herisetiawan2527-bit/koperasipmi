<?php

namespace App\Console\Commands;

use App\Services\Buku;
use App\Services\Pemeriksa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class KoperasiPeriksa extends Command
{
    protected $signature = 'koperasi:periksa';
    protected $description = 'Mencocokkan buku besar dengan kartu simpanan, pinjaman, talangan, dan SHU';

    public function handle(Pemeriksa $pemeriksa, Buku $buku): int
    {
        $masalah = $pemeriksa->periksa();
        if (! $masalah) {
            $this->info('Pembukuan cocok.');

            return self::SUCCESS;
        }
        foreach ($masalah as $m) {
            $this->error($m);
            Log::critical("Pembukuan tidak cocok: $m");
            $buku->catat('pemeriksaan', $m);
        }

        return self::FAILURE;
    }
}
