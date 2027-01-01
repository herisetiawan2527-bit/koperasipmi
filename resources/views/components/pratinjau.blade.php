{{-- Isi berasal dari server: transaksi yang sama dijalankan lalu dibatalkan, jadi angkanya pasti sama. --}}
<div class="pratinjau" x-show="jurnal.length" x-cloak>
    <header><b>Pratinjau jurnal otomatis</b><span class="cap ok">Seimbang</span></header>
    <table><thead><tr><th>Akun</th><th class="kanan">Debit</th><th class="kanan">Kredit</th></tr></thead>
    <tbody><template x-for="(j, i) in jurnal" :key="i"><tr><td><small x-text="j[0]"></small> <span x-text="j[1]"></span></td><td class="kanan angka" x-text="j[2] ? rp(j[2]) : '-'"></td><td class="kanan angka" x-text="j[3] ? rp(j[3]) : '-'"></td></tr></template></tbody></table>
    <template x-for="s in saldo" :key="s.nama"><p class="kecil">Saldo <b x-text="s.nama"></b> <span x-text="rp(s.kini)"></span>, menjadi <b x-text="rp(s.nanti)"></b></p></template>
</div>
<p class="awas" x-show="keliru" x-text="keliru" x-cloak></p>
