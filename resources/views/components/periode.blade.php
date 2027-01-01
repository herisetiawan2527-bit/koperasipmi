@props(['f', 'label' => 'Jenis periode'])
@php($mode = $f['mode'] ?? 'bulan')
<label>{{ $label }}<select name="mode" data-kirim><option value="bulan" @selected($mode === 'bulan')>Bulanan</option><option value="tahun" @selected($mode === 'tahun')>Tahunan</option><option value="tanggal" @selected($mode === 'tanggal')>Rentang tanggal</option></select></label>
@if ($mode === 'bulan')<label>Bulan<input type="month" name="bulan" value="{{ $f['bulan'] ?? substr(hari_ini(), 0, 7) }}" data-kirim></label>
@elseif ($mode === 'tahun')<label>Tahun<select name="tahun" data-kirim>@foreach (range((int) date('Y') + 1, 2020) as $t)<option @selected(($f['tahun'] ?? date('Y')) == $t)>{{ $t }}</option>@endforeach</select></label>
@else<label>Dari tanggal<input type="date" name="dari" value="{{ $f['dari'] ?? substr(hari_ini(), 0, 7).'-01' }}" data-kirim></label><label>Sampai tanggal<input type="date" name="sampai" value="{{ $f['sampai'] ?? hari_ini() }}" data-kirim></label>
<div class="pilihan">@foreach (['Hari ini' => [hari_ini(), hari_ini()], 'Bulan ini' => [substr(hari_ini(), 0, 7).'-01', hari_ini()], 'Tahun ini' => [date('Y').'-01-01', hari_ini()]] as $l => [$a, $b])<a href="{{ request()->fullUrlWithQuery(['mode' => 'tanggal', 'dari' => $a, 'sampai' => $b]) }}">{{ $l }}</a>@endforeach</div>@endif
