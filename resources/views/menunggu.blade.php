@extends('kerangka')
@section('judul', 'Menunggu persetujuan')
@section('kerangka')
<div class="masuk"><div>
    <div class="merek"><img src="/logo.png" alt=""><div>Koperasi PMI<small>Kabupaten Banyumas</small></div></div>
    <h1>Akun menunggu persetujuan</h1>
    <p>Pendaftaran sudah kami terima. Akun bisa dipakai setelah disetujui pengurus.</p>
    <x-rinci :baris="[['Nama', $u->name], ['Email', $u->email ?? '-']]"/>
    <div class="aksi mt-6"><a class="btn" href="/menunggu">Periksa lagi</a><form method="post" action="/keluar-akun">@csrf<button class="btn garis">Keluar</button></form></div>
</div>
@include('alamat')
</div>
@endsection
