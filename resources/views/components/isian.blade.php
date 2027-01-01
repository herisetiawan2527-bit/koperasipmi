@props(['f'])
@php($id = 'f-'.preg_replace('/\W+/', '-', $f['nama']))
@switch($f['tipe'])
@case('sembunyi')
<input type="hidden" name="{{ $f['nama'] }}" value="{{ $f['nilai'] }}">
@break
@case('centang')
<label class="centang"><input type="checkbox" name="{{ $f['nama'] }}" value="1" @checked($f['nilai']) @required($f['wajib'])>{{ $f['label'] }}</label>
@break
@case('anggota')
<div x-data="pilihAnggota(@js($f['nilai']), @js($f['isiKe'] ?? null))" data-pilihan='@json($f['pilihan'], JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)' class="grid gap-1.5">
    <label for="{{ $id }}">{{ $f['label'] }}</label>
    <input type="hidden" name="{{ $f['nama'] }}" :value="id">
    <template x-if="orang"><div class="terpilih"><div><b x-text="orang[1]"></b><small class="block" x-text="orang[2]"></small></div><button type="button" class="btn teks mini" @click="pilih(null)">Ganti</button></div></template>
    <template x-if="!orang"><div class="grid gap-1.5"><input id="{{ $id }}" type="search" x-model="cari" placeholder="{{ $f['contoh'] ?? 'Ketik nama atau nomor anggota' }}" autocomplete="off"><div class="hasil" x-show="cari.length"><template x-for="a in hasil" :key="a[0]"><button type="button" @click="pilih(a[0])"><span x-text="a[1]"></span><small x-text="a[2]"></small></button></template><p class="kecil p-3" x-show="!hasil.length">Tidak ada yang cocok.</p></div></div></template>
</div>
@break
@default
<label for="{{ $id }}"><span>{{ $f['label'] }}@unless($f['wajib'])<small>, boleh kosong</small>@endunless</span>
@if ($f['tipe'] === 'uang')
<input id="{{ $id }}" name="{{ $f['nama'] }}" inputmode="numeric" data-uang autocomplete="off" placeholder="0" value="{{ $f['nilai'] === null ? '' : number_format($f['nilai'], 0, ',', '.') }}" @required($f['wajib'])>
@elseif ($f['tipe'] === 'angka')
<input id="{{ $id }}" name="{{ $f['nama'] }}" type="number" inputmode="decimal" min="{{ $f['min'] }}" max="{{ $f['maks'] }}" step="{{ $f['langkah'] }}" value="{{ $f['nilai'] }}" required>
@elseif ($f['tipe'] === 'tanggal')
<input id="{{ $id }}" name="{{ $f['nama'] }}" type="date" value="{{ $f['nilai'] }}" @if ($f['maks']) max="{{ $f['maks'] }}" @endif required>
@elseif ($f['tipe'] === 'pilih')
<select id="{{ $id }}" name="{{ $f['nama'] }}" @required($f['wajib'])>@if ($f['kosong'])<option value="">{{ $f['kosong'] }}</option>@endif @foreach ($f['pilihan'] as $v => $l)<option value="{{ $v }}" @selected((string) $v === (string) $f['nilai'])>{{ $l }}</option>@endforeach</select>
@elseif ($f['tipe'] === 'area')
<textarea id="{{ $id }}" name="{{ $f['nama'] }}" maxlength="500" @required($f['wajib'])>{{ $f['nilai'] }}</textarea>
@elseif ($f['tipe'] === 'berkas')
<input id="{{ $id }}" name="{{ $f['nama'] }}" type="file" accept="{{ $f['terima'] }}" @required($f['wajib'])>
@else
<input id="{{ $id }}" name="{{ $f['nama'] }}" type="{{ $f['jenis'] }}" value="{{ $f['nilai'] }}" maxlength="300" @if ($f['contoh'] ?? null) placeholder="{{ $f['contoh'] }}" @endif @if ($f['jenis'] === 'password') autocomplete="new-password" @endif @isset($f['saran']) list="{{ $id }}-saran" @endisset @required($f['wajib'])>
@isset($f['saran'])<datalist id="{{ $id }}-saran">@foreach ($f['saran'] as $s)<option value="{{ $s }}">@endforeach</datalist>@endisset
@endif
@if ($f['ket'])<small>{{ $f['ket'] }}</small>@endif</label>
@endswitch
