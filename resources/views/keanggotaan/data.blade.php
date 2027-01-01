@extends('layout')
@section('isi')
<x-judul h="Data anggota" p="Saldo setiap orang dihitung otomatis dari riwayat transaksinya.">
    @can('keanggotaan_data.tambah')<a class="btn garis" href="/keanggotaan/data/impor"><x-ikon n="unduh"/>Impor anggota</a><button type="button" class="btn" data-jendela="/keanggotaan/data/tambah"><x-ikon n="tambah"/>Tambah anggota</button>@endcan
</x-judul>
<div class="kotak">
    <form class="saring" method="get">
        <label class="lebar">Cari<input type="search" name="cari" value="{{ $cari }}" placeholder="Cari nama, nomor anggota, atau unit"></label>
        <input type="hidden" name="jenis" value="{{ $jenis }}">
        <div class="pilihan">@foreach (['Semua', 'Aktif', 'Penabung'] as $x)<a href="{{ request()->fullUrlWithQuery(['jenis' => $x, 'page' => null]) }}" @if ($x === $jenis) aria-current="true" @endif>{{ $x }}</a>@endforeach</div>
        <label>Status<select name="status" data-kirim>@foreach (['Semua' => 'Semua status', 'Aktif' => 'Aktif', 'Calon' => 'Calon', 'Keluar' => 'Keluar'] as $k => $l)<option value="{{ $k }}" @selected($k === $status)>{{ $l }}</option>@endforeach</select></label>
    </form>
    <x-tabel :kolom="['No. anggota', 'Nama dan unit', 'Jenis', '>Simpanan', '>Tabungan', '>Sisa pinjaman', 'Status', '>Aksi']" :isi="$daftar" kosong="Tidak ada anggota yang sesuai dengan pencarian atau filter.">
    @foreach ($daftar as $a)
        <tr><td class="angka">{{ $a->nomor }}</td><td><b>{{ $a->nama }}</b><small>{{ $a->unit?->nama ?? 'Tanpa unit' }}, masuk {{ tgl($a->tanggal_masuk) }}{{ $a->contoh ? ', data contoh' : '' }}</small></td><td>{{ $a->jenis }}</td>
        <td class="kanan angka">{{ $a->jenis === 'Penabung' ? '-' : rp($a->simpanan_n) }}</td><td class="kanan angka">{{ rp($a->tabungan_n) }}</td><td class="kanan angka">{{ $a->pinjaman_n ? rp($a->pinjaman_n) : '-' }}</td><td><x-cap :s="$a->status"/></td>
        <td><div class="sel"><a class="btn garis mini" href="/keanggotaan/data/{{ $a->id }}">Kartu dan riwayat</a>@can('keanggotaan_data.ubah')@if ($a->status !== 'Keluar')<button type="button" class="btn garis mini" data-jendela="/keanggotaan/data/{{ $a->id }}/ubah">Ubah</button>@endif @endcan</div></td></tr>
    @endforeach
    <x-slot:kaki><tr><td colspan="3">Total ({{ $daftar->total() }} anggota)</td><td class="kanan angka">{{ rp($total[0]) }}</td><td class="kanan angka">{{ rp($total[1]) }}</td><td class="kanan angka">{{ rp($total[2]) }}</td><td></td><td></td></tr></x-slot:kaki>
    </x-tabel>
    {{ $daftar->links() }}
</div>
<p class="pengantar jarak">Menampilkan {{ $daftar->total() }} dari {{ $semua }} anggota.</p>
@endsection
