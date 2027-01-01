<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Jurnal extends Model
{
    protected $table = 'jurnal';
    protected $guarded = [];

    public function baris(): HasMany { return $this->hasMany(JurnalBaris::class)->orderBy('id'); }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function pembalik(): HasOne { return $this->hasOne(self::class, 'membalik_id'); }
}
