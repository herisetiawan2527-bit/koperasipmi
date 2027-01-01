@extends('kerangka')
@section('judul', $mode === 'daftar' ? 'Daftar akun' : 'Masuk')
@section('kerangka')
<div class="masuk"><div>
    <div class="merek"><img src="/logo.png" alt=""><div>Koperasi PMI<small>Kabupaten Banyumas</small></div></div>
    <h1>{{ $mode === 'daftar' ? 'Daftar akun' : 'Masuk' }}</h1>
    @if ($mode === 'daftar')<p>Akun bisa dipakai setelah disetujui pengurus.</p>@endif
    <div>
        @if ($daftar)<nav class="tab" aria-label="Masuk atau daftar"><a href="/masuk" @if ($mode === 'masuk') aria-current="page" @endif>Masuk</a><a href="/daftar" @if ($mode === 'daftar') aria-current="page" @endif>Daftar baru</a></nav>@endif
        @if ($mode === 'daftar')
        <form method="post" action="/daftar" class="isian">@csrf
            @if ($errors->any())<div class="galat" role="alert">{{ $errors->first() }}</div>@endif
            <label for="name">Nama lengkap<input id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="120" required autofocus></label>
            <label for="email">Email<input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
            <label for="password">Password<input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required><small>Paling sedikit 8 karakter.</small></label>
            <label for="ulang">Ulangi password<input id="ulang" name="password_confirmation" type="password" autocomplete="new-password" required></label>
            <button class="btn">Daftar akun</button>
        </form>
        @else
        <form method="post" action="/masuk" class="isian">@csrf
            @if ($g = session('galat') ?? $errors->first())<div class="galat" role="alert">{{ $g }}</div>@endif
            <label for="login">Username atau email<input id="login" name="login" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" required autofocus></label>
            <label for="password">Password<input id="password" name="password" type="password" autocomplete="current-password" required></label>
            <label class="centang"><input type="checkbox" name="ingat" value="1">Tetap masuk di perangkat ini</label>
            <button class="btn">Masuk</button>
        </form>
        @endif
    </div>
</div>
@include('alamat')
</div>
@endsection
