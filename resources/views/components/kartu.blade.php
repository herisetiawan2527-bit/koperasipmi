@props(['a', 'total'])
<div class="kartu"><header><div><b>Koperasi PMI Banyumas</b><div class="no">{{ $a->nomor }}</div></div><img src="/logo.png" alt=""></header><footer><div><span>{{ $a->jenis === 'Aktif' ? 'Anggota' : 'Penabung' }}</span><br><b>{{ $a->nama }}</b></div><div class="kanan"><span>Total simpanan</span><br><b class="angka">{{ rp($total) }}</b></div></footer></div>
