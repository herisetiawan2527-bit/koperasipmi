@extends('layout')
@section('isi')
@php($boleh = auth()->user()->boleh('pengaturan_pengguna.ubah'))
<x-judul h="Manajemen pengguna" p="Tambahkan pengguna langsung dari data anggota memakai username dan password, atau atur akses akun yang mendaftar sendiri. Minimal harus ada satu Super Admin aktif.">
    @if ($boleh)<button type="button" class="btn" data-jendela="/pengaturan/pengguna/tambah"><x-ikon n="tambah"/>Tambah pengguna</button>@endif
</x-judul>
@if ($menunggu)<p class="awas mb-4">{{ $menunggu }} akun menunggu persetujuan akses.</p>@endif
@unless ($boleh)<p class="kabar mb-4">Peran Anda ({{ auth()->user()->peran->nama }}) hanya memiliki akses lihat pada daftar pengguna.</p>@endunless
<div class="kotak"><x-tabel :kolom="['Pengguna', 'Username / email', 'Peran', 'Tautan anggota', 'Status', 'Diperbarui', ...($boleh ? ['>Aksi'] : [])]">
@foreach ($daftar as $u)<tr><td><b>{{ $u->name }}</b>@if ($u->id === $pertama)<small>Super Admin pertama</small>@endif</td><td>{{ $u->username ? "@{$u->username}" : $u->email }}@if ($u->username && $u->email)<small>{{ $u->email }}</small>@endif</td><td>{{ $u->peran->nama ?? 'Belum ditetapkan' }}</td><td>{{ $u->anggota->nama ?? '-' }}</td>
<td>@if (! $u->aktif)<x-cap s="Nonaktif" warna="merah"/>@elseif ($u->menunggu)<x-cap s="Menunggu" warna="tunggu"/>@else<x-cap s="Aktif"/>@endif</td><td>{{ $u->updated_at?->translatedFormat('j M Y H.i') }}</td>@if ($boleh)<td class="kanan"><button type="button" class="btn garis mini" data-jendela="/pengaturan/pengguna/{{ $u->id }}/akses">Atur akses</button></td>@endif</tr>@endforeach
</x-tabel>{{ $daftar->links() }}</div>
@endsection
