@props(['l'])
@php($rata = fn ($k) => ['>' => 'kanan', '^' => 'text-center'][$k[0] ?? ''] ?? '')
<div class="gulir"><table class="laporan"><thead><tr>@foreach ($l['kolom'] as $k)<th class="{{ $rata($k) }}">{{ ltrim($k, '>^') }}</th>@endforeach @isset($l['jurnal'])<th class="kanan">Detail</th>@endisset</tr></thead><tbody>
@foreach ($l['baris'] as $n => $b)<tr class="b-{{ $b['_'] ?? 'isi' }}">@foreach ($l['kolom'] as $i => $k)@php($v = $b[$i] ?? '')<td @class([is_int($v) ? 'kanan angka' : $rata($k), 'pl-7' => is_string($v) && str_starts_with($v, '   ')])>@if (is_int($v)){{ rp($v) }}@else{!! nl2br(e(trim($v))) !!}@endif</td>@endforeach @isset($l['jurnal'])<td class="kanan">@isset($l['jurnal'][$n])<x-jurnal :id="$l['jurnal'][$n]"/>@endisset</td>@endisset</tr>@endforeach
</tbody></table></div>
