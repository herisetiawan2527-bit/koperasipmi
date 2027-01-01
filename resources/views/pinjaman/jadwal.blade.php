@if ($jadwal->count())
<div class="gulir dalam"><table><thead><tr><th>Ke</th><th>Jatuh tempo</th><th class="kanan">Pokok</th><th class="kanan">Jasa</th><th class="kanan">Total</th><th>Status</th></tr></thead><tbody>
@foreach ($jadwal as $j)<tr><td>{{ $j->ke }}</td><td>{{ tgl($j->jatuh_tempo) }}</td><td class="kanan angka">{{ rp($j->pokok) }}</td><td class="kanan angka">{{ rp($j->jasa) }}</td><td class="kanan angka">{{ rp($j->pokok + $j->jasa) }}</td>
<td>@if ($j->status === 'belum')<x-cap :s="$j->jatuh_tempo < hari_ini() ? 'Menunggak' : 'Belum dibayar'" :warna="$j->jatuh_tempo < hari_ini() ? 'merah' : 'tunggu'"/>@else<x-cap :s="$j->status === 'lunas' ? 'Lunas' : ['topup' => 'Lunas (top up)', 'keluar' => 'Lunas (keluar)'][$p->cara_lunas] ?? 'Lunas (dipercepat)'" warna="ok"/>@endif</td></tr>@endforeach
</tbody></table></div>
@else
<x-rinci :baris="[['Status', $p->status], ['Keperluan', $p->keperluan ?: '-'], ['Pokok per bulan', rp($p->pokok_bulanan)], ['Jasa per bulan', rp($p->jasa_bulanan)], ['Angsuran per bulan', rp($p->pokok_bulanan + $p->jasa_bulanan), 1]]"/>
<p class="kecil">Jadwal dibuat saat pinjaman dicairkan.</p>
@endif
