@props(['a', 'ket' => null, 'tautan' => false])
<div><b>@if ($tautan && auth()->user()->boleh('keanggotaan_data.lihat'))<a href="{{ url("keanggotaan/data/{$a->id}") }}" class="text-tinta no-underline hover:text-merah">{{ $a->nama }}</a>@else{{ $a->nama }}@endif</b><small>{{ $ket ?? $a->nomor.($a->unit ? ', '.$a->unit->nama : '') }}</small></div>
