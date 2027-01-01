@extends('layout')
@section('isi')
<x-judul h="Ganti password" p="Setelah diganti, perangkat lain yang memakai akun ini otomatis keluar."/>
<form method="post" action="/sandi" class="kotak isian max-w-[460px]">@csrf
    @if ($errors->any())<div class="galat" role="alert">{{ $errors->first() }}</div>@endif
    <label for="lama">Password sekarang<input id="lama" type="password" name="lama" autocomplete="current-password" required></label>
    <label for="baru">Password baru<input id="baru" type="password" name="baru" autocomplete="new-password" minlength="8" required><small>Paling sedikit 8 karakter.</small></label>
    <label for="ulang">Ulangi password baru<input id="ulang" type="password" name="baru_confirmation" autocomplete="new-password" required></label>
    <button class="btn">Simpan password</button>
</form>
@endsection
