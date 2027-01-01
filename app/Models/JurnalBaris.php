<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JurnalBaris extends Model
{
    protected $table = 'jurnal_baris';
    protected $guarded = [];

    public $timestamps = false;

    public function akun(): BelongsTo { return $this->belongsTo(Akun::class, 'akun_kode'); }
}
