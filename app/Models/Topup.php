<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Topup extends Model
{
    protected $table = 'topup';
    protected $guarded = [];
    protected $casts = ['rincian' => 'array'];

    public const TERBUKA = ['Draf', 'Diajukan', 'Diperiksa'];

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }

    public function lama(): BelongsTo { return $this->belongsTo(Pinjaman::class, 'pinjaman_lama_id'); }

    public function baru(): BelongsTo { return $this->belongsTo(Pinjaman::class, 'pinjaman_baru_id'); }
}
