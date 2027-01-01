<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Akun yang dinonaktifkan langsung keluar, termasuk dari sesi yang sedang terbuka. */
class AkunAktif
{
    public function handle(Request $r, Closure $next)
    {
        if ($r->user() && ! $r->user()->aktif) {
            Auth::logout();
            $r->session()->invalidate();

            return $r->expectsJson() ? response()->json(['message' => 'Akun Anda sudah dinonaktifkan.'], 401) : redirect('/masuk')->with('galat', 'Akun Anda sudah dinonaktifkan.');
        }

        // Pendaftar baru hanya bisa melihat halaman menunggu dan tombol keluar.
        if ($r->user()?->menunggu && ! $r->is('menunggu', 'keluar-akun')) {
            return $r->expectsJson() ? response()->json(['message' => 'Akun Anda masih menunggu persetujuan.'], 403) : redirect('/menunggu');
        }

        return $next($r);
    }
}
