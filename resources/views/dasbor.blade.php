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
    <section class="kas"><p>Kas dan bank</p><div class="besar angka">{{ rp($saldo['kas'] + $saldo['bank']) }}</div>
        <dl><div><dt>Kas</dt><dd class="angka">{{ rp($saldo['kas']) }}</dd></div><div><dt>Bank</dt><dd class="angka">{{ rp($saldo['bank']) }}</dd></div><div><dt>SHU berjalan {{ $tahun }}</dt><dd class="angka">{{ rp($shu) }}</dd></div></dl></section>
    <section class="kotak"><h2>Menunggu persetujuan</h2>
        <x-rinci :baris="[['Pinjaman dan top up', (string) $menunggu['angsuran']], ['Talangan', (string) $menunggu['talangan']], ['Lainnya', (string) $menunggu['lain']]]"/>
        @can('pinjaman.lihat')<div class="aksi mt-4"><a class="btn garis mini" href="/pinjaman/persetujuan">Buka persetujuan pinjaman</a></div>@endcan</section>
</div>
<div class="kpi jarak">
    @foreach ([['Piutang anggota', rp($saldo['piutang']), ''], ['Simpanan pokok dan wajib', rp($saldo['simpanan']), ''], ['Tabungan anggota', rp($saldo['tabungan']), ''],
        ['Tunggakan', rp($tunggak['total']), "{$tunggak['orang']} anggota, {$tunggak['pinjaman']} pinjaman lewat tempo"], ['Talangan jatuh tempo', rp($lewat['total']), "{$lewat['n']} talangan"]] as $k)
    <div><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b>@if ($k[2])<small>{{ $k[2] }}</small>@endif</div>
    @endforeach
</div>
<div class="kisi k2 jarak">
    <div class="kotak"><div class="kepala"><div><h2>Pendapatan dan beban 12 bulan terakhir</h2></div></div><div class="gambar"><canvas data-grafik='@json($grafik)' role="img" aria-label="Grafik pendapatan dan beban per bulan"></canvas></div></div>
    <div class="kisi content-start">
        <div class="kotak"><h2>Anggota</h2><x-rinci :baris="[['Total terdaftar', (string) $anggota->total], ['Anggota aktif', (string) (int) $anggota->aktif], ['Penabung', (string) (int) $anggota->penabung], ['Calon anggota', (string) (int) $anggota->calon]]"/>
            <p class="mt-3">@if ($jurnal->debit === $jurnal->kredit)<x-cap :s="'Jurnal seimbang, '.rp($jurnal->debit)" warna="ok"/>@else<x-cap s="Jurnal tidak seimbang" warna="merah"/>@endif</p></div>
        <div class="kotak"><h2>Pintasan</h2><div class="pintasan">
            @foreach ([['keanggotaan_data.lihat', 'keanggotaan/data', 'Data anggota'], ['simpanan.lihat', 'simpanan/setoran', 'Setoran simpanan'], ['kas_bank.lihat', 'kas/pengeluaran', 'Pengeluaran'], ['pengaturan_akun.lihat', 'pengaturan/akun', 'Daftar akun'], ['pengaturan_pengguna.lihat', 'pengaturan/pengguna', 'Pengguna'], ['pengaturan_log.lihat', 'pengaturan/log', 'Log aktivitas']] as [$izin, $url, $n])@can($izin)<a href="/{{ $url }}">{{ $n }}</a>@endcan @endforeach
            @if ($u->superAdmin())<a href="/pengaturan/impor-saldo-awal">Impor saldo awal</a><a href="/pengaturan/cadangan">Cadangan data</a>@endif
        </div></div>
    </div>
</div>
@if ($ringkas)
<section class="kotak jarak" id="ringkasan"><div class="kepala"><div><h2>Ringkasan top up dan talangan</h2></div></div>
    <form class="saring" method="get" action="/#ringkasan"><label>Waktu<select name="waktu" data-kirim>@foreach (['hari_ini' => 'Hari ini', 'bulan_ini' => 'Bulan ini', 'tahun_ini' => 'Tahun ini', 'rentang' => 'Rentang tanggal', 'semua' => 'Semua waktu'] as $k => $l)<option value="{{ $k }}" @selected($ringkas['waktu'] === $k)>{{ $l }}</option>@endforeach</select></label>
        @if ($ringkas['waktu'] === 'rentang')<label>Dari<input type="date" name="dari" value="{{ $ringkas['dari'] }}" data-kirim></label><label>Sampai<input type="date" name="sampai" value="{{ $ringkas['sampai'] }}" data-kirim></label>@endif
        <label class="lebar">Anggota<select name="anggota" data-kirim><option value="">Semua anggota</option>@foreach ($orang as $id => $n)<option value="{{ $id }}" @selected($ringkas['anggota'] === $id)>{{ $n }}</option>@endforeach</select></label></form>
    <div class="kpi lima !mb-0">@foreach ($ringkas['isi'] as $k)<div><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b>@isset($k[2])<a class="text-sm" href="/{{ $k[2] }}">Lihat</a>@endisset</div>@endforeach</div>
</section>
@endif
@endsection
