@extends('layout')
@section('isi')
@php($n = collect($hasil)->countBy('hasil'))
<x-judul h="Impor data anggota" p="Masukkan sekaligus daftar anggota lama dari Excel atau CSV. Untuk saldo simpanan dan pinjaman berjalan, pakai menu Impor saldo awal."><a class="btn garis" href="/keanggotaan/data">Kembali</a></x-judul>
@if ($errors->any())<div class="galat mb-4">{{ $errors->first() }}</div>@endif
<form method="post" enctype="multipart/form-data" class="kotak borang">
    @csrf
    <div class="kepala"><div><h2>1. Templat dan nilai bawaan</h2><p>Nilai ini dipakai bila kolom di file kosong. Nomor anggota yang kosong dibuat otomatis.</p></div><a class="btn garis mini" href="/keanggotaan/data/impor/templat"><x-ikon n="unduh"/>Unduh templat</a></div>
    <div class="isian dua">
        <x-isian :f="App\Support\Isian::pilih('jenis', 'Jenis bawaan', ['Aktif' => 'Aktif', 'Penabung' => 'Penabung'], $bawaan['jenis'])"/>
        <x-isian :f="App\Support\Isian::pilih('status', 'Status bawaan', ['Aktif' => 'Aktif (anggota lama)', 'Calon' => 'Calon'], $bawaan['status'])"/>
        <x-isian :f="App\Support\Isian::pilih('unit', 'Unit kerja bawaan', $unit, $bawaan['unit'] ?? null, 'Tanpa bawaan', wajib: false)"/>
        <x-isian :f="App\Support\Isian::tanggal('masuk', 'Tanggal masuk bawaan', $bawaan['masuk'])"/>
    </div>
    <h2>2. Pilih file</h2>
    <div class="isian"><x-isian :f="App\Support\Isian::berkas('berkas', 'File .xlsx atau .csv', '.xlsx,.csv', 'Kolom yang harus ada hanya Nama.', true)"/></div>
    <div class="tombol"><button class="btn">Periksa file</button></div>
</form>
@if ($hasil !== null)
<div class="kotak jarak">
    <h2>3. Hasil pemeriksaan</h2>
    <x-kpi :isi="[['Total baris', count($hasil)], ['Siap diimpor', $n['valid'] ?? 0], ['Nomor ganda, dilewati', $n['duplikat'] ?? 0], ['Keliru', $n['error'] ?? 0]]"/>
    @if ($n['error'] ?? 0)<p class="galat mb-4">Ada {{ $n['error'] }} baris yang keliru. Perbaiki di file, lalu unggah ulang.</p>@endif
    <x-tabel :kolom="['Baris', 'No. anggota', 'Nama', 'Jenis', 'Unit kerja', 'Tgl masuk', 'Status', 'Pemeriksaan']">
    @foreach (collect($hasil)->sortBy(fn ($r) => ['error' => 0, 'duplikat' => 1, 'valid' => 2][$r['hasil']])->take(300) as $b)<tr><td>{{ $b['n'] }}</td><td>{{ $b['nomor'] ?: 'Otomatis' }}</td><td>{{ $b['nama'] ?: '-' }}</td><td>{{ $b['jenis'] }}</td><td>{{ $b['unit'] ?: 'Bawaan' }}</td><td>{{ tgl($b['masuk']) }}</td><td>{{ $b['status'] }}</td><td><x-cap :s="['valid' => 'Siap impor', 'duplikat' => 'Dilewati', 'error' => 'Keliru'][$b['hasil']]" :warna="['valid' => 'ok', 'duplikat' => 'tunggu', 'error' => 'merah'][$b['hasil']]"/>@foreach ($b['pesan'] as $p)<small>{{ $p }}</small>@endforeach</td></tr>@endforeach
    </x-tabel>
    @if (! ($n['error'] ?? 0) && ($n['valid'] ?? 0))<form method="post" action="/keanggotaan/data/impor/simpan" class="mt-8">@csrf<button class="btn">Simpan {{ $n['valid'] }} anggota</button></form>@endif
</div>
@endif
@endsection
