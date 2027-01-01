<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnggotaKeluar extends Model
{
    protected $table = 'anggota_keluar';
    protected $guarded = [];

    protected $casts = ['rincian' => 'array', 'riwayat' => 'array'];
    public const TERBUKA = ['Diajukan', 'Disetujui'];

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function pemutus(): BelongsTo { return $this->belongsTo(User::class, 'diputuskan_oleh'); }
    public function pembayar(): BelongsTo { return $this->belongsTo(User::class, 'dibayar_oleh'); }
    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }
    public function anggota(): BelongsTo { return $this->belongsTo(Anggota::class); }
}
