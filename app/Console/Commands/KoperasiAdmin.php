<?php

namespace App\Console\Commands;

use App\Http\Controllers\MasukController;
use App\Models\User;
use Illuminate\Console\Command;

class KoperasiAdmin extends Command
{
    protected $signature = 'koperasi:admin {--reset : Setel ulang sandi memakai ADMIN_PASSWORD}';
    protected $description = 'Membuat Super Admin pertama dari ADMIN_USERNAME dan ADMIN_PASSWORD, atau menyetel ulang sandinya';

    public function handle(): int
    {
        ['nama' => $nama, 'username' => $username, 'email' => $email, 'password' => $sandi] = config('koperasi.admin');
        if (! $this->option('reset') && User::where('peran_id', 'super_admin')->exists()) {
            $this->info('Super Admin sudah ada.');

            return self::SUCCESS;
        }
        $username = mb_strtolower(trim((string) $username));
        $email = mb_strtolower(trim((string) $email)) ?: null;
        if (! preg_match(MasukController::USERNAME, $username) || ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen((string) $sandi) < 10) {
            $this->error('Isi ADMIN_USERNAME (huruf kecil dan angka) dan ADMIN_PASSWORD (paling sedikit 10 karakter) di .env. ADMIN_EMAIL boleh kosong.');

            return self::FAILURE;
        }
        User::updateOrCreate(['username' => $username], ['name' => $nama, 'email' => $email, 'password' => $sandi, 'peran_id' => 'super_admin', 'aktif' => true, 'menunggu' => false]);
        $this->info("Super Admin siap: $username");

        return self::SUCCESS;
    }
}
