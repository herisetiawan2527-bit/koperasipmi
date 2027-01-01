@extends('kerangka')
@section('judul', 'Menunggu persetujuan')
@section('kerangka')
<div class="masuk"><header><div class="merek"><img src="/logo.png" alt=""><div>Koperasi PMI<small>Kabupaten Banyumas</small></div></div></header>
<div class="isi !grid-cols-1"><div class="max-w-[520px]">
    <h1>Akun menunggu persetujuan</h1>
    <p>Pendaftaran Anda sudah diterima. Demi keamanan data, Anda belum bisa melihat data koperasi sebelum Super Admin menyetujui dan memberi peran.</p>
    <div class="kotak"><x-rinci :baris="[['Nama akun', $u->name], ['Email', $u->email ?? '-'], ['Status akses', 'Menunggu persetujuan']]"/>
        <div class="aksi mt-4"><a class="btn" href="/menunggu">Periksa status</a><form method="post" action="/keluar-akun">@csrf<button class="btn garis">Keluar</button></form></div></div>
</div></div>
<footer>Koperasi PMI Kabupaten Banyumas. Zona waktu Asia/Jakarta.</footer></div>
@endsection
