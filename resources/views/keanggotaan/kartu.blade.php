@extends('layout')
@section('isi')
@php($penabung = $a->jenis === 'Penabung')
@php($piutang = $pinjaman->where('status', 'Berjalan')->sum('sisa_pokok') + $talangan->where('status', 'Berjalan')->sum(fn ($t) => $t->nominal - $t->pokok_dibayar))
<x-judul h="Kartu dan riwayat anggota" :p="$a->nomor.', '.$a->nama.' ('.$a->jenis.')'">
    @can('keanggotaan_data.cetak')<a class="btn" href="/cetak/kartu-anggota?anggota_id={{ $a->id }}"><x-ikon n="cetak"/>Cetak / PDF</a>@endcan
    @unless (auth()->user()->hanyaSendiri())<a class="btn garis" href="/keanggotaan/data">Kembali</a>@endunless
</x-judul>
<div class="kisi k3">
    <x-kartu :a="$a" :total="$saldo->sum()"/>
    <div class="kotak"><h2>Biodata anggota</h2><x-rinci :baris="[['Nomor anggota', $a->nomor], ['Nama lengkap', $a->nama], ['Jenis keanggotaan', $a->jenis], ['Status', $a->status.($a->tanggal_keluar ? ', '.tgl($a->tanggal_keluar) : '')], ['Unit kerja', $a->unit?->nama ?? '-'], ['Tanggal masuk', tgl($a->tanggal_masuk)]]"/></div>
    <div class="kotak"><h2>Saldo per jenis</h2><x-rinci :baris="[...$jenis->filter(fn ($j) => ! $penabung || $j->kategori === 'kewajiban')->map(fn ($j) => [$j->nama, rp($saldo[$j->id] ?? 0)]), ...($penabung ? [] : [['Sisa pinjaman dan talangan', rp($piutang)]]), ['Total simpanan', rp($saldo->sum()), 1]]"/></div>
</div>
@unless ($penabung)
<div class="kisi k2 jarak">
    <div class="kotak"><h2>Riwayat pinjaman</h2><x-tabel :kolom="['Nomor', 'Jenis / tenor', 'Status', '>Pokok', '>Sisa pokok']" :isi="$pinjaman" kosong="Belum ada riwayat pinjaman.">@foreach ($pinjaman as $p)<tr><td><b>{{ $p->nomor }}</b></td><td>{{ $topup->contains('pinjaman_baru_id', $p->id) ? 'Top up' : 'Baru' }}, {{ $p->angsuran_dibayar }}/{{ $p->tenor }} bln</td><td><x-cap :s="$p->status"/></td><td class="kanan angka">{{ rp($p->pokok) }}</td><td class="kanan angka">{{ rp($p->status === 'Berjalan' ? $p->sisa_pokok : 0) }}</td></tr>@endforeach</x-tabel></div>
    <div class="kotak"><h2>Riwayat talangan</h2><x-tabel :kolom="['Nomor', 'Status', '>Nominal', '>Sisa pokok']" :isi="$talangan" kosong="Belum ada riwayat talangan.">@foreach ($talangan as $t)<tr><td><b>{{ $t->nomor }}</b></td><td><x-cap :s="$t->status"/></td><td class="kanan angka">{{ rp($t->nominal) }}</td><td class="kanan angka">{{ rp($t->status === 'Berjalan' ? $t->nominal - $t->pokok_dibayar : 0) }}</td></tr>@endforeach</x-tabel></div>
</div>
<div class="kotak jarak"><h2>Riwayat top up</h2><x-tabel :kolom="['Tanggal', 'Lama ke baru', 'Status', '>Pelunasan', '>Dana bersih']" :isi="$topup" kosong="Belum ada riwayat top up.">@foreach ($topup as $t)<tr><td>{{ tgl($t->tanggal_cair ?? $t->tanggal_ajukan) }}</td><td>{{ $t->lama->nomor }} ke {{ $t->baru?->nomor ?? '-' }}</td><td><x-cap :s="$t->status"/></td><td class="kanan angka">{{ rp($t->pelunasan) }}</td><td class="kanan angka">{{ rp($t->diterima) }}</td></tr>@endforeach</x-tabel></div>
<div class="kotak jarak"><h2>Riwayat pembayaran pinjaman dan talangan</h2><x-tabel :kolom="['Tanggal', 'Referensi', '>Pokok', '>Jasa', '>Total']" :isi="$bayar" kosong="Belum ada riwayat pembayaran.">@foreach ($bayar as [$t, $ref, $j, $pk, $js])<tr><td>{{ tgl($t) }}</td><td>{{ $ref }} ({{ $j }})</td><td class="kanan angka">{{ rp($pk) }}</td><td class="kanan angka">{{ rp($js) }}</td><td class="kanan angka"><b>{{ rp($pk + $js) }}</b></td></tr>@endforeach</x-tabel></div>
@endunless
<div class="kotak jarak"><h2>Riwayat perubahan jenis</h2><x-tabel :kolom="['Tanggal', 'Perubahan', 'Alasan', 'Diubah oleh']" :isi="$a->riwayatJenis" kosong="Belum ada perubahan jenis keanggotaan.">@foreach ($a->riwayatJenis as $r)<tr><td>{{ tgl($r->tanggal) }}</td><td>{{ $r->jenis_lama }} ke {{ $r->jenis_baru }}</td><td>{{ $r->alasan }}</td><td>{{ $r->user->name }}</td></tr>@endforeach</x-tabel></div>
<div class="kotak jarak"><h2>Riwayat transaksi simpanan</h2><x-tabel :kolom="['Tanggal', 'Jenis', 'Keterangan', '>Nominal']" :isi="$transaksi" kosong="Belum ada transaksi simpanan atau tabungan.">@foreach ($transaksi as $t)<tr><td>{{ tgl($t->tanggal) }}</td><td>{{ $t->jenis->nama }}</td><td>{{ $t->membalik_id ? 'Transaksi balik: ' : '' }}{{ $t->keterangan }}</td><td class="kanan angka"><b @class(['text-hijau' => $t->arah === 'masuk', 'text-merah-tua' => $t->arah === 'keluar'])>{{ $t->arah === 'keluar' ? '-' : '' }}{{ rp($t->nominal) }}</b></td></tr>@endforeach</x-tabel>{{ $transaksi->links() }}</div>
@endsection
