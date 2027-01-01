<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** izin:modul.aksi atau izin:modul.aksi|modul.aksi (salah satu cukup). "super-admin" berarti hanya Super Admin. */
class Izin
{
    public function handle(Request $r, Closure $next, string $izin)
    {
        $u = $r->user();
        abort_unless($izin === 'super-admin' ? $u->superAdmin() && $u->aktif : collect(explode('|', $izin))->contains(fn ($i) => $u->boleh($i)), 403);

        return $next($r);
    }
}
