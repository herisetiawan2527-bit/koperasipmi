<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Talangan extends Model
{
    protected $table = 'talangan';
    protected $guarded = [];

    protected $casts = ['jasa_persen' => 'float'];

    public const METODE = ['sekaligus_potong_gaji' => 'Sekaligus potong gaji', 'bertahap' => 'Potongan bertahap', 'tunai_transfer' => 'Tunai atau transfer'];

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }

    public function pembayaran(): HasMany { return $this->hasMany(PembayaranTalangan::class)->orderBy('id'); }
}
