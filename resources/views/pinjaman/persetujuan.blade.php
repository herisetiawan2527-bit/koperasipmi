@extends('layout')
@section('isi')
@php($u = auth()->user())
@php($putus = $u->boleh('pinjaman.setujui') || $u->boleh('pinjaman_pengajuan.setujui'))
@php($cair = $u->boleh('pinjaman.tambah') || $u->boleh('pinjaman.ubah') || $u->boleh('pinjaman.setujui'))
<x-judul h="Persetujuan dan pencairan pinjaman" p="Yang menginput tidak boleh menyetujui pengajuannya sendiri. Rincian pelunasan top up selalu tampil sebelum Ketua menyetujui."/>
<div class="kotak"><h2>Antrean menunggu tindakan ({{ $antrean->count() + $topup->count() }})</h2>
    @if ($antrean->isEmpty() && $topup->isEmpty())<p class="kosong">Tidak ada pengajuan pinjaman yang menunggu persetujuan atau pencairan.</p>@endif
    <div class="pustaka">
    @foreach ($antrean as $p)
        <article><header><div class="aksi"><b>{{ $p->nomor }}</b><x-cap s="Pinjaman baru"/><x-cap :s="$p->status === 'Diajukan' ? 'Menunggu Ketua' : 'Disetujui, siap dicairkan'" :warna="$p->status === 'Diajukan' ? 'tunggu' : 'ok'"/>@if ($p->status === 'Disetujui' && $saldo < $p->pokok)<x-cap s="Uang tidak cukup" warna="merah"/>@endif</div>
            <div class="sel">@if ($p->status === 'Diajukan' && $putus)@if ($p->dibuat_oleh === $u->id && ! $u->superAdmin())<x-cap s="Input sendiri, menunggu pejabat lain"/>@else<button type="button" class="btn mini" data-jendela="/pinjaman/{{ $p->id }}/putuskan">Setujui atau tolak</button>@endif @endif
            @if ($p->status === 'Disetujui' && $cair)<button type="button" class="btn mini" data-jendela="/pinjaman/{{ $p->id }}/cairkan" @disabled($saldo < $p->pokok)>Cairkan dan buat jadwal</button>@endif
            @can('pinjaman.batalkan')<button type="button" class="btn garis mini" data-jendela="/pinjaman/{{ $p->id }}/batal">Batalkan</button>@endcan<x-koreksi jenis="pinjaman" :id="$p->id"/></div></header>
            <div><b>{{ $p->anggota->nama }}</b> ({{ $p->anggota->nomor }})<small class="block">Diajukan {{ tgl($p->tanggal_ajukan) }} oleh {{ $p->pembuat->name }}{{ $p->tanggal_setuju ? ', disetujui '.tgl($p->tanggal_setuju) : '' }}. {{ $p->keperluan }}</small></div>
            <div class="angka3"><div><span>Pokok pinjaman</span><b class="angka">{{ rp($p->pokok) }}</b></div><div><span>Tenor</span><b>{{ $p->tenor }} bulan</b></div><div><span>Angsuran</span><b class="angka">{{ rp($p->pokok_bulanan + $p->jasa_bulanan) }} per bulan</b></div></div></article>
    @endforeach
    @foreach ($topup as $t)
        <article><header><div class="aksi"><b>{{ $t->nomor }}</b><x-cap s="Top up" warna="merah"/><x-cap :s="$t->status === 'Diajukan' ? 'Menunggu Ketua' : 'Sudah diperiksa'" warna="tunggu"/></div><a class="btn mini" href="/pinjaman/topup?tab=daftar">Buka menu Top up</a></header>
            <div><b>{{ $t->anggota->nama }}</b> ({{ $t->anggota->nomor }})<small class="block">Diajukan {{ tgl($t->tanggal_ajukan) }} oleh {{ $t->pembuat->name }}. {{ $t->keperluan }}</small></div>
            <x-rinci :baris="[['Pinjaman baru', rp($t->pokok).', '.$t->tenor.' bulan'], ['Angsuran lama dibayar', $t->lama->angsuran_dibayar.' / '.$t->lama->tenor], ['Sisa pokok lama', rp($t->rincian['pokok'])], ['Jasa pelunasan ('.$t->rincian['kali'].' x '.rp($t->lama->jasa_bulanan).')', rp($t->rincian['jasa'])], ['Total pelunasan', rp($t->pelunasan)], ['Uang bersih diterima anggota', rp($t->diterima), 1]]"/></article>
    @endforeach
    </div>
</div>
<div class="kotak jarak"><h2>Riwayat keputusan dan pinjaman</h2>
    <x-tabel :kolom="['Nomor', 'Anggota', 'Tgl. pengajuan', 'Tgl. persetujuan', 'Tgl. cair', '>Pokok awal', 'Progres', 'Status', '>Aksi']" :isi="$riwayat" kosong="Belum ada riwayat pinjaman yang diproses.">
    @foreach ($riwayat as $p)
        <tr><td><b>{{ $p->nomor }}</b></td><td>{{ $p->anggota->nama }}</td><td>{{ tgl($p->tanggal_ajukan) }}</td><td>{{ tgl($p->tanggal_setuju) }}</td><td>{{ tgl($p->tanggal_cair) }}</td><td class="kanan angka">{{ rp($p->pokok) }}</td><td>{{ $p->angsuran_dibayar }} / {{ $p->tenor }} bln</td><td><x-cap :s="$p->cara_lunas === 'topup' ? 'Lunas karena top up' : $p->status" :warna="$p->cara_lunas ? 'ok' : null"/>@if ($p->alasan_tolak)<small>{{ $p->alasan_tolak }}</small>@endif</td>
        <td><div class="sel"><x-jurnal :id="$p->jurnal_cair_id"/>@if ($p->status === 'Berjalan' && ! $p->angsuran_dibayar && $u->boleh('pinjaman.batalkan'))<button type="button" class="btn garis mini" data-jendela="/pinjaman/{{ $p->id }}/batal">Batalkan</button>@endif<x-koreksi jenis="pinjaman" :id="$p->id" :ubah="$p->status === 'Berjalan'"/></div></td></tr>
    @endforeach
    </x-tabel>{{ $riwayat->links() }}</div>
@endsection
