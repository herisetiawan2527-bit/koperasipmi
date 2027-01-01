@php($kop = array_values(array_filter(array_column(app(App\Services\Aturan::class)->grup('kop')['baris'], 0))))
<aside><address><b>{{ $kop[0] }}<br>{{ $kop[1] ?? '' }}</b>@foreach (array_slice($kop, 2) as $b){{ $b }}<br>@endforeach</address></aside>
