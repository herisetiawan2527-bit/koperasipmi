@extends('layout')
@section('isi')
@if (! $a)
<x-judul :h="'Selamat datang, '.auth()->user()->name" p="Portal anggota."/>
<p class="awas">Akun Anda belum ditautkan ke nomor anggota koperasi. Hubungi Super Admin atau pengurus untuk menautkan akun.</p>
@else
@php($penabung = $a->jenis === 'Penabung')
@php($tabungan = $jenis->where('kategori', 'kewajiban'))
@php($simpanan = $jenis->where('kategori', 'ekuitas'))
<x-judul :h="'Selamat datang, '.strtok($a->nama, ' ')" p="Portal anggota. Anda hanya dapat melihat data keanggotaan milik sendiri.">
    <a class="btn garis" href="/cetak/kartu-anggota?anggota_id={{ $a->id }}"><x-ikon n="cetak"/>Cetak kartu anggota</a>
    @unless ($penabung)<a class="btn garis" href="/pinjaman/simulasi"><x-ikon n="hitung"/>Simulasi pinjaman</a><a class="btn" href="/pinjaman/pengajuan">Ajukan pinjaman</a>@endunless
</x-judul>
<div @class(['kisi', 'k3' => ! $penabung, 'k2' => $penabung])>
    <x-kartu :a="$a" :total="$saldo->sum()"/>
    <div class="kotak"><h2>Saldo saya</h2><x-rinci :baris="[...$jenis->filter(fn ($j) => ! $penabung || $j->kategori === 'kewajiban')->map(fn ($j) => [$j->nama, rp($saldo[$j->id] ?? 0)]), ['Total tabungan', rp($tabungan->sum(fn ($j) => $saldo[$j->id] ?? 0)), 1]]"/></div>
    @unless ($penabung)<div class="panel"><p>Sisa pinjaman dan talangan</p><div class="besar angka !text-4xl">{{ rp($sisa) }}</div><p>{{ $simpanan->pluck('nama')->join(' dan ') }}: <b class="angka">{{ rp($simpanan->sum(fn ($j) => $saldo[$j->id] ?? 0)) }}</b></p></div>@endunless
</div>
@if (! $penabung && $aktif)
<div class="kotak jarak"><div class="kepala"><div><h2>Jadwal angsuran {{ $aktif->nomor }}</h2><p>Pokok awal {{ rp($aktif->pokok) }}, tenor {{ $aktif->tenor }} bulan, sisa pokok {{ rp($aktif->sisa_pokok) }}</p></div></div>
    <div class="gulir dalam"><table><thead><tr><th>Ke</th><th>Jatuh tempo</th><th class="kanan">Pokok</th><th class="kanan">Jasa</th><th class="kanan">Total</th><th>Status</th></tr></thead><tbody>
    @foreach ($aktif->jadwal as $j)<tr><td>{{ $j->ke }}</td><td>{{ tgl($j->jatuh_tempo) }}</td><td class="kanan angka">{{ rp($j->pokok) }}</td><td class="kanan angka">{{ rp($j->jasa) }}</td><td class="kanan angka"><b>{{ rp($j->pokok + $j->jasa) }}</b></td><td>@if ($j->status !== 'belum')<x-cap s="Lunas"/>@elseif ($j->jatuh_tempo < hari_ini())<x-cap s="Lewat tempo" warna="merah"/>@else<x-cap s="Belum lunas"/>@endif</td></tr>@endforeach
    </tbody></table></div></div>
@endif
@unless ($penabung)
<div class="kisi k2 jarak">
    <div class="kotak"><h2>Pengajuan dan pinjaman saya</h2><x-tabel :kolom="['Nomor', '>Pokok', 'Status', '']" :isi="$pinjaman" kosong="Belum ada pengajuan pinjaman.">@foreach ($pinjaman as $p)<tr><td><b>{{ $p->nomor }}</b><small>{{ $p->tenor }} bulan, {{ tgl($p->tanggal_ajukan) }}</small></td><td class="kanan angka">{{ rp($p->pokok) }}</td><td><x-cap :s="$p->status"/>@if ($p->alasan_tolak)<small>{{ $p->alasan_tolak }}</small>@endif</td><td>@if ($p->jadwal->count())<button type="button" class="btn garis mini" data-jendela="/pinjaman/{{ $p->id }}/jadwal">Jadwal</button>@endif</td></tr>@endforeach</x-tabel></div>
    <div class="kotak"><h2>Sisa hasil usaha (SHU) saya</h2><x-tabel :kolom="['Tahun', '>Modal', '>Jasa', '>Total', 'Pembayaran']" :isi="$shu" kosong="Belum ada catatan SHU tahunan untuk akun Anda.">@foreach ($shu as $s)<tr><td><b>{{ $s->tahun }}</b></td><td class="kanan angka">{{ rp($s->shu_modal) }}</td><td class="kanan angka">{{ rp($s->shu_jasa) }}</td><td class="kanan angka"><b>{{ rp($s->nominal) }}</b></td><td>{{ $s->tanggal_bayar ? tgl($s->tanggal_bayar) : 'Belum dibayar' }}</td></tr>@endforeach</x-tabel></div>
</div>
@endunless
<div class="kotak jarak"><h2>Riwayat simpanan dan tabungan</h2><x-tabel :kolom="['Tanggal', 'Jenis', 'Keterangan', '>Nominal']" :isi="$transaksi" kosong="Belum ada transaksi.">@foreach ($transaksi as $t)<tr><td>{{ tgl($t->tanggal) }}</td><td>{{ $t->jenis->nama }}</td><td>{{ $t->keterangan }}</td><td class="kanan angka"><b @class(['text-hijau' => $t->arah === 'masuk', 'text-merah-tua' => $t->arah === 'keluar'])>{{ $t->arah === 'masuk' ? '+' : '-' }}{{ rp($t->nominal) }}</b></td></tr>@endforeach</x-tabel></div>
@endif
@endsection
