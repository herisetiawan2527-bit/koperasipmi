@extends('layout')
@section('isi')
<x-judul h="Pengaturan unit kerja" p="Daftar unit kerja yang digunakan pada formulir pendaftaran, data anggota, dan impor Excel anggota."/>
@if ($formulir)<x-borang :isi="$formulir"/>@endif
<div class="kotak jarak"><h2>Daftar unit kerja ({{ $unit->count() }})</h2><x-tabel :kolom="['Urut', 'Nama unit kerja', 'Keterangan', '>Anggota', 'Status', ...($formulir ? ['>Aksi'] : [])]" :isi="$unit" kosong="Belum ada data unit kerja tersimpan.">
@foreach ($unit as $u)<tr><td>{{ $u->urutan }}</td><td><b>{{ $u->nama }}</b></td><td>{{ $u->keterangan ?: '-' }}</td><td class="kanan angka">{{ $jumlah[$u->id] ?? 0 }}</td><td><x-cap :s="$u->aktif ? 'Aktif' : 'Nonaktif'"/></td>
@if ($formulir)<td><div class="sel"><button type="button" class="btn garis mini" data-jendela="/pengaturan/unit-kerja/{{ $u->id }}/ubah">Ubah</button><button type="button" class="btn garis mini" data-jendela="/pengaturan/unit-kerja/{{ $u->id }}/hapus">Hapus</button></div></td>@endif</tr>@endforeach
</x-tabel></div>
@endsection
