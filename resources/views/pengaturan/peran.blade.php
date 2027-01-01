@extends('layout')
@section('isi')
@php($u = auth()->user())
@php($kunci = $pilih->id === 'super_admin')
@php($boleh = $u->superAdmin() && ! $kunci)
<x-judul h="Peran dan izin" p="Izin ini berlaku di tampilan dan juga diperiksa ulang di server. Yang mengajukan tetap tidak bisa menyetujui pengajuannya sendiri, apa pun izinnya.">
    @if ($u->superAdmin())<a class="btn" href="/pengaturan/peran?baru=1"><x-ikon n="tambah"/>Peran baru</a>@endif
</x-judul>
<div class="kisi grid-cols-1 lg:grid-cols-[280px_minmax(0,1fr)]">
    <nav class="kotak daftar-peran" aria-label="Daftar peran"><h2>Daftar peran</h2>@foreach ($semua as $p)<a href="/pengaturan/peran/{{ $p->id }}" @if (! $baru && $p->id === $pilih->id) aria-current="page" @endif><b>{{ $p->nama }}</b><x-cap :s="$p->bawaan ? 'Bawaan' : 'Kustom'"/><small>{{ $p->deskripsi }}</small></a>@endforeach</nav>
    <form method="post" action="/pengaturan/peran{{ $baru ? '' : '/'.$pilih->id }}" class="kotak borang" x-data="formulir" @submit.prevent="simpan($event)">@csrf
        <div class="kepala !mb-0"><h2>{{ $baru ? 'Buat peran baru' : 'Pengaturan izin: '.$pilih->nama }}</h2>@if (! $baru && ! $pilih->bawaan && $u->superAdmin())<button type="button" class="btn garis mini" data-jendela="/pengaturan/peran/{{ $pilih->id }}/hapus">Hapus peran</button>@endif</div>
        @if ($kunci)<p class="kabar">Peran Super Admin selalu memiliki hak penuh pada seluruh menu agar sistem tetap dapat dikelola.</p>@endif
        <fieldset class="grid gap-4" @disabled(! $boleh)>
            <div class="isian dua">
                @if ($baru)<x-isian :f="App\Support\Isian::teks('kode', 'Kode peran', contoh: 'Contoh: sekretaris')"/>@endif
                <x-isian :f="App\Support\Isian::teks('nama', 'Nama peran', $pilih->nama)"/>
                @if ($pilih->bawaan)<label><span>Cakupan data anggota</span><input value="{{ $pilih->cakupan === 'sendiri' ? 'Hanya data milik sendiri' : 'Semua data anggota' }}" disabled></label>@else<x-isian :f="App\Support\Isian::pilih('cakupan', 'Cakupan data anggota', ['semua' => 'Semua data anggota', 'sendiri' => 'Hanya data milik sendiri'], $pilih->cakupan)"/>@endif
                <x-isian :f="App\Support\Isian::teks('deskripsi', 'Deskripsi singkat', $pilih->deskripsi, wajib: false)"/>
            </div>
            <div class="gulir dalam !max-h-none"><table class="izin"><thead><tr><th>Menu / modul</th>@foreach (App\Http\Controllers\PenggunaController::AKSI as $l)<th>{{ $l }}</th>@endforeach</tr></thead><tbody>
            @foreach ($modul as $k => [$nama, $kelompok])<tr><td><b>{{ $nama }}</b><small>{{ $kelompok }}</small></td>@foreach (App\Http\Controllers\PenggunaController::AKSI as $a => $l)<td><input type="checkbox" name="izin[]" value="{{ $k }}.{{ $a }}" aria-label="{{ $l }} {{ $nama }}" @checked($kunci || in_array("$k.$a", $pilih->izin ?? [], true))></td>@endforeach</tr>@endforeach
            </tbody></table></div>
        </fieldset>
        <div class="galat" role="alert" x-show="galat" x-cloak x-text="galat"></div>
        @if ($boleh)<div class="tombol"><button class="btn" :disabled="kirim">{{ $baru ? 'Simpan peran baru' : 'Simpan perubahan izin' }}</button>@if ($baru)<a class="btn garis" href="/pengaturan/peran">Batal</a>@endif</div>@elseif (! $kunci)<p class="kecil">Hanya baca. Perubahan izin dilakukan oleh Super Admin.</p>@endif
    </form>
</div>
@endsection
