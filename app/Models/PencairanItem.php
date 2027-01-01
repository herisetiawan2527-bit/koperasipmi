<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PencairanItem extends Model
{
    protected $table = 'pencairan_item';
    protected $guarded = [];

    public $timestamps = false;
    public $incrementing = false;

    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }
}
