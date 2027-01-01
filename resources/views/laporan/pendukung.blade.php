@extends('layout')
@section('isi')
@php($q = http_build_query($f))
<x-judul h="Laporan pendukung" p="Pilih laporan rinci, ekspor ke Excel, atau buka pratinjau cetak dan unduh PDF.">
    @if ($l)<a class="btn garis" href="/laporan/{{ $jenis }}/xlsx?{{ $q }}"><x-ikon n="unduh"/>Ekspor Excel</a>@can('laporan.cetak')<a class="btn" href="/cetak/{{ $jenis }}?{{ $q }}"><x-ikon n="cetak"/>Cetak / PDF</a>@endcan @endif
</x-judul>
<nav class="tab lipat" aria-label="Pilihan laporan">@foreach (App\Services\LaporanService::PENDUKUNG as $k => [$n])<a href="/laporan/{{ $k === 'daftar-jurnal' ? $k : "pendukung/$k" }}?{{ http_build_query(array_intersect_key($f, array_flip(['mode', 'bulan', 'tahun', 'dari', 'sampai']))) }}" @if ($k === $jenis) aria-current="page" @endif>{{ $n }}</a>@endforeach</nav>
<div class="kotak">
    <form class="saring" method="get"><x-periode :f="$f" :label="in_array($jenis, ['rekap', 'umur-tunggakan']) ? 'Periode acuan' : 'Periode'"/>
        @if ($jenis === 'daftar-jurnal')<label>Sumber transaksi<select name="sumber" data-kirim><option value="">Semua sumber transaksi</option>@foreach (App\Support\Sumber::JURNAL as $k => $n)<option value="{{ $k }}" @selected(($f['sumber'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></label><label class="lebar">Cari jurnal<input type="search" name="cari" value="{{ $f['cari'] ?? '' }}" placeholder="No. jurnal, keterangan, akun"></label>
        @elseif ($jenis === 'buku-besar')<label class="lebar">Akun<select name="akun" data-kirim>@foreach ($akun as $a)<option value="{{ $a->kode }}" @selected(($f['akun'] ?? '1101') == $a->kode)>{{ $a->kode }} {{ $a->nama }}</option>@endforeach</select></label>
        @elseif ($jenis === 'kartu-anggota')<label class="lebar">Anggota<select name="anggota_id" data-kirim>@foreach ($anggota as $a)<option value="{{ $a->id }}" @selected($f['anggota_id'] == $a->id)>{{ $a->nomor }} {{ $a->nama }}</option>@endforeach</select></label>
        @elseif ($jenis === 'daftar-shu')<label>Tahun SHU<select name="tahun_shu" data-kirim>@foreach ($tahunShu as $t)<option @selected(($f['tahun_shu'] ?? date('Y')) == $t)>{{ $t }}</option>@endforeach</select></label><label class="centang"><input type="checkbox" name="saring_bayar" value="1" data-kirim @checked($f['saring_bayar'] ?? false)>Saring tanggal bayar sesuai periode</label>@endif
    </form>
    @if ($galat)<p class="awas">{{ $galat }}</p>@else<h2>{{ $l['judul'] }}</h2><p class="kecil mb-4">{{ $l['sub'] }}</p><x-tabel-laporan :l="$l"/>@endif
</div>
@endsection
