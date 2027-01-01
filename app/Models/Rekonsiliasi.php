<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rekonsiliasi extends Model
{
    protected $table = 'rekonsiliasi';
    protected $guarded = [];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
