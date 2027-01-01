<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShuRincian extends Model
{
    protected $table = 'shu_rincian';
    protected $guarded = [];

    public $timestamps = false;

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }
}
