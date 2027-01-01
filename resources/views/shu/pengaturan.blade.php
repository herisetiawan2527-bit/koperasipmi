@extends('layout')
@section('isi')
<x-judul h="Pengaturan alokasi SHU per tahun" p="Persentase bisa berbeda untuk setiap tahun buku. Total alokasi wajib 100%, dan pembagian modal dengan jasa juga wajib 100%."/>
@if ($kunci)<p class="awas">SHU tahun {{ $tahun }} sudah disahkan Ketua, jadi pengaturan tahun ini dikunci agar laporan tetap konsisten.</p>@endif
<div class="kotak">
    <form class="saring" method="get"><label>Tahun buku<input type="number" name="tahun" min="2000" max="{{ date('Y') + 1 }}" value="{{ $tahun }}" data-kirim></label></form>
    <form method="post" action="/shu/pengaturan" class="borang" x-data="formulir" @submit.prevent="simpan($event)"><div class="grid gap-6" x-data="{ n: @js(array_map(fn ($v) => (string) (float) $v, $persen)), jumlah(...k) { return Math.round(k.reduce((s, x) => s + (parseFloat(this.n[x]) || 0), 0) * 10000) / 10000 } }">@csrf<input type="hidden" name="tahun" value="{{ $tahun }}">
        @foreach ([['1. Alokasi dari SHU bersih', ['pengurus' => 'Jasa pengurus (%)', 'souvenir' => 'Souvenir (%)', 'cadangan' => 'Dana cadangan (%)', 'anggota' => 'SHU anggota (%)']], ['2. Pembagian SHU anggota', ['modal' => 'Menurut modal, pokok dan wajib (%)', 'jasa' => 'Menurut jasa pinjaman (%)']]] as [$judul, $isi])
        <fieldset class="grid gap-4" @disabled($kunci || ! $boleh)><div class="flex items-center justify-between gap-3"><h3>{{ $judul }}</h3><span class="cap" :class="jumlah({{ collect($isi)->keys()->map(fn ($k) => "'$k'")->join(', ') }}) === 100 ? 'ok' : 'merah'" x-text="'Total ' + jumlah({{ collect($isi)->keys()->map(fn ($k) => "'$k'")->join(', ') }}) + '%'"></span></div>
            <div class="isian dua">@foreach ($isi as $k => $l)<label for="p-{{ $k }}"><span>{{ $l }}</span><input id="p-{{ $k }}" name="{{ $k }}" type="number" step="0.0001" min="0" max="100" x-model="n.{{ $k }}" required></label>@endforeach</div></fieldset>
        @endforeach
        <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
        @if ($boleh && ! $kunci)<div class="tombol"><button class="btn" :disabled="kirim">Simpan pengaturan tahun {{ $tahun }}</button></div>@endif
    </div></form>
</div>
<div class="kotak jarak"><h2>Riwayat pengaturan per tahun</h2><x-tabel :kolom="['Tahun', '>Pengurus', '>Souvenir', '>Cadangan', '>Anggota', '>Modal / Jasa']" :isi="$riwayat" kosong="Belum ada pengaturan khusus. Semua tahun memakai nilai umum dari Aturan koperasi.">
@foreach ($riwayat as $p)<tr><td><a href="/shu/pengaturan?tahun={{ $p->tahun }}"><b>{{ $p->tahun }}</b></a></td>@foreach (['pengurus', 'souvenir', 'cadangan', 'anggota'] as $k)<td class="kanan angka">{{ (float) $p->$k }}%</td>@endforeach<td class="kanan angka">{{ (float) $p->modal }}% / {{ (float) $p->jasa }}%</td></tr>@endforeach
</x-tabel></div>
@endsection
