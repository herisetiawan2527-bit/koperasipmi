<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JadwalAngsuran extends Model
{
    protected $table = 'jadwal_angsuran';
    protected $guarded = [];

    public $timestamps = false;

    public function pinjaman(): BelongsTo { return $this->belongsTo(Pinjaman::class); }
}
