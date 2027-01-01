<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Anggota extends Model
{
    protected $table = 'anggota';
    protected $guarded = [];

    public function unit(): BelongsTo { return $this->belongsTo(UnitKerja::class, 'unit_kerja_id'); }

    public function simpanan(): HasMany { return $this->hasMany(TransaksiSimpanan::class); }

    public function pinjaman(): HasMany { return $this->hasMany(Pinjaman::class); }

    public function talangan(): HasMany { return $this->hasMany(Talangan::class); }

    public function keluar(): HasMany { return $this->hasMany(AnggotaKeluar::class); }

    public function riwayatJenis(): HasMany { return $this->hasMany(RiwayatJenis::class); }

    public function inisial(): string
    {
        return collect(preg_split('/\s+/', $this->nama))->take(2)->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->join('');
    }
}
