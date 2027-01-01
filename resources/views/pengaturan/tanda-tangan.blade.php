@extends('layout')
@section('isi')
@php($boleh = auth()->user()->boleh('pengaturan_umum.ubah'))
<x-judul h="Blok tanda tangan per jenis cetakan" p="Atur 1 sampai 4 kolom penanda tangan. Gambar tanda tangan hanya dicetak pada dokumen yang sudah disetujui, dan blok ini tidak terpisah dari isi laporan terakhir."/>
<form class="saring" method="get"><label class="lebar">Jenis cetakan<select name="jenis" data-kirim>@foreach (App\Http\Controllers\PengaturanController::TTD as $k => $l)<option value="{{ $k }}" @selected($jenis === $k)>{{ $l }}</option>@endforeach</select></label></form>
<form method="post" action="/pengaturan/tanda-tangan" class="kotak" x-data="formulir" @submit.prevent="simpan($event)">@csrf<input type="hidden" name="jenis" value="{{ $jenis }}">
<div class="borang" x-data="blokTtd(@js($t['kolom']))"><fieldset class="grid gap-5" @disabled(! $boleh)>
    <div class="isian tiga"><label for="t-jumlah">Jumlah kolom<select id="t-jumlah" name="jumlah" x-model.number="jumlah">@foreach (range(1, 4) as $n)<option value="{{ $n }}">{{ $n }} kolom</option>@endforeach</select></label>
        <label for="t-tinggi">Tinggi ruang tanda tangan (mm)<input id="t-tinggi" type="number" name="tinggi" min="10" max="45" value="{{ $t['tinggi'] }}" required></label><label for="t-tempat">Tempat tanggal cetak<input id="t-tempat" name="tempat" maxlength="60" value="{{ $t['tempat'] }}" required></label></div>
    <label class="centang"><input type="checkbox" name="gambar" value="1" @checked($t['gambar'])>Tampilkan gambar tanda tangan pada dokumen yang disetujui</label>
    <datalist id="jabatan">@foreach ($jabatan as $j)<option value="{{ $j }}">@endforeach</datalist>
    <div class="grid gap-4 md:grid-cols-2"><template x-for="(k, i) in kolom.slice(0, jumlah)" :key="i"><div class="isian rounded-2xl border border-garis p-4"><h3 x-text="'Kolom ' + (i + 1)"></h3>
        <label>Judul<input :name="`kolom[${i}][judul]`" x-model="k.judul" maxlength="80" placeholder="Mengetahui,"></label><label>Jabatan<input :name="`kolom[${i}][jabatan]`" x-model="k.jabatan" maxlength="80" list="jabatan"></label>
        <label>Sumber nama<select :name="`kolom[${i}][sumber]`" x-model="k.sumber"><option value="pengurus">Otomatis dari Pengurus</option><option value="manual">Manual</option></select></label>
        <label x-show="k.sumber === 'manual'">Nama manual<input :name="`kolom[${i}][nama]`" x-model="k.nama" maxlength="120"></label>
        <label>Perataan<select :name="`kolom[${i}][rata]`" x-model="k.rata"><option value="tengah">Tengah</option><option value="kiri">Kiri</option><option value="kanan">Kanan</option></select></label></div></template></div>
    <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
    @if ($boleh)<div class="tombol"><button class="btn" :disabled="kirim">Simpan blok tanda tangan</button></div>@endif
</fieldset></div></form>
@endsection
