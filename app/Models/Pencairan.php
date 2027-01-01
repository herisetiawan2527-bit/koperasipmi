<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pencairan extends Model
{
    protected $table = 'pencairan';
    protected $guarded = [];

    public function jenis(): BelongsTo { return $this->belongsTo(JenisSimpanan::class, 'jenis_simpanan_id'); }

    public function item(): HasMany { return $this->hasMany(PencairanItem::class); }

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }
}
