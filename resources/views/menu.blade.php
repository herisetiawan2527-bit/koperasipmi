<div class="merek"><img src="/logo.png" alt=""><div>Koperasi PMI<small>Kabupaten Banyumas</small></div></div>
<div class="pohon" x-data="{ grup: @js($grup) }">
    <a href="/" @if (request()->is('/')) aria-current="page" @endif><x-ikon n="rumah"/><span>Dasbor</span></a>
    @foreach ($menu as $kunci => [$judul, $ikon, $anak])
    {{-- Grup yang hanya berisi halamannya sendiri tampil sebagai satu tautan. --}}
    @if (array_keys($anak) === [$kunci])
    <a href="/{{ $kunci }}" @if ($grup === $kunci) aria-current="page" @endif><x-ikon :n="$ikon"/><span>{{ $judul }}</span></a>
    @continue
    @endif
    <div>
        <button type="button" @click="grup = grup === '{{ $kunci }}' ? null : '{{ $kunci }}'" :aria-expanded="grup === '{{ $kunci }}'" @class(['aktif' => $grup === $kunci])><x-ikon :n="$ikon"/><span>{{ $judul }}</span><x-ikon n="turun" class="panah"/></button>
        <ul x-show="grup === '{{ $kunci }}'" @if ($grup !== $kunci) x-cloak @endif>
            @foreach ($anak as $alamat => $nama)<li><a href="/{{ $alamat }}" @if (request()->is($alamat, "$alamat/*")) aria-current="page" @endif>{{ $nama }}</a></li>@endforeach
        </ul>
    </div>
    @endforeach
</div>
<div class="kaki">
    <div class="orang"><span class="ava">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span><div><b>{{ $u->name }}</b><small>{{ $u->peran->nama }}</small></div></div>
    <div class="aksi"><a class="btn garis mini" href="/sandi">Ganti password</a><form method="post" action="/keluar-akun">@csrf<button class="btn garis mini">Keluar</button></form></div>
</div>
