@extends('layout')
@section('isi')
<x-judul h="Cadangan data koperasi" p="Ekspor seluruh data dari database SQL ke dump .sql (MySQL atau MariaDB), Excel, atau JSON untuk arsip dan pindah server. Cadangan otomatis juga dibuat setiap malam di server."/>
<div class="kisi k3 mb-4">
    @foreach ([['sql', 'Dump .sql', 'Lengkap dan siap dipulihkan ke server baru.'], ['xlsx', 'Excel', 'Satu lembar untuk setiap jenis data.'], ['json', 'JSON', 'Untuk dibaca aplikasi lain.']] as [$j, $n, $t])<div class="kotak"><h2>{{ $n }}</h2><p class="kecil mb-4">{{ $t }}</p><a @class(['btn', 'garis' => $j !== 'sql']) href="/pengaturan/cadangan/{{ $j }}"><x-ikon n="unduh"/>Unduh {{ $n }}</a></div>@endforeach
</div>
<p class="awas mb-4">Berkas cadangan memuat data pribadi dan saldo anggota. Simpan di tempat yang aman dan jangan dibagikan.</p>
<div class="kotak"><h2>Ringkasan data</h2><p class="kecil mb-3">Total {{ number_format(array_sum($isi), 0, ',', '.') }} baris data</p><div class="ringkasan-data">@foreach ($isi as $l => $n)<div><span>{{ $l }}</span><b class="angka">{{ number_format($n, 0, ',', '.') }}</b></div>@endforeach</div></div>
@endsection
