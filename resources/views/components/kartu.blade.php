@props(['a', 'total'])
<div class="kartu"><header><b>Koperasi PMI Banyumas</b><img src="/logo.png" alt=""></header><div class="no">{{ $a->nomor }}</div><footer><div><span>{{ $a->jenis === 'Aktif' ? 'Anggota' : 'Penabung' }}</span><br><b>{{ $a->nama }}</b></div><div class="kanan"><span>Total simpanan</span><br><b class="angka">{{ rp($total) }}</b></div></footer></div>
