@php($kop = array_values(array_filter(array_column(app(App\Services\Aturan::class)->grup('kop')['baris'], 0))))
<aside><div class="kartu" aria-hidden="true"><header><b>Koperasi PMI Banyumas</b><img src="/logo.png" alt=""></header><div class="no">KOP-0000-0000</div><footer><div><span>Kartu anggota</span></div></footer></div>
<address><b>{{ $kop[0] }}<br>{{ $kop[1] ?? '' }}</b>@foreach (array_slice($kop, 2) as $b){{ $b }}<br>@endforeach</address></aside>
