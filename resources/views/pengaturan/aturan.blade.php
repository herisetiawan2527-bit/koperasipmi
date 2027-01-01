@extends('layout')
@section('isi')
@php($boleh = auth()->user()->boleh('pengaturan_umum.ubah'))
<x-judul h="Aturan nominal simpanan dan jenis tabungan" p="Simpanan pokok dan wajib adalah ekuitas, khusus anggota Aktif, dan ditarik saat keluar. Tabungan hari raya, pendidikan, dan jenis tabungan tambahan adalah kewajiban yang boleh diikuti anggota Aktif maupun Penabung.">
    @if ($boleh)<button type="button" class="btn" data-jendela="/pengaturan/aturan/jenis/tambah"><x-ikon n="tambah"/>Tambah jenis tabungan</button>@endif
</x-judul>
<div class="kotak"><x-tabel :kolom="['Jenis', 'Klasifikasi', 'Frekuensi', 'Peserta', 'Kode akun', '>Nominal bawaan', 'Berlaku mulai', ...($boleh ? ['>Aksi'] : [])]">
@foreach ($jenis as $j)<tr><td><b>{{ $j->nama }}</b><small>{{ $j->bawaan ? 'Bawaan' : 'Tambahan' }}, {{ $j->aktif ? 'Aktif' : 'Nonaktif' }}</small></td><td>{{ ucfirst($j->kategori) }}</td><td>{{ $j->frekuensi === 'sekali' ? 'Sekali' : 'Bulanan' }}</td><td>{{ $j->hanya_aktif ? 'Khusus Aktif' : 'Aktif dan Penabung' }}</td><td>{{ $j->akun_kode }}</td><td class="kanan angka"><b>{{ rp($j->nominal) }}</b></td><td>{{ tgl($j->berlaku_mulai) }}</td>@if ($boleh)<td class="kanan"><button type="button" class="btn garis mini" data-jendela="/pengaturan/aturan/jenis/{{ $j->id }}">Ubah</button></td>@endif</tr>@endforeach
</x-tabel></div>
<form method="post" action="/pengaturan/aturan" class="kotak jarak borang" x-data="formulir" @submit.prevent="simpan($event)">@csrf
    <div><h2>Aturan pinjaman angsuran dan talangan</h2><p class="kecil">Nilai ini menjadi batas untuk simulasi, pengajuan pinjaman angsuran, top up, dan talangan.</p></div>
    <fieldset @disabled(! $boleh)><div class="isian tiga">
        @foreach (App\Http\Controllers\PengaturanController::ATURAN as $k => [$label, $tipe, $min, $maks])
        <label for="a-{{ $k }}"><span>{{ $label }}</span>@if ($tipe === 'uang')<input id="a-{{ $k }}" name="{{ $k }}" inputmode="numeric" data-uang value="{{ number_format($aturan[$k], 0, ',', '.') }}" required>@else<input id="a-{{ $k }}" name="{{ $k }}" type="number" min="{{ $min }}" max="{{ $maks }}" step="{{ $tipe === 'persen' ? '0.001' : 1 }}" value="{{ $aturan[$k] }}" required>@endif</label>
        @endforeach
        <x-isian :f="App\Support\Isian::tanggal('berlaku_mulai', 'Berlaku mulai', $aturan['berlaku_mulai'], maks: null)"/>
    </div></fieldset>
    <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
    @if ($boleh)<div class="tombol"><button class="btn" :disabled="kirim">Simpan aturan pinjaman</button></div>@endif
</form>
@endsection
