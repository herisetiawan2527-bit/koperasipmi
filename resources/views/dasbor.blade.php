@extends('layout')
@section('isi')
@php($u = auth()->user())
<x-judul h="Ringkasan koperasi" :p="'Seluruh angka dihitung langsung dari jurnal dan transaksi per tahun '.$tahun.'.'">
    @if ($kosong)<button type="button" class="btn garis" data-jendela="/data/contoh">Isi data contoh</button>@endif
    @if ($contoh)<button type="button" class="btn garis" data-jendela="/data/contoh/hapus">Hapus contoh ({{ $contoh }})</button>@endif
    @if ($u->superAdmin() && $jurnal->debit)<button type="button" class="btn garis" data-jendela="/data/reset">Reset transaksi</button>@endif
</x-judul>
@if ($masalah)<div class="galat mb-4" role="alert">Ada selisih antara buku besar dan rincian transaksi. Periksa jurnal manual atau transaksi yang dicatat langsung.<ul>@foreach ($masalah as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
@if ($daftarTunggu)<p class="awas mb-4">{{ $daftarTunggu }} akun baru menunggu persetujuan akses. <a href="/pengaturan/pengguna">Buka daftar pengguna</a></p>@endif
<div class="kisi k2">
    <div class="panel"><p>Kas dan bank yang siap dipakai</p><div class="besar angka">{{ rp($saldo['kas'] + $saldo['bank']) }}</div><div class="deret">
        <div><span>Saldo kas (1101)</span><b class="angka">{{ rp($saldo['kas']) }}</b></div><div><span>Saldo bank (1102)</span><b class="angka">{{ rp($saldo['bank']) }}</b></div><div><span>SHU berjalan {{ $tahun }}</span><b class="angka">{{ rp($pendapatan - $beban) }}</b></div>
    </div></div>
    <div class="kotak"><h2>Pinjaman menunggu</h2><p class="angka text-4xl font-extrabold tracking-tight mb-3">{{ $menunggu['angsuran'] + $menunggu['talangan'] }}</p>
        <x-rinci :baris="[['Angsuran dan top up', (string) $menunggu['angsuran']], ['Talangan', (string) $menunggu['talangan']], ['Persetujuan lainnya', (string) $menunggu['lain']]]"/>
        @can('pinjaman.lihat')<div class="aksi mt-3"><a class="btn mini" href="/pinjaman/persetujuan">Buka persetujuan</a></div>@endcan</div>
</div>
<div class="kpi jarak">
    @foreach ([['Piutang anggota (1201 dan 1203)', rp($saldo['piutang']), 'Pinjaman angsuran dan talangan'], ['Simpanan (pokok dan wajib)', rp($saldo['simpanan']), 'Ekuitas anggota'], ['Tabungan (kewajiban)', rp($saldo['tabungan']), 'Titipan anggota'],
        ['Tunggakan', rp($tunggak['total']), "{$tunggak['nama']}: {$tunggak['orang']} menunggak. Pinjaman lewat tempo: {$tunggak['pinjaman']}."], ['Talangan jatuh tempo', rp($lewat['total']), "{$lewat['n']} talangan melewati jatuh tempo"]] as $k)
    <div><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b><small>{{ $k[2] }}</small></div>
    @endforeach
</div>
<div class="kisi k2 jarak">
    <div class="kotak"><div class="kepala"><div><h2>Pendapatan dan beban bulanan {{ $tahun }}</h2><p>Total pendapatan {{ rp($pendapatan) }}, total beban {{ rp($beban) }}</p></div></div><div class="gambar"><canvas data-grafik='@json($grafik)' role="img" aria-label="Grafik pendapatan dan beban per bulan {{ $tahun }}"></canvas></div></div>
    <div class="kisi content-start">
        <div class="kotak"><h2>Keanggotaan dan jurnal</h2><x-rinci :baris="[['Total terdaftar', (string) $anggota->total], ['Anggota aktif', (string) (int) $anggota->aktif], ['Penabung', (string) (int) $anggota->penabung], ['Calon anggota', (string) (int) $anggota->calon], ['Persetujuan menunggu lintas modul', (string) array_sum($menunggu)]]"/>
            <p class="mt-3">@if ($jurnal->debit === $jurnal->kredit)<x-cap :s="'Jurnal seimbang, '.rp($jurnal->debit)" warna="ok"/>@else<x-cap s="Jurnal tidak seimbang" warna="merah"/>@endif</p></div>
        <div class="kotak"><h2>Akses cepat</h2><div class="pilihan">
            @foreach ([['keanggotaan_data.lihat', 'keanggotaan/data', 'Data anggota'], ['simpanan.lihat', 'simpanan/setoran', 'Setoran massal simpanan'], ['kas_bank.lihat', 'kas/pengeluaran', 'Pengeluaran dan persetujuan'], ['pengaturan_akun.lihat', 'pengaturan/akun', 'Daftar akun dan jurnal'], ['pengaturan_pengguna.lihat', 'pengaturan/pengguna', 'Pengguna'], ['pengaturan_log.lihat', 'pengaturan/log', 'Log aktivitas']] as [$izin, $url, $n])@can($izin)<a href="/{{ $url }}">{{ $n }}</a>@endcan @endforeach
            @if ($u->superAdmin())<a href="/pengaturan/impor-saldo-awal">Impor saldo awal</a><a href="/pengaturan/cadangan">Cadangan data</a>@endif
        </div></div>
    </div>
</div>
@if ($ringkas)
<section class="kotak jarak" id="ringkasan"><div class="kepala"><div><h2>Ringkasan top up dan talangan</h2><p>Dihitung langsung dari satu sumber data transaksi.</p></div></div>
    <form class="saring" method="get" action="/#ringkasan"><label>Waktu<select name="waktu" data-kirim>@foreach (['hari_ini' => 'Hari ini', 'bulan_ini' => 'Bulan ini', 'tahun_ini' => 'Tahun ini', 'rentang' => 'Rentang tanggal', 'semua' => 'Semua waktu'] as $k => $l)<option value="{{ $k }}" @selected($ringkas['waktu'] === $k)>{{ $l }}</option>@endforeach</select></label>
        @if ($ringkas['waktu'] === 'rentang')<label>Dari<input type="date" name="dari" value="{{ $ringkas['dari'] }}" data-kirim></label><label>Sampai<input type="date" name="sampai" value="{{ $ringkas['sampai'] }}" data-kirim></label>@endif
        <label class="lebar">Anggota<select name="anggota" data-kirim><option value="">Semua anggota</option>@foreach ($orang as $id => $n)<option value="{{ $id }}" @selected($ringkas['anggota'] === $id)>{{ $n }}</option>@endforeach</select></label></form>
    <div class="kpi !mb-0">@foreach ($ringkas['isi'] as $k)<div><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b>@isset($k[2])<a class="text-sm font-semibold" href="/{{ $k[2] }}">Buka menu</a>@endisset</div>@endforeach</div>
</section>
@endif
@endsection
