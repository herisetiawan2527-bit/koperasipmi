@props(['isi'])
<div class="kpi">@foreach ($isi as $k)<div @class(['utama' => $k[3] ?? false])><span>{{ $k[0] }}</span><b class="angka">{{ $k[1] }}</b>@if ($k[2] ?? null)<small>{{ $k[2] }}</small>@endif</div>@endforeach</div>
