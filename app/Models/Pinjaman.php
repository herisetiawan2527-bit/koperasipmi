<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pinjaman extends Model
{
    protected $table = 'pinjaman';
    protected $guarded = [];

    protected $casts = ['jasa_persen' => 'float'];

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }

    public function jadwal(): HasMany { return $this->hasMany(JadwalAngsuran::class)->orderBy('ke'); }

    public function pembayaran(): HasMany { return $this->hasMany(PembayaranPinjaman::class)->orderBy('id'); }

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }

    /** Angsuran yang belum dibayar dan sudah lewat jatuh tempo. */
    public function tunggakan(): HasMany { return $this->jadwal()->where('status', 'belum')->where('jatuh_tempo', '<', hari_ini()); }

    public function berikutnya(): HasOne { return $this->hasOne(JadwalAngsuran::class)->ofMany(['ke' => 'min'], fn ($q) => $q->where('status', 'belum')); }
}
