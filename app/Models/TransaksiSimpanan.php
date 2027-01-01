<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TransaksiSimpanan extends Model
{
    protected $table = 'transaksi_simpanan';
    protected $guarded = [];

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }

    public function jenis(): BelongsTo { return $this->belongsTo(JenisSimpanan::class, 'jenis_simpanan_id'); }

    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }

    public function pembalik(): HasOne { return $this->hasOne(self::class, 'membalik_id'); }
}
