<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kuncinya gabungan tahun dan akun, jadi disimpan lewat upsert. */
class Anggaran extends Model
{
    protected $table = 'anggaran';
    protected $guarded = [];

    public $incrementing = false;
    protected $primaryKey = null;
}
