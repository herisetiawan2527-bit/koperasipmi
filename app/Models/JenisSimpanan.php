<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JenisSimpanan extends Model
{
    protected $table = 'jenis_simpanan';
    protected $guarded = [];

    protected $casts = ['aktif' => 'boolean', 'hanya_aktif' => 'boolean', 'bawaan' => 'boolean'];
}
