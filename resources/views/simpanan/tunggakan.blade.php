@extends('layout')
@section('isi')
@php($menunggak = $baris->filter(fn ($b) => $b['tunggak']))
<x-judul :h="'Daftar tunggakan '.($j?->nama ?? '')" :p="$j ? 'Mengikuti aturan aktif: '.$j->nama.' bulanan '.rp($j->nominal).', akun '.$j->akun_kode.', mulai '.tgl($j->berlaku_mulai).'.' : 'Belum ada simpanan ekuitas yang diatur sebagai setoran bulanan. Atur di menu Pengaturan, Aturan koperasi.'">
    @can('simpanan.cetak')@if ($j)<a class="btn" href="/cetak/tunggakan-simpanan?jenis={{ $j->id }}&sampai={{ $sampai }}"><x-ikon n="cetak"/>Cetak / PDF</a>@endif @endcan
</x-judul>
@if ($j)
<form class="saring" method="get">@if ($aturan->count() > 1)<label>Jenis simpanan<select name="jenis" data-kirim>@foreach ($aturan as $x)<option value="{{ $x->id }}" @selected($x->id === $j->id)>{{ $x->nama }} (akun {{ $x->akun_kode }})</option>@endforeach</select></label>@endif<label>Sampai bulan<input type="month" name="sampai" value="{{ $sampai }}" data-kirim></label></form>
<x-kpi :isi="[['Anggota aktif dievaluasi', $baris->count()], ['Anggota menunggak', $menunggak->count()], ['Total tunggakan s.d. '.tgl($sampai.'-01', 'F Y'), rp($baris->sum('total')), null, true]]"/>
<div class="kotak">
    <x-tabel :kolom="['No. anggota', 'Nama anggota', '>Bulan wajib', '>Sudah bayar', 'Bulan menunggak', '>Total tunggakan']" :isi="$baris" kosong="Belum ada anggota Aktif untuk dihitung tunggakannya.">
    @foreach ($baris as $b)
        <tr><td class="angka">{{ $b['anggota']->nomor }}</td><td><b>{{ $b['anggota']->nama }}</b></td><td class="kanan">{{ count($b['wajib']) }}</td><td class="kanan">{{ count($b['bayar']) }}</td>
        <td>@if (! $b['tunggak'])<x-cap s="Lunas"/>@else{{ count($b['tunggak']) }} bulan: {{ collect($b['tunggak'])->take(4)->map(fn ($p) => tgl("$p-01", 'M Y'))->join(', ') }}{{ count($b['tunggak']) > 4 ? ' (+'.(count($b['tunggak']) - 4).')' : '' }}@endif</td><td class="kanan angka"><b>{{ rp($b['total']) }}</b></td></tr>
    @endforeach
    </x-tabel>
</div>
@endif
@endsection
