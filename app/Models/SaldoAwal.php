<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaldoAwal extends Model
{
    protected $table = 'saldo_awal';
    protected $guarded = [];

    protected $casts = ['ringkasan' => 'array', 'dibatalkan' => 'boolean'];

    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }
}
