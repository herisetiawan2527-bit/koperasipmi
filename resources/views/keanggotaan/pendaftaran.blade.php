@extends('layout')
@section('isi')
<x-judul h="Pendaftaran calon anggota" p="Yang menginput tidak boleh menyetujui pendaftarannya sendiri, kecuali Super Admin.">@can('keanggotaan_pendaftaran.tambah')<button type="button" class="btn" data-jendela="/keanggotaan/pendaftaran/tambah"><x-ikon n="tambah"/>Daftar calon anggota</button>@endcan</x-judul>
<div class="kotak">
    <x-tabel :kolom="['No. anggota', 'Nama calon', 'Jenis', 'Unit kerja', 'Tanggal daftar', 'Status', '>Aksi']" :isi="$daftar" kosong="Tidak ada calon anggota yang sedang menunggu persetujuan.">
    @foreach ($daftar as $a)
        <tr><td class="angka">{{ $a->nomor }}</td><td><b>{{ $a->nama }}</b></td><td>{{ $a->jenis }}</td><td>{{ $a->unit?->nama ?? '-' }}</td><td>{{ tgl($a->tanggal_masuk) }}</td><td><x-cap s="Calon"/></td>
        <td><div class="sel"><a class="btn garis mini" href="/keanggotaan/data/{{ $a->id }}">Kartu</a>@can('keanggotaan_pendaftaran.setujui')@if ($a->dibuat_oleh === auth()->id() && ! auth()->user()->superAdmin())<x-cap s="Input sendiri"/>@else<button type="button" class="btn mini" data-jendela="/keanggotaan/pendaftaran/{{ $a->id }}/putuskan">Setujui</button>@endif @endcan</div></td></tr>
    @endforeach
    </x-tabel>{{ $daftar->links() }}
</div>
@endsection
