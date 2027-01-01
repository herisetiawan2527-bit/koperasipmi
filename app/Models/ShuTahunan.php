<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShuTahunan extends Model
{
    protected $table = 'shu_tahunan';
    protected $guarded = [];

    protected $primaryKey = 'tahun';
    public $incrementing = false;
    protected $casts = ['hasil' => 'array'];

    public function rincian(): HasMany { return $this->hasMany(ShuRincian::class, 'tahun', 'tahun'); }
}
