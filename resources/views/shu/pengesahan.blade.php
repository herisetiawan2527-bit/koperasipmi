@extends('layout')
@section('isi')
<x-judul h="Pemeriksaan dan pengesahan SHU" p="Draf diperiksa Pengawas, lalu disahkan Ketua setelah RAT. Setelah itu angka dikunci dan dijurnal ke utang SHU, jasa pengurus, souvenir, cadangan, dan selisih pembulatan."/>
@if (! $s)
<p class="awas">Belum ada draf SHU yang tersimpan. Hitung dan simpan draf lewat menu <a href="/shu/perhitungan">Perhitungan</a>.</p>
@else
<div class="saringan"><div class="pilihan">@foreach ($daftar as $d)<a href="/shu/pengesahan?tahun={{ $d->tahun }}" @if ($d->tahun === $s->tahun) aria-current="true" @endif>{{ $d->tahun }}, {{ $d->status }}</a>@endforeach</div></div>
<x-langkah :sampai="array_search($s->status, ['Draf', 'Diperiksa', 'Disahkan', 'Dibayar'])" :isi="[['Draf', $nama[$s->dibuat_oleh] ?? 'Bendahara'], ['Diperiksa', $nama[$s->diperiksa_oleh] ?? 'Pengawas'], ['Disahkan', $nama[$s->disahkan_oleh] ?? 'Ketua, setelah RAT'], ['Dibayar', 'Tunai, transfer, atau tabungan']]"/>
<div class="kisi k2">
    <div class="kotak self-start"><div class="kepala"><h2>SHU tahun {{ $s->tahun }}</h2><x-cap :s="$s->status"/></div>
        <x-rinci :baris="[['SHU bersih', rp($s->hasil['bersih']), 1], ['Utang jasa pengurus (2202)', rp($s->hasil['pengurus'])], ['Utang souvenir (2203)', rp($s->hasil['souvenir'])], ['Dana cadangan (3201)', rp($s->hasil['cadangan'])], ['Utang SHU anggota (2201)', rp($s->hasil['dibagikan'])], ['Selisih pembulatan (3302)', rp($s->hasil['pembulatan'])]]"/>
        @if ($s->catatan_pengawas)<p class="kecil mt-3">Catatan Pengawas: {{ $s->catatan_pengawas }}</p>@endif @if ($s->catatan_rat)<p class="kecil">Catatan RAT: {{ $s->catatan_rat }}</p>@endif
        <div class="sel mt-3"><x-jurnal :id="$s->jurnal_id"/></div></div>
    @if ($formulir)<x-borang :isi="$formulir"/>@else<div class="kotak self-start"><h2>Tindakan berikutnya</h2><p>{{ ['Draf' => 'Menunggu pemeriksaan Pengawas.', 'Diperiksa' => 'Menunggu pengesahan Ketua setelah RAT.', 'Disahkan' => 'SHU siap dibayarkan lewat menu Pembayaran.', 'Dibayar' => 'Semua SHU tahun ini sudah dibayarkan.'][$s->status] }}</p></div>@endif
</div>
<div class="kotak jarak"><h2>Rincian anggota ({{ $rincian->count() }})</h2><x-tabel :kolom="['Nama', '>Modal', '>Jasa', '>SHU bulat', 'Status']" :isi="$rincian">
@foreach ($rincian as $r)<tr><td><b>{{ $r->anggota->nama }}</b><small>{{ $r->anggota->nomor }}</small></td><td class="kanan angka">{{ rp($r->modal) }}</td><td class="kanan angka">{{ rp($r->jasa) }}</td><td class="kanan angka"><b>{{ rp($r->nominal) }}</b></td><td><x-cap :s="$r->tanggal_bayar ? 'Dibayar' : 'Belum'"/></td></tr>@endforeach
</x-tabel></div>
@endif
@endsection
