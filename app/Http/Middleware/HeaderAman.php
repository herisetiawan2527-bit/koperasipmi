<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class HeaderAman
{
    public function handle(Request $r, Closure $next)
    {
        $res = $next($r);
        $h = $res->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'same-origin');
        // unsafe-eval dibutuhkan Alpine.js; skrip tetap hanya boleh dari server sendiri.
        $h->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; object-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
        if ($r->user() && ! $h->has('Content-Disposition')) {
            $h->set('Cache-Control', 'no-store, private');
        }
        if ($r->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $res;
    }
}
