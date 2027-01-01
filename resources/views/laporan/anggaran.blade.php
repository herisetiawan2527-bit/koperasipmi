@extends('layout')
@section('isi')
<a class="balik" href="/laporan/realisasi-anggaran?mode=tahun&tahun={{ $tahun }}"><x-ikon n="kiri"/>Realisasi anggaran</a>
<x-judul :h="'Anggaran tahun '.$tahun" p="Rencana pendapatan dan beban yang ditetapkan RAT, untuk satu tahun penuh."/>
<div class="kotak">
    <form class="saring" method="get"><label>Tahun<select name="tahun" data-kirim>@foreach (range((int) date('Y') + 1, 2020) as $t)<option @selected($tahun === $t)>{{ $t }}</option>@endforeach</select></label></form>
    <form method="post" action="/laporan/anggaran" class="borang" x-data="formulir" @submit.prevent="simpan($event)">@csrf<input type="hidden" name="tahun" value="{{ $tahun }}">
        @foreach (['pendapatan' => 'Pendapatan', 'beban' => 'Beban'] as $kel => $judul)
        <fieldset @disabled(! $boleh)><h3>{{ $judul }}</h3><div class="anggaran">
            @foreach ($akun[$kel] ?? [] as $a)<label for="n-{{ $a->kode }}"><span>{{ $a->kode }} {{ $a->nama }}<small>Realisasi {{ $tahun - 1 }}: {{ rp($lalu[$a->kode]->saldo) }}</small></span><input id="n-{{ $a->kode }}" name="nominal[{{ $a->kode }}]" inputmode="numeric" data-uang placeholder="0" value="{{ isset($isi[$a->kode]) ? number_format($isi[$a->kode], 0, ',', '.') : '' }}"></label>@endforeach
        </div></fieldset>
        @endforeach
        <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
        @if ($boleh)<div class="tombol"><button class="btn" :disabled="kirim">Simpan anggaran {{ $tahun }}</button></div>@endif
    </form>
</div>
@endsection
