@extends('layout')
@section('isi')
@php($u = auth()->user())
<x-judul h="Dasbor">
    @if ($kosong)<button type="button" class="btn garis" data-jendela="/data/contoh">Isi data contoh</button>@endif
    @if ($contoh)<button type="button" class="btn garis" data-jendela="/data/contoh/hapus">Hapus contoh ({{ $contoh }})</button>@endif
    @if ($u->superAdmin() && $jurnal->debit)<button type="button" class="btn garis" data-jendela="/data/reset">Reset transaksi</button>@endif
</x-judul>
@if ($masalah)<div class="galat mb-4" role="alert">Ada selisih antara buku besar dan rincian transaksi. Periksa jurnal manual atau transaksi yang dicatat langsung.<ul>@foreach ($masalah as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
@if ($daftarTunggu)<p class="awas mb-4">{{ $daftarTunggu }} akun baru menunggu persetujuan akses. <a href="/pengaturan/pengguna">Buka daftar pengguna</a></p>@endif
<div class="kisi k2">
    <section class="panel"><p>Kas dan bank</p><div class="besar">{{ rp($saldo['kas'] + $saldo['bank']) }}</div><div class="deret">
        <div><span>Kas</span><b class="angka">{{ rp($saldo['kas']) }}</b></div><div><span>Bank</span><b class="angka">{{ rp($saldo['bank']) }}</b></div><div><span>SHU berjalan {{ $tahun }}</span><b class="angka">{{ rp($shu) }}</b></div>
    </div></section>
    <section class="kotak"><h2>Menunggu persetujuan</h2><div class="tunggu">
        @foreach ([['biru', 'Pinjaman dan top up', $menunggu['angsuran']], ['ungu', 'Talangan', $menunggu['talangan']], ['jingga', 'Lainnya', $menunggu['lain']]] as [$w, $n, $x])<div class="{{ $w }}"><span>{{ $n }}</span><b class="angka">{{ $x }}</b></div>@endforeach
        </div>@can('pinjaman.lihat')<div class="aksi mt-4"><a class="btn garis mini" href="/pinjaman/persetujuan">Buka persetujuan pinjaman</a></div>@endcan</section>
</div>
<div class="warna">
    @foreach ([['biru', 'pinjam', 'Piutang anggota', $saldo['piutang'], ''], ['toska', 'dompet', 'Simpanan pokok dan wajib', $saldo['simpanan'], ''], ['jingga', 'kas', 'Tabungan anggota', $saldo['tabungan'], ''],
        ['rona', 'jam', 'Tunggakan', $tunggak['total'], "{$tunggak['orang']} anggota, {$tunggak['pinjaman']} pinjaman lewat tempo"], ['ungu', 'kilat', 'Talangan jatuh tempo', $lewat['total'], "{$lewat['n']} talangan"]] as [$w, $i, $n, $x, $k])
    <div class="{{ $w }}"><i><x-ikon :n="$i"/></i><span>{{ $n }}</span><b class="angka">{{ rp($x) }}</b>@if ($k)<small>{{ $k }}</small>@endif</div>
    @endforeach
</div>
<div class="kisi k2">
    <section class="kotak"><h2>Pendapatan dan beban 12 bulan terakhir</h2><div class="gambar"><canvas data-grafik='@json($grafik)' role="img" aria-label="Grafik pendapatan dan beban per bulan"></canvas></div></section>
    <section class="kotak"><div class="kepala"><h2>Anggota</h2><span><b class="angka">{{ $anggota->total }}</b> terdaftar</span></div>
        <div class="donat"><canvas data-grafik='@json($donat)' role="img" aria-label="Aktif {{ (int) $anggota->aktif }}, Penabung {{ (int) $anggota->penabung }}, Calon {{ (int) $anggota->calon }}"></canvas></div>
        <p class="mt-4">@if ($jurnal->debit === $jurnal->kredit)<x-cap :s="'Jurnal seimbang, '.rp($jurnal->debit)" warna="ok"/>@else<x-cap s="Jurnal tidak seimbang" warna="merah"/>@endif</p></section>
</div>
<section class="kotak jarak"><h2>Pintasan</h2><div class="pintas">
    @foreach ([['keanggotaan_data.lihat', 'keanggotaan/data', 'Data anggota', 'orang', 'biru'], ['simpanan.lihat', 'simpanan/setoran', 'Setoran simpanan', 'dompet', 'toska'], ['kas_bank.lihat', 'kas/pengeluaran', 'Pengeluaran', 'kas', 'jingga'], ['pengaturan_akun.lihat', 'pengaturan/akun', 'Daftar akun', 'buku', 'ungu'], ['pengaturan_pengguna.lihat', 'pengaturan/pengguna', 'Pengguna', 'kunci', 'rona'], ['pengaturan_log.lihat', 'pengaturan/log', 'Log aktivitas', 'jam', 'biru']] as [$izin, $url, $n, $i, $w])@can($izin)<a class="{{ $w }}" href="/{{ $url }}"><i><x-ikon :n="$i"/></i>{{ $n }}</a>@endcan @endforeach
    @if ($u->superAdmin())<a class="toska" href="/pengaturan/impor-saldo-awal"><i><x-ikon n="tambah"/></i>Impor saldo awal</a><a class="jingga" href="/pengaturan/cadangan"><i><x-ikon n="unduh"/></i>Cadangan data</a>@endif
</div></section>
@if ($ringkas)
<section class="kotak jarak" id="ringkasan"><div class="kepala"><div><h2>Ringkasan top up dan talangan</h2></div></div>
    <form class="saring" method="get" action="/#ringkasan"><label>Waktu<select name="waktu" data-kirim>@foreach (['hari_ini' => 'Hari ini', 'bulan_ini' => 'Bulan ini', 'tahun_ini' => 'Tahun ini', 'rentang' => 'Rentang tanggal', 'semua' => 'Semua waktu'] as $k => $l)<option value="{{ $k }}" @selected($ringkas['waktu'] === $k)>{{ $l }}</option>@endforeach</select></label>
        @if ($ringkas['waktu'] === 'rentang')<label>Dari<input type="date" name="dari" value="{{ $ringkas['dari'] }}" data-kirim></label><label>Sampai<input type="date" name="sampai" value="{{ $ringkas['sampai'] }}" data-kirim></label>@endif
        <label class="lebar">Anggota<select name="anggota" data-kirim><option value="">Semua anggota</option>@foreach ($orang as $id => $n)<option value="{{ $id }}" @selected($ringkas['anggota'] === $id)>{{ $n }}</option>@endforeach</select></label></form>
    <div class="kpi sorot !mb-0">@foreach ($ringkas['isi'] as $k)<div><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b>@isset($k[2])<a class="text-sm" href="/{{ $k[2] }}">Lihat</a>@endisset</div>@endforeach</div>
</section>
@endif
@endsection
