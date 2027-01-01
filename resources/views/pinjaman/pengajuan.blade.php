@extends('layout')
@section('isi')
<x-judul h="Pengajuan pinjaman angsuran" :p="'Hanya anggota Aktif. Maksimal '.rp($aturan['pinjaman_maks']).', tenor '.$aturan['tenor_min'].' sampai '.$aturan['tenor_maks'].' bulan, dan satu pinjaman berjalan per anggota.'"/>
@if ($formulir)<x-borang :isi="$formulir"/>@endif
<div class="kotak jarak"><h2>Riwayat pengajuan dan pinjaman</h2>
    <x-tabel :kolom="['No. pinjaman', 'Anggota', 'Jenis', '>Pokok', 'Tenor', '>Sisa pokok', 'Status', '>Aksi']" :isi="$daftar" kosong="Belum ada data pengajuan pinjaman.">
    @foreach ($daftar as $p)
        <tr><td><b>{{ $p->nomor }}</b><small>{{ tgl($p->tanggal_ajukan) }}</small></td><td><b>{{ $p->anggota->nama }}</b><small>{{ $p->anggota->nomor }}</small></td><td>{{ isset($topup[$p->id]) ? 'Top up' : 'Baru' }}</td><td class="kanan angka">{{ rp($p->pokok) }}</td><td>{{ $p->tenor }} bln</td><td class="kanan angka">{{ rp(in_array($p->status, ['Ditolak', 'Dibatalkan']) ? 0 : $p->sisa_pokok) }}</td>
        <td><x-cap :s="$p->status"/>@if ($p->alasan_tolak)<small>{{ $p->alasan_tolak }}</small>@endif</td><td><div class="sel"><button type="button" class="btn garis mini" data-jendela="/pinjaman/{{ $p->id }}/jadwal">Rincian</button></div></td></tr>
    @endforeach
    </x-tabel>{{ $daftar->links() }}</div>
@endsection
