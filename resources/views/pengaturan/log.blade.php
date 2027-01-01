@extends('layout')
@section('isi')
@php($log = App\Http\Controllers\PenggunaController::LOG)
<x-judul h="Log aktivitas" p="Seluruh pencatatan tambah, ubah, batal, dan persetujuan bersifat permanen dan tidak dapat diubah atau dihapus."><a class="btn garis" href="{{ request()->fullUrl() }}">Muat ulang</a></x-judul>
<div class="kotak"><form class="saring" method="get"><label class="lebar">Cari<input type="search" name="cari" value="{{ request('cari') }}" placeholder="Pelaku, target, atau ringkasan aktivitas"></label><label>Aksi<select name="aksi" data-kirim><option value="">Semua aksi</option>@foreach ($log as $k => $l)<option value="{{ $k }}" @selected(request('aksi') === $k)>{{ $l }}</option>@endforeach</select></label></form>
<x-tabel :kolom="['Waktu', 'Pelaku', 'Aksi', 'Target', 'Ringkasan dan alasan']" :isi="$daftar" kosong="Belum ada catatan aktivitas yang sesuai.">
@foreach ($daftar as $l)<tr><td class="whitespace-nowrap">{{ tgl($l->created_at, 'j M Y H.i') }}</td><td><b>{{ $l->pelaku }}</b></td><td><x-cap :s="$log[$l->aksi] ?? $l->aksi" :warna="['setujui' => 'ok', 'batal' => 'merah', 'hapus' => 'merah', 'ubah' => 'tunggu'][$l->aksi] ?? ''"/></td><td>{{ $l->target ?: '-' }}<small>{{ ucfirst($l->modul) }}</small></td><td>{{ $l->ringkasan }}@if ($l->alasan)<small>Alasan: {{ $l->alasan }}</small>@endif</td></tr>@endforeach
</x-tabel>{{ $daftar->links() }}</div>
@endsection
