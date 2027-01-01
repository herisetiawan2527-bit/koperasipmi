@props(['kolom', 'kosong' => 'Belum ada data.', 'isi' => true])
@if (is_countable($isi) ? count($isi) : $isi)
<div class="gulir"><table {{ $attributes->merge(['class' => 'stack']) }}>
    <thead><tr>@foreach ($kolom as $k)<th @class(['kanan' => str_starts_with($k, '>')])>{{ ltrim($k, '>') }}</th>@endforeach</tr></thead>
    <tbody>{{ $slot }}</tbody>
    @isset($kaki)<tfoot>{{ $kaki }}</tfoot>@endisset
</table></div>
@else
<p class="kosong">{{ $kosong }}</p>
@endif
