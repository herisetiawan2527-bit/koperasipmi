<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PembayaranTalangan extends Model
{
    protected $table = 'pembayaran_talangan';
    protected $guarded = [];

    public function talangan(): BelongsTo { return $this->belongsTo(Talangan::class); }

    public function pembalik(): HasOne { return $this->hasOne(self::class, 'membalik_id'); }

    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }
}
