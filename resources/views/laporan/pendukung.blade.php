@extends('layout')
@section('isi')
@php($q = http_build_query($f))
@php([$judul, $ket] = App\Services\LaporanService::daftar()[$jenis])
<a class="balik" href="/laporan"><x-ikon n="kiri"/>Semua laporan</a>
<x-judul :h="$judul" :p="$ket">
    @if ($jenis === 'realisasi-anggaran')<a class="btn garis" href="/laporan/anggaran?tahun={{ $l['tahun_anggaran'] ?? date('Y') }}"><x-ikon n="pena"/>{{ $boleh ? 'Isi anggaran' : 'Lihat anggaran' }}</a>@endif
    @if ($l)<a class="btn garis" href="/laporan/{{ $jenis }}/xlsx?{{ $q }}"><x-ikon n="unduh"/>Ekspor Excel</a>@can('laporan.cetak')<a class="btn" href="/cetak/{{ $jenis }}?{{ $q }}"><x-ikon n="cetak"/>Cetak / PDF</a>@endcan @endif
</x-judul>
<div class="kotak">
    <form class="saring" method="get">@if ($jenis !== 'pembagian-shu')<x-periode :f="$f" :label="in_array($jenis, ['rekap', 'umur-tunggakan', 'simpanan-per-unit', 'daftar-pinjaman', 'daftar-anggota', 'daftar-aset-tetap', 'bagan-akun', 'analisa-keuangan', 'tunggakan-simpanan']) ? 'Periode acuan' : 'Periode'"/>@endif
        @if ($jenis === 'daftar-jurnal')<label>Sumber transaksi<select name="sumber" data-kirim><option value="">Semua sumber transaksi</option>@foreach (App\Support\Sumber::JURNAL as $k => $n)<option value="{{ $k }}" @selected(($f['sumber'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></label><label class="lebar">Cari jurnal<input type="search" name="cari" value="{{ $f['cari'] ?? '' }}" placeholder="No. jurnal, keterangan, akun"></label>
        @elseif ($jenis === 'buku-besar')<label class="lebar">Akun<select name="akun" data-kirim>@foreach ($akun as $a)<option value="{{ $a->kode }}" @selected(($f['akun'] ?? '1101') == $a->kode)>{{ $a->kode }} {{ $a->nama }}</option>@endforeach</select></label>
        @elseif ($jenis === 'kartu-anggota')<label class="lebar">Anggota<select name="anggota_id" data-kirim>@foreach ($anggota as $a)<option value="{{ $a->id }}" @selected($f['anggota_id'] == $a->id)>{{ $a->nomor }} {{ $a->nama }}</option>@endforeach</select></label>
        @elseif ($jenis === 'pembagian-shu')<label>Tahun SHU<select name="tahun_shu" data-kirim>@foreach ($tahunShu as $t)<option @selected(($f['tahun_shu'] ?? $tahunKerja) == $t)>{{ $t }}</option>@endforeach</select></label>
        @elseif ($jenis === 'daftar-shu')<label>Tahun SHU<select name="tahun_shu" data-kirim>@foreach ($tahunShu as $t)<option @selected(($f['tahun_shu'] ?? $tahunKerja) == $t)>{{ $t }}</option>@endforeach</select></label><label class="centang"><input type="checkbox" name="saring_bayar" value="1" data-kirim @checked($f['saring_bayar'] ?? false)>Saring tanggal bayar sesuai periode</label>@endif
        @if ($pilihJenis)<label>Jenis simpanan<select name="jenis" data-kirim>@if ($pilihUnit)<option value="">Semua jenis</option>@endif @foreach ($pilihJenis as $k => $n)<option value="{{ $k }}" @selected(($f['jenis'] ?? '') == $k)>{{ $n }}</option>@endforeach</select></label>@endif
        @if ($pilihUnit)<label>Unit kerja<select name="unit" data-kirim><option value="">Semua unit</option>@foreach ($pilihUnit as $k => $n)<option value="{{ $k }}" @selected(($f['unit'] ?? '') == $k)>{{ $n }}</option>@endforeach</select></label>@endif
    </form>
    @if ($jenis === 'realisasi-anggaran' && $l && ! $l['anggaran'])<p class="awas mb-4">Anggaran tahun {{ $l['tahun_anggaran'] }} belum diisi, jadi yang tampil baru realisasinya.</p>@endif
    @if ($galat)<p class="awas">{{ $galat }}</p>@else<h2>{{ $l['judul'] }}</h2><p class="kecil mb-4">{{ $l['sub'] }}</p><x-tabel-laporan :l="$l"/>@endif
</div>
@endsection
