<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Peran extends Model
{
    protected $table = 'peran';
    protected $guarded = [];

    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['izin' => 'array', 'bawaan' => 'boolean'];
}
