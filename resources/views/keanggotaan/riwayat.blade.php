<h3>Riwayat status</h3>
<ul class="garis-waktu">@foreach ($riwayat as $r)<li><b>{{ $r['status'] }}</b>{{ $r['catatan'] }}<small class="block">{{ $r['oleh'] }}, {{ tgl($r['waktu'], 'j M Y H:i') }}</small></li>@endforeach</ul>
