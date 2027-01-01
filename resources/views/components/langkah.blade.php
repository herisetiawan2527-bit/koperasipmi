@props(['isi', 'sampai' => -1])
<div class="langkah">@foreach ($isi as $n => [$a, $b])<div @class(['sudah' => $n <= $sampai, 'kini' => $n === $sampai + 1 && $sampai >= 0])><b>{{ $a }}</b>{{ $b }}</div>@endforeach</div>
