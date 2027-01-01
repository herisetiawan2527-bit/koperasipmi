@extends('kerangka')
@section('judul', 'Pratinjau cetak')
@section('kerangka')
@php($q = http_build_query($saring))
@php([$w, $h] = $o['arah'] === 'landscape' ? array_reverse(App\Services\Cetak::KERTAS[$o['kertas']]) : App\Services\Cetak::KERTAS[$o['kertas']])
<div class="cetak" x-data="pratinjauCetak">
    <header><div><h1>Pratinjau cetak</h1><p class="kecil">{{ $l['judul'] }}. {{ $o['kertas'] }} ({{ $w }} x {{ $h }} mm), {{ $o['arah'] }}, huruf {{ $o['huruf'] === 'Kombinasi' ? 'Montserrat, Open Sans, Roboto' : $o['huruf'] }}</p></div>
        <div class="aksi"><a class="btn" :href="alamat('pdf')" href="/cetak/{{ $jenis }}/pdf?{{ $q }}"><x-ikon n="unduh"/>Unduh PDF</a><button type="button" class="btn garis" @click="cetak()"><x-ikon n="cetak"/>Cetak</button><a class="btn garis" href="{{ $kembali }}">Tutup</a></div></header>
    <div class="isi-cetak">
        <aside><form method="get" x-ref="borang" class="isian" @change="$el.requestSubmit()">
            @foreach ($saring as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <label>Ukuran kertas<select name="kertas">@foreach (App\Services\Cetak::KERTAS as $k => [$a, $b])<option value="{{ $k }}" @selected($o['kertas'] === $k)>{{ $k }} ({{ $a }} x {{ $b }} mm)</option>@endforeach</select></label>
            <label>Orientasi<select name="arah"><option value="portrait" @selected($o['arah'] === 'portrait')>Portrait</option><option value="landscape" @selected($o['arah'] === 'landscape')>Landscape</option></select></label>
            <label>Margin<select name="margin">@foreach (['sempit' => 'Sempit (10 mm)', 'normal' => 'Normal (15 mm)', 'lebar' => 'Lebar (22 mm)', 'kustom' => 'Kustom'] as $k => $t)<option value="{{ $k }}" @selected($o['margin'] === $k)>{{ $t }}</option>@endforeach</select></label>
            @if ($o['margin'] === 'kustom')<div class="isian dua">@foreach (['atas' => 'Atas', 'bawah' => 'Bawah', 'kiri' => 'Kiri', 'kanan' => 'Kanan'] as $k => $t)<label>{{ $t }}<input type="number" name="{{ $k }}" min="5" max="40" value="{{ $o[$k] }}"></label>@endforeach</div>@endif
            <label>Huruf dokumen<select name="huruf"><option value="Kombinasi" @selected($o['huruf'] === 'Kombinasi')>Montserrat, Open Sans, Roboto</option>@foreach (array_keys(App\Services\Cetak::HURUF) as $k)<option @selected($o['huruf'] === $k)>{{ $k }}</option>@endforeach</select></label>
            @if ($o['huruf'] !== 'Kombinasi')<label class="centang"><input type="checkbox" name="samakan" value="1" @checked($o['samakan'])>Samakan huruf kop dan isi</label>@endif
            @can('laporan.setujui')<label class="centang"><input type="checkbox" name="setuju" value="1" @checked($o['setuju'])>Dokumen sudah disetujui, tampilkan gambar tanda tangan</label>@endcan
        </form>
        @if (count($l['kolom']) >= 7 && $o['arah'] === 'portrait')<p class="awas mt-4">Tabel punya {{ count($l['kolom']) }} kolom. Pilih Landscape agar lebih lega.</p>@endif
        <p class="kecil mt-4">Kop hanya tampil di halaman pertama. Nomor halaman dan waktu cetak ada di bagian bawah.</p></aside>
        <div class="meja"><iframe x-ref="lembar" title="Lembar cetak" src="/cetak/{{ $jenis }}/lembar?{{ http_build_query([...$saring, ...array_filter(array_intersect_key($o, array_flip(['kertas', 'arah', 'margin', 'huruf', ...($o['margin'] === 'kustom' ? ['atas', 'bawah', 'kiri', 'kanan'] : [])]))), 'samakan' => (int) $o['samakan'], 'setuju' => (int) $o['setuju']]) }}" style="width:{{ $w }}mm;height:{{ $h }}mm" @load="pas()"></iframe></div>
    </div>
</div>
@endsection
