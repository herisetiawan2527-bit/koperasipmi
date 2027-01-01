@extends('layout')
@section('isi')
<x-judul h="Laporan"/>
@foreach ($kelompok as $judul => [$warna, $isi])
<section class="kelompok {{ $warna }}"><h2>{{ $judul }}</h2><div class="daftar-laporan">
    @foreach ($isi as $kunci => [$nama, $ket, $ikon])<a href="/laporan/{{ $kunci }}"><i><x-ikon :n="$ikon"/></i><span><b>{{ $nama }}</b><small>{{ $ket }}</small></span><x-ikon n="kanan" class="panah"/></a>@endforeach
</div></section>
@endforeach
<section class="kelompok"><h2>Ringkasan</h2>
    <div class="kotak"><h3>Arus kas 12 bulan terakhir</h3><div class="gambar"><canvas data-grafik='@json($grafik)' role="img" aria-label="Grafik uang masuk dan uang keluar per bulan"></canvas></div></div>
    <div class="kisi batangan">
        @foreach ($batang as [$judul, $ket, $warna, $isi])@php([$jumlah, $maks] = [array_sum($isi), max([1, ...$isi])])
        <div class="kotak {{ $warna }}"><div class="kepala"><div><h3>{{ $judul }}</h3><p class="kecil">{{ $ket }}</p></div><b class="angka">{{ rp($jumlah) }}</b></div>
            @forelse ($isi as $nama => $n)<div class="ukur"><span>{{ $nama }}</span><small class="angka">{{ round($n / $jumlah * 100) }}%</small><b class="angka">{{ rp($n) }}</b><i><u style="width:{{ round($n / $maks * 100, 1) }}%"></u></i></div>@empty<p class="kosong">Belum ada data.</p>@endforelse</div>
        @endforeach
    </div>
</section>
@endsection
