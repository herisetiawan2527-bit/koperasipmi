@props(['isi', 'kini'])
<nav class="tab" aria-label="Bagian halaman">@foreach ($isi as $k => $l)<a href="{{ request()->fullUrlWithQuery(['tab' => $k, 'page' => null]) }}" @if ($k === $kini) aria-current="page" @endif>{{ $l }}</a>@endforeach</nav>
