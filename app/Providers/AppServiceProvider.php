<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Aturan;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Aturan::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
        Paginator::defaultView('halaman');
        // @can('pinjaman.setujui') di Blade dan middleware can: memakai izin yang sama.
        Gate::before(fn (User $u, string $izin) => str_contains($izin, '.') ? $u->boleh($izin) : null);
        RateLimiter::for('masuk', fn (Request $r) => [
            Limit::perMinute(config('koperasi.login_maks'))->by(mb_strtolower((string) $r->input('login', $r->input('email'))).'|'.$r->ip()),
            Limit::perMinute(config('koperasi.login_maks') * 6)->by($r->ip()),
        ]);
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
