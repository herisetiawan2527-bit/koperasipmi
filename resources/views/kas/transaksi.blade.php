@extends('layout')
@section('isi')
@php($u = auth()->user())
<x-judul :h="$judul" :p="$teks"/>
@if ($formulir)<x-borang :isi="$formulir"/>@if ($tutup)<p class="kecil mt-3">Buku sudah ditutup sampai {{ tgl($tutup.'-01', 'F Y') }}. Pakai tanggal pada bulan yang masih terbuka.</p>@endif @endif
<div class="kotak jarak"><h2>Riwayat transaksi</h2>
    <x-tabel :kolom="['Tanggal', 'Kategori dan keterangan', 'Jurnal (D / K)', '>Nominal', 'Status', '>Aksi']" :isi="$daftar" kosong="Belum ada transaksi pada kategori ini.">
    @foreach ($daftar as $k)
        <tr><td>{{ tgl($k->tanggal) }}<small>{{ $k->nomor }}</small></td><td><b>{{ in_array($k->tipe, ['penerimaan', 'pengeluaran']) ? ($k->tipe === 'penerimaan' ? $k->kredit : $k->debit)->nama : App\Services\KasService::TIPE[$k->tipe] }}</b><small>{{ $k->keterangan }}, oleh {{ $k->pembuat->name }}</small></td>
        <td><small>D: {{ $k->debit->nama }}</small><small>K: {{ $k->kredit->nama }}</small></td><td class="kanan angka"><b>{{ rp($k->nominal) }}</b></td>
        <td><x-cap :s="['Diajukan' => 'Menunggu Ketua', 'Selesai' => 'Diposting'][$k->status] ?? $k->status" :warna="['Diajukan' => 'tunggu', 'Selesai' => 'ok'][$k->status] ?? 'merah'"/>@if ($k->alasan)<small>{{ $k->alasan }}</small>@endif</td>
        <td><div class="sel"><x-jurnal :id="$k->jurnal_id"/>@if ($k->bukti)<a class="btn garis mini" href="/kas/{{ $k->id }}/bukti" target="_blank" rel="noopener">Bukti</a>@endif
            @if ($k->status === 'Diajukan' && $u->boleh('kas_bank.setujui'))@if ($k->dibuat_oleh === $u->id && ! $u->superAdmin())<x-cap s="Input sendiri"/>@else<button type="button" class="btn mini" data-jendela="/kas/{{ $k->id }}/putuskan">Setujui atau tolak</button>@endif @endif
            @if (in_array($k->status, ['Diajukan', 'Selesai']) && $u->boleh('kas_bank.batalkan'))<button type="button" class="btn garis mini" data-jendela="/kas/{{ $k->id }}/batal">Batalkan</button>@endif
            <x-koreksi jenis="kas" :id="$k->id" :ubah="in_array($k->status, ['Diajukan', 'Selesai'])"/></div></td></tr>
    @endforeach
    </x-tabel>{{ $daftar->links() }}</div>
@endsection
