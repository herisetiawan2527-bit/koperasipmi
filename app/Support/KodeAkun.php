<?php

namespace App\Support;

use App\Models\Akun;

final class KodeAkun
{
    public const KAS = '1101';
    public const BANK = '1102';
    public const PIUTANG = '1201';
    public const PIUTANG_TALANGAN = '1203';
    public const UTANG_SHU = '2201';
    public const UTANG_PENGURUS = '2202';
    public const UTANG_SOUVENIR = '2203';
    public const CADANGAN = '3201';
    public const SHU_BERJALAN = '3301';
    public const PEMBULATAN = '3302';
    public const JASA = '4101';
    public const JASA_TALANGAN = '4103';
    public const BUNGA_BANK = '4102';
    public const PAJAK_BANK = '5104';
    public const PENDAPATAN_LAIN = '4109';

    /** Akun yang saldonya punya rincian per anggota atau diatur proses SHU, jadi tidak boleh diisi dari menu Kas. */
    public const TERKUNCI = [self::PIUTANG, self::PIUTANG_TALANGAN, self::UTANG_SHU, self::SHU_BERJALAN, self::JASA, self::JASA_TALANGAN];

    /** Semua akun kas dan setara kas yang masih dipakai. */
    public static function kas(): array
    {
        return Akun::where(['pos' => 'kas', 'aktif' => true])->orderBy('kode')->pluck('kode')->map(strval(...))->all();
    }
}
