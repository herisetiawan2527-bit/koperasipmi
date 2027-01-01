<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['password' => 'hashed', 'aktif' => 'boolean', 'menunggu' => 'boolean'];

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function superAdmin(): bool
    {
        return $this->peran_id === 'super_admin';
    }

    /** Izin ditulis "modul.aksi", misalnya "pinjaman.setujui". */
    public function boleh(string $izin): bool
    {
        return $this->aktif && ! $this->menunggu && ($this->superAdmin() || in_array($izin, $this->peran?->izin ?? [], true));
    }

    /** Akun anggota hanya melihat datanya sendiri. */
    public function hanyaSendiri(): bool
    {
        return $this->peran?->cakupan === 'sendiri';
    }
}
