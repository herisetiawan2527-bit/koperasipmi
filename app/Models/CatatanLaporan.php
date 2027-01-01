<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatatanLaporan extends Model
{
    protected $table = 'catatan_laporan';
    protected $guarded = [];
    protected $primaryKey = 'periode';
    public $incrementing = false;
    protected $keyType = 'string';
}
