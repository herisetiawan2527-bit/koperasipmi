@extends('kerangka')
@section('judul', $mode === 'daftar' ? 'Daftar akun' : 'Masuk')
@section('kerangka')
<div class="masuk"><header><div class="merek"><img src="/logo.png" alt=""><div>Koperasi PMI<small>Kabupaten Banyumas</small></div></div></header>
<div class="isi"><div>
    <h1>{{ $mode === 'daftar' ? 'Pendaftaran akun baru' : 'Simpanan, pinjaman, dan akuntansi dalam satu tempat' }}</h1>
    <p>{{ $mode === 'daftar' ? 'Akun akan aktif setelah disetujui pengurus.' : 'Masuk dengan username atau email akun koperasi Anda.' }}</p>
    <div class="max-w-[420px]">
        @if ($daftar)<nav class="tab" aria-label="Masuk atau daftar"><a href="/masuk" @if ($mode === 'masuk') aria-current="page" @endif>Masuk</a><a href="/daftar" @if ($mode === 'daftar') aria-current="page" @endif>Daftar baru</a></nav>@endif
        @if ($mode === 'daftar')
        <form method="post" action="/daftar" class="isian">@csrf
            @if ($errors->any())<div class="galat" role="alert">{{ $errors->first() }}</div>@endif
            <label for="name">Nama lengkap<input id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="120" placeholder="Nama lengkap sesuai identitas" required autofocus></label>
            <label for="email">Email<input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
            <label for="password">Password<input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required><small>Paling sedikit 8 karakter.</small></label>
            <label for="ulang">Ulangi password<input id="ulang" name="password_confirmation" type="password" autocomplete="new-password" required></label>
            <button class="btn">Daftar akun</button>
        </form>
        @else
        <form method="post" action="/masuk" class="isian">@csrf
            @if ($g = session('galat') ?? $errors->first())<div class="galat" role="alert">{{ $g }}</div>@endif
            <label for="login">Username atau email<input id="login" name="login" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" placeholder="contoh: budi.santoso" required autofocus></label>
            <label for="password">Password<input id="password" name="password" type="password" autocomplete="current-password" required></label>
            <label class="centang"><input type="checkbox" name="ingat" value="1">Tetap masuk di perangkat ini</label>
            <button class="btn">Masuk ke dasbor</button>
        </form>
        @endif
    </div>
</div>
<div class="pentas" aria-hidden="true"><div class="kartu dua"></div>
    <div class="kartu"><header><b>Koperasi PMI Banyumas</b><img src="/logo.png" alt=""></header><div class="no">KOP-0000</div><footer><div><span>Kartu anggota</span><br><b>Simpan, pinjam, tumbuh</b></div></footer></div>
    <div class="apung a"><i><x-ikon n="cek"/></i><div>Jurnal otomatis<small>Setiap transaksi dua sisi</small></div></div><div class="apung b"><i><x-ikon n="bagi"/></i><div>SHU dihitung otomatis<small>Rinci untuk tiap anggota</small></div></div>
</div></div>
<footer>Koperasi PMI Kabupaten Banyumas. Setiap peran hanya melihat data sesuai hak aksesnya, dan seluruh perubahan tercatat di log.</footer></div>
@endsection
