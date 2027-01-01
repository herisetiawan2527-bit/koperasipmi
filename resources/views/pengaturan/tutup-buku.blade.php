@extends('layout')
@section('isi')
@php($u = auth()->user())
<x-judul h="Tutup buku bulanan" p="Bulan yang sudah ditutup terkunci dan tidak dapat menerima transaksi atau jurnal baru. Koreksi setelah tutup buku dicatat sebagai jurnal balik di bulan berjalan yang masih terbuka."/>
<div class="kotak"><form class="saring" method="get"><label>Pilih bulan yang akan ditutup<input type="month" name="bulan" max="{{ now()->startOfMonth()->subMonth()->format('Y-m') }}" value="{{ $bulan }}" data-kirim></label>
    @can('pengaturan_tutup_buku.tambah')@if ($sudah)<button type="button" class="btn" disabled>Sudah ditutup</button>@else<button type="button" class="btn" data-jendela="/pengaturan/tutup-buku/{{ $bulan }}/tutup"><x-ikon n="kunci"/>Tutup buku {{ tgl("$bulan-01", 'F Y') }}</button>@endif @endcan</form>
    <x-kpi :isi="[['Jumlah jurnal periode ini', number_format($kini->n ?? 0, 0, ',', '.')], ['Total debit', rp($kini->total ?? 0)], ['Total kredit', rp($kini->total ?? 0)]]"/></div>
<div class="kotak jarak"><h2>Periode yang sudah ditutup</h2><x-tabel :kolom="['Periode', '>Jumlah jurnal', '>Total debit/kredit', 'Catatan', 'Ditutup oleh dan waktu', ...($u->superAdmin() ? ['>Aksi'] : [])]" :isi="$daftar" kosong="Belum ada periode yang ditutup buku.">
@foreach ($daftar as $p)<tr><td><b>{{ tgl("{$p->periode}-01", 'F Y') }}</b></td><td class="kanan angka">{{ $per[$p->periode]->n ?? 0 }}</td><td class="kanan angka">{{ rp($per[$p->periode]->total ?? 0) }}</td><td>{{ $p->catatan ?: '-' }}</td><td>{{ $p->name }}<small>{{ tgl($p->created_at, 'j M Y H.i') }}</small></td>@if ($u->superAdmin())<td class="kanan"><button type="button" class="btn garis mini" data-jendela="/pengaturan/tutup-buku/{{ $p->periode }}/buka">Buka kembali</button></td>@endif</tr>@endforeach
</x-tabel></div>
@endsection
