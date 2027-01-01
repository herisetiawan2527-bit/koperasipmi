@extends('layout')
@section('isi')
<x-judul h="Cocokkan saldo kas dan bank" p="Masukkan hasil hitung uang kas dan saldo akhir rekening koran, lalu bandingkan dengan saldo buku dari jurnal."/>
@if ($formulir)<x-borang :isi="$formulir"/>@endif
<div class="kotak jarak"><h2>Riwayat pencocokan saldo</h2>
    <x-tabel :kolom="['Tanggal', '>Selisih kas', '>Selisih bank', 'Catatan', 'Oleh', '>Aksi']" :isi="$daftar" kosong="Belum ada riwayat pencocokan saldo.">
    @foreach ($daftar as $x)@php($k = $x->kas_fisik - $x->kas_buku)@php($b = $x->bank_koran - $x->bank_buku)
        <tr><td>{{ tgl($x->tanggal) }}</td><td class="kanan angka">@if ($k)<b class="text-merah">{{ rp($k) }}</b>@else Rp0 @endif<small>fisik {{ rp($x->kas_fisik) }}</small></td><td class="kanan angka">@if ($b)<b class="text-merah">{{ rp($b) }}</b>@else Rp0 @endif<small>koran {{ rp($x->bank_koran) }}</small></td><td>{{ $x->catatan ?: '-' }}</td><td>{{ $x->user->name }}</td><td><div class="sel"><x-koreksi jenis="rekonsiliasi" :id="$x->id"/></div></td></tr>
    @endforeach
    </x-tabel>{{ $daftar->links() }}</div>
@endsection
