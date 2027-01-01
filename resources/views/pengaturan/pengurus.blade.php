@extends('layout')
@section('isi')
<x-judul h="Pengurus koperasi" p="Laporan dan cetakan otomatis memakai nama pengurus yang menjabat sesuai tanggal periode laporan."/>
@if ($formulir)<x-borang :isi="$formulir"/>@endif
<div class="kotak jarak"><h2>Susunan pengurus dan pengawas ({{ $daftar->count() }})</h2><x-tabel :kolom="['Jabatan', 'Nama dan gelar', 'Masa bakti', 'Status', 'Tanda tangan', ...($formulir ? ['>Aksi'] : [])]" :isi="$daftar" kosong="Belum ada pengurus. Tambahkan supaya nama di tanda tangan laporan terisi.">
@foreach ($daftar as $p)<tr><td><b>{{ $p->jabatan }}</b></td><td>{{ $p->nama }}</td><td>{{ tgl($p->mulai) }} s.d. {{ tgl($p->selesai) }}</td><td><x-cap :s="$p->aktif ? 'Aktif' : 'Nonaktif'"/></td><td>@if ($p->gambar)<img src="{{ $p->gambar }}" alt="Tanda tangan {{ $p->nama }}" class="h-9 w-auto">@else - @endif</td>
@if ($formulir)<td class="kanan"><button type="button" class="btn garis mini" data-jendela="/pengaturan/pengurus/{{ $p->id }}/ubah">Ubah</button></td>@endif</tr>@endforeach
</x-tabel></div>
@endsection
