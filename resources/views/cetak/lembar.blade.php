@php($gabung = $o['huruf'] === App\Services\Cetak::KOMBINASI)
@php($isi = $gabung ? "'Open Sans', Helvetica" : ($o['huruf'] === 'Arial' ? 'Arial, Helvetica' : "'{$o['huruf']}', Helvetica"))
@php($judul = $gabung ? "'Montserrat', Helvetica" : $isi)
@php($nilai = $gabung ? "'Roboto', Helvetica" : $isi)
@php($kolom = count($l['kolom']))
@php($pt = $kolom >= 13 ? $o['ukuran'] - 3 : ($kolom >= 9 ? $o['ukuran'] - 2 : ($kolom >= 6 ? $o['ukuran'] - 1 : $o['ukuran'] - .5)))
@php($bobot = array_sum($l['bobot'] ?? []) ?: 1)
@php($rata = fn ($k) => ['>' => 'n', '^' => 't'][$k[0] ?? ''] ?? '')
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $l['judul'] }}</title>
<style>
@foreach ($berkas as $nama => $f)
@@font-face { font-family: '{{ $nama }}'; font-weight: normal; src: url('{{ $dasar }}/{{ $f }}-Regular.ttf') format('truetype') }
@@font-face { font-family: '{{ $nama }}'; font-weight: bold; src: url('{{ $dasar }}/{{ $f }}-Bold.ttf') format('truetype') }
@endforeach
@@page { size: {{ $w }}mm {{ $h }}mm; margin: {{ $o['atas'] }}mm {{ $o['kanan'] }}mm {{ max(14, $o['bawah']) }}mm {{ $o['kiri'] }}mm }
body { font-family: {!! $isi !!}, sans-serif; font-size: {{ $pt }}pt; line-height: 1.35; color: #17120f; margin: 0 }
@unless ($pdf)
@@page { @@bottom-left { content: "Dokumen ini dicetak pada aplikasi Koperasi PMI, {{ now()->translatedFormat('j F Y H.i') }} WIB"; font: 8pt "Open Sans", Arial; color: #666 } @@bottom-right { content: "Halaman " counter(page) " dari " counter(pages); font: 8pt "Open Sans", Arial; color: #666 } }
@@media screen { html { background: #fff } body { padding: {{ $o['atas'] }}mm {{ $o['kanan'] }}mm {{ $o['bawah'] }}mm {{ $o['kiri'] }}mm; width: {{ $w - $o['kiri'] - $o['kanan'] }}mm; min-height: {{ $h - $o['atas'] - $o['bawah'] }}mm } }
@endunless
table { border-collapse: collapse; width: 100% }
.kop td { vertical-align: {{ ['atas' => 'top', 'bawah' => 'bottom'][$kop['posisi_logo']] ?? 'middle' }}; padding: 0 }
.kop .teks { text-align: center; vertical-align: middle; line-height: 1.25 }
.garis { margin: 6pt 0 12pt; border-top: 1.6pt solid #17120f; height: 1.2pt }
.garis.ganda { border-bottom: .5pt solid #17120f }
h1 { font-family: {!! $judul !!}, sans-serif; font-size: {{ $o['ukuran'] + 4 }}pt; text-align: center; margin: 0 0 2pt; text-transform: uppercase }
.sub { font-size: {{ $o['ukuran'] }}pt; text-align: center; margin: 0 0 11pt; color: #544c49 }
.teks-catatan { white-space: pre-wrap; font-size: {{ $o['ukuran'] }}pt }
.isi { table-layout: fixed; font-family: {!! $nilai !!}, sans-serif }
.isi thead { display: table-header-group }
.isi th { background: #f7e4e4; text-align: center; font-size: {{ $pt - .3 }}pt; border: .5pt solid #b9aaa6; padding: 4pt }
.isi td { border: .5pt solid #d9d0cd; padding: 3pt 4pt; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word }
.isi .n { text-align: right; {{ $pt >= 8 ? 'white-space: nowrap' : '' }} }
.isi .t { text-align: center }
.isi tr { page-break-inside: avoid }
.kepala td { background: #d3101f; color: #fff; font-weight: bold }
.golongan td { background: #fbeeee; font-weight: bold }
.pos td, .sub-total td { font-weight: bold }
.sub-total td { border-top: 1pt solid #544c49 }
.total td { background: #f1ecea; font-weight: bold; border-top: 1.2pt solid #17120f }
.menjorok { padding-left: 12pt !important }
.ttd { margin-top: 18pt; page-break-inside: avoid; font-size: {{ $o['ukuran'] }}pt }
.ttd td { vertical-align: top; padding: 0 6pt }
</style></head><body>
@php($lebar = min($kop['lebar_logo'] * .2646, ($w - $o['kiri'] - $o['kanan']) * .16))
<table class="kop"><tr><td style="width:{{ $lebar + 3 }}mm">@if ($logo)<img src="{{ $logo }}" style="width:{{ $lebar }}mm" alt="">@endif</td><td class="teks">
@foreach ($kop['baris'] as [$teks, $huruf, $ukuran, $tebal])@if ($teks)<div style="font-family:{!! $o['samakan'] && ! $gabung ? $isi : ($huruf === 'Arial' ? 'Arial, Helvetica' : "'".e($huruf)."', Helvetica") !!}, sans-serif;font-size:{{ $ukuran }}pt;font-weight:{{ $tebal ? 'bold' : 'normal' }}">{{ $teks }}</div>@endif @endforeach
</td><td style="width:{{ $lebar + 3 }}mm"></td></tr></table>
@if ($kop['garis'] !== 'tanpa')<div class="garis {{ $kop['garis'] }}"></div>@else<div style="height:10pt"></div>@endif
<h1>{{ $l['judul_catatan'] ?? $l['judul'] }}</h1><p class="sub">{{ $l['sub'] }}</p>
@isset($l['teks'])<div class="teks-catatan">{{ $l['teks'] }}</div>@endisset
@if ($l['kolom'])
<table class="isi"><thead><tr>@foreach ($l['kolom'] as $i => $k)<th style="width:{{ round($l['bobot'][$i] / $bobot * 100, 2) }}%">{{ ltrim($k, '>^') }}</th>@endforeach</tr></thead><tbody>
@foreach ($l['baris'] as $b)@php($g = $b['_'] ?? '')<tr class="{{ $g === 'sub' ? 'sub-total' : $g }}">@foreach ($l['kolom'] as $i => $k)@php($v = $b[$i] ?? '')<td class="{{ is_int($v) ? 'n' : $rata($k) }}{{ is_string($v) && str_starts_with($v, '   ') ? ' menjorok' : '' }}">{!! is_int($v) ? (($l['polos'] ?? false) ? number_format($v, 0, ',', '.') : rp($v)) : nl2br(e(trim($v))) !!}</td>@endforeach</tr>@endforeach
</tbody></table>
@endif
<table class="ttd"><tr><td colspan="{{ count($orang) }}" style="text-align:right;padding-bottom:8pt">{{ $ttd['tempat'] }}, {{ tgl(hari_ini(), 'j F Y') }}</td></tr><tr>
@foreach ($orang as $k)<td style="width:{{ 100 / count($orang) }}%;text-align:{{ ['kiri' => 'left', 'kanan' => 'right'][$k['rata']] ?? 'center' }}">{{ $k['judul'] }}<br>{{ $k['jabatan'] }}<div style="height:{{ $ttd['tinggi'] }}mm">@if ($k['gambar'])<img src="{{ $k['gambar'] }}" style="max-height:{{ $ttd['tinggi'] - 2 }}mm;max-width:45mm" alt="">@endif</div><b style="text-decoration:underline">{{ $k['nama'] ?: '(............................)' }}</b></td>@endforeach
</tr></table>
</body></html>
