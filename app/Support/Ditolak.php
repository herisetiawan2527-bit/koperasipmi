<?php

namespace App\Support;

use RuntimeException;

/** Aturan koperasi dilanggar. Pesannya aman ditampilkan ke pengguna dan transaksi dibatalkan utuh. */
class Ditolak extends RuntimeException
{
    /** @phpstan-assert false $syarat */
    public static function bila(bool $syarat, string $pesan): void
    {
        if ($syarat) {
            throw new self($pesan);
        }
    }
}
