<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Akun extends Model
{
    protected $table = 'akun';
    protected $guarded = [];

    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['aktif' => 'boolean', 'bawaan' => 'boolean'];

    /** Kelompok dan saldo normal mengikuti pos laporan. Tanda "-" di depan pos berarti akun pengurang. */
    public static function sifat(string $pos): array
    {
        $pengurang = str_starts_with($pos, '-');
        $pos = ltrim($pos, '-');
        $kelompok = config('coa.golongan')[config('coa.pos')[$pos][1]][1];
        $debit = in_array($kelompok, ['aset', 'beban'], true) !== $pengurang;

        return ['pos' => $pos, 'kelompok' => $kelompok, 'saldo_normal' => $debit ? 'debit' : 'kredit'];
    }

    public function pengurang(): bool
    {
        return in_array($this->kelompok, ['aset', 'beban'], true) !== ($this->saldo_normal === 'debit');
    }
}
