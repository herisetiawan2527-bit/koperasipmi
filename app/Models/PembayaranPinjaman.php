<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PembayaranPinjaman extends Model
{
    protected $table = 'pembayaran_pinjaman';
    protected $guarded = [];

    public function pinjaman(): BelongsTo { return $this->belongsTo(Pinjaman::class); }

    public function pembalik(): HasOne { return $this->hasOne(self::class, 'membalik_id'); }

    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }
}
