@props(['h', 'p' => null])
@section('judul', $h)
<div class="judul"><div><h1>{{ $h }}</h1>@if ($p)<p>{{ $p }}</p>@endif</div><div class="aksi">{{ $slot }}</div></div>
