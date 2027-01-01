@extends('layout')
@section('isi')
@php($boleh = auth()->user()->boleh('pengaturan_umum.ubah'))
@php($label = ['Baris 1 (nama koperasi)', 'Baris 2 (nama koperasi lanjutan)', 'Baris 3 (telepon, email)', 'Baris 4 (alamat)'])
<x-judul h="Kop surat dan logo" p="Teks kop selalu berada tepat di tengah area cetak, dengan ruang selebar logo di sisi kiri dan kanan agar tidak tertimpa."/>
<form method="post" action="/pengaturan/kop-logo" enctype="multipart/form-data" x-data="formulir" @submit.prevent="simpan($event)">@csrf
<div x-data="kop(@js(['baris' => array_map(fn ($b) => ['teks' => $b[0], 'huruf' => $b[1], 'ukuran' => $b[2], 'tebal' => (bool) $b[3]], $kop['baris']), 'garis' => $kop['garis'], 'lebar' => $kop['lebar_logo'], 'posisi' => $kop['posisi_logo']]), @js($logo))">
    <section class="kotak"><h2>Pratinjau kop</h2>
        <div class="pratinjau-kop" :style="`grid-template-columns:${lebar}px minmax(0,1fr) ${lebar}px;align-items:${({ atas: 'start', tengah: 'center', bawah: 'end' })[posisi]}`"><div><img x-show="logo" :src="logo" :style="`width:${lebar}px`" alt="Logo koperasi"></div><div class="text-center leading-tight self-center"><template x-for="(b, i) in baris" :key="i"><div x-show="b.teks" x-text="b.teks" :style="`font-family:${huruf(b.huruf)};font-size:${b.ukuran * 1.333}px;font-weight:${b.tebal ? 700 : 400}`"></div></template></div><div></div></div>
        <div class="garis-kop" :class="garis" x-show="garis !== 'tanpa'"></div>
    </section>
    <fieldset class="kisi k2 jarak !grid-cols-1 lg:!grid-cols-2" @disabled(! $boleh)>
        <div class="kotak borang">
            @foreach ($label as $i => $l)<div class="grid gap-3 @if ($i) border-t border-garis pt-4 @endif"><h3>{{ $l }}</h3><div class="isian">
                <label for="b-{{ $i }}-teks">Teks<input id="b-{{ $i }}-teks" name="baris[{{ $i }}][teks]" maxlength="120" x-model="baris[{{ $i }}].teks" @required($i === 0)></label>
                <div class="isian tiga"><label for="b-{{ $i }}-huruf">Huruf<select id="b-{{ $i }}-huruf" name="baris[{{ $i }}][huruf]" x-model="baris[{{ $i }}].huruf">@foreach ($huruf as $h)<option>{{ $h }}</option>@endforeach</select></label>
                <label for="b-{{ $i }}-ukuran">Ukuran<input id="b-{{ $i }}-ukuran" type="number" min="7" max="28" name="baris[{{ $i }}][ukuran]" x-model="baris[{{ $i }}].ukuran" required></label>
                <label class="centang self-end"><input type="checkbox" name="baris[{{ $i }}][tebal]" value="1" x-model="baris[{{ $i }}].tebal">Huruf tebal</label></div></div></div>@endforeach
        </div>
        <div class="kotak borang"><h2>Logo dan tata letak</h2><div class="isian">
            <label for="k-garis">Garis bawah kop<select id="k-garis" name="garis" x-model="garis"><option value="ganda">Ganda</option><option value="tunggal">Tunggal</option><option value="tanpa">Tanpa garis</option></select></label>
            <label for="k-lebar">Lebar logo (40 sampai 200 px)<input id="k-lebar" type="number" min="40" max="200" name="lebar_logo" x-model="lebar" required></label>
            <label for="k-posisi">Posisi vertikal logo<select id="k-posisi" name="posisi_logo" x-model="posisi"><option value="atas">Atas</option><option value="tengah">Tengah</option><option value="bawah">Bawah</option></select></label>
            <p class="kabar">Kop tampil di halaman pertama saja. Halaman berikutnya memakai catatan kaki dengan tanggal, jam cetak, dan nomor halaman.</p>
            <label for="k-logo">Unggah atau ganti logo<input id="k-logo" type="file" name="logo" accept=".png,.jpg,.jpeg,.svg" @change="pilihLogo($event)"><small>PNG, JPG, atau SVG, paling besar 2 MB.</small></label>
            <input type="hidden" name="hapus_logo" :value="hapus ? 1 : 0"><button type="button" class="btn garis mini justify-self-start" x-show="logo" @click="logo = null; hapus = true; document.getElementById('k-logo').value = ''">Hapus logo</button>
        </div></div>
    </fieldset>
    <div class="galat jarak" role="alert" x-show="galat" x-cloak x-text="galat"></div>
    @if ($boleh)<div class="aksi jarak"><button class="btn" :disabled="kirim">Simpan kop dan logo</button></div>@endif
</div></form>
@endsection
