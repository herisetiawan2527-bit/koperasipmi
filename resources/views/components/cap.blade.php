@props(['s', 'warna' => null])
@php($warna ??= match (true) {
    in_array($s, ['Berjalan', 'Lunas', 'Selesai', 'Aktif', 'Dibayar', 'Disahkan']) => 'ok',
    in_array($s, ['Diajukan', 'Disetujui', 'Draf', 'Diperiksa', 'Calon']) => 'tunggu',
    in_array($s, ['Ditolak', 'Keluar', 'Dibatalkan']) => 'merah',
    default => '',
})
<span class="cap {{ $warna }}">{{ $s }}</span>
