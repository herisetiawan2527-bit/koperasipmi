<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransaksiKas extends Model
{
    protected $table = 'transaksi_kas';
    protected $guarded = [];

    public function debit(): BelongsTo { return $this->belongsTo(Akun::class, 'akun_debit'); }

    public function kredit(): BelongsTo { return $this->belongsTo(Akun::class, 'akun_kredit'); }

    public function pembuat(): BelongsTo { return $this->belongsTo(User::class, 'dibuat_oleh'); }

    public function jurnal(): BelongsTo { return $this->belongsTo(Jurnal::class); }
}
