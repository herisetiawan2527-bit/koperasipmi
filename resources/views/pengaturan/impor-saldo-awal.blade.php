@extends('layout')
@section('isi')
<x-judul h="Impor saldo awal (Excel)" p="Unggah templat berisi daftar anggota, pinjaman berjalan, dan saldo akun per tanggal awal. Pencocokan cukup memakai nama anggota; nomor yang kosong dibuat otomatis. Keseimbangan jurnal, piutang, dan simpanan diperiksa sebelum disimpan."><a class="btn garis" href="/pengaturan/impor-saldo-awal/templat"><x-ikon n="unduh"/>Unduh templat Excel</a></x-judul>
<form method="post" action="/pengaturan/impor-saldo-awal" enctype="multipart/form-data" class="kotak borang">@csrf
    @if ($g = session('galat') ?? $errors->first())<div class="galat" role="alert">{{ $g }}</div>@endif
    <div class="isian dua"><x-isian :f="App\Support\Isian::tanggal('tanggal', 'Tanggal saldo awal', $tanggal)"/><x-isian :f="App\Support\Isian::berkas('berkas', 'File Excel (.xlsx)', '.xlsx', null, true)"/></div>
    <div class="tombol"><button class="btn">Periksa file</button></div>
</form>
@if ($h)
@php($pokok = App\Models\JenisSimpanan::pluck('id', 'kode'))
<section class="kotak jarak"><div class="kepala"><div><h2>Pratinjau dan hasil validasi impor</h2><p>{{ count($h['anggota']) }} anggota, {{ count($h['pinjaman']) }} pinjaman berjalan, {{ count($h['talangan']) }} talangan, {{ count($h['saldo']) }} baris akun</p></div>
    @unless ($h['galat'])<form method="post" action="/pengaturan/impor-saldo-awal/simpan">@csrf<button class="btn">Simpan saldo awal</button></form>@endunless</div>
    <div class="kpi">@foreach ([['Keseimbangan jurnal', $h['total'], 'Debit', $h['kredit'], 'Kredit'], ['Kecocokan piutang', $h['piutang_buku'], 'Buku besar', $h['piutang'], 'Sisa pinjaman'], ['Kecocokan simpanan dan tabungan', $h['simpanan_buku'], 'Buku besar', $h['simpanan'], 'Jumlah anggota']] as [$n, $a, $la, $b, $lb])<div><span>{{ $n }}</span><b @class(['text-hijau' => $a === $b, 'text-merah-tua' => $a !== $b])>{{ $a === $b ? 'Cocok' : 'Selisih '.rp($a - $b) }}</b><small>{{ $la }} {{ rp($a) }}</small><small>{{ $lb }} {{ rp($b) }}</small></div>@endforeach</div>
    @if ($h['galat'])<div class="galat" role="alert">Impor ditolak karena ditemukan {{ count($h['galat']) }} kesalahan:<ul>@foreach (array_slice($h['galat'], 0, 60) as $g)<li>{{ $g }}</li>@endforeach</ul></div>@else<p class="kabar">Seluruh validasi lolos. Tekan Simpan saldo awal untuk mencatat data dan jurnal awal.</p>@endif
    @if ($h['anggota'])<h3 class="mt-6 mb-3">Pratinjau anggota ({{ count($h['anggota']) }})</h3><div class="gulir dalam"><table><thead><tr><th>Nomor</th><th>Nama</th><th>Jenis</th><th>Tanggal masuk</th><th class="kanan">Pokok</th><th class="kanan">Wajib</th><th class="kanan">Total tabungan</th></tr></thead><tbody>
    @foreach (array_slice($h['anggota'], 0, 50) as $a)@php([$pk, $wj] = [$a['simpanan'][$pokok['pokok']] ?? 0, $a['simpanan'][$pokok['wajib']] ?? 0])<tr><td>{{ $a['nomor'] ?: 'Otomatis' }}</td><td><b>{{ $a['nama'] }}</b></td><td>{{ $a['jenis'] }}</td><td>{{ tgl($a['masuk']) }}</td><td class="kanan angka">{{ rp($pk) }}</td><td class="kanan angka">{{ rp($wj) }}</td><td class="kanan angka">{{ rp(array_sum($a['simpanan']) - $pk - $wj) }}</td></tr>@endforeach</tbody></table></div>
    @if (count($h['anggota']) > 50)<p class="kecil mt-2">Menampilkan 50 baris pertama dari {{ count($h['anggota']) }} anggota.</p>@endif @endif
    @if ($h['pinjaman'])<h3 class="mt-6 mb-3">Pratinjau pinjaman berjalan ({{ count($h['pinjaman']) }})</h3><div class="gulir dalam"><table><thead><tr><th>Nama anggota</th><th>Tanggal cair</th><th class="kanan">Pokok awal</th><th>Tenor</th><th>Sudah dibayar</th><th class="kanan">Sisa pokok</th></tr></thead><tbody>
    @foreach (array_slice($h['pinjaman'], 0, 50) as $p)<tr><td><b>{{ $p['nama'] ?: '-' }}</b></td><td>{{ tgl($p['cair']) }}</td><td class="kanan angka">{{ rp($p['pokok']) }}</td><td>{{ $p['tenor'] }} bulan</td><td>{{ $p['dibayar'] }} bulan</td><td class="kanan angka">{{ rp($p['sisa']) }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
@endif
<div class="kotak jarak"><h2>Riwayat impor saldo awal</h2><x-tabel :kolom="['Tanggal saldo awal', '>Anggota', '>Pinjaman', '>Total jurnal', 'Status', 'Oleh', '>Aksi']" :isi="$daftar" kosong="Belum ada riwayat impor saldo awal.">
@foreach ($daftar as $s)<tr><td><b>{{ tgl($s->tanggal) }}</b></td><td class="kanan">{{ $s->ringkasan['anggota'] }}</td><td class="kanan">{{ $s->ringkasan['pinjaman'] }}</td><td class="kanan angka">{{ rp($s->ringkasan['total']) }}</td><td><x-cap :s="$s->dibatalkan ? 'Dibatalkan' : 'Aktif'"/></td><td>{{ $oleh[$s->user_id] ?? '-' }}</td><td class="kanan">@if ($s->dibatalkan){{ $s->alasan_batal ?: '-' }}@else<button type="button" class="btn garis mini" data-jendela="/pengaturan/impor-saldo-awal/{{ $s->id }}/batal">Batalkan</button>@endif</td></tr>@endforeach
</x-tabel></div>
@endsection
