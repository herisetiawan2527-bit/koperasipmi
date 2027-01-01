@extends('layout')
@section('isi')
@php($q = http_build_query($f))
<x-judul :h="App\Services\LaporanService::KEUANGAN[$jenis]" :p="($l['sub'] ?? '').', dihitung langsung dari jurnal sesuai SAK Entitas Privat dan Permenkop UKM 2/2024.'">
    @if ($l)<a class="btn garis" href="/laporan/{{ $jenis }}/xlsx?{{ $q }}"><x-ikon n="unduh"/>Ekspor Excel</a>@can('laporan.cetak')<a class="btn" href="/cetak/{{ $jenis }}?{{ $q }}"><x-ikon n="cetak"/>Cetak / PDF</a>@endcan @endif
</x-judul>
<div class="kotak">
    <form class="saring" method="get"><x-periode :f="$f"/></form>
    @if ($galat)<p class="awas">{{ $galat }}</p>
    @elseif ($jenis === 'catatan')
    <form method="post" action="/laporan/catatan?{{ $q }}" class="borang" x-data="formulir" @submit.prevent="simpan($event)">@csrf
        <div class="isian"><label for="c-judul">Judul catatan<input id="c-judul" name="judul_catatan" value="{{ $l['judul_catatan'] }}" maxlength="200" required @readonly(! $boleh)></label>
        <label for="c-isi">Isi catatan periode {{ $rentang->label }}<textarea id="c-isi" name="isi" rows="26" maxlength="60000" class="catatan" required @readonly(! $boleh)>{{ $l['teks'] }}</textarea></label></div>
        <p class="kecil">{{ $l['tersimpan'] ? 'Terakhir diperbarui oleh '.$l['tersimpan']->user->name.', '.$l['tersimpan']->updated_at->translatedFormat('j M Y H.i').'.' : 'Menampilkan templat bawaan dengan angka periode ini. Simpan untuk merekam catatannya.' }}</p>
        <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
        @if ($boleh)<div class="tombol"><button class="btn" :disabled="kirim">Simpan catatan</button></div>@endif
    </form>
    @else
        @if ($sehat)<div class="grid gap-3 mb-5 md:grid-cols-2">
            <div @class([$sehat['aset'] === $sehat['pasiva'] ? 'baik' : 'galat'])><b>{{ $sehat['aset'] === $sehat['pasiva'] ? 'Neraca seimbang' : 'Neraca tidak seimbang' }}</b><p>Aset {{ rp($sehat['aset']) }}, liabilitas dan ekuitas {{ rp($sehat['pasiva']) }}.{{ $sehat['aset'] === $sehat['pasiva'] ? '' : ' Selisih '.rp($sehat['aset'] - $sehat['pasiva']).'.' }}</p></div>
            <div @class([$sehat['buku'] === $sehat['kartu'] ? 'baik' : 'galat'])><b>{{ $sehat['buku'] === $sehat['kartu'] ? 'Piutang sesuai kartu pinjaman' : 'Piutang berbeda dengan kartu pinjaman' }}</b><p>Buku besar {{ rp($sehat['buku']) }}, kartu pinjaman dan talangan {{ rp($sehat['kartu']) }}.</p></div>
        </div>@endif
        <x-tabel-laporan :l="$l"/>
    @endif
</div>
@endsection
