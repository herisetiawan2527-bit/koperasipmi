@props(['baris'])
<div class="rinci">@foreach ($baris as $b)<div @class(['total' => $b[2] ?? false])><span>{{ $b[0] }}</span><span @class(['angka' => mb_strlen($b[1]) < 24, 'kanan'])>{{ $b[1] }}</span></div>@endforeach</div>
