{{-- Formulir seragam. Dipakai di dalam dialog, atau langsung di halaman bila $sebaris bernilai true. --}}
@php($sebaris ??= false)
@php($baca ??= false)
@if ($baca)
<div class="lembar">
    <h2>{{ $judul }}</h2>
    @if ($teks ?? null)<p class="kecil">{{ $teks }}</p>@endif
    @if ($ringkas ?? null)<x-rinci :baris="$ringkas"/>@endif
    @if ($sisip ?? null)@include($sisip[0], $sisip[1])@endif
    <div class="tombol"><button type="button" class="btn garis" @click="$dispatch('tutup')">Tutup</button></div>
</div>
@else
<form method="post" action="{{ $aksi }}" enctype="multipart/form-data" x-data="formulir(@js($hitung ?? null), @js($pratinjau ?? false))" @submit.prevent="simpan($event)" @input="ubah()" @change="ubah()" @class(['borang' => $sebaris])>
    @csrf
    <h2>{{ $judul }}</h2>
    @if ($teks ?? null)<p class="kecil">{{ $teks }}</p>@endif
    @if ($ringkas ?? null)<x-rinci :baris="$ringkas"/>@endif
    @if ($awas ?? null)<p class="awas">{{ $awas }}</p>@endif
    @if ($tautan ?? null)<p><a href="{{ $tautan[1] }}" target="_blank" rel="noopener">{{ $tautan[0] }}</a></p>@endif
    @if ($isian ?? null)<div class="isian {{ $kolom ?? '' }}" x-show="!tolak">@foreach ($isian as $f)<x-isian :f="$f"/>@endforeach</div>@endif
    @if ($sisip ?? null)@include($sisip[0], $sisip[1])@endif
    @if ($hitung ?? null)
    <p class="awas" x-show="awas" x-text="awas" x-cloak></p>
    <p class="kecil" x-show="petunjuk" x-text="petunjuk"></p>
    <div class="rinci" x-show="baris.length"><template x-for="b in baris" :key="b[0]"><div :class="b[2] && 'total'"><span x-text="b[0]"></span><span class="angka" x-text="b[1]"></span></div></template></div>
    @endif
    @if ($pratinjau ?? false)<x-pratinjau/>@endif
    @if ($tolak ?? null)<div class="isian" x-show="tolak" x-cloak>
        @if ($tolakTanggal ?? false)<label for="f-tanggal-tolak">Tanggal keputusan<input id="f-tanggal-tolak" name="tanggal_tolak" type="date" value="{{ hari_ini() }}" max="{{ hari_ini() }}"></label>@endif
        <label for="f-alasan-tolak">Alasan penolakan<input id="f-alasan-tolak" name="alasan_tolak" maxlength="250" placeholder="Paling sedikit 3 karakter" :required="tolak"></label></div>@endif
    <div class="galat" role="alert" x-show="galat" x-cloak><span x-text="galat"></span><ul x-show="daftar.length"><template x-for="d in daftar" :key="d"><li x-text="d"></li></template></ul></div>
    <div class="tombol">
        @unless ($sebaris)<button type="button" class="btn garis" @click="$dispatch('tutup')">Batal</button>@endunless
        @if ($tolak ?? null)
        <button type="button" class="btn garis" x-show="!tolak" @click="tolak = true">{{ $tolak }}</button>
        <button class="btn bahaya" name="putusan" value="tolak" x-show="tolak" x-cloak :disabled="kirim">Kirim penolakan</button>
        <button class="btn" name="putusan" value="setuju" x-show="!tolak" :disabled="kirim" x-text="kirim ? 'Memproses...' : @js($tombol ?? 'Simpan')">{{ $tombol ?? 'Simpan' }}</button>
        @else
        @isset($kedua)<button class="btn garis" name="{{ $kedua[1] }}" value="1" :disabled="kirim">{{ $kedua[0] }}</button>@endisset
        <button @class(['btn', 'bahaya' => $bahaya ?? false]) :disabled="kirim" x-text="kirim ? 'Memproses...' : @js($tombol ?? 'Simpan')">{{ $tombol ?? 'Simpan' }}</button>
        @endif
    </div>
</form>
@endif
