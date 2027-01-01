@extends('kerangka')
@php
    $u = auth()->user();
    $menu = App\Support\Menu::untuk($u);
    [$grup, $judulGrup, $judulAnak] = App\Support\Menu::posisi(request()->path());
    $cepat = collect($menu)->flatMap(fn ($m) => collect($m[2])->map(fn ($n, $a) => [$a, $n, $m[1]])->values())->whereIn(0, $u->hanyaSendiri() ? ['keanggotaan/data', 'pinjaman/simulasi', 'pinjaman/pengajuan'] : ['keanggotaan/data', 'simpanan/setoran', 'pinjaman/angsuran']);
@endphp
@section('kerangka')
<div class="app" x-data="{ laci: false }">
    <nav class="sisi" aria-label="Menu utama">@include('menu')</nav>
    <div class="badan">
        <div class="atas">
            <button type="button" class="tombol-menu" @click="laci = true" aria-label="Buka menu"><x-ikon n="menu"/></button>
            <div class="jejak">
                <small>Koperasi PMI Banyumas{{ $judulGrup ? " / $judulGrup / $judulAnak" : ' / Dasbor' }}</small>
                <b>{{ $judulAnak ?? 'Dasbor' }}</b>
            </div>
            <div class="kini"><b>{{ tgl(hari_ini(), 'l, j F Y') }}</b><small>{{ $u->name }}, {{ $u->peran->nama }}</small></div>
        </div>
        <main>@yield('isi')</main>
        <footer class="alas"><span>Koperasi PMI Kabupaten Banyumas</span><span>Zona waktu Asia/Jakarta</span></footer>
    </div>
    <nav class="bawah" aria-label="Menu cepat">
        <a href="/" @if (request()->is('/')) aria-current="page" @endif><x-ikon n="rumah"/><span>Dasbor</span></a>
        @foreach ($cepat as [$alamat, $nama, $ikon])<a href="/{{ $alamat }}" @if (request()->is($alamat)) aria-current="page" @endif><x-ikon :n="$ikon"/><span>{{ $nama }}</span></a>@endforeach
        <button type="button" @click="laci = true"><x-ikon n="menu"/><span>Menu</span></button>
    </nav>
    <div class="laci" x-show="laci" x-cloak @click.self="laci = false" @keydown.escape.window="laci = false"><nav class="sisi" aria-label="Semua menu">@include('menu')</nav></div>
</div>
<div x-data="jendela"><dialog x-ref="dialog" @tutup="tutup()" @close="$refs.isi.innerHTML = ''"><div x-ref="isi"></div></dialog></div>
@endsection
