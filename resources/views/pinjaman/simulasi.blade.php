@extends('layout')
@section('isi')
<x-judul h="Simulasi pinjaman angsuran" :p="'Khusus anggota Aktif. Jasa '.$aturan['jasa_pinjaman'].'% per bulan flat dari pokok awal. Pokok per bulan dibulatkan ke atas ke kelipatan '.rp($aturan['bulat_pokok']).', dan angsuran terakhir menyesuaikan sisa pokok.'"/>
<div class="kisi k2">
    <form class="kotak borang" method="get" @change="$el.requestSubmit()" x-data>
        <div class="isian">
            <x-isian :f="App\Support\Isian::uang('pokok', 'Nominal pinjaman', $pokok, 'Maksimal '.rp($aturan['pinjaman_maks']).'.')"/>
            <x-isian :f="App\Support\Isian::angka('tenor', 'Tenor (bulan)', $tenor, $aturan['tenor_min'], $aturan['tenor_maks'], 'Rentang '.$aturan['tenor_min'].' sampai '.$aturan['tenor_maks'].' bulan.')"/>
            <x-isian :f="App\Support\Isian::tanggal('cair', 'Perkiraan tanggal cair', $cair, null, null)"/>
        </div>
        @if ($galat)<p class="galat">{{ $galat }}</p>@endif
        @if ($h)<p class="kabar">Jasa bulanan flat {{ rp($h['jasa_bulanan']) }}, pokok bulanan {{ rp($h['pokok_bulanan']) }}.</p>@endif
        <div class="tombol"><button class="btn garis">Hitung</button>@if ($h)@can('pinjaman_pengajuan.tambah')<a class="btn" href="/pinjaman/pengajuan?pokok={{ $pokok }}&tenor={{ $tenor }}">Ajukan pinjaman ini</a>@endcan @endif</div>
    </form>
    @if ($h)<div class="panel"><p>Angsuran per bulan</p><div class="besar angka">{{ rp($h['normal']) }}</div><div class="deret"><div><b class="angka">{{ rp($h['terakhir']) }}</b><span>Angsuran terakhir, ke-{{ $tenor }}</span></div><div><b class="angka">{{ rp($h['total'] - $pokok) }}</b><span>Total jasa {{ $tenor }} bulan</span></div><div><b class="angka">{{ rp($h['total']) }}</b><span>Total pengembalian</span></div></div></div>@endif
</div>
@if ($h)
<div class="kotak jarak"><div class="kepala"><h2>Jadwal angsuran lengkap ({{ $tenor }} bulan)</h2><span class="cap">Pokok {{ rp($pokok) }}</span></div>
    <x-tabel :kolom="['Ke', 'Jatuh tempo', '>Pokok', '>Jasa', '>Total angsuran', '>Sisa pokok']">
    @foreach ($h['jadwal'] as $j)<tr><td>{{ $j['ke'] }}{{ $loop->last ? ' (akhir)' : '' }}</td><td>{{ tgl(App\Support\Hitung::jatuhTempo($cair, $j['ke'])) }}</td><td class="kanan angka">{{ rp($j['pokok']) }}</td><td class="kanan angka">{{ rp($j['jasa']) }}</td><td class="kanan angka"><b>{{ rp($j['pokok'] + $j['jasa']) }}</b></td><td class="kanan angka">{{ rp($j['sisa_sesudah']) }}</td></tr>@endforeach
    </x-tabel></div>
@endif
@endsection
