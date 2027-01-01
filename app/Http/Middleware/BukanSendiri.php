<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Peran dengan cakupan "data sendiri" tidak boleh membuka halaman yang memuat data anggota lain. */
class BukanSendiri
{
    public function handle(Request $r, Closure $next)
    {
        abort_if($r->user()->hanyaSendiri(), 403);

        return $next($r);
    }
}
