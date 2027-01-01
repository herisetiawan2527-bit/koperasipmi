<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Buku;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class MasukController extends Controller
{
    public const USERNAME = '/^[a-z0-9][a-z0-9._-]{2,31}$/';

    public function form(Request $r)
    {
        $daftar = config('koperasi.daftar_mandiri');

        return view('masuk', ['daftar' => $daftar, 'mode' => $daftar && $r->is('daftar') ? 'daftar' : 'masuk']);
    }

    public function masuk(Request $r)
    {
        $d = $r->validate(['login' => 'required|string|max:190', 'password' => 'required|string|max:200'], ['login.required' => 'Isi username atau email.', 'password.required' => 'Isi password.']);
        $login = mb_strtolower(trim($d['login']));
        if (! Auth::attempt([str_contains($login, '@') ? 'email' : 'username' => $login, 'password' => $d['password'], 'aktif' => true], $r->boolean('ingat'))) {
            return back()->withInput($r->only('login'))->with('galat', 'Username, email, atau password salah, atau akun sudah dinonaktifkan.');
        }
        $r->session()->regenerate();
        app(Buku::class)->catat('akun', 'Masuk ke aplikasi.');

        return redirect()->intended('/');
    }

    /** Akun baru belum punya peran, jadi tidak bisa melihat data apa pun sampai disetujui Super Admin. */
    public function daftar(Request $r)
    {
        abort_unless(config('koperasi.daftar_mandiri'), 404);
        $r->merge(['email' => mb_strtolower(trim((string) $r->input('email')))]);
        $d = $r->validate(['name' => 'required|string|min:2|max:120', 'email' => 'required|email|max:190|unique:users,email', 'password' => ['required', 'confirmed', Password::min(8)]],
            ['name.required' => 'Isi nama lengkap.', 'email.email' => 'Alamat email tidak valid.', 'email.unique' => 'Email itu sudah terdaftar. Silakan masuk.', 'password.confirmed' => 'Ulangi password dengan isi yang sama.', 'password.min' => 'Password paling sedikit 8 karakter.']);
        $u = User::create(['name' => trim($d['name']), 'email' => $d['email'], 'password' => $d['password'], 'aktif' => true, 'menunggu' => true]);
        Auth::login($u);
        $r->session()->regenerate();
        app(Buku::class)->catat('akun', "Mendaftarkan akun baru {$u->name}, menunggu persetujuan.", $u->email);

        return redirect('/menunggu');
    }

    public function menunggu(Request $r)
    {
        return $r->user()->menunggu ? view('menunggu', ['u' => $r->user()]) : redirect('/')->with('pesan', 'Akun Anda sudah disetujui. Selamat datang.');
    }

    public function keluar(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/masuk');
    }

    public function formSandi()
    {
        return view('sandi');
    }

    public function sandi(Request $r, Buku $buku)
    {
        $d = $r->validate(['lama' => 'required|current_password', 'baru' => ['required', 'confirmed', Password::min(8)]], ['lama.current_password' => 'Password sekarang salah.', 'baru.confirmed' => 'Ulangi password baru dengan isi yang sama.', 'baru.min' => 'Password paling sedikit 8 karakter.']);
        $u = $r->user();
        $u->forceFill(['password' => Hash::make($d['baru']), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $u->id)->where('id', '<>', $r->session()->getId())->delete();
        $buku->catat('akun', 'Mengubah password sendiri.');

        return redirect('/')->with('pesan', 'Password sudah diganti. Perangkat lain otomatis keluar.');
    }
}
